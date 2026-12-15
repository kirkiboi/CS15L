<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingHandoverTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{Booking, User, User}
     */
    private function createBooking(
        string $status = Booking::STATUS_ACCEPTED,
        string $bookingPaymentStatus = Booking::PAYMENT_STATUS_PAID,
        string $paymentStatus = Payment::STATUS_PAID,
        array $overrides = [],
    ): array {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = Listing::create([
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
        ]);

        $booking = Booking::create(array_merge([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => $status,
            'payment_status' => $bookingPaymentStatus,
        ], $overrides));

        Payment::create([
            'booking_id' => $booking->id,
            'provider' => Payment::PROVIDER_PAYMONGO,
            'checkout_session_id' => 'cs_handover_'.$booking->id,
            'amount' => '4500.00',
            'currency' => Payment::CURRENCY_PHP,
            'status' => $paymentStatus,
            'paid_at' => $paymentStatus === Payment::STATUS_PAID ? CarbonImmutable::now() : null,
        ]);

        return [$booking, $owner, $renter];
    }

    public function test_renter_can_confirm_handover_without_starting_rental_until_owner_confirms(): void
    {
        [$booking, $owner, $renter] = $this->createBooking();

        $this->actingAs($renter)
            ->post(route('bookings.renter-handover', $booking))
            ->assertRedirect(route('bookings.index'));

        $booking->refresh();
        $this->assertNotNull($booking->renter_handover_confirmed_at);
        $this->assertNull($booking->owner_handover_confirmed_at);
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->status);
    }

    public function test_owner_can_confirm_handover_without_starting_rental_until_renter_confirms(): void
    {
        [$booking, $owner] = $this->createBooking();

        $this->actingAs($owner)
            ->post(route('bookings.owner-handover', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $booking->refresh();
        $this->assertNull($booking->renter_handover_confirmed_at);
        $this->assertNotNull($booking->owner_handover_confirmed_at);
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->status);
    }

    public function test_second_party_confirmation_transitions_booking_to_ongoing(): void
    {
        [$booking, $owner, $renter] = $this->createBooking();

        $this->actingAs($renter)
            ->post(route('bookings.renter-handover', $booking))
            ->assertRedirect(route('bookings.index'));

        $renterConfirmedAt = $booking->fresh()->renter_handover_confirmed_at;

        $this->actingAs($owner)
            ->post(route('bookings.owner-handover', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $booking->refresh();
        $this->assertSame(Booking::STATUS_ONGOING, $booking->status);
        $this->assertTrue($booking->renter_handover_confirmed_at->equalTo($renterConfirmedAt));
        $this->assertNotNull($booking->owner_handover_confirmed_at);
    }

    public function test_each_party_is_forbidden_from_confirming_for_the_other_party(): void
    {
        [$booking, $owner, $renter] = $this->createBooking();

        $this->actingAs($renter)
            ->post(route('bookings.owner-handover', $booking))
            ->assertForbidden();

        $this->actingAs($owner)
            ->post(route('bookings.renter-handover', $booking))
            ->assertForbidden();

        $this->assertNull($booking->fresh()->renter_handover_confirmed_at);
        $this->assertNull($booking->fresh()->owner_handover_confirmed_at);
    }

    public function test_guests_cannot_confirm_either_handover(): void
    {
        [$booking] = $this->createBooking();

        $this->post(route('bookings.renter-handover', $booking))
            ->assertRedirect(route('login'));
        $this->post(route('bookings.owner-handover', $booking))
            ->assertRedirect(route('login'));

        $this->assertNull($booking->fresh()->renter_handover_confirmed_at);
        $this->assertNull($booking->fresh()->owner_handover_confirmed_at);
    }

    public function test_unpaid_pending_failed_and_refunded_payments_cannot_confirm_handover(): void
    {
        $paymentCases = [
            [Booking::PAYMENT_STATUS_UNPAID, Payment::STATUS_PENDING],
            [Booking::PAYMENT_STATUS_PENDING, Payment::STATUS_PENDING],
            [Booking::PAYMENT_STATUS_FAILED, Payment::STATUS_FAILED],
            [Booking::PAYMENT_STATUS_REFUNDED, Payment::STATUS_REFUNDED],
        ];

        foreach ($paymentCases as [$bookingPaymentStatus, $paymentStatus]) {
            [$booking, , $renter] = $this->createBooking(
                bookingPaymentStatus: $bookingPaymentStatus,
                paymentStatus: $paymentStatus,
            );

            $this->actingAs($renter)
                ->post(route('bookings.renter-handover', $booking))
                ->assertRedirect(route('bookings.index'))
                ->assertSessionHasErrors('booking');

            $this->assertNull($booking->fresh()->renter_handover_confirmed_at);
            $this->assertSame(Booking::STATUS_ACCEPTED, $booking->fresh()->status);
        }
    }

    public function test_booking_payment_status_alone_is_not_enough_without_a_paid_payment_record(): void
    {
        [$booking, , $renter] = $this->createBooking(
            paymentStatus: Payment::STATUS_PENDING,
        );

        $this->actingAs($renter)
            ->post(route('bookings.renter-handover', $booking))
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHasErrors('booking');

        $this->assertNull($booking->fresh()->renter_handover_confirmed_at);
    }

    public function test_declined_cancelled_and_expired_bookings_cannot_confirm_handover(): void
    {
        foreach ([
            Booking::STATUS_DECLINED,
            Booking::STATUS_CANCELLED,
            Booking::STATUS_EXPIRED,
        ] as $status) {
            [$booking, , $renter] = $this->createBooking(status: $status);

            $this->actingAs($renter)
                ->post(route('bookings.renter-handover', $booking))
                ->assertRedirect(route('bookings.index'))
                ->assertSessionHasErrors('booking');

            $this->assertSame($status, $booking->fresh()->status);
            $this->assertNull($booking->fresh()->renter_handover_confirmed_at);
        }
    }

    public function test_duplicate_confirmation_is_rejected_without_changing_the_existing_timestamp(): void
    {
        $confirmedAt = CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Manila');
        [$booking, , $renter] = $this->createBooking(overrides: [
            'renter_handover_confirmed_at' => $confirmedAt,
        ]);

        $this->actingAs($renter)
            ->post(route('bookings.renter-handover', $booking))
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHasErrors('booking');

        $this->assertTrue($booking->fresh()->renter_handover_confirmed_at->equalTo($confirmedAt));
        $this->assertNull($booking->fresh()->owner_handover_confirmed_at);
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->fresh()->status);
    }

    public function test_existing_other_party_timestamp_is_preserved_when_booking_starts(): void
    {
        $renterConfirmedAt = CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Manila');
        [$booking, $owner] = $this->createBooking(overrides: [
            'renter_handover_confirmed_at' => $renterConfirmedAt,
        ]);

        $this->actingAs($owner)
            ->post(route('bookings.owner-handover', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $booking->refresh();
        $this->assertSame(Booking::STATUS_ONGOING, $booking->status);
        $this->assertTrue($booking->renter_handover_confirmed_at->equalTo($renterConfirmedAt));
        $this->assertNotNull($booking->owner_handover_confirmed_at);
    }

    public function test_my_and_incoming_bookings_include_both_handover_timestamps(): void
    {
        $renterConfirmedAt = CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Manila');
        $ownerConfirmedAt = CarbonImmutable::parse('2026-12-20 09:05:00', 'Asia/Manila');
        [$booking, $owner, $renter] = $this->createBooking(overrides: [
            'renter_handover_confirmed_at' => $renterConfirmedAt,
            'owner_handover_confirmed_at' => $ownerConfirmedAt,
        ]);

        $this->actingAs($renter)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/index')
                ->where('bookings.data.0.renter_handover_confirmed_at', $renterConfirmedAt->toISOString())
                ->where('bookings.data.0.owner_handover_confirmed_at', $ownerConfirmedAt->toISOString())
            );

        $this->actingAs($owner)
            ->get(route('bookings.incoming'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/incoming')
                ->where('bookings.data.0.renter_handover_confirmed_at', $renterConfirmedAt->toISOString())
                ->where('bookings.data.0.owner_handover_confirmed_at', $ownerConfirmedAt->toISOString())
            );
    }
}
