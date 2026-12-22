<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoldOutByStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_product_with_zero_stock_cannot_be_added_to_the_cart_even_if_marked_available(): void
    {
        $product = Product::factory()->create(['available' => true, 'stock' => 0]);

        $response = $this->post("/cart/add/{$product->handle}", ['quantity' => 1]);

        $response->assertSessionHas('error', 'That item is sold out.');
        $this->assertEmpty(session('cart', []));
    }

    public function test_the_product_page_shows_sold_out_for_a_zero_stock_available_product(): void
    {
        $product = Product::factory()->create(['available' => true, 'stock' => 0]);

        $response = $this->get("/products/{$product->handle}");

        $response->assertOk();
        $response->assertSee('Sold out');
    }

    public function test_the_product_page_shows_add_to_cart_for_an_in_stock_available_product(): void
    {
        $product = Product::factory()->create(['available' => true, 'stock' => 5]);

        $response = $this->get("/products/{$product->handle}");

        $response->assertOk();
        $response->assertSee('Add to cart');
    }

    public function test_the_admin_dashboard_sold_out_count_reflects_zero_stock(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        Product::factory()->create(['available' => true, 'stock' => 0]);
        Product::factory()->create(['available' => true, 'stock' => 10]);

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertSeeInOrder(['Sold out', '1']);
    }
}
