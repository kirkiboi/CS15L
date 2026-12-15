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
            ->has('bookings.data', 1)
            ->where('bookings.data.0.id', $booking->id)
            ->where('bookings.data.0.start_date', '2026-12-10')
            ->where('bookings.data.0.end_date', '2026-12-12')
            ->where('bookings.data.0.daily_rate', '1500.00')
            ->where('bookings.data.0.total_price', '4500.00')
            ->where('bookings.data.0.status', Booking::STATUS_PENDING)
            ->where('bookings.data.0.owner.name', 'Camera Owner')
            ->where('bookings.data.0.listing.id', $listing->id)
            ->where('bookings.data.0.listing.title', 'Sony A7 IV Kit')
            ->where('bookings.data.0.listing.is_accessible', true)
            ->where('bookings.data.0.listing.thumbnail', 'listings/sony-a7iv.jpg')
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
            ->has('bookings.data', 1)
            ->where('bookings.data.0.id', $renterBooking->id)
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
            ->has('bookings.data', 3)
            ->where('bookings.data.0.id', $newest->id)
            ->where('bookings.data.1.id', $middle->id)
            ->where('bookings.data.2.id', $oldest->id)
        );
    }

    public function test_bookings_are_paginated_with_page_numbers_and_previous_next_navigation(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        foreach (range(1, 7) as $number) {
            Booking::create([
                'listing_id' => $listing->id,
                'owner_id' => $owner->id,
                'renter_id' => $renter->id,
                'start_date' => '2026-12-'.(10 + $number),
                'end_date' => '2026-12-'.(10 + $number),
                'daily_rate' => '1500.00',
                'total_price' => '1500.00',
                'status' => Booking::STATUS_PENDING,
            ]);
        }

        $nextPageUrl = null;
        $this->actingAs($renter)
            ->get(route('bookings.index'))
            ->assertInertia(function (Assert $page) use (&$nextPageUrl) {
                return $page
                    ->component('bookings/index')
                    ->where('bookings.per_page', 6)
                    ->where('bookings.total', 7)
                    ->where('bookings.current_page', 1)
                    ->has('bookings.data', 6)
                    ->where('bookings.links.1.label', '1')
                    ->where('bookings.links.1.active', true)
                    ->where('bookings.links.2.label', '2')
                    ->where('bookings.links.2.active', false)
                    ->where('bookings.next_page_url', function ($url) use (&$nextPageUrl) {
                        $nextPageUrl = $url;

                        return is_string($url) && str_contains($url, 'page=2');
                    });
            });

        $this->assertNotNull($nextPageUrl);

        $previousPageUrl = null;
        $this->actingAs($renter)
            ->get($nextPageUrl)
            ->assertInertia(function (Assert $page) use (&$previousPageUrl) {
                return $page
                    ->where('bookings.current_page', 2)
                    ->where('bookings.total', 7)
                    ->has('bookings.data', 1)
                    ->where('bookings.links.2.active', true)
                    ->where('bookings.prev_page_url', function ($url) use (&$previousPageUrl) {
                        $previousPageUrl = $url;

                        return is_string($url) && str_contains($url, 'page=1');
                    })
                    ->whereNull('bookings.next_page_url');
            });

        $this->assertNotNull($previousPageUrl);
        $this->actingAs($renter)
            ->get($previousPageUrl)
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookings.current_page', 1)
                ->has('bookings.data', 6)
            );
    }

    public function test_lifecycle_and_listing_information_is_loaded_for_bookings_on_later_pages(): void
    {
        $owner = User::factory()->create(['name' => 'Camera Owner']);
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $deadline = CarbonImmutable::parse('2026-12-09 12:00:00', 'Asia/Manila');
        $renterHandover = CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Manila');
        $ownerHandover = CarbonImmutable::parse('2026-12-10 09:05:00', 'Asia/Manila');
        $returnedAt = CarbonImmutable::parse('2026-12-12 17:30:00', 'Asia/Manila');
        $oldestBooking = null;

        foreach (range(1, 7) as $number) {
            $this->travelTo(CarbonImmutable::parse('2026-12-07 09:00:00', 'Asia/Manila')->addMinutes($number));

            $booking = Booking::create(array_merge([
                'listing_id' => $listing->id,
                'owner_id' => $owner->id,
                'renter_id' => $renter->id,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
                'daily_rate' => '1500.00',
                'total_price' => '4500.00',
                'status' => Booking::STATUS_PENDING,
            ], $number === 1 ? [
                'status' => Booking::STATUS_COMPLETED,
                'payment_status' => Booking::PAYMENT_STATUS_RELEASED,
                'payment_deadline_at' => $deadline,
                'renter_handover_confirmed_at' => $renterHandover,
                'owner_handover_confirmed_at' => $ownerHandover,
                'returned_at' => $returnedAt,
            ] : []));

            if ($number === 1) {
                $oldestBooking = $booking;
                ListingImage::create([
                    'listing_id' => $listing->id,
                    'image_path' => 'listings/sony-a7iv.jpg',
                ]);
            }
        }

        $this->actingAs($renter)
            ->get(route('bookings.index', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/index')
                ->where('bookings.current_page', 2)
                ->where('bookings.total', 7)
                ->has('bookings.data', 1)
                ->where('bookings.data.0.id', $oldestBooking->id)
                ->where('bookings.data.0.start_date', '2026-12-10')
                ->where('bookings.data.0.end_date', '2026-12-12')
                ->where('bookings.data.0.daily_rate', '1500.00')
                ->where('bookings.data.0.total_price', '4500.00')
                ->where('bookings.data.0.status', Booking::STATUS_COMPLETED)
                ->where('bookings.data.0.payment_status', Booking::PAYMENT_STATUS_RELEASED)
                ->where('bookings.data.0.payment_deadline_at', $deadline->toISOString())
                ->where('bookings.data.0.renter_handover_confirmed_at', $renterHandover->toISOString())
                ->where('bookings.data.0.owner_handover_confirmed_at', $ownerHandover->toISOString())
                ->where('bookings.data.0.returned_at', $returnedAt->toISOString())
                ->where('bookings.data.0.owner.name', 'Camera Owner')
                ->where('bookings.data.0.listing.id', $listing->id)
                ->where('bookings.data.0.listing.thumbnail', 'listings/sony-a7iv.jpg')
            );
    }

    public function test_fewer_than_six_bookings_only_have_one_page(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        foreach (range(1, 5) as $number) {
            Booking::create([
                'listing_id' => $listing->id,
                'owner_id' => $owner->id,
                'renter_id' => $renter->id,
                'start_date' => '2026-12-'.(10 + $number),
                'end_date' => '2026-12-'.(10 + $number),
                'daily_rate' => '1500.00',
                'total_price' => '1500.00',
                'status' => Booking::STATUS_PENDING,
            ]);
        }

        $this->actingAs($renter)
            ->get(route('bookings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookings.per_page', 6)
                ->where('bookings.total', 5)
                ->where('bookings.last_page', 1)
                ->has('bookings.data', 5)
                ->whereNull('bookings.prev_page_url')
                ->whereNull('bookings.next_page_url')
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
            ->has('bookings.data', 2)
            ->where('bookings.data.0.listing.title', 'Unavailable Nikon Z6')
            ->where('bookings.data.0.listing.is_archived', false)
            ->where('bookings.data.0.listing.is_accessible', false)
            ->where('bookings.data.1.listing.title', 'Archived Canon R6')
            ->where('bookings.data.1.listing.is_archived', true)
            ->where('bookings.data.1.listing.is_accessible', false)
        );
    }

    public function test_empty_state_is_returned_when_renter_has_no_bookings(): void
    {
        $renter = User::factory()->create();

        $response = $this->actingAs($renter)->get(route('bookings.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/index')
            ->where('bookings.total', 0)
            ->where('bookings.last_page', 1)
            ->has('bookings.data', 0)
        );
    }
}
