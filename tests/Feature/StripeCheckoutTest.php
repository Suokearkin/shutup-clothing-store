<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmationMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CartService;
use App\Services\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;
use Tests\TestCase;

class StripeCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_secret';

    private array $sessionParams = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.stripe.secret' => 'sk_test_fake',
            'services.stripe.webhook_secret' => self::WEBHOOK_SECRET,
        ]);
    }

    /** Stripe's session creation is faked; everything else (webhook signature checks) is real. */
    private function fakeStripe(string $sessionId = 'cs_test_1', ?\Throwable $failWith = null): MockInterface
    {
        return $this->partialMock(StripeGateway::class, function (MockInterface $mock) use ($sessionId, $failWith) {
            $mock->shouldReceive('createCheckoutSession')->andReturnUsing(function (array $params) use ($sessionId, $failWith) {
                $this->sessionParams = $params;
                if ($failWith) {
                    throw $failWith;
                }

                return (object) ['id' => $sessionId, 'url' => "https://checkout.stripe.com/c/pay/{$sessionId}"];
            });
        });
    }

    private function product(array $sizeStocks = ['M' => 5], float $price = 30): Product
    {
        $product = Product::factory()->create(['sizes' => array_keys($sizeStocks), 'stock' => 0, 'price' => $price]);
        $product->replaceSizeStocks($sizeStocks);

        return $product->fresh();
    }

    private function checkout()
    {
        return $this->post('/checkout', [
            'first_name' => 'Ann', 'last_name' => 'Payer', 'customer_email' => 'ann@example.com',
            'address' => '1 Main St', 'city' => 'Town',
        ]);
    }

    /** An order waiting for payment, made the real way. */
    private function pendingPaymentOrder(int $quantity = 2, string $sessionId = 'cs_test_1', ?Product &$product = null): Order
    {
        $this->fakeStripe($sessionId);
        $product ??= $this->product(['M' => 5], 30);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => $quantity]);
        $this->checkout()->assertRedirect();

        return Order::firstOrFail();
    }

    private function event(string $type, array $object, ?string $secret = null, ?int $timestamp = null): array
    {
        $payload = json_encode([
            'id' => 'evt_'.uniqid(), 'object' => 'event', 'type' => $type,
            'data' => ['object' => $object + ['object' => 'checkout.session']],
        ]);
        $timestamp ??= time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret ?? self::WEBHOOK_SECRET);

        return [$payload, ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}", 'CONTENT_TYPE' => 'application/json']];
    }

    private function deliver(string $type, array $object, ?string $secret = null, ?int $timestamp = null)
    {
        [$payload, $server] = $this->event($type, $object, $secret, $timestamp);

        return $this->call('POST', '/webhooks/stripe', [], [], [], $server, $payload);
    }

    private function paidSession(Order $order, string $id = 'cs_test_1', array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'payment_status' => 'paid', 'amount_total' => (int) round($order->total * 100),
            'currency' => 'usd', 'metadata' => ['order_id' => (string) $order->id],
        ];
    }

    // --- checkout ---------------------------------------------------------

    public function test_checkout_holds_the_stock_and_sends_the_customer_to_stripe(): void
    {
        Mail::fake();
        $product = $this->product(['M' => 5, 'L' => 3]);
        $this->fakeStripe('cs_test_abc');
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 2]);

        $this->checkout()->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_abc')->assertStatus(303);

        $order = Order::firstOrFail();
        $this->assertSame('pending_payment', $order->status);
        $this->assertSame('cs_test_abc', $order->stripe_session_id);
        $this->assertNull($order->paid_at);
        $this->assertEqualsWithDelta(65.0, (float) $order->total, 0.001); // 60 + $5 shipping

        $product->refresh();
        $this->assertSame([3, 3, 6], [$product->stockFor('M'), $product->stockFor('L'), $product->stock]);
        $this->assertSame('checkout', StockMovement::where('reason', 'checkout')->firstOrFail()->reason);

        $this->assertEmpty(session('cart', []), 'The cart is emptied once the order holds the stock.');
        $this->assertContains($order->id, session('placed_order_ids'));
        Mail::assertNothingQueued(); // confirmation waits for the payment
    }

    public function test_the_stripe_session_carries_the_exact_order_in_cents(): void
    {
        $product = $this->product(['M' => 5], 19.99);
        $this->fakeStripe();
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 3]);
        $this->checkout();

        $order = Order::firstOrFail();
        $p = $this->sessionParams;

        $this->assertSame('payment', $p['mode']);
        $this->assertSame('ann@example.com', $p['customer_email']);
        $this->assertSame((string) $order->id, $p['metadata']['order_id']);
        $this->assertSame($order->trackingUrl() === $p['success_url'], true);
        $this->assertStringContainsString('signature=', $p['success_url']);
        $this->assertSame($order->cancelUrl(), $p['cancel_url']);
        $this->assertStringContainsString('/checkout/cancel/'.$order->id, $p['cancel_url']);
        $this->assertStringContainsString('signature=', $p['cancel_url']);

        $sum = collect($p['line_items'])->sum(fn ($l) => $l['price_data']['unit_amount'] * $l['quantity']);
        $this->assertSame((int) round($order->total * 100), $sum, 'Stripe is asked for exactly the order total.');
        $this->assertSame(1999, $p['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame(3, $p['line_items'][0]['quantity']);
        $this->assertSame('Shipping', collect($p['line_items'])->last()['price_data']['product_data']['name']);

        $this->assertGreaterThanOrEqual(now()->addMinutes(30)->getTimestamp(), $p['expires_at']);
        $this->assertLessThan(now()->addHours(24)->getTimestamp(), $p['expires_at']);
    }

    public function test_free_shipping_orders_have_no_shipping_line(): void
    {
        $product = $this->product(['M' => 5], 40);
        $this->fakeStripe();
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 2]); // $80
        $this->checkout();

        $this->assertCount(1, $this->sessionParams['line_items']);
    }

    public function test_if_stripe_cannot_be_reached_the_order_is_cancelled_and_the_stock_released(): void
    {
        Log::spy();
        $product = $this->product(['M' => 5]);
        $this->fakeStripe(failWith: new \RuntimeException('network down'));
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 2]);

        $this->checkout()->assertRedirect()->assertSessionHas('error');

        $order = Order::firstOrFail();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame(5, $product->fresh()->stockFor('M'));
        $this->assertNotEmpty(session('cart'), 'The customer keeps their cart to try again.');
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'Stripe Checkout Session'))->once();
    }

    public function test_without_stripe_keys_checkout_is_the_demo_flow(): void
    {
        config(['services.stripe.secret' => null]);
        Mail::fake();
        $product = $this->product(['M' => 5]);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M']);

        $order = Order::first();
        $this->checkout()->assertRedirect(route('cart.confirmation', Order::firstOrFail()));

        $this->assertSame('pending', Order::firstOrFail()->status);
        $this->assertNull(Order::firstOrFail()->stripe_session_id);
        Mail::assertQueued(OrderConfirmationMail::class);
    }

    public function test_the_order_page_explains_each_payment_state(): void
    {
        $order = $this->pendingPaymentOrder();

        $this->get($order->trackingUrl())->assertOk()->assertSee('Waiting for your payment');

        $order->update(['status' => 'pending', 'paid_at' => now()]);
        $this->get($order->trackingUrl())->assertOk()->assertSee('Payment received');

        $order->update(['status' => 'cancelled', 'paid_at' => null]);
        $this->get($order->trackingUrl())->assertOk()->assertSee('was not paid and has been cancelled');
    }

    // --- webhook: signature ------------------------------------------------

    public function test_a_webhook_with_a_bad_signature_is_rejected_and_changes_nothing(): void
    {
        $order = $this->pendingPaymentOrder();

        $this->deliver('checkout.session.completed', $this->paidSession($order), 'whsec_wrong')->assertStatus(400);

        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_a_webhook_without_a_signature_is_rejected(): void
    {
        $order = $this->pendingPaymentOrder();
        [$payload] = $this->event('checkout.session.completed', $this->paidSession($order));

        $this->call('POST', '/webhooks/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_a_valid_signature_for_a_different_body_is_rejected(): void
    {
        $order = $this->pendingPaymentOrder();
        [, $server] = $this->event('checkout.session.completed', $this->paidSession($order, 'cs_other'));
        [$forgedPayload] = $this->event('checkout.session.completed', $this->paidSession($order));

        $this->call('POST', '/webhooks/stripe', [], [], [], $server, $forgedPayload)->assertStatus(400);
        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_an_old_signed_event_is_rejected(): void
    {
        $order = $this->pendingPaymentOrder();

        $this->deliver('checkout.session.completed', $this->paidSession($order), null, time() - 3600)->assertStatus(400);

        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_without_a_configured_webhook_secret_nothing_is_accepted(): void
    {
        $order = $this->pendingPaymentOrder();
        config(['services.stripe.webhook_secret' => null]);

        $this->deliver('checkout.session.completed', $this->paidSession($order), '')->assertStatus(400);

        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_the_webhook_route_is_exempt_from_csrf_but_still_needs_a_signature(): void
    {
        $order = $this->pendingPaymentOrder();
        $this->app['env'] = 'local'; // CSRF is skipped under the test environment

        $this->deliver('checkout.session.completed', $this->paidSession($order))->assertOk();
        $this->assertSame('pending', $order->fresh()->status);

        $this->postJson('/webhooks/stripe', [])->assertStatus(400); // not 419
    }

    // --- webhook: completed ------------------------------------------------

    public function test_a_paid_checkout_marks_the_order_paid_and_queues_the_confirmation(): void
    {
        Mail::fake();
        $order = $this->pendingPaymentOrder();

        $this->deliver('checkout.session.completed', $this->paidSession($order))
            ->assertOk()->assertJson(['received' => true]);

        $order->refresh();
        $this->assertSame('pending', $order->status);
        $this->assertNotNull($order->paid_at);
        Mail::assertQueued(OrderConfirmationMail::class, fn ($m) => $m->order->is($order) && $m->hasTo('ann@example.com'));
        $this->assertSame(3, Product::first()->stockFor('M'), 'Paying does not touch the stock again.');
    }

    public function test_a_repeated_completed_event_does_nothing_more(): void
    {
        Mail::fake();
        $order = $this->pendingPaymentOrder();

        $this->deliver('checkout.session.completed', $this->paidSession($order))->assertOk();
        $paidAt = $order->fresh()->paid_at;
        $this->travel(5)->minutes();
        $this->deliver('checkout.session.completed', $this->paidSession($order))->assertOk();

        Mail::assertQueued(OrderConfirmationMail::class, 1);
        $this->assertEquals($paidAt, $order->fresh()->paid_at);
    }

    public function test_an_unpaid_completed_session_waits_for_the_async_payment(): void
    {
        Mail::fake();
        $order = $this->pendingPaymentOrder();

        $this->deliver('checkout.session.completed', $this->paidSession($order, 'cs_test_1', ['payment_status' => 'unpaid']))->assertOk();
        $this->assertSame('pending_payment', $order->fresh()->status);

        $this->deliver('checkout.session.async_payment_succeeded', $this->paidSession($order))->assertOk();
        $this->assertSame('pending', $order->fresh()->status);
        Mail::assertQueued(OrderConfirmationMail::class, 1);
    }

    public function test_a_failed_async_payment_cancels_and_restocks(): void
    {
        $order = $this->pendingPaymentOrder(2);

        $this->deliver('checkout.session.async_payment_failed', $this->paidSession($order, 'cs_test_1', ['payment_status' => 'unpaid']))->assertOk();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(5, Product::first()->stockFor('M'));
    }

    public function test_a_payment_for_the_wrong_amount_does_not_confirm_the_order(): void
    {
        Log::spy();
        Mail::fake();
        $order = $this->pendingPaymentOrder();

        $this->deliver('checkout.session.completed', $this->paidSession($order, 'cs_test_1', ['amount_total' => 100]))->assertOk();

        $this->assertSame('pending_payment', $order->fresh()->status);
        Mail::assertNothingQueued();
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'does not match'))->once();
    }

    public function test_the_order_is_found_by_metadata_if_the_session_id_was_never_saved(): void
    {
        Mail::fake();
        $order = $this->pendingPaymentOrder();
        $order->update(['stripe_session_id' => null]);

        $this->deliver('checkout.session.completed', $this->paidSession($order))->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('cs_test_1', $order->fresh()->stripe_session_id);
    }

    public function test_events_for_unknown_orders_or_types_are_acknowledged_and_ignored(): void
    {
        $order = $this->pendingPaymentOrder();

        $this->deliver('checkout.session.completed', ['id' => 'cs_nope', 'payment_status' => 'paid', 'amount_total' => 1, 'currency' => 'usd'])->assertOk();
        $this->deliver('charge.refunded', ['id' => 'ch_1'])->assertOk();

        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_a_session_id_that_belongs_to_another_order_is_not_applied(): void
    {
        $order = $this->pendingPaymentOrder();

        // Right metadata, wrong session: must not mark this order paid.
        $this->deliver('checkout.session.completed', $this->paidSession($order, 'cs_someone_elses'))->assertOk();

        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    // --- webhook: expired ---------------------------------------------------

    public function test_an_expired_session_cancels_the_order_and_restocks_it(): void
    {
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $this->assertSame(3, $product->fresh()->stockFor('M'));

        $this->deliver('checkout.session.expired', $this->paidSession($order, 'cs_test_1', ['payment_status' => 'unpaid']))->assertOk();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame([5, 5], [$product->fresh()->stockFor('M'), $product->fresh()->stock]);

        $log = StockMovement::where('reason', 'cancel')->firstOrFail();
        $this->assertSame(['M', 2, 5, $order->id], [$log->size, $log->change, $log->stock_after, $log->order_id]);
    }

    public function test_a_repeated_expired_event_restocks_only_once(): void
    {
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $object = $this->paidSession($order, 'cs_test_1', ['payment_status' => 'unpaid']);

        $this->deliver('checkout.session.expired', $object)->assertOk();
        $this->deliver('checkout.session.expired', $object)->assertOk();

        $this->assertSame(5, $product->fresh()->stockFor('M'), 'Not 7: the second event must not restock again.');
        $this->assertSame(1, StockMovement::where('reason', 'cancel')->count());
    }

    public function test_an_expired_event_for_an_already_paid_order_changes_nothing(): void
    {
        Mail::fake();
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $this->deliver('checkout.session.completed', $this->paidSession($order))->assertOk();

        $this->deliver('checkout.session.expired', $this->paidSession($order))->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(3, $product->fresh()->stockFor('M'));
    }

    public function test_a_payment_that_arrives_after_expiry_is_logged_for_a_refund_not_applied(): void
    {
        Log::spy();
        Mail::fake();
        $order = $this->pendingPaymentOrder();
        $this->deliver('checkout.session.expired', $this->paidSession($order))->assertOk();

        $this->deliver('checkout.session.completed', $this->paidSession($order))->assertOk();

        $this->assertSame('cancelled', $order->fresh()->status);
        Mail::assertNothingQueued();
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'already cancelled'))->once();
    }

    // --- admin -------------------------------------------------------------

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_an_unpaid_order_can_only_be_cancelled_by_an_admin(): void
    {
        $order = $this->pendingPaymentOrder();
        $admin = $this->admin();

        $this->actingAs($admin)->patch("/admin/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertSessionHas('error');
        $this->assertSame('pending_payment', $order->fresh()->status);

        $this->actingAs($admin)->get("/admin/orders/{$order->id}")->assertOk()
            ->assertSee('Awaiting payment')->assertDontSee('>Shipped<', false);
    }

    public function test_cancelling_an_unpaid_order_restocks_it_and_closes_the_stripe_page(): void
    {
        Mail::fake();
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $expired = [];
        $this->partialMock(StripeGateway::class, function (MockInterface $mock) use (&$expired) {
            $mock->shouldReceive('expireSession')->andReturnUsing(function ($id) use (&$expired) {
                $expired[] = $id;
            });
        });

        $this->actingAs($this->admin())->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->stockFor('M'));
        $this->assertSame(['cs_test_1'], $expired);
    }

    public function test_a_failing_stripe_call_does_not_stop_the_admin_cancelling(): void
    {
        Mail::fake();
        $order = $this->pendingPaymentOrder();
        $this->partialMock(StripeGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('expireSession')->andThrow(new \RuntimeException('stripe down'));
        });

        $this->actingAs($this->admin())->patch("/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_unpaid_orders_are_not_counted_as_revenue(): void
    {
        $unpaid = $this->pendingPaymentOrder();
        Order::create([
            'customer_name' => 'P', 'customer_email' => 'p@example.com', 'address' => 'x',
            'total' => 40, 'status' => 'pending', 'paid_at' => now(),
        ]);

        $this->actingAs($this->admin())->get('/admin')->assertOk()->assertSee('40.00')->assertDontSee('105.00');
        $this->assertNotNull($unpaid);
    }

    public function test_the_cancelled_email_for_a_paid_order_mentions_the_refund(): void
    {
        $order = $this->pendingPaymentOrder();
        $order->update(['paid_at' => now()]);

        $html = (new OrderStatusUpdatedMail($order->fresh(), 'cancelled'))->render();

        $this->assertStringContainsString('refund', $html);
        $this->assertStringNotContainsString("won't be charged", $html);
    }

    // --- backing out of Stripe's page ----------------------------------

    /** $succeeds: true = Stripe closes the page, false = it refuses, null = it must not be asked. */
    private function expiring(?bool $succeeds = true): MockInterface
    {
        return $this->partialMock(StripeGateway::class, function (MockInterface $mock) use ($succeeds) {
            if ($succeeds === null) {
                $mock->shouldNotReceive('expireSession');

                return;
            }
            $expect = $mock->shouldReceive('expireSession')->with('cs_test_1')->once();
            if (! $succeeds) {
                $expect->andThrow(new \RuntimeException('Stripe is down'));
            }
        });
    }

    public function test_cancelling_on_stripe_restocks_the_order_and_refills_the_cart(): void
    {
        $this->fakeStripe();
        $product = $this->product(['M' => 5], 30);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M', 'quantity' => 2]);
        $this->checkout();
        $order = Order::firstOrFail();
        $this->expiring();
        $this->assertSame(3, $product->fresh()->stockFor('M'));
        $this->assertEmpty(session('cart'));

        $this->get($order->cancelUrl())
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Payment cancelled') && str_contains($m, 'back in your cart'));

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->stockFor('M'));
        $this->assertSame(1, StockMovement::where('order_id', $order->id)->where('reason', StockMovement::CANCEL)->count());

        $line = session('cart')[CartService::lineKey($product->handle, 'M')];
        $this->assertSame([$product->handle, 'M', 2], [$line['handle'], $line['size'], $line['quantity']]);
        $this->get('/cart')->assertOk()->assertSee($product->title);
    }

    public function test_the_signed_link_works_from_another_browser_but_an_unsigned_one_does_not(): void
    {
        $order = $this->pendingPaymentOrder();
        $this->expiring();
        $this->flushSession();

        $this->get("/checkout/cancel/{$order->id}")->assertNotFound();
        $this->assertSame('pending_payment', $order->fresh()->status);

        $this->get($order->cancelUrl())->assertRedirect(route('cart.index'));
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_opening_the_cancel_link_twice_restocks_once_and_does_not_double_the_cart(): void
    {
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $this->expiring();

        $this->get($order->cancelUrl());
        $this->get($order->cancelUrl())->assertRedirect(route('cart.index'));

        $this->assertSame(5, $product->fresh()->stockFor('M'));
        $this->assertSame(1, StockMovement::where('order_id', $order->id)->where('reason', StockMovement::CANCEL)->count());
        $this->assertSame(2, collect(session('cart'))->first()['quantity']);
    }

    public function test_cancelling_adds_to_a_cart_the_customer_already_has_without_duplicating_lines(): void
    {
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $this->expiring();
        $other = $this->product(['L' => 4], 10);
        $this->post("/cart/add/{$other->handle}", ['size' => 'L']);
        $this->post("/cart/add/{$product->handle}", ['size' => 'M']);

        $this->get($order->cancelUrl());

        $cart = session('cart');
        $this->assertCount(2, $cart);
        $this->assertSame(2, $cart[CartService::lineKey($product->handle, 'M')]['quantity']);
    }

    public function test_a_paid_order_is_not_cancelled_by_the_cancel_link(): void
    {
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $this->expiring(null); // never asked: the order is paid
        $order->update(['status' => 'pending', 'paid_at' => now()]);

        $this->get($order->cancelUrl())->assertRedirect()->assertSessionHas('status', 'This order has already been paid.');

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(3, $product->fresh()->stockFor('M'));
        $this->assertEmpty(session('cart'));
    }

    public function test_if_stripe_will_not_close_the_page_the_order_and_its_stock_are_left_alone(): void
    {
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $this->expiring(false);

        $this->get($order->cancelUrl())->assertRedirect()->assertSessionHas('error');

        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->assertSame(3, $product->fresh()->stockFor('M'));
        $this->assertEmpty(session('cart'));
    }

    public function test_cancelling_after_stripe_already_expired_the_session_still_refills_the_cart(): void
    {
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $this->expiring(null); // already cancelled by the webhook, so Stripe isn't asked again

        // The expiry webhook got there first.
        $this->deliver('checkout.session.expired', ['id' => 'cs_test_1', 'metadata' => ['order_id' => (string) $order->id]])->assertOk();
        $this->assertSame(5, $product->fresh()->stockFor('M'));

        $this->get($order->cancelUrl())->assertRedirect(route('cart.index'));
        $this->assertSame(5, $product->fresh()->stockFor('M'));
        $this->assertSame(2, collect(session('cart'))->first()['quantity']);
    }

    public function test_items_whose_product_was_deleted_are_skipped_when_refilling_the_cart(): void
    {
        $product = null;
        $order = $this->pendingPaymentOrder(2, 'cs_test_1', $product);
        $this->expiring();
        $product->delete();

        $this->get($order->cancelUrl())
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('status', 'Payment cancelled. Nothing was charged.');
        $this->assertEmpty(session('cart'));
    }

    // --- what the customer is told -------------------------------------

    public function test_the_checkout_page_describes_stripe_payment_when_stripe_is_on(): void
    {
        $product = $this->product();
        $this->post("/cart/add/{$product->handle}", ['size' => 'M']);

        $this->get('/cart')->assertOk()
            ->assertSee('Pay by card on Stripe', false)
            ->assertSee('Continue to payment')
            ->assertDontSee('no real payment is processed')
            ->assertDontSee('Place order');
    }

    public function test_the_checkout_page_still_says_demo_without_stripe_keys(): void
    {
        config(['services.stripe.secret' => null]);
        $product = $this->product();
        $this->post("/cart/add/{$product->handle}", ['size' => 'M']);

        $this->get('/cart')->assertOk()
            ->assertSee('no real payment is processed', false)
            ->assertSee('Place order')
            ->assertDontSee('Continue to payment');
    }

    public function test_the_waiting_page_refreshes_itself_until_the_payment_is_settled(): void
    {
        $order = $this->pendingPaymentOrder();

        $this->get($order->trackingUrl())->assertOk()
            ->assertSee('<meta http-equiv="refresh" content="10">', false);

        $order->update(['status' => 'pending', 'paid_at' => now()]);

        $this->get($order->trackingUrl())->assertOk()
            ->assertSee('Payment received')
            ->assertDontSee('http-equiv="refresh"', false);
    }
}
