<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RentalRequestPageTest extends TestCase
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

    private function establishTwoWayConversation(Listing $listing, User $renter): void
    {
        $conversation = Conversation::create([
            'listing_id' => $listing->id,
            'owner_id' => $listing->user_id,
            'renter_id' => $renter->id,
        ]);

        $conversation->messages()->create([
            'sender_id' => $renter->id,
            'body' => 'Hi, is this available?',
        ]);

        $conversation->messages()->create([
            'sender_id' => $listing->user_id,
            'body' => 'Yes, it is!',
        ]);
    }

    public function test_authenticated_verified_renter_can_access_rental_request_page_for_available_listing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00', 'Asia/Manila'));

        $owner = User::factory()->create(['name' => 'Maria Owner']);
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renter);
        ListingImage::create([
            'listing_id' => $listing->id,
            'image_path' => 'listings/sony-a7iv.jpg',
        ]);

        $response = $this->actingAs($renter)->get(route('listings.bookings.create', $listing));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/create')
            ->where('today', '2026-12-07')
            ->where('listing.id', $listing->id)
            ->where('listing.title', 'Sony A7 IV Kit')
            ->where('listing.brand', 'Sony')
            ->where('listing.model', 'A7 IV')
            ->where('listing.pickup_location', 'Makati City')
            ->where('listing.price_per_day', '1500.00')
            ->where('listing.status', 'available')
            ->where('listing.thumbnail', 'listings/sony-a7iv.jpg')
            ->where('listing.owner.name', 'Maria Owner')
        );
    }

    public function test_guest_is_redirected_to_login_when_accessing_rental_request_page(): void
    {
        $owner = User::factory()->create();
        $listing = $this->createListing($owner);

        $response = $this->get(route('listings.bookings.create', $listing));

        $response->assertRedirect(route('login'));
    }

    public function test_unverified_user_cannot_access_rental_request_page(): void
    {
        $owner = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $listing = $this->createListing($owner);

        $response = $this->actingAs($unverified)->get(route('listings.bookings.create', $listing));

        $response->assertRedirect(route('verification.notice'));
    }

    public function test_listing_owner_cannot_access_rental_request_page_for_their_own_listing(): void
    {
        $owner = User::factory()->create();
        $listing = $this->createListing($owner);

        $response = $this->actingAs($owner)->get(route('listings.bookings.create', $listing));

        $response->assertForbidden();
    }

    public function test_archived_listing_cannot_be_used_to_access_rental_request_page(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner, ['archived_at' => now()]);

        $response = $this->actingAs($renter)->get(route('listings.bookings.create', $listing));

        $response->assertNotFound();
    }

    public function test_unavailable_listing_cannot_be_used_to_access_rental_request_page(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner, ['status' => 'unavailable']);

        $response = $this->actingAs($renter)->get(route('listings.bookings.create', $listing));

        $response->assertForbidden();
    }

    public function test_non_existent_listing_returns_404_on_rental_request_page(): void
    {
        $renter = User::factory()->create();

        $response = $this->actingAs($renter)->get('/listings/999999/bookings/create');

        $response->assertNotFound();
    }

    public function test_valid_rental_form_submission_creates_pending_booking_via_existing_backend(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08 01:30:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner, ['price_per_day' => 1750.50]);
        $this->establishTwoWayConversation($listing, $renter);

        $response = $this->actingAs($renter)
            ->from(route('listings.bookings.create', $listing))
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
            ]);

        $response->assertRedirect(route('listings.show', $listing));
        $this->assertSame([
            'toast' => [
                'type' => 'success',
                'message' => 'Booking request submitted successfully!',
            ],
        ], Inertia::getFlashed());

        $this->assertDatabaseHas('bookings', [
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-10 00:00:00',
            'end_date' => '2026-12-12 00:00:00',
            'daily_rate' => '1750.50',
            'total_price' => '5251.50',
            'status' => Booking::STATUS_PENDING,
        ]);
    }

    public function test_rental_form_preserves_date_validation_and_manila_today_prop(): void
    {
        // 2026-12-08 01:00 Asia/Manila is still 2026-12-07 17:00 UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-08 01:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renter);

        $pageResponse = $this->actingAs($renter)->get(route('listings.bookings.create', $listing));
        $pageResponse->assertOk();
        $pageResponse->assertInertia(fn (Assert $page) => $page
            ->component('bookings/create')
            ->where('today', '2026-12-08')
        );

        $submitResponse = $this->actingAs($renter)
            ->from(route('listings.bookings.create', $listing))
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-12',
                'end_date' => '2026-12-10',
            ]);

        $submitResponse->assertRedirect(route('listings.bookings.create', $listing));
        $submitResponse->assertSessionHasErrors('end_date');
        $this->assertDatabaseCount('bookings', 0);
    }
}
