<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\PayMongoService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function checkout(
        Request $request,
        Booking $booking,
        PayMongoService $payMongo,
    ): Response {
        $user = $request->user();
        $now = CarbonImmutable::now(config('app.timezone'));

        $precheck = DB::transaction(function () use ($booking, $user, $now): array {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $lockedBooking->renter_id === $user->id,
                403,
                'You are not authorized to pay for this booking.'
            );

            Booking::expireOverdue(bookingId: $lockedBooking->id);
            $lockedBooking->refresh();

            if ($lockedBooking->isExpired()) {
                return ['status' => 'expired', 'checkout_url' => null];
            }

            if (! $lockedBooking->isAccepted()) {
                return ['status' => 'not_accepted', 'checkout_url' => null];
            }

            if ($lockedBooking->hasConfirmedPayment()) {
                return ['status' => 'already_paid', 'checkout_url' => null];
            }

            if (
                $lockedBooking->payment_deadline_at !== null
                && $lockedBooking->payment_deadline_at->lessThanOrEqualTo($now)
            ) {
                return ['status' => 'expired', 'checkout_url' => null];
            }

            $existingPending = $lockedBooking->payments()
                ->where('provider', Payment::PROVIDER_PAYMONGO)
                ->where('status', Payment::STATUS_PENDING)
                ->whereNotNull('checkout_url')
                ->latest('id')
                ->first();

            if ($existingPending !== null) {
                return [
                    'status' => 'existing',
                    'checkout_url' => $existingPending->checkout_url,
                ];
            }

            return ['status' => 'ready', 'checkout_url' => null];
        });

        if ($precheck['status'] === 'expired') {
            return $this->checkoutErrorResponse('This booking has expired and can no longer be paid.');
        }

        if ($precheck['status'] === 'not_accepted') {
            return $this->checkoutErrorResponse('Only accepted bookings can be paid.');
        }

        if ($precheck['status'] === 'already_paid') {
            return $this->checkoutErrorResponse('This booking has already been paid.');
        }

        if ($precheck['status'] === 'existing' && is_string($precheck['checkout_url'])) {
            return Inertia::location($precheck['checkout_url']);
        }

        $booking->loadMissing('listing:id,title');

        try {
            $session = $payMongo->createCheckoutSession(
                $booking,
                route('bookings.index', ['payment' => 'returned']),
                route('bookings.index', ['payment' => 'cancelled']),
            );
        } catch (RuntimeException $exception) {
            return $this->checkoutErrorResponse($exception->getMessage());
        }

        $checkoutUrl = DB::transaction(function () use ($booking, $session): string {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingPending = $lockedBooking->payments()
                ->where('provider', Payment::PROVIDER_PAYMONGO)
                ->where('status', Payment::STATUS_PENDING)
                ->whereNotNull('checkout_url')
                ->latest('id')
                ->first();

            if ($existingPending !== null) {
                return (string) $existingPending->checkout_url;
            }

            Payment::create([
                'booking_id' => $lockedBooking->id,
                'provider' => Payment::PROVIDER_PAYMONGO,
                'checkout_session_id' => $session['id'],
                'checkout_url' => $session['checkout_url'],
                'amount' => $lockedBooking->total_price,
                'currency' => Payment::CURRENCY_PHP,
                'status' => Payment::STATUS_PENDING,
                'provider_reference' => "LMS-BOOKING-{$lockedBooking->id}",
            ]);

            $lockedBooking->update([
                'payment_status' => Booking::PAYMENT_STATUS_PENDING,
            ]);

            return $session['checkout_url'];
        });

        return Inertia::location($checkoutUrl);
    }

    private function checkoutErrorResponse(string $message): RedirectResponse
    {
        Inertia::flash('toast', [
            'type' => 'error',
            'message' => $message,
        ]);

        return to_route('bookings.index')->withErrors([
            'booking' => $message,
        ]);
    }
}
