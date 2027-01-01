# Digital games marketplace

[Live demo](https://eneba-marketplace-demo-wxx4.onrender.com) · [CI checks](https://github.com/gabrielius902/eneba-marketplace-demo/actions) · [Security review](SECURITY.md)

The free demo database expires on January 31, 2027 at 20:35 UTC. The first request after inactivity may take a minute. Use fictional account details. Checkout allows ten attempts per buyer per minute, including declines and validation failures.

Open http://127.0.0.1:8000/ for the PostgreSQL storefront. Upcoming work is documented in [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md).

## Start on the prepared Windows machine

From the repository in PowerShell, run `.\dev.ps1` and visit http://127.0.0.1:8000/system/status. The script starts the private PostgreSQL cluster if needed and serves Laravel. Stop Laravel with Ctrl+C. To stop the database after closing the app, use `.\dev.ps1 -StopDatabase`.

For live React edits run `npm.cmd run dev` in a second terminal. Keep browsing port 8000. Stop Vite before testing production assets. For manual PHP commands in a new terminal, set the current shell paths first.

```powershell
$env:Path = "$PWD\.local\php;$PWD\.local\pgsql\bin;$env:Path"
php .local/composer.phar validate
```

The portable runtimes, local database files and credentials in .local and .env are private to this computer. Do not copy them into Git or an image. The startup script assumes this prepared directory. Use the instructions below for other machines.

## Clean checkout

Install PHP 8.4 with pdo_pgsql, mbstring, XML, OpenSSL, curl, fileinfo and zip, Composer 2, Node 24 with npm, and PostgreSQL 17. Start PostgreSQL on loopback. Create a non-superuser login named eneba and two databases owned by it, eneba and eneba_test. Enable pg_trgm in both with `CREATE EXTENSION IF NOT EXISTS pg_trgm;` before using search. Enable it on the hosted database as well.

1. Copy .env.example to .env and set DB_PASSWORD and DB_PORT (55432 locally, usually 5432 elsewhere). Use only a local development instance.
2. Run `composer install`, `php artisan key:generate` and `php artisan migrate --seed`.
3. Run `npm ci`, `npm run build` and `npx playwright install chromium --only-shell`.
4. Run `php artisan serve --host=127.0.0.1` and open the status page above. Use npm.cmd and npx.cmd on Windows if script execution is restricted.

## How the check works

Laravel returns the Blade entry page for / and /system/status. Vite loads React. StatusPage calls GET /api/health via checkHealth. The API route invokes HealthController, which runs SELECT 1 on PostgreSQL. HTTP 200 with {"status":"ok"} means the query succeeded. A connection error yields HTTP 503 with {"status":"unavailable"}. Laravel's separate /up route checks application startup. Database sessions also require the migrations above.

## Prepare the isolated test database

Use an empty local eneba_test database with the same login and port as development. The browser suite and API tests expect the seeded dataset. From the project root run the following in a separate PowerShell terminal with PHP on PATH. Close that terminal after setup to discard the overrides. Leave DB_URL unset in .env.

```powershell
php artisan config:clear
$env:DB_DATABASE = 'eneba_test'
$env:DB_HOST = '127.0.0.1'
$env:DB_URL = ''
php artisan migrate --seed
```

On Linux use `DB_DATABASE=eneba_test DB_HOST=127.0.0.1 DB_URL='' php artisan migrate --seed`. Tests modify data within rolled-back transactions. CI provisions and seeds its own database.

## Verify

Run `php vendor/bin/pint --test`, `php artisan test`, `npm run lint`, `npm run typecheck`, `npm run test:unit`, `npm run build` and `npm run test:e2e`. Pest and Playwright target eneba_test on loopback. Playwright starts its own server on port 8011. Tests cover connectivity, routes, error handling and responsive shopping interactions using the seeded marketplace tables.

GitHub Actions runs the checks with disposable PostgreSQL, builds the Docker image, then starts Apache on port 8090 and checks database health, catalog data, a direct product URL and compiled assets. To build locally use `docker build -t marketplace .`. The image defaults to port 10000 and accepts a numeric `PORT`. Supply `APP_KEY`, `APP_URL` and a PostgreSQL `DB_URL` at runtime. Use HTTPS for production cookies.

## Render demo

The [Blueprint](render.yaml) specifies one Free Docker service and one Free PostgreSQL 17 database in Frankfurt. Create a new Blueprint from the main branch and check both plans are Free before applying. Render injects an internal database URL and generates a persistent secret. The entrypoint converts that secret to Laravel's required key length and uses the public service URL. Keep the secret stable across releases.

With `INITIALIZE_MARKETPLACE=true`, startup runs `php artisan marketplace:initialize` under a PostgreSQL transaction lock. It enables pg_trgm, applies pending migrations and seeds only when the products table is empty. Restarting preserves purchases and inventory. Back up before schema changes. Roll back to a compatible image for code failures, and restore a verified backup for destructive schema changes. Never reset a shared database.

Check `/api/health`, `/api/home` and a nested product page after deployment. Complete a simulated purchase and reopen the same receipt after signing back in. [Render Free](https://render.com/docs/free) can sleep when idle and the database expires 30 days after creation. Export any needed data before expiry. The deployment is temporary.

## PostgreSQL catalog and homepage

A product is one game edition for one platform and region. An offer links a seller and product with a price in EUR cents. A digital key represents one unit of stock. Only active offers with an unassigned key appear. A composite foreign key ensures a key belongs to the offer on its order item. The order item preserves the purchased title, seller and price even when current offers change.

GET /api/home returns a shared products array and ordered blocks. Each product includes its slug, description, platform, region, release date, cover and offers sorted by price then ID. Sold-out products have no offers and null price and original. An offer exposes only id, name and price. The app still loads the small homepage dataset for navigation, filter choices and favorites. Store results and suggestions use separate paginated queries.

- Catalog joins products to grouped offers. An EXISTS check tests availability without selecting key codes.
- Homepage loads enabled blocks by position and ID, active category definitions and campaigns. The header uses category names. Filter kind and value determine behavior independently of labels. Product sections reference the shared array using productIds.
- Recommended uses the first ten stocked variants by display position. Best sellers ranks up to five stocked variants by completed units sold. Deals selects up to five variants by percentage discount on the lowest available offer. React skips empty sections.
- Demo data includes ten fictional titles across 48 variants, two sellers and five sample orders without a buyer. The 15 assigned keys are separate from 470 available units. One variant starts sold out. Sample orders must never appear in a later buyer's history.

### Migration and recovery

Back up any populated database before schema changes. The first marketplace migration adds nine tables and leaves existing Laravel tables alone. The second scopes retry tokens to a buyer using PostgreSQL NULLS NOT DISTINCT. The seeders run together in a transaction. Repeating `php artisan db:seed` preserves existing offers, sold inventory and campaign edits. Stock is generated only for newly inserted offers.

For disposable test storage only, roll back each migration separately with `php artisan migrate:rollback --step=1` after confirming the latest entry using `php artisan migrate:status`. Before undoing the token change, run `SELECT count(*) FROM (SELECT token FROM orders GROUP BY token HAVING count(*) > 1) AS conflicts;`. A nonzero result prevents restoring global uniqueness. Keep the buyer-scoped schema and plan a forward fix. Undoing the first migration drops all nine marketplace tables and their data. Recover populated environments from a compatible backup and reconcile later purchases before reopening traffic.

## Catalog and seller comparison

- Open /store or choose Games. Platform, region, EUR bounds, deals, sorting and pagination are reflected in the URL. Prices are inclusive and apply to the cheapest available offer. Sold-out variants sort last by price and are excluded by price and deal filters.
- Applied filters appear above the results, even when the mobile filter panel is closed. Remove one at a time or choose Clear filters to retain the current search and sort. Apply price commits the draft EUR values to the URL.
- GET /api/products accepts q, platform, region, min and max in integer cents, discount=1, sort, page and per_page (1–48, default 16). Sort options are relevance, price_asc, price_desc, title and newest. The JSON fields are products, page, pages and total. Invalid ranges and unsupported sorts return 422.
- Search suggestions use the same endpoint after 250 ms. Use the arrow keys to select a suggestion or Enter to see all matches. Relevance prioritizes exact titles, prefixes and literal substrings. For queries of three or more characters PostgreSQL word_similarity also accepts scores of at least 0.45. Try /store?q=Ashn+Crown or /store?platform=Steam&max=2500&sort=price_asc.
- GET /api/products/{slug} returns one variant with available sellers or 404. Open /products/ashen-crown-standard-steam-global to compare prices. The chosen offer ID travels with the cart item.

## Accounts and cart

The browser uses same-origin Laravel sessions backed by PostgreSQL. Register with a nickname and a unique demo password. Save the generated `demo-…@example.test` login shown after registration and in Account. It does not receive email and there is no password recovery. Existing accounts keep their previous logins. No schema change is required. Set APP_ENV=production, APP_DEBUG=false and SESSION_SECURE_COOKIE=true on an HTTPS deployment. Use a stable APP_KEY and a shared lock-capable cache such as the database store. Session access is serialized so concurrent requests cannot silently overwrite the same cart.

The session routes in routes/web.php use Laravel's cookie and request-forgery middleware. The initial page sets XSRF-TOKEN. React sends the decoded cookie in X-XSRF-TOKEN on requests. Sanctum checks the web session for private routes. The app does not issue personal access tokens.

| Endpoint | Behavior |
| --- | --- |
| POST /api/register | Send name, password and password_confirmation. A client-supplied email is rejected. Returns the generated login in the email field and signs in immediately. Five requests per minute per IP. |
| POST /api/login | Send the saved login as email and supply the password. Ten requests per minute per IP. Both flows rotate the session ID while keeping the cart. |
| GET /api/me and POST /api/logout | Return the signed-in profile or invalidate the session, including the cart. |
| GET /api/cart | Return items, ready, total in cents, remaining daily units before this cart and any notice. Each item includes its limit and a reason if blocked. |
| POST /api/cart/items | Add offer_id with optional quantity, default one. Repeated additions combine quantities. |
| PATCH or DELETE /api/cart/items/{offer} | Set an absolute quantity or remove the selected offer. |
| GET /api/checkout | Protected order review with current prices, stock and the buyer's remaining allowances. Edit cart opens the same controls used throughout the store. |
| POST /api/checkout | Simulate approval or decline. Requires the reviewed items, a UUID retry token and an outcome. |
| GET /api/orders | Protected order summaries for the current buyer. Sample orders with no owner are excluded. |
| GET /api/orders/{id} | Completed order snapshots and demo keys, visible only to the buyer. Missing and other buyers' orders both return 404. |

The cart holds up to two keys per seller offer and five in total, subject to stock. Adding items does not reserve stock. The server loads current prices, rejects excessive quantities and flags stale lines. Unavailable lines are excluded from totals and prevent checkout until corrected or removed. The session survives page reloads and expires after 120 minutes of inactivity by default. There is no cross-device synchronization. Private APIs return 401 for anonymous JSON requests. Browser visits to /checkout and /orders lead to /login and return to the requested page after authentication. The allowlist also permits numeric order detail paths under /orders.

Checkout counts completed purchases by the signed-in buyer over the previous 24 hours. The same two-per-offer and five-total limits apply across sessions and orders. A limit violation returns 422 and preserves the cart. Declines and matching retries consume no additional units. Each purchase falls outside the window exactly 24 hours after its timestamp. Other accounts have independent allowances.

## Simulated checkout and delivery

Visit /checkout with a signed-in account and a populated cart. Simulate decline first to confirm the cart remains intact. Simulate successful payment to open the receipt at /orders/{id}. Open Account → Order history → View digital keys to retrieve the same codes later. These codes are fictional. No financial details are collected.

The client sends a UUID token, outcome (`approve` or `decline`), and an items list with offer_id, quantity and unit price in cents. The server verifies the list against the session. A PostgreSQL transaction locks the buyer, then offers in ID order, and selects unassigned keys in ID order. It recalculates the total from the locked prices. The order, seller and title snapshots, and one key per unit commit together. Only a new successful commit clears the session cart.

- A new payment returns 201 and an order ID. A matching retry returns 200 with the same ID even after the cart has cleared. Reusing the token with different details returns 409. The retry button reuses the token while the review remains open. After refreshing or closing the page, check order history before trying another payment.
- Declines return 402. Stale prices, quantities and stock return 409. Refresh the review to reconcile changes. No stock is allocated on decline or rollback.
- The last-key integration test starts a second PHP process against eneba_test. Its temporary fixtures are committed so both connections can see them and are removed in a finally block.

### Browser purchase verification

After building the assets, run `npm run test:e2e -- session.spec.ts --workers=1`. The two purchase tests use Laravel and PostgreSQL on the local test server with no intercepted responses. Mobile starts from the Steam category and desktop searches for “Ashn Crown”. Both select Arcade Shop, reload a guest cart, register, decline, approve two units for €44.98, check distinct keys and an empty cart, verify guest access is blocked, then sign back in to recover the same keys. Layout checks cover 320, 390, 768, 1024 and 1440 px.

The tests commit purchases to `eneba_test`. After each run, `tests/Support/cleanup-browser.php` releases only the keys assigned to that test buyer and removes its orders, sessions and account in one transaction. An interrupted process can leave test data behind. Keep this database separate from development and run the PHP and browser suites sequentially. The separate storefront and downtime tests use controlled responses for error handling and content ordering.

## Storefront walkthrough

The React entry point renders Storefront on / and keeps /system/status separate. HomeController supplies the PostgreSQL data through GET /api/home.

1. On a freshly seeded catalog, select Steam, favorite Ashen Crown, compare both sellers and add Arcade Shop at €22.49. Increase the quantity to two, refresh, open Cart and select Checkout.
2. Register a demo account. Copy the generated login, check the €44.98 total and use Edit cart to adjust quantities. Favorites survive navigation, refresh and sign-in in this tab. The browser stores only product IDs in session storage. If storage is unavailable, favorites last until refresh.
3. Simulate a decline and confirm the cart is intact. Then approve the payment and check the two distinct demo keys. The per-offer allowance for Arcade Shop on this variant is now exhausted for this buyer.
4. Sign out and confirm the cart and favorites are empty. Sign back in with the saved login and reopen the same order from Order history. Only that buyer can view the receipt.

The reference was the English EU / EUR version of [Eneba](https://www.eneba.com/) and its [game store](https://www.eneba.com/store/games). Private captures remain outside source control. The product, cart and sign-in references returned verification screens, so their layouts and the checkout review are inferred. The page omits cookie prompts, location prompts and countdown overlays. Platform shortcuts replace gift cards to match the game catalog.

| Width | Homepage comparison |
| --- | --- |
| 1440 | 1200 px content, 97 px header, 50 px navigation, 288 px promotion, five 224 px cards with 20 px gaps. First card begins near 646 px versus 643 px in the reference. |
| 768 | 55 px header, four equal promo panels, three platform tiles and three product columns. |
| 390 | Compact header, 195 px promotion, 20 px gutters and horizontal product rows. First row begins near 525 px versus 532 px in the reference. |
| 320 and 1024 | Additional overflow and interaction checks on either side of the layout changes. |

The global Tailwind theme sets Metropolis and #4618ac. Header, Showcase and ProductCard share a width constraint. Price converts integer cents at display time. Native dialogs supply keyboard focus containment. The preview uses original generated fictional covers and winter artwork, locally encoded as WebP. The demo wordmark is an approximation. [Metropolis](https://github.com/dw5/Metropolis) is bundled with its public domain notice in resources/fonts. Icons use [Lucide](https://lucide.dev/).
