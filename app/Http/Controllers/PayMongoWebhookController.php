<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\WebhookEvent;
use App\Services\PayMongoService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PayMongoWebhookController extends Controller
{
    public function handle(Request $request, PayMongoService $payMongo): JsonResponse
    {
        $payload = $payMongo->verifyAndParseWebhook(
            $request->getContent(),
            $request->header('Paymongo-Signature')
        );

        if ($payload === null) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $eventId = data_get($payload, 'data.id');
        $eventType = data_get($payload, 'data.attributes.type');
        $livemode = (bool) data_get($payload, 'data.attributes.livemode', false);

        if (! is_string($eventId) || $eventId === '' || ! is_string($eventType) || $eventType === '') {
            return response()->json(['message' => 'Malformed webhook payload.'], 400);
        }

        try {
            $webhookEvent = WebhookEvent::create([
                'provider' => Payment::PROVIDER_PAYMONGO,
                'provider_event_id' => $eventId,
                'event_type' => $eventType,
                'livemode' => $livemode,
                'status' => WebhookEvent::STATUS_PROCESSING,
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['status' => 'already_processed'], 200);
        }

        try {
            return match ($eventType) {
                'checkout_session.payment.paid' => $this->handleCheckoutSessionPaid($payload, $webhookEvent, $payMongo),
                'payment.failed', 'checkout_session.payment.failed' => $this->handlePaymentFailed($payload, $webhookEvent),
                default => $this->markIgnored($webhookEvent, ['reason' => 'unsupported_event_type'], 200),
            };
        } catch (Throwable $exception) {
            Log::error('PayMongo webhook processing error', [
                'event_id' => $eventId,
                'event_type' => $eventType,
                'error' => $exception->getMessage(),
            ]);

            $webhookEvent->update([
                'status' => WebhookEvent::STATUS_FAILED,
                'metadata' => ['reason' => 'processing_exception'],
            ]);

            return response()->json(['message' => 'Webhook processing failed.'], 500);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleCheckoutSessionPaid(
        array $payload,
        WebhookEvent $webhookEvent,
        PayMongoService $payMongo,
    ): JsonResponse {
        $session = data_get($payload, 'data.attributes.data');
        $checkoutSessionId = is_array($session) ? ($session['id'] ?? null) : null;

        if (! is_string($checkoutSessionId) || $checkoutSessionId === '') {
            return $this->markIgnored($webhookEvent, ['reason' => 'missing_checkout_session_id'], 422);
        }

        $now = CarbonImmutable::now(config('app.timezone'));

        $outcome = DB::transaction(function () use ($checkoutSessionId, $session, $webhookEvent, $payMongo, $now): array {
            $payment = Payment::query()
                ->where('provider', Payment::PROVIDER_PAYMONGO)
                ->where('checkout_session_id', $checkoutSessionId)
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                return ['result' => 'unknown_session'];
            }

            $booking = Booking::query()
                ->whereKey($payment->booking_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($payment->status === Payment::STATUS_PAID || $booking->hasConfirmedPayment()) {
                return [
                    'result' => 'already_paid',
                    'booking_id' => $booking->id,
                    'payment_id' => $payment->id,
                ];
            }

            if (! $booking->isAccepted()) {
                return [
                    'result' => 'booking_not_payable',
                    'booking_id' => $booking->id,
                    'booking_status' => $booking->status,
                ];
            }

            $expectedCentavos = $payMongo->toCentavos((string) $payment->amount);
            $expectedCurrency = strtoupper($payment->currency);
            $paymentsList = data_get($session, 'attributes.payments', []);

            $matchedProviderPaymentId = null;

            if (is_array($paymentsList)) {
                foreach ($paymentsList as $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $providerPaymentId = $item['id'] ?? null;
                    $itemStatus = data_get($item, 'attributes.status');
                    $itemAmount = data_get($item, 'attributes.amount');
                    $itemCurrency = strtoupper((string) data_get($item, 'attributes.currency', ''));

                    if (
                        is_string($providerPaymentId)
                        && $providerPaymentId !== ''
                        && $itemStatus === 'paid'
                        && $itemAmount === $expectedCentavos
                        && $itemCurrency === $expectedCurrency
                    ) {
                        $matchedProviderPaymentId = $providerPaymentId;
                        break;
                    }
                }
            }

            if ($matchedProviderPaymentId === null) {
                return [
                    'result' => 'validation_failed',
                    'booking_id' => $booking->id,
                    'checkout_session_id' => $checkoutSessionId,
                ];
            }

            $payment->update([
                'status' => Payment::STATUS_PAID,
                'provider_payment_id' => $matchedProviderPaymentId,
                'paid_at' => $now,
                'error_message' => null,
            ]);

            $booking->update([
                'payment_status' => Booking::PAYMENT_STATUS_PAID,
            ]);

            $webhookEvent->update([
                'status' => WebhookEvent::STATUS_PROCESSED,
                'processed_at' => $now,
                'metadata' => [
                    'booking_id' => $booking->id,
                    'payment_id' => $payment->id,
                    'checkout_session_id' => $checkoutSessionId,
                    'provider_payment_id' => $matchedProviderPaymentId,
                ],
            ]);

            return ['result' => 'paid'];
        });

        return match ($outcome['result']) {
            'paid' => response()->json(['status' => 'processed'], 200),
            'already_paid' => $this->markProcessed($webhookEvent, [
                'note' => 'already_paid',
                'booking_id' => $outcome['booking_id'],
                'payment_id' => $outcome['payment_id'],
            ]),
            'unknown_session' => $this->markIgnored($webhookEvent, [
                'reason' => 'unknown_checkout_session',
                'checkout_session_id' => $checkoutSessionId,
            ], 200),
            'booking_not_payable' => $this->markIgnored($webhookEvent, [
                'reason' => 'booking_not_payable',
                'booking_id' => $outcome['booking_id'],
                'booking_status' => $outcome['booking_status'],
            ], 200),
            'validation_failed' => $this->markIgnored($webhookEvent, [
                'reason' => 'payment_validation_failed',
                'booking_id' => $outcome['booking_id'],
                'checkout_session_id' => $outcome['checkout_session_id'],
            ], 422),
            default => response()->json(['status' => 'ignored'], 200),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handlePaymentFailed(array $payload, WebhookEvent $webhookEvent): JsonResponse
    {
        $resource = data_get($payload, 'data.attributes.data');
        if (! is_array($resource)) {
            return $this->markIgnored($webhookEvent, ['reason' => 'missing_resource'], 200);
        }

        $resourceType = $resource['type'] ?? null;
        $resourceId = $resource['id'] ?? null;

        $checkoutSessionId = $resourceType === 'checkout_session' && is_string($resourceId)
            ? $resourceId
            : data_get($resource, 'attributes.checkout_session_id');
        $providerPaymentId = $resourceType === 'payment' && is_string($resourceId)
            ? $resourceId
            : null;

        if (! is_string($checkoutSessionId) && ! is_string($providerPaymentId)) {
            return $this->markIgnored($webhookEvent, ['reason' => 'unlinked_failure_event'], 200);
        }

        $failureMessage = data_get($resource, 'attributes.failure_message')
            ?? data_get($resource, 'attributes.failure_code')
            ?? 'Payment failed.';
        $sanitizedMessage = is_string($failureMessage) ? substr($failureMessage, 0, 255) : 'Payment failed.';

        $now = CarbonImmutable::now(config('app.timezone'));

        $outcome = DB::transaction(function () use (
            $checkoutSessionId,
            $providerPaymentId,
            $sanitizedMessage,
            $webhookEvent,
            $now,
        ): string {
            $query = Payment::query()->where('provider', Payment::PROVIDER_PAYMONGO);

            if (is_string($checkoutSessionId) && $checkoutSessionId !== '') {
                $query->where('checkout_session_id', $checkoutSessionId);
            } else {
                $query->where('provider_payment_id', $providerPaymentId);
            }

            $payment = $query->lockForUpdate()->first();

            if ($payment === null) {
                return 'unlinked';
            }

            $booking = Booking::query()
                ->whereKey($payment->booking_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($payment->status === Payment::STATUS_PAID || $booking->hasConfirmedPayment()) {
                return 'already_paid';
            }

            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'failed_at' => $now,
                'error_message' => $sanitizedMessage,
            ]);

            if ($booking->isPaymentUnpaid()) {
                $booking->update([
                    'payment_status' => Booking::PAYMENT_STATUS_FAILED,
                ]);
            }

            $webhookEvent->update([
                'status' => WebhookEvent::STATUS_PROCESSED,
                'processed_at' => $now,
                'metadata' => [
                    'booking_id' => $booking->id,
                    'payment_id' => $payment->id,
                ],
            ]);

            return 'failed_recorded';
        });

        return match ($outcome) {
            'failed_recorded' => response()->json(['status' => 'processed'], 200),
            'already_paid' => $this->markIgnored($webhookEvent, ['reason' => 'cannot_overwrite_paid_payment'], 200),
            default => $this->markIgnored($webhookEvent, ['reason' => 'unlinked_failure_event'], 200),
        };
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function markProcessed(WebhookEvent $webhookEvent, array $metadata): JsonResponse
    {
        $webhookEvent->update([
            'status' => WebhookEvent::STATUS_PROCESSED,
            'processed_at' => CarbonImmutable::now(config('app.timezone')),
            'metadata' => $metadata,
        ]);

        return response()->json(['status' => 'processed'], 200);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function markIgnored(WebhookEvent $webhookEvent, array $metadata, int $httpStatus): JsonResponse
    {
        $webhookEvent->update([
            'status' => WebhookEvent::STATUS_IGNORED,
            'processed_at' => CarbonImmutable::now(config('app.timezone')),
            'metadata' => $metadata,
        ]);

        return response()->json(['status' => 'ignored'], $httpStatus);
    }
}