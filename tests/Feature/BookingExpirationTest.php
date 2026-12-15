<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingExpirationTest extends TestCase
{
    use RefreshDatabase;

    private function createListing(User $owner, array $overrides = []): Listing
    {
        return Listing::create(array_merge([
            'user_id' => $owner->id,
            'title' => 'Sony A7 IV Kit',
            'brand' => 'Sony',
            'model' => 'A7 IV',
            'category' => 'Camera',
            'pickup_location' => 'Makati City',
            'description' => 'Full-frame mirrorless camera.',
            'condition' => 'mint',
            'price_per_day' => 1500.00,
            'status' => 'available',
        ], $overrides));
    }

    private function createBooking(
        Listing $listing,
        User $renter,
        array $overrides = [],
    ): Booking {
        return Booking::create(array_merge([
            'listing_id' => $listing->id,
            'owner_id' => $listing->user_id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_PENDING,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
        ], $overrides));
    }

    private function establishTwoWayConversation(Listing $listing, User $renter): void
    {
        $conversation = Conversation::create([
            'listing_id' => $listing->id,
            'owner_id' => $listing->user_id,
            'renter_id' => $renter->id,
        ]);

        $conversation->messages()->create([
            'sender_id' => $renter->id,
            'body' => 'Is this available?',
        ]);

        $conversation->messages()->create([
            'sender_id' => $listing->user_id,
            'body' => 'Yes, available.',
        ]);
    }

    public function test_accepting_a_booking_sets_payment_deadline_to_exactly_12_hours_later_in_asia_manila(): void
    {
        $acceptedAt = CarbonImmutable::parse('2026-12-14 10:15:00', 'Asia/Manila');
        $this->travelTo($acceptedAt);

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($owner)
            ->post(route('bookings.accept', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $booking->refresh();

        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->status);
        $this->assertNotNull($booking->payment_deadline_at);
        $this->assertSame(
            $acceptedAt->addHours(12)->toIso8601String(),
            $booking->payment_deadline_at->setTimezone('Asia/Manila')->toIso8601String()
        );
    }

    public function test_declining_a_booking_does_not_create_a_payment_deadline(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:15:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($owner)
            ->post(route('bookings.decline', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $booking->refresh();

        $this->assertSame(Booking::STATUS_DECLINED, $booking->status);
        $this->assertNull($booking->payment_deadline_at);
    }

    public function test_unpaid_booking_expires_after_deadline_and_does_not_expire_before_deadline(): void
    {
        $acceptedAt = CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Manila');
        $this->travelTo($acceptedAt);

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        // 11 hours 59 minutes later: still accepted
        $this->travelTo($acceptedAt->addHours(11)->addMinutes(59));

        $this->actingAs($renter)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/index')
                ->where('bookings.data.0.status', Booking::STATUS_ACCEPTED)
            );
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->fresh()->status);

        // 12 hours 1 second later: lazily expires
        $this->travelTo($acceptedAt->addHours(12)->addSecond());

        $this->actingAs($renter)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/index')
                ->where('bookings.data.0.status', Booking::STATUS_EXPIRED)
            );
        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
    }

    public function test_paid_held_and_released_bookings_do_not_expire_after_deadline(): void
    {
        $acceptedAt = CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Manila');
        $this->travelTo($acceptedAt);

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $paid = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_PAID,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        $held = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-22',
            'end_date' => '2026-12-23',
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_HELD,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        $released = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-24',
            'end_date' => '2026-12-25',
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_RELEASED,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        $this->travelTo($acceptedAt->addHours(24));

        $this->actingAs($owner)->get(route('bookings.incoming'))->assertOk();

        $this->assertSame(Booking::STATUS_ACCEPTED, $paid->fresh()->status);
        $this->assertSame(Booking::STATUS_ACCEPTED, $held->fresh()->status);
        $this->assertSame(Booking::STATUS_ACCEPTED, $released->fresh()->status);
    }

    public function test_expired_bookings_no_longer_block_new_requests_or_acceptance(): void
    {
        $acceptedAt = CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Manila');
        $this->travelTo($acceptedAt);

        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();
        $renterThree = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renterThree);

        $expiredBooking = $this->createBooking($listing, $renterOne, [
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        $pendingBooking = $this->createBooking($listing, $renterTwo, [
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Advance past the 12-hour deadline
        $this->travelTo($acceptedAt->addHours(13));

        // New overlapping request from renterThree is allowed once expiredBooking expires lazily
        $this->actingAs($renterThree)
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-21',
                'end_date' => '2026-12-23',
            ])
            ->assertRedirect(route('listings.show', $listing));

        $this->assertSame(Booking::STATUS_EXPIRED, $expiredBooking->fresh()->status);

        // Owner can now accept renterTwo's pending booking
        $this->actingAs($owner)
            ->post(route('bookings.accept', $pendingBooking))
            ->assertRedirect(route('bookings.incoming'));

        $this->assertSame(Booking::STATUS_ACCEPTED, $pendingBooking->fresh()->status);
    }

    public function test_only_listing_owner_can_manually_cancel_unpaid_booking_after_deadline(): void
    {
        $acceptedAt = CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Manila');
        $this->travelTo($acceptedAt->addHours(13));

        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        // Renter and unrelated owner are forbidden
        $this->actingAs($renter)->post(route('bookings.owner-cancel', $booking))->assertForbidden();
        $this->actingAs($otherOwner)->post(route('bookings.owner-cancel', $booking))->assertForbidden();
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->fresh()->status);

        // Listing owner can cancel after deadline
        $this->actingAs($owner)
            ->post(route('bookings.owner-cancel', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $this->assertSame([
            'toast' => [
                'type' => 'success',
                'message' => 'Unpaid booking cancelled successfully.',
            ],
        ], Inertia::getFlashed());
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    public function test_owner_cannot_manually_cancel_before_deadline_or_when_paid(): void
    {
        $acceptedAt = CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Manila');
        $this->travelTo($acceptedAt->addHours(6));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $beforeDeadline = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.owner-cancel', $beforeDeadline))
            ->assertRedirect(route('bookings.incoming'))
            ->assertSessionHasErrors('booking');
        $this->assertSame(Booking::STATUS_ACCEPTED, $beforeDeadline->fresh()->status);

        // Advance past deadline, test paid booking cannot be cancelled
        $this->travelTo($acceptedAt->addHours(15));

        $paidBooking = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-23',
            'end_date' => '2026-12-24',
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_PAID,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.owner-cancel', $paidBooking))
            ->assertRedirect(route('bookings.incoming'))
            ->assertSessionHasErrors('booking');
        $this->assertSame(Booking::STATUS_ACCEPTED, $paidBooking->fresh()->status);
    }

    public function test_owner_cancel_handles_already_expired_booking_safely(): void
    {
        $acceptedAt = CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Manila');
        $this->travelTo($acceptedAt->addHours(14));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $expired = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_EXPIRED,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.owner-cancel', $expired))
            ->assertRedirect(route('bookings.incoming'))
            ->assertSessionHasNoErrors();

        $this->assertSame(Booking::STATUS_EXPIRED, $expired->fresh()->status);
    }

    public function test_existing_renter_cancellation_remains_intact_before_expiration(): void
    {
        $acceptedAt = CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Manila');
        $this->travelTo($acceptedAt->addHours(2));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        $this->actingAs($renter)
            ->post(route('bookings.cancel', $booking))
            ->assertRedirect(route('bookings.index'));

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }
}
