<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 10]);
        $this->assertSame(3, session('cart')["{$product->handle}|M"]['quantity']);

        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 5]);
        $this->assertSame(3, session('cart')["{$product->handle}|M"]['quantity']);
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
}
