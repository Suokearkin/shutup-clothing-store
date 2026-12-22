<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use Tests\TestCase;

class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function cartWith(Product $product, int $quantity = 1, string $size = 'M'): array
    {
        return ['cart' => [
            "{$product->handle}|{$size}" => ['handle' => $product->handle, 'size' => $size, 'quantity' => $quantity],
        ]];
    }

    public function test_cart_page_and_drawer_render_uploaded_storage_images_as_urls(): void
    {
        $product = Product::factory()->create(['images' => ['products/shirt.jpg'], 'price' => 30]);
        $expected = Storage::url('products/shirt.jpg');

        $this->withSession($this->cartWith($product))->get('/cart')
            ->assertOk()->assertSee($expected, false);

        $json = $this->withSession($this->cartWith($product))->getJson('/cart/drawer')->json();
        $this->assertStringContainsString($expected, $json['items_html']);
    }

    public function test_drawer_uses_the_shipping_threshold_constant(): void
    {
        $product = Product::factory()->create(['price' => 50]);

        $html = $this->withSession($this->cartWith($product))->getJson('/cart/drawer')->json('items_html');

        $remaining = number_format(CartService::FREE_SHIPPING_THRESHOLD - 50, 2);
        $this->assertStringContainsString("\${$remaining} away from free shipping", $html);
    }

    public function test_drawer_hides_the_shipping_bar_when_the_total_is_zero(): void
    {
        $product = Product::factory()->create(['price' => 0]);

        $html = $this->withSession($this->cartWith($product))->getJson('/cart/drawer')->json('items_html');

        $this->assertStringNotContainsString('away from free shipping', $html);
        $this->assertStringNotContainsString('cd__ship', $html);
    }

    public function test_search_drawer_script_builds_nodes_instead_of_interpolating_into_inner_html(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringNotContainsString("p.title + '</span>'", $html);
        $this->assertStringNotContainsString('input.value.replace', $html);
        $this->assertStringContainsString('document.createElement', $html);
        $this->assertStringContainsString('node.textContent = text', $html);
    }

    public function test_double_newsletter_signup_creates_one_row_without_error(): void
    {
        $this->post('/newsletter', ['email' => 'A@Example.com'])->assertSessionHas('status', 'Subscribed successfully.');
        $this->post('/newsletter', ['email' => 'a@example.com'])->assertSessionHas('status', 'You are already subscribed.');

        $this->assertSame(1, Subscriber::count());
    }

    public function test_add_to_cart_caps_quantity_at_stock(): void
    {
        $product = Product::factory()->create(['stock' => 3]);

        $key = \App\Services\CartService::lineKey($product->handle, 'M');

        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 10]);
        $this->assertSame(3, session('cart')[$key]['quantity']);

        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 5]);
        $this->assertSame(3, session('cart')[$key]['quantity']);
    }

    public function test_update_quantity_caps_at_stock(): void
    {
        $product = Product::factory()->create(['stock' => 4]);

        $this->withSession($this->cartWith($product, 1))
            ->patch("/cart/{$product->handle}|M", ['quantity' => 15]);

        $this->assertSame(4, session('cart')["{$product->handle}|M"]['quantity']);
    }

    public function test_cart_page_flashes_notices_for_clamped_and_dropped_lines(): void
    {
        $low = Product::factory()->create(['title' => 'Low Tee', 'stock' => 2]);
        $gone = Product::factory()->create(['title' => 'Gone Tee', 'stock' => 0]);
        $cart = $this->cartWith($low, 5)['cart'] + $this->cartWith($gone, 1)['cart'];

        $this->withSession(['cart' => $cart])->get('/cart')
            ->assertOk()
            ->assertSee('Only 2 of Low Tee left', false)
            ->assertSee('Gone Tee is no longer available', false);

        $this->assertSame(2, session('cart')["{$low->handle}|M"]['quantity']);
        $this->assertArrayNotHasKey("{$gone->handle}|M", session('cart'));
    }

    public function test_checkout_with_changed_cart_does_not_place_an_order_and_explains_why(): void
    {
        $product = Product::factory()->create(['stock' => 1, 'title' => 'Last Tee']);

        $response = $this->withSession($this->cartWith($product, 3))->post('/checkout', [
            'first_name' => 'A', 'last_name' => 'B', 'customer_email' => 'a@b.com',
            'address' => '1 St', 'city' => 'X',
        ]);

        $response->assertSessionHas('error');
        $this->assertStringContainsString('Only 1 of Last Tee left', session('error'));
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, session('cart')["{$product->handle}|M"]['quantity']);
    }

    public function test_failed_image_validation_on_update_leaves_no_orphaned_files(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create(['images' => ['products/only.jpg']]);
        Storage::disk('public')->put('products/only.jpg', 'x');

        $response = $this->actingAs($admin)->put("/admin/products/{$product->handle}", [
            'title' => $product->title, 'handle' => $product->handle, 'price' => 10,
            'stock' => 1, 'sizes' => 'S', 'remove_images' => ['products/only.jpg'],
        ]);

        $response->assertSessionHasErrors('new_images');
        $this->assertSame(['products/only.jpg'], Storage::disk('public')->allFiles('products'));
    }

    public function test_update_can_replace_the_only_image_with_an_upload(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create(['images' => ['products/old.jpg']]);
        Storage::disk('public')->put('products/old.jpg', 'x');

        $this->actingAs($admin)->put("/admin/products/{$product->handle}", [
            'title' => $product->title, 'handle' => $product->handle, 'price' => 10,
            'stock' => 1, 'sizes' => 'S', 'remove_images' => ['products/old.jpg'],
            'new_images' => [UploadedFile::fake()->createWithContent('new.jpg', base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP/////////////////////////////////////////////////////////////////////////////////////////////////////////wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACv/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q=='))],
        ])->assertSessionHasNoErrors();

        $files = Storage::disk('public')->allFiles('products');
        $this->assertCount(1, $files);
        $this->assertNotSame('products/old.jpg', $files[0]);
    }

    public function test_destroy_deletes_the_record_and_then_its_image_files(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create(['images' => ['products/bye.jpg']]);
        Storage::disk('public')->put('products/bye.jpg', 'x');

        $this->actingAs($admin)->delete("/admin/products/{$product->handle}")->assertRedirect();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        Storage::disk('public')->assertMissing('products/bye.jpg');
    }

    public function test_seeded_products_are_in_stock(): void
    {
        $this->seed(\Database\Seeders\ProductSeeder::class);

        $this->assertGreaterThan(0, Product::count());
        $this->assertSame(0, Product::where('stock', '<=', 0)->count());
    }

    public function test_newsletter_insert_that_loses_the_race_falls_back_to_the_existing_row(): void
    {
        // The row already exists, as if a concurrent request committed it first.
        // createOrFirst must try the insert first (no check-then-insert window),
        // catch the unique violation, and return the existing row without a 500.
        Subscriber::create(['email' => 'race@example.com', 'source' => 'footer']);

        $queries = [];
        \Illuminate\Support\Facades\DB::beforeExecuting(function ($sql) use (&$queries) {
            if (str_contains($sql, 'subscribers')) {
                $queries[] = strtolower($sql);
            }
        });

        $this->post('/newsletter', ['email' => 'Race@Example.com'])
            ->assertRedirect()
            ->assertSessionHas('status', 'You are already subscribed.');

        $this->assertStringStartsWith('insert into', $queries[0]);
        $this->assertSame(1, Subscriber::where('email', 'race@example.com')->count());
    }

    public function test_update_keeps_old_image_files_when_the_database_update_fails(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create(['images' => ['products/keep.jpg', 'products/drop.jpg']]);
        Storage::disk('public')->put('products/keep.jpg', 'x');
        Storage::disk('public')->put('products/drop.jpg', 'x');

        Product::updating(fn () => throw new \RuntimeException('db down'));

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($admin)->put("/admin/products/{$product->handle}", [
                'title' => $product->title, 'handle' => $product->handle, 'price' => 10,
                'stock' => 1, 'sizes' => 'S', 'remove_images' => ['products/drop.jpg'],
            ]);
            $this->fail('Expected the update to fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('db down', $e->getMessage());
        }

        Storage::disk('public')->assertExists('products/drop.jpg');
        Storage::disk('public')->assertExists('products/keep.jpg');
    }

    private function checkoutPayload(): array
    {
        return ['first_name' => 'A', 'last_name' => 'B', 'customer_email' => 'a@b.com', 'address' => '1 St', 'city' => 'X'];
    }

    public function test_adding_a_product_with_sizes_requires_a_size(): void
    {
        $product = Product::factory()->create(['sizes' => ['S', 'M']]);

        $this->postJson("/cart/add/{$product->handle}", ['quantity' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('size');
        $this->assertNull(session('cart'));

        $this->postJson("/cart/add/{$product->handle}", ['size' => 'S'])->assertOk();
    }

    public function test_adding_a_product_without_sizes_needs_no_size(): void
    {
        $product = Product::factory()->create(['sizes' => []]);

        $this->post("/cart/add/{$product->handle}", ['quantity' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, session('cart')[\App\Services\CartService::lineKey($product->handle, null)]['quantity']);
    }

    public function test_admin_duplicate_handle_slug_is_a_validation_error_not_a_500(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        Product::factory()->create(['handle' => 'my-tee']);
        $other = Product::factory()->create(['handle' => 'other']);
        $base = ['title' => 'x', 'price' => 1, 'stock' => 1, 'sizes' => 'S'];

        $this->actingAs($admin)->put("/admin/products/{$other->handle}", $base + ['handle' => 'My Tee'])
            ->assertSessionHasErrors('handle');

        // Blank handle on create falls back to the title's slug, which also collides.
        $this->actingAs($admin)->post('/admin/products', ['title' => 'My Tee', 'handle' => ''] + $base)
            ->assertSessionHasErrors('handle');
    }

    public function test_admin_can_keep_its_own_handle_on_update(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create(['handle' => 'my-tee']);

        $this->actingAs($admin)->put('/admin/products/my-tee', [
            'title' => 'New title', 'handle' => 'My Tee', 'price' => 1, 'stock' => 1, 'sizes' => 'S',
        ])->assertSessionHasNoErrors();

        $this->assertSame('New title', $product->fresh()->title);
    }

    public function test_cart_drawer_script_checks_response_status_and_shows_errors(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('!r.ok', $html);
        $this->assertStringContainsString('function showError', $html);
        $this->assertStringContainsString('Something went wrong', $html);
        // A failed request returns JSON without items_html, which must not be rendered.
        $this->assertStringContainsString("typeof data.items_html !== 'string'", $html);
    }

    public function test_a_mail_queue_failure_does_not_block_checkout(): void
    {
        $product = Product::factory()->create(['price' => 20, 'stock' => 5, 'sizes' => ['M']]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('queue down'));
        \Illuminate\Support\Facades\Log::shouldReceive('error')->once();

        $response = $this->withSession($this->cartWith($product, 1))->post('/checkout', $this->checkoutPayload());

        $order = Order::first();
        $response->assertRedirect(route('cart.confirmation', $order));
        $this->assertNull(session('cart'));
        $this->assertSame(1, Order::count());
    }

    public function test_checkout_prices_the_order_from_the_locked_product_rows(): void
    {
        Mail::fake();
        $product = Product::factory()->create(['price' => 100, 'stock' => 5, 'sizes' => ['M']]);

        // The cart is priced first (outside the checkout transaction). Then, as the
        // rows are re-read under lock inside the transaction, the DB "has" a new
        // price: simulate that by changing the price on those locked rows.
        $baseline = \Illuminate\Support\Facades\DB::transactionLevel();
        Product::retrieved(function (Product $p) use ($baseline) {
            if (\Illuminate\Support\Facades\DB::transactionLevel() > $baseline) {
                $p->price = 150;
            }
        });

        $this->withSession($this->cartWith($product, 2))->post('/checkout', $this->checkoutPayload());

        $order = Order::with('items')->first();
        $this->assertEquals(300, $order->total);
        $this->assertEquals(150, $order->items->first()->price);
    }

    public function test_search_treats_percent_and_underscore_literally(): void
    {
        Product::factory()->create(['title' => '100% Cotton', 'handle' => 'a']);
        Product::factory()->create(['title' => 'Plain Tee', 'handle' => 'b']);
        Product::factory()->create(['title' => 'Snake_case', 'handle' => 'c']);

        $this->getJson('/search/suggest?q=%25')->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.title', '100% Cotton');
        $this->getJson('/search/suggest?q=_')->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.title', 'Snake_case');
        $this->getJson('/search/suggest?q=cotton')->assertJsonCount(1, 'products');
    }

    public function test_confirmation_email_itemises_shipping_so_lines_match_the_total(): void
    {
        $order = Order::create([
            'customer_name' => 'A', 'customer_email' => 'a@b.com', 'address' => 'x',
            'total' => 35.00, 'status' => 'pending',
        ]);
        $order->items()->create(['product_id' => null, 'title' => 'Tee', 'size' => 'M', 'price' => 30, 'quantity' => 1]);

        $mail = new OrderConfirmationMail($order->fresh());
        $this->assertSame(5.0, $mail->shippingAmount());
        $mail->assertSeeInHtml('Shipping');
        $mail->assertSeeInHtml('$5.00');

        $free = Order::create([
            'customer_name' => 'A', 'customer_email' => 'a@b.com', 'address' => 'x',
            'total' => 80.00, 'status' => 'pending',
        ]);
        $free->items()->create(['product_id' => null, 'title' => 'Jacket', 'size' => 'M', 'price' => 80, 'quantity' => 1]);
        (new OrderConfirmationMail($free->fresh()))->assertSeeInHtml('Free');
    }
}
