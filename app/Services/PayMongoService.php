<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class PayMongoService
{
    public function toCentavos(string $decimalAmount): int
    {
        $normalized = trim($decimalAmount);

        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized)) {
            throw new InvalidArgumentException('Invalid monetary amount format.');
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '0');
        $cents = str_pad(substr($fraction, 0, 2), 2, '0', STR_PAD_RIGHT);

        return ((int) $whole * 100) + (int) $cents;
    }

    /**
     * @return array{id: string, checkout_url: string}
     */
    public function createCheckoutSession(
        Booking $booking,
        string $successUrl,
        string $cancelUrl,
    ): array {
        $secretKey = (string) config('services.paymongo.secret_key');
        $baseUrl = rtrim((string) config('services.paymongo.base_url', 'https://api.paymongo.com/v1'), '/');

        if ($secretKey === '') {
            throw new RuntimeException('Payment gateway is not configured. Please try again later.');
        }

        $amountInCentavos = $this->toCentavos((string) $booking->total_price);

        if ($amountInCentavos <= 0) {
            throw new RuntimeException('Booking total amount must be greater than zero.');
        }

        $listingTitle = $booking->listing->title ?? "Camera Rental #{$booking->id}";

        try {
            $response = Http::withBasicAuth($secretKey, '')
                ->acceptJson()
                ->asJson()
                ->timeout(15)
                ->post("{$baseUrl}/checkout_sessions", [
                    'data' => [
                        'attributes' => [
                            'description' => "LetMeSee Rental Booking #{$booking->id}",
                            'line_items' => [
                                [
                                    'currency' => Payment::CURRENCY_PHP,
                                    'amount' => $amountInCentavos,
                                    'name' => $listingTitle,
                                    'quantity' => 1,
                                ],
                            ],
                            'payment_method_types' => ['card', 'gcash', 'paymaya', 'qrph'],
                            'reference_number' => "LMS-BOOKING-{$booking->id}",
                            'send_email_receipt' => true,
                            'show_description' => true,
                            'show_line_items' => true,
                            'success_url' => $successUrl,
                            'cancel_url' => $cancelUrl,
                            'metadata' => [
                                'booking_id' => (string) $booking->id,
                                'renter_id' => (string) $booking->renter_id,
                            ],
                        ],
                    ],
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('PayMongo checkout request connection failed', [
                'booking_id' => $booking->id,
                'error_type' => $exception::class,
            ]);

            throw new RuntimeException('Unable to reach the payment provider right now. Please try again shortly.');
        }

        if (! $response->successful()) {
            Log::warning('PayMongo checkout session creation failed', [
                'booking_id' => $booking->id,
                'http_status' => $response->status(),
            ]);

            throw new RuntimeException('Unable to initiate payment checkout right now. Please try again later.');
        }

        $sessionId = $response->json('data.id');
        $checkoutUrl = $response->json('data.attributes.checkout_url');

        if (! is_string($sessionId) || $sessionId === '' || ! is_string($checkoutUrl) || $checkoutUrl === '') {
            Log::warning('PayMongo checkout session response missing expected fields', [
                'booking_id' => $booking->id,
            ]);

            throw new RuntimeException('Payment provider returned an unexpected response. Please try again later.');
        }

        return [
            'id' => $sessionId,
            'checkout_url' => $checkoutUrl,
        ];
    }

    /**
     * Verify PayMongo's Paymongo-Signature header against the raw request body.
     *
     * @return array<string, mixed>|null
     */
    public function verifyAndParseWebhook(string $rawPayload, ?string $signatureHeader): ?array
    {
        $webhookSecret = (string) config('services.paymongo.webhook_secret');

        if ($webhookSecret === '' || $signatureHeader === null || trim($signatureHeader) === '' || $rawPayload === '') {
            return null;
        }

        $parts = [];
        foreach (explode(',', $signatureHeader) as $segment) {
            $pair = explode('=', trim($segment), 2);
            if (count($pair) !== 2 || $pair[0] === '' || array_key_exists($pair[0], $parts)) {
                return null;
            }
            $parts[$pair[0]] = $pair[1];
        }

        $timestamp = $parts['t'] ?? null;
        $testSignature = $parts['te'] ?? '';
        $liveSignature = $parts['li'] ?? '';

        if ($timestamp === null || ! ctype_digit($timestamp) || ($testSignature === '' && $liveSignature === '')) {
            return null;
        }

        $toleranceSeconds = (int) config('services.paymongo.webhook_tolerance_seconds', 300);
        if ($toleranceSeconds <= 0) {
            return null;
        }

        $nowTimestamp = CarbonImmutable::now()->getTimestamp();
        if (abs($nowTimestamp - (int) $timestamp) > $toleranceSeconds) {
            return null;
        }

        $expectedSignature = hash_hmac('sha256', "{$timestamp}.{$rawPayload}", $webhookSecret);
        $matchesTest = $testSignature !== '' && hash_equals($expectedSignature, $testSignature);
        $matchesLive = $liveSignature !== '' && hash_equals($expectedSignature, $liveSignature);

        if (! $matchesTest && ! $matchesLive) {
            return null;
        }

        $decoded = json_decode($rawPayload, true);
        if (! is_array($decoded)) {
            return null;
        }

        $livemode = data_get($decoded, 'data.attributes.livemode')
            ?? data_get($decoded, 'data.livemode');
        if (! is_bool($livemode)) {
            return null;
        }

        if ($livemode && ! $matchesLive) {
            return null;
        }

        if (! $livemode && ! $matchesTest) {
            return null;
        }

        return $decoded;
    }
}
