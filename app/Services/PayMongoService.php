<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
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

        $listingTitle = $booking->listing?->title ?? "Camera Rental #{$booking->id}";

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
                'error' => $exception->getMessage(),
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
}
