<?php

namespace Tests\Feature;

use App\Models\Favorite;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FavoritesPaginationTest extends TestCase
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
            'description' => 'Camera listing for favorites pagination tests.',
            'condition' => 'mint',
            'price_per_day' => 1500.00,
            'status' => 'available',
        ], $overrides));
    }

    private function addFavorite(User $user, Listing $listing): Favorite
    {
        return Favorite::create([
            'user_id' => $user->id,
            'listing_id' => $listing->id,
        ]);
    }

    public function test_favorites_are_paginated_six_per_page_with_page_numbers_and_navigation(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();

        foreach (range(1, 7) as $number) {
            $this->addFavorite(
                $user,
                $this->createListing($owner, ['title' => "Camera {$number}"]),
            );
        }

        $nextPageUrl = null;
        $this->actingAs($user)->get('/favorites')->assertInertia(function (Assert $page) use (&$nextPageUrl) {
            return $page
                ->component('favorites')
                ->where('favorites.per_page', 6)
                ->where('favorites.total', 7)
                ->where('favorites.current_page', 1)
                ->has('favorites.data', 6)
                ->where('favorites.links.1.label', '1')
                ->where('favorites.links.1.active', true)
                ->where('favorites.links.2.label', '2')
                ->where('favorites.links.2.active', false)
                ->where('favorites.next_page_url', function ($url) use (&$nextPageUrl) {
                    $nextPageUrl = $url;

                    return is_string($url) && str_contains($url, 'page=2');
                });
        });

        $this->assertNotNull($nextPageUrl);
        $this->actingAs($user)->get($nextPageUrl)->assertInertia(fn (Assert $page) => $page
            ->where('favorites.current_page', 2)
            ->where('favorites.total', 7)
            ->has('favorites.data', 1)
            ->where('favorites.links.2.active', true)
            ->whereNotNull('favorites.prev_page_url')
            ->whereNull('favorites.next_page_url')
        );
    }

    public function test_fewer_than_six_favorites_and_no_favorites_have_valid_pagination_data(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();

        foreach (range(1, 5) as $number) {
            $this->addFavorite(
                $user,
                $this->createListing($owner, ['title' => "Camera {$number}"]),
            );
        }

        $this->actingAs($user)->get('/favorites')->assertInertia(fn (Assert $page) => $page
            ->where('favorites.per_page', 6)
            ->where('favorites.total', 5)
            ->where('favorites.last_page', 1)
            ->has('favorites.data', 5)
            ->whereNull('favorites.prev_page_url')
            ->whereNull('favorites.next_page_url')
        );

        $user->favorites()->delete();

        $this->actingAs($user)->get('/favorites')->assertInertia(fn (Assert $page) => $page
            ->where('favorites.total', 0)
            ->where('favorites.last_page', 1)
            ->has('favorites.data', 0)
            ->whereNull('favorites.prev_page_url')
            ->whereNull('favorites.next_page_url')
        );
    }

    public function test_removing_the_last_favorite_from_a_later_page_redirects_to_the_previous_available_page(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $targetListing = null;

        foreach (range(1, 7) as $number) {
            $listing = $this->createListing($owner, ['title' => "Camera {$number}"]);
            $this->addFavorite($user, $listing);

            if ($number === 1) {
                $targetListing = $listing;
            }
        }

        $response = $this->actingAs($user)
            ->from(route('favorites.index', ['page' => 2]))
            ->delete(route('favorites.destroy', $targetListing), ['page' => 2]);

        $response->assertRedirect(route('favorites.index'));
        $this->assertDatabaseMissing('favorites', [
            'user_id' => $user->id,
            'listing_id' => $targetListing->id,
        ]);

        $this->actingAs($user)->get('/favorites')->assertInertia(fn (Assert $page) => $page
            ->where('favorites.current_page', 1)
            ->where('favorites.total', 6)
            ->has('favorites.data', 6)
        );
    }

    public function test_archived_and_unavailable_favorites_remain_visible(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $archivedListing = $this->createListing($owner, [
            'title' => 'Archived Camera',
            'archived_at' => now(),
        ]);
        $unavailableListing = $this->createListing($owner, [
            'title' => 'Unavailable Camera',
            'status' => 'unavailable',
        ]);
        $this->addFavorite($user, $archivedListing);
        $this->addFavorite($user, $unavailableListing);

        $this->actingAs($user)->get('/favorites')->assertInertia(fn (Assert $page) => $page
            ->where('favorites.total', 2)
            ->has('favorites.data', 2)
            ->where('favorites.data.0.listing.id', $unavailableListing->id)
            ->where('favorites.data.0.listing.status', 'unavailable')
            ->where('favorites.data.1.listing.id', $archivedListing->id)
            ->whereNotNull('favorites.data.1.listing.archived_at')
        );
    }
}
