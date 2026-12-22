<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RemainingFixesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function orderFor(Product $product, int $qty = 2, string $status = 'pending', float $total = 40): Order
    {
        $order = Order::create([
            'customer_name' => 'A', 'customer_email' => 'a@b.com', 'address' => 'x',
            'total' => $total, 'status' => $status,
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'title' => $product->title, 'size' => 'M',
            'price' => 20, 'quantity' => $qty,
        ]);

        return $order;
    }

    // 1
    public function test_sold_out_products_get_a_badge_on_home_and_shop_grids(): void
    {
        Product::factory()->create(['title' => 'Gone Tee', 'stock' => 0]);
        Product::factory()->create(['title' => 'Here Tee', 'stock' => 5]);

        foreach (['/', '/shop'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-sold-out-badge'), "badge count on {$url}");
        }
    }

    // 2
    public function test_adding_a_sold_out_product_via_json_returns_a_422_message(): void
    {
        $product = Product::factory()->create(['stock' => 0]);

        $this->postJson("/cart/add/{$product->handle}", ['size' => 'M'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'That item is sold out.');
        $this->assertEmpty(session('cart', []));
    }

    public function test_drawer_script_surfaces_the_422_message(): void
    {
        $this->assertStringContainsString('r.status === 422 && data.message', $this->get('/')->getContent());
    }

    // 3
    public function test_the_fake_reservation_timer_is_gone(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringNotContainsString('reserved for', $html);
        $this->assertStringNotContainsString('cart-drawer-timer', $html);
        $this->assertStringNotContainsString('startReserveTimer', $html);
    }

    // 4
    public function test_storefront_scope_filters_unavailable_and_orders_by_sort_order(): void
    {
        Product::factory()->create(['handle' => 'b', 'sort_order' => 2]);
        Product::factory()->create(['handle' => 'a', 'sort_order' => 1]);
        Product::factory()->create(['handle' => 'hidden', 'title' => 'Zzqx Unlisted', 'available' => false]);

        $this->assertSame(['a', 'b'], Product::storefront()->pluck('handle')->all());
        $this->get('/shop')->assertOk()->assertDontSee('Zzqx Unlisted');
    }

    // 5
    public function test_deployment_doc_covers_the_go_live_steps(): void
    {
        $doc = file_get_contents(base_path('DEPLOYMENT.md'));

        foreach (['APP_DEBUG=false', 'APP_ENV=production', 'queue:work', 'is_admin', 'stock'] as $needle) {
            $this->assertStringContainsString($needle, $doc);
        }
    }

    // 6
    public function test_a_removed_size_is_dropped_from_the_cart_with_a_notice_and_blocks_checkout(): void
    {
        $product = Product::factory()->create(['title' => 'Size Tee', 'sizes' => ['S', 'M']]);
        $cart = ['cart' => ["{$product->handle}|L" => ['handle' => $product->handle, 'size' => 'L', 'quantity' => 1]]];

        $this->withSession($cart)->get('/cart')
            ->assertSee('selected size of Size Tee is no longer available', false);
        $this->assertEmpty(session('cart'));

        $this->withSession($cart)->post('/checkout', [
            'first_name' => 'A', 'last_name' => 'B', 'customer_email' => 'a@b.com', 'address' => '1', 'city' => 'X',
        ])->assertSessionHas('error');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_a_still_valid_size_stays_in_the_cart(): void
    {
        $product = Product::factory()->create(['sizes' => ['S', 'M']]);
        $cart = ['cart' => ["{$product->handle}|M" => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 1]]];

        $this->withSession($cart)->get('/cart')->assertDontSee('no longer available');
        $this->assertCount(1, session('cart'));
    }

    // 7
    public function test_admin_can_set_sort_order_on_create_and_update(): void
    {
        $admin = $this->admin();
        $base = ['title' => 'Sorted', 'price' => 5, 'stock' => 1, 'sizes' => 'S'];
        $product = Product::factory()->create(['sort_order' => 3]);

        $this->actingAs($admin)->get("/admin/products/{$product->handle}/edit")->assertSee('name="sort_order"', false);
        $this->actingAs($admin)->get('/admin/products/create')->assertSee('name="sort_order"', false);

        $this->actingAs($admin)->put("/admin/products/{$product->handle}", $base + ['handle' => $product->handle, 'sort_order' => 9])
            ->assertSessionHasNoErrors();
        $this->assertSame(9, $product->fresh()->sort_order);

        // Left blank keeps the existing value; invalid values are rejected.
        $this->actingAs($admin)->put("/admin/products/{$product->handle}", $base + ['handle' => $product->handle]);
        $this->assertSame(9, $product->fresh()->sort_order);
        $this->actingAs($admin)->put("/admin/products/{$product->handle}", $base + ['handle' => $product->handle, 'sort_order' => -1])
            ->assertSessionHasErrors('sort_order');
    }

    // 8
    public function test_delivered_orders_cannot_move_backwards(): void
    {
        $order = $this->orderFor(Product::factory()->create(), 1, 'delivered');

        $this->actingAs($this->admin())->patch("/admin/orders/{$order->id}/status", ['status' => 'pending'])
            ->assertSessionHas('error');
        $this->assertSame('delivered', $order->fresh()->status);
    }

    public function test_pending_can_progress_to_shipped_and_delivered(): void
    {
        $order = $this->orderFor(Product::factory()->create(), 1);
        $admin = $this->admin();

        $this->actingAs($admin)->patch("/admin/orders/{$order->id}/status", ['status' => 'shipped'])->assertSessionHas('status');
        $this->actingAs($admin)->patch("/admin/orders/{$order->id}/status", ['status' => 'delivered'])->assertSessionHas('status');
        $this->assertSame('delivered', $order->fresh()->status);
    }

    public function test_cancelling_an_order_restocks_items_exactly_once(): void
    {
        $product = Product::factory()->create(['stock' => 3]);
        $order = $this->orderFor($product, 2);
        $admin = $this->admin();

        $this->actingAs($admin)->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled']);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock);

        // Repeating the request, or trying to reopen it, never restocks again.
        $this->actingAs($admin)->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled']);
        $this->actingAs($admin)->patch("/admin/orders/{$order->id}/status", ['status' => 'pending'])->assertSessionHas('error');
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_cancelling_skips_items_whose_product_was_deleted(): void
    {
        $product = Product::factory()->create(['stock' => 1]);
        $order = $this->orderFor($product, 2);
        $product->delete();

        $this->actingAs($this->admin())->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_a_delivered_order_cannot_be_cancelled(): void
    {
        $product = Product::factory()->create(['stock' => 1]);
        $order = $this->orderFor($product, 1, 'delivered');

        $this->actingAs($this->admin())->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertSessionHas('error');
        $this->assertSame(1, $product->fresh()->stock);
    }

    // 9
    public function test_dashboard_revenue_excludes_cancelled_orders(): void
    {
        $product = Product::factory()->create();
        $this->orderFor($product, 1, 'pending', 100);
        $this->orderFor($product, 1, 'delivered', 50);
        $this->orderFor($product, 1, 'cancelled', 999);

        $this->actingAs($this->admin())->get('/admin')->assertOk()
            ->assertSee('$150.00', false)
            ->assertDontSee('1,149.00', false);
    }

    // 10
    public function test_login_is_throttled_per_email_and_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'victim@example.com', 'password' => 'wrong'])->assertStatus(302);
        }

        $this->post('/login', ['email' => 'victim@example.com', 'password' => 'wrong'])->assertStatus(429);
        // Same email, different case, is the same bucket.
        $this->post('/login', ['email' => 'VICTIM@example.com', 'password' => 'wrong'])->assertStatus(429);
        // A different account from the same IP is not locked out.
        $this->post('/login', ['email' => 'other@example.com', 'password' => 'wrong'])->assertStatus(302);
    }

    // 11
    public function test_checkout_totals_are_exact_to_the_cent(): void
    {
        Mail::fake();
        $product = Product::factory()->create(['price' => 19.99, 'stock' => 10, 'sizes' => ['M']]);
        $cart = ['cart' => ["{$product->handle}|M" => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 3]]];

        $this->withSession($cart)->post('/checkout', [
            'first_name' => 'A', 'last_name' => 'B', 'customer_email' => 'a@b.com', 'address' => '1', 'city' => 'X',
        ]);

        // 3 x 19.99 = 59.97, below the free-shipping threshold, so +5.00 shipping.
        $this->assertEquals(64.97, Order::first()->total);
    }

    // E-1
    public function test_login_with_an_array_email_is_a_validation_error_not_a_500(): void
    {
        $this->post('/login', ['email' => ['x'], 'password' => 'p'])
            ->assertStatus(302)
            ->assertSessionHasErrors('email');

        $this->postJson('/login', ['email' => ['x'], 'password' => 'p'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_array_emails_still_count_toward_the_throttle_without_crashing(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => ['x'], 'password' => 'p'])->assertStatus(302);
        }

        $this->post('/login', ['email' => ['x'], 'password' => 'p'])->assertStatus(429);
    }

    // E-2
    public function test_size_buttons_have_no_stray_blue_text(): void
    {
        $product = Product::factory()->create(['sizes' => ['S', 'M']]);

        $html = $this->get("/products/{$product->handle}")->assertOk()->getContent();

        $this->assertStringContainsString('peer-checked:bg-[#111]', $html);
        $this->assertStringNotContainsString('text-blue-600', $html);
    }

    // E-3
    public function test_search_script_cancels_stale_requests(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('new AbortController()', $html);
        $this->assertStringContainsString('signal: controller.signal', $html);
        $this->assertStringContainsString('searchController.abort()', $html);
        // A response that is no longer the latest request must be ignored.
        $this->assertStringContainsString('if (searchController !== controller) { return; }', $html);
        $this->assertStringContainsString("err.name === 'AbortError'", $html);
    }

    // M-1
    public function test_sizes_with_a_slash_can_be_added_updated_and_removed(): void
    {
        $product = Product::factory()->create(['sizes' => ['S/M', 'L'], 'stock' => 10]);
        $key = \App\Services\CartService::lineKey($product->handle, 'S/M');

        $this->post("/cart/add/{$product->handle}", ['size' => 'S/M', 'quantity' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, session('cart')[$key]['quantity']);
        $this->assertDoesNotMatchRegularExpression('#[/|]#', $key);

        $this->patch("/cart/{$key}", ['quantity' => 3])->assertRedirect();
        $this->assertSame(3, session('cart')[$key]['quantity']);

        // The drawer JSON path uses the same key in its URLs.
        $this->patchJson("/cart/{$key}", ['quantity' => 2])->assertOk()->assertJsonPath('count', 2);

        $this->delete("/cart/{$key}")->assertRedirect();
        $this->assertArrayNotHasKey($key, session('cart'));
    }

    public function test_cart_page_remove_form_posts_to_a_url_safe_key_for_slash_sizes(): void
    {
        $product = Product::factory()->create(['sizes' => ['S/M']]);
        $key = \App\Services\CartService::lineKey($product->handle, 'S/M');

        $this->post("/cart/add/{$product->handle}", ['size' => 'S/M']);

        $this->get('/cart')->assertOk()->assertSee(route('cart.remove', $key), false);
    }

    public function test_each_size_gets_its_own_cart_line(): void
    {
        $product = Product::factory()->create(['sizes' => ['S/M', 'L'], 'stock' => 10]);

        $this->post("/cart/add/{$product->handle}", ['size' => 'S/M']);
        $this->post("/cart/add/{$product->handle}", ['size' => 'L']);
        $this->post("/cart/add/{$product->handle}", ['size' => 'S/M']);

        $cart = session('cart');
        $this->assertCount(2, $cart);
        $this->assertSame(2, $cart[\App\Services\CartService::lineKey($product->handle, 'S/M')]['quantity']);
        $this->assertSame(1, $cart[\App\Services\CartService::lineKey($product->handle, 'L')]['quantity']);
    }

    public function test_a_legacy_handle_size_cart_line_is_merged_on_the_next_add(): void
    {
        $product = Product::factory()->create(['sizes' => ['M'], 'stock' => 10]);
        $legacy = "{$product->handle}|M";

        $this->withSession(['cart' => [
            $legacy => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 2],
        ]])->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 1]);

        $cart = session('cart');
        $this->assertCount(1, $cart);
        $this->assertSame(3, $cart[\App\Services\CartService::lineKey($product->handle, 'M')]['quantity']);
    }

    public function test_checkout_works_with_hashed_slash_size_lines(): void
    {
        Mail::fake();
        $product = Product::factory()->create(['sizes' => ['S/M'], 'stock' => 5, 'price' => 20]);

        $this->post("/cart/add/{$product->handle}", ['size' => 'S/M', 'quantity' => 2]);
        $this->post('/checkout', [
            'first_name' => 'A', 'last_name' => 'B', 'customer_email' => 'a@b.com', 'address' => '1', 'city' => 'X',
        ]);

        $this->assertSame('S/M', Order::first()->items->first()->size);
        $this->assertSame(3, $product->fresh()->stock);
    }

    // M-5
    private function jpeg(string $name = 'new.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACv/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q=='
        ));
    }

    public function test_new_uploads_are_deleted_when_the_product_update_throws(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create(['images' => ['products/old.jpg']]);
        Storage::disk('public')->put('products/old.jpg', 'x');

        Product::updating(fn () => throw new \RuntimeException('db down'));
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($admin)->put("/admin/products/{$product->handle}", [
                'title' => $product->title, 'handle' => $product->handle, 'price' => 10,
                'stock' => 1, 'sizes' => 'S', 'new_images' => [$this->jpeg('a.jpg'), $this->jpeg('b.jpg')],
            ]);
            $this->fail('Expected the update to fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('db down', $e->getMessage());
        }

        $this->assertSame(['products/old.jpg'], Storage::disk('public')->allFiles('products'));
    }

    public function test_new_uploads_are_deleted_when_the_update_is_refused(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create(['images' => ['products/old.jpg']]);
        Storage::disk('public')->put('products/old.jpg', 'x');

        // Returning false from an `updating` listener cancels the save without throwing.
        Product::updating(fn () => false);

        $this->actingAs($admin)->put("/admin/products/{$product->handle}", [
            'title' => $product->title, 'handle' => $product->handle, 'price' => 10,
            'stock' => 1, 'sizes' => 'S', 'remove_images' => ['products/old.jpg'],
            'new_images' => [$this->jpeg()],
        ])->assertSessionHas('error');

        // Neither the upload nor the image marked for removal was touched on disk.
        $this->assertSame(['products/old.jpg'], Storage::disk('public')->allFiles('products'));
        $this->assertSame(['products/old.jpg'], $product->fresh()->images);
    }

    public function test_a_successful_update_keeps_its_new_uploads(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create(['images' => ['products/old.jpg']]);
        Storage::disk('public')->put('products/old.jpg', 'x');

        $this->actingAs($admin)->put("/admin/products/{$product->handle}", [
            'title' => $product->title, 'handle' => $product->handle, 'price' => 10,
            'stock' => 1, 'sizes' => 'S', 'new_images' => [$this->jpeg()],
        ])->assertSessionHasNoErrors();

        $this->assertCount(2, Storage::disk('public')->allFiles('products'));
        $this->assertCount(2, $product->fresh()->images);
    }

    public function test_uploads_are_deleted_when_product_creation_fails(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);

        Product::creating(fn () => throw new \RuntimeException('db down'));
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($admin)->post('/admin/products', [
                'title' => 'New', 'price' => 10, 'stock' => 1, 'sizes' => 'S', 'new_images' => [$this->jpeg()],
            ]);
            $this->fail('Expected creation to fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('db down', $e->getMessage());
        }

        $this->assertSame([], Storage::disk('public')->allFiles('products'));
    }

    // E-5
    public function test_docs_are_consolidated_into_one_accurate_readme(): void
    {
        foreach (['PROJECT_BLUEPRINT.md', 'PROJECT_OVERVIEW.md', 'PROJECT_SUMMARY.md'] as $old) {
            $this->assertFileDoesNotExist(base_path($old));
        }

        $readme = file_get_contents(base_path('README.md'));
        $this->assertStringContainsString('SHUT.UP', $readme);
        $this->assertStringContainsString('DEPLOYMENT.md', $readme);
        $this->assertStringContainsString('md5(handle|size)', $readme);
        $this->assertStringNotContainsString('About Laravel', $readme);
        $this->assertStringNotContainsString('PCMKR', $readme);
        $this->assertStringNotContainsString('10-minute', $readme);
    }

    public function test_agent_guidelines_replace_the_unexpanded_boost_bootstrap(): void
    {
        $agents = file_get_contents(base_path('AGENTS.md'));
        $claude = file_get_contents(base_path('CLAUDE.md'));

        $this->assertStringNotContainsString('laravel-boost-guidelines', $agents);
        $this->assertStringNotContainsString('laravel-boost-guidelines', $claude);
        $this->assertStringContainsString('php artisan test', $agents);
        $this->assertStringContainsString('@AGENTS.md', $claude);
    }
}
