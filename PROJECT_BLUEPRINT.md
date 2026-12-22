# SHUT.UP — Concept, Blueprint & Build History

This is the deeper companion to `PROJECT_SUMMARY.md`: where `PROJECT_SUMMARY.md` is a quick
status report, this document walks through the **concept, the design flow, the data model, and
every stage of the build from the very first commit to now** — so someone with zero context
(including a future chat session) can understand not just *what* exists, but *why* it's shaped
the way it is.

---

## 1. The concept

**Origin**: a university assignment requiring a clone of a real e-commerce site, for learning
purposes. The reference site is https://kh.pcmkr.art/ — a streetwear/clothing storefront with a
specific visual identity (dark hero video, sidebar menu drawer, slide-in cart, minimal product
grid, animated logo).

**Evolution**: once the clone's structure was solid, the project was rebranded end-to-end from
the real brand ("PCMKR KH") to an original identity, **SHUT.UP**, with:
- an original logo
- an original accent color (`#E8336D`, pink)
- renamed/replaced product listings (one real-brand-only product was removed outright rather
  than just renamed, because its only photos showed the real brand's actual print/emblem)
- original copy everywhere (titles, footer, social links)

So the end state is: **the UX skeleton is inspired by a real site (for the assignment's
learning goal), but the brand, content and asset files are all original.**

---

## 2. High-level architecture

```
Browser
  │
  ├── Public storefront routes  (/, /shop, /products/{p}, /cart, /search, auth, pages)
  │      └── ProductController, CartController, SearchController, AuthController,
  │          PageController, ContactController, NewsletterController
  │
  └── Admin panel routes        (/admin/*, behind auth + is_admin middleware)
         └── Admin\DashboardController, Admin\ProductController, Admin\OrderController,
             Admin\ContactMessageController, Admin\SubscriberController

Both sides sit on the same Eloquent models and the same database.
Blade + Tailwind (CDN) renders everything server-side — no SPA, no build step.
```

### Why no build step?
Tailwind is loaded via `<script src="https://cdn.tailwindcss.com">` in both layout files
(`layouts/app.blade.php` for the storefront, `admin/layout.blade.php` for admin). This was a
deliberate simplicity choice for a school project — it means `npm run build`/Vite is unused
dead weight in `package.json`, confirmed and documented during the deployment-prep phase.

---

## 3. Data model

```
users
 ├─ id, name, email, password
 └─ is_admin (bool)                         ← added later, gates /admin

products
 ├─ id, title, handle (slug), price
 ├─ sizes (json array)
 ├─ images (json array of strings)          ← either external URLs or local storage paths
 ├─ description, collection, available (bool)
 └─ sort_order

orders
 ├─ id, user_id (nullable — guest checkout allowed)
 ├─ status (pending / shipped / etc, admin-editable)
 └─ totals, shipping info

order_items
 ├─ id, order_id, product_id (nullable on delete — so deleting a product doesn't break order history)
 ├─ size, quantity, price (snapshot at time of purchase)

contact_messages
 ├─ id, name, email, message
 └─ read_at (nullable timestamp)            ← added later, for the admin inbox view

subscribers
 ├─ id, email
```

### Key design decisions baked into the schema
- **`order_items.product_id` is nullable on delete** (migration
  `2026_12_21_100549_change_order_items_product_id_to_null_on_delete.php`) — so that deleting a
  product from the admin panel never breaks historical order records; the line item just loses
  its live product link but keeps its own snapshot data (price, size, quantity).
- **`products.images` is a flat JSON array of strings**, not a separate `product_images` table.
  Each string is either a full external URL (seeded demo products) or a local storage-relative
  path (anything uploaded through the admin panel). This dual format is why the
  `Product::resolved_images` accessor exists — see section 5.
- **`contact_messages.read_at`** and **`users.is_admin`** were both added in the same migration
  batch that introduced the admin panel — they didn't exist in the original clone.

---

## 4. Route map (current)

```
GET   /                         ProductController@index        home
GET   /shop                     ProductController@shop          shop
GET   /products/{product}       ProductController@show          products.show
GET   /search/suggest           SearchController@suggest        search.suggest

GET   /cart                     CartController@index            cart.index
GET   /cart/drawer              CartController@drawer           cart.drawer
POST  /cart/add/{product}       CartController@add              cart.add
PATCH /cart/{key}                CartController@updateQuantity   cart.update
DELETE /cart/{key}               CartController@remove           cart.remove
POST  /checkout                 CartController@checkout         cart.checkout
GET   /order/{order}            CartController@confirmation     cart.confirmation

GET   /shipping | /terms | /contact     PageController           pages.*
POST  /contact                  ContactController@store         contact.store
POST  /newsletter               NewsletterController@store      newsletter.store

GET|POST /login, /register      AuthController (guest middleware)
GET  /account                   AuthController@showAccount      account.show
POST /logout                    AuthController@logout           logout

/admin  (auth + admin middleware)
  GET  /                         Admin\DashboardController        admin.dashboard
  resource products (no show)    Admin\ProductController          admin.products.*
  GET  orders                    Admin\OrderController@index      admin.orders.index
  GET  orders/{order}            Admin\OrderController@show       admin.orders.show
  PATCH orders/{order}/status    Admin\OrderController@updateStatus
  GET  contact-messages          Admin\ContactMessageController   admin.contact-messages.*
  GET  subscribers               Admin\SubscriberController       admin.subscribers.index
```

Note: `admin.products` deliberately excludes the auto-generated `show` route
(`Route::resource(...)->except('show')`) — there is no dedicated "view one product" admin page,
only edit. This was a real bug caught and fixed mid-project (see section 6, step 6).

---

## 5. Design flow: how a product image reaches the browser

This is the clearest example of a deliberate design decision in the codebase, so it's worth
walking through end-to-end:

```
Admin uploads a file in the product form
        │
        ▼
Admin\ProductController@store / update
  validates it (image, jpeg/jpg/png/webp, max 4MB)
        │
        ▼
Storage::disk('public')->store('products', 'public')
  → saved to storage/app/public/products/xxxx.jpg
  → path like "products/xxxx.jpg" saved into products.images[]
        │
        ▼
Any view that needs to render it calls $product->resolved_images
  (an Eloquent accessor on Product.php), which for each entry:
    - if it starts with http:// or https://  → leave it as-is (seeded demo products)
    - otherwise                               → Storage::url($value) → "/storage/products/xxxx.jpg"
        │
        ▼
Browser requests /storage/products/xxxx.jpg
  → this works because php artisan storage:link created a symlink
     from public/storage → storage/app/public
```

This one accessor is why the seeded products (external CDN URLs) and newly uploaded products
(local files) can sit in the exact same `images` column and render correctly everywhere —
homepage grid, shop grid, product gallery, cart drawer, live search results, admin thumbnails —
without any view needing to know which kind of image it's looking at.

---

## 6. Build history — every stage, in order

### Stage 0 — Initial clone (pre-dates this chat log)
The storefront was built out feature by feature to visually and behaviorally match the real
reference site: hero video, sidebar menu drawer, cart drawer, product image gallery with
swipe/hover interactions, live search, best-sellers carousel, etc. This is the bulk of the
early git history (commits `0b8af47` through `6b07c93`).

### Stage 1 — Verification pass
Confirmed the admin dashboard and its sub-pages (orders, contact messages, subscribers) all
rendered correctly with real (if empty) data — zero orders, zero revenue, "No orders yet.",
etc. — and that `storage/logs/laravel.log` had no unexplained errors.

### Stage 2 — Admin nav overflow fix
The admin header was a fixed-height flex row (`h-16`), so at certain widths the left nav links
and the right "Back to site"/"Logout" links didn't have room and visibly broke — at 375px,
some nav links were overflowing completely off-screen. Fixed by letting the header (and the
nav groups inside it) wrap instead of forcing a fixed height, verified across desktop, 1024px
and 375px.

### Stage 3 — Admin branding polish
Two small but deliberate consistency fixes: swapped the plain-text "SHUT.UP Admin" header label
for the real logo image (linked to the dashboard), and changed the active-nav-link underline
color from black to the storefront's pink accent (`#E8336D`) — tying the admin UI visually to
the public brand instead of leaving it generic.

### Stage 4 — Switched product images to local file uploads
The biggest single feature change. Replaced the admin's "paste image URLs, one per line"
textarea with real file uploads. This required the `resolved_images` accessor design described
in section 5, specifically so the already-seeded demo products (which only ever had external
URLs) wouldn't break. Verified by creating, editing (remove one image / add a different one),
and deleting a product with real uploaded files, confirming disk cleanup on both edit and
delete, and confirming a non-image file renamed to `.jpg` was cleanly rejected.

### Stage 5 — Two broad self-audits
Two separate "find anything wrong and fix it" passes:
- **First pass** found a real, live bug: `Route::resource('products', Admin\ProductController::class)`
  auto-registers a `GET /admin/products/{product}` ("show") route, but the controller has no
  `show()` method — visiting that URL directly would throw an unhandled 500. Fixed with
  `->except('show')`.
- **Second pass** was a full systematic sweep: every registered route cross-checked against its
  controller's actual methods, every page smoke-tested, a full real checkout run end-to-end
  (add to cart → checkout → view in admin → update status → clean up), and the error log
  reviewed line by line. Also found and deleted a stray test artifact file
  (`cookies_admin.txt`) left over from the assistant's own `curl` testing — never part of the
  actual app.

### Stage 6 — Deployment prep
Wrote `DEPLOYMENT.md` (the `.env` variables that need real values, the `storage:link`
requirement, confirmation the Tailwind-via-CDN setup needs no build step, `composer install
--no-dev` guidance) and a root-level `.htaccess` (the standard Laravel-on-shared-hosting
fallback that redirects into `public/`). Explicitly did **not** touch the real `.env`, did
**not** run a real production `composer install`, and did **not** change the database config —
this was prep work only, with no hosting purchased yet.

### Stage 7 — Follow-up deployment audit
A second, more targeted audit specifically for deploy-readiness:
- Grepped the whole codebase for hardcoded `localhost`/`127.0.0.1`/`:8000` — found nothing
  risky (only safe Laravel config defaults and `.env.example`'s own local-dev values).
- Documented that `storage/` and `bootstrap/cache/` need to be web-server-writable in
  production (a common "white screen, no error" cause).
- Found a real, currently-unaddressed gap: `bootstrap/app.php` has **no `trustProxies()` call
  at all**, which matters once the app sits behind a real host's proxy/load balancer (affects
  HTTPS detection and `Storage::url()` output). Documented the exact fix to apply once the host
  is known.
- Found that `config/app.php`'s timezone is still the Laravel default `UTC`, while the shop's
  real-world address (shown in shipping/contact info) is Phnom Penh, Cambodia. Gave a
  recommendation but left the actual decision to you, since it's a judgment call, not a bug.
- Ran `git status` and discovered the **entire session's work was still uncommitted** — nothing
  from admin panel, image uploads, deployment docs, or the rebrand had been committed at all.

### Stage 8 — Organizing everything into 5 clean commits
Rather than one giant commit, the full uncommitted diff was split by feature, in this order:
1. **Rebrand: PCMKR KH → SHUT.UP**
2. **Split homepage into `/` + `/shop` routes**
3. **Add admin panel**
4. **Switch product images to local file uploads**
5. **Add deployment prep docs and shared-hosting `.htaccess`**

This required manually reconstructing intermediate "in-between" versions of a dozen-plus files
(so that, say, the admin panel commit shows the product form *before* file uploads existed, and
the image-upload commit shows it *after*) rather than just committing final-state files in an
arbitrary order — so each commit's diff tells an accurate, isolated story on its own.

### Stage 9 — Pushed to GitHub
Added the `origin` remote (`https://github.com/Suokearkin/shutup-clothing-store.git`) and
pushed `master` with all history intact.

### Stage 10 — Repo hygiene
- Removed `.claude/` (Claude Code's own local tooling config, not part of the app) from git
  tracking — added it to `.gitignore`, kept it on disk locally, just stopped pushing it.
- Added, then later removed, a Word (`.docx`) version of the project summary — kept the
  Markdown version (`PROJECT_SUMMARY.md`) as the single source of truth in the repo.

---

## 7. Open design questions (not yet decided)

These are flagged, documented, but intentionally **not** auto-resolved, because they're
judgment calls that depend on information only you have:

| Question | Where it's documented | What's blocking a decision |
|---|---|---|
| Switch timezone from UTC to `Asia/Phnom_Penh`? | `DEPLOYMENT.md` | Cosmetic — affects displayed timestamps only, your call |
| `trustProxies()` config | `DEPLOYMENT.md` | Needs to know the actual host/proxy setup, which doesn't exist yet |
| Real hosting / domain | `DEPLOYMENT.md` | Not purchased yet |
| Automated tests (PHPUnit/Pest) | — | Never requested; all verification so far has been manual |

---

## 8. Quick file map

```
app/Http/Controllers/
  Admin/                     — admin-only controllers (Dashboard, Product, Order, ContactMessage, Subscriber)
  ProductController.php      — public index()/shop()/show()
  CartController.php         — cart drawer, checkout, confirmation
  SearchController.php       — live search suggest endpoint
  AuthController.php         — login/register/account/logout
  PageController.php         — shipping/terms/contact static pages
  ContactController.php      — contact form submit
  NewsletterController.php   — newsletter signup

app/Http/Middleware/EnsureUserIsAdmin.php   — gates /admin routes

app/Models/
  Product.php                — resolved_images accessor, imageUrl(), isExternalUrl()
  Order.php, OrderItem.php, User.php, ContactMessage.php, Subscriber.php

resources/views/
  layouts/app.blade.php      — storefront shell (header, drawers, footer, all JS)
  products/                  — index (home), shop, show, _grid partial
  cart/                      — index, _drawer_items partial, confirmation
  admin/                     — layout + dashboard/products/orders/contact-messages/subscribers

routes/web.php                — all routes, public + admin
database/migrations/          — schema history
DEPLOYMENT.md, .htaccess      — deployment prep
PROJECT_SUMMARY.md            — status-report companion to this document
```
