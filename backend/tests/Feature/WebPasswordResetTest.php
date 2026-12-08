<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WebPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_full_web_password_reset_flow(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reset-me@example.com']);

        $this->post('/forgot-password', ['email' => 'reset-me@example.com'])->assertRedirect();
        Notification::assertSentTo($user, ResetPassword::class);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $this->assertNotEmpty($token);

        // The link in the email resolves to the reset page.
        $url = route('password.reset', ['token' => $token, 'email' => 'reset-me@example.com']);
        $this->get($url)->assertOk();

        // An invalid token is rejected.
        $this->post('/reset-password', [
            'token' => 'not-a-real-token',
            'email' => 'reset-me@example.com',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertSessionHasErrors('email');
        $this->assertFalse(Hash::check('new-password123', $user->fresh()->password));

        // Submitting the real token resets the password and logs the user in.
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'reset-me@example.com',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('new-password123', $user->fresh()->password));

        // The token is single-use.
        $this->post('/logout')->assertRedirect('/');
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'reset-me@example.com',
            'password' => 'another-password123',
            'password_confirmation' => 'another-password123',
        ])->assertSessionHasErrors('email');
    }

    public function test_reset_link_for_unknown_email_does_not_leak_the_account(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHasErrors('email');
        Notification::assertNothingSent();
    }
}
