<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Inertia;
use Tests\TestCase;

class BookingRequestTest extends TestCase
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
            'description' => 'Full-frame mirrorless camera body and kit lens.',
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
            'body' => 'Yes, it is available!',
        ]);
    }

    public function test_guest_cannot_submit_booking_request(): void
    {
        $owner = User::factory()->create();
        $listing = $this->createListing($owner);

        $response = $this->post(route('listings.bookings.store', $listing), [
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
        ]);

        $response->assertRedirect(route('login'));
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_unverified_user_cannot_submit_booking_request(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->unverified()->create();
        $listing = $this->createListing($owner);

        $response = $this->actingAs($renter)->post(route('listings.bookings.store', $listing), [
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
        ]);

        $response->assertRedirect(route('verification.notice'));
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_authenticated_verified_renter_can_submit_inclusive_multi_day_booking_request(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner, ['price_per_day' => 1500.00]);
        $this->establishTwoWayConversation($listing, $renter);

        $response = $this->actingAs($renter)->post(route('listings.bookings.store', $listing), [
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
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->assertSame('available', $listing->fresh()->status);
    }

    public function test_same_day_rental_starting_today_counts_as_one_rental_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 18:30:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner, ['price_per_day' => 1250.50]);
        $this->establishTwoWayConversation($listing, $renter);

        $response = $this->actingAs($renter)->post(route('listings.bookings.store', $listing), [
            'start_date' => '2026-12-07',
            'end_date' => '2026-12-07',
        ]);

        $response->assertRedirect(route('listings.show', $listing));

        $booking = Booking::firstOrFail();
        $this->assertSame('2026-12-07', $booking->start_date->toDateString());
        $this->assertSame('2026-12-07', $booking->end_date->toDateString());
        $this->assertSame('1250.50', $booking->daily_rate);
        $this->assertSame('1250.50', $booking->total_price);
        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
    }

    public function test_server_computes_prices_with_decimal_precision_and_ignores_client_tampering(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner, ['price_per_day' => 19.99]);
        $this->establishTwoWayConversation($listing, $renter);

        $response = $this->actingAs($renter)->post(route('listings.bookings.store', $listing), [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'daily_rate' => 1.00,
            'total_price' => 3.00,
            'status' => Booking::STATUS_ACCEPTED,
            'owner_id' => $renter->id,
            'renter_id' => $owner->id,
        ]);

        $response->assertRedirect(route('listings.show', $listing));

        $booking = Booking::firstOrFail();
        $this->assertSame($owner->id, $booking->owner_id);
        $this->assertSame($renter->id, $booking->renter_id);
        $this->assertSame('19.99', $booking->daily_rate);
        $this->assertSame('59.97', $booking->total_price);
        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
    }

    public function test_non_existent_listing_returns_404(): void
    {
        $renter = User::factory()->create();

        $response = $this->actingAs($renter)->post('/listings/999999/bookings', [
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
        ]);

        $response->assertNotFound();
    }

    public function test_archived_listing_cannot_be_booked(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner, ['archived_at' => now()]);

        $response = $this->actingAs($renter)->post(route('listings.bookings.store', $listing), [
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
        ]);

        $response->assertNotFound();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_unavailable_listing_cannot_be_booked(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner, ['status' => 'unavailable']);

        $response = $this->actingAs($renter)->post(route('listings.bookings.store', $listing), [
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_listing_owner_cannot_book_their_own_listing(): void
    {
        $owner = User::factory()->create();
        $listing = $this->createListing($owner);

        $response = $this->actingAs($owner)->post(route('listings.bookings.store', $listing), [
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_dates_are_required_and_must_be_valid(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renter);

        $response = $this->actingAs($renter)
            ->from(route('listings.show', $listing))
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '',
                'end_date' => 'not-a-date',
            ]);

        $response->assertRedirect(route('listings.show', $listing));
        $response->assertSessionHasErrors(['start_date', 'end_date']);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_start_date_cannot_be_in_the_past(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renter);

        $response = $this->actingAs($renter)
            ->from(route('listings.show', $listing))
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-06',
                'end_date' => '2026-12-08',
            ]);

        $response->assertRedirect(route('listings.show', $listing));
        $response->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_end_date_must_be_on_or_after_start_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renter);

        $response = $this->actingAs($renter)
            ->from(route('listings.show', $listing))
            ->post(route('listings.bookings.store', $listing), [
                'start_date' => '2026-12-12',
                'end_date' => '2026-12-10',
            ]);

        $response->assertRedirect(route('listings.show', $listing));
        $response->assertSessionHasErrors('end_date');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_multiple_bookings_including_overlapping_dates_are_allowed_in_phase_two(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renterOne);
        $this->establishTwoWayConversation($listing, $renterTwo);

        $this->actingAs($renterOne)->post(route('listings.bookings.store', $listing), [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
        ])->assertRedirect(route('listings.show', $listing));

        $this->actingAs($renterTwo)->post(route('listings.bookings.store', $listing), [
            'start_date' => '2026-12-11',
            'end_date' => '2026-12-13',
        ])->assertRedirect(route('listings.show', $listing));

        $this->assertDatabaseCount('bookings', 2);
        $this->assertSame('available', $listing->fresh()->status);
    }

    public function test_booking_requests_overlapping_accepted_booking_are_rejected_without_creating_record(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renterTwo);

        $accepted = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renterOne->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $overlappingRanges = [
            ['2026-12-10', '2026-12-12'], // exact same range
            ['2026-12-08', '2026-12-10'], // shares first boundary date
            ['2026-12-12', '2026-12-14'], // shares last boundary date
            ['2026-12-11', '2026-12-11'], // interior overlap
        ];

        foreach ($overlappingRanges as [$start, $end]) {
            $response = $this->actingAs($renterTwo)
                ->from(route('listings.bookings.create', $listing))
                ->post(route('listings.bookings.store', $listing), [
                    'start_date' => $start,
                    'end_date' => $end,
                ]);

            $response->assertRedirect(route('listings.bookings.create', $listing));
            $response->assertSessionHasErrors([
                'start_date' => 'These dates are no longer available. Please choose different dates.',
            ]);
        }

        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame(Booking::STATUS_ACCEPTED, $accepted->fresh()->status);
    }

    public function test_booking_requests_immediately_before_and_after_accepted_booking_are_allowed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renterTwo);

        Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renterOne->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $this->actingAs($renterTwo)->post(route('listings.bookings.store', $listing), [
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-09',
        ])->assertRedirect(route('listings.show', $listing));

        $this->actingAs($renterTwo)->post(route('listings.bookings.store', $listing), [
            'start_date' => '2026-12-13',
            'end_date' => '2026-12-15',
        ])->assertRedirect(route('listings.show', $listing));

        $this->assertDatabaseCount('bookings', 3);
    }

    public function test_pending_declined_and_cancelled_bookings_do_not_block_new_booking_requests(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();
        $listing = $this->createListing($owner);
        $this->establishTwoWayConversation($listing, $renterTwo);

        foreach ([Booking::STATUS_PENDING, Booking::STATUS_DECLINED, Booking::STATUS_CANCELLED] as $status) {
            Booking::create([
                'listing_id' => $listing->id,
                'owner_id' => $owner->id,
                'renter_id' => $renterOne->id,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
                'daily_rate' => '1500.00',
                'total_price' => '4500.00',
                'status' => $status,
            ]);
        }

        $this->actingAs($renterTwo)->post(route('listings.bookings.store', $listing), [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
        ])->assertRedirect(route('listings.show', $listing));

        $this->assertDatabaseCount('bookings', 4);
    }

    public function test_accepted_booking_for_different_listing_does_not_block_new_booking_request(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renterOne = User::factory()->create();
        $renterTwo = User::factory()->create();

        $listingOne = $this->createListing($owner, ['title' => 'Sony A7 IV']);
        $listingTwo = $this->createListing($owner, ['title' => 'Canon R5']);
        $this->establishTwoWayConversation($listingTwo, $renterTwo);

        Booking::create([
            'listing_id' => $listingOne->id,
            'owner_id' => $owner->id,
            'renter_id' => $renterOne->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $this->actingAs($renterTwo)->post(route('listings.bookings.store', $listingTwo), [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
        ])->assertRedirect(route('listings.show', $listingTwo));

        $this->assertDatabaseCount('bookings', 2);
    }
}
