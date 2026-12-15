<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingView;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingViewTrackingTest extends TestCase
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
            'description' => 'Camera listing for view tracking tests.',
            'condition' => 'mint',
            'price_per_day' => 1500,
            'status' => 'available',
        ], $overrides));
    }

    public function test_guest_view_uses_session_id_and_repeats_only_after_the_rolling_24_hour_window(): void
    {
        $listing = $this->createListing(User::factory()->create());
        $start = CarbonImmutable::parse('2026-12-15 12:00:00', 'Asia/Manila');
        $this->travelTo($start);

        $this->get(route('listings.show', $listing))->assertOk();

        $view = ListingView::query()->sole();
        $this->assertNull($view->user_id);
        $this->assertNotEmpty($view->session_id);
        $this->assertSame($start->toDateTimeString(), $view->viewed_at->toDateTimeString());
        $this->withCookie((string) config('session.cookie'), $view->session_id);

        $this->travelTo($start->addHours(23));
        $this->get(route('listings.show', $listing))->assertOk();
        $this->assertDatabaseCount('listing_views', 1);

        $this->travelTo($start->addHours(24));
        $this->get(route('listings.show', $listing))->assertOk();
        $this->assertDatabaseCount('listing_views', 2);

        $anotherSessionId = str_repeat('b', 40);
        $this->withCookie((string) config('session.cookie'), $anotherSessionId);
        $this->get(route('listings.show', $listing))->assertOk();
        $this->assertDatabaseCount('listing_views', 3);
        $this->assertDatabaseHas('listing_views', [
            'listing_id' => $listing->id,
            'session_id' => $anotherSessionId,
        ]);
    }

    public function test_authenticated_viewers_are_identified_independently_and_owner_views_are_ignored(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $anotherViewer = User::factory()->create();
        $listing = $this->createListing($owner);

        $this->actingAs($viewer)
            ->get(route('listings.show', $listing))
            ->assertOk();

        $view = ListingView::query()->sole();
        $this->assertSame($viewer->id, $view->user_id);
        $this->assertNull($view->session_id);

        $this->actingAs($viewer)
            ->get(route('listings.show', $listing))
            ->assertOk();
        $this->assertDatabaseCount('listing_views', 1);

        $this->actingAs($anotherViewer)
            ->get(route('listings.show', $listing))
            ->assertOk();
        $this->assertDatabaseCount('listing_views', 2);

        $this->actingAs($owner)
            ->get(route('listings.show', $listing))
            ->assertOk();
        $this->assertDatabaseCount('listing_views', 2);
    }

    public function test_archived_and_missing_public_listings_do_not_record_views(): void
    {
        $owner = User::factory()->create();
        $archivedListing = $this->createListing($owner, ['archived_at' => now()]);

        $this->get(route('listings.show', $archivedListing))->assertNotFound();
        $this->get('/listings/999999')->assertNotFound();

        $this->assertDatabaseCount('listing_views', 0);
    }
}
