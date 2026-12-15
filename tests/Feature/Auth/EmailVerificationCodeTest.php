<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class EmailVerificationCodeTest extends TestCase
{
    public function test_verification_code_screen_redirects_to_registration_without_a_pending_session(): void
    {
        $this->get(route('verification.code'))
            ->assertRedirect(route('register'));
    }

    public function test_verification_code_screen_redirects_to_registration_for_a_falsey_pending_session(): void
    {
        $this->withSession(['pending_email_verification' => 0])
            ->get(route('verification.code'))
            ->assertRedirect(route('register'));
    }
}
