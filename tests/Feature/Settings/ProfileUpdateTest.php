<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/profile')
                ->where('memberSince', $user->created_at->format('F j, Y'))
                ->where('canChangeName', true)
                ->where('nameChangeAvailableAt', null)
            );
    }

    public function test_account_route_redirects_to_my_profile()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('account'))
            ->assertRedirect(route('profile.edit'));
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create();
        $email = $user->email;

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame($email, $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->name_changed_at);
    }

    public function test_name_cannot_be_changed_again_within_30_days()
    {
        $user = User::factory()->create();
        $originalName = $user->name;
        $nameChangedAt = CarbonImmutable::now(config('app.timezone'))->subDays(10);
        $user->forceFill(['name_changed_at' => $nameChangedAt])->save();

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => 'Updated Name',
            ])
            ->assertSessionHasErrors('name')
            ->assertRedirect(route('profile.edit'));

        $this->assertSame($originalName, $user->fresh()->name);
        $this->assertSame(
            $nameChangedAt->toDateTimeString(),
            $user->fresh()->name_changed_at->toDateTimeString(),
        );
    }

    public function test_name_can_be_changed_again_after_30_days()
    {
        $user = User::factory()->create();
        $nameChangedAt = CarbonImmutable::now(config('app.timezone'))->subDays(31);
        $user->forceFill(['name_changed_at' => $nameChangedAt])->save();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Updated Name',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('Updated Name', $user->refresh()->name);
        $this->assertTrue($user->name_changed_at->greaterThan($nameChangedAt));
    }

    public function test_user_can_delete_their_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());
    }
}
