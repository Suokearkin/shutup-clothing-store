<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductHandleRedirect;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProductHandleRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function rename(Product $product, string $newHandle, array $extra = [])
    {
        return $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->put("/admin/products/{$product->fresh()->handle}", array_merge([
                'title' => $product->title, 'handle' => $newHandle, 'price' => 10,
                'stock' => 5, 'sizes' => 'S, M', 'available' => 1,
            ], $extra));
    }

    public function test_renaming_a_handle_keeps_the_old_url_working_with_a_301(): void
    {
        $product = Product::factory()->create(['handle' => 'old-tee']);

        $this->rename($product, 'new-tee')->assertSessionHasNoErrors();

        $this->assertSame('new-tee', $product->fresh()->handle);
        $this->assertDatabaseHas('product_handle_redirects', ['handle' => 'old-tee', 'product_id' => $product->id]);

        $this->get('/products/old-tee')->assertStatus(301)->assertRedirect('/products/new-tee');
        $this->get('/products/new-tee')->assertOk();
    }

    public function test_the_redirect_keeps_the_query_string(): void
    {
        $product = Product::factory()->create(['handle' => 'old-tee']);
        $this->rename($product, 'new-tee');

        $this->get('/products/old-tee?utm_source=ad&ref=x')
            ->assertStatus(301)
            ->assertRedirect('/products/new-tee?utm_source=ad&ref=x');
    }

    public function test_several_renames_all_redirect_straight_to_the_current_handle(): void
    {
        $product = Product::factory()->create(['handle' => 'one']);
        $this->rename($product, 'two');
        $this->rename($product, 'three');

        $this->get('/products/one')->assertStatus(301)->assertRedirect('/products/three');
        $this->get('/products/two')->assertStatus(301)->assertRedirect('/products/three');
        $this->assertSame(2, ProductHandleRedirect::count());
    }

    public function test_taking_an_old_handle_back_retires_its_redirect(): void
    {
        $product = Product::factory()->create(['handle' => 'one']);
        $this->rename($product, 'two')->assertSessionHasNoErrors();

        $this->rename($product, 'one')->assertSessionHasNoErrors();

        $this->assertSame('one', $product->fresh()->handle);
        $this->get('/products/one')->assertOk();
        $this->get('/products/two')->assertStatus(301)->assertRedirect('/products/one');
        $this->assertDatabaseMissing('product_handle_redirects', ['handle' => 'one']);
        $this->assertDatabaseHas('product_handle_redirects', ['handle' => 'two']);
    }

    public function test_saving_without_changing_the_handle_creates_no_redirect(): void
    {
        $product = Product::factory()->create(['handle' => 'same']);

        $this->rename($product, 'same')->assertSessionHasNoErrors();

        $this->assertSame(0, ProductHandleRedirect::count());
    }

    public function test_another_product_cannot_take_an_active_redirect_handle_on_update(): void
    {
        $first = Product::factory()->create(['handle' => 'first']);
        $second = Product::factory()->create(['handle' => 'second']);
        $this->rename($first, 'first-renamed');

        $this->rename($second, 'first')->assertSessionHasErrors('handle');

        $this->assertSame('second', $second->fresh()->handle);
        $this->get('/products/first')->assertStatus(301)->assertRedirect('/products/first-renamed');
    }

    public function test_a_new_product_cannot_take_an_active_redirect_handle(): void
    {
        $first = Product::factory()->create(['handle' => 'first']);
        $this->rename($first, 'first-renamed');
        $base = ['price' => 5, 'stock' => 1, 'sizes' => 'S'];
        $admin = User::factory()->create(['is_admin' => true]);

        // Explicit handle, and a blank one that falls back to the title's slug.
        $this->actingAs($admin)->post('/admin/products', ['title' => 'Whatever', 'handle' => 'first'] + $base)
            ->assertSessionHasErrors('handle');
        $this->actingAs($admin)->post('/admin/products', ['title' => 'First', 'handle' => ''] + $base)
            ->assertSessionHasErrors('handle');

        $this->assertSame(1, Product::count());
    }

    public function test_deleting_a_product_removes_its_redirects(): void
    {
        $product = Product::factory()->create(['handle' => 'old-tee']);
        $this->rename($product, 'new-tee');

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->delete('/admin/products/new-tee')->assertRedirect();

        $this->assertSame(0, ProductHandleRedirect::count());
        $this->get('/products/old-tee')->assertNotFound();
        $this->get('/products/new-tee')->assertNotFound();
    }

    public function test_a_deleted_products_old_handle_is_free_to_use_again(): void
    {
        $product = Product::factory()->create(['handle' => 'old-tee']);
        $this->rename($product, 'new-tee');
        $this->actingAs(User::factory()->create(['is_admin' => true]))->delete('/admin/products/new-tee');

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post('/admin/products', [
                'title' => 'Fresh', 'handle' => 'old-tee', 'price' => 5, 'stock' => 1, 'sizes' => 'S',
                'new_images' => [UploadedFile::fake()->createWithContent('a.jpg', base64_decode(
                    '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACv/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q=='
                ))],
            ])->assertSessionHasNoErrors();

        $this->get('/products/old-tee')->assertOk();
    }

    public function test_unknown_handles_are_still_a_404(): void
    {
        $this->get('/products/never-existed')->assertNotFound();
    }

    public function test_a_real_product_wins_over_a_stale_redirect_with_the_same_handle(): void
    {
        $owner = Product::factory()->create(['handle' => 'owner']);
        $other = Product::factory()->create(['handle' => 'contested']);
        ProductHandleRedirect::create(['product_id' => $owner->id, 'handle' => 'contested']);

        $this->get('/products/contested')->assertOk();
    }

    public function test_carts_holding_an_old_handle_survive_a_rename(): void
    {
        Mail::fake();
        $product = Product::factory()->create(['handle' => 'old-tee', 'price' => 30, 'stock' => 5, 'sizes' => ['M']]);
        $this->post('/cart/add/old-tee', ['size' => 'M', 'quantity' => 2])->assertSessionHasNoErrors();

        $this->rename($product, 'new-tee', ['sizes' => 'M']);

        $this->get('/cart')->assertOk()
            ->assertSee($product->title)
            ->assertDontSee('no longer available');

        $this->post('/checkout', [
            'first_name' => 'A', 'last_name' => 'B', 'customer_email' => 'a@b.com', 'address' => '1', 'city' => 'X',
        ])->assertRedirect();
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_updating_the_quantity_of_a_line_with_an_old_handle_works(): void
    {
        $product = Product::factory()->create(['handle' => 'old-tee', 'stock' => 5, 'sizes' => ['M']]);
        $this->post('/cart/add/old-tee', ['size' => 'M']);
        $this->rename($product, 'new-tee', ['sizes' => 'M']);
        $key = CartService::lineKey('old-tee', 'M');

        $this->patchJson("/cart/{$key}", ['quantity' => 3])->assertOk()->assertJsonPath('count', 3);
    }

    public function test_adding_to_the_cart_through_an_old_handle_works(): void
    {
        $product = Product::factory()->create(['handle' => 'old-tee', 'stock' => 5, 'sizes' => ['M']]);
        $this->rename($product, 'new-tee', ['sizes' => 'M']);

        $this->postJson('/cart/add/old-tee', ['size' => 'M'])->assertOk()->assertJsonPath('count', 1);
    }

    public function test_the_admin_can_still_open_the_edit_page_through_an_old_handle(): void
    {
        $product = Product::factory()->create(['handle' => 'old-tee']);
        $this->rename($product, 'new-tee');

        $this->get('/admin/products/old-tee/edit')->assertOk()->assertSee('value="new-tee"', false);
    }

    public function test_the_edit_form_explains_redirects_but_the_create_form_does_not(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::factory()->create();

        $this->actingAs($admin)->get("/admin/products/{$product->handle}/edit")
            ->assertSee('the old address keeps working');
        $this->actingAs($admin)->get('/admin/products/create')
            ->assertDontSee('the old address keeps working');
    }

    public function test_a_failed_update_does_not_leave_a_redirect_behind(): void
    {
        $product = Product::factory()->create(['handle' => 'old-tee']);
        Product::updating(fn () => false);

        $this->rename($product, 'new-tee')->assertSessionHas('error');

        $this->assertSame('old-tee', $product->fresh()->handle);
        $this->assertSame(0, ProductHandleRedirect::count());
    }
}
