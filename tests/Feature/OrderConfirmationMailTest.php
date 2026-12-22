<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrderConfirmationMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_queues_an_order_confirmation_email_to_the_customer(): void
    {
        Mail::fake();

        $product = Product::factory()->create(['price' => 50, 'sizes' => ['M']]);
        $key = $product->handle . '|M';

        $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 1],
        ]])->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        $order = Order::first();

        Mail::assertQueued(OrderConfirmationMail::class, function (OrderConfirmationMail $mail) use ($order) {
            return $mail->order->is($order)
                && $mail->hasTo('jane@example.com');
        });
    }

    public function test_no_email_is_queued_when_checkout_fails_for_insufficient_stock(): void
    {
        Mail::fake();

        $product = Product::factory()->create(['price' => 50, 'stock' => 1, 'sizes' => ['M']]);
        $key = $product->handle . '|M';

        $this->withSession(['cart' => [
            $key => ['handle' => $product->handle, 'size' => 'M', 'quantity' => 5],
        ]])->post('/checkout', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'customer_email' => 'jane@example.com',
            'address' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);

        Mail::assertNothingQueued();
    }
}
