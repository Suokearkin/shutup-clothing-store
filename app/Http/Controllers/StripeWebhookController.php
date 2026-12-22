<?php

namespace App\Http\Controllers;

use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use App\Services\StripeGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Stripe tells us what happened to a payment. Nothing here trusts the request
 * until its signature has been verified, and every handler is safe to run twice
 * (Stripe retries, and may deliver events more than once or out of order).
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeGateway $stripe): JsonResponse
    {
        try {
            $event = $stripe->constructEvent($request->getContent(), $request->header('Stripe-Signature'));
        } catch (\Throwable $e) {
            // Bad or missing signature, malformed body, or no secret configured.
            Log::warning('Stripe webhook rejected.', ['reason' => $e->getMessage()]);

            return response()->json(['error' => 'Invalid signature.'], 400);
        }

        $session = $event->data->object;

        match ($event->type) {
            'checkout.session.completed' => $session->payment_status === 'paid'
                ? $this->markPaid($session)
                : null, // delayed payment methods: wait for async_payment_succeeded
            'checkout.session.async_payment_succeeded' => $this->markPaid($session),
            'checkout.session.expired', 'checkout.session.async_payment_failed' => $this->releaseUnpaid($session),
            default => null,
        };

        return response()->json(['received' => true]);
    }

    private function markPaid(object $session): void
    {
        $queueMailFor = null;

        DB::transaction(function () use ($session, &$queueMailFor) {
            $order = $this->lockOrder($session);
            if (! $order) {
                return;
            }

            if ($order->status !== 'pending_payment') {
                if ($order->status === 'cancelled') {
                    // Paid after we gave up (expired or cancelled by an admin): needs a human.
                    Log::error('Stripe payment received for an order that was already cancelled. Refund it in Stripe.', [
                        'order_id' => $order->id, 'session' => $session->id,
                    ]);
                }

                return; // already processed
            }

            $expected = (int) round($order->total * 100);
            if ((int) $session->amount_total !== $expected || strtolower((string) $session->currency) !== 'usd') {
                Log::error('Stripe payment does not match the order total; the order was left unpaid.', [
                    'order_id' => $order->id, 'expected' => $expected,
                    'paid' => $session->amount_total, 'currency' => $session->currency,
                ]);

                return;
            }

            $order->update(['status' => 'pending', 'paid_at' => now(), 'stripe_session_id' => $session->id]);
            $queueMailFor = $order;
        });

        if ($queueMailFor) {
            // Already committed: a mail failure must not make Stripe retry (it would find nothing to do).
            try {
                Mail::to($queueMailFor->customer_email)->queue(new OrderConfirmationMail($queueMailFor));
            } catch (\Throwable $e) {
                Log::error('Order confirmation email could not be queued.', [
                    'order_id' => $queueMailFor->id, 'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function releaseUnpaid(object $session): void
    {
        DB::transaction(function () use ($session) {
            $order = $this->lockOrder($session);

            if (! $order || $order->status !== 'pending_payment') {
                return; // unknown, paid, or already released: nothing to give back twice
            }

            $order->restockItems();
            $order->update(['status' => 'cancelled']);
        });
    }

    /**
     * The order for this session, row-locked. Found by session id, or by the order id we
     * put in the session's metadata in case the id was never saved.
     */
    private function lockOrder(object $session): ?Order
    {
        $order = Order::where('stripe_session_id', $session->id)->lockForUpdate()->first();

        if (! $order) {
            $orderId = $session->metadata->order_id ?? null;
            $order = $orderId ? Order::whereKey($orderId)->lockForUpdate()->first() : null;
        }

        if (! $order) {
            Log::warning('Stripe webhook for an unknown order.', ['session' => $session->id]);
        } elseif ($order->stripe_session_id && $order->stripe_session_id !== $session->id) {
            Log::warning('Stripe webhook session does not match the order.', ['order_id' => $order->id, 'session' => $session->id]);

            return null;
        }

        return $order;
    }
}
