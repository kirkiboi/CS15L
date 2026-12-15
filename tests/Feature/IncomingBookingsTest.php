<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\Payment;
use App\Models\User;
use App\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IncomingBookingsTest extends TestCase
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

    private function createBooking(Listing $listing, User $renter, array $overrides = []): Booking
    {
        return Booking::create(array_merge([
            'listing_id' => $listing->id,
            'owner_id' => $listing->user_id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ], $overrides));
    }

    public function test_guests_cannot_access_incoming_bookings_and_are_redirected_to_login(): void
    {
        $response = $this->get(route('bookings.incoming'));

        $response->assertRedirect(route('login'));
    }

    public function test_unverified_users_cannot_access_incoming_bookings(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get(route('bookings.incoming'));

        $response->assertRedirect(route('verification.notice'));
    }

    public function test_authenticated_owner_can_view_incoming_booking_details(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 14:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create(['name' => 'Juan Renter']);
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

        $response = $this->actingAs($owner)->get(route('bookings.incoming'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/incoming')
            ->where('bookings.total', 1)
            ->has('bookings.data', 1)
            ->where('bookings.data.0.id', $booking->id)
            ->where('bookings.data.0.start_date', '2026-12-10')
            ->where('bookings.data.0.end_date', '2026-12-12')
            ->where('bookings.data.0.daily_rate', '1500.00')
            ->where('bookings.data.0.total_price', '4500.00')
            ->where('bookings.data.0.status', Booking::STATUS_PENDING)
            ->where('bookings.data.0.created_at', $booking->created_at?->toISOString())
            ->where('bookings.data.0.renter.id', $renter->id)
            ->where('bookings.data.0.renter.name', 'Juan Renter')
            ->missing('bookings.data.0.renter.email')
            ->where('bookings.data.0.listing.id', $listing->id)
            ->where('bookings.data.0.listing.title', 'Sony A7 IV Kit')
            ->where('bookings.data.0.listing.brand', 'Sony')
            ->where('bookings.data.0.listing.model', 'A7 IV')
            ->where('bookings.data.0.listing.thumbnail', 'listings/sony-a7iv.jpg')
        );
    }

    public function test_owner_only_sees_their_own_incoming_bookings_and_not_other_owners_or_rental_bookings(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $renter = User::factory()->create();

        $ownerListing = $this->createListing($owner, ['title' => 'Owner Camera']);
        $otherOwnerListing = $this->createListing($otherOwner, ['title' => 'Other Owner Camera']);

        $incomingBooking = Booking::create([
            'listing_id' => $ownerListing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Another owner's incoming booking
        Booking::create([
            'listing_id' => $otherOwnerListing->id,
            'owner_id' => $otherOwner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-13',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        // Booking where $owner is the renter, not the owner
        Booking::create([
            'listing_id' => $otherOwnerListing->id,
            'owner_id' => $otherOwner->id,
            'renter_id' => $owner->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-16',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $response = $this->actingAs($owner)->get(route('bookings.incoming'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/incoming')
            ->where('bookings.total', 1)
            ->has('bookings.data', 1)
            ->where('bookings.data.0.id', $incomingBooking->id)
        );
    }

    public function test_incoming_bookings_are_sorted_newest_first_with_deterministic_secondary_order(): void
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
        $sameTimestampFirst = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-12',
            'daily_rate' => '1500.00',
            'total_price' => '1500.00',
            'status' => Booking::STATUS_ACCEPTED,
        ]);

        $sameTimestampSecond = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-14',
            'daily_rate' => '1500.00',
            'total_price' => '1500.00',
            'status' => Booking::STATUS_DECLINED,
        ]);

        $response = $this->actingAs($owner)->get(route('bookings.incoming'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/incoming')
            ->where('bookings.total', 3)
            ->has('bookings.data', 3)
            ->where('bookings.data.0.id', $sameTimestampSecond->id)
            ->where('bookings.data.1.id', $sameTimestampFirst->id)
            ->where('bookings.data.2.id', $oldest->id)
        );
    }

    public function test_incoming_bookings_are_paginated_with_page_numbers_and_previous_next_navigation(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        foreach (range(1, 7) as $number) {
            $this->createBooking($listing, $renter, [
                'start_date' => '2027-01-'.(10 + $number),
                'end_date' => '2027-01-'.(10 + $number),
            ]);
        }

        $nextPageUrl = null;
        $this->actingAs($owner)
            ->get(route('bookings.incoming'))
            ->assertInertia(function (Assert $page) use (&$nextPageUrl) {
                return $page
                    ->component('bookings/incoming')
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
        $this->actingAs($owner)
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
        $this->actingAs($owner)
            ->get($previousPageUrl)
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookings.current_page', 1)
                ->has('bookings.data', 6)
            );
    }

    public function test_lifecycle_and_listing_information_is_loaded_for_incoming_bookings_on_later_pages(): void
    {
        $owner = User::factory()->create(['name' => 'Camera Owner']);
        $renter = User::factory()->create(['name' => 'Juan Renter']);
        $listing = $this->createListing($owner);
        $paymentDeadline = CarbonImmutable::parse('2026-12-13 12:00:00', 'Asia/Manila');
        $renterHandover = CarbonImmutable::parse('2026-12-14 09:00:00', 'Asia/Manila');
        $ownerHandover = CarbonImmutable::parse('2026-12-14 09:05:00', 'Asia/Manila');
        $oldestBooking = null;

        foreach (range(1, 7) as $number) {
            $this->travelTo(CarbonImmutable::parse('2026-12-07 09:00:00', 'Asia/Manila')->addMinutes($number));

            $booking = $this->createBooking($listing, $renter, $number === 1 ? [
                'status' => Booking::STATUS_ONGOING,
                'payment_status' => Booking::PAYMENT_STATUS_PAID,
                'payment_deadline_at' => $paymentDeadline,
                'renter_handover_confirmed_at' => $renterHandover,
                'owner_handover_confirmed_at' => $ownerHandover,
            ] : []);

            if ($number === 1) {
                $oldestBooking = $booking;
                ListingImage::create([
                    'listing_id' => $listing->id,
                    'image_path' => 'listings/sony-a7iv.jpg',
                ]);
            }
        }

        $this->actingAs($owner)
            ->get(route('bookings.incoming', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookings.current_page', 2)
                ->where('bookings.total', 7)
                ->has('bookings.data', 1)
                ->where('bookings.data.0.id', $oldestBooking->id)
                ->where('bookings.data.0.start_date', '2026-12-20')
                ->where('bookings.data.0.end_date', '2026-12-21')
                ->where('bookings.data.0.daily_rate', '1500.00')
                ->where('bookings.data.0.total_price', '3000.00')
                ->where('bookings.data.0.status', Booking::STATUS_ONGOING)
                ->where('bookings.data.0.payment_status', Booking::PAYMENT_STATUS_PAID)
                ->where('bookings.data.0.payment_deadline_at', $paymentDeadline->toISOString())
                ->where('bookings.data.0.renter_handover_confirmed_at', $renterHandover->toISOString())
                ->where('bookings.data.0.owner_handover_confirmed_at', $ownerHandover->toISOString())
                ->whereNull('bookings.data.0.returned_at')
                ->where('bookings.data.0.renter.name', 'Juan Renter')
                ->where('bookings.data.0.listing.id', $listing->id)
                ->where('bookings.data.0.listing.thumbnail', 'listings/sony-a7iv.jpg')
            );
    }

    public function test_manual_resolution_payment_warning_is_loaded_for_a_later_page_booking(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $expiredBooking = null;

        foreach (range(1, 7) as $number) {
            $booking = $this->createBooking($listing, $renter, $number === 1 ? [
                'status' => Booking::STATUS_EXPIRED,
                'payment_status' => Booking::PAYMENT_STATUS_PAID,
                'payment_deadline_at' => CarbonImmutable::parse('2026-12-01 12:00:00', 'Asia/Manila'),
            ] : []);

            if ($number === 1) {
                $expiredBooking = $booking;
            }
        }

        $payment = Payment::create([
            'booking_id' => $expiredBooking->id,
            'provider' => Payment::PROVIDER_PAYMONGO,
            'amount' => '3000.00',
            'currency' => Payment::CURRENCY_PHP,
            'status' => Payment::STATUS_PAID,
        ]);
        WebhookEvent::create([
            'provider_event_id' => 'evt_incoming_late_payment',
            'event_type' => 'checkout_session.payment.paid',
            'status' => WebhookEvent::STATUS_PROCESSED,
            'processed_at' => now(),
            'metadata' => [
                'manual_resolution_required' => true,
                'booking_id' => $expiredBooking->id,
                'payment_id' => $payment->id,
            ],
        ]);

        $this->actingAs($owner)
            ->get(route('bookings.incoming', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookings.data.0.id', $expiredBooking->id)
                ->where('bookings.data.0.status', Booking::STATUS_EXPIRED)
                ->where('bookings.data.0.manual_resolution_payments', [[
                    'id' => $payment->id,
                    'amount' => '3000.00',
                    'currency' => 'PHP',
                ]])
            );
    }

    public function test_owner_can_accept_a_booking_displayed_on_a_later_page(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $oldestBooking = null;

        foreach (range(1, 7) as $number) {
            $booking = $this->createBooking($listing, $renter, [
                'start_date' => '2027-01-'.(10 + $number),
                'end_date' => '2027-01-'.(10 + $number),
            ]);

            if ($number === 1) {
                $oldestBooking = $booking;
            }
        }

        $this->actingAs($owner)
            ->get(route('bookings.incoming', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookings.data.0.id', $oldestBooking->id)
                ->where('bookings.data.0.status', Booking::STATUS_PENDING)
            );

        $this->actingAs($owner)
            ->post(route('bookings.accept', $oldestBooking))
            ->assertRedirect(route('bookings.incoming'));

        $this->assertSame(Booking::STATUS_ACCEPTED, $oldestBooking->fresh()->status);
    }

    public function test_empty_state_is_returned_when_owner_has_no_incoming_bookings(): void
    {
        $owner = User::factory()->create();

        $response = $this->actingAs($owner)->get(route('bookings.incoming'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('bookings/incoming')
            ->where('bookings.total', 0)
            ->where('bookings.last_page', 1)
            ->has('bookings.data', 0)
        );
    }

    public function test_fewer_than_six_incoming_bookings_have_one_page(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        foreach (range(1, 5) as $number) {
            $this->createBooking($listing, $renter);
        }

        $this->actingAs($owner)
            ->get(route('bookings.incoming'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookings.per_page', 6)
                ->where('bookings.total', 5)
                ->where('bookings.last_page', 1)
                ->has('bookings.data', 5)
                ->whereNull('bookings.prev_page_url')
                ->whereNull('bookings.next_page_url')
            );
    }

    public function test_incoming_bookings_passes_application_timezone_today_and_allows_declining_expired_requests(): void
    {
        // 2026-12-14 01:00 Asia/Manila is still 2026-12-13 17:00 UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 01:00:00', 'Asia/Manila'));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $sameDayBooking = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-15',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $pastBooking = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-13',
            'end_date' => '2026-12-14',
            'daily_rate' => '1500.00',
            'total_price' => '3000.00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->actingAs($owner)
            ->get(route('bookings.incoming'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bookings/incoming')
                ->where('today', '2026-12-14')
                ->where('bookings.total', 2)
                ->has('bookings.data', 2)
            );

        $this->actingAs($owner)
            ->post(route('bookings.decline', $sameDayBooking))
            ->assertRedirect(route('bookings.incoming'));
        $this->assertSame(Booking::STATUS_DECLINED, $sameDayBooking->fresh()->status);

        $this->actingAs($owner)
            ->post(route('bookings.decline', $pastBooking))
            ->assertRedirect(route('bookings.incoming'));
        $this->assertSame(Booking::STATUS_DECLINED, $pastBooking->fresh()->status);
    }
}
