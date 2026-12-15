<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\ListingView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ListingController extends Controller
{
    public function browse(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);
        $search = trim($filters['search'] ?? '');
        $location = trim($filters['location'] ?? '');

        $listings = Listing::query()
            ->whereNull('archived_at')
            ->where('status', 'available')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%")
                        ->orWhere('model', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%");
                });
            })
            ->when($location !== '', function ($query) use ($location) {
                $query->where('pickup_location', 'like', "%{$location}%");
            })
            ->with('images')
            ->latest()
            ->orderByDesc('id')
            ->paginate(6)
            ->withQueryString();

        return Inertia::render('browse', [
            'listings' => $listings,
            'search' => $search,
            'location' => $location,
        ]);
    }

    public function index(Request $request): Response
    {
        $listings = Listing::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('archived_at')
            ->with('images')
            ->latest()
            ->orderByDesc('id')
            ->paginate(6)
            ->withQueryString();

        $archivedCount = Listing::query()
            ->where('user_id', $request->user()->id)
            ->whereNotNull('archived_at')
            ->count();

        return Inertia::render('listings/index', [
            'listings' => $listings,
            'archivedCount' => $archivedCount,
        ]);
    }

    public function archived(Request $request): Response
    {
        $listings = Listing::query()
            ->where('user_id', $request->user()->id)
            ->whereNotNull('archived_at')
            ->with('images')
            ->latest('archived_at')
            ->get();

        $activeCount = Listing::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('archived_at')
            ->count();

        return Inertia::render('listings/archived', [
            'listings' => $listings,
            'activeCount' => $activeCount,
        ]);
    }

    public function show(Request $request, Listing $listing): Response
    {
        abort_if($listing->archived_at !== null, 404);
        $this->recordPublicListingView($request, $listing);
        $listing->load([
            'images',
            'user:id,name',
        ]);

        $user = $request->user();
        $isFavorited = false;
        $isOwner = false;
        $canRequestRent = false;

        if ($user) {
            $isOwner = $listing->user_id === $user->id;
            $isFavorited = $user->favorites()->where('listing_id', $listing->id)->exists();
            $canRequestRent = ! $isOwner && $listing->hasTwoWayConversationWith($user);
        }

        return Inertia::render('listings/show', [
            'listing' => $listing,
            'isFavorited' => $isFavorited,
            'isOwner' => $isOwner,
            'canRequestRent' => $canRequestRent,
        ]);
    }

    public function overview(Request $request, Listing $listing): Response
    {
        abort_unless($listing->user_id === $request->user()->id, 403);

        $listing->load('images')->loadCount([
            'views',
            'favorites',
            'conversations',
            'bookings',
            'bookings as accepted_bookings_count' => fn ($query) => $query
                ->where('status', Booking::STATUS_ACCEPTED),
            'bookings as completed_bookings_count' => fn ($query) => $query
                ->where('status', Booking::STATUS_COMPLETED),
        ]);

        return Inertia::render('listings/overview', [
            'listing' => $listing,
            'analytics' => [
                'views' => $listing->views_count,
                'favorites' => $listing->favorites_count,
                'conversations' => $listing->conversations_count,
                'bookings' => $listing->bookings_count,
                'acceptedBookings' => $listing->accepted_bookings_count,
                'completedBookings' => $listing->completed_bookings_count,
            ],
        ]);
    }

    public function edit(Request $request, Listing $listing): Response
    {
        abort_unless($listing->user_id === $request->user()->id, 403);
        abort_if($listing->archived_at !== null, 403, 'Archived listings are soft-deleted listings and cannot be edited. Please restore the listing first.');
        $listing->load('images');

        return Inertia::render('listings/edit', [
            'listing' => $listing,
        ]);
    }

    public function update(Request $request, Listing $listing): RedirectResponse
    {
        abort_unless($listing->user_id === $request->user()->id, 403);
        abort_if($listing->archived_at !== null, 403, 'Archived listings are soft-deleted listings and cannot be edited. Please restore the listing first.');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'brand' => ['required', 'string', 'max:100'],
            'model' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:100'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'condition' => ['required', 'string', 'in:mint,excellent,good,fair,poor'],
            'price_per_day' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
            'status' => ['required', 'string', 'in:available,unavailable'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'max:5120'],
            'removed_image_ids' => ['nullable', 'array'],
            'removed_image_ids.*' => ['integer'],
        ]);

        $removedImageIds = $validated['removed_image_ids'] ?? [];
        $newImages = $request->file('images') ?? [];
        $currentImagesCount = $listing->images()->count();
        $removedCount = $listing->images()->whereIn('id', $removedImageIds)->count();
        $keptCount = $currentImagesCount - $removedCount;

        if ($keptCount + count($newImages) > 10) {
            throw ValidationException::withMessages([
                'images' => 'The total number of images cannot exceed 10.',
            ]);
        }

        $newImagePaths = [];
        $imagesToDelete = [];

        try {
            foreach ($newImages as $image) {
                $path = $image->store('listings', 'public');

                if (! $path) {
                    throw new \RuntimeException('Unable to store an uploaded image.');
                }

                $newImagePaths[] = $path;
            }

            DB::transaction(function () use (
                $validated,
                $listing,
                $removedImageIds,
                $newImagePaths,
                &$imagesToDelete
            ) {
                $listing->update([
                    'title' => $validated['title'],
                    'brand' => $validated['brand'],
                    'model' => $validated['model'],
                    'category' => $validated['category'],
                    'pickup_location' => $validated['pickup_location'],
                    'description' => $validated['description'],
                    'condition' => $validated['condition'],
                    'price_per_day' => $validated['price_per_day'],
                    'status' => $validated['status'],
                ]);

                if (! empty($removedImageIds)) {
                    $imagesToDelete = $listing->images()
                        ->whereIn('id', $removedImageIds)
                        ->get();

                    foreach ($imagesToDelete as $image) {
                        $image->delete();
                    }
                }

                foreach ($newImagePaths as $path) {
                    ListingImage::create([
                        'listing_id' => $listing->id,
                        'image_path' => $path,
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($newImagePaths);

            throw $exception;
        }

        foreach ($imagesToDelete as $image) {
            Storage::disk('public')->delete($image->image_path);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Listing updated successfully!',
        ]);

        return to_route('listings.index');
    }

    public function create(): Response
    {
        return Inertia::render('listings/create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'brand' => ['required', 'string', 'max:100'],
            'model' => ['required', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:100'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'condition' => ['required', 'string', 'in:mint,excellent,good,fair,poor'],
            'price_per_day' => ['required', 'numeric', 'gt:0', 'max:999999.99'],
            'status' => ['required', 'string', 'in:available,unavailable'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'max:5120'],
        ]);

        $storedPaths = [];

        try {
            DB::transaction(function () use ($validated, $request, &$storedPaths) {
                $listing = Listing::create([
                    'user_id' => $request->user()->id,
                    'title' => $validated['title'],
                    'brand' => $validated['brand'],
                    'model' => $validated['model'],
                    'category' => $validated['category'],
                    'pickup_location' => $validated['pickup_location'],
                    'description' => $validated['description'],
                    'condition' => $validated['condition'],
                    'price_per_day' => $validated['price_per_day'],
                    'status' => $validated['status'],
                ]);

                if ($request->hasFile('images')) {
                    foreach ($request->file('images') as $image) {
                        $path = $image->store('listings', 'public');
                        if (! $path) {
                            throw new \RuntimeException('Unable to store an uploaded image.');
                        }
                        $storedPaths[] = $path;
                        ListingImage::create([
                            'listing_id' => $listing->id,
                            'image_path' => $path,
                        ]);
                    }
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Listing created successfully!']);

        return to_route('listings.index');
    }

    public function archive(Request $request, Listing $listing): RedirectResponse
    {
        abort_unless($listing->user_id === $request->user()->id, 403);

        if ($listing->archived_at === null) {
            $listing->update([
                'archived_at' => now(),
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Listing archived successfully!',
        ]);

        return to_route('listings.index');
    }

    public function restore(Request $request, Listing $listing): RedirectResponse
    {
        abort_unless($listing->user_id === $request->user()->id, 403);

        if ($listing->archived_at !== null) {
            $listing->update([
                'archived_at' => null,
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Listing restored successfully!',
        ]);

        return to_route('listings.archived');
    }

    private function recordPublicListingView(Request $request, Listing $listing): void
    {
        $viewerId = $request->user()?->id;

        if ($viewerId === $listing->user_id) {
            return;
        }

        $sessionId = $viewerId === null ? $request->session()->getId() : null;

        DB::transaction(function () use ($listing, $viewerId, $sessionId) {
            Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $windowStart = now()->subDay();

            $recentViews = ListingView::query()
                ->where('listing_id', $listing->id)
                ->where('viewed_at', '>', $windowStart);

            if ($viewerId !== null) {
                $recentViews->where('user_id', $viewerId);
            } else {
                $recentViews->whereNull('user_id')
                    ->where('session_id', $sessionId);
            }

            if (! $recentViews->exists()) {
                ListingView::query()->create([
                    'listing_id' => $listing->id,
                    'user_id' => $viewerId,
                    'session_id' => $sessionId,
                    'viewed_at' => now(),
                ]);
            }
        });
    }
}
