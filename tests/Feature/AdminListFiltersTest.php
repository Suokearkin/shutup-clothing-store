<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminListFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function order(string $name, string $email, string $status = 'pending'): Order
    {
        return Order::create([
            'customer_name' => $name, 'customer_email' => $email, 'address' => '1 St',
            'total' => 10, 'status' => $status,
        ]);
    }

    private function message(string $name, string $email, bool $read = false): ContactMessage
    {
        return ContactMessage::create([
            'name' => $name, 'email' => $email, 'message' => 'Hello there',
            'read_at' => $read ? now() : null,
        ]);
    }

    // ---------------- Orders ----------------

    public function test_orders_filter_by_each_status(): void
    {
        foreach (['pending', 'shipped', 'delivered', 'cancelled'] as $status) {
            $this->order(ucfirst($status).' Buyer', "{$status}@example.com", $status);
        }

        foreach (['pending', 'shipped', 'delivered', 'cancelled'] as $status) {
            $response = $this->get('/admin/orders?status='.$status)->assertOk();
            $response->assertSee(ucfirst($status).' Buyer');
            foreach (array_diff(['pending', 'shipped', 'delivered', 'cancelled'], [$status]) as $other) {
                $response->assertDontSee(ucfirst($other).' Buyer');
            }
        }
    }

    public function test_orders_without_a_filter_show_everything_and_unknown_status_is_ignored(): void
    {
        $this->order('Alpha Buyer', 'a@example.com', 'pending');
        $this->order('Omega Buyer', 'o@example.com', 'cancelled');

        $this->get('/admin/orders')->assertSee('Alpha Buyer')->assertSee('Omega Buyer');
        $this->get('/admin/orders?status=bogus')->assertOk()->assertSee('Alpha Buyer')->assertSee('Omega Buyer');
    }

    public function test_orders_search_by_id_name_and_email(): void
    {
        $target = $this->order('Zelda Quillfeather', 'zelda.q@example.org');
        $this->order('Someone Else', 'else@example.com');

        $this->get("/admin/orders?q={$target->id}")->assertSee('Zelda Quillfeather')->assertDontSee('Someone Else');
        $this->get('/admin/orders?q='.urlencode("#{$target->id}"))->assertSee('Zelda Quillfeather')->assertDontSee('Someone Else');
        $this->get('/admin/orders?q=quillfeather')->assertSee('Zelda Quillfeather')->assertDontSee('Someone Else');
        $this->get('/admin/orders?q=ZELDA.Q@EXAMPLE.ORG')->assertSee('Zelda Quillfeather')->assertDontSee('Someone Else');
    }

    public function test_orders_search_and_status_combine(): void
    {
        $this->order('Dana Match', 'dana@example.com', 'shipped');
        $this->order('Dana Pending', 'dana2@example.com', 'pending');

        $this->get('/admin/orders?q=dana&status=shipped')
            ->assertSee('Dana Match')->assertDontSee('Dana Pending');
    }

    public function test_an_order_number_search_matches_the_exact_id_only(): void
    {
        $first = $this->order('Ordinary Person', 'p@example.com');
        $this->order('Room 1 Resident', 'r@example.com');

        // Searching the exact id finds that order; a non-matching number finds nothing.
        $this->get('/admin/orders?q=99999')->assertSee('No orders match your filters.');
        $this->get("/admin/orders?q={$first->id}")->assertSee('Ordinary Person');
    }

    public function test_search_wildcards_are_literal(): void
    {
        $this->order('Plain Name', 'plain@example.com');
        $this->order('Fifty% Off', 'sale@example.com');

        $this->get('/admin/orders?q='.urlencode('%'))->assertSee('Fifty% Off')->assertDontSee('Plain Name');
        $this->get('/admin/orders?q='.urlencode('_'))->assertSee('No orders match your filters.');
    }

    public function test_orders_pagination_links_keep_the_filters(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->order("Buyer {$i}", "b{$i}@example.com", 'shipped');
        }
        $this->order('Other Buyer', 'other@example.com', 'pending');

        $page2 = $this->get('/admin/orders?status=shipped&q=buyer&page=2')->assertOk();

        $page2->assertSee('status=shipped', false);
        $page2->assertSee('q=buyer', false);
        $page2->assertDontSee('Other Buyer');
        $this->assertStringContainsString('page=1', $page2->getContent());
    }

    public function test_orders_array_inputs_do_not_crash_and_empty_state_is_explained(): void
    {
        $this->get('/admin/orders?q[]=x&status[]=shipped')->assertOk()->assertSee('No orders yet.');
        $this->order('Someone', 's@example.com');
        $this->get('/admin/orders?q=nomatch')->assertOk()->assertSee('No orders match your filters.');
    }

    public function test_the_filter_form_shows_current_values_and_a_clear_link(): void
    {
        $this->get('/admin/orders?q=jane&status=shipped')
            ->assertSee('value="jane"', false)
            ->assertSee('<option value="shipped" selected>', false)
            ->assertSee('Clear');
        $this->get('/admin/orders')->assertDontSee('Clear');
    }

    // ---------------- Products ----------------

    public function test_products_filter_by_stock(): void
    {
        Product::factory()->create(['title' => 'Stocked Tee', 'stock' => 4]);
        Product::factory()->create(['title' => 'Empty Tee', 'stock' => 0]);

        $this->get('/admin/products?availability=in_stock')->assertSee('Stocked Tee')->assertDontSee('Empty Tee');
        $this->get('/admin/products?availability=sold_out')->assertSee('Empty Tee')->assertDontSee('Stocked Tee');
        $this->get('/admin/products')->assertSee('Stocked Tee')->assertSee('Empty Tee');
        $this->get('/admin/products?availability=nonsense')->assertSee('Stocked Tee')->assertSee('Empty Tee');
    }

    public function test_sold_out_filter_includes_hidden_products_with_no_stock(): void
    {
        Product::factory()->create(['title' => 'Hidden Empty', 'stock' => 0, 'available' => false]);

        $this->get('/admin/products?availability=sold_out')->assertSee('Hidden Empty');
    }

    public function test_products_search_by_title_or_handle(): void
    {
        Product::factory()->create(['title' => 'Harbor Hoodie', 'handle' => 'hoodie-grey']);
        Product::factory()->create(['title' => 'Plain Cap', 'handle' => 'cap-black']);

        $this->get('/admin/products?q=harbor')->assertSee('Harbor Hoodie')->assertDontSee('Plain Cap');
        $this->get('/admin/products?q=cap-black')->assertSee('Plain Cap')->assertDontSee('Harbor Hoodie');
        $this->get('/admin/products?q=nothing-like-this')->assertSee('No products match your filters.');
    }

    public function test_products_search_and_stock_combine_and_paginate_with_query_string(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            Product::factory()->create(['title' => "Tee {$i}", 'stock' => 5, 'sort_order' => $i]);
        }
        Product::factory()->create(['title' => 'Tee Empty', 'stock' => 0, 'sort_order' => 99]);

        $this->get('/admin/products?q=tee&availability=in_stock')->assertDontSee('Tee Empty');

        $page2 = $this->get('/admin/products?q=tee&availability=in_stock&page=2')->assertOk();
        $page2->assertSee('availability=in_stock', false);
        $page2->assertSee('q=tee', false);
        $page2->assertDontSee('Tee Empty');
    }

    public function test_products_wildcards_and_arrays_are_safe(): void
    {
        Product::factory()->create(['title' => '100% Cotton Tee']);
        Product::factory()->create(['title' => 'Plain Tee']);

        $this->get('/admin/products?q='.urlencode('%'))->assertSee('100% Cotton Tee')->assertDontSee('Plain Tee');
        $this->get('/admin/products?q[]=x&availability[]=sold_out')->assertOk()->assertSee('Plain Tee');
    }

    // ---------------- Contact messages ----------------

    public function test_messages_filter_by_read_state(): void
    {
        $this->message('Una Unread', 'una@example.com', false);
        $this->message('Rob Read', 'rob@example.com', true);

        $this->get('/admin/contact-messages?state=unread')->assertSee('Una Unread')->assertDontSee('Rob Read');
        $this->get('/admin/contact-messages?state=read')->assertSee('Rob Read')->assertDontSee('Una Unread');
        $this->get('/admin/contact-messages')->assertSee('Una Unread')->assertSee('Rob Read');
        $this->get('/admin/contact-messages?state=bogus')->assertSee('Una Unread')->assertSee('Rob Read');
    }

    public function test_messages_search_by_name_or_email(): void
    {
        $this->message('Mia Fernsby', 'mia.f@example.net');
        $this->message('Other Person', 'other@example.com');

        $this->get('/admin/contact-messages?q=fernsby')->assertSee('Mia Fernsby')->assertDontSee('Other Person');
        $this->get('/admin/contact-messages?q=MIA.F@')->assertSee('Mia Fernsby')->assertDontSee('Other Person');
        $this->get('/admin/contact-messages?q=zzz')->assertSee('No messages match your filters.');
    }

    public function test_messages_search_and_state_combine_and_paginate_with_query_string(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->message("Sender {$i}", "s{$i}@example.com", false);
        }
        $this->message('Sender Read', 'sr@example.com', true);

        $this->get('/admin/contact-messages?q=sender&state=unread')->assertDontSee('Sender Read');

        $page2 = $this->get('/admin/contact-messages?q=sender&state=unread&page=2')->assertOk();
        $page2->assertSee('state=unread', false);
        $page2->assertSee('q=sender', false);
    }

    public function test_filtering_messages_does_not_mark_them_as_read(): void
    {
        $message = $this->message('Still Unread', 'su@example.com', false);

        $this->get('/admin/contact-messages?q=still')->assertSee('Still Unread');

        $this->assertNull($message->fresh()->read_at);
    }

    // ---------------- Access ----------------

    public function test_filtered_lists_are_still_admin_only(): void
    {
        auth()->logout();

        foreach (['/admin/orders?status=shipped', '/admin/products?q=x', '/admin/contact-messages?state=unread'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->get('/admin/orders?status=shipped')->assertRedirect(route('home'));
    }
}
