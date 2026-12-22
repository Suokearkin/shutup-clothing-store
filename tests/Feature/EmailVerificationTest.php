<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function unverified(): User
    {
        return User::factory()->unverified()->create();
    }

    private function link(User $user, ?string $hash = null, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
            'id' => $user->id, 'hash' => $hash ?? sha1($user->getEmailForVerification()),
        ]);
    }

    public function test_the_account_page_shows_a_banner_with_a_resend_button_until_verified(): void
    {
        $user = $this->unverified();

        $this->actingAs($user)->get('/account')->assertOk()
            ->assertSee("Your email isn't verified yet", false)
            ->assertSee('Resend verification email')
            ->assertSee(route('verification.send'), false);

        $user->markEmailAsVerified();

        $this->actingAs($user->fresh())->get('/account')->assertOk()
            ->assertDontSee('Resend verification email')
            ->assertDontSee('verify-banner');
    }

    public function test_the_verification_notice_page_works_and_redirects_verified_users(): void
    {
        $this->actingAs($this->unverified())->get('/email/verify')->assertOk()->assertSee('Verify your email');

        $this->actingAs(User::factory()->create())->get('/email/verify')->assertRedirect(route('account.show'));
    }

    public function test_a_valid_link_verifies_the_user(): void
    {
        $user = $this->unverified();

        $this->actingAs($user)->get($this->link($user))
            ->assertRedirect(route('account.show'))->assertSessionHas('status');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_tampered_link_is_rejected(): void
    {
        $user = $this->unverified();

        $this->actingAs($user)->get($this->link($user).'x')->assertForbidden();
        $this->actingAs($user)->get(strtok($this->link($user), '?'))->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_link_with_the_wrong_hash_is_rejected(): void
    {
        $user = $this->unverified();

        $this->actingAs($user)->get($this->link($user, sha1('other@example.com')))->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_an_expired_link_is_rejected(): void
    {
        $user = $this->unverified();
        $url = $this->link($user, null, 60);

        $this->travel(61)->minutes();

        $this->actingAs($user)->get($url)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_someone_elses_link_cannot_verify_your_account(): void
    {
        $owner = $this->unverified();
        $other = User::factory()->unverified()->create();

        $this->actingAs($other)->get($this->link($owner))->assertForbidden();

        $this->assertFalse($owner->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_the_link_requires_login(): void
    {
        $user = $this->unverified();

        $this->get($this->link($user))->assertRedirect(route('login'));

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_resending_sends_a_new_email(): void
    {
        Notification::fake();
        $user = $this->unverified();

        $this->actingAs($user)->post('/email/verification-notification')
            ->assertRedirect()->assertSessionHas('status');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_resending_does_nothing_for_a_verified_user(): void
    {
        Notification::fake();

        $this->actingAs(User::factory()->create())->post('/email/verification-notification')
            ->assertRedirect(route('account.show'));

        Notification::assertNothingSent();
    }

    public function test_resending_is_rate_limited(): void
    {
        Notification::fake();
        $user = $this->unverified();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post('/email/verification-notification')->assertRedirect();
        }

        $this->actingAs($user)->post('/email/verification-notification')->assertStatus(429);
        Notification::assertSentToTimes($user, VerifyEmail::class, 6);
    }

    public function test_resending_requires_login(): void
    {
        $this->post('/email/verification-notification')->assertRedirect(route('login'));
    }

    public function test_shopping_and_checkout_do_not_require_a_verified_email(): void
    {
        $this->actingAs($this->unverified())->get('/shop')->assertOk();
    }

    public function test_logging_in_after_opening_a_verification_link_returns_to_that_link(): void
    {
        $user = $this->unverified();
        $user->update(['password' => 'secret-pass-1']);
        $link = $this->link($user);

        $this->get($link)->assertRedirect(route('login'));

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect($link);

        $this->get($link)->assertRedirect(route('account.show'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_normal_login_still_lands_on_the_account_page(): void
    {
        $user = $this->unverified();
        $user->update(['password' => 'secret-pass-1']);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect(route('account.show'));
    }
}
