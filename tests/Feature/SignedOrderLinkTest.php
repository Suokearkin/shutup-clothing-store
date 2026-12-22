<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmationMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignedOrderLinkTest extends TestCase
{
    use RefreshDatabase;

    private function order(): Order
    {
        $product = Product::factory()->create();
        $order = Order::create([
            'customer_name' => 'Jane Doe', 'customer_email' => 'jane@example.com',
            'address' => '1 Main St', 'total' => 45, 'status' => 'pending',
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'title' => 'Logo Tee', 'size' => 'M', 'price' => 20, 'quantity' => 2,
        ]);

        return $order;
    }

    public function test_a_valid_signed_link_opens_the_order_without_the_original_session(): void
    {
        $order = $this->order();

        $this->get($order->trackingUrl())->assertOk()->assertSee('Logo Tee');
    }

    public function test_the_plain_url_without_a_session_is_still_404(): void
    {
        $this->get("/order/{$this->order()->id}")->assertNotFound();
    }

    public function test_a_tampered_signature_is_rejected(): void
    {
        $order = $this->order();

        $this->get($order->trackingUrl().'x')->assertNotFound();
    }

    public function test_a_link_cannot_be_reused_for_another_order(): void
    {
        $mine = $this->order();
        $other = $this->order();

        $forged = str_replace("/order/{$mine->id}?", "/order/{$other->id}?", $mine->trackingUrl());

        $this->get($forged)->assertNotFound();
    }

    public function test_extra_or_removed_query_parameters_invalidate_the_link(): void
    {
        $order = $this->order();
        $url = $order->trackingUrl();

        $this->get($url.'&admin=1')->assertNotFound();
        $this->get(strtok($url, '?'))->assertNotFound();
    }

    public function test_an_expired_link_is_rejected(): void
    {
        $order = $this->order();
        $url = $order->trackingUrl();

        $this->travel(Order::TRACKING_LINK_DAYS + 1)->days();

        $this->get($url)->assertNotFound();
    }

    public function test_the_confirmation_email_contains_a_working_link(): void
    {
        $order = $this->order();

        $html = (new OrderConfirmationMail($order))->render();

        $this->assertMatchesRegularExpression('#href="([^"]*/order/'.$order->id.'\?[^"]*signature=[^"]+)"#', $html);
        $this->get($this->linkIn($html))->assertOk();
    }

    public function test_the_status_emails_contain_a_working_link(): void
    {
        $order = $this->order();

        foreach (['shipped', 'cancelled'] as $status) {
            $html = (new OrderStatusUpdatedMail($order, $status))->render();

            $this->get($this->linkIn($html))->assertOk();
        }
    }

    public function test_the_link_only_opens_that_order_and_does_not_log_the_visitor_in(): void
    {
        $order = $this->order();

        $this->get($order->trackingUrl())->assertOk();

        $this->assertGuest();
        $this->get('/account')->assertRedirect();
    }

    private function linkIn(string $html): string
    {
        preg_match('#href="([^"]*/order/\d+\?[^"]*)"#', $html, $m);

        return html_entity_decode($m[1]);
    }
}
