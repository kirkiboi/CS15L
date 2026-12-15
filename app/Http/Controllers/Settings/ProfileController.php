<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $nameChangeAvailableAt = $user->name_changed_at === null
            ? null
            : CarbonImmutable::instance($user->name_changed_at)->addDays(30);
        $now = CarbonImmutable::now(config('app.timezone'));

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'memberSince' => $user->created_at === null
                ? null
                : CarbonImmutable::instance($user->created_at)
                    ->setTimezone(config('app.timezone'))
                    ->format('F j, Y'),
            'canChangeName' => $nameChangeAvailableAt === null || $now->greaterThanOrEqualTo($nameChangeAvailableAt),
            'nameChangeAvailableAt' => $nameChangeAvailableAt?->toISOString(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $name = $request->validated('name');

        DB::transaction(function () use ($request, $name): void {
            $user = User::query()
                ->whereKey($request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($user->name === $name) {
                return;
            }

            if ($user->name_changed_at !== null) {
                $nameChangeAvailableAt = CarbonImmutable::instance($user->name_changed_at)->addDays(30);
                $now = CarbonImmutable::now(config('app.timezone'));

                if ($now->lessThan($nameChangeAvailableAt)) {
                    throw ValidationException::withMessages([
                        'name' => 'You can change your name again after 30 days ']);
                }
            }

            $user->name = $name;
            $user->name_changed_at = Carbon::now(config('app.timezone'));
            $user->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
