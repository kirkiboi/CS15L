<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FavoriteController extends Controller
{
    public function index(Request $request): Response
    {
        $favorites = $request->user()
            ->favorites()
            ->whereHas('listing')
            ->with(['listing' => function ($query) {
                $query->with('images');
            }])
            ->latest()
            ->orderByDesc('id')
            ->paginate(6)
            ->withQueryString();

        return Inertia::render('favorites', [
            'favorites' => $favorites,
        ]);
    }

    public function store(Request $request, Listing $listing): RedirectResponse
    {
        if ($listing->user_id === $request->user()->id) {
            abort(403, 'You cannot favorite your own listing.');
        }
        abort_if(
            $listing->archived_at !== null,
            404, 'Unfortunately, this listing cannot be added to favorites as this has been archived by the owner. We recommend reaching out to them to see if they are still interested in having the item rented.'
        );

        $request->user()->favorites()->firstOrCreate([
            'listing_id' => $listing->id,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Listing added to favorites!',
        ]);

        return back();
    }

    public function destroy(Request $request, Listing $listing): RedirectResponse
    {
        $page = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
        ])['page'] ?? null;

        $request->user()->favorites()->where('listing_id', $listing->id)->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Listing removed from favorites!',
        ]);

        if ($page !== null) {
            $lastPage = max(
                1,
                (int) ceil($request->user()->favorites()->whereHas('listing')->count() / 6),
            );
            $targetPage = min($page, $lastPage);

            return to_route(
                'favorites.index',
                $targetPage > 1 ? ['page' => $targetPage] : [],
            );
        }

        return back();
    }
}
