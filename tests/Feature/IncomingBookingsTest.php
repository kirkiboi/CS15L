<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IncomingBookingsTest extends TestCase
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

    public function test_guests_cannot_access_incoming_bookings_and_are_redirected_to_login(): void
    {
        $response = $this->get(route('bookings.incoming'));

        $response->assertRedirect(route('login'));
    }

    public function test_unverified_users_cannot_access_incoming_bookings(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get(route('bookings.incoming'));

        $response->assertRedirect(route('verification.notice'));
    }

    public function test_authenticated_owner_can_view_incoming_booking_details(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create(['name' => 'Juan Renter']);
        $listing = $this->createListing($owner);
        ListingImage::create([
            'listing_id' => $listing->id,
            'image_path' => 'listings/sony-a7iv.jpg',
        ]);

        $booking = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $response = $this->actingAs($owner)->get(route('bookings.incoming'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/incoming')
            ->has('bookings', 1)
            ->where('bookings.0.id', $booking->id)
            ->where('bookings.0.start_date', '2026-12-10')
            ->where('bookings.0.end_date', '2026-12-12')
            ->where('bookings.0.daily_rate', '1500.00')
            ->where('bookings.0.total_price', '4500.00')
            ->where('bookings.0.status', Booking::STATUS_PENDING)
            ->where('bookings.0.created_at', $booking->created_at?->toISOString())
            ->where('bookings.0.renter.id', $renter->id)
            ->where('bookings.0.renter.name', 'Juan Renter')
            ->missing('bookings.0.renter.email')
            ->where('bookings.0.listing.id', $listing->id)
            ->where('bookings.0.listing.title', 'Sony A7 IV Kit')
            ->where('bookings.0.listing.brand', 'Sony')
            ->where('bookings.0.listing.model', 'A7 IV')
            ->where('bookings.0.listing.thumbnail', 'listings/sony-a7iv.jpg')
        );
    }

    public function test_owner_only_sees_their_own_incoming_bookings_and_not_other_owners_or_rental_bookings(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $renter = User::factory()->create();

        $ownerListing = $this->createListing($owner, ['title' => 'Owner Camera']);
        $otherOwnerListing = $this->createListing($otherOwner, ['title' => 'Other Owner Camera']);

        $incomingBooking = Booking::create([
            'listing_id' => $ownerListing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Another owner's incoming booking
        Booking::create([
            'listing_id' => $otherOwnerListing->id,
            'owner_id' => $otherOwner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-13',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        // Booking where $owner is the renter, not the owner
        Booking::create([
            'listing_id' => $otherOwnerListing->id,
            'owner_id' => $otherOwner->id,
            'renter_id' => $owner->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $response = $this->actingAs($owner)->get(route('bookings.incoming'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/incoming')
            ->has('bookings', 1)
            ->where('bookings.0.id', $incomingBooking->id)
        );
    }

    public function test_incoming_bookings_are_sorted_newest_first_with_deterministic_secondary_order(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $this->travelTo(CarbonImmutable::parse('2026-12-07 09:00:00', 'Asia/Manila'));
        $oldest = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-10',
            'daily_rate' => '1500.00',
            'total_price' => '1500.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));
        $sameTimestampFirst = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-12',
            'daily_rate' => '1500.00',
            'total_price' => '1500.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $sameTimestampSecond = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-14',
            'daily_rate' => '1500.00',
            'total_price' => '1500.00',
            'status' => Booking::STATUS_DECLINED,
        ]);

        $response = $this->actingAs($owner)->get(route('bookings.incoming'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/incoming')
            ->has('bookings', 3)
            ->where('bookings.0.id', $sameTimestampSecond->id)
            ->where('bookings.1.id', $sameTimestampFirst->id)
            ->where('bookings.2.id', $oldest->id)
        );
    }

    public function test_empty_state_is_returned_when_owner_has_no_incoming_bookings(): void
    {
        $owner = User::factory()->create();

        $response = $this->actingAs($owner)->get(route('bookings.incoming'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/incoming')
            ->has('bookings', 0)
        );
    }

    public function test_incoming_bookings_passes_application_timezone_today_and_allows_declining_expired_requests(): void
    {
        // 2026-12-14 01:00 Asia/Manila is still 2026-12-13 17:00 UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 01:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $sameDayBooking = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-15',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $pastBooking = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-13',
            'end_date' => '2026-12-14',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->actingAs($owner)
            ->get(route('bookings.incoming'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/incoming')
                ->where('today', '2026-12-14')
                ->has('bookings', 2)
            );

        $this->actingAs($owner)
            ->post(route('bookings.decline', $sameDayBooking))
            ->assertRedirect(route('bookings.incoming'));
        $this->assertSame(Booking::STATUS_DECLINED, $sameDayBooking->fresh()->status);

        $this->actingAs($owner)
            ->post(route('bookings.decline', $pastBooking))
            ->assertRedirect(route('bookings.incoming'));
        $this->assertSame(Booking::STATUS_DECLINED, $pastBooking->fresh()->status);
    }
}
