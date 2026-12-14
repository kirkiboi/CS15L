<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookingModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_bookings_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('bookings', [
            'id',
            'listing_id',
            'owner_id',
            'renter_id',
            'start_date',
            'end_date',
            'daily_rate',
            'total_price',
            'status',
            'payment_status',
            'payment_deadline_at',
            'renter_handover_confirmed_at',
            'owner_handover_confirmed_at',
            'returned_at',
            'created_at',
            'updated_at',
        ]));
    }

    public function test_booking_belongs_to_listing_owner_and_renter_with_casts_and_default_status(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();

        $listing = Listing::create([
            'user_id' => $owner->id,
            'title' => 'Sony A7 IV Kit',
            'brand' => 'Sony',
            'model' => 'A7 IV',
            'category' => 'Camera',
            'pickup_location' => 'Makati City',
            'description' => 'Full frame mirrorless camera.',
            'condition' => 'Like New',
            'price_per_day' => 1500.00,
            'status' => 'available',
        ]);

        $booking = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'daily_rate' => 1500.00,
            'total_price' => 4500.00,
        ]);

        $booking->refresh();

        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        $this->assertSame(Booking::PAYMENT_STATUS_UNPAID, $booking->payment_status);
        $this->assertNull($booking->payment_deadline_at);
        $this->assertNull($booking->renter_handover_confirmed_at);
        $this->assertNull($booking->owner_handover_confirmed_at);
        $this->assertNull($booking->returned_at);
        $this->assertTrue($booking->isPending());
        $this->assertFalse($booking->isAccepted());
        $this->assertFalse($booking->isDeclined());
        $this->assertFalse($booking->isCancelled());
        $this->assertFalse($booking->isExpired());
        $this->assertFalse($booking->isOngoing());
        $this->assertFalse($booking->isCompleted());

        $this->assertInstanceOf(CarbonImmutable::class, $booking->start_date);
        $this->assertInstanceOf(CarbonImmutable::class, $booking->end_date);
        $this->assertSame('2026-12-10', $booking->start_date->toDateString());
        $this->assertSame('2026-12-12', $booking->end_date->toDateString());
        $this->assertSame('1500.00', $booking->daily_rate);
        $this->assertSame('4500.00', $booking->total_price);

        $this->assertTrue($booking->listing->is($listing));
        $this->assertTrue($booking->owner->is($owner));
        $this->assertTrue($booking->renter->is($renter));

        $this->assertCount(1, $owner->ownedBookings);
        $this->assertTrue($owner->ownedBookings->first()->is($booking));

        $this->assertCount(1, $renter->rentalBookings);
        $this->assertTrue($renter->rentalBookings->first()->is($booking));

        $this->assertCount(1, $listing->bookings);
        $this->assertTrue($listing->bookings->first()->is($booking));
        $this->assertSame('available', $listing->fresh()->status);
    }

    public function test_listing_can_have_multiple_bookings_and_users_can_have_multiple_bookings(): void
    {
        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();

        $listing = Listing::create([
            'user_id' => $owner->id,
            'title' => 'Canon R5',
            'brand' => 'Canon',
            'model' => 'EOS R5',
            'category' => 'Camera',
            'pickup_location' => 'Quezon City',
            'description' => '8K mirrorless camera.',
            'condition' => 'Good',
            'price_per_day' => 2000.00,
            'status' => 'available',
        ]);

        Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renterOne->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-17',
            'daily_rate' => 2000.00,
            'total_price' => 6000.00,
        ]);

        Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renterOne->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-18',
            'daily_rate' => 2000.00,
            'total_price' => 8000.00,
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renterTwo->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'daily_rate' => 2000.00,
            'total_price' => 4000.00,
            'status' => Booking::STATUS_DECLINED,
        ]);

        $this->assertCount(3, $listing->bookings);
        $this->assertCount(3, $owner->ownedBookings);
        $this->assertCount(2, $renterOne->rentalBookings);
        $this->assertCount(1, $renterTwo->rentalBookings);
        $this->assertSame('available', $listing->fresh()->status);
    }

    public function test_booking_supports_all_lifecycle_and_payment_statuses_and_datetime_casts(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();

        $listing = Listing::create([
            'user_id' => $owner->id,
            'title' => 'Fujifilm X-T5',
            'brand' => 'Fujifilm',
            'model' => 'X-T5',
            'category' => 'Camera',
            'pickup_location' => 'Pasig City',
            'description' => 'APS-C mirrorless camera.',
            'condition' => 'Mint',
            'price_per_day' => 1200.00,
            'status' => 'available',
        ]);

        $this->assertSame([
            'pending',
            'accepted',
            'declined',
            'cancelled',
            'expired',
            'ongoing',
            'completed',
        ], Booking::STATUSES);

        $this->assertSame([
            'unpaid',
            'pending',
            'paid',
            'held',
            'release_pending',
            'released',
            'failed',
            'refunded',
        ], Booking::PAYMENT_STATUSES);

        $booking = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'daily_rate' => 1200.00,
            'total_price' => 3600.00,
            'status' => Booking::STATUS_ONGOING,
            'payment_status' => Booking::PAYMENT_STATUS_HELD,
            'payment_deadline_at' => '2026-12-15 12:00:00',
            'renter_handover_confirmed_at' => '2026-12-20 09:00:00',
            'owner_handover_confirmed_at' => '2026-12-20 09:05:00',
            'returned_at' => '2026-12-22 18:00:00',
        ]);

        $booking->refresh();

        $this->assertTrue($booking->isOngoing());
        $this->assertSame(Booking::PAYMENT_STATUS_HELD, $booking->payment_status);
        $this->assertInstanceOf(CarbonImmutable::class, $booking->payment_deadline_at);
        $this->assertInstanceOf(CarbonImmutable::class, $booking->renter_handover_confirmed_at);
        $this->assertInstanceOf(CarbonImmutable::class, $booking->owner_handover_confirmed_at);
        $this->assertInstanceOf(CarbonImmutable::class, $booking->returned_at);

        $booking->update(['status' => Booking::STATUS_EXPIRED]);
        $this->assertTrue($booking->fresh()->isExpired());

        $booking->update(['status' => Booking::STATUS_COMPLETED]);
        $this->assertTrue($booking->fresh()->isCompleted());
    }
}
