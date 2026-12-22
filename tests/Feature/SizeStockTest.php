<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CartService;
use Database\Seeders\ProductSeeder;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SizeStockTest extends TestCase
{
    use RefreshDatabase;

    /** A product whose stock is tracked per size. */
    private function product(array $sizeStocks = ['S' => 2, 'M' => 0, 'L' => 5], array $attrs = []): Product
    {
        $product = Product::factory()->create($attrs + ['sizes' => array_keys($sizeStocks), 'stock' => 0]);
        $product->replaceSizeStocks($sizeStocks);

        return $product->fresh();
    }

    private function checkout()
    {
        return $this->post('/checkout', [
            'first_name' => 'A', 'last_name' => 'B', 'customer_email' => 'a@b.com', 'address' => '1 St', 'city' => 'X',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    // --- model ---------------------------------------------------------

    public function test_each_size_has_its_own_stock_and_the_product_total_is_their_sum(): void
    {
        $product = $this->product();

        $this->assertSame(2, $product->stockFor('S'));
        $this->assertSame(0, $product->stockFor('M'));
        $this->assertSame(5, $product->stockFor('L'));
        $this->assertSame(0, $product->stockFor('XL'), 'An unknown size has no stock.');
        $this->assertSame(7, $product->stock);
        $this->assertTrue($product->isPurchasable());
    }

    public function test_a_product_is_sold_out_only_when_every_size_is(): void
    {
        $product = $this->product(['S' => 0, 'M' => 0]);

        $this->assertTrue($product->isSoldOut());
        $this->assertFalse($product->isPurchasable());
    }

    public function test_a_product_without_size_rows_still_shares_one_pool(): void
    {
        $product = Product::factory()->create(['stock' => 4, 'sizes' => ['S', 'M']]);

        $this->assertFalse($product->usesSizeStock());
        $this->assertSame(4, $product->stockFor('S'));
        $this->assertSame(4, $product->stockFor('M'));
    }

    // --- product page ----------------------------------------------------

    public function test_the_product_page_disables_a_sold_out_size_and_preselects_one_in_stock(): void
    {
        $product = $this->product(['S' => 0, 'M' => 3]);

        $html = $this->get("/products/{$product->handle}")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*name="size"[^>]*value="S"[^>]*disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*value="M"[^>]*disabled/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*value="M"[^>]*checked/', $html);
        $this->assertStringContainsString('S is sold out', $html);
    }

    // --- add to cart -----------------------------------------------------

    public function test_a_sold_out_size_cannot_be_added_but_an_available_one_can(): void
    {
        $product = $this->product(['S' => 2, 'M' => 0]);

        $this->postJson("/cart/add/{$product->handle}", ['size' => 'M'])
            ->assertStatus(422)->assertJsonPath('message', 'Size M is sold out.');
        $this->assertSame([], session('cart', []));

        $this->post("/cart/add/{$product->handle}", ['size' => 'M'])
            ->assertSessionHas('error', 'Size M is sold out.');

        $this->postJson("/cart/add/{$product->handle}", ['size' => 'S'])->assertOk()->assertJsonPath('count', 1);
    }

    public function test_the_cart_quantity_is_capped_by_that_sizes_stock_not_the_products_total(): void
    {
        $product = $this->product(['S' => 2, 'L' => 9]);

        $this->post("/cart/add/{$product->handle}", ['size' => 'S', 'quantity' => 8]);
        $this->assertSame(2, collect(session('cart'))->first()['quantity']);

        $key = CartService::lineKey($product->handle, 'S');
        $this->patchJson("/cart/{$key}", ['quantity' => 6])->assertOk()->assertJsonPath('count', 2);
    }

    public function test_a_cart_line_is_dropped_or_clamped_when_its_size_runs_out(): void
    {
        $product = $this->product(['S' => 3, 'M' => 3]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'S', 'quantity' => 3]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 3]);

        $product->replaceSizeStocks(['S' => 0, 'M' => 1]);

        $response = $this->get('/cart')->assertOk();
        $response->assertSee('is sold out and was removed from your cart');
        $response->assertSee('Only 1 of');
        $this->assertCount(1, session('cart'));
        $this->assertSame(1, collect(session('cart'))->first()['quantity']);
    }

    // --- checkout --------------------------------------------------------

    public function test_checkout_takes_stock_from_the_chosen_size_only_and_logs_it(): void
    {
        Mail::fake();
        $product = $this->product(['S' => 5, 'M' => 4]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 3]);

        $this->checkout()->assertRedirect();

        $product->refresh();
        $this->assertSame(5, $product->stockFor('S'));
        $this->assertSame(1, $product->stockFor('M'));
        $this->assertSame(6, $product->stock);

        $movement = StockMovement::where('reason', 'checkout')->firstOrFail();
        $this->assertSame([$product->id, 'M', -3, 1, 'checkout'], [
            $movement->product_id, $movement->size, $movement->change, $movement->stock_after, $movement->reason,
        ]);
        $this->assertSame(Order::firstOrFail()->id, $movement->order_id);
    }

    public function test_checkout_rejects_when_the_size_ran_out_even_if_other_sizes_have_stock(): void
    {
        $product = $this->product(['S' => 5, 'M' => 1]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M']);

        // Someone else buys the last M after this cart was filled.
        $product->replaceSizeStocks(['S' => 5, 'M' => 0]);

        $this->checkout();

        $this->assertSame(0, Order::count());
        $this->assertSame(5, $product->fresh()->stockFor('S'), 'Other sizes are untouched.');
    }

    public function test_two_sizes_of_one_product_in_one_order_each_come_off_their_own_size(): void
    {
        Mail::fake();
        $product = $this->product(['S' => 2, 'M' => 2]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'S', 'quantity' => 2]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 1]);

        $this->checkout()->assertRedirect();

        $product->refresh();
        $this->assertSame([0, 1, 1], [$product->stockFor('S'), $product->stockFor('M'), $product->stock]);
    }

    public function test_checkout_locks_the_product_and_size_rows(): void
    {
        Mail::fake();
        $product = $this->product(['S' => 2]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'S']);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            // SQLite quotes names with "..." and MySQL with `...`; compare without either.
            $queries[] = str_replace(['"', '`'], '', $query->sql);
        });
        $this->checkout();

        // SQLite drops FOR UPDATE from the SQL, so assert the order instead:
        // the product is read before its size rows and before the stock write.
        $productRead = collect($queries)->search(fn ($q) => str_contains($q, 'from products') && str_contains($q, 'id in'));
        $this->assertNotFalse($productRead);

        $after = collect($queries)->slice($productRead + 1);
        $sizeRead = $after->search(fn ($q) => str_contains($q, 'from product_size_stocks'));
        $write = $after->search(fn ($q) => str_contains($q, 'update product_size_stocks'));
        $this->assertNotFalse($sizeRead, 'Size rows are re-read after the product row is locked.');
        $this->assertNotFalse($write);
        $this->assertLessThan($write, $sizeRead);
    }

    // --- cancel ----------------------------------------------------------

    public function test_cancelling_an_order_restocks_the_size_it_was_bought_in(): void
    {
        Mail::fake();
        $product = $this->product(['S' => 4, 'M' => 4]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 3]);
        $this->checkout();
        $order = Order::firstOrFail();
        $this->assertSame(1, $product->fresh()->stockFor('M'));

        $this->actingAs($this->admin())
            ->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame([4, 4, 8], [$product->stockFor('S'), $product->stockFor('M'), $product->stock]);

        $log = StockMovement::where('reason', 'cancel')->firstOrFail();
        $this->assertSame(['M', 3, 4, $order->id], [$log->size, $log->change, $log->stock_after, $log->order_id]);
    }

    public function test_cancelling_twice_restocks_only_once(): void
    {
        Mail::fake();
        $product = $this->product(['S' => 4]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'S', 'quantity' => 2]);
        $this->checkout();
        $order = Order::firstOrFail();
        $admin = $this->admin();

        $this->actingAs($admin)->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled']);
        $this->actingAs($admin)->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled']);

        $this->assertSame(4, $product->fresh()->stockFor('S'));
    }

    public function test_cancelling_after_the_size_was_removed_from_the_product_does_not_fail(): void
    {
        Mail::fake();
        $product = $this->product(['S' => 3, 'M' => 3]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M']);
        $this->checkout();
        $order = Order::firstOrFail();

        $product->replaceSizeStocks(['S' => 3]);
        $product->update(['sizes' => ['S']]);

        $this->actingAs($this->admin())
            ->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(3, $product->fresh()->stock);
    }

    // --- admin -----------------------------------------------------------

    private function payload(array $extra = []): array
    {
        return array_merge([
            'title' => 'Sized Tee', 'price' => 20, 'stock' => 6, 'sizes' => 'S, M, L',
            'available' => 1, 'description' => 'x',
        ], $extra);
    }

    private function jpeg(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('a.jpg', base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='
        ));
    }

    public function test_admin_can_set_stock_per_size_when_creating_a_product(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/products', $this->payload(['sizes' => 'S:10, M:0, L:3', 'new_images' => [$this->jpeg()]]))
            ->assertSessionHasNoErrors();

        $product = Product::where('handle', 'sized-tee')->firstOrFail();
        $this->assertSame([10, 0, 3], [$product->stockFor('S'), $product->stockFor('M'), $product->stockFor('L')]);
        $this->assertSame(13, $product->stock);
        $this->assertSame(2, StockMovement::where('reason', 'admin')->count(), 'Only sizes that got stock are logged.');
    }

    public function test_sizes_without_a_quantity_share_the_starting_stock(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/products', $this->payload(['stock' => 7, 'sizes' => 'S, M, L', 'new_images' => [$this->jpeg()]]));

        $product = Product::where('handle', 'sized-tee')->firstOrFail();
        $this->assertSame([3, 2, 2], [$product->stockFor('S'), $product->stockFor('M'), $product->stockFor('L')]);
        $this->assertSame(7, $product->stock);
    }

    public function test_admin_edit_changes_one_size_removes_another_and_adds_a_new_one(): void
    {
        $product = $this->product(['S' => 5, 'M' => 5]);

        $this->actingAs($this->admin())->put("/admin/products/{$product->handle}", $this->payload([
            'title' => $product->title, 'handle' => $product->handle,
            'sizes' => 'S:1, L:9', // M dropped, L new
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(['S', 'L'], $product->sizes);
        $this->assertSame([1, 9, 0, 10], [$product->stockFor('S'), $product->stockFor('L'), $product->stockFor('M'), $product->stock]);
        $this->assertSame(2, $product->sizeStocks()->count());

        $changes = StockMovement::where('reason', 'admin')->get()->mapWithKeys(fn ($m) => [$m->size => $m->change]);
        $this->assertEquals(['L' => 9, 'M' => -5, 'S' => -4], $changes->sortKeys()->all());
    }

    public function test_saving_without_quantities_keeps_each_existing_size_as_it_was(): void
    {
        $product = $this->product(['S' => 5, 'M' => 2]);

        $this->actingAs($this->admin())->put("/admin/products/{$product->handle}", $this->payload([
            'title' => $product->title, 'handle' => $product->handle, 'sizes' => 'S, M', 'stock' => 99,
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame([5, 2, 7], [$product->stockFor('S'), $product->stockFor('M'), $product->stock]);
    }

    public function test_an_edit_keeps_stock_sold_while_the_form_was_being_saved(): void
    {
        $product = $this->product(['S' => 5, 'M' => 2]);

        // A sale lands after the request has started but before the edit takes its lock.
        Event::listen(TransactionBeginning::class, function () use ($product) {
            DB::table('product_size_stocks')->where('product_id', $product->id)->where('size', 'S')->update(['stock' => 3]);
        });

        $this->actingAs($this->admin())->put("/admin/products/{$product->handle}", $this->payload([
            'title' => $product->title, 'handle' => $product->handle, 'sizes' => 'S, M',
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame([3, 2, 5], [$product->stockFor('S'), $product->stockFor('M'), $product->stock]);
    }

    public function test_bad_size_quantities_are_rejected(): void
    {
        $admin = $this->admin();

        foreach (['S:abc', 'S:-1', 'S:1.5', 'S:99999999', ' , '] as $sizes) {
            $this->actingAs($admin)
                ->post('/admin/products', $this->payload(['sizes' => $sizes, 'new_images' => [$this->jpeg()]]))
                ->assertSessionHasErrors('sizes');
        }

        $this->assertSame(0, Product::count());
    }

    public function test_the_edit_form_shows_each_sizes_stock_and_the_list_shows_the_breakdown(): void
    {
        $product = $this->product(['S' => 5, 'M' => 0]);
        $admin = $this->admin();

        $this->actingAs($admin)->get("/admin/products/{$product->handle}/edit")
            ->assertOk()->assertSee('value="S:5, M:0"', false);

        $this->actingAs($admin)->get('/admin/products')->assertOk()->assertSee('S: 5')->assertSee('M: 0');
    }

    public function test_deleting_a_product_removes_its_size_rows(): void
    {
        $product = $this->product();

        $this->actingAs($this->admin())->delete("/admin/products/{$product->handle}");

        $this->assertSame(0, DB::table('product_size_stocks')->count());
    }

    public function test_the_seeder_gives_every_size_stock_and_keeps_edits_on_reseed(): void
    {
        $this->seed(ProductSeeder::class);
        $product = Product::first();
        $this->assertTrue($product->usesSizeStock());
        $this->assertSame($product->stock, (int) $product->sizeStocks()->sum('stock'));

        $product->replaceSizeStocks(array_fill_keys($product->sizes, 1));
        $this->seed(ProductSeeder::class);

        $this->assertSame(1, $product->fresh()->stockFor($product->sizes[0]));
    }

    public function test_the_migration_split_keeps_existing_totals(): void
    {
        // Simulate a pre-migration product: sizes and a total, no size rows.
        $product = Product::factory()->create(['sizes' => ['S', 'M', 'L'], 'stock' => 10]);
        DB::table('product_size_stocks')->delete();

        $migration = require base_path('database/migrations/2026_12_24_100000_create_product_size_stocks_and_stock_movements.php');
        $migration->down();
        $migration->up();

        $product->refresh();
        $this->assertSame([4, 3, 3], [$product->stockFor('S'), $product->stockFor('M'), $product->stockFor('L')]);
        $this->assertSame(10, (int) $product->sizeStocks()->sum('stock'));
    }
}
