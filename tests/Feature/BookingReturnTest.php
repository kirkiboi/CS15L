<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingReturnTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{Booking, User, User}
     */
    private function createBooking(
        string $status = Booking::STATUS_ONGOING,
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
            'payment_status' => Booking::PAYMENT_STATUS_PAID,
            'renter_handover_confirmed_at' => CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Manila'),
            'owner_handover_confirmed_at' => CarbonImmutable::parse('2026-12-20 09:05:00', 'Asia/Manila'),
        ], $overrides));

        return [$booking, $owner, $renter];
    }

    public function test_owner_can_confirm_return_and_existing_booking_data_is_preserved(): void
    {
        config(['app.timezone' => 'Asia/Manila']);
        $returnedAt = CarbonImmutable::parse('2026-12-22 17:30:00', 'Asia/Manila');
        $this->travelTo($returnedAt);
        [$booking, $owner] = $this->createBooking();
        $original = $booking->fresh();

        $this->actingAs($owner)
            ->post(route('bookings.owner-return', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $booking->refresh();
        $this->assertSame(Booking::STATUS_COMPLETED, $booking->status);
        $this->assertNotNull($booking->returned_at);
        $this->assertTrue($booking->returned_at->equalTo($returnedAt));
        $this->assertSame($original->listing_id, $booking->listing_id);
        $this->assertSame($original->owner_id, $booking->owner_id);
        $this->assertSame($original->renter_id, $booking->renter_id);
        $this->assertSame($original->start_date->toDateString(), $booking->start_date->toDateString());
        $this->assertSame($original->end_date->toDateString(), $booking->end_date->toDateString());
        $this->assertSame($original->payment_status, $booking->payment_status);
        $this->assertTrue($booking->renter_handover_confirmed_at->equalTo($original->renter_handover_confirmed_at));
        $this->assertTrue($booking->owner_handover_confirmed_at->equalTo($original->owner_handover_confirmed_at));
    }

    public function test_renter_cannot_confirm_return(): void
    {
        [$booking, , $renter] = $this->createBooking();

        $this->actingAs($renter)
            ->post(route('bookings.owner-return', $booking))
            ->assertForbidden();

        $this->assertSame(Booking::STATUS_ONGOING, $booking->fresh()->status);
        $this->assertNull($booking->fresh()->returned_at);
    }

    public function test_non_owner_cannot_confirm_return(): void
    {
        [$booking] = $this->createBooking();
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)
            ->post(route('bookings.owner-return', $booking))
            ->assertForbidden();

        $this->assertNull($booking->fresh()->returned_at);
    }

    public function test_guest_cannot_confirm_return(): void
    {
        [$booking] = $this->createBooking();

        $this->post(route('bookings.owner-return', $booking))
            ->assertRedirect(route('login'));

        $this->assertSame(Booking::STATUS_ONGOING, $booking->fresh()->status);
        $this->assertNull($booking->fresh()->returned_at);
    }

    public function test_non_ongoing_bookings_cannot_be_completed(): void
    {
        foreach ([
            Booking::STATUS_PENDING,
            Booking::STATUS_ACCEPTED,
            Booking::STATUS_CANCELLED,
            Booking::STATUS_EXPIRED,
            Booking::STATUS_DECLINED,
        ] as $status) {
            [$booking, $owner] = $this->createBooking(status: $status);

            $this->actingAs($owner)
                ->post(route('bookings.owner-return', $booking))
                ->assertRedirect(route('bookings.incoming'))
                ->assertSessionHasErrors('booking');

            $this->assertSame($status, $booking->fresh()->status);
            $this->assertNull($booking->fresh()->returned_at);
        }
    }

    public function test_return_requires_both_handover_confirmations(): void
    {
        foreach ([
            ['renter_handover_confirmed_at' => null],
            ['owner_handover_confirmed_at' => null],
        ] as $overrides) {
            [$booking, $owner] = $this->createBooking(overrides: $overrides);

            $this->actingAs($owner)
                ->post(route('bookings.owner-return', $booking))
                ->assertRedirect(route('bookings.incoming'))
                ->assertSessionHasErrors('booking');

            $this->assertSame(Booking::STATUS_ONGOING, $booking->fresh()->status);
            $this->assertNull($booking->fresh()->returned_at);
        }
    }

    public function test_duplicate_return_confirmation_is_rejected_without_changing_timestamp(): void
    {
        [$booking, $owner] = $this->createBooking();

        $this->actingAs($owner)
            ->post(route('bookings.owner-return', $booking))
            ->assertRedirect(route('bookings.incoming'));

        $returnedAt = $booking->fresh()->returned_at;
        $this->actingAs($owner)
            ->post(route('bookings.owner-return', $booking))
            ->assertRedirect(route('bookings.incoming'))
            ->assertSessionHasErrors('booking');

        $this->assertSame(Booking::STATUS_COMPLETED, $booking->fresh()->status);
        $this->assertTrue($booking->fresh()->returned_at->equalTo($returnedAt));
    }

    public function test_return_timestamp_is_included_in_both_booking_lists(): void
    {
        $returnedAt = CarbonImmutable::parse('2026-12-22 17:30:00', 'Asia/Manila');
        [$booking, $owner, $renter] = $this->createBooking(
            status: Booking::STATUS_COMPLETED,
            overrides: ['returned_at' => $returnedAt],
        );

        $this->actingAs($renter)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/index')
                ->where('bookings.data.0.returned_at', $returnedAt->toISOString())
            );

        $this->actingAs($owner)
            ->get(route('bookings.incoming'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/incoming')
                ->where('bookings.data.0.returned_at', $returnedAt->toISOString())
            );
    }
}
