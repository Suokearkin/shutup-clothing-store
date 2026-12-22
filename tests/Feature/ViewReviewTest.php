<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViewReviewTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function order(array $attrs = []): Order
    {
        return Order::create($attrs + [
            'customer_name' => 'Ann', 'customer_email' => 'ann@example.com', 'address' => '1 St',
            'total' => 30, 'status' => 'pending',
        ]);
    }

    // --- terms ---------------------------------------------------------

    public function test_terms_say_demo_without_stripe_and_describe_card_payment_with_it(): void
    {
        config(['services.stripe.secret' => null]);
        $this->get('/terms')->assertOk()
            ->assertSee('No real payments are processed')
            ->assertDontSee('secure payment page');

        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->get('/terms')->assertOk()
            ->assertSee('paid by card on Stripe', false)
            ->assertSee('We never see or store your card details')
            ->assertDontSee('No real payments are processed')
            ->assertDontSee('no orders are fulfilled');
    }

    // --- admin product list --------------------------------------------

    public function test_the_delete_confirmation_cannot_be_broken_out_of_by_a_product_title(): void
    {
        Product::factory()->create(['title' => "x');alert(document.cookie);//\nline2", 'handle' => 'evil']);

        $html = $this->actingAs($this->admin())->get('/admin/products')->assertOk()->getContent();

        $this->assertStringNotContainsString("');alert(", $html);
        $this->assertStringContainsString('confirm(\'Delete x\u0027);alert(document.cookie);\/\/\nline2? This cannot be undone.\')', $html);
    }

    // --- product page --------------------------------------------------

    public function test_the_details_toggle_counts_characters_not_bytes(): void
    {
        // 60 characters but 120 bytes: short enough to show in full.
        $short = Product::factory()->create(['description' => str_repeat('é', 60), 'handle' => 'short']);
        $this->get("/products/{$short->handle}")->assertOk()->assertDontSee('id="pdp-more-toggle"', false);

        $long = Product::factory()->create(['description' => str_repeat('é', 100), 'handle' => 'long']);
        $this->get("/products/{$long->handle}")->assertOk()->assertSee('id="pdp-more-toggle"', false);
    }

    // --- cart drawer ---------------------------------------------------

    public function test_the_cart_drawer_builds_its_urls_from_the_app_url(): void
    {
        $this->get('/')->assertOk()->assertSee("var cartBase = '".url('/cart')."/';", false);
    }

    // --- admin order page ----------------------------------------------

    public function test_a_paid_order_shows_when_it_was_paid_and_warns_that_cancelling_does_not_refund(): void
    {
        $order = $this->order(['status' => 'pending', 'paid_at' => now(), 'stripe_session_id' => 'cs_test_9']);

        $this->actingAs($this->admin())->get("/admin/orders/{$order->id}")->assertOk()
            ->assertSee('Paid '.now()->format('M j, Y'))
            ->assertSee('cs_test_9')
            ->assertSee('does not refund the customer');
    }

    public function test_a_cancelled_paid_order_tells_the_admin_to_check_the_refund(): void
    {
        $order = $this->order(['status' => 'cancelled', 'paid_at' => now(), 'stripe_session_id' => 'cs_test_9']);

        $this->actingAs($this->admin())->get("/admin/orders/{$order->id}")->assertOk()
            ->assertSee('paid and then cancelled')
            ->assertSee('refunded in the Stripe dashboard');
    }

    public function test_unpaid_and_demo_orders_say_so_and_have_no_refund_warning(): void
    {
        $waiting = $this->order(['status' => 'pending_payment', 'stripe_session_id' => 'cs_test_1']);
        $demo = $this->order();

        $this->actingAs($this->admin());
        $this->get("/admin/orders/{$waiting->id}")->assertOk()
            ->assertSee('Waiting for the customer to pay on Stripe')->assertDontSee('refund');
        $this->get("/admin/orders/{$demo->id}")->assertOk()
            ->assertSee('Demo order: no payment was taken')->assertDontSee('refund');
    }
}
