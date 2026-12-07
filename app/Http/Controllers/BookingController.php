<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BookingController extends Controller
{
    /**
     * Store a newly submitted rental booking request for a listing.
     */
    public function store(Request $request, Listing $listing): RedirectResponse
    {
        $user = $request->user();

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

        Booking::create([
            'listing_id' => $listing->id,
            'owner_id' => $listing->user_id,
            'renter_id' => $user->id,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'daily_rate' => number_format($dailyRateCents / 100, 2, '.', ''),
            'total_price' => number_format($totalPriceCents / 100, 2, '.', ''),
            'status' => Booking::STATUS_PENDING,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Booking request submitted successfully!',
        ]);

        return to_route('listings.show', $listing);
    }
}
