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

class MyBookingsTest extends TestCase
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

    public function test_guests_cannot_access_my_bookings_and_are_redirected_to_login(): void
    {
        $response = $this->get(route('bookings.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_unverified_users_cannot_access_my_bookings(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get(route('bookings.index'));

        $response->assertRedirect(route('verification.notice'));
    }

    public function test_authenticated_renter_can_view_their_own_bookings(): void
    {
        $owner = User::factory()->create(['name' => 'Camera Owner']);
        $renter = User::factory()->create();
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

        $response = $this->actingAs($renter)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/index')
            ->has('bookings', 1)
            ->where('bookings.0.id', $booking->id)
            ->where('bookings.0.start_date', '2026-12-10')
            ->where('bookings.0.end_date', '2026-12-12')
            ->where('bookings.0.daily_rate', '1500.00')
            ->where('bookings.0.total_price', '4500.00')
            ->where('bookings.0.status', Booking::STATUS_PENDING)
            ->where('bookings.0.owner.name', 'Camera Owner')
            ->where('bookings.0.listing.id', $listing->id)
            ->where('bookings.0.listing.title', 'Sony A7 IV Kit')
            ->where('bookings.0.listing.is_accessible', true)
            ->where('bookings.0.listing.thumbnail', 'listings/sony-a7iv.jpg')
        );
    }

    public function test_renter_cannot_see_another_renters_or_owned_bookings(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $otherRenter = User::factory()->create();

        $renterOwnedListing = $this->createListing($renter, ['title' => 'Renter Owned Lens']);
        $otherOwnerListing = $this->createListing($owner, ['title' => 'Owner Camera']);

        $renterBooking = Booking::create([
            'listing_id' => $otherOwnerListing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Booking made by another renter
        Booking::create([
            'listing_id' => $otherOwnerListing->id,
            'owner_id' => $owner->id,
            'renter_id' => $otherRenter->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        // Booking where $renter is the owner, not the renter
        Booking::create([
            'listing_id' => $renterOwnedListing->id,
            'owner_id' => $renter->id,
            'renter_id' => $otherRenter->id,
            'start_date' => '2026-12-18',
            'end_date' => '2026-12-19',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $response = $this->actingAs($renter)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/index')
            ->has('bookings', 1)
            ->where('bookings.0.id', $renterBooking->id)
        );
    }

    public function test_bookings_are_sorted_newest_first(): void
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
        $middle = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-12',
            'daily_rate' => '1500.00',
            'total_price' => '1500.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-07 11:00:00', 'Asia/Manila'));
        $newest = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-14',
            'daily_rate' => '1500.00',
            'total_price' => '1500.00',
            'status' => Booking::STATUS_DECLINED,
        ]);

        $response = $this->actingAs($renter)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/index')
            ->has('bookings', 3)
            ->where('bookings.0.id', $newest->id)
            ->where('bookings.1.id', $middle->id)
            ->where('bookings.2.id', $oldest->id)
        );
    }

    public function test_archived_or_unavailable_listings_keep_bookings_visible_without_public_link(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();

        $archivedListing = $this->createListing($owner, [
            'title' => 'Archived Canon R6',
            'archived_at' => now(),
        ]);

        $unavailableListing = $this->createListing($owner, [
            'title' => 'Unavailable Nikon Z6',
            'status' => 'unavailable',
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-07 09:00:00', 'Asia/Manila'));
        Booking::create([
            'listing_id' => $archivedListing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_CANCELLED,
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));
        Booking::create([
            'listing_id' => $unavailableListing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-15',
            'daily_rate' => '1500.00',
            'total_price' => '1500.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $response = $this->actingAs($renter)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/index')
            ->has('bookings', 2)
            ->where('bookings.0.listing.title', 'Unavailable Nikon Z6')
            ->where('bookings.0.listing.is_archived', false)
            ->where('bookings.0.listing.is_accessible', false)
            ->where('bookings.1.listing.title', 'Archived Canon R6')
            ->where('bookings.1.listing.is_archived', true)
            ->where('bookings.1.listing.is_accessible', false)
        );
    }

    public function test_empty_state_is_returned_when_renter_has_no_bookings(): void
    {
        $renter = User::factory()->create();

        $response = $this->actingAs($renter)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/index')
            ->has('bookings', 0)
        );
    }
}
