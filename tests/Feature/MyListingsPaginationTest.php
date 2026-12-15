<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MyListingsPaginationTest extends TestCase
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
            'description' => 'Camera listing for My Listings pagination tests.',
            'condition' => 'mint',
            'price_per_day' => 1500.00,
            'status' => 'available',
        ], $overrides));
    }

    public function test_my_listings_paginates_six_owned_active_listings_and_preserves_listing_data(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $firstListing = null;

        foreach (range(1, 7) as $number) {
            $listing = $this->createListing($owner, [
                'title' => "Camera {$number}",
                'price_per_day' => 1000 + $number,
            ]);

            if ($number === 1) {
                $firstListing = $listing;
                ListingImage::create([
                    'listing_id' => $listing->id,
                    'image_path' => 'listings/camera-1.jpg',
                ]);
            }
        }

        $this->createListing($owner, [
            'title' => 'Archived Camera',
            'archived_at' => now(),
        ]);
        $this->createListing($otherOwner, ['title' => 'Another Owner Camera']);

        $nextPageUrl = null;
        $this->actingAs($owner)
            ->get(route('listings.index'))
            ->assertInertia(function (Assert $page) use (&$nextPageUrl) {
                return $page
                    ->component('listings/index')
                    ->where('listings.per_page', 6)
                    ->where('listings.total', 7)
                    ->where('listings.current_page', 1)
                    ->where('archivedCount', 1)
                    ->has('listings.data', 6)
                    ->where('listings.links.1.label', '1')
                    ->where('listings.links.1.active', true)
                    ->where('listings.links.2.label', '2')
                    ->where('listings.links.2.active', false)
                    ->where('listings.next_page_url', function ($url) use (&$nextPageUrl) {
                        $nextPageUrl = $url;

                        return is_string($url) && str_contains($url, 'page=2');
                    });
            });

        $this->assertNotNull($nextPageUrl);

        $previousPageUrl = null;
        $this->actingAs($owner)
            ->get($nextPageUrl)
            ->assertInertia(function (Assert $page) use (&$previousPageUrl, $firstListing) {
                return $page
                    ->where('listings.current_page', 2)
                    ->where('listings.total', 7)
                    ->has('listings.data', 1)
                    ->where('listings.data.0.id', $firstListing->id)
                    ->where('listings.data.0.user_id', $firstListing->user_id)
                    ->where('listings.data.0.title', 'Camera 1')
                    ->where('listings.data.0.price_per_day', 1001)
                    ->where('listings.data.0.images.0.image_path', 'listings/camera-1.jpg')
                    ->where('listings.links.2.active', true)
                    ->where('listings.prev_page_url', function ($url) use (&$previousPageUrl) {
                        $previousPageUrl = $url;

                        return is_string($url) && str_contains($url, 'page=1');
                    })
                    ->whereNull('listings.next_page_url');
            });

        $this->assertNotNull($previousPageUrl);
        $this->actingAs($owner)
            ->get($previousPageUrl)
            ->assertInertia(fn (Assert $page) => $page
                ->where('listings.current_page', 1)
                ->has('listings.data', 6)
            );
    }

    public function test_fewer_than_six_and_no_owned_active_listings_are_handled_correctly(): void
    {
        $owner = User::factory()->create();

        foreach (range(1, 5) as $number) {
            $this->createListing($owner, ['title' => "Camera {$number}"]);
        }

        $this->actingAs($owner)
            ->get(route('listings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('listings.per_page', 6)
                ->where('listings.total', 5)
                ->where('listings.last_page', 1)
                ->has('listings.data', 5)
                ->whereNull('listings.prev_page_url')
                ->whereNull('listings.next_page_url')
            );

        Listing::query()->where('user_id', $owner->id)->delete();

        $this->actingAs($owner)
            ->get(route('listings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('listings.total', 0)
                ->where('listings.last_page', 1)
                ->has('listings.data', 0)
                ->whereNull('listings.prev_page_url')
                ->whereNull('listings.next_page_url')
            );
    }

    public function test_listing_edit_and_archive_actions_remain_available(): void
    {
        $owner = User::factory()->create();
        $listing = $this->createListing($owner);

        $this->actingAs($owner)
            ->get(route('listings.edit', $listing))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('listings/edit')
                ->where('listing.id', $listing->id)
            );

        $this->actingAs($owner)
            ->put(route('listings.update', $listing), [
                'title' => 'Updated Camera Kit',
                'brand' => 'Sony',
                'model' => 'A7 IV',
                'category' => 'Camera',
                'pickup_location' => 'Makati City',
                'description' => 'Updated camera description.',
                'condition' => 'excellent',
                'price_per_day' => 1800,
                'status' => 'available',
            ])
            ->assertRedirect(route('listings.index'));

        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'title' => 'Updated Camera Kit',
            'price_per_day' => '1800.00',
        ]);

        $this->actingAs($owner)
            ->post(route('listings.archive', $listing))
            ->assertRedirect(route('listings.index'));

        $this->assertNotNull($listing->fresh()->archived_at);
        $this->actingAs($owner)
            ->get(route('listings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('listings.total', 0)
                ->where('archivedCount', 1)
                ->has('listings.data', 0)
            );
    }
}
