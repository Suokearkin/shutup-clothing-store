<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_logged_in_users_order_is_associated_with_their_account(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => 50, 'sizes' => ['M']]);
        $key = $product->handle . '|M';

        $this->actingAs($user)->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 1],
        ]])->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        $order = Order::first();
        $this->assertNotNull($order);
        $this->assertSame($user->id, $order->user_id);
    }

    public function test_a_guest_can_still_check_out_without_an_account(): void
    {
        $product = Product::factory()->create(['price' => 50, 'sizes' => ['M']]);
        $key = $product->handle . '|M';

        $response = $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 1],
        ]])->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        $response->assertRedirect();
        $order = Order::first();
        $this->assertNotNull($order);
        $this->assertNull($order->user_id);
    }

    public function test_the_account_page_lists_the_logged_in_users_past_orders(): void
    {
        $user = User::factory()->create();
        $order = Order::create([
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'address' => '123 Main St',
            'total' => 75,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $response->assertSee("Order #{$order->id}");
    }

    public function test_the_account_page_shows_an_empty_state_with_no_orders(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $response->assertSee('placed any orders');
    }

    public function test_the_account_page_does_not_show_another_users_orders(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $theirOrder = Order::create([
            'user_id' => $otherUser->id,
            'customer_name' => $otherUser->name,
            'customer_email' => $otherUser->email,
            'address' => '456 Other St',
            'total' => 40,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($user)->get('/account');

        $response->assertOk();
        $response->assertDontSee("Order #{$theirOrder->id}");
    }
}
