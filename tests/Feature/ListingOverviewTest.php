<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Favorite;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\ListingView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ListingOverviewTest extends TestCase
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
            'description' => 'A full-frame camera for owners and renters.',
            'condition' => 'excellent',
            'price_per_day' => 1500,
            'status' => 'available',
        ], $overrides));
    }

    private function createBooking(Listing $listing, User $renter, string $status): Booking
    {
        return Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $listing->user_id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'daily_rate' => 1500,
            'total_price' => 1500,
            'status' => $status,
        ]);
    }

    public function test_owner_sees_listing_details_and_all_six_listing_scoped_statistics(): void
    {
        $owner = User::factory()->create();
        $renters = User::factory()->count(7)->create();
        $otherOwner = User::factory()->create();
        $listing = $this->createListing($owner);
        $otherListing = $this->createListing($otherOwner, ['title' => 'Other listing']);

        ListingImage::create([
            'listing_id' => $listing->id,
            'image_path' => 'listings/sony-a7.jpg',
        ]);

        foreach ([$renters[0], $renters[1]] as $renter) {
            Favorite::create([
                'user_id' => $renter->id,
                'listing_id' => $listing->id,
            ]);
        }
        Favorite::create([
            'user_id' => $renters[2]->id,
            'listing_id' => $otherListing->id,
        ]);

        foreach ([$renters[0], $renters[1]] as $renter) {
            Conversation::create([
                'listing_id' => $listing->id,
                'owner_id' => $owner->id,
                'renter_id' => $renter->id,
            ]);
        }
        Conversation::create([
            'listing_id' => $otherListing->id,
            'owner_id' => $otherOwner->id,
            'renter_id' => $renters[2]->id,
        ]);

        foreach ([
            'pending',
            Booking::STATUS_ACCEPTED,
            Booking::STATUS_DECLINED,
            Booking::STATUS_CANCELLED,
            Booking::STATUS_EXPIRED,
            Booking::STATUS_ONGOING,
            Booking::STATUS_COMPLETED,
        ] as $index => $status) {
            $this->createBooking($listing, $renters[$index], $status);
        }
        $this->createBooking($otherListing, $renters[0], Booking::STATUS_ACCEPTED);

        foreach ([1, 2] as $index) {
            ListingView::create([
                'listing_id' => $listing->id,
                'user_id' => $renters[$index]->id,
                'session_id' => null,
                'viewed_at' => now()->subHours($index),
            ]);
        }
        ListingView::create([
            'listing_id' => $otherListing->id,
            'user_id' => $renters[3]->id,
            'session_id' => null,
            'viewed_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('listings.overview', $listing))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('listings/overview')
                ->where('listing.id', $listing->id)
                ->where('listing.title', 'Sony A7 IV Kit')
                ->where('listing.description', 'A full-frame camera for owners and renters.')
                ->where('listing.category', 'Camera')
                ->where('listing.pickup_location', 'Makati City')
                ->where('listing.status', 'available')
                ->where('listing.condition', 'excellent')
                ->has('listing.images', 1)
                ->where('listing.images.0.image_path', 'listings/sony-a7.jpg')
                ->where('analytics.views', 2)
                ->where('analytics.favorites', 2)
                ->where('analytics.conversations', 2)
                ->where('analytics.bookings', 7)
                ->where('analytics.acceptedBookings', 1)
                ->where('analytics.completedBookings', 1)
            );

        $this->actingAs($owner)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('listings/show')
                ->missing('analytics')
            );
    }

    public function test_owner_can_open_an_archived_listing_overview_without_recording_a_view(): void
    {
        $owner = User::factory()->create();
        $listing = $this->createListing($owner, ['archived_at' => now()]);

        $this->actingAs($owner)
            ->get(route('listings.overview', $listing))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('listings/overview')
                ->where('listing.id', $listing->id)
                ->where('analytics.views', 0)
            );

        $this->assertDatabaseCount('listing_views', 0);
    }

    public function test_another_authenticated_user_cannot_open_an_owner_listing_overview(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $listing = $this->createListing($owner);

        $this->actingAs($otherUser)
            ->get(route('listings.overview', $listing))
            ->assertForbidden();
    }

    public function test_guest_cannot_open_an_owner_listing_overview(): void
    {
        $listing = $this->createListing(User::factory()->create());

        $this->get(route('listings.overview', $listing))
            ->assertRedirect(route('login'));
    }
}
