<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Notifications\BookingLifecycleNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BookingController extends Controller
{
    private function ensureListingIsBookable(Listing $listing, User $user): void
    {
        abort_if(
            $listing->archived_at !== null,
            404,
            'This listing is archived and unavailable.'
        );

        abort_if(
            $listing->user_id === $user->id,
            403,
            'You cannot submit a booking request for your own listing.'
        );

        abort_if(
            $listing->status !== 'available',
            403,
            'This listing is currently unavailable for booking.'
        );

        abort_unless(
            $listing->hasTwoWayConversationWith($user),
            403,
            'You must have a two-way conversation with the owner about this listing before you can submit a rental request.'
        );
    }

    /**
     * Display the dedicated rental request page for an available listing.
     */
    public function create(Request $request, Listing $listing): Response
    {
        $this->ensureListingIsBookable($listing, $request->user());
        Booking::expireOverdue(listingId: $listing->id);
        $acceptedBookings = Booking::query()
            ->where('listing_id', $listing->id)
            ->where('status', Booking::STATUS_ACCEPTED)
            ->get(['start_date', 'end_date'])
            ->map(fn (Booking $booking) => ['start_date' => $booking->start_date->toDateString(),'end_date' => $booking->end_date->toDateString(),])
            ->values();
        $listing->load([
            'images',
            'user:id,name',
        ]);

        return Inertia::render('bookings/create', [
            'listing' => [
                'id' => $listing->id,
                'title' => $listing->title,
                'brand' => $listing->brand,
                'model' => $listing->model,
                'category' => $listing->category,
                'pickup_location' => $listing->pickup_location,
                'price_per_day' => number_format((float) $listing->price_per_day, 2, '.', ''),
                'status' => $listing->status,
                'thumbnail' => $listing->images->first()?->image_path,
                'owner' => $listing->user ? [
                    'id' => $listing->user->id,
                    'name' => $listing->user->name,
                ] : null,
            ],
            'acceptedBookings' => $acceptedBookings,
            'today' => CarbonImmutable::today('Asia/Manila')->toDateString(),
        ]);
    }

    public function index(Request $request): Response
    {
        Booking::expireOverdue(renterId: $request->user()->id);

        $bookingRecords = $request->user()
            ->rentalBookings()
            ->with([
                'listing.images',
                'owner:id,name',
            ])
            ->latest()
            ->latest('id')
            ->paginate(6)
            ->withQueryString();
        $manualResolutionPayments = $this->manualResolutionPaymentsForBookings($bookingRecords->getCollection());

        $bookings = $bookingRecords
            ->through(function (Booking $booking) use ($manualResolutionPayments): array {
                $listing = $booking->listing;
                $isAccessible = $listing !== null
                    && $listing->archived_at === null
                    && $listing->status === 'available';

                return [
                    'id' => $booking->id,
                    'start_date' => $booking->start_date->toDateString(),
                    'end_date' => $booking->end_date->toDateString(),
                    'daily_rate' => $booking->daily_rate,
                    'total_price' => $booking->total_price,
                    'status' => $booking->status,
                    'payment_status' => $booking->payment_status,
                    'payment_deadline_at' => $booking->payment_deadline_at?->toISOString(),
                    'renter_handover_confirmed_at' => $booking->renter_handover_confirmed_at?->toISOString(),
                    'owner_handover_confirmed_at' => $booking->owner_handover_confirmed_at?->toISOString(),
                    'returned_at' => $booking->returned_at?->toISOString(),
                    'created_at' => $booking->created_at?->toISOString(),
                    'manual_resolution_payments' => $manualResolutionPayments[$booking->id] ?? [],
                    'owner' => $booking->owner ? [
                        'id' => $booking->owner->id,
                        'name' => $booking->owner->name,
                    ] : null,
                    'listing' => $listing ? [
                        'id' => $listing->id,
                        'title' => $listing->title,
                        'brand' => $listing->brand,
                        'model' => $listing->model,
                        'status' => $listing->status,
                        'is_archived' => $listing->archived_at !== null,
                        'is_accessible' => $isAccessible,
                        'thumbnail' => $listing->images->first()?->image_path,
                    ] : null,
                ];
            });

        return Inertia::render('bookings/index', [
            'bookings' => $bookings,
        ]);
    }

    public function incoming(Request $request): Response
    {
        Booking::expireOverdue(ownerId: $request->user()->id);

        $bookingRecords = $request->user()
            ->ownedBookings()
            ->with([
                'listing:id,title,brand,model,status,archived_at',
                'listing.images:id,listing_id,image_path',
                'renter:id,name',
            ])
            ->latest()
            ->latest('id')
            ->paginate(6)
            ->withQueryString();
        $manualResolutionPayments = $this->manualResolutionPaymentsForBookings($bookingRecords->getCollection());

        $bookings = $bookingRecords
            ->through(function (Booking $booking) use ($manualResolutionPayments): array {
                $listing = $booking->listing;

                return [
                    'id' => $booking->id,
                    'start_date' => $booking->start_date->toDateString(),
                    'end_date' => $booking->end_date->toDateString(),
                    'daily_rate' => $booking->daily_rate,
                    'total_price' => $booking->total_price,
                    'status' => $booking->status,
                    'payment_status' => $booking->payment_status,
                    'payment_deadline_at' => $booking->payment_deadline_at?->toISOString(),
                    'renter_handover_confirmed_at' => $booking->renter_handover_confirmed_at?->toISOString(),
                    'owner_handover_confirmed_at' => $booking->owner_handover_confirmed_at?->toISOString(),
                    'returned_at' => $booking->returned_at?->toISOString(),
                    'created_at' => $booking->created_at?->toISOString(),
                    'manual_resolution_payments' => $manualResolutionPayments[$booking->id] ?? [],
                    'renter' => $booking->renter ? [
                        'id' => $booking->renter->id,
                        'name' => $booking->renter->name,
                    ] : null,
                    'listing' => $listing ? [
                        'id' => $listing->id,
                        'title' => $listing->title,
                        'brand' => $listing->brand,
                        'model' => $listing->model,
                        'status' => $listing->status,
                        'is_archived' => $listing->archived_at !== null,
                        'thumbnail' => $listing->images->first()?->image_path,
                    ] : null,
                ];
            });

        return Inertia::render('bookings/incoming', [
            'bookings' => $bookings,
            'today' => CarbonImmutable::today(config('app.timezone'))->toDateString(),
        ]);
    }

    public function store(Request $request, Listing $listing): RedirectResponse
    {
        $user = $request->user();

        $this->ensureListingIsBookable($listing, $user);

        $validated = $request->validate([
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ], [
            'start_date.after_or_equal' => 'The start date cannot be in the past.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
        ]);

        $startDate = CarbonImmutable::parse($validated['start_date'], config('app.timezone'))->startOfDay();
        $endDate = CarbonImmutable::parse($validated['end_date'], config('app.timezone'))->startOfDay();

        $startCalendar = CarbonImmutable::parse($startDate->toDateString(), 'UTC');
        $endCalendar = CarbonImmutable::parse($endDate->toDateString(), 'UTC');
        $rentalDays = (int) $startCalendar->diffInDays($endCalendar) + 1;

        $dailyRateCents = (int) round((float) $listing->price_per_day * 100);
        $totalPriceCents = $dailyRateCents * $rentalDays;

        $created = DB::transaction(function () use (
            $listing,
            $user,
            $startDate,
            $endDate,
            $dailyRateCents,
            $totalPriceCents,
        ): bool {
            $lockedListing = Listing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureListingIsBookable($lockedListing, $user);

            Booking::expireOverdue(listingId: $lockedListing->id);

            $hasOverlap = Booking::query()
                ->where('listing_id', $lockedListing->id)
                ->where('status', Booking::STATUS_ACCEPTED)
                ->whereDate('start_date', '<=', $endDate->toDateString())
                ->whereDate('end_date', '>=', $startDate->toDateString())
                ->exists();

            if ($hasOverlap) {
                return false;
            }

            $booking = Booking::create([
                'listing_id' => $lockedListing->id,
                'owner_id' => $lockedListing->user_id,
                'renter_id' => $user->id,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'daily_rate' => number_format($dailyRateCents / 100, 2, '.', ''),
                'total_price' => number_format($totalPriceCents / 100, 2, '.', ''),
                'status' => Booking::STATUS_PENDING,
            ]);

            $lockedListing->loadMissing('user');
            $lockedListing->user->notify(new BookingLifecycleNotification(
                BookingLifecycleNotification::TYPE_REQUESTED,
                'New rental request',
                "{$user->name} requested {$lockedListing->title} (Booking #{$booking->id}).",
                $lockedListing->title,
                $booking->id,
                'owner',
            ));

            return true;
        });

        if (! $created) {
            throw ValidationException::withMessages([
                'start_date' => 'These dates are no longer available. Please choose different dates.',
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Booking request submitted successfully!',
        ]);

        return to_route('listings.show', $listing);
    }

    /**
     * Accept a pending incoming booking request if no accepted booking overlaps.
     */
    public function accept(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();

        $result = DB::transaction(function () use ($booking, $user): string {
            Listing::query()
                ->whereKey($booking->listing_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $lockedBooking->owner_id === $user->id,
                403,
                'You are not authorized to manage this booking.'
            );

            if (! $lockedBooking->isPending()) {
                return 'not_pending';
            }

            $today = CarbonImmutable::today(config('app.timezone'))->toDateString();

            if ($lockedBooking->start_date->toDateString() <= $today) {
                $lockedBooking->update([
                    'status' => Booking::STATUS_CANCELLED,
                ]);

                return 'expired';
            }

            Booking::expireOverdue(listingId: $lockedBooking->listing_id);

            $hasConflict = Booking::query()
                ->where('listing_id', $lockedBooking->listing_id)
                ->where('status', Booking::STATUS_ACCEPTED)
                ->whereKeyNot($lockedBooking->id)
                ->whereDate('start_date', '<=', $lockedBooking->end_date->toDateString())
                ->whereDate('end_date', '>=', $lockedBooking->start_date->toDateString())
                ->exists();

            if ($hasConflict) {
                return 'conflict';
            }

            $accepted = $lockedBooking->update([
                'status' => Booking::STATUS_ACCEPTED,
                'payment_deadline_at' => CarbonImmutable::now(config('app.timezone'))->addHours(12),
            ]);

            if (! $accepted || ! $lockedBooking->isAccepted()) {
                return 'not_pending';
            }

            $lockedBooking->loadMissing(['listing', 'renter']);
            $listingTitle = $lockedBooking->listing->title;
            $lockedBooking->renter->notify(new BookingLifecycleNotification(
                BookingLifecycleNotification::TYPE_ACCEPTED,
                'Booking accepted',
                "The owner accepted your request for {$listingTitle} (Booking #{$lockedBooking->id}).",
                $listingTitle,
                $lockedBooking->id,
                'renter',
            ));

            return 'accepted';
        });

        if ($result === 'not_pending') {
            return $this->bookingErrorResponse('bookings.incoming', 'Only pending booking requests can be updated.');
        }

        if ($result === 'expired') {
            return $this->bookingErrorResponse(
                'bookings.incoming',
                'This booking request was cancelled automatically because its start date is today or has already passed.'
            );
        }

        if ($result === 'conflict') {
            return $this->bookingErrorResponse(
                'bookings.incoming',
                'Cannot accept this request because its dates overlap with another accepted booking for this listing.'
            );
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Booking request accepted!',
        ]);

        return to_route('bookings.incoming');
    }

    /**
     * Decline a pending incoming booking request.
     */
    public function decline(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();

        $result = DB::transaction(function () use ($booking, $user): string {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $lockedBooking->owner_id === $user->id,
                403,
                'You are not authorized to manage this booking.'
            );

            if (! $lockedBooking->isPending()) {
                return 'not_pending';
            }

            $declined = $lockedBooking->update([
                'status' => Booking::STATUS_DECLINED,
            ]);

            if (! $declined || ! $lockedBooking->isDeclined()) {
                return 'not_pending';
            }

            $lockedBooking->loadMissing(['listing', 'renter']);
            $listingTitle = $lockedBooking->listing->title;
            $lockedBooking->renter->notify(new BookingLifecycleNotification(
                BookingLifecycleNotification::TYPE_DECLINED,
                'Booking declined',
                "The owner declined your request for {$listingTitle} (Booking #{$lockedBooking->id}).",
                $listingTitle,
                $lockedBooking->id,
                'renter',
            ));

            return 'declined';
        });

        if ($result === 'not_pending') {
            return $this->bookingErrorResponse('bookings.incoming', 'Only pending booking requests can be updated.');
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Booking request declined.',
        ]);

        return to_route('bookings.incoming');
    }

    // cancel booking loginc
    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();

        $result = DB::transaction(function () use ($booking, $user): string {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $lockedBooking->renter_id === $user->id,
                403,
                'You are not authorized to cancel this booking.'
            );

            if (! $lockedBooking->isPending() && ! $lockedBooking->isAccepted()) {
                return 'cannot_cancel';
            }

            if (
                $lockedBooking->hasConfirmedPayment()
                || $lockedBooking->payments()
                    ->where('status', Payment::STATUS_PAID)
                    ->exists()
            ) {
                return 'payment_confirmed';
            }

            Booking::expireOverdue(bookingId: $lockedBooking->id);
            $lockedBooking->refresh();

            if (! $lockedBooking->isPending() && ! $lockedBooking->isAccepted()) {
                return 'cannot_cancel';
            }

            $cancelled = $lockedBooking->update([
                'status' => Booking::STATUS_CANCELLED,
            ]);

            if (! $cancelled || ! $lockedBooking->isCancelled()) {
                return 'cannot_cancel';
            }

            $lockedBooking->loadMissing(['listing', 'owner']);
            $listingTitle = $lockedBooking->listing->title;
            $lockedBooking->owner->notify(new BookingLifecycleNotification(
                BookingLifecycleNotification::TYPE_RENTER_CANCELLED,
                'Booking cancelled by renter',
                "The renter cancelled the booking for {$listingTitle} (Booking #{$lockedBooking->id}).",
                $listingTitle,
                $lockedBooking->id,
                'owner',
            ));

            return 'cancelled';
        });

        if ($result === 'cannot_cancel') {
            return $this->bookingErrorResponse(
                'bookings.index',
                'Only pending or accepted bookings can be cancelled.'
            );
        }

        if ($result === 'payment_confirmed') {
            return $this->bookingErrorResponse(
                'bookings.index',
                'This booking cannot be cancelled because its payment has been confirmed.'
            );
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Booking cancelled successfully.',
        ]);

        return to_route('bookings.index');
    }

    /**
     * Allow the listing owner to manually cancel an unpaid booking after its 12-hour deadline.
     */
    public function ownerCancel(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();
        $now = CarbonImmutable::now(config('app.timezone'));

        $result = DB::transaction(function () use ($booking, $user, $now): string {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $lockedBooking->owner_id === $user->id,
                403,
                'You are not authorized to cancel this booking.'
            );

            if (! $lockedBooking->isPaymentUnpaid()) {
                return 'paid';
            }

            if ($lockedBooking->isExpired()) {
                return 'already_expired';
            }

            if (! $lockedBooking->isAccepted()) {
                return 'invalid_status';
            }

            if ($lockedBooking->payment_deadline_at === null || $lockedBooking->payment_deadline_at->greaterThan($now)) {
                return 'before_deadline';
            }

            $cancelled = $lockedBooking->update([
                'status' => Booking::STATUS_CANCELLED,
            ]);

            if (! $cancelled || ! $lockedBooking->isCancelled()) {
                return 'invalid_status';
            }

            $lockedBooking->loadMissing(['listing', 'renter']);
            $listingTitle = $lockedBooking->listing->title;
            $lockedBooking->renter->notify(new BookingLifecycleNotification(
                BookingLifecycleNotification::TYPE_OWNER_CANCELLED,
                'Unpaid booking cancelled',
                "The owner cancelled the unpaid booking for {$listingTitle} (Booking #{$lockedBooking->id}) after the payment deadline.",
                $listingTitle,
                $lockedBooking->id,
                'renter',
            ));

            return 'cancelled';
        });

        if ($result === 'paid') {
            return $this->bookingErrorResponse('bookings.incoming', 'Paid bookings cannot be cancelled through this action.');
        }

        if ($result === 'already_expired') {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'This booking has already expired because the payment deadline passed.',
            ]);

            return to_route('bookings.incoming');
        }

        if ($result === 'before_deadline') {
            return $this->bookingErrorResponse('bookings.incoming', 'This booking cannot be cancelled before its 12-hour payment deadline.');
        }

        if ($result === 'invalid_status') {
            return $this->bookingErrorResponse('bookings.incoming', 'This booking is not eligible for unpaid cancellation.');
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Unpaid booking cancelled successfully.',
        ]);

        return to_route('bookings.incoming');
    }

    public function renterHandover(Request $request, Booking $booking): RedirectResponse
    {
        return $this->confirmHandover($request, $booking, 'renter');
    }

    public function ownerHandover(Request $request, Booking $booking): RedirectResponse
    {
        return $this->confirmHandover($request, $booking, 'owner');
    }

    public function ownerReturn(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();

        $result = DB::transaction(function () use ($booking, $user): string {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $lockedBooking->owner_id === $user->id,
                403,
                'You are not authorized to confirm equipment return for this booking.'
            );

            if ($lockedBooking->returned_at !== null || $lockedBooking->isCompleted()) {
                return 'already_returned';
            }

            if (! $lockedBooking->isOngoing()) {
                return 'not_ongoing';
            }

            if (
                $lockedBooking->renter_handover_confirmed_at === null
                || $lockedBooking->owner_handover_confirmed_at === null
            ) {
                return 'handover_required';
            }

            $lockedBooking->update([
                'returned_at' => CarbonImmutable::now(config('app.timezone')),
                'status' => Booking::STATUS_COMPLETED,
            ]);

            return 'completed';
        });

        if ($result === 'already_returned') {
            return $this->bookingErrorResponse('bookings.incoming', 'Equipment return has already been confirmed.');
        }

        if ($result === 'not_ongoing') {
            return $this->bookingErrorResponse('bookings.incoming', 'Equipment return can only be confirmed for an ongoing booking.');
        }

        if ($result === 'handover_required') {
            return $this->bookingErrorResponse('bookings.incoming', 'Both parties must confirm equipment handover before return can be confirmed.');
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Equipment return confirmed. The booking is now completed.',
        ]);

        return to_route('bookings.incoming');
    }

    private function confirmHandover(Request $request, Booking $booking, string $party): RedirectResponse
    {
        $user = $request->user();
        $returnRoute = $party === 'renter' ? 'bookings.index' : 'bookings.incoming';

        $result = DB::transaction(function () use ($booking, $user, $party): string {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            $partyId = $party === 'renter' ? $lockedBooking->renter_id : $lockedBooking->owner_id;
            abort_unless(
                $partyId === $user->id,
                403,
                'You are not authorized to confirm handover for this booking.'
            );

            if (! $lockedBooking->isAccepted()) {
                return 'not_accepted';
            }

            $hasSuccessfulPayment = $lockedBooking->hasConfirmedPayment()
                && $lockedBooking->payments()
                    ->where('provider', Payment::PROVIDER_PAYMONGO)
                    ->where('status', Payment::STATUS_PAID)
                    ->exists();

            if (! $hasSuccessfulPayment) {
                return 'payment_required';
            }

            $timestampColumn = $party === 'renter'
                ? 'renter_handover_confirmed_at'
                : 'owner_handover_confirmed_at';

            if ($lockedBooking->{$timestampColumn} !== null) {
                return 'already_confirmed';
            }

            $lockedBooking->update([
                $timestampColumn => CarbonImmutable::now(config('app.timezone')),
            ]);

            if (
                $lockedBooking->renter_handover_confirmed_at !== null
                && $lockedBooking->owner_handover_confirmed_at !== null
            ) {
                $lockedBooking->update([
                    'status' => Booking::STATUS_ONGOING,
                ]);

                return 'ongoing';
            }

            return 'confirmed';
        });

        if ($result === 'not_accepted') {
            return $this->bookingErrorResponse($returnRoute, 'Handover can only be confirmed for an accepted booking.');
        }

        if ($result === 'payment_required') {
            return $this->bookingErrorResponse($returnRoute, 'A successful payment is required before handover can be confirmed.');
        }

        if ($result === 'already_confirmed') {
            return $this->bookingErrorResponse($returnRoute, 'You have already confirmed equipment handover.');
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result === 'ongoing'
                ? 'Both parties confirmed handover. The rental is now ongoing.'
                : 'Handover confirmed. Waiting for the other party to confirm.',
        ]);

        return to_route($returnRoute);
    }

    /**
     * @param  EloquentCollection<int, Booking>  $bookings
     * @return array<int, list<array{id: int, amount: string, currency: string}>>
     */
    private function manualResolutionPaymentsForBookings(EloquentCollection $bookings): array
    {
        $bookingIds = $bookings->modelKeys();

        if ($bookingIds === []) {
            return [];
        }

        $eventMetadata = WebhookEvent::query()
            ->where('provider', Payment::PROVIDER_PAYMONGO)
            ->where('status', WebhookEvent::STATUS_PROCESSED)
            ->where('metadata->manual_resolution_required', true)
            ->whereIn('metadata->booking_id', $bookingIds)
            ->get(['metadata'])
            ->map(fn (WebhookEvent $event): ?array => $event->metadata)
            ->filter(fn (?array $metadata): bool => is_array($metadata)
                && is_numeric($metadata['booking_id'] ?? null)
                && is_numeric($metadata['payment_id'] ?? null))
            ->values();

        if ($eventMetadata->isEmpty()) {
            return [];
        }

        $paymentIds = $eventMetadata
            ->pluck('payment_id')
            ->map(fn ($paymentId): int => (int) $paymentId)
            ->unique()
            ->all();

        $paymentsById = Payment::query()
            ->where('provider', Payment::PROVIDER_PAYMONGO)
            ->where('status', Payment::STATUS_PAID)
            ->whereIn('booking_id', $bookingIds)
            ->whereIn('id', $paymentIds)
            ->get(['id', 'booking_id', 'amount', 'currency'])
            ->keyBy('id');

        $manualResolutionPayments = [];

        foreach ($eventMetadata as $metadata) {
            $bookingId = (int) $metadata['booking_id'];
            $paymentId = (int) $metadata['payment_id'];
            $payment = $paymentsById->get($paymentId);

            if ($payment === null || (int) $payment->booking_id !== $bookingId) {
                continue;
            }

            $manualResolutionPayments[$bookingId][$paymentId] = [
                'id' => $payment->id,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
            ];
        }

        return array_map(
            fn (array $payments): array => array_values($payments),
            $manualResolutionPayments,
        );
    }

    private function bookingErrorResponse(string $route, string $message): RedirectResponse
    {
        Inertia::flash('toast', [
            'type' => 'error',
            'message' => $message,
        ]);

        return to_route($route)->withErrors([
            'booking' => $message,
        ]);
    }
}
