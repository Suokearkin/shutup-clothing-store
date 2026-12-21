# Project Overview — "PCMKR KH" Clone (Laravel)

This document describes the whole project from scratch: what it is, why it exists, how it's built, and — since you now want to change the brand name — exactly everywhere the current brand ("PCMKR KH") appears so nothing gets missed during a rebrand.

---

## 1. What this project is

A university assignment: clone a real, live clothing-brand e-commerce site in PHP/Laravel, as a learning exercise in building a full storefront (catalog, product pages, cart, checkout, auth, search) from scratch rather than using a page builder.

The site cloned for visual/UX reference is the real brand **PCMKR KH** (Phnom Penh/Cambodia clothing label), at **https://kh.pcmkr.art/**. That site runs on **Shopify** (hosted checkout, ABA PayWay for payment in Cambodia). This project is **not** Shopify — it's a standalone Laravel app that recreates the same look, layout, and interactions using our own backend, database, and session-based cart.

You said this is intended to eventually go on a real domain you'll buy yourself (I never purchase domains/hosting — that stays entirely in your hands).

---

## 2. Tech stack

- **Framework:** Laravel 13 (PHP)
- **Database:** SQLite (file-based, `database/database.sqlite`)
- **Frontend:** Blade templates + Tailwind CSS via CDN (`<script src="https://cdn.tailwindcss.com">` — no build step, no Vite/npm needed to see styles)
- **JS:** plain vanilla JS (no framework) — used for drawers, carousels, the logo animation, live search, and the AJAX cart
- **Auth:** Laravel's built-in `users` table + `Auth` facade (login/register/logout/account)
- **Dev server:** `php artisan serve --port=8000` → http://127.0.0.1:8000

---

## 3. Directory map (what's where)

```
app/Http/Controllers/
  ProductController.php    → homepage (catalog) + single product page
  CartController.php       → cart drawer, add/update/remove, checkout, order confirmation
  SearchController.php     → live search JSON endpoint
  AuthController.php       → login / register / logout / account page
  ContactController.php    → contact form submission
  NewsletterController.php → email subscribe (drawer + footer forms)
  PageController.php       → static pages: shipping, terms, contact (GET)

app/Models/
  Product.php          → catalog items (title, handle/slug, price, images[], sizes[], available, description, collection, sort_order)
  Order.php            → placed orders (customer_name, customer_email, address, total, status)
  OrderItem.php         → line items per order (title/size/price/quantity snapshot + product_id, nullable)
  ContactMessage.php    → stored contact form submissions
  Subscriber.php        → stored newsletter emails
  User.php              → Laravel's default auth user

database/migrations/    → schema history (see §6 for the one recent fix)
database/seeders/ProductSeeder.php → seeds the catalog — THIS is where all the
  product images/titles currently point at the real PCMKR KH site's Shopify CDN
  (see §7, this is the biggest rebrand item)

resources/views/
  layouts/app.blade.php   → the shared shell: header, logo, menu drawer, search
                            drawer, cart drawer, footer — almost ALL brand text
                            and the logo SVG live here
  products/index.blade.php → homepage: video hero, catalog grid, "film" section,
                            "shop the feed" carousel
  products/show.blade.php  → single product page (gallery w/ hover-to-back-view,
                            sizes, sticky add-to-cart bar, "Best Sellers" carousel)
  cart/                    → cart page / checkout form / order confirmation /
                            the two AJAX-loaded cart-drawer partials
  auth/                    → login, register, account pages
  pages/                   → contact, shipping, terms (static content pages)

routes/web.php            → all URLs, see §4
```

---

## 4. Routes (every URL in the app)

| Method | URL | Purpose |
|---|---|---|
| GET | `/` | Homepage / catalog |
| GET | `/products/{product}` | Product detail page (by slug) |
| GET | `/search/suggest?q=` | Live search JSON (used by the search drawer) |
| GET | `/cart` | Full checkout page |
| GET | `/cart/drawer` | JSON fragment for the cart drawer (AJAX) |
| POST | `/cart/add/{product}` | Add to cart (AJAX or normal form) |
| PATCH | `/cart/{key}` | Change quantity (AJAX) |
| DELETE | `/cart/{key}` | Remove item (AJAX or normal form) |
| POST | `/checkout` | Place the order |
| GET | `/order/{order}` | Order confirmation page |
| GET/POST | `/shipping`, `/terms`, `/contact` | Static pages + contact form |
| POST | `/newsletter` | Email subscribe |
| GET/POST | `/login`, `/register` | Guest-only auth |
| GET | `/account` | Logged-in account page |
| POST | `/logout` | Logout |

---

## 5. Features built, in the order they were built

1. **Homepage** — full-bleed autoplaying hero video (with poster image fallback), "Shop the collection" CTA, catalog product grid, a "film" block (poster + "Watch the film" → real external YouTube link, since the video's embedding was disabled by its owner so an in-page player wasn't possible), and an auto-scrolling "shop the feed" image marquee.
2. **Product detail page** — single-column layout: stacked gallery images with **hover-to-reveal-back-view** (same crossfade used on product cards), centered title/description with an expandable "Details +" toggle, shipping/returns rows with icons, and a **sticky bottom bar** (size-guide icon, size pills, "Add to cart · $price"). A "Best Sellers" related-products marquee at the bottom.
3. **Search** — a top-sliding drawer with debounced live search-as-you-type, hitting a small JSON endpoint.
4. **Auth** — real login/register/logout/account using Laravel's own `users` table (not cosmetic — it actually authenticates).
5. **Menu drawer** — full-screen overlay with a true frosted-glass blur (`backdrop-filter`) over the *live* page behind it (not a static image) — the page can still scroll while the menu's open, so the blur updates live, matching the real site exactly. Links: Home / Catalog / Contact, plus an email-subscribe form pinned to the bottom.
6. **Cart drawer** — adding a product opens a right-side slide-in drawer (AJAX, no page reload): quantity +/− steppers, remove button, a cosmetic "reserved for 10:00" countdown, and a free-shipping progress bar ($75 threshold). Fully wired to the backend (not just visual).
7. **Checkout page** — two-column layout (Contact / Delivery / Shipping method / Payment sections + a sticky order summary), closely matching the real site's checkout *visually*. The Payment section is clearly labeled as a demo — **no real payment processor is wired up** (see §8, this is intentionally out of scope).
8. **Logo animation** — a small flapping-wing CSS animation on the header logo (tuned a few times for speed/amount per your feedback).
9. **Three backend bugs fixed** (from a deep code review):
   - Sold-out products can no longer be added to the cart.
   - The `size` submitted when adding to cart is now validated against that product's real `sizes` list (rejects tampered/bogus sizes).
   - Deleting a `Product` no longer cascades and destroys past order history — `order_items.product_id` now goes `NULL` instead of deleting the row.

---

## 6. Recent schema change

`database/migrations/2026_12_21_100549_change_order_items_product_id_to_null_on_delete.php` — changes `order_items.product_id` from `cascadeOnDelete()` to `nullOnDelete()` (and makes the column nullable). Already run (`php artisan migrate`), verified with a real insert/delete test.

---

## 7. ⚠️ Everywhere the current brand appears (your rebrand checklist)

This is the important part for what you're about to do. Here's **every place** "PCMKR KH" / the brand identity currently lives in the code:

### A. Text — brand name, literally the string "PCMKR KH" or "PCMKR"
- `resources/views/layouts/app.blade.php` — page `<title>` default, footer copyright line, Instagram handle link (`instagram.com/pcmkr.art`), newsletter consent text ("...from PCMKR KH")
- `resources/views/products/index.blade.php` — homepage title/meta
- `resources/views/products/show.blade.php` — product page `<title>`
- `resources/views/cart/index.blade.php` — checkout page `<title>`
- `resources/views/cart/confirmation.blade.php` — order confirmation text
- `resources/views/auth/login.blade.php`, `register.blade.php`, `account.blade.php` — page titles/headers
- `resources/views/pages/contact.blade.php` — contact page text + Instagram link
- `resources/views/pages/shipping.blade.php`, `terms.blade.php` — legal page text
- `database/seeders/ProductSeeder.php` — likely references brand name in seed data/comments

### B. The logo (SVG)
- `resources/views/layouts/app.blade.php` — the header logo is an **inline SVG path** (a stylized bird/moth shape, `$flyPath` variable with a hardcoded `d="M451.9,290.7..."` path), split into two halves for the flap animation. **This is the real PCMKR KH logo traced as an SVG path** — it must be replaced with your new brand's own logo (as an SVG path, or swapped for an `<img>`/different icon) for a genuine rebrand, not just a name change.

### C. Images — all product/hero photography is the *real* brand's real product photos
- `database/seeders/ProductSeeder.php` — **20 references** to the real site's Shopify CDN (`cdn.shopify.com/.../files/...jpg`) — every single product image in the catalog is hot-linked from the real PCMKR KH store. For a genuine rebrand (not just cosmetic name change) these need to become your own product photos, hosted either locally (`public/images/...`) or your own CDN/storage.
- `resources/views/products/index.blade.php` — the homepage hero video poster image and "film" block poster are also pulled from `kh.pcmkr.art/cdn/shop/files/...` and `cdn.shopify.com`.
- The hero **video** itself (`cdn.shopify.com/videos/...mp4`) and the **"Watch the film" YouTube link** are also the real brand's actual marketing video — these need your own content or should be removed/replaced.

### D. Social / external links
- Instagram: `https://www.instagram.com/pcmkr.art` (footer + contact page)

### E. Where it does NOT appear (good news — these are brand-neutral)
- All controller logic, routes, migrations, models — fully generic, no brand name baked in
- The cart/checkout/search/auth *logic* — brand-neutral, only the *text labels* reference the name
- CSS class names (`.cd__`, `.sidebar-drawer`, `.cart-drawer`, etc.) — generic, not brand-specific

---

## 8. Known gaps / deliberately out of scope

- **Real payment processing.** The real site uses Shopify's hosted checkout + ABA PayWay (a real Cambodian payment gateway). Our checkout is a working form that creates a real `Order` + `OrderItem` records, but the "Payment" section is a clearly labeled demo placeholder — no money moves. Wiring up a real gateway needs an actual merchant account/credentials that only you can set up; I can integrate a sandbox/test-mode key if you get one later.
- **Deployment / domain.** You said you'll buy the domain yourself — I never purchase domains or hosting. Once you have one, we still need to: pick hosting, set production `.env` values, and decide whether to keep Tailwind via CDN or switch to a built asset pipeline.
- **No automated tests** currently exist (no PHPUnit/Feature test suite was written).

---

## 9. What "changing the brand" actually involves (summary of effort)

Given the checklist in §7, a real rebrand (not just find-and-replace text) is really **three separate jobs**:

1. **Text/name swap** — straightforward: new name everywhere "PCMKR KH" appears (§7-A), new Instagram/social links, new page titles.
2. **New logo** — needs an actual new logo asset (SVG preferred, to keep the flap animation; otherwise swap for a static image and drop the animation).
3. **New product photography + video** — the biggest piece: every seeded product image, the hero video, and the hero poster currently belong to the real brand and are hot-linked from their CDN. These need to be swapped for your own images (yours, stock, or AI-generated) stored in this project, not borrowed from the live site.

Tell me which of these you want to start with, and whether you already have a name/logo/photos in mind, or want help generating placeholders.
