<?php

namespace App\Http\Controllers;

use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\CartService;
use App\Services\StripeGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class CartController extends Controller
{
    public function index(Request $request, StripeGateway $stripe)
    {
        $cart = $this->cartWithProducts($request, true);
        $shipping = CartService::shippingFor($cart['total']);

        if ($cart['notices']) {
            session()->now('error', implode(' ', $cart['notices']));
        }

        return view('cart.index', [
            'items' => $cart['items'],
            'total' => $cart['total'],
            'shipping' => $shipping,
            'payByCard' => $stripe->enabled(),
        ]);
    }

    public function add(Request $request, Product $product)
    {
        if (! $product->isPurchasable()) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'That item is sold out.'], 422);
            }

            return back()->with('error', 'That item is sold out.');
        }

        $data = $request->validate([
            'size' => [
                empty($product->sizes) ? 'nullable' : 'required',
                'string',
                'max:20',
                Rule::in($product->sizes ?: []),
            ],
            'quantity' => 'nullable|integer|min:1|max:20',
        ]);

        $size = $data['size'] ?? null;
        $inStock = $product->stockFor($size);

        if ($inStock <= 0) {
            $message = "Size {$size} is sold out.";

            if ($request->wantsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        $quantity = min($data['quantity'] ?? 1, $inStock);
        $maxQuantity = min(CartService::MAX_ITEM_QUANTITY, $inStock);

        $cart = $request->session()->get('cart', []);
        $key = CartService::lineKey($product->handle, $size);

        // Carts saved before hashed keys used "handle|size"; fold those lines in.
        $legacyKey = $product->handle.'|'.($size ?? '');
        if (! isset($cart[$key]) && isset($cart[$legacyKey])) {
            $cart[$key] = $cart[$legacyKey];
            unset($cart[$legacyKey]);
        }

        if (isset($cart[$key])) {
            $cart[$key]['quantity'] = min($maxQuantity, $cart[$key]['quantity'] + $quantity);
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
                $product = Product::byHandles([$cart[$key]['handle']])->first();
                $cart[$key]['quantity'] = $product
                    ? min($data['quantity'], max(1, $product->stockFor($cart[$key]['size'] ?? null)))
                    : $data['quantity'];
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

    public function checkout(Request $request, StripeGateway $stripe)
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

        $cart = $this->cartWithProducts($request, true);

        if ($cart['notices']) {
            return back()->withInput()->with('error', implode(' ', $cart['notices']).' Please review your cart.');
        }

        if (empty($cart['items'])) {
            return back()->with('error', 'Your cart is empty.');
        }

        $fullAddress = trim($data['address'].', '.$data['city'].(($data['postal_code'] ?? null) ? ' '.$data['postal_code'] : ''), ', ');

        try {
            $order = DB::transaction(function () use ($data, $fullAddress, $cart, $stripe) {
                // Lock every product row involved before checking stock, so two
                // concurrent checkouts can't both read "in stock" and oversell.
                $productIds = collect($cart['items'])->map(fn ($item) => $item['product']->id)->unique();
                $lockedProducts = Product::whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');
                $lockedProducts->each->lockSizeStocks();

                foreach ($cart['items'] as $item) {
                    $locked = $lockedProducts->get($item['product']->id);
                    if (! $locked || $locked->stockFor($item['size']) < $item['quantity']) {
                        $what = $locked && $locked->usesSizeStock() ? "{$item['product']->title} in size {$item['size']}" : $item['product']->title;

                        throw new \RuntimeException("Sorry, \"{$what}\" doesn't have enough stock left.");
                    }
                }

                // Price everything from the locked rows, not the pre-lock cart copy.
                $subtotal = 0.0;
                foreach ($cart['items'] as $item) {
                    $subtotal += $lockedProducts->get($item['product']->id)->price * $item['quantity'];
                }
                $subtotal = round($subtotal, 2);
                $shipping = CartService::shippingFor($subtotal);

                $order = Order::create([
                    'customer_name' => trim($data['first_name'].' '.$data['last_name']),
                    'customer_email' => $data['customer_email'],
                    'address' => $fullAddress,
                    'total' => round($subtotal + $shipping, 2),
                    // With Stripe the stock is held while the customer pays; the webhook
                    // moves the order to `pending` (paid) or cancels it and restocks.
                    'status' => $stripe->enabled() ? 'pending_payment' : 'pending',
                    'user_id' => auth()->id(),
                ]);

                foreach ($cart['items'] as $item) {
                    $locked = $lockedProducts->get($item['product']->id);
                    $locked->changeStock($item['size'], -$item['quantity'], StockMovement::CHECKOUT, $order->id, auth()->id());

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $item['product']->id,
                        'title' => $locked->title,
                        'size' => $item['size'],
                        'price' => $locked->price,
                        'quantity' => $item['quantity'],
                    ]);
                }

                return $order;
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($stripe->enabled()) {
            return $this->startPayment($request, $order, $stripe);
        }

        // The order is already committed; a mail/queue failure must not block
        // the confirmation or leave the cart uncleared (a retry would double-order).
        try {
            Mail::to($order->customer_email)->queue(new OrderConfirmationMail($order));
        } catch (\Throwable $e) {
            Log::error('Order confirmation email could not be queued.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }

        $request->session()->forget('cart');
        $request->session()->push('placed_order_ids', $order->id);

        return redirect()->route('cart.confirmation', $order)->with('status', 'Order placed.');
    }

    /**
     * Send the customer to Stripe's hosted page. The order and its stock hold are
     * already committed; if Stripe can't be reached they are released straight away.
     */
    private function startPayment(Request $request, Order $order, StripeGateway $stripe)
    {
        $order->load('items');

        try {
            $session = $stripe->createCheckoutSession($this->stripeSessionParams($order));
            $order->update(['stripe_session_id' => $session->id]);
        } catch (\Throwable $e) {
            Log::error('Stripe Checkout Session could not be created.', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            DB::transaction(function () use ($order) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->first();
                if ($locked && $locked->status === 'pending_payment') {
                    $locked->restockItems(auth()->id());
                    $locked->update(['status' => 'cancelled']);
                }
            });

            return back()->withInput()->with('error', "We couldn't start the payment. Nothing was charged; please try again.");
        }

        $request->session()->forget('cart');
        $request->session()->push('placed_order_ids', $order->id);

        return redirect()->away($session->url, 303);
    }

    /**
     * Line items in cents. They add up to exactly the order total (items at their
     * locked prices, plus shipping as its own line).
     *
     * @return array<string, mixed>
     */
    private function stripeSessionParams(Order $order): array
    {
        $lines = $order->items->map(fn ($item) => [
            'quantity' => $item->quantity,
            'price_data' => [
                'currency' => 'usd',
                'unit_amount' => (int) round($item->price * 100),
                'product_data' => ['name' => $item->title.($item->size ? " ({$item->size})" : '')],
            ],
        ])->all();

        $shipping = (int) round($order->total * 100) - $order->items->sum(fn ($i) => (int) round($i->price * 100) * $i->quantity);
        if ($shipping > 0) {
            $lines[] = [
                'quantity' => 1,
                'price_data' => ['currency' => 'usd', 'unit_amount' => $shipping, 'product_data' => ['name' => 'Shipping']],
            ];
        }

        return [
            'mode' => 'payment',
            'line_items' => $lines,
            'customer_email' => $order->customer_email,
            'client_reference_id' => (string) $order->id,
            'metadata' => ['order_id' => (string) $order->id],
            'success_url' => $order->trackingUrl(),
            'cancel_url' => $order->cancelUrl(),
            'expires_at' => now()->addMinutes(StripeGateway::SESSION_MINUTES)->getTimestamp(),
        ];
    }

    /**
     * The customer backed out of Stripe's payment page. An order still waiting for
     * payment is cancelled, its stock goes back, and its items return to the cart.
     * Reachable only from the session that placed the order or through the signed
     * link we gave Stripe. Safe to open twice.
     */
    public function cancelPayment(Request $request, Order $order, StripeGateway $stripe)
    {
        $placedThisSession = in_array($order->id, $request->session()->get('placed_order_ids', []), true);
        abort_unless($placedThisSession || $request->hasValidSignature(), 404);

        // Close Stripe's page first, so the customer can't pay from another tab after
        // we've released the stock. If Stripe refuses, the session may already have
        // been paid or expired: leave the order alone and let the webhook decide.
        $fresh = Order::findOrFail($order->id);
        $stripeRefused = false;
        if ($fresh->status === 'pending_payment' && $fresh->stripe_session_id && $stripe->enabled()) {
            try {
                $stripe->expireSession($fresh->stripe_session_id);
            } catch (\Throwable $e) {
                $stripeRefused = true;
                Log::warning('Stripe session could not be expired when the customer cancelled.', [
                    'order_id' => $order->id, 'error' => $e->getMessage(),
                ]);
            }
        }

        $state = DB::transaction(function () use ($order, $stripeRefused) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'pending_payment') {
                // Stripe wouldn't close the page: don't release stock for a payment that may still land.
                if ($stripeRefused) {
                    return 'open';
                }

                $locked->restockItems();
                $locked->update(['status' => 'cancelled']);

                return 'cancelled';
            }

            return $locked->status === 'cancelled' && ! $locked->paid_at ? 'cancelled' : 'paid';
        });

        if ($state === 'paid') {
            return redirect($order->trackingUrl())->with('status', 'This order has already been paid.');
        }

        if ($state === 'open') {
            return redirect($order->trackingUrl())->with('error', "We couldn't confirm the cancellation with Stripe. If you weren't charged, the order is released automatically within a few minutes.");
        }

        $restored = $this->restoreCart($request, $order);

        return redirect()->route('cart.index')->with('status', $restored
            ? 'Payment cancelled. Nothing was charged, and your items are back in your cart.'
            : 'Payment cancelled. Nothing was charged.');
    }

    /**
     * Put an order's items back in the cart. Quantities are set, not added, so
     * opening the link twice can't double them. Lines for products that no longer
     * exist are skipped; the cart page trims anything that is out of stock.
     */
    private function restoreCart(Request $request, Order $order): bool
    {
        $items = $order->items()->whereNotNull('product_id')->get();
        $products = Product::whereIn('id', $items->pluck('product_id'))->get()->keyBy('id');
        $cart = $request->session()->get('cart', []);
        $restored = false;

        foreach ($items as $item) {
            $product = $products->get($item->product_id);
            if (! $product) {
                continue;
            }

            $key = CartService::lineKey($product->handle, $item->size);
            $cart[$key] = [
                'handle' => $product->handle,
                'size' => $item->size,
                'quantity' => min(CartService::MAX_ITEM_QUANTITY, max($item->quantity, $cart[$key]['quantity'] ?? 0)),
            ];
            $restored = true;
        }

        $request->session()->put('cart', $cart);

        return $restored;
    }

    /**
     * Only the session that placed this order (or an admin) may view its
     * confirmation page — orders have no account/login requirement, so the
     * session is the only thing tying a visitor to "their" order. The signed
     * link in the order emails (Order::trackingUrl()) also works, so a guest can
     * come back from another browser or device.
     */
    public function confirmation(Request $request, Order $order)
    {
        $placedThisSession = in_array($order->id, $request->session()->get('placed_order_ids', []), true);
        $isAdmin = $request->user() && $request->user()->is_admin;

        abort_unless($placedThisSession || $isAdmin || $request->hasValidSignature(), 404);

        return view('cart.confirmation', compact('order'));
    }

    /**
     * Resolve the session cart into real products, dropping unavailable lines
     * and clamping quantities to stock. With $sync, the cleaned cart is saved
     * back to the session and a notice is returned for each change.
     *
     * @return array{items: array, total: float|int, notices: array<int, string>}
     */
    private function cartWithProducts(Request $request, bool $sync = false): array
    {
        $cart = $request->session()->get('cart', []);
        $handles = collect($cart)->pluck('handle')->unique();
        $products = Product::byHandles($handles);

        $items = [];
        $total = 0;
        $notices = [];
        $cleaned = [];

        foreach ($cart as $key => $entry) {
            $product = $products->get($entry['handle']);
            if (! $product || ! $product->isPurchasable()) {
                $name = $product?->title ?? 'An item';
                $notices[] = "{$name} is no longer available and was removed from your cart.";

                continue;
            }

            if (! empty($product->sizes) && ! in_array($entry['size'] ?? null, $product->sizes, true)) {
                $notices[] = "The selected size of {$product->title} is no longer available, so it was removed from your cart.";

                continue;
            }

            $inStock = $product->stockFor($entry['size'] ?? null);
            $label = $product->usesSizeStock() ? "{$product->title} ({$entry['size']})" : $product->title;

            if ($inStock <= 0) {
                $notices[] = "{$label} is sold out and was removed from your cart.";

                continue;
            }

            $quantity = min($entry['quantity'], $inStock, CartService::MAX_ITEM_QUANTITY);
            if ($quantity < $entry['quantity']) {
                $notices[] = "Only {$inStock} of {$label} left; your quantity was reduced.";
            }

            $entry['quantity'] = $quantity;
            $cleaned[$key] = $entry;

            $lineTotal = $product->price * $quantity;
            $total += $lineTotal;
            $items[$key] = [
                'key' => $key,
                'product' => $product,
                'size' => $entry['size'],
                'quantity' => $quantity,
                'lineTotal' => $lineTotal,
            ];
        }

        if ($sync && $notices) {
            $request->session()->put('cart', $cleaned);
        }

        return ['items' => $items, 'total' => round($total, 2), 'notices' => $sync ? $notices : []];
    }
}
