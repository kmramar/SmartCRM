<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use DatabaseTransactions;

    private const RESET_LINK_STATUS = 'If an account exists for that email, a password reset link has been sent.';

    private const RESET_SUCCESS_STATUS = 'Your password has been reset. You can now sign in.';

    public function test_reset_token_table_exists_in_the_isolated_test_database(): void
    {
        $this->assertTrue(Schema::hasTable(config('auth.passwords.users.table')));
    }

    public function test_reset_password_page_receives_token_and_email_from_url(): void
    {
        $this->get('/reset-password/example-token?email=reset%40example.test')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Auth/ResetPassword')
                ->where('token', 'example-token')
                ->where('email', 'reset@example.test'));
    }

    public function test_registered_email_receives_a_reset_notification_and_generic_status(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-request@example.test',
        ]);
        Notification::fake();

        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status', self::RESET_LINK_STATUS);

        Notification::assertSentTo($user, ResetPasswordNotification::class);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);

        $this->get('/forgot-password')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Auth/ForgotPassword')
                ->where('flash.status', self::RESET_LINK_STATUS));
    }

    public function test_unknown_email_receives_the_same_generic_response_without_notification(): void
    {
        Notification::fake();

        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'unknown-reset@example.test'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status', self::RESET_LINK_STATUS);

        Notification::assertNothingSent();
    }

    public function test_forgot_password_rejects_an_invalid_email(): void
    {
        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'invalid-email'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHasErrors(['email']);
    }

    public function test_valid_token_resets_password_and_user_can_log_in_with_it(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-valid@example.test',
        ]);
        $token = Password::createToken($user);

        $this->from('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->post('/reset-password', $this->validResetData($user, $token))
            ->assertRedirect('/login')
            ->assertSessionHas('status', self::RESET_SUCCESS_STATUS);

        $user->refresh();
        $this->assertNotSame('Secure#NewPass456', $user->password);
        $this->assertTrue(Hash::check('Secure#NewPass456', $user->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertGuest();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'Secure#NewPass456',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_token_is_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-invalid@example.test',
        ]);

        $this->from('/reset-password/invalid-token?email='.urlencode($user->email))
            ->post('/reset-password', $this->validResetData($user, 'invalid-token'))
            ->assertRedirect('/reset-password/invalid-token?email='.urlencode($user->email))
            ->assertSessionHasErrors([
                'email' => 'This password reset link is invalid or has expired.',
            ]);
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-expired@example.test',
        ]);
        $token = Password::createToken($user);

        DB::table(config('auth.passwords.users.table'))
            ->where('email', $user->email)
            ->update([
                'created_at' => now()->subMinutes(config('auth.passwords.users.expire') + 1),
            ]);

        $this->from('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->post('/reset-password', $this->validResetData($user, $token))
            ->assertSessionHasErrors([
                'email' => 'This password reset link is invalid or has expired.',
            ]);
    }

    public function test_used_reset_token_cannot_be_reused(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-reused@example.test',
        ]);
        $token = Password::createToken($user);
        $data = $this->validResetData($user, $token);

        $this->post('/reset-password', $data)
            ->assertRedirect('/login');

        $this->from('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->post('/reset-password', $data)
            ->assertSessionHasErrors([
                'email' => 'This password reset link is invalid or has expired.',
            ]);
    }

    public function test_password_confirmation_mismatch_is_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-mismatch@example.test',
        ]);
        $token = Password::createToken($user);

        $this->from('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->post('/reset-password', $this->validResetData($user, $token, [
                'password_confirmation' => 'Different#Pass456',
            ]))
            ->assertSessionHasErrors(['password']);
    }

    public function test_reset_password_enforces_registration_password_strength_rules(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-weak@example.test',
        ]);
        $token = Password::createToken($user);

        $this->from('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->post('/reset-password', $this->validResetData($user, $token, [
                'password' => 'weakpassword123',
                'password_confirmation' => 'weakpassword123',
            ]))
            ->assertSessionHasErrors(['password']);
    }

    private function validResetData(User $user, string $token, array $overrides = []): array
    {
        return array_merge([
            'token' => $token,
            'email' => $user->email,
            'password' => 'Secure#NewPass456',
            'password_confirmation' => 'Secure#NewPass456',
        ], $overrides);
    }
}
