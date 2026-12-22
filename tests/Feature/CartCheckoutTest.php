<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_to_cart_stores_the_item_in_the_session(): void
    {
        $product = Product::factory()->create(['price' => 50]);

        $response = $this->post("/cart/add/{$product->handle}", [
            'size' => 'M',
            'quantity' => 2,
        ]);

        $response->assertRedirect();
        $key = \App\Services\CartService::lineKey($product->handle, 'M');
        $this->assertSame(2, session('cart')[$key]['quantity']);
    }

    public function test_adding_to_an_existing_line_caps_the_quantity_at_twenty(): void
    {
        $product = Product::factory()->create(['price' => 50]);
        $key = \App\Services\CartService::lineKey($product->handle, 'M');

        $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 15],
        ]])->post("/cart/add/{$product->handle}", [
            'size' => 'M',
            'quantity' => 10,
        ]);

        $this->assertSame(20, session('cart')[$key]['quantity']);
    }

    public function test_cannot_add_more_than_twenty_in_a_single_request(): void
    {
        $product = Product::factory()->create();

        $response = $this->post("/cart/add/{$product->handle}", [
            'quantity' => 21,
        ]);

        $response->assertSessionHasErrors('quantity');
    }

    public function test_update_quantity_changes_the_cart_line(): void
    {
        $product = Product::factory()->create(['price' => 50]);
        $key = $product->handle . '|M';

        $response = $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 1],
        ]])->patch('/cart/' . $key, ['quantity' => 4]);

        $response->assertRedirect();
        $this->assertSame(4, session('cart')[$key]['quantity']);
    }

    public function test_update_quantity_to_zero_removes_the_line(): void
    {
        $product = Product::factory()->create();
        $key = $product->handle . '|M';

        $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 1],
        ]])->patch('/cart/' . $key, ['quantity' => 0]);

        $this->assertArrayNotHasKey($key, session('cart'));
    }

    public function test_remove_deletes_the_cart_line(): void
    {
        $product = Product::factory()->create();
        $key = $product->handle . '|M';

        $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 1],
        ]])->delete('/cart/' . $key);

        $this->assertArrayNotHasKey($key, session('cart'));
    }

    public function test_checkout_creates_an_order_with_its_items_and_clears_the_cart(): void
    {
        $product = Product::factory()->create(['price' => 100, 'sizes' => ['M']]);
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

        $order = Order::first();
        $response->assertRedirect(route('cart.confirmation', $order));

        $this->assertNotNull($order);
        $this->assertSame('jane@example.com', $order->customer_email);
        $this->assertCount(1, $order->items);
        $this->assertSame(100.0, (float) $order->items->first()->price);
        $this->assertEmpty(session('cart', []));
    }

    public function test_checkout_rejects_an_empty_cart(): void
    {
        $response = $this->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        $response->assertRedirect();
        $this->assertSame(0, Order::count());
    }

    public function test_the_session_that_placed_an_order_can_view_its_confirmation(): void
    {
        $product = Product::factory()->create(['price' => 100, 'sizes' => ['M']]);
        $key = $product->handle . '|M';

        $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 1],
        ]])->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        $order = Order::first();

        $response = $this->get(route('cart.confirmation', $order));

        $response->assertOk();
    }

    public function test_a_different_session_cannot_view_someone_elses_order_confirmation(): void
    {
        $product = Product::factory()->create(['price' => 100, 'sizes' => ['M']]);
        $key = $product->handle . '|M';

        $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 1],
        ]])->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        $order = Order::first();

        // Simulate a brand new, unrelated visitor session.
        $this->flushSession();

        $response = $this->get(route('cart.confirmation', $order));

        $response->assertNotFound();
    }

    public function test_a_guest_cannot_view_an_order_confirmation_it_never_placed(): void
    {
        $order = Order::create([
            'customer_name' => 'Someone Else',
            'customer_email' => 'other@example.com',
            'address' => '456 Other St',
            'total' => 42,
            'status' => 'pending',
        ]);

        $response = $this->get(route('cart.confirmation', $order));

        $response->assertNotFound();
    }
}
