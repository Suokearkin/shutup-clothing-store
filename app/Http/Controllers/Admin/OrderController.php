<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ReadsListFilters;
use App\Http\Controllers\Controller;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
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

        $error = DB::transaction(function () use ($order, $new, &$changed) {
            // Re-read under lock so two admins can't both cancel (and double-restock).
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === $new) {
                return null;
            }

            if (! $locked->canTransitionTo($new)) {
                return "An order that is {$locked->status} can't be changed to {$new}.";
            }

            if ($new === 'cancelled') {
                foreach ($locked->items()->whereNotNull('product_id')->get() as $item) {
                    // Lock the product first (same order as checkout), then put the units back on their size.
                    $product = Product::whereKey($item->product_id)->lockForUpdate()->first();
                    $product?->lockSizeStocks()
                        ->changeStock($item->size, $item->quantity, StockMovement::CANCEL, $locked->id, auth()->id());
                }
            }

            $locked->update(['status' => $new]);
            $changed = true;

            return null;
        });

        if ($error) {
            return redirect()->route('admin.orders.show', $order)->with('error', $error);
        }

        if ($changed && in_array($new, ['shipped', 'cancelled'], true)) {
            $this->notifyCustomer($order->fresh(), $new);
        }

        return redirect()->route('admin.orders.show', $order)->with('status', 'Order status updated.');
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
