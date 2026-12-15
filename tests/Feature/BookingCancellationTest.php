<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingCancellationTest extends TestCase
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
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_PENDING,
        ], $overrides));
    }

    public function test_renter_can_cancel_pending_booking_and_record_remains_in_database(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_PENDING,
        ]);

        $response = $this->actingAs($renter)->post(route('bookings.cancel', $booking));

        $response->assertRedirect(route('bookings.index'));
        $this->assertSame([
            'toast' => [
                'type' => 'success',
                'message' => 'Booking cancelled successfully.',
            ],
        ], Inertia::getFlashed());

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => Booking::STATUS_CANCELLED,
        ]);
    }

    public function test_renter_can_cancel_accepted_booking_and_my_bookings_displays_cancelled_status(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $response = $this->actingAs($renter)->post(route('bookings.cancel', $booking));

        $response->assertRedirect(route('bookings.index'));
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);

        $this->actingAs($renter)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/index')
                ->has('bookings.data', 1)
                ->where('bookings.data.0.id', $booking->id)
                ->where('bookings.data.0.status', Booking::STATUS_CANCELLED)
            );
    }

    public function test_renter_cannot_cancel_booking_with_a_confirmed_payment(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        foreach (Booking::CONFIRMED_PAYMENT_STATUSES as $paymentStatus) {
            $booking = $this->createBooking($listing, $renter, [
                'status' => Booking::STATUS_ACCEPTED,
                'payment_status' => $paymentStatus,
            ]);

            $payment = null;

            if ($paymentStatus === Booking::PAYMENT_STATUS_PAID) {
                $payment = Payment::create([
                    'booking_id' => $booking->id,
                    'amount' => $booking->total_price,
                    'status' => Payment::STATUS_PAID,
                    'paid_at' => now(),
                ]);
            }

            $paymentBefore = $payment?->fresh()->getAttributes();

            $this->actingAs($renter)
                ->post(route('bookings.cancel', $booking))
                ->assertRedirect(route('bookings.index'))
                ->assertSessionHasErrors('booking');

            $this->assertSame(Booking::STATUS_ACCEPTED, $booking->fresh()->status);
            $this->assertSame($paymentStatus, $booking->fresh()->payment_status);

            if ($payment !== null) {
                $this->assertSame($paymentBefore, $payment->fresh()->getAttributes());
            }
        }
    }

    public function test_renter_cannot_cancel_another_renters_booking(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $otherRenter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($otherRenter)
            ->post(route('bookings.cancel', $booking))
            ->assertForbidden();

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_listing_owner_cannot_cancel_a_renters_booking(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($owner)
            ->post(route('bookings.cancel', $booking))
            ->assertForbidden();

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_guest_cannot_cancel_booking(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->post(route('bookings.cancel', $booking))
            ->assertRedirect(route('login'));

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_unverified_user_cannot_cancel_booking(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->unverified()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($renter)
            ->post(route('bookings.cancel', $booking))
            ->assertRedirect(route('verification.notice'));

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_declined_booking_cannot_be_cancelled(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_DECLINED,
        ]);

        $response = $this->actingAs($renter)->post(route('bookings.cancel', $booking));

        $response->assertRedirect(route('bookings.index'));
        $response->assertSessionHasErrors('booking');
        $this->assertSame([
            'toast' => [
                'type' => 'error',
                'message' => 'Only pending or accepted bookings can be cancelled.',
            ],
        ], Inertia::getFlashed());
        $this->assertSame(Booking::STATUS_DECLINED, $booking->fresh()->status);
    }

    public function test_already_cancelled_booking_cannot_be_cancelled_again(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_CANCELLED,
        ]);

        $response = $this->actingAs($renter)->post(route('bookings.cancel', $booking));

        $response->assertRedirect(route('bookings.index'));
        $response->assertSessionHasErrors('booking');
        $this->assertSame([
            'toast' => [
                'type' => 'error',
                'message' => 'Only pending or accepted bookings can be cancelled.',
            ],
        ], Inertia::getFlashed());
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    public function test_cancelled_accepted_booking_no_longer_blocks_overlapping_pending_booking_acceptance(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();
        $listing = $this->createListing($owner);

        $acceptedBooking = $this->createBooking($listing, $renterOne, [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $overlappingPending = $this->createBooking($listing, $renterTwo, [
            'start_date' => '2026-12-11',
            'end_date' => '2026-12-13',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Blocked while acceptedBooking is still accepted
        $this->actingAs($owner)
            ->post(route('bookings.accept', $overlappingPending))
            ->assertRedirect(route('bookings.incoming'))
            ->assertSessionHasErrors('booking');
        $this->assertSame(Booking::STATUS_PENDING, $overlappingPending->fresh()->status);

        // Renter cancels the accepted booking
        $this->actingAs($renterOne)
            ->post(route('bookings.cancel', $acceptedBooking))
            ->assertRedirect(route('bookings.index'));
        $this->assertSame(Booking::STATUS_CANCELLED, $acceptedBooking->fresh()->status);

        // Now the overlapping pending booking can be accepted
        $this->actingAs($owner)
            ->post(route('bookings.accept', $overlappingPending))
            ->assertRedirect(route('bookings.incoming'));
        $this->assertSame(Booking::STATUS_ACCEPTED, $overlappingPending->fresh()->status);
    }
}
