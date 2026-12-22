<?php

namespace Tests\Feature;

use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrderStatusMailTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $status = 'pending'): Order
    {
        $product = Product::factory()->create(['stock' => 3]);
        $order = Order::create([
            'customer_name' => 'Jane Doe', 'customer_email' => 'jane@example.com',
            'address' => '1 Main St', 'total' => 45, 'status' => $status,
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'title' => 'Logo Tee', 'size' => 'M', 'price' => 20, 'quantity' => 2,
        ]);

        return $order;
    }

    private function setStatus(Order $order, string $status)
    {
        return $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->patch("/admin/orders/{$order->id}/status", ['status' => $status]);
    }

    public function test_shipping_an_order_queues_an_email_to_the_customer(): void
    {
        Mail::fake();
        $order = $this->order();

        $this->setStatus($order, 'shipped')->assertSessionHas('status');

        Mail::assertQueued(OrderStatusUpdatedMail::class, fn (OrderStatusUpdatedMail $mail) =>
            $mail->hasTo('jane@example.com') && $mail->order->is($order) && $mail->status === 'shipped');
        Mail::assertQueuedCount(1);
    }

    public function test_cancelling_an_order_queues_an_email_to_the_customer(): void
    {
        Mail::fake();
        $order = $this->order();

        $this->setStatus($order, 'cancelled')->assertSessionHas('status');

        Mail::assertQueued(OrderStatusUpdatedMail::class, fn (OrderStatusUpdatedMail $mail) =>
            $mail->hasTo('jane@example.com') && $mail->status === 'cancelled');
        Mail::assertQueuedCount(1);
    }

    public function test_delivered_does_not_send_an_email(): void
    {
        Mail::fake();
        $order = $this->order('shipped');

        $this->setStatus($order, 'delivered')->assertSessionHas('status');

        Mail::assertNothingQueued();
    }

    public function test_no_email_when_the_status_does_not_change_or_the_move_is_refused(): void
    {
        Mail::fake();

        $shipped = $this->order('shipped');
        $this->setStatus($shipped, 'shipped');              // unchanged

        $delivered = $this->order('delivered');
        $this->setStatus($delivered, 'cancelled')->assertSessionHas('error'); // not allowed

        Mail::assertNothingQueued();
    }

    public function test_the_emails_describe_the_change(): void
    {
        $order = $this->order();

        $shipped = new OrderStatusUpdatedMail($order, 'shipped');
        $shipped->assertSeeInHtml('has shipped');
        $shipped->assertSeeInHtml('Logo Tee');
        $shipped->assertSeeInHtml('1 Main St');
        $this->assertSame("Your order #{$order->id} has shipped", $shipped->envelope()->subject);

        $cancelled = new OrderStatusUpdatedMail($order, 'cancelled');
        $cancelled->assertSeeInHtml('has been cancelled');
        $cancelled->assertDontSeeInHtml('1 Main St');
        $this->assertSame("Your order #{$order->id} was cancelled", $cancelled->envelope()->subject);
    }

    public function test_a_queue_failure_is_logged_and_does_not_break_the_status_update(): void
    {
        $order = $this->order();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('queue down'));
        Log::shouldReceive('error')->once()->withArgs(fn ($message) => str_contains($message, 'status email'));

        $this->setStatus($order, 'shipped')
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('status', 'Order status updated.')
            ->assertSessionMissing('error');

        $this->assertSame('shipped', $order->fresh()->status);
    }

    public function test_a_queue_failure_on_cancel_still_restocks_and_cancels(): void
    {
        $order = $this->order();
        $product = Product::first();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('queue down'));
        Log::shouldReceive('error')->once();

        $this->setStatus($order, 'cancelled')->assertSessionHas('status');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock);
    }
}
