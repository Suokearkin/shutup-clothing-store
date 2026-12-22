<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ReadsListFilters;
use App\Http\Controllers\Controller;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Services\StripeGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class OrderController extends Controller
{
    use ReadsListFilters;

    public function index(Request $request): View
    {
        $status = $this->choice($request, 'status', Order::STATUSES);
        $q = $this->searchTerm($request);

        $orders = Order::withStatus($status)
            ->search($q)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20)
            ->withQueryString();

        return view('admin.orders.index', compact('orders', 'status', 'q'));
    }

    public function show(Order $order): View
    {
        $order->load('items');

        return view('admin.orders.show', compact('order'));
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:'.implode(',', Order::STATUSES)],
        ]);
        $new = $validated['status'];

        $changed = false;
        $openSession = null;

        $error = DB::transaction(function () use ($order, $new, &$changed, &$openSession) {
            // Re-read under lock so two admins can't both cancel (and double-restock).
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === $new) {
                return null;
            }

            if (! $locked->canTransitionTo($new)) {
                return "An order that is {$locked->status} can't be changed to {$new}.";
            }

            if ($new === 'cancelled') {
                $locked->restockItems(auth()->id());

                // An unpaid order's Stripe page must stop accepting payment.
                if ($locked->status === 'pending_payment') {
                    $openSession = $locked->stripe_session_id;
                }
            }

            $locked->update(['status' => $new]);
            $changed = true;

            return null;
        });

        if ($error) {
            return redirect()->route('admin.orders.show', $order)->with('error', $error);
        }

        if ($openSession) {
            $this->expireStripeSession($order, $openSession);
        }

        if ($changed && in_array($new, ['shipped', 'cancelled'], true)) {
            $this->notifyCustomer($order->fresh(), $new);
        }

        return redirect()->route('admin.orders.show', $order)->with('status', 'Order status updated.');
    }

    /**
     * Best effort: if Stripe can't be reached the session still expires by itself,
     * and the webhook finds the order already cancelled and does nothing.
     */
    private function expireStripeSession(Order $order, string $sessionId): void
    {
        try {
            app(StripeGateway::class)->expireSession($sessionId);
        } catch (\Throwable $e) {
            Log::warning('Stripe session could not be expired after cancelling the order.', [
                'order_id' => $order->id, 'session' => $sessionId, 'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The status change is already committed, so a mail/queue failure is only
     * logged; it must not turn a successful update into an error for the admin.
     */
    private function notifyCustomer(Order $order, string $status): void
    {
        try {
            Mail::to($order->customer_email)->queue(new OrderStatusUpdatedMail($order, $status));
        } catch (\Throwable $e) {
            Log::error('Order status email could not be queued.', [
                'order_id' => $order->id,
                'status' => $status,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
