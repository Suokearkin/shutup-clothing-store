<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Guest orders join an account only after the account's email is verified:
 * anyone can type any address into the register form.
 */
class GuestOrderLinkingTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $email, ?int $userId = null): Order
    {
        return Order::create([
            'user_id' => $userId, 'customer_name' => 'Guest Buyer', 'customer_email' => $email,
            'address' => '1 St', 'total' => 25, 'status' => 'pending',
        ]);
    }

    private function register(string $email): User
    {
        $this->post('/register', [
            'name' => 'New User', 'email' => $email,
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('account.show'));

        return User::where('email', $email)->firstOrFail();
    }

    /** Follow the link from the verification email (as the logged-in user). */
    private function verify(User $user)
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id, 'hash' => sha1($user->getEmailForVerification()),
        ]);

        return $this->actingAs($user)->get($url);
    }

    public function test_registering_does_not_link_guest_orders(): void
    {
        $order = $this->order('jane@example.com');

        $user = $this->register('jane@example.com');

        $this->assertNull($order->fresh()->user_id);
        $this->assertSame(0, $user->orders()->count());
        $this->assertFalse($user->hasVerifiedEmail());
    }

    public function test_an_unverified_account_does_not_see_the_guest_orders_on_its_account_page(): void
    {
        $order = $this->order('victim@example.com');

        $this->register('victim@example.com');

        $this->get('/account')->assertOk()
            ->assertDontSee("Order #{$order->id}")
            ->assertSee('placed any orders yet');
    }

    public function test_verifying_the_email_links_earlier_guest_orders(): void
    {
        $a = $this->order('jane@example.com');
        $b = $this->order('jane@example.com');
        $user = $this->register('jane@example.com');

        $this->verify($user)->assertRedirect(route('account.show'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertSame($user->id, $a->fresh()->user_id);
        $this->assertSame($user->id, $b->fresh()->user_id);
    }

    public function test_linked_orders_appear_on_the_account_page_after_verifying(): void
    {
        $order = $this->order('jane@example.com');
        $user = $this->register('jane@example.com');

        $this->verify($user);

        $this->get('/account')->assertOk()->assertSee("Order #{$order->id}");
    }

    public function test_orders_placed_between_registering_and_verifying_are_linked_too(): void
    {
        $user = $this->register('jane@example.com');
        $later = $this->order('jane@example.com');

        $this->verify($user);

        $this->assertSame($user->id, $later->fresh()->user_id);
    }

    public function test_the_match_ignores_case(): void
    {
        $order = $this->order('Jane.Doe@Example.COM');
        $user = $this->register('jane.doe@example.com');

        $this->verify($user);

        $this->assertSame($user->id, $order->fresh()->user_id);
    }

    public function test_orders_with_other_emails_are_left_alone(): void
    {
        $other = $this->order('someone-else@example.com');
        $user = $this->register('jane@example.com');

        $this->verify($user);

        $this->assertNull($other->fresh()->user_id);
    }

    public function test_orders_already_owned_by_another_user_are_not_taken(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $owned = $this->order('jane@example.com', $owner->id);
        $user = $this->register('jane@example.com');

        $this->verify($user);

        $this->assertSame($owner->id, $owned->fresh()->user_id);
    }

    public function test_a_failed_registration_links_nothing(): void
    {
        $order = $this->order('jane@example.com');

        $this->post('/register', [
            'name' => 'X', 'email' => 'jane@example.com', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->assertNull($order->fresh()->user_id);
    }

    public function test_verifying_twice_is_harmless(): void
    {
        $user = $this->register('jane@example.com');
        $this->verify($user);
        $order = $this->order('jane@example.com');

        $this->verify($user)->assertRedirect(route('account.show'));

        $this->assertNull($order->fresh()->user_id, 'A second visit must not start linking new guest orders.');
    }

    public function test_a_new_user_with_no_guest_orders_registers_normally(): void
    {
        $this->register('fresh@example.com');

        $this->get('/account')->assertOk()->assertSee('placed any orders yet');
    }

    public function test_registering_sends_the_verification_email(): void
    {
        Notification::fake();

        $user = $this->register('jane@example.com');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registering_still_works_if_the_verification_email_cannot_be_sent(): void
    {
        Event::listen(Registered::class, fn () => throw new \RuntimeException('mail down'));

        $user = $this->register('jane@example.com');

        $this->assertNotNull($user->id);
        $this->get('/account')->assertOk()->assertSee('Resend verification email');
    }
}
