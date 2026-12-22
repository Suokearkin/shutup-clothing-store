# Working on SHUT.UP

Laravel 13 / PHP 8.3 storefront with an admin panel. Read `README.md` first; it describes the
features, checkout flow and data model. `DEPLOYMENT.md` covers production.

## Commands

- Run the app: `php artisan serve` (queue emails: `php artisan queue:work`)
- Run tests: `composer test` or `php artisan test`. Run them before every commit; all must pass.
- There is no frontend build. Tailwind comes from a CDN. Do not add Vite or npm steps.
- Browser tests: `php artisan dusk` (see README); JavaScript changes should get a Dusk test.

## Conventions

- Every fix or feature gets a feature test in `tests/Feature/`. Write the failing test first
  when fixing a bug.
- Product listings go through `Product::storefront()`. Whether an item can be bought is
  `Product::isPurchasable()`. Image URLs always go through `Product::resolved_images`, never
  the raw `images` column.
- Cart lines are keyed with `CartService::lineKey()`. Never build keys by hand.
- Money is `decimal(10,2)`; round to cents in code.
- Stock is per size: read it with `Product::stockFor($size)` and change it only with
  `Product::changeStock()` (inside a transaction, after locking the product row and calling
  `lockSizeStocks()`). Never write `products.stock` directly for a sized product; it is the synced total.
- Checkout and order-status changes use database transactions with `lockForUpdate()`. Keep
  stock changes inside them.
- Escape output in Blade with `{{ }}`. Build DOM nodes in JavaScript with `textContent`, not
  `innerHTML`, for any server or user data.
- Files use LF line endings (`.gitattributes`, `.editorconfig`).
- Keep `README.md` accurate when behaviour changes; do not create parallel status documents.

## Things to know

- Tests run on SQLite, which ignores `FOR UPDATE`; production uses MySQL. CI also runs the suite on MySQL (`ConcurrentCheckoutTest` is skipped on SQLite).
- `.env.example` has `APP_ENV=local` and `APP_DEBUG=true`; production must override both.
- Admin rights are granted only through the database (`users.is_admin`), never by registration.
