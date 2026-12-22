<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestOrderLinkingTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $email, ?int $userId = null, string $name = 'Guest Buyer'): Order
    {
        return Order::create([
            'user_id' => $userId, 'customer_name' => $name, 'customer_email' => $email,
            'address' => '1 St', 'total' => 25, 'status' => 'pending',
        ]);
    }

    private function register(string $email): void
    {
        $this->post('/register', [
            'name' => 'New User', 'email' => $email,
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('account.show'));
    }

    public function test_registering_links_earlier_guest_orders_with_the_same_email(): void
    {
        $a = $this->order('jane@example.com');
        $b = $this->order('jane@example.com');

        $this->register('jane@example.com');

        $user = User::where('email', 'jane@example.com')->first();
        $this->assertSame($user->id, $a->fresh()->user_id);
        $this->assertSame($user->id, $b->fresh()->user_id);
        $this->assertSame(2, $user->orders()->count());
    }

    public function test_the_match_ignores_case_and_surrounding_whitespace(): void
    {
        $order = $this->order('Jane.Doe@Example.COM');

        $this->register('jane.doe@example.com');

        $this->assertSame(User::first()->id, $order->fresh()->user_id);
    }

    public function test_linked_orders_appear_on_the_account_page(): void
    {
        $order = $this->order('jane@example.com');

        $this->register('jane@example.com');

        $this->get('/account')->assertOk()->assertSee("Order #{$order->id}");
    }

    public function test_orders_with_other_emails_are_left_alone(): void
    {
        $other = $this->order('someone-else@example.com');

        $this->register('jane@example.com');

        $this->assertNull($other->fresh()->user_id);
    }

    public function test_orders_already_owned_by_another_user_are_not_taken(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $owned = $this->order('jane@example.com', $owner->id);

        $this->register('jane@example.com');

        $this->assertSame($owner->id, $owned->fresh()->user_id);
    }

    public function test_a_new_user_with_no_guest_orders_registers_normally(): void
    {
        $this->register('fresh@example.com');

        $this->assertSame(0, User::first()->orders()->count());
        $this->get('/account')->assertOk()->assertSee('placed any orders yet');
    }

    public function test_a_failed_registration_links_nothing(): void
    {
        $order = $this->order('jane@example.com');

        $this->post('/register', [
            'name' => 'X', 'email' => 'jane@example.com', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->assertNull($order->fresh()->user_id);
    }
}
