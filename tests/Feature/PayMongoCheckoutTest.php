<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PayMongoCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.paymongo.secret_key', 'sk_test_fake_key_for_testing');
        Config::set('services.paymongo.base_url', 'https://api.paymongo.com/v1');
    }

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

    private function createBooking(
        Listing $listing,
        User $renter,
        array $overrides = [],
    ): Booking {
        return Booking::create(array_merge([
            'listing_id' => $listing->id,
            'owner_id' => $listing->user_id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'daily_rate' => '1500.00',
            'total_price' => '4500.00',
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
            'payment_deadline_at' => CarbonImmutable::now('Asia/Manila')->addHours(12),
        ], $overrides));
    }

    public function test_authorized_renter_can_initiate_checkout_and_booking_is_not_marked_paid(): void
    {
        $now = CarbonImmutable::parse('2026-12-14 10:00:00', 'Asia/Manila');
        $this->travelTo($now);

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'total_price' => '59.97',
            'payment_deadline_at' => $now->addHours(12),
        ]);

        Http::fake([
            'https://api.paymongo.com/v1/checkout_sessions' => Http::response([
                'data' => [
                    'id' => 'cs_test_123456',
                    'type' => 'checkout_session',
                    'attributes' => [
                        'checkout_url' => 'https://checkout.paymongo.com/cs_test_123456',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($renter)->post(route('bookings.checkout', $booking), [
            'amount' => 100, // client-supplied amount must be ignored
        ]);

        $response->assertRedirect('https://checkout.paymongo.com/cs_test_123456');

        Http::assertSent(function (HttpClientRequest $request) use ($booking) {
            return $request->url() === 'https://api.paymongo.com/v1/checkout_sessions'
                && $request->method() === 'POST'
                && $request->data()['data']['attributes']['line_items'][0]['amount'] === 5997
                && $request->data()['data']['attributes']['line_items'][0]['currency'] === 'PHP'
                && $request->data()['data']['attributes']['metadata']['booking_id'] === (string) $booking->id;
        });

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'provider' => Payment::PROVIDER_PAYMONGO,
            'checkout_session_id' => 'cs_test_123456',
            'checkout_url' => 'https://checkout.paymongo.com/cs_test_123456',
            'amount' => '59.97',
            'currency' => 'PHP',
            'status' => Payment::STATUS_PENDING,
        ]);

        $booking->refresh();
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->status);
        $this->assertSame(Booking::PAYMENT_STATUS_PENDING, $booking->payment_status);
        $this->assertFalse($booking->hasConfirmedPayment());
    }

    public function test_another_user_and_listing_owner_cannot_initiate_checkout(): void
    {
        Http::fake();

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $otherUser = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        $this->actingAs($otherUser)
            ->post(route('bookings.checkout', $booking))
            ->assertForbidden();

        $this->actingAs($owner)
            ->post(route('bookings.checkout', $booking))
            ->assertForbidden();

        Http::assertNothingSent();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_pending_and_expired_bookings_cannot_be_paid(): void
    {
        Http::fake();

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);

        $pending = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_PENDING,
            'payment_deadline_at' => null,
        ]);

        $expired = $this->createBooking($listing, $renter, [
            'start_date' => '2026-12-25',
            'end_date' => '2026-12-26',
            'status' => Booking::STATUS_EXPIRED,
            'payment_deadline_at' => CarbonImmutable::now('Asia/Manila')->subHour(),
        ]);

        $this->actingAs($renter)
            ->post(route('bookings.checkout', $pending))
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHasErrors('booking');

        $this->actingAs($renter)
            ->post(route('bookings.checkout', $expired))
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHasErrors('booking');

        Http::assertNothingSent();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_overdue_booking_is_expired_before_checkout_and_cannot_be_paid(): void
    {
        Http::fake();

        $acceptedAt = CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Manila');
        $this->travelTo($acceptedAt->addHours(13));

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_UNPAID,
            'payment_deadline_at' => $acceptedAt->addHours(12),
        ]);

        $this->actingAs($renter)
            ->post(route('bookings.checkout', $booking))
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHasErrors('booking');

        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
        Http::assertNothingSent();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_already_paid_booking_cannot_create_another_checkout_session(): void
    {
        Http::fake();

        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter, [
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_PAID,
        ]);

        $this->actingAs($renter)
            ->post(route('bookings.checkout', $booking))
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHasErrors('booking');

        Http::assertNothingSent();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_duplicate_active_checkout_session_is_reused_without_calling_paymongo_again(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        Http::fake([
            'https://api.paymongo.com/v1/checkout_sessions' => Http::response([
                'data' => [
                    'id' => 'cs_test_first',
                    'attributes' => [
                        'checkout_url' => 'https://checkout.paymongo.com/cs_test_first',
                    ],
                ],
            ], 200),
        ]);

        // First call creates the session
        $this->actingAs($renter)
            ->post(route('bookings.checkout', $booking))
            ->assertRedirect('https://checkout.paymongo.com/cs_test_first');

        // Second call reuses the existing pending session
        $this->actingAs($renter)
            ->post(route('bookings.checkout', $booking))
            ->assertRedirect('https://checkout.paymongo.com/cs_test_first');

        Http::assertSentCount(1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_paymongo_api_errors_are_handled_safely_without_exposing_secrets_or_marking_paid(): void
    {
        $owner = User::factory()->create();
        $renter = User::factory()->create();
        $listing = $this->createListing($owner);
        $booking = $this->createBooking($listing, $renter);

        Http::fake([
            'https://api.paymongo.com/v1/checkout_sessions' => Http::response([
                'errors' => [
                    ['detail' => 'Account deactivated sk_test_fake_key_for_testing'],
                ],
            ], 401),
        ]);

        $response = $this->actingAs($renter)->post(route('bookings.checkout', $booking));

        $response->assertRedirect(route('bookings.index'));
        $response->assertSessionHasErrors('booking');

        $errors = session('errors')->get('booking');
        $this->assertStringNotContainsString('sk_test_fake_key_for_testing', $errors[0]);
        $this->assertDatabaseCount('payments', 0);

        $booking->refresh();
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking->status);
        $this->assertSame(Booking::PAYMENT_STATUS_UNPAID, $booking->payment_status);
    }
}
