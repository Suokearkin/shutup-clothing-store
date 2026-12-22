<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_decrements_stock_by_the_ordered_quantity(): void
    {
        $product = Product::factory()->create(['price' => 50, 'stock' => 10, 'sizes' => ['M']]);
        $key = $product->handle . '|M';

        $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 3],
        ]])->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        $this->assertSame(7, $product->fresh()->stock);
    }

    public function test_checkout_rejects_an_order_that_exceeds_available_stock(): void
    {
        $product = Product::factory()->create(['price' => 50, 'stock' => 2, 'sizes' => ['M']]);
        $key = $product->handle . '|M';

        $response = $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 5],
        ]])->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, Order::count());
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_checkout_with_exactly_the_remaining_stock_succeeds_and_zeroes_it_out(): void
    {
        $product = Product::factory()->create(['price' => 50, 'stock' => 3, 'sizes' => ['M']]);
        $key = $product->handle . '|M';

        $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 3],
        ]])->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        $this->assertSame(1, Order::count());
        $this->assertSame(0, $product->fresh()->stock);
    }
}
