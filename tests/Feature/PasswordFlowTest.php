<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordFlowTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC = 'If that email has an account, a password reset link is on its way.';

    // ---- Forgot / reset ----

    public function test_login_page_links_to_forgot_password_and_the_page_renders(): void
    {
        $this->get('/login')->assertSee(route('password.request'), false);
        $this->get('/forgot-password')->assertOk()->assertSee('Send reset link');
    }

    public function test_a_reset_link_is_emailed_to_a_registered_user(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'jane@example.com']);

        $this->post('/forgot-password', ['email' => 'jane@example.com'])
            ->assertSessionHas('status', self::GENERIC);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_an_unknown_email_gets_the_same_answer_and_no_email(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertSessionHas('status', self::GENERIC)
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_the_forgot_password_form_validates_the_email(): void
    {
        $this->post('/forgot-password', ['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->post('/forgot-password', ['email' => ['x']])->assertSessionHasErrors('email');
    }

    public function test_the_emailed_link_leads_to_a_working_reset_form(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->get("/reset-password/{$token}?email=".urlencode($user->email))
            ->assertOk()
            ->assertSee($token, false)
            ->assertSee($user->email, false);
    }

    public function test_a_valid_token_resets_the_password_and_the_new_one_logs_in(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);
        $oldRemember = $user->remember_token;
        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $user->refresh();
        $this->assertTrue(Hash::check('brand-new-pass', $user->password));
        $this->assertNotSame($oldRemember, $user->remember_token);

        $this->post('/login', ['email' => $user->email, 'password' => 'brand-new-pass'])
            ->assertRedirect(route('account.show'));
    }

    public function test_a_token_cannot_be_used_twice(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $payload = [
            'token' => $token, 'email' => $user->email,
            'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ];

        $this->post('/reset-password', $payload)->assertRedirect(route('login'));
        $this->post('/reset-password', ['password' => 'another-pass-1', 'password_confirmation' => 'another-pass-1'] + $payload)
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
    }

    public function test_a_wrong_token_or_wrong_email_does_not_reset(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);
        $token = Password::createToken($user);
        $good = ['password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'];

        $this->post('/reset-password', ['token' => 'wrong', 'email' => $user->email] + $good)->assertSessionHasErrors('email');
        $this->post('/reset-password', ['token' => $token, 'email' => 'other@example.com'] + $good)->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-password-1', $user->fresh()->password));
    }

    public function test_reset_enforces_password_rules(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'long-enough-1', 'password_confirmation' => 'different-1',
        ])->assertSessionHasErrors('password');
    }

    public function test_logged_in_users_are_sent_away_from_the_guest_reset_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/forgot-password')->assertRedirect();
        $this->actingAs($user)->post('/forgot-password', ['email' => $user->email])->assertRedirect();
    }

    public function test_forgot_password_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => 'x@example.com'])->assertStatus(302);
        }

        $this->post('/forgot-password', ['email' => 'x@example.com'])->assertStatus(429);
    }

    // ---- Change password ----

    public function test_the_account_page_has_a_change_password_form(): void
    {
        $this->actingAs(User::factory()->create())->get('/account')
            ->assertOk()
            ->assertSee('Change password')
            ->assertSee(route('account.password'), false);
    }

    public function test_a_user_can_change_their_password_with_the_current_one(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);

        $this->actingAs($user)->put('/account/password', [
            'current_password' => 'old-password-1',
            'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect(route('account.show'))->assertSessionHas('status');

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_a_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);

        $this->actingAs($user)->put('/account/password', [
            'current_password' => 'not-it',
            'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('old-password-1', $user->fresh()->password));
    }

    public function test_change_password_enforces_confirmation_length_and_difference(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);
        $put = fn (array $data) => $this->actingAs($user)->put('/account/password', ['current_password' => 'old-password-1'] + $data);

        $put(['password' => 'brand-new-pass', 'password_confirmation' => 'mismatch-1'])->assertSessionHasErrors('password');
        $put(['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $put(['password' => 'old-password-1', 'password_confirmation' => 'old-password-1'])->assertSessionHasErrors('password');
        $put(['password' => ['x'], 'password_confirmation' => ['x']])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('old-password-1', $user->fresh()->password));
    }

    public function test_guests_cannot_change_a_password(): void
    {
        $this->put('/account/password', [
            'current_password' => 'x', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect(route('login'));
    }

    public function test_change_password_attempts_are_rate_limited(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);
        $attempt = fn () => $this->actingAs($user)->put('/account/password', [
            'current_password' => 'wrong', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $attempt()->assertStatus(302);
        }

        $attempt()->assertStatus(429);
    }
}
