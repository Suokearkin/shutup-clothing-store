<?php

namespace App\Http\Controllers;

use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CartController extends Controller
{
    public function index(Request $request)
    {
        $cart = $this->cartWithProducts($request);
        $shipping = CartService::shippingFor($cart['total']);

        return view('cart.index', [
            'items' => $cart['items'],
            'total' => $cart['total'],
            'shipping' => $shipping,
        ]);
    }

    public function add(Request $request, Product $product)
    {
        $data = $request->validate([
            'size' => ['nullable', 'string', 'max:20', Rule::in($product->sizes ?: [])],
            'quantity' => 'nullable|integer|min:1|max:20',
        ]);

        if (! $product->isPurchasable()) {
            if ($request->wantsJson()) {
                return $this->drawerResponse($request);
            }

            return back()->with('error', 'That item is sold out.');
        }

        $size = $data['size'] ?? null;
        $quantity = $data['quantity'] ?? 1;

        $cart = $request->session()->get('cart', []);
        $key = $product->handle . '|' . ($size ?? '');

        if (isset($cart[$key])) {
            $cart[$key]['quantity'] = min(
                CartService::MAX_ITEM_QUANTITY,
                $cart[$key]['quantity'] + $quantity
            );
        } else {
            $cart[$key] = [
                'handle' => $product->handle,
                'size' => $size,
                'quantity' => $quantity,
            ];
        }

        $request->session()->put('cart', $cart);

        if ($request->wantsJson()) {
            return $this->drawerResponse($request);
        }

        return back()->with('status', 'Added to cart.');
    }

    public function updateQuantity(Request $request, string $key)
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:0|max:20',
        ]);

        $cart = $request->session()->get('cart', []);

        if (isset($cart[$key])) {
            if ($data['quantity'] <= 0) {
                unset($cart[$key]);
            } else {
                $cart[$key]['quantity'] = $data['quantity'];
            }
            $request->session()->put('cart', $cart);
        }

        if ($request->wantsJson()) {
            return $this->drawerResponse($request);
        }

        return back()->with('status', 'Cart updated.');
    }

    public function remove(Request $request, string $key)
    {
        $cart = $request->session()->get('cart', []);
        unset($cart[$key]);
        $request->session()->put('cart', $cart);

        if ($request->wantsJson()) {
            return $this->drawerResponse($request);
        }

        return back()->with('status', 'Removed from cart.');
    }

    public function drawer(Request $request)
    {
        return $this->drawerResponse($request);
    }

    private function drawerResponse(Request $request)
    {
        $cart = $this->cartWithProducts($request);

        return response()->json([
            'items_html' => view('cart._drawer_items', $cart)->render(),
            'foot_html' => view('cart._drawer_foot', $cart)->render(),
            'count' => collect($cart['items'])->sum('quantity'),
            'total' => $cart['total'],
        ]);
    }

    public function checkout(Request $request)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:60',
            'last_name' => 'required|string|max:60',
            'customer_email' => 'required|email|max:190',
            'address' => 'required|string|max:255',
            'city' => 'required|string|max:120',
            'postal_code' => 'nullable|string|max:20',
            'phone' => 'nullable|string|max:40',
        ]);

        $cart = $this->cartWithProducts($request);

        if (empty($cart['items'])) {
            return back()->with('error', 'Your cart is empty.');
        }

        $shipping = CartService::shippingFor((float) $cart['total']);
        $fullAddress = trim($data['address'] . ', ' . $data['city'] . (($data['postal_code'] ?? null) ? ' ' . $data['postal_code'] : ''), ', ');

        try {
            $order = DB::transaction(function () use ($data, $fullAddress, $cart, $shipping) {
                // Lock every product row involved before checking stock, so two
                // concurrent checkouts can't both read "in stock" and oversell.
                $productIds = collect($cart['items'])->map(fn ($item) => $item['product']->id)->unique();
                $lockedProducts = Product::whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');

                foreach ($cart['items'] as $item) {
                    $locked = $lockedProducts->get($item['product']->id);
                    if (! $locked || $locked->stock < $item['quantity']) {
                        throw new \RuntimeException("Sorry, \"{$item['product']->title}\" doesn't have enough stock left.");
                    }
                }

                $order = Order::create([
                    'customer_name' => trim($data['first_name'] . ' ' . $data['last_name']),
                    'customer_email' => $data['customer_email'],
                    'address' => $fullAddress,
                    'total' => $cart['total'] + $shipping,
                    'status' => 'pending',
                    'user_id' => auth()->id(),
                ]);

                foreach ($cart['items'] as $item) {
                    $lockedProducts->get($item['product']->id)->decrement('stock', $item['quantity']);

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $item['product']->id,
                        'title' => $item['product']->title,
                        'size' => $item['size'],
                        'price' => $item['product']->price,
                        'quantity' => $item['quantity'],
                    ]);
                }

                return $order;
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        Mail::to($order->customer_email)->queue(new OrderConfirmationMail($order));

        $request->session()->forget('cart');
        $request->session()->push('placed_order_ids', $order->id);

        return redirect()->route('cart.confirmation', $order)->with('status', 'Order placed.');
    }

    /**
     * Only the session that placed this order (or an admin) may view its
     * confirmation page — orders have no account/login requirement, so the
     * session is the only thing tying a visitor to "their" order.
     */
    public function confirmation(Request $request, Order $order)
    {
        $placedThisSession = in_array($order->id, $request->session()->get('placed_order_ids', []), true);
        $isAdmin = $request->user() && $request->user()->is_admin;

        abort_unless($placedThisSession || $isAdmin, 404);

        return view('cart.confirmation', compact('order'));
    }

    /**
     * Resolve the session cart into real products, dropping any stale/unavailable entries.
     */
    private function cartWithProducts(Request $request): array
    {
        $cart = $request->session()->get('cart', []);
        $handles = collect($cart)->pluck('handle')->unique();
        $products = Product::whereIn('handle', $handles)->get()->keyBy('handle');

        $items = [];
        $total = 0;

        foreach ($cart as $key => $entry) {
            $product = $products->get($entry['handle']);
            if (! $product || ! $product->isPurchasable()) {
                continue;
            }
            $lineTotal = $product->price * $entry['quantity'];
            $total += $lineTotal;
            $items[$key] = [
                'key' => $key,
                'product' => $product,
                'size' => $entry['size'],
                'quantity' => $entry['quantity'],
                'lineTotal' => $lineTotal,
            ];
        }

        return ['items' => $items, 'total' => $total];
    }
}
