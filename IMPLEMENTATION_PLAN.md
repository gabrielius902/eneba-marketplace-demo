# Eneba internship 2027 · Implementation plan

Status — Local marketplace features are implemented. The GitHub workflow includes a production image smoke test and the Render Blueprint selects a free 30-day PostgreSQL demo. Container execution, hosted CI, publishing, deployment and submission remain pending. See [README.md](README.md) for setup and verification.

## What the reviewer should be able to do

Open a public URL on a phone or laptop. Discover a game on the homepage or find it by typing a partial or misspelled title. Filter the store, compare sellers for the same edition, add a specific offer, sign in without losing the cart, simulate payment and retrieve the same demo key later from order history. Every screen uses English and EUR.

The PDF requires all seven areas below. Build one complete purchase path early, then deepen search, design and reliability. Defer real payments, seller administration, reviews, wishlists, localization and live marketplace synchronization. Avoid decorative controls that imply unsupported functionality.

## Architecture and decisions

- One GitHub repository. Laravel in the root, React + TypeScript under `resources/js`, Tailwind under `resources/css`, Vite for builds. React Router handles screen URLs. Laravel serves the entry document and JSON REST endpoints. Keep API failures out of the SPA fallback.
- One PHP deployment and one PostgreSQL database. Separate Laravel query classes for each homepage block satisfy the independent content requirement without running multiple servers. Controllers validate inputs, call query classes or actions, and return explicit JSON resources. React handles layout and interactions.
- Use Laravel Sanctum session authentication on the same origin. Use database sessions so restarts preserve carts and sign-ins. Store server prices as integer euro cents. Format using English EUR conventions at the display boundary.
- Selected hosting — [Render Free](https://render.com/docs/free) for the Docker web service and PostgreSQL 17 in Frankfurt. Serve Laravel and Vite assets on one origin. Set the public launch date close to review because the database expires 30 days after creation. Record its expiry at deployment.
- Use GitHub Actions for checks. Commit lockfiles, migrations, seeders, test fixtures and a secret-free .env.example. Keep credentials, private correspondence, CV and raw transcript out of public Git history.

## Build sequence and acceptance checks

### 1. Establish a reproducible baseline

- Check Git, Node and npm versions. Initial PATH check found Node 24 and npm, but no PHP, Composer, PostgreSQL CLI, Docker or GitHub CLI. Check alternate installations first. Use native PHP with PostgreSQL support, Composer and local PostgreSQL or a container environment. GitHub CLI is optional.
- Initialize Git, add ignore rules including AI_CONVERSATION.md before staging, scaffold the stack, pin compatible versions and document Windows setup. Configure isolated PostgreSQL test storage and CI. Never point destructive tests at the hosted database.
- Build a minimal React screen that reads a Laravel health endpoint. Verify a production build, direct navigation, database connectivity and a JSON 404. Prepare a Docker build and check free hosting early, before polishing screens.
- Explain the request path from a React component through a route and controller to PostgreSQL and back.

### 2. Record the design reference and build shared components

- Inspect [Eneba](https://www.eneba.com/lt/) in English and EUR where available. Record desktop and mobile references for home, results, product details, cart and accessible account screens. Label any unavailable checkout views as inferred. Use reference captures for comparison privately.
- Measure header heights, content width, grid gaps, purple surface colors, accent colors, font sizes, weights, card ratios and breakpoints. Convert these into shared Tailwind theme values. Use permitted fonts and artwork, track sources and provide local fallbacks.
- Build responsive header, search input, navigation, product card, price, platform/region badges, seller row, buttons, form fields, loading states and footer. Clearly identify the internship demo and simulated purchases. Never request real Eneba credentials or card details.
- Compare screenshots side by side at 390, 768 and 1440 px, and check 320 px for overflow. Verify keyboard focus, readable contrast, touch controls and long titles. Repeat for every completed screen.
- Explain how shared styles and reusable components keep screens consistent.

### 3. Model products, sellers and homepage content

| Data | Main fields and invariants |
| --- | --- |
| products | Unique slug, title, edition, platform, region, description, cover, release date. One row per purchasable variant. |
| sellers, offers | Fictional seller, product, active flag, positive price in cents, optional higher list price. Unique seller per product. |
| homepage_blocks, banners | Block type, heading, order, enabled flag, image, copy and internal destination. |
| users, sessions | Laravel credentials and database-backed session. Session cart stores offer IDs and quantities. |
| orders, order_items | Buyer, unique per-buyer checkout token, request fingerprint, total, status and timestamp. Snapshot seller, product and unit price at purchase. |
| digital_keys | Unique nonredeemable DEMO code, offer and nullable order item. One row per unit, assigned once. Available rows determine stock. |

- Seed a small fixed dataset first, then expand to roughly 48 variants with multiple sellers, discounts, unavailable stock, deliberately similar names and example sales for rankings. Seed safely on repeated deployments without overwriting purchases or replenishing assigned keys. Keep sample sales separate from real demo users.
- Index foreign keys, available keys by offer, order history by buyer/date and searchable titles. Validate constraints and migration rollback on disposable storage.
- Explain the difference between a game, a seller offer and a single digital key. Show why order snapshots survive price changes.

### 4. Deliver browsing, search and seller comparison

| Public endpoint | Behavior |
| --- | --- |
| GET /api/home | Return ordered blocks. Banner reads campaigns, best sellers aggregate completed sales, deals query discounted available offers. |
| GET /api/products | Paginated catalog with q, platform, region, min/max cents, sort and page. Return each product once with its lowest available price. |
| GET /api/products/{slug} | Product details and seller offers ordered by availability, price and stable ID. |

- Render only backend-provided homepage content. Change a banner, disable a block and change sales data in tests to prove React needs no content edits. Hide empty sections gracefully.
- Keep filters in the URL. Include sold-out products in unfiltered browsing with purchase disabled. Apply price filters to the displayed minimum. Validate ranges, allowlist sorting and use stable pagination. Test combined filters, reset, browser Back and empty results.
- Share the catalog query between global suggestions and the store. Rank exact, prefix, substring and PostgreSQL pg_trgm matches in that order. Use literal partial matches for very short queries. Debounce input, cancel stale requests, support keyboard selection and Enter for full results.
- Test a seeded title such as Elden Ring with “elden”, “Eldn Ring”, case differences, punctuation and an unrelated query. Check SQL query counts for per-card lookups and inspect the search query plan before tuning.
- Explain why the selected offer ID must follow the buyer into the cart.

### 5. Connect guest cart and authentication

- GET /api/cart and POST, PATCH, DELETE /api/cart/items with an offer ID in the path for updates/removals. Validate bounded quantities and stock. Recompute totals on the server. Keep the guest cart through refresh and session rotation at sign-in. Clear the session on logout. Cross-device cart sync is out of scope.
- Implement registration, login, logout and GET /api/me. Use Laravel password hashing, validation, throttling, session regeneration, secure cookies and CSRF protection. Return guests to checkout after successful sign-in. Restrict redirects to internal routes.
- Generate demo logins on the server. Test rejection of supplied addresses, invalid inputs, wrong passwords, expired sessions, missing CSRF tokens, cart retention, removal and logout. Enforce authentication at API level for checkout and orders.
- Explain session cookies, CSRF and the difference between authentication and order ownership.

### 6. Complete simulated payment and delivery

1. Show an authenticated order review with seller, quantity and EUR total. Offer clearly labeled simulated success and decline outcomes.
2. POST /api/checkout with a unique retry token and expected cart details. Resolve any prior successful request before reading a cleared cart. Reject reuse with different details.
3. On success, use a PostgreSQL transaction. Lock offers and available keys in stable order, recheck prices and quantities and reject stale carts with a conflict response. Create the order and item snapshots, assign one key per unit and commit together. Clear the cart only after success.
4. On decline or rollback, retain the cart and allocate no keys. Handle a repeated request using the unique buyer/token constraint. Return the original order for a matching retry.
5. GET /api/orders lists only the signed-in buyer’s history. GET /api/orders/{id} returns their purchased keys. Scope by buyer, disable private response caching and keep keys out of logs and public payloads.

Verify success, decline, price change, two buyers racing for the final key, double-click, retry after a lost response, rollback and another user guessing an order ID. Run concurrency tests with independent PostgreSQL connections. Explain transactions and retries using the last-key scenario.

### 7A. Local verification

- Pest covers business rules and HTTP/database integration. Playwright exercises seller selection, guest cart persistence, registration, decline, purchase, guest access denial and key recovery after signing back in. The purchase tests use live application responses. Width checks detect horizontal overflow and do not assess visual fidelity.
- Planned checks after scaffolding — run focused tests first, then `vendor/bin/pint --test`, `php artisan test`, `npm run lint`, `npm run typecheck`, `npm run test:unit`, `npm run build` and `npx playwright test`. Define these scripts in phase 1. Record actual results and failures.

### 7B. Deploy and hand off

- Build assets and install production dependencies in a multi-stage image. Serve Laravel’s public directory on the host port. Configure HTTPS, trusted proxy handling, stable APP_KEY, APP_DEBUG=false, database TLS and session settings via host secrets. Avoid persistent writes to local disk.
- Back up data before schema changes. Run migrations once per release, seed initial content intentionally and verify health. Roll back to the last compatible image if needed. Restore the backup if a migration loses data. Never reset a shared database.
- Test the public URL signed out in a fresh browser, including a cold start, nested page refresh, registration, purchase, key retrieval and persistence after restart. Document any free-tier wake-up delay. Confirm no hosting login is required.
- README should include live links, setup, environment variables, schema, API examples, test commands, demo walkthrough, design decisions, asset credits, tradeoffs and known limits. Include a short interview walkthrough using actual files and tests.

## Submission checklist

- [ ] GitHub project link accessible to reviewers, clean clone verified, no secrets.
- [ ] Public working free-tier URL verified on desktop and mobile.
- [ ] Full chronological Markdown transcript with every user prompt and assistant response, including planning. Append at each handoff, reconcile against chat before submission, and deliver separately from the public repo. Preserve originals privately and flag any sensitive material before sharing.
- [ ] Include full name and English CV. Reply to the registration email with the deliverables addressed to internship@eneba.com. Sending is a separate user decision.

The first three items are explicit evaluation gates. The email and PDF specify seven days from receipt. This plan uses milestones without calendar estimates as requested.
