# SHUT.UP

A streetwear e-commerce storefront with an admin panel, built for a university web
development assignment, with its own original brand identity, **SHUT.UP**. This README
is the single source of truth for the project; `DEPLOYMENT.md` covers going live.

Checkout is a **demo** unless Stripe is configured: orders are real database records, but no money
moves. Set `STRIPE_SECRET` and the webhook secret to take real card payments (see
[Payments](#payments-stripe)).

## Stack

- Laravel 13, PHP 8.3+, Blade templates, vanilla JavaScript (no SPA), Stripe Checkout (optional)
- Tailwind CSS via CDN. There is **no frontend build step**: `package.json` and Vite are
  leftover scaffolding that nothing loads.
- SQLite locally, MySQL in production
- Database-backed sessions and queue (`SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`)

## Getting started

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite        # SQLite file used by .env.example
php artisan migrate --seed            # seeds the demo products (50 in stock each)
php artisan storage:link              # needed for admin-uploaded product images
php artisan serve                     # http://127.0.0.1:8000
```

Order confirmation emails are queued. To process them locally, run
`php artisan queue:work` in a second terminal (with `MAIL_MAILER=log` they are written to
`storage/logs/laravel.log`).

`composer setup` also runs `npm install` / `npm run build`, which this project does not need.

### Create an admin user

Registration never grants admin rights. Register an account at `/register`, then promote it:

```sh
php artisan tinker --execute="App\Models\User::where('email', 'you@example.com')->update(['is_admin' => true]);"
```

The admin panel is at `/admin`.

### Tests

```sh
composer test      # or: php artisan test
```

Tests run against in-memory SQLite with `QUEUE_CONNECTION=sync` and `MAIL_MAILER=array`.
SQLite ignores row locks, so locally the checkout concurrency test (`ConcurrentCheckoutTest`) is skipped.
CI runs the whole suite a second time against MySQL 8.0, where it starts two real PHP processes that
check out the last item at once and asserts exactly one order succeeds. To run it yourself, point
`DB_CONNECTION`/`DB_*` at a throwaway MySQL database (the test migrates it) and run `php artisan test`.
Browser-side JavaScript (cart drawer, search) is only checked by asserting on page source.

GitHub Actions (`.github/workflows/ci.yml`) runs on every push and pull request: `pint --test`,
`composer test` and `composer audit` on PHP 8.3, plus the MySQL job above. Run `./vendor/bin/pint` locally to fix style.

### Browser tests

`tests/Browser` uses [Laravel Dusk](https://laravel.com/docs/dusk) to run the storefront JavaScript
in real Chrome: the menu, search and cart drawers (open, Escape, focus), AJAX add-to-cart with its
error messages, and live search. A layout test also measures that each page's first heading
clears the fixed 64px header. They are not part of `composer test`. You need Chrome and the
`zip` PHP extension, and the CDN (Tailwind) must be reachable.

```sh
php artisan dusk:chrome-driver --detect                        # once: chromedriver matching your Chrome
touch database/dusk.sqlite                                     # once: throwaway database
php artisan serve --env=dusk.local --host=127.0.0.1 --port=8000   # in one terminal
php artisan dusk                                               # in another (your .env has APP_ENV=local, so it finds .env.dusk.local)
```

The environment is `.env.dusk.local` (own key and SQLite file; the tests reset that database, never
your normal one). Failure screenshots land in `tests/Browser/screenshots`. CI runs these as the
`browser` job.


## What's in the app

### Storefront
- Home (`/`) and catalog (`/shop`); sold-out products show a badge.
- Product page (`/products/{handle}`): gallery, size picker (required when the product has
  sizes), add to cart, related products.
- Cart: slide-in drawer plus the full `/cart` page, which doubles as checkout. Quantities are
  capped at 20 and at available stock. Lines for products that sold out, were hidden, or lost
  the chosen size are dropped with a notice, and checkout stops until the customer reviews the
  cart.
- The menu, search and cart drawers are modal dialogs: labelled, closed with Escape, focus kept inside while open and returned to the trigger on close, page behind made `inert`.
- Live search drawer (`/search/suggest`), newsletter signup with a signed, non-expiring unsubscribe link (GET asks to confirm, POST removes the subscriber; also usable for one-click unsubscribe), contact form, static pages
  (shipping, terms).
- Accounts: register, login, logout, email verification, forgot/reset password by emailed link, and an account page with order history and a change-password form.
  Registering emails a verification link (`/email/verify/{id}/{hash}`, signed, valid 60 minutes). Until the email is verified the account page shows a banner with a "Resend verification email" button. Shopping and checkout don't need a verified email.
  **Guest orders** placed with the same email (any letter case) are attached to the account only when the email is verified, never at registration, so nobody can claim another person's orders by typing their address.

### Admin (`/admin`, requires login and `is_admin`)
- Dashboard: order count, revenue (excludes cancelled orders), product, sold-out, subscriber
  and unread-message counts, recent orders.
- Products: create, edit, delete. Image uploads (JPEG, PNG, WebP, max 4 MB), per-image removal,
  at least one image required, sizes with stock per size, collection, `sort_order`. The list filters by stock (in stock / sold out) and searches title or handle. Uploaded files are
  cleaned up if the save fails.
- Orders: list and detail, status changes. The list filters by status and searches order number, name or email.
- Contact messages (filter unread/read, search name or email) and newsletter subscribers (read-only list).

## How checkout works

1. The cart lives in the session. Each line is keyed by `md5(handle|size)`, so any size text
   (including `S/M`) is safe in a URL.
2. `POST /checkout` (throttled to 5 a minute) validates the form, then inside a database
   transaction locks the involved product rows, re-checks stock, and prices the order from the
   **locked rows** (price, title, shipping), not the earlier cart copy.
3. Stock is decremented, the order and its items are written, and the cart is cleared. The
   confirmation email is queued **after** the commit; a queue failure is logged and does not
   block the confirmation page. (With Stripe on, see [Payments](#payments-stripe): the order
   starts as `pending_payment` and the email waits for the payment.)
4. The confirmation page (`/order/{order}`) is only visible to the session that placed the
   order, to an admin, or to anyone holding the signed link (valid 90 days) in the order emails. That lets
   a guest reopen their order from another browser. Orders placed while logged in also appear in
   account history.

Shipping is free from $75 and a flat $5 below that (`App\Services\CartService`). Money is
stored as `decimal(10,2)` and rounded to cents in code; integer cents were considered and not
adopted for this project's size.

### Payments (Stripe)

Set `STRIPE_SECRET` (and `STRIPE_WEBHOOK_SECRET`, `STRIPE_KEY`) in `.env` to take real payments
through Stripe's hosted Checkout page. With no `STRIPE_SECRET` the app keeps the demo checkout
above (no payment), which is what local development and the tests use.

With Stripe on:
1. Checkout creates the order as `pending_payment` and **holds the stock** (same locked transaction
   as before, per size), then creates a Stripe Checkout Session and redirects the customer to it.
   The session lasts 35 minutes. If Stripe can't be reached, the order is cancelled and the stock
   released at once and the customer keeps their cart.
   If the customer backs out on Stripe's page, they return to `GET /checkout/cancel/{order}` (a
   signed link; the placing session also works). The order is cancelled, its stock goes back, Stripe's
   page is closed, and the items are put back in the cart (quantities are set, not added, so reopening
   the link is harmless). If Stripe won't close the page, the order is left for the webhook to settle.
   A paid order is never cancelled this way.
2. `POST /webhooks/stripe` (exempt from CSRF; the `Stripe-Signature` header is verified against
   `STRIPE_WEBHOOK_SECRET`, and anything unsigned, stale or malformed gets a 400) handles:
   - `checkout.session.completed` (and `async_payment_succeeded`) when paid: the order becomes
     `pending`, `paid_at` is set and the confirmation email is queued. The paid amount must equal
     the order total or the order is left unpaid and an error is logged.
   - `checkout.session.expired` (and `async_payment_failed`): the order becomes `cancelled` and its
     stock is restocked.
   Every handler is idempotent under a row lock, so Stripe's retries and duplicate or out-of-order
   events can't restock twice or send two emails. A payment that arrives after the order was
   cancelled is logged (`Log::error`) so it can be refunded by hand.
3. An admin cancelling an unpaid order also closes its Stripe page. Cancelling a **paid** order does
   not refund it: refund in the Stripe dashboard.

Unpaid (`pending_payment`) orders are not counted as revenue and can only be cancelled.

### Order statuses
`pending_payment` → `cancelled` (Stripe only; it becomes `pending` through the webhook).
`pending` → `shipped` → `delivered`, with `cancelled` allowed from `pending` or `shipped`.
`delivered` and `cancelled` are final. Cancelling puts the ordered quantities back into stock,
exactly once. Items whose product has been deleted are skipped.
Marking an order `shipped` or `cancelled` queues an email to the customer after the change
commits; a queue failure is logged and never fails the admin's update.

## Data model

| Table | Notes |
|---|---|
| `users` | Standard auth user plus `is_admin`. |
| `products` | `handle` (unique, used in URLs), `price`, `stock`, `available` (shown in storefront), `sizes` and `images` (JSON), `collection`, `sort_order`. Image entries are either external URLs or paths on the `public` disk. |
| `product_handle_redirects` | Former handles of renamed products (`handle` unique, `product_id` cascades on delete). `/products/{old}` answers 301 to the current URL; carts and admin URLs holding an old handle keep working; other products can't take an active old handle. |
| `orders` | Customer name, email, address, `total`, `status`, nullable `user_id`. |
| `order_items` | Snapshot of title, size, price and quantity; `product_id` is nullable and becomes `NULL` if the product is deleted, so history survives. |
| `product_size_stocks` | Stock per product and size (unique pair). `products.stock` is kept equal to their total. A product with sizes but no rows here (not set up yet) shares one pool, `products.stock`, across its sizes. |
| `stock_movements` | Log of every stock change: product, size, change, stock afterwards, reason (`checkout`, `cancel`, `admin`), and the order or admin involved. |
| `contact_messages` | Contact form submissions, with `read_at`. |
| `subscribers` | Newsletter emails (unique). |

A product is **purchasable** when `available` is true and `stock` (the total over its sizes) is above 0
(`Product::isPurchasable()`). Each size is sold out on its own: `Product::stockFor($size)` is what the
product page, cart, checkout and cancel/restock use. Admin enters sizes as `S:10, M:5, L:0`; a size
with no number takes a share of the "Starting stock" field.

## Code map

```
app/Http/Controllers/        Storefront controllers (Product, Cart, Search, Auth, Page, Contact, Newsletter)
app/Http/Controllers/Admin/  Dashboard, Product, Order, ContactMessage, Subscriber
app/Http/Middleware/EnsureUserIsAdmin.php
app/Models/                  Product, Order, OrderItem, User, ContactMessage, Subscriber
app/Services/CartService.php Shipping rules, quantity cap, cart line keys
app/Mail/OrderConfirmationMail.php
resources/views/             layouts/app (storefront shell + all JavaScript), products, cart, auth, pages, admin, emails
routes/web.php               Every route
tests/Feature/               Feature tests (the suite is the best spec of behaviour)
```

Rate limits: login 5 a minute per email and IP (plus 30 a minute per IP); forgot-password, change-password
and checkout 5 a minute; verification link and resend 6 a minute; register, reset-password, contact and newsletter 10 a minute.

## Known limitations

- Payments: Stripe Checkout only, no refunds from inside the app, no saved cards, one currency (USD). Without `STRIPE_SECRET` checkout is a demo that takes no payment.
- Verification is only needed for linking guest orders; nothing else is gated on it. Accounts that existed before verification was added show as unverified until they use the link (their already-linked orders stay).
- Guest orders placed after the account's email was verified are not linked automatically.
- No email when an order is marked delivered (confirmation, shipped and cancelled do send one).
- Stock changes are logged (`stock_movements`) but there is no admin screen for the log yet.
- No newsletter is sent by the app yet. When one is, put `$subscriber->unsubscribeUrl()` in its footer (the link flow exists).
- The subscribers list has no search or filtering.

## Deployment

See [`DEPLOYMENT.md`](DEPLOYMENT.md): production `.env` values, queue worker, setting stock on
existing products, storage link, permissions, proxies and timezone. The root `.htaccess` is a
fallback for shared hosts that cannot point the document root at `public/`.

## Contributing / agents

Working conventions for people and coding agents are in [`AGENTS.md`](AGENTS.md).
