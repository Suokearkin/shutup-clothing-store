# Deployment Reference

Prep notes for the day real hosting/domain exist. Nothing here is live config —
it's a checklist and explanation of what `.env` and the server will need.
Local development (`APP_ENV=local`, SQLite, `php artisan serve`) is untouched
by any of this.

## 1. Production `.env` variables

None of these have real values yet (no host/domain purchased). When they do,
set them directly on the production server's `.env` — never commit real
secrets to the repo.

| Variable | Needed value | Why |
|---|---|---|
| `APP_ENV` | `production` | Tells Laravel it's running in production (affects error handling, some package behavior). |
| `APP_DEBUG` | `false` | **Must** be false in production. With it `true`, any unhandled error publicly displays full stack traces, file paths, and env values — this is a real, confirmed issue: it's exactly how the `description` NOT NULL bug and the admin `show()` routing bug surfaced in this project's own logs/screens during development. That's fine locally, dangerous on a public site. |
| `APP_URL` | `https://yourdomain.com` | The real domain, once purchased, over HTTPS. Used for generating absolute URLs (e.g. in `Storage::url()`, which the product-image feature depends on). |
| `APP_KEY` | *(generated)* | Must be freshly generated **on the production server** via `php artisan key:generate --force`, never copied from local `.env`. This key encrypts sessions/cookies; sharing it between environments is a security risk. |
| `DB_CONNECTION` | `mysql` | Shared hosts almost universally provide MySQL, not SQLite. `config/database.php` already has a complete, standard `mysql` connection array (uses `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, with sane defaults) — confirmed it needs no code changes, only these env values. |
| `DB_HOST` | *(from host)* | Usually `localhost` or `127.0.0.1` on shared hosting; check the control panel. |
| `DB_PORT` | *(from host)* | Normally `3306` for MySQL; only differs on custom setups. |
| `DB_DATABASE` | *(from host)* | The database name the host's control panel (e.g. cPanel's "MySQL Databases") creates for you. |
| `DB_USERNAME` | *(from host)* | The MySQL user the control panel creates/assigns to that database. |
| `DB_PASSWORD` | *(from host)* | The password set when that MySQL user was created. |

Note: in `.env.example` the `DB_HOST`/`DB_PORT`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD`
lines are currently commented out (`#`), since local dev uses SQLite and ignores
them. On production, uncomment all five and fill in real values alongside
changing `DB_CONNECTION` to `mysql`.

### Other current `.env.example` values to double-check at deploy time

Checked the rest of `.env.example` against what's actually used by the app:

- **`LOG_LEVEL=debug`** — fine locally, but should be turned down (e.g. `error`
  or `warning`) in production so the log doesn't fill up with routine debug
  noise. Not a security issue like `APP_DEBUG`, just housekeeping.
- **`SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`**
  — all fine to keep as-is; they just ride on whatever `DB_*` connection is
  configured, so once the MySQL vars above are set these work unchanged.
- **`MAIL_MAILER`** — the app sends an order confirmation email after
  checkout (`App\Mail\OrderConfirmationMail`, queued). `MAIL_MAILER=log` only
  writes emails to the log, so set a real mailer (`smtp` plus the `MAIL_HOST`,
  `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` values)
  before launch, or customers will never receive confirmations. See section 10
  for the queue worker those emails also need.
- **`FILESYSTEM_DISK`** — the product-image upload feature stores files via
  `Storage::disk('public')` explicitly in code, not the default disk, so this
  variable's value doesn't affect it either way. No change needed.
- **`REDIS_*`, `MEMCACHED_HOST`** — unused (nothing in the app references
  Redis or Memcached); harmless to leave as placeholders or remove.
- **`AWS_*`** — unused (no S3/AWS integration anywhere in the app); same as
  above, harmless placeholders.
- Everything else (`APP_NAME`, `APP_LOCALE`, `BCRYPT_ROUNDS`, `SESSION_*`
  timing/path/domain, `BROADCAST_CONNECTION`) is fine to keep at its
  `.env.example` default.

## 2. Storage symlink (same requirement as local dev)

Production needs the same storage symlink that was set up locally for the
product-image upload feature:

```
php artisan storage:link
```

This must be run **once** on the production server after the first deploy. If
skipped, the app and database will work fine, but every uploaded product image
will 404 (the `public/storage` symlink that makes `storage/app/public/...`
reachable at `/storage/...` won't exist yet).

## 3. Build-free frontend — confirmed, no action needed

Confirmed: both `resources/views/layouts/app.blade.php` and
`resources/views/admin/layout.blade.php` load Tailwind via the CDN
(`<script src="https://cdn.tailwindcss.com">`), and no view anywhere uses the
`@vite` directive. `package.json` (Vite + `@tailwindcss/vite`) is leftover
Laravel-starter scaffolding that nothing in the app actually loads.

**Conclusion: no `npm install` / `npm run build` step is required before or
during deployment.** The site works purely from the PHP/Blade side.

## 4. Composer install for production

`composer.json`'s `require-dev` block (`fakerphp/faker`, `laravel/pail`,
`laravel/pao`, `laravel/pint`, `mockery/mockery`, `nunomaduro/collision`,
`phpunit/phpunit`) is entirely dev/test tooling — none of it is needed to run
the app, and none of it should ship to a public server.

**If the host gives SSH/Composer access:**

```
composer install --no-dev --optimize-autoloader
```

`--no-dev` skips the packages above; `--optimize-autoloader` builds a faster
class-loading map for production.

**If the host doesn't have SSH (some cheaper shared-hosting plans don't):**

Run that same install locally first —

```
composer install --no-dev --optimize-autoloader
```

— then upload the resulting `vendor/` folder along with the rest of the
project over FTP/file manager. (Do this in a separate copy of the project, or
re-run a normal `composer install` locally afterward — don't leave the local
working copy on a `--no-dev` install, since Pint/PHPUnit/etc. are still needed
for local development.)

## 5. `.htaccess` fallback for shared hosting

A root-level `.htaccess` has been added (see `/.htaccess`) for hosts that
serve a fixed `public_html`/document-root folder and don't let you point it at
Laravel's `public/` directory instead. It's a no-op if the host *does* let you
set the document root to `public/` directly (the recommended setup) — only
relevant on hosts that don't offer that option.

## 6. File/folder permissions

`storage/` and `bootstrap/cache/` must be writable by the web server user on
the production host (Laravel writes logs, compiled Blade views, and sessions
there). A permissions mismatch here is one of the most common causes of a
blank white screen with no visible error on shared hosting — especially since
`APP_DEBUG=false` means that failure won't show a stack trace either.

Typical fix once the host is known:

```
chmod -R 755 storage bootstrap/cache
```

(Some hosts — particularly ones where PHP runs as a different user/group than
the file owner — need `775` instead of `755`, or an explicit `chown` to the
web server's user/group. The exact requirement depends on the host's setup;
check their docs or support if `755` isn't enough.)

## 7. Trusted proxies / HTTPS detection

Checked `bootstrap/app.php`: this project currently has **no `trustProxies()`
call configured at all** — only a middleware alias for the `admin` guard is
registered. That means Laravel trusts no proxies by default.

This matters because many shared hosts and all CDN/load-balancer setups
terminate HTTPS at a proxy in front of the app and forward the original
request to PHP over plain HTTP, adding `X-Forwarded-Proto: https` (and similar
headers) so the app can tell the original request was secure. Without trusting
that proxy, Laravel's `Request::isSecure()` (which `Storage::url()`, `asset()`,
and `url()` all rely on) can think every request is `http`, generating
mixed-content URLs even though `APP_URL` is `https://...` — broken padlocks,
browser warnings, and the product-image URLs potentially loading over HTTP.

**This project is not currently protected against that** — nothing here
handles it safely yet. Once the actual host is known, add proxy trust in
`bootstrap/app.php`, e.g.:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: '*'); // or a specific proxy/CDN IP range
    // ...existing alias registration...
})
```

Using `at: '*'` trusts any proxy (fine behind a single host-managed
load balancer you don't control the IP of, such as most shared-hosting
reverse proxies or a CDN like Cloudflare in front of your own domain);
prefer a specific IP/CIDR range instead if the host documents one. This is a
one-line addition to make once hosting exists — flagging it now so it isn't
forgotten at go-live.

## 8. Timezone

`config/app.php` still has the Laravel default: `'timezone' => 'UTC'`.

The shop's own address (shown in Contact/Shipping/Terms) is Phnom Penh,
Cambodia (`Asia/Phnom_Penh`, UTC+7). Right now, every timestamp the app
displays or stores (order `created_at`, contact message dates, "Signed up"
dates in admin) is in UTC — e.g. an order placed at 9pm Phnom Penh time would
show as 2pm the same day in the admin dashboard, which could be confusing for
a Cambodia-based admin reading those dates.

**This is a judgment call, not something changed here.** Two reasonable
options once you're ready to decide:

- Set `'timezone' => 'Asia/Phnom_Penh'` in `config/app.php` — all dates the
  app displays/stores via Carbon would then reflect local time directly.
- Leave it as `UTC` (a common convention: store everything in UTC, only
  convert for display) — but then the admin views would need explicit
  `->timezone('Asia/Phnom_Penh')` formatting wherever dates are shown, which
  isn't done anywhere currently.

Recommendation: since this is a small single-timezone local shop (not a
multi-region business), setting `config/app.php`'s timezone to
`Asia/Phnom_Penh` directly is simpler and avoids needing to add timezone
conversion to every admin view — but confirm this before changing it, since
it's a one-line config change with no code elsewhere depending on it either
way.

## 9. Final `.env.example` sufficiency check

Confirmed: no file under `app/` calls `env()` directly — every environment
value the app actually depends on goes through Laravel's standard `config/*.php`
files, which `.env.example` already covers (including commented-out `DB_*`
lines for the MySQL switch). Combined with this document, `.env.example` plus
filled-in placeholder values is sufficient to stand up a working production
`.env` — nothing the live app needs is missing from it entirely.

## 10. Go-live checklist (production hardening)

1. **`.env`**: `APP_ENV=production` and `APP_DEBUG=false` (see section 1).
   `.env.example` ships with `local`/`true` for development, so these must be
   overridden on the server.
2. **Queue worker**: `QUEUE_CONNECTION=database` means order confirmation
   emails sit in the `jobs` table until a worker processes them. Run
   `php artisan queue:work --tries=3` under a supervisor (or a cron-triggered
   `php artisan queue:work --stop-when-empty` every minute on shared hosting).
   After each deploy run `php artisan queue:restart`. Without a worker, no
   confirmation email is ever sent. A queueing failure is logged
   (`storage/logs`) but does not block checkout.
3. **Stock on existing products**: the `stock` column defaults to `0`, so every
   product that existed before the stock migration shows as **sold out** after
   `php artisan migrate`. Set real stock in Admin > Products, or in bulk:
   `php artisan tinker --execute="App\Models\Product::query()->update(['stock' => 50]);"`
   (replace 50 with the real figure). Seeded demo products already get a stock
   of 50. Stock is now tracked per size: the migration splits each product's existing
   stock evenly across its sizes (the total is unchanged). Check the split in
   Admin > Products and edit it, e.g. `S:10, M:5, L:0`. The bulk `update(['stock' => 50])`
   above only changes the total and is ignored for products that have per-size rows, so
   use the admin form for those.
4. **Create an admin user**: registration never grants admin rights. Register a
   normal account on `/register`, then promote it on the server:
   `php artisan tinker --execute="App\Models\User::where('email', 'you@example.com')->update(['is_admin' => true]);"`
   The admin panel is at `/admin`.
5. `php artisan migrate --force`, `php artisan storage:link`, and
   `php artisan config:cache route:cache view:cache` after setting `.env`.
6. **Stripe payments** (skip to keep the demo checkout, which takes no payment):
   1. In the Stripe dashboard create an API key and put it in `.env` as `STRIPE_SECRET`
      (`sk_live_...`; use `sk_test_...` while testing) and the publishable key as `STRIPE_KEY`.
   2. Developers > Webhooks > Add endpoint: URL `https://YOUR-DOMAIN/webhooks/stripe` (HTTPS), events
      `checkout.session.completed`, `checkout.session.expired`, `checkout.session.async_payment_succeeded`
      and `checkout.session.async_payment_failed`. Copy the endpoint's signing secret (`whsec_...`) into
      `.env` as `STRIPE_WEBHOOK_SECRET`. Without it the endpoint rejects every call.
   3. `php artisan config:clear` (or re-run `config:cache`) so the new values load.
   4. The **queue worker must be running** (item 2): the confirmation email is queued when the webhook
      confirms payment.
   5. Test with `sk_test_` keys and card `4242 4242 4242 4242` before going live. Locally, forward
      events with the Stripe CLI: `stripe listen --forward-to localhost:8000/webhooks/stripe` and use
      the `whsec_` it prints.
   Notes: unpaid orders hold their stock for about 35 minutes, then Stripe's `expired` event cancels
   them and restocks. Cancelling a paid order in the admin does **not** refund it; refund in Stripe.
   If the log shows "Stripe payment received for an order that was already cancelled", that customer
   paid after their order was released and needs a refund.
