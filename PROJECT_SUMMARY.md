# SHUT.UP — Project Summary

A Laravel e-commerce storefront + admin panel, built for a university assignment by cloning
the layout/UX of a real production site (https://kh.pcmkr.art/) for learning purposes, then
rebranded to an original name ("SHUT.UP") with original content.

This document is a plain-language record of what has been built so far, in the order it was
built, so anyone picking this project up (including a future chat session) can understand the
current state without re-reading the whole git history.

## Tech stack

- Laravel 13, Blade templates
- Tailwind CSS via CDN (no build step — `npm`/Vite exist in the repo but are unused)
- SQLite for local development; MySQL is the deployment target
- `php artisan serve` for local dev

## What exists today

### Storefront
- Homepage (`/`) with a typographic hero and a "Shop the collection" CTA.
- Dedicated shop/catalog page (`/shop`) with the full product grid.
- Product detail page (`/products/{product}`) with an image gallery (hover-reveal second
  image), sizes, description, and a related-products carousel.
- Cart (slide-in drawer + full `/cart` page): add/update/remove items, a 10-minute reservation
  timer, checkout flow, order confirmation page.
- Live header search (type-ahead, hits `/search/suggest`).
- Auth: login, register, account page, logout. Account page shows an "Admin panel" link for
  admin users.
- Static pages: Shipping, Contact (with a working contact form), Terms.
- Newsletter signup (sidebar drawer + footer form).

### Admin panel (`/admin`, requires login + `is_admin`)
- Dashboard: order count, revenue, product count, sold-out count, subscriber count, unread
  contact messages, 5 most recent orders.
- Product management: full CRUD, with a "Collection" dropdown sourced from collections that
  already exist (not free text), and image management (see below).
- Order management: list, detail view, update order status.
- Contact messages: read-only list + detail view.
- Subscribers: read-only list.
- Shared admin layout with its own nav, the SHUT.UP logo, and the storefront's pink accent
  color (`#E8336D`) on the active nav indicator.

### Product images
- Images are uploaded as real files (JPEG/PNG/WebP, max 4MB each), stored on Laravel's
  `public` disk under `storage/app/public/products/`, served via `php artisan storage:link`.
- Seeded/demo products that still use external CDN image URLs keep working unchanged — a
  `Product::resolved_images` accessor resolves either kind of value (external URL vs. local
  storage path) to a renderable URL, and every view uses that accessor instead of the raw
  `images` column.
- Admin edit form shows existing images as thumbnails with a per-image "remove" checkbox, plus
  a file input to add more. Removed images are deleted from disk on save; a product always
  keeps at least one image.

### Deployment readiness
- `DEPLOYMENT.md` — a checklist of everything that needs attention before going live on real
  hosting: which `.env` variables need real values (`APP_ENV`, `APP_DEBUG`, `APP_URL`,
  `APP_KEY`, `DB_*`), the `storage:link` reminder, confirmation no build step is needed
  (Tailwind via CDN), `composer install --no-dev --optimize-autoloader` guidance,
  `storage/`/`bootstrap/cache/` permissions, a flagged gap (no `trustProxies()` configured yet
  — needed once behind a host's proxy/load balancer), and an open question about switching the
  app timezone from UTC to `Asia/Phnom_Penh` to match the shop's real-world address.
- Root-level `.htaccess` — the standard Laravel-on-shared-hosting fallback that redirects
  requests into `public/`, for hosts that can't point their document root there directly.
  Not needed for local dev or for hosts that can set the document root.

## How the project got here (chronological)

1. **Initial clone** — the storefront was built out feature-by-feature to match the real
   site's look and UX (hero video, menu drawer, cart drawer, product gallery, search, etc.).
   This is most of the git history before the rebrand.
2. **Admin account / verification pass** — confirmed the existing admin dashboard, orders,
   contact messages, and subscribers pages all render correctly with real (if empty) data.
3. **Admin nav overflow fix** — the admin header's nav links were overflowing/clipping at
   narrow widths (mobile); fixed by letting the header and its nav wrap instead of forcing a
   fixed height.
4. **Admin branding polish** — replaced the plain-text admin header label with the real
   SHUT.UP logo (linked to the dashboard) and changed the active-nav-link underline from black
   to the storefront's pink accent color.
5. **Switched product images to local uploads** — replaced the admin's "paste a URL" textarea
   with real file uploads (see "Product images" above), without breaking the seeded products
   that still use external URLs.
6. **Two broad self-audits** ("fix bug check up everything" / "check everything") — found and
   fixed a real bug (an admin route that pointed at a controller method that didn't exist,
   which would 500 if visited directly), then did a full sweep: every route checked against
   its controller, every page smoke-tested, a full checkout run end-to-end, and the error log
   reviewed for anything unexplained. Also cleaned up a stray test artifact file left over from
   testing.
7. **Deployment prep** — wrote `DEPLOYMENT.md` and the root `.htaccess` (see "Deployment
   readiness" above). Explicitly did not touch `.env`, did not run a real production
   `composer install`, and did not change the database config.
8. **Follow-up deployment audit** — checked for hardcoded `localhost`/`127.0.0.1` references
   (none found outside safe defaults), documented the file-permissions requirement, found and
   flagged the missing `trustProxies()` config, found and flagged the UTC-vs-Phnom-Penh
   timezone question, and discovered the entire session's work was still **uncommitted**.
9. **Organized everything into 5 clean commits** — split the large uncommitted diff into
   logically grouped commits instead of one giant commit:
   - Rebrand: PCMKR KH → SHUT.UP
   - Split homepage into `/` + `/shop` routes
   - Add admin panel
   - Switch product images to local file uploads
   - Add deployment prep docs and shared-hosting `.htaccess`
10. **Pushed to GitHub** — added the `origin` remote
    (`https://github.com/Suokearkin/shutup-clothing-store.git`) and pushed `master`.
11. **Removed `.claude/` from version control** — Claude Code's own local tooling config had
    gotten committed by accident; added it to `.gitignore` and untracked it (kept on disk
    locally, just no longer pushed).

## Known open items / judgment calls left for you

- **Timezone**: `config/app.php` is still `UTC`. The shop's address is Phnom Penh, Cambodia.
  Switching to `Asia/Phnom_Penh` would make order timestamps etc. match local time, but this
  was left as your decision (documented in `DEPLOYMENT.md`).
- **Trusted proxies**: not configured at all yet (`bootstrap/app.php`). Harmless on
  `php artisan serve`, but needs `trustProxies()` set once real hosting (likely behind a
  proxy/load balancer) is chosen — exact snippet is in `DEPLOYMENT.md`.
- **No remote hosting yet** — domain/host hasn't been purchased; `DEPLOYMENT.md` is prep for
  whenever that happens.
- **No automated test suite** — verification so far has been manual (browser testing +
  log review), not PHPUnit/Pest tests.

## Where things live

- Admin controllers: `app/Http/Controllers/Admin/`
- Admin views: `resources/views/admin/`
- Admin-only middleware: `app/Http/Middleware/EnsureUserIsAdmin.php`
- Product image accessor: `app/Models/Product.php` (`resolved_images`, `imageUrl()`)
- Deployment docs: `DEPLOYMENT.md`, `.htaccess` (project root)
- Routes: `routes/web.php`
