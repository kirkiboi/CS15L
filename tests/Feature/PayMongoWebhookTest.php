<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\User;
use App\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class PayMongoWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_secret_123456';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.paymongo.webhook_secret', self::WEBHOOK_SECRET);
        Config::set('services.paymongo.webhook_tolerance_seconds', 300);
    }

    private function createBookingWithPendingPayment(
        string $checkoutSessionId = 'cs_test_123',
        string $amount = '4500.00',
    ): array {
        $owner = User::factory()->create();
        $renter = User::factory()->create();

        $listing = Listing::create([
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
        ]);

        $booking = Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $owner->id,
            'renter_id' => $renter->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'daily_rate' => '1500.00',
            'total_price' => $amount,
            'status' => Booking::STATUS_ACCEPTED,
            'payment_status' => Booking::PAYMENT_STATUS_PENDING,
            'payment_deadline_at' => CarbonImmutable::now('Asia/Manila')->addHours(12),
        ]);

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'provider' => Payment::PROVIDER_PAYMONGO,
            'checkout_session_id' => $checkoutSessionId,
            'checkout_url' => "https://checkout.paymongo.com/{$checkoutSessionId}",
            'amount' => $amount,
            'currency' => Payment::CURRENCY_PHP,
            'status' => Payment::STATUS_PENDING,
        ]);

        return [$booking, $payment];
    }

    private function buildCheckoutPaidPayload(
        string $eventId,
        string $checkoutSessionId,
        int $amountCentavos = 450000,
        string $currency = 'PHP',
        string $paymentStatus = 'paid',
        string $providerPaymentId = 'pay_test_999',
        bool $livemode = false,
    ): string {
        return json_encode([
            'data' => [
                'id' => $eventId,
                'type' => 'event',
                'attributes' => [
                    'type' => 'checkout_session.payment.paid',
                    'livemode' => $livemode,
                    'data' => [
                        'id' => $checkoutSessionId,
                        'type' => 'checkout_session',
                        'attributes' => [
                            'payments' => [
                                [
                                    'id' => $providerPaymentId,
                                    'type' => 'payment',
                                    'attributes' => [
                                        'amount' => $amountCentavos,
                                        'currency' => $currency,
                                        'status' => $paymentStatus,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function signPayload(string $rawBody, bool $livemode = false, ?int $timestamp = null): string
    {
        $ts = $timestamp ?? CarbonImmutable::now()->timestamp;
        $sig = hash_hmac('sha256', "{$ts}.{$rawBody}", self::WEBHOOK_SECRET);

        return $livemode
            ? "t={$ts},te=invalid_test_sig,li={$sig}"
            : "t={$ts},te={$sig},li=";
    }

    private function postWebhook(string $rawBody, ?string $signatureHeader)
    {
        $headers = ['CONTENT_TYPE' => 'application/json'];
        if ($signatureHeader !== null) {
            $headers['HTTP_PAYMONGO_SIGNATURE'] = $signatureHeader;
        }

        return $this->call('POST', route('webhooks.paymongo'), [], [], [], $headers, $rawBody);
    }

    public function test_missing_malformed_and_invalid_signatures_are_rejected(): void
    {
        [$booking, $payment] = $this->createBookingWithPendingPayment();
        $raw = $this->buildCheckoutPaidPayload('evt_invalid_1', 'cs_test_123');

        // Missing header
        $this->postWebhook($raw, null)->assertUnauthorized();

        // Malformed header
        $this->postWebhook($raw, 'not-a-valid-header')->assertUnauthorized();
        $this->postWebhook($raw, 't=abc,te=123')->assertUnauthorized();

        // Invalid signature
        $ts = CarbonImmutable::now()->timestamp;
        $this->postWebhook($raw, "t={$ts},te=deadbeef,li=")->assertUnauthorized();

        // Expired timestamp outside tolerance
        $expiredTs = CarbonImmutable::now()->subMinutes(10)->timestamp;
        $expiredSig = $this->signPayload($raw, false, $expiredTs);
        $this->postWebhook($raw, $expiredSig)->assertUnauthorized();

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(Booking::PAYMENT_STATUS_PENDING, $booking->fresh()->payment_status);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_invalid_test_live_signature_combination_is_rejected(): void
    {
        [$booking, $payment] = $this->createBookingWithPendingPayment();

        // livemode=false signed only in li=
        $testPayload = $this->buildCheckoutPaidPayload('evt_combo_1', 'cs_test_123', livemode: false);
        $liveSigHeader = $this->signPayload($testPayload, livemode: true);
        $this->postWebhook($testPayload, $liveSigHeader)->assertUnauthorized();

        // livemode=true signed only in te=
        $livePayload = $this->buildCheckoutPaidPayload('evt_combo_2', 'cs_test_123', livemode: true);
        $testSigHeader = $this->signPayload($livePayload, livemode: false);
        $this->postWebhook($livePayload, $testSigHeader)->assertUnauthorized();

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
    }

    public function test_valid_test_mode_and_live_mode_signatures_mark_payment_and_booking_paid(): void
    {
        [$booking1, $payment1] = $this->createBookingWithPendingPayment('cs_test_mode', '4500.00');
        $raw1 = $this->buildCheckoutPaidPayload('evt_test_ok', 'cs_test_mode', 450000, 'PHP', 'paid', 'pay_test_111', false);

        $this->postWebhook($raw1, $this->signPayload($raw1, false))->assertOk();

        $payment1->refresh();
        $booking1->refresh();
        $this->assertSame(Payment::STATUS_PAID, $payment1->status);
        $this->assertSame('pay_test_111', $payment1->provider_payment_id);
        $this->assertNotNull($payment1->paid_at);
        $this->assertSame(Booking::PAYMENT_STATUS_PAID, $booking1->payment_status);
        $this->assertSame(Booking::STATUS_ACCEPTED, $booking1->status);

        [$booking2, $payment2] = $this->createBookingWithPendingPayment('cs_live_mode', '3000.00');
        $raw2 = $this->buildCheckoutPaidPayload('evt_live_ok', 'cs_live_mode', 300000, 'PHP', 'paid', 'pay_live_222', true);

        $this->postWebhook($raw2, $this->signPayload($raw2, true))->assertOk();

        $this->assertSame(Payment::STATUS_PAID, $payment2->fresh()->status);
        $this->assertSame('pay_live_222', $payment2->fresh()->provider_payment_id);
        $this->assertSame(Booking::PAYMENT_STATUS_PAID, $booking2->fresh()->payment_status);
    }

    public function test_unknown_checkout_session_is_safely_ignored_without_modifying_records(): void
    {
        [$booking, $payment] = $this->createBookingWithPendingPayment('cs_test_real', '4500.00');
        $raw = $this->buildCheckoutPaidPayload('evt_unknown_cs', 'cs_test_unrelated', 450000);

        $this->postWebhook($raw, $this->signPayload($raw, false))->assertOk();

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(Booking::PAYMENT_STATUS_PENDING, $booking->fresh()->payment_status);
        $this->assertDatabaseHas('webhook_events', [
            'provider_event_id' => 'evt_unknown_cs',
            'status' => WebhookEvent::STATUS_IGNORED,
        ]);
    }

    public function test_incorrect_amount_currency_or_unpaid_status_is_not_accepted(): void
    {
        [$booking, $payment] = $this->createBookingWithPendingPayment('cs_test_val', '4500.00');

        // Wrong amount
        $wrongAmount = $this->buildCheckoutPaidPayload('evt_bad_amt', 'cs_test_val', 10000, 'PHP', 'paid', 'pay_1');
        $this->postWebhook($wrongAmount, $this->signPayload($wrongAmount, false))->assertUnprocessable();

        // Wrong currency
        $wrongCurrency = $this->buildCheckoutPaidPayload('evt_bad_cur', 'cs_test_val', 450000, 'USD', 'paid', 'pay_2');
        $this->postWebhook($wrongCurrency, $this->signPayload($wrongCurrency, false))->assertUnprocessable();

        // Status not paid
        $unpaid = $this->buildCheckoutPaidPayload('evt_bad_st', 'cs_test_val', 450000, 'PHP', 'awaiting_payment_method', 'pay_3');
        $this->postWebhook($unpaid, $this->signPayload($unpaid, false))->assertUnprocessable();

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertNull($payment->fresh()->provider_payment_id);
        $this->assertSame(Booking::PAYMENT_STATUS_PENDING, $booking->fresh()->payment_status);
    }

    public function test_duplicate_event_id_does_not_process_twice(): void
    {
        [$booking, $payment] = $this->createBookingWithPendingPayment('cs_test_dup', '4500.00');
        $raw = $this->buildCheckoutPaidPayload('evt_dup_1', 'cs_test_dup', 450000, 'PHP', 'paid', 'pay_dup_1');
        $sig = $this->signPayload($raw, false);

        $this->postWebhook($raw, $sig)->assertOk();
        $this->postWebhook($raw, $sig)
            ->assertOk()
            ->assertJson(['status' => 'already_processed']);

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
    }

    public function test_older_failure_event_cannot_overwrite_successful_payment(): void
    {
        [$booking, $payment] = $this->createBookingWithPendingPayment('cs_test_order', '4500.00');

        // Paid first
        $paidRaw = $this->buildCheckoutPaidPayload('evt_paid_first', 'cs_test_order', 450000, 'PHP', 'paid', 'pay_order_1');
        $this->postWebhook($paidRaw, $this->signPayload($paidRaw, false))->assertOk();

        // Older failure arrives afterward referencing same checkout session or provider_payment_id
        $failRaw = json_encode([
            'data' => [
                'id' => 'evt_late_fail',
                'type' => 'event',
                'attributes' => [
                    'type' => 'payment.failed',
                    'livemode' => false,
                    'data' => [
                        'id' => 'pay_order_1',
                        'type' => 'payment',
                        'attributes' => [
                            'amount' => 450000,
                            'currency' => 'PHP',
                            'status' => 'failed',
                            'checkout_session_id' => 'cs_test_order',
                            'failure_message' => 'Card declined',
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $this->postWebhook($failRaw, $this->signPayload($failRaw, false))->assertOk();

        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
        $this->assertSame(Booking::PAYMENT_STATUS_PAID, $booking->fresh()->payment_status);
        $this->assertDatabaseHas('webhook_events', [
            'provider_event_id' => 'evt_late_fail',
            'status' => WebhookEvent::STATUS_IGNORED,
        ]);
    }

    public function test_unknown_authentic_event_is_acknowledged_without_changing_records(): void
    {
        [$booking, $payment] = $this->createBookingWithPendingPayment('cs_test_other', '4500.00');

        $raw = json_encode([
            'data' => [
                'id' => 'evt_unknown_type',
                'type' => 'event',
                'attributes' => [
                    'type' => 'link.payment.paid',
                    'livemode' => false,
                    'data' => ['id' => 'link_123', 'type' => 'link'],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $this->postWebhook($raw, $this->signPayload($raw, false))->assertOk();

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(Booking::PAYMENT_STATUS_PENDING, $booking->fresh()->payment_status);
        $this->assertDatabaseHas('webhook_events', [
            'provider_event_id' => 'evt_unknown_type',
            'status' => WebhookEvent::STATUS_IGNORED,
        ]);
    }
}