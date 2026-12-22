<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(): View
    {
        $orders = Order::orderBy('created_at', 'desc')->paginate(20);

        return view('admin.orders.index', compact('orders'));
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

        $error = DB::transaction(function () use ($order, $new) {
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
                    Product::whereKey($item->product_id)->increment('stock', $item->quantity);
                }
            }

            $locked->update(['status' => $new]);

            return null;
        });

        if ($error) {
            return redirect()->route('admin.orders.show', $order)->with('error', $error);
        }

        return redirect()->route('admin.orders.show', $order)->with('status', 'Order status updated.');
    }
}
