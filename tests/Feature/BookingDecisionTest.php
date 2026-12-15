<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingDecisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', config('app.timezone')));
    }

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
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_PENDING,
        ], $overrides));
    }

    public function test_listing_owner_can_accept_pending_booking_and_renter_sees_updated_status_in_my_bookings(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $response = $this->actingAs($owner)->post(route('bookings.accept', $booking));

        $response->assertRedirect(route('bookings.incoming'));
        $this->assertSame([
            'toast' => [
                'type' => 'success',
                'message' => 'Booking request accepted!',
            ],
        ], Inertia::getFlashed());
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->fresh()->status);

        $this->actingAs($renter)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/index')
                ->where('bookings.data.0.id', $booking->id)
                ->where('bookings.data.0.status', Booking::STATUS_ACCEPTED)
            );
    }

    public function test_listing_owner_can_decline_pending_booking_and_renter_sees_updated_status_in_my_bookings(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $response = $this->actingAs($owner)->post(route('bookings.decline', $booking));

        $response->assertRedirect(route('bookings.incoming'));
        $this->assertSame([
            'toast' => [
                'type' => 'success',
                'message' => 'Booking request declined.',
            ],
        ], Inertia::getFlashed());
        $this->assertSame(Booking::STATUS_DECLINED, $booking->fresh()->status);

        $this->actingAs($renter)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/index')
                ->where('bookings.data.0.id', $booking->id)
                ->where('bookings.data.0.status', Booking::STATUS_DECLINED)
            );
    }

    public function test_guest_cannot_accept_or_decline_booking(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->post(route('bookings.accept', $booking))->assertRedirect(route('login'));
        $this->post(route('bookings.decline', $booking))->assertRedirect(route('login'));
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_unverified_user_cannot_accept_or_decline_booking(): void
    {
        $owner = User::factory()->unverified()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($owner)->post(route('bookings.accept', $booking))->assertRedirect(route('verification.notice'));
        $this->actingAs($owner)->post(route('bookings.decline', $booking))->assertRedirect(route('verification.notice'));
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_renter_cannot_accept_or_decline_their_own_booking(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($renter)->post(route('bookings.accept', $booking))->assertForbidden();
        $this->actingAs($renter)->post(route('bookings.decline', $booking))->assertForbidden();
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_another_listing_owner_cannot_accept_or_decline_booking(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($otherOwner)->post(route('bookings.accept', $booking))->assertForbidden();
        $this->actingAs($otherOwner)->post(route('bookings.decline', $booking))->assertForbidden();
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_non_pending_bookings_cannot_be_modified_through_direct_post_requests(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $accepted = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'status' => Booking::STATUS_ACCEPTED,
        ]);
        $declined = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-13',
            'end_date' => '2026-12-14',
            'status' => Booking::STATUS_DECLINED,
        ]);
        $cancelled = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-17',
            'status' => Booking::STATUS_CANCELLED,
        ]);

        foreach ([$accepted, $declined, $cancelled] as $nonPending) {
            $originalStatus = $nonPending->status;

            $this->actingAs($owner)
                ->post(route('bookings.accept', $nonPending))
                ->assertRedirect(route('bookings.incoming'))
                ->assertSessionHasErrors('booking');

            $this->actingAs($owner)
                ->post(route('bookings.decline', $nonPending))
                ->assertRedirect(route('bookings.incoming'))
                ->assertSessionHasErrors('booking');

            $this->assertSame($originalStatus, $nonPending->fresh()->status);
        }
    }

    public function test_overlapping_and_boundary_dates_with_existing_accepted_booking_are_rejected_and_remain_pending(): void
    {
        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();
        $listing = $this->createListing($owner);

        // Existing accepted booking: Dec 10–12
        $this->createBooking($listing, $renterOne, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        // Boundary overlap at start: Dec 12–14
        $boundaryEndOverlap = $this->createBooking($listing, $renterTwo, [
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-14',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Boundary overlap at end: Dec 08–10
        $boundaryStartOverlap = $this->createBooking($listing, $renterTwo, [
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-10',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Interior overlap: Dec 11–11
        $interiorOverlap = $this->createBooking($listing, $renterTwo, [
            'start_date' => '2026-12-11',
            'end_date' => '2026-12-11',
            'status' => Booking::STATUS_PENDING,
        ]);

        foreach ([$boundaryEndOverlap, $boundaryStartOverlap, $interiorOverlap] as $conflictingBooking) {
            $response = $this->actingAs($owner)->post(route('bookings.accept', $conflictingBooking));

            $response->assertRedirect(route('bookings.incoming'));
            $response->assertSessionHasErrors('booking');
            $this->assertSame([
                'toast' => [
                    'type' => 'error',
                    'message' => 'Cannot accept this request because its dates overlap with another accepted booking for this listing.',
                ],
            ], Inertia::getFlashed());
            $this->assertSame(Booking::STATUS_PENDING, $conflictingBooking->fresh()->status);
        }
    }

    public function test_non_overlapping_consecutive_dates_are_allowed(): void
    {
        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();
        $listing = $this->createListing($owner);

        // Existing accepted booking: Dec 10–12
        $this->createBooking($listing, $renterOne, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        // Consecutive after: Dec 13–15
        $afterBooking = $this->createBooking($listing, $renterTwo, [
            'start_date' => '2026-12-13',
            'end_date' => '2026-12-15',
        ]);

        // Consecutive before: Dec 08–09
        $beforeBooking = $this->createBooking($listing, $renterTwo, [
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-09',
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.accept', $afterBooking))
            ->assertRedirect(route('bookings.incoming'));

        $this->actingAs($owner)
            ->post(route('bookings.accept', $beforeBooking))
            ->assertRedirect(route('bookings.incoming'));

        $this->assertSame(Booking::STATUS_ACCEPTED, $afterBooking->fresh()->status);
        $this->assertSame(Booking::STATUS_ACCEPTED, $beforeBooking->fresh()->status);
    }

    public function test_pending_declined_and_cancelled_bookings_do_not_block_acceptance(): void
    {
        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();
        $listing = $this->createListing($owner);

        $this->createBooking($listing, $renterOne, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->createBooking($listing, $renterOne, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_DECLINED,
        ]);

        $this->createBooking($listing, $renterOne, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_CANCELLED,
        ]);

        $targetBooking = $this->createBooking($listing, $renterTwo, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.accept', $targetBooking))
            ->assertRedirect(route('bookings.incoming'));

        $this->assertSame(Booking::STATUS_ACCEPTED, $targetBooking->fresh()->status);
    }

    public function test_accepted_booking_for_another_listing_does_not_block_acceptance(): void
    {
        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();

        $listingOne = $this->createListing($owner, ['title' => 'Sony A7 IV']);
        $listingTwo = $this->createListing($owner, ['title' => 'Canon R5']);

        $this->createBooking($listingOne, $renterOne, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $listingTwoBooking = $this->createBooking($listingTwo, $renterTwo, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.accept', $listingTwoBooking))
            ->assertRedirect(route('bookings.incoming'));

        $this->assertSame(Booking::STATUS_ACCEPTED, $listingTwoBooking->fresh()->status);
    }

    public function test_owner_cannot_accept_booking_starting_today_in_application_timezone_and_it_is_cancelled(): void
    {
        // 2026-12-11 01:00 Asia/Manila is still 2026-12-10 17:00 UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-11 01:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-11',
            'end_date' => '2026-12-13',
            'status' => Booking::STATUS_PENDING,
        ]);

        $response = $this->actingAs($owner)->post(route('bookings.accept', $booking));

        $response->assertRedirect(route('bookings.incoming'));
        $response->assertSessionHasErrors('booking');
        $this->assertSame([
            'toast' => [
                'type' => 'error',
                'message' => 'This booking request was cancelled automatically because its start date is today or has already passed.',
            ],
        ], Inertia::getFlashed());
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    public function test_owner_cannot_accept_booking_with_past_start_date_and_it_is_cancelled(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 13:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_PENDING,
        ]);

        $response = $this->actingAs($owner)->post(route('bookings.accept', $booking));

        $response->assertRedirect(route('bookings.incoming'));
        $response->assertSessionHasErrors('booking');
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    public function test_owner_can_accept_booking_starting_tomorrow_in_application_timezone(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 23:50:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-14',
            'status' => Booking::STATUS_PENDING,
        ]);

        $response = $this->actingAs($owner)->post(route('bookings.accept', $booking));
        $response->assertRedirect(route('bookings.incoming'));
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->fresh()->status);
    }

    public function test_unauthorized_user_cannot_trigger_auto_cancellation_of_expired_pending_booking(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 13:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-11',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->actingAs($renter)->post(route('bookings.accept', $booking))->assertForbidden();
        $this->actingAs($otherOwner)->post(route('bookings.accept', $booking))->assertForbidden();
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }
}
