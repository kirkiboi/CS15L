<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BrowsePaginationTest extends TestCase
{
    use RefreshDatabase;

    private function createListing(
        User $owner,
        string $title,
        string $location = 'Makati City',
        string $brand = 'Sony',
    ): Listing
    {
        return Listing::create([
            'user_id' => $owner->id,
            'title' => $title,
            'brand' => $brand,
            'model' => 'A7 IV',
            'category' => 'Camera',
            'pickup_location' => $location,
            'description' => 'Camera listing for browse pagination tests.',
            'condition' => 'mint',
            'price_per_day' => 1500.00,
            'status' => 'available',
        ]);
    }

    public function test_browse_displays_six_listings_per_page_and_previous_next_navigation_works(): void
    {
        $owner = User::factory()->create();

        foreach (range(1, 7) as $number) {
            $this->createListing($owner, "Camera {$number}");
        }

        $nextPageUrl = null;
        $this->get('/')->assertInertia(function (Assert $page) use (&$nextPageUrl) {
            return $page
                ->component('browse')
                ->where('listings.per_page', 6)
                ->where('listings.total', 7)
                ->where('listings.current_page', 1)
                ->has('listings.data', 6)
                ->whereNull('listings.prev_page_url')
                ->where('listings.next_page_url', function ($url) use (&$nextPageUrl) {
                    $nextPageUrl = $url;

                    return is_string($url) && str_contains($url, 'page=2');
                });
        });

        $this->assertNotNull($nextPageUrl);

        $previousPageUrl = null;
        $this->get($nextPageUrl)->assertInertia(function (Assert $page) use (&$previousPageUrl) {
            return $page
                ->component('browse')
                ->where('listings.current_page', 2)
                ->has('listings.data', 1)
                ->where('listings.prev_page_url', function ($url) use (&$previousPageUrl) {
                    $previousPageUrl = $url;

                    return is_string($url) && str_contains($url, 'page=1');
                })
                ->whereNull('listings.next_page_url');
        });

        $this->assertNotNull($previousPageUrl);

        $this->get($previousPageUrl)->assertInertia(fn (Assert $page) => $page
            ->where('listings.current_page', 1)
            ->has('listings.data', 6)
        );
    }

    public function test_keyword_filter_is_preserved_when_navigating_pages(): void
    {
        $owner = User::factory()->create();

        foreach (range(1, 7) as $number) {
            $this->createListing($owner, "Sony Camera {$number}");
        }
        $this->createListing($owner, 'Canon Camera', 'Makati City', 'Canon');

        $nextPageUrl = null;
        $this->get('/?search=Sony')->assertInertia(function (Assert $page) use (&$nextPageUrl) {
            return $page
                ->where('listings.total', 7)
                ->where('search', 'Sony')
                ->where('listings.next_page_url', function ($url) use (&$nextPageUrl) {
                    $nextPageUrl = $url;

                    return is_string($url) && str_contains($url, 'search=Sony');
                });
        });

        $this->assertNotNull($nextPageUrl);
        $this->get($nextPageUrl)->assertInertia(fn (Assert $page) => $page
            ->where('search', 'Sony')
            ->where('listings.current_page', 2)
            ->has('listings.data', 1)
        );
    }

    public function test_location_filter_is_preserved_when_navigating_pages(): void
    {
        $owner = User::factory()->create();

        foreach (range(1, 7) as $number) {
            $this->createListing($owner, "Camera {$number}", 'Makati City');
        }
        $this->createListing($owner, 'Camera in Cebu', 'Cebu City');

        $nextPageUrl = null;
        $this->get('/?location=Makati')->assertInertia(function (Assert $page) use (&$nextPageUrl) {
            return $page
                ->where('listings.total', 7)
                ->where('location', 'Makati')
                ->where('listings.next_page_url', function ($url) use (&$nextPageUrl) {
                    $nextPageUrl = $url;

                    return is_string($url) && str_contains($url, 'location=Makati');
                });
        });

        $this->assertNotNull($nextPageUrl);
        $this->get($nextPageUrl)->assertInertia(fn (Assert $page) => $page
            ->where('location', 'Makati')
            ->where('listings.current_page', 2)
            ->has('listings.data', 1)
        );
    }

    public function test_fewer_than_six_or_no_matching_listings_are_handled_without_extra_pages(): void
    {
        $owner = User::factory()->create();
        $this->createListing($owner, 'Sony Camera 1', 'Makati City');
        $this->createListing($owner, 'Sony Camera 2', 'Makati City');
        $this->createListing($owner, 'Sony Camera 3', 'Makati City');
        $this->createListing($owner, 'Sony Camera in Cebu', 'Cebu City');

        $this->get('/?search=Sony&location=Makati')->assertInertia(fn (Assert $page) => $page
            ->where('listings.total', 3)
            ->where('listings.last_page', 1)
            ->has('listings.data', 3)
            ->whereNull('listings.next_page_url')
        );

        $this->get('/?search=Unavailable')->assertInertia(fn (Assert $page) => $page
            ->where('listings.total', 0)
            ->where('listings.last_page', 1)
            ->has('listings.data', 0)
            ->whereNull('listings.next_page_url')
        );
    }
}
