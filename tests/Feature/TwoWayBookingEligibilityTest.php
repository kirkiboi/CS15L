<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TwoWayBookingEligibilityTest extends TestCase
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

    public function test_renter_without_conversation_cannot_request_or_submit_booking(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $this->actingAs($renter)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('listings/show')
                ->where('isOwner', false)
                ->where('canRequestRent', false)
            );

        $this->assertDatabaseCount('conversations', 0);

        $this->actingAs($renter)
            ->get(route('listings.bookings.create', $listing))
            ->assertForbidden();

        $this->actingAs($renter)
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_renter_with_only_one_way_message_cannot_request_or_submit_booking(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $conversation = Conversation::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
        ]);

        $conversation->messages()->create([
            'sender_id' => $renter->id,
            'body' => 'Hello, is this camera available next week?',
        ]);

        $this->actingAs($renter)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('listings/show')
                ->where('canRequestRent', false)
            );

        $this->actingAs($renter)
            ->get(route('listings.bookings.create', $listing))
            ->assertForbidden();

        $this->actingAs($renter)
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_renter_with_two_way_conversation_on_current_listing_can_request_and_submit_booking(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $conversation = Conversation::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
        ]);

        $conversation->messages()->create([
            'sender_id' => $renter->id,
            'body' => 'Hi, can I rent this Dec 10-12?',
        ]);

        $conversation->messages()->create([
            'sender_id' => $owner->id,
            'body' => 'Yes, feel free to submit a request!',
        ]);

        $this->actingAs($renter)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('listings/show')
                ->where('isOwner', false)
                ->where('canRequestRent', true)
            );

        $this->actingAs($renter)
            ->get(route('listings.bookings.create', $listing))
            ->assertOk();

        $this->actingAs($renter)
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
            ])
            ->assertRedirect(route('listings.show', $listing));

        $this->assertDatabaseHas('bookings', [
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'status' => Booking::STATUS_PENDING,
        ]);
    }

    public function test_two_way_conversation_on_another_listing_does_not_satisfy_requirement(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listingX = $this->createListing($owner, ['title' => 'Sony A7 IV']);
        $listingY = $this->createListing($owner, ['title' => 'Canon EOS R5']);

        $conversationX = Conversation::create([
            'listing_id' => $listingX->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
        ]);

        $conversationX->messages()->create([
            'sender_id' => $renter->id,
            'body' => 'Is the Sony available?',
        ]);

        $conversationX->messages()->create([
            'sender_id' => $owner->id,
            'body' => 'Yes it is.',
        ]);

        $this->actingAs($renter)
            ->get(route('listings.show', $listingY))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('listings/show')
                ->where('canRequestRent', false)
            );

        $this->actingAs($renter)
            ->get(route('listings.bookings.create', $listingY))
            ->assertForbidden();

        $this->actingAs($renter)
            ->post(route('listings.bookings.store', $listingY), [
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_listing_owner_cannot_request_or_submit_booking_for_own_listing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $listing = $this->createListing($owner);

        $this->actingAs($owner)
            ->get(route('listings.show', $listing))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('listings/show')
                ->where('isOwner', true)
                ->where('canRequestRent', false)
            );

        $this->actingAs($owner)
            ->get(route('listings.bookings.create', $listing))
            ->assertForbidden();

        $this->actingAs($owner)
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('bookings', 0);
    }
}
