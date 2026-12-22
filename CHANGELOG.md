# Changelog

All notable changes to `plunkconnect` are documented here.

## [Unreleased]

### Fixed
- Front office: browsing many products within 30 minutes as an identified visitor no longer ends in a 500 „Error during setting a cookie. Combined size of name and value cannot exceed 4096 characters“. The product-view debounce map in the PS cookie (`plunk_vd`) now keeps only the newest `VIEW_DEBOUNCE_MAX` (10) entries. Release 1.15.1.

### Added
- Registration form protection (`FEAT_REGISTRATION_TURNSTILE`, off by default, same Turnstile keys): the widget renders through `displayCustomerAccountForm` on the registration / authentication page only (not in checkout), and `actionFrontControllerInitAfter` verifies the token (action `registration`, fail closed) before the controller reads `submitCreate`. A rejected sign-up creates no customer, so bots no longer trigger welcome emails to other people's addresses. Release 1.15.0.

### Added
- Email links: `pk_e` tokens signed by Plunk at send time (key `HMAC-SHA256(Plunk secret key, "plunkconnect:pk_e")`) are accepted next to the shop-signed ones, so a click in any Plunk email identifies the visitor (survey, coupon reminder, known subscriber). After the `plunk_id` cookie is set the shop redirects (same origin only) to the same URL without `pk_e`, adding `utm_source=plunk&utm_medium=email` when the link had no UTM source, so the address does not reach analytics. Release 1.14.0.
- Subscriptions: a Plunk subscribe webhook or `plunkconnect:subscribers:reconcile --apply` for an address PS has no row for creates an active `ps_emailsubscription` row (`http_referer = plunk`), so imported subscribers are subscribers in PS too. Release 1.14.0.

### Changed
- Subscriptions: a Plunk unsubscribe webhook deletes the guest `ps_emailsubscription` row (as the ps_emailsubscription unsubscribe does) instead of setting `active = 0`, so the guest can sign up again in the PS newsletter block. Soft-deleted customers are ignored. Release 1.14.0.

### Fixed
- Signup forms: `window.PlunkForms.subscribed` is now also true for a visitor who lands from a Plunk email (`utm_source=plunk` or `pk_e`), or whose address (logged in, guest checkout, or the `plunk_id` cookie from an earlier email click) is subscribed in `ps_customer` or `ps_emailsubscription`. Forms with „Hide for subscribers“ no longer ask existing subscribers to sign up (and confirm) again. Release 1.12.3.

### Fixed
- Front office: a logged-in customer with products in the cart no longer gets "If no employee is assigned in the context, cart ID must be provided" on every page. `FrontController::init()` saves the cart (actionCartSave / actionObjectCartUpdateAfter) before it puts the cart into the context; `TrackingService::cartUpdated()` now calls `PriceContext::forCart()` before `Cart::getProducts()`. Release 1.12.2.

### Fixed
- Coupons: a repeated request (same email + rule + cart + `executionId`, e.g. a returning subscriber re-entering the welcome flow) no longer returns an expired or retired code. An unused spent code is replaced by a new one; a code already redeemed in an order is not reissued and the endpoint answers `409 already_redeemed`. Release 1.12.1.

### Added
- Blocked address patterns (`BLOCKED_EMAIL_PATTERNS`, settings „Block address patterns“): whole-address patterns with `*` (any characters) and `#` (digits) are rejected by the same registration / guest checkout / identity / newsletter guard. Defaults block the `mail1234567@protonmail.com` (also `protonmail.ch`, `proton.me`, `pm.me`) bot sign-ups; „Never block“ domains do not override patterns. Release 1.12.0.

### Fixed
- Outbox worker claims contact and event rows before `catalog.*` rows, so a catalog burst (mass price change, full sync) no longer delays subscriptions, carts and orders behind tens of thousands of product patches. Release 1.11.2.

### Fixed
- PrestaShop 9: console commands (outbox worker, catalog sync, new-products) no longer die with "If no employee is assigned in the context, cart ID must be provided" – `PriceContext::ensure()` puts an empty cart into the CLI context before `Product::getPriceStatic()`. Release 1.11.1.

### Added
- Disposable email domains are rejected (`FEAT_BLOCK_DISPOSABLE`, on by default): registration, guest checkout, identity and `ps_emailsubscription` requests whose email domain (or a parent domain) is on the bundled [disposable-email-domains](https://github.com/disposable-email-domains/disposable-email-domains) list lose their submit flag and show a localized error. Settings add extra blocked and never-blocked domains; regular privacy providers (Proton Mail, Tuta) are not on the list. `plunkconnect:email-domains:update` refreshes `data/disposable_domains.txt`. Release 1.11.0.

### Added
- `plunkconnect:newsletter:new-products`: optional `segmentId` in `PLUNKCONNECT_NEWPROD` sends the campaign only to that Plunk segment (default: all subscribed). Release 1.10.2.

### Fixed
- `plunkconnect:newsletter:new-products`: product images use https (the CLI context built `http://` image links). Release 1.10.1.

### Added
- `plunkconnect:winback`: daily, tracks `customer.winback` for subscribed customers whose last valid order is `--days` (90) old; `--window` grace, `--backlog=N` one-time catch-up (newest first), `--exclude-file` to skip addresses. Table `plunk_winback` keeps one row per (email, last order). Release 1.10.0.
- `plunkconnect:newsletter:new-products`: sends a Plunk campaign (subscribed contacts) with the newest products (one per category first) when at least `minProducts` appeared since the last send, at most every `intervalDays`; settings in `PLUNKCONNECT_NEWPROD`.

### Added
- Coupon rules: `excludeManufacturers` (manufacturer ids). The issued code is restricted to all other manufacturers (and products without one) with `reduction_product = -2`, so excluded brands (e.g. a supplier allowing at most 5 %) get no reduction. Percent rules only; sale items are always excluded with it (PrestaShop's selected-products percentage uses the pre-sale price). Release 1.9.0.

### Added
- Newsletter form protection (`FEAT_NEWSLETTER_TURNSTILE`, off by default): `ps_emailsubscription` subscribe requests need a valid Turnstile token (action `newsletter`, same site key/secret as the contact form) and at most 3 sign-ups per IP per hour; the widget renders through `displayNewsletterRegistration`. Unsubscribe requests are not checked. `upgrade-1.8.0` registers the hook; the release is 1.8.0.

### Fixed
- `plunk_outbox.endpoint` was `VARCHAR(16)`, so `contacts_ifexists` was stored as `contacts_ifexist` and every `plunkconnect:orders:backfill` row went dead (`unknown endpoint`). `upgrade-1.7.1` widens it to 32 and requeues those dead rows; the release is 1.7.1.

### Added
- `plunkconnect:subscribers:reconcile --apply [--ps-only=report|unsubscribe]`: one-time sync where PrestaShop follows Plunk. PS flags of emails Plunk knows are set to Plunk's `subscribed`; `--ps-only=unsubscribe` also unchecks PS subscribers Plunk does not know. PS subscribers unknown to Plunk are skipped when the Plunk list hit the page cap. Without `--apply` the command still only reports.

## [1.7.0] - 2026-11-19

### Added
- Coupon rule `group`: rules sharing a group form a series (e.g. 10% -> 15% -> 20%). Issuing a coupon deactivates the customer's earlier unused coupons of that group and removes them from open carts, so only the newest one is usable.

### Fixed
- A redeemed or deactivated coupon is no longer handed out again for the same rule (live-coupon reuse now requires an active cart rule with quantity left).

### Upgrade
- `upgrade-1.7.0`: adds `plunk_coupon.rule_group` and index `email_group`.

## [1.6.0] - 2026-11-16

### Added
- Anonymous product views (the last 20, buffered in the PS cookie) are now also flushed after a signup through a Plunk form, not only after PS login, registration or newsletter signup. The Plunk embed dispatches `plunk:form-submitted`; for an anonymous visitor with buffered views `displayHeader` adds a listener that posts the email to the new `identify` front controller. It requires consent, `FEAT_VIEWS` and a session nonce that expires after 48 h and works once (cleared from the cookie and recorded as the outbox `dedupe_key`, so a replayed cookie is rejected). It sends one `product.viewed` with `recentlyViewed`. The typed email is not verified, so the browser is not identified for later tracking.
- `upgrade-1.6.0`: version bump only.

## [1.5.0] - 2026-11-15

### Added
- Contact form protection for the `contactform` module (`FEAT_CONTACT_TURNSTILE`, off by default). The Turnstile widget renders through `displayGDPRConsent`, only inside the contact form. `actionFrontControllerInitAfter` checks the token with Siteverify before contactform handles the POST: `success`, action `contact_form` and hostname against `TURNSTILE_HOSTNAMES` (empty = the shop's own domains). If Siteverify cannot be reached, the message is rejected (fail closed). It also limits each IP to 3 messages per 10 min and each email to 5 per day, per shop. A rejected submission is not stored or mailed; the visitor sees a localized error and keeps the typed text.
- Site key, write-only secret and hostnames are stored per shop, so each shop or client uses its own widget.
- `upgrade-1.5.0`: registers both hooks.

## [1.4.1] - 2026-11-15

### Fixed
- `order.placed` and `order.<status>` events were never queued: the coupon lookup in `OrderMapper::map()` added `LIMIT 1` to a `Db::getValue()` query, which appends its own `LIMIT 1`, so MariaDB rejected the SQL and the hook swallowed the error. The same fix applies to the coupon reuse lookup in `CouponService`.
- `OrderMapper::map()` no longer fails when the context has no currency (payment webhooks, CLI); it falls back to 2 decimals.
- Errors in order hooks are now written to the PrestaShop log (Advanced Parameters → Logs) instead of being dropped silently.

## [1.4.0] - 2026-11-15

### Added
- Plunk signup forms: with `FEAT_FORMS` on (off by default), `displayHeader` prints `window.PlunkForms` (`key`, `locale`, `subscribed`, `customer`) and the Plunk `forms/embed.js` script. Forms and their display rules are managed in Plunk.
- `upgrade-1.4.0`: registers `displayHeader`.

## [1.3.0] - 2026-11-14

### Changed
- Catalog ids (Plunk `externalId`, event `productId`/`recentlyViewed`, recommendations, `/products`) are now the SKU: the sellable unit's `reference` when filled and unique across all sellable units (case/space-insensitive), otherwise `PS-<id_product>[-<id_product_attribute>]`. Parents of combinations always use `PS-<id_product>`. The same SKU-based id lets a shop move to another platform without remapping Plunk data.
- `/products` and `/recommendations` accept catalog ids (old numeric ids still resolve).

### Added
- `ps_plunk_catalog_id` stores the id last sent per unit; when a reference is fixed the next upsert deletes the old Plunk row (`catalog.delete`) and creates the new one.
- `upgrade-1.3.0`: creates the table. Delete old-format ids from Plunk and run `plunkconnect:catalog:sync --full` after upgrading.

## [1.2.0] - 2026-11-15

### Fixed (production, baltijoszvynas.lt)

- Webhook returned 500: `Db::getValue('SHOW TABLES LIKE …')` appends `LIMIT 1` and MariaDB answers 1064. All four sites now use `executeS()` (subscription apply/guests, back-in-stock table check, reconcile command) with a regression test.
- Double opt-in repeated signup no longer unsubscribes existing subscribers: the outbox worker looks the contact up in Plunk (`GET /contacts?search=`) before a `newsletter.signup_requested` and drops `subscribed:false` when the contact is already subscribed (protects the Newsman import).
- `applyWebhook` now returns `matched` (SELECT COUNT) alongside affected rows so an unchanged value doesn't look like a missing contact.


- BO fatal `Class "PlunkConnect\Command\ProcessOutboxCommand" cannot be found`: the Symfony container compiles module commands before the module autoloader loads, so `config/services.yml` now ships as `services.yml.dist` and is materialised by `install()`/`upgrade` only when `vendor/autoload.php` exists. Release zips must be built with `composer install --no-dev -o`.
- Outbox rows waited ~1 h: `next_attempt_at`/`date_upd`/`date_exp`/`date_add` are written with PHP time (Europe/Vilnius) but compared against MySQL `NOW()` (Europe/Berlin). All comparisons now use PHP `date()`; regression test `testNoNowInSqlSources` guards the rule.
- `available` was `true` for out-of-stock products when `out_of_stock = 2`: mode 2 means "shop default", it now correctly resolves `PS_ORDER_OUT_OF_STOCK`.
- All catalog images dropped (`imageUrl: null`): CLI `getImageLink()` returns `http://`/`//host` URLs; they are now normalised to `https://` when `PS_SSL_ENABLED` (`CatalogMapper::httpsUrl`).
- `categories` included the Home category: `PS_ROOT_CATEGORY` and `PS_HOME_CATEGORY` are now excluded.
- `categoryPath` in product events carried "Šakninis"/"Pagrindinis": the same Root/Home exclusion is applied.
- Event `recentlyViewed` now carries Plunk id strings (`"<id>"` / `"<id>-<attr>"`) instead of ints; `product.viewed` and the anonymous-view buffer now record the selected combination (`id_product_attribute`) so `productId` is `"<id>-<attr>"`, matching the catalog ids.

### Added
- Catalog sync to Plunk (`/catalog/products`, spec 5.4): `CatalogMapper` builds full product documents (canonical string ids `<id_product>` / `<id_product>-<id_product_attribute>`, `parentId`, sku, name, sanitized description <=1000 chars, HTTPS url with `#/<attr>` anchor, cover + up to 5 images, price/salePrice VAT-incl., `available`, `quantity`, brand, LT categories, `translations` for lv/pl/et/en skipping id_lang 5 and never sending `ru`).
- Outbox endpoints `catalog.upsert` (PUT batches <=500 items incl. combinations), `catalog.patch` (dedupe per id, 60 s coalescing, grouped PATCH <=1000, `notFound` ids re-queued as upserts) and `catalog.delete` (POST ids <=1000).
- Hooks: product add/update/delete, combination add/update/delete, specific-price add/update/delete, `actionUpdateQuantity`/`StockAvailable` -> patch; delete ids collected in `actionObjectProductDeleteBefore` so combination ids survive the product row.
- `plunkconnect:catalog:sync` command (`--full`, `--from=<id>`, incremental via `date_upd` + `specific_price` activation/expiry windows); cron integration: incremental every ~15 min, full sync nightly 03:00-05:00 max once per 20 h.
- Admin: `FEAT_CATALOG_SYNC` toggle, "Full sync now" button (queues outbox rows only) and last-sync diagnostics.
- `productId` string field (`<id>`/`<id>-<attr>`) on product payloads used by events, feeds and recommendations.

## [1.0.0] - 2026-11-12

### Added
- Module skeleton compatible with PrestaShop 8.1 - 9.x (PHP >= 8.1), multistore-aware configuration.
- Outbox table (`PREFIX_plunk_outbox`) with dedupe collapse, exponential retry (1m/5m/15m/1h/6h, dead after 8 attempts), locked worker claiming and 7-day sent-row cleanup.
- Outbox worker: `php bin/console plunkconnect:outbox:process`, cron front controller and `actionCronJob` hook.
- Newsletter sync PS -> Plunk: `newsletter.signup_requested` (double opt-in) / `newsletter.subscribed` / `newsletter.unsubscribed` via `ps_emailsubscription`, registration, account-update and checkout hooks.
- Plunk -> PS webhook (`/module/plunkconnect/webhook`) with `X-Plunk-Timestamp` + `X-Plunk-Signature` HMAC (300 s window) or static Bearer fallback; updates `ps_customer.newsletter` and `ps_emailsubscription.active` idempotently.
- Console commands `plunkconnect:subscribers:backfill` (`--since`, `--dry-run`) and `plunkconnect:subscribers:reconcile` (report-only).
- Behavioural events: `customer.registered`, `product.viewed` (30-min debounce), `category.viewed`, `cart.updated` (outbox collapse), `order.placed` + `order.{paid,shipped,delivered,cancelled,refunded}` via order-state mapping, `product.back_in_stock` (ps_emailalerts).
- Visitor identification: logged-in customer, guest-checkout email, `?pk_e=` email-link token -> `plunk_id` cookie (HMAC, 365 d, HttpOnly/Secure/SameSite=Lax). Anonymous views buffered and flushed as one event.
- Marketing-consent cookie gate for view tracking.
- Signed cart-restore links (`/module/plunkconnect/restorecart`, 30 d, cart secure_key HMAC).
- Catalog feed: `GET /module/plunkconnect/feed/{products,categories}` (cursor pagination, `updated_since`), `GET /module/plunkconnect/products` (live price/stock, max 50 ids), `GET /module/plunkconnect/recommendations` (accessories + category best sellers, in-stock only).
- Coupon endpoint `POST /module/plunkconnect/coupon` (HMAC) creating single-use CartRules; code persisted on the contact as `lastCouponCode`/`lastCouponValidUntil`.
- GDPR: `actionDeleteGDPRCustomer` queues contact lookup+delete; `actionExportGDPRData` reports exported fields.
- Admin configuration: API keys (masked), token regeneration, locale map (never `ru`), order-state map, feature toggles, outbox status panel with last errors, process-now and retry-dead actions.
- PHPUnit tests (HMAC, email masking, outbox retry/uuid, locale allow-list), phpstan + php-cs-fixer configs.
