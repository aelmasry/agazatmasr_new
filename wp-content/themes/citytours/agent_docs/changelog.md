# CityTours Theme — Changelog

Format: one block per task. Nothing is recorded until the change is applied and verified.
Append-only. Newest entries at the bottom.

Fields:
- **Task** — ID from `plan.md`
- **Date** — YYYY-MM-DD
- **Files** — every file created/modified/deleted
- **Change** — what changed and why (security/behaviour impact)
- **Dependents checked** — files reviewed per `dependency_map.md` §6
- **Verification** — `php -l` result, greps run, manual tests
- **Rollback** — how to revert
- **Status** — applied / reverted / superseded

---

## Phase 1 — Discovery & documentation

**Date:** 2026-10-22
**Type:** documentation only — **no theme code modified**
**Created:**
- `agent_docs/architecture.md`
- `agent_docs/dependency_map.md`
- `agent_docs/plan.md`
- `agent_docs/changelog.md` (this file)

**Analysis performed:**
- Full inventory of ~240 custom PHP files (vendor bundles excluded).
- Read/analysed bootstrap, core helpers, CPTs/metaboxes, db schema, booking engine, payment gateway, admin panels, templates, assets, WooCommerce integration.
- Full `require`/`include` graph captured; AJAX action/handler map captured; hook map captured.
- `php -l` (PHP 8.4) across custom PHP: 1 parse error (`woocommerce/emails/plain/email-order-details.php:59`).
- Confirmed SQLi, IDOR/payment, price tampering, mail/captcha, update-suppression, SSL-verification and PHP 8 incompatibility findings (see `plan.md`).

**Verification:** documentation reviewed against source. No lint run needed (no code touched).
**Status:** awaiting approval of `plan.md` + `dependency_map.md`.

---

## Phase 1 — Revision 2 (environment changed by user)

**Date:** 2026-10-22
**Type:** documentation + read-only probes — **no theme code, plugin code, or DB rows modified**

**Environment verified:**
- Theme `citytours` is now active (`template` = `stylesheet` = `citytours`).
- `ct-booking` 1.2 is active and is the **owner of hotel/room_type/tour/faq + district/hotel_facility/tour_type/tour_facility/faq_cat**; the theme only registers `visa`, `visa-category`, `state`.
- WordPress 7.1, locale `ar`, WooCommerce inactive, `WP_DEBUG=false`.
- All 10 `wp_ct_*` tables exist (MyISAM, utf8mb3) and contain **0 rows**; no hotel/tour/visa/room content exists.
- `*_cart_page` / `*_checkout_page` / `*_thankyou_page` / `login_page` options are unset.
- `ct_hourly_cron` is scheduled.

**Read-only probes (no data written):**
1. `SHOW CREATE TABLE` for every `wp_ct_*` table → schema captured in `architecture.md §5`.
2. `$wpdb->insert()` against a temporary `CREATE TABLE wp_ct_order_probe LIKE wp_ct_order`, using the exact payload produced by `ct_order_default_order_data()` → returned `Unknown column 'payment_method' in 'field list'`; probe table dropped immediately. **Conclusion: every hotel/tour booking creation fails on this schema.**
3. Source tracing of the checkout JS → confirmed the "second payment" branch is a **credit-card retry** path (nonce check bypassed, order ID taken from POST, undefined `$booking_no`/`$pin_code`).
4. Grep of `wp_ajax` registrations → cart/checkout/woo-cart **do** have nonces; search/suggest/reviews/wishlist/admin/retry do not.
5. HTTP smoke test of `/`, `/hotel/`, `/?post_type=hotel`, `/login/`, `/contact-us/` → all HTTP 200, no fatals.

**Documentation updated:**
- `architecture.md` — rewritten with verified environment, plugin contract, real schema, verified AJAX table, defect list.
- `dependency_map.md` — added §0 plugin contract, corrected CPT ownership/hooks, updated price chain and impact matrix, vendor/plugin boundary.
- `plan.md` — revision 2: added P0-0 (baseline), P0-11 (booking persistence), P0-12 (prerequisites), P1-8 (plugin guard); recorded decisions D1–D6; reordered execution.
- `changelog.md` — this entry.

**Status:** awaiting approval of plan revision 2 + answers to Q1–Q4.

---

## Phase 2 — P0-0 baseline + P0-12 demo content + booking runtime tests

**Date:** 2026-10-23
**Type:** baseline, demo data, read-only probes — **no theme or plugin PHP modified**

**P0-0 — Baseline**
- Full theme copy (62 MB, vendor included) to `C:\Users\mohan\AppData\Local\Temp\opencode\ct_backup_20261023_044856`.
- `SHOW CREATE TABLE` + row counts for all 10 `wp_ct_*` tables written to `agent_docs/schema_baseline.sql`.
- New artifact `agent_docs/verification.md` (test matrix, demo manifest, cleanup list, re-test procedure).

**P0-12 — Demo content (authorised, test-only)**
- Terms 13–19 (district tree, tour_type, hotel_facility, tour_facility).
- Hotel 181, room types 182/183, 2 vacancy rows (−1 … +120 days), tour 184 + schedule.
- Pages 185–191 and `citytours` option mapping for hotel/tour cart, checkout, confirmation, wishlist.
- Seeder kept outside the webroot: `...\Temp\opencode\ct_seed_demo.php` (idempotent).

**Runtime tests (all with real theme handlers, valid nonces, session cart)**
- Hotel pricing AJAX → `Unknown column 'price_per_child2'` → “room just taken”.
- Hotel archive search → temp table creation fails on `vacancies.active` → 0 results.
- Hotel + tour booking submit → `Unknown column 'payment_method'` → `wp_ct_order` remains 0 rows.
- `get_districts_byparent` / `filterByCountryId` → `Unknown column 't.term_order'`.
- `ct_airports_search` → `wp_airports` table absent.
- Tour search works (count 1) after `_tour_start_date`/`_tour_end_date` are set and `_tour_available_days` is removed.

**Conclusion:** P0-11 scope expanded from “insert mismatch” to full **schema reconciliation**. Two approaches documented in `plan.md` (extend schema vs trim code).

**Verification:** `agent_docs/verification.md §4`; no DB rows were written to order/booking tables.
**Rollback:** delete posts 181–191 + terms 13–19 + vacancy/schedule rows and unset the 7 option keys (`verification.md §2`).
**Status:** applied (baseline + demo). Awaiting approval to start **P0-11**.

---

## Phase 2 — P0-11 schema reconciliation (COMPLETE)

**Date:** 2026-10-23
**Approved approach:** user instruction **D11** — *if something is already in use, do not delete it; modify/fix it; commented code is fixed but remains commented*. Therefore the schema was extended instead of trimming the order/tour payload.

**Files modified**
- `functions.php` — `CT_DB_VERSION` 1.1 → **1.2**; new `CT_AIRPORTS_TABLE` constant.
- `inc/functions/db.php` — vacancies: `price_per_child` type corrected `decimal(16,2)` → `text` (admin stores JSON age ranges), added `price_per_child2 text`, `active tinyint(1) NOT NULL DEFAULT 1`, `promotion tinyint(1) NOT NULL DEFAULT 0`; order: added `payment_method varchar(50)`, `location varchar(255)`, `location_desc text`, `paid tinyint(1) NOT NULL DEFAULT 0`, `operator_id bigint(20) unsigned`; tour bookings: added `details text`; new `wp_airports` table; `ct_create_extra_tables()` also hooked on `init` (version-gated, no-op after 1.2).
- `inc/frontend/main.php` — removed `'id' => ''` from the new-order payload; added `ct_order_insert_formats()`.
- `inc/frontend/hotel/ajax.php` — order insert uses formats + result check + `error_log`; room/service line inserts use formats, check results, and roll back header/lines on failure so the cart can be retried; cart is cleared only after all lines succeed.
- `inc/frontend/tour/ajax.php` — same order/line handling; added `location` + `location_desc` to `$post_fields` (tour checkout already collected them, handler dropped them); kept `details` (now persisted).
- `inc/functions/functions.php` — `ORDER BY t.term_order` → `t.name` in `get_districts_byparent` and `filterByCountryId`; `ct_airports_search()` guards a missing table, initialises `$results = array()`, uses `$wpdb->prepare()` + `LIKE` (fixes `ANSI_QUOTES` error and the SQLi sink).
- `inc/shortcode/search-container/home_tours_search_form.php`, `templates/home_tours_search_form.php` — `'orderby' => 'term_order'` → `'name'`.
- `agent_docs/plan.md`, `agent_docs/verification.md`, `agent_docs/changelog.md` — updated.
- `agent_docs/schema_after_p011.sql` — new post-migration `SHOW CREATE TABLE` snapshot for production diffing.

**Dependents checked:** both checkout templates, both order admin panels, `CT_Hotel_Order`, `inc/lib/payment/main.php`, hotel/tour search + pricing functions, district/city AJAX, airport AJAX registration, `schema_baseline.sql`, `ct-booking` contract (no plugin edits).

**Verification (PHP 8.3.14 + 8.4.0)**
- `php -l` clean on all 8 touched files.
- `ct_db_version = 1.2`; all expected columns present; `wp_airports` created.
- Hotel search count = 1; price = 1000; `get_districts_byparent(13)` returns data.
- Real handlers: hotel order id 1 + 1 booking line (1000.00); tour order id 2 + 1 booking line (600.00), `details` JSON present; `payment_method`/`location`/`location_desc` saved on both.
- Admin operator `LEFT JOIN` succeeds; no DB errors.
- Full results in `verification.md §5`.

**Behaviour impact:** bookings now persist (previously zero orders were ever created); child-age JSON is no longer truncated by a decimal column; checkout pickup location for tours is no longer lost; district/city/tour-type dropdowns no longer throw; airport autocomplete returns an empty list instead of a DB error; failed line inserts no longer leave orphan orders or destroy the cart.

**Rollback:** restore theme from `C:\Users\mohan\AppData\Local\Temp\opencode\ct_backup_20261023_044856` and restore the `wp_ct_*` schema from `agent_docs/schema_baseline.sql` (or set `ct_db_version` back to 1.1 and drop the added columns/table). No rows were deleted.

**Status:** applied. **STOP for review** before P0-1.

---

## Phase 2 — P0-1 SQL injection elimination (COMPLETE)

**Date:** 2026-10-23
**Type:** security hardening — SQL input handling only; no feature/behaviour changes intended.
**Approved approach:** `$wpdb->prepare()` with explicit types everywhere user/request data reaches SQL; `absint()` for IDs; `esc_like()` + bound `%s` for `LIKE`; integer-built `IN ()` lists; `extract($args)` removed from the search functions.

**Files modified**
- `inc/frontend/hotel/functions.php`
  - `ct_hotel_ajax_search()`: `search` → `sanitize_text_field` + `esc_like` + prepared `LIKE`; district/country → integer list (previously raw `stripslashes($_POST['search'])` and unquoted `IN`).
  - `ct_hotel_get_available_rooms()`: hotel ID → `absint`; room-meta lookup and daily availability query prepared (`%d`/`%s`).
  - `ct_hotel_calc_room_price()`, `ct_hotel_calc_price_per_room()`, `ct_hotel_average_price()`: IDs/rooms clamped and cast; `rooms` ≥ 1 before division; all three vacancy/pricing queries prepared, including the optional `booking_no`/`pin_code` exclusion.
  - `ct_hotel_get_search_result()` / `ct_hotel_get_search_result_count()`: `extract($args)` removed; each key read explicitly and normalised (`sanitize_key`, `ct_strtotime` date validation, `absint`); keyword `LIKE` prepared.
  - `ct_hotel_get_special_hotels('popular')`: fixed wrong `t1` alias, stray `)`, and unquoted district; now prepared with bound date/district/limit.
- `inc/frontend/tour/functions.php`
  - `ct_tour_check_availability()`: tour ID cast; tour/date lookup prepared.
  - `ct_tour_get_search_result()` / `ct_tour_get_search_result_count()`: `extract($args)` removed; keyword `LIKE` prepared; dates normalised without `esc_sql`; adults/kids/filter arrays cast to integers.
  - `ct_tour_get_special_tours('popular')`: fixed alias/stray `)`, cast tour type, prepared date/type/limit.
- `inc/functions/functions.php`
  - `get_districts_byparent()`, `filterByCountryId()`: parent ID `absint` + prepared.
  - `get_tour_type_cities()`, `get_visa_cities()`: parent `absint`; fixed undefined `$tour_type` in the visa cache domain.
  - `ct_airports_search()`: `term` is `sanitize_text_field` (no `esc_sql`); existing prepared `LIKE` kept.
  - `ct_get_reviews()` / `ct_get_review_count()`: IDs/count/offset prepared; page size floored at 1.
  - `ct_get_add_services_by_postid()`: IDs cast and prepared.
- `inc/functions/currency.php`: `ct_get_currency_symbol()` prepared.
- `archive-hotel.php`: city dropdown builds an integer `country` list and uses generated `%d` placeholders.
- `page.php`: hotel/tour booking title lookup prepared; null-safe title; `uid` sanitised before session access.
- `inc/frontend/hotel/class.order.php`: `get_order_id()` and all order/booking/service lookups prepared (`booking_no`, `pin_code`, order ID).
- `inc/woocommerce/woocommerce.php`: WC `other` order lookup prepared.
- `single-hotel.php`: room-type ID list cast and prepared.
- `templates/hotel/cart.php`: vacancy lookup prepared with cast IDs/validated dates.
- `woocommerce/emails/email-order-details.php`, `woocommerce/emails/plain/email-order-details.php`: order-number lookup prepared; **fixed the pre-existing parse error** at plain template line 59 (`echo ' --- ' . …`).
- `agent_docs/plan.md`, `agent_docs/dependency_map.md`, `agent_docs/verification.md`, `agent_docs/changelog.md` — updated.

**Not changed (deliberate)**
- `inc/admin/**` SQL sinks → **P0-8**.
- `css/archive-hotel.php` (orphan duplicate, guarded by `ABSPATH`; direct request returns an empty response) → deletion candidate; untouched, fix/delete under the orphan task once approved.
- `inc/widgets/blog_search.php` / `tour_list.php` `extract($args)` → not SQL-related; left as-is.
- No plugin, vendor, or data deletions.

**Dependents checked:** hotel/tour archive + search templates, `single-hotel.php`, `templates/hotel/cart.php`, both checkout/thankyou flows, `CT_Hotel_Order` consumers (`invoice.php`, admin order panels, e-mails), district/city/tour-type/visa/airport dropdowns in both search forms + shortcode container, WooCommerce bridge + e-mail overrides. All callers still pass the same argument keys; only the value types are enforced inside.

**Verification (PHP 8.3.14 + 8.4.0)**
- All in-scope PHP files (vendor excluded) lint clean on both versions.
- `ct_p01_probe.php`: every patched sink returns PASS with empty `$wpdb->last_error` for `' OR 1=1 -- `, `1) OR 1=1 -- `, `1 OR 1=1`, `price; DROP TABLE wp_posts`, and injected dates/terms.
- Regression: hotel search count = 1; tour search count = 1 (keyword miss = 0); hotel price = 1000; per-room = 1000; average = 500.00; popular hotel/tour retrieval = 1 with/without district/type.
- Real handlers: hotel order 3 + line, tour order 4 + line, no DB errors.
- Full log in `verification.md §5b`.

**Behaviour impact:** no expected front-end change. Negative/invalid IDs now resolve to `0` (no match) instead of reaching SQL; non-numeric term filters are dropped; `rooms = 0` is treated as 1 instead of dividing by zero. Search results/pagination unchanged for valid input.

**Rollback:** restore the files above from `C:\Users\mohan\AppData\Local\Temp\opencode\ct_backup_20261023_044856` (individual files; no schema/data change in this task). The parse-error fix is part of the plain e-mail template restore.

**Status:** applied. **STOP for review** before P0-2.

---

## Phase 2 - P0-2 Nonce / capability / CSRF layer (COMPLETE)

**Date:** 2026-10-23
**Type:** security hardening - AJAX authentication/authorization only; no intended feature change.
**Approved approach:** one theme nonce action (`ct_ajax`) emitted on the global front-end script and on the four theme admin script handles; a central jQuery `ajaxSend` hook injects `nonce` only when a request does not already have one; handlers verify nonce (and capability for admin actions).

**Files modified**
- `inc/functions/template-functions.php`
  - Added `ct_add_ajax_nonce_to_script($handle)`: `wp_localize_script($handle, 'ct_ajax_nonce', wp_create_nonce('ct_ajax'))` + inline `ajaxSend` hook. The hook targets `admin-ajax.php` only, handles object/string/GET data, and never overwrites an existing `nonce`.
  - Attached it to `ct_theme_script` next to the existing `ajaxurl`/`is_rtl` localizations.
- `inc/frontend/hotel/functions.php`
  - `ct_hotel_ajax_search()`, `ct_hotel_calc_price_per_room_ajax()`, `ct_get_hotel_list()`: `check_ajax_referer('ct_ajax', 'nonce')`.
- `inc/frontend/tour/functions.php`
  - `ct_get_tour_list()`: `check_ajax_referer('ct_ajax', 'nonce')`.
- `inc/functions/functions.php`
  - `ct_ajax_get_more_reviews()`, `get_districts_byparent()`, `filterByCountryId()`, `get_tour_type_cities()`, `ct_airports_search()`, `get_visa_cities()`: `check_ajax_referer('ct_ajax', 'nonce')`.
- `inc/frontend/main.php`
  - `ct_ajax_add_to_wishlist()`: full `wp_verify_nonce($_POST['nonce'], 'ct_ajax')` with JSON error; login check retained.
- `inc/woocommerce/woocommerce.php`
  - `ct_product_quickview()`: `check_ajax_referer('ct_ajax', 'nonce')`; `pid` cast with `absint` and guarded against missing post/product.
- `inc/admin/hotel/main.php`
  - `ct_ajax_hotel_order_postid_change()`, `ct_ajax_hotel_get_room_hotel_id()`: nonce + `current_user_can('edit_posts')`; IDs cast with `absint`.
- `inc/frontend/hotel/ajax.php`
  - `ct_ajax_hotel_get_hotel_room_list()`: nonce + `edit_posts`; `hotel_id` cast with `absint`.
- `inc/admin/hotel/reviews-admin-panel.php`
  - `ct_ajax_get_review_rating_fields()`: nonce + `edit_posts`; `post_id` cast with `absint`.
  - Inline rating-fields AJAX request now sends `nonce`.
- `inc/lib/multiple_sidebars.php`
  - `add_sidebar()` / `remove_sidebar()`: nonce + `manage_options`; `sidebar_name` sanitized, `row_number` cast with `absint`, names escaped with `esc_js` in returned JS.
  - `sack` requests now send `nonce`.
- `inc/functions/metaboxes.php`, `inc/admin/hotel/vacancies-admin-panel.php`, `inc/admin/hotel/orders-admin-panel.php`, `inc/admin/tour/orders-admin-panel.php`
  - `ct_add_ajax_nonce_to_script()` attached to `ct_admin_hotel_admin_js`, `ct_admin_vacancy_script`, `ct_admin_hotel_script`, `ct_admin_tour_script`.
- `agent_docs/plan.md`, `agent_docs/dependency_map.md`, `agent_docs/verification.md`, `agent_docs/architecture.md`, `agent_docs/changelog.md` - updated.

**Not changed (deliberate)**
- Existing nonce checks in `ct_hotel_update_cart`, `ct_tour_update_cart`, `ct_*_submit_booking` (new-order branch), `ct_add_*_to_woo_cart`, `ct_ajax_mini_cart`, and `ct_ajax_submit_review` (`post-{id}`) were kept.
- CC-retry branch (missing nonce/ownership) remains **P0-3**.
- `nopriv` registrations retained where guests legitimately need the endpoint (search, cart, checkout, public reviews, wishlist login prompt). Admin handlers remain `wp_ajax_` only.
- No vendor, plugin, minified JS, or data changes.

**Verification (PHP 8.3.14 + 8.4.0)**
- All modified PHP files lint clean on both versions.
- `ct_p02_probe.php`: every admin handler -> 403 with missing nonce; admin + valid nonce -> normal output; anonymous + valid nonce -> 403 (capability); sidebar handlers -> 403 with missing nonce.
- `ct_p02_admin_probe.php`: `ct_ajax_nonce` data + `ajaxSend` inline present on all four admin handles.
- HTTP `admin-ajax.php`: missing nonce -> 403 for `get_districts_byparent`, `ct_hotel_ajax_search`, `get_more_reviews`, `ct_hotel_calc_price_per_room_ajax`; valid nonce -> 200 for those plus `ct_get_hotel_list`, `ct_get_tour_list`, `get_tour_type_cities`, `get_visa_cities`, `airports_search`, `filterByCountryId`.
- Front-end HTTP smoke: `/`, `/hotel/`, `/tour/`, `?page_id=185`, `?p=181`, `?p=184` -> 200, no fatals, `ct_ajax_nonce` emitted on every page.
- Full log in `verification.md §5c`.

**Behaviour impact:** normal theme AJAX still works because the nonce is injected centrally; endpoint-specific nonces are untouched. Direct calls without a valid nonce now receive 403 (or the JSON nonce error for wishlist). Admin AJAX now additionally requires the matching capability.

**Rollback:** restore the files above from `C:\Users\mohan\AppData\Local\Temp\opencode\ct_backup_20261023_044856` (individual files; no schema/data change in this task).

**Status:** applied. **STOP for review** before P0-3.

---

## Phase 2 - P0-3 Credit-card retry hardening (IDOR) (DONE - code; manual gateway QA pending)

**Date:** 2026-10-23
**Type:** security hardening - remove IDOR/CSRF on retry charge path; no schema change.
**Approach:** require checkout nonce on retry, use `booking_no` + `pin_code` (via `CT_Hotel_Order`) to load the order, verify status/deposit/type/ownership, ignore posted order id on failure, fix undefined booking/pin in responses, keep feature.

**Files modified**
- `templates/hotel/checkout.php`, `templates/tour/checkout.php`
  - Added hidden `booking_no` / `pin_code` fields.
  - On failed CC response store `booking_no`/`pin_code` (from `response.result` or top-level) so retry uses credentials.
- `inc/frontend/hotel/ajax.php`, `inc/frontend/tour/ajax.php`
  - Retry branch now requires `payment_info=cc` + (`order_id` or `booking_no`/`pin_code`), verifies `checkout` nonce first, loads order via `CT_Hotel_Order(booking_no,pin_code)`, cross-checks `order_id` if present, enforces `post_type`, `status` in `pending`/`new`, `deposit_paid != 1`, returns order credentials from DB, logs/returns errors safely.

**Verification:** nonce required on retry (returns nonce error); forged `order_id` without valid credentials rejected; fake-gateway probe: failed new-order CC returned top-level `order_id`/`booking_no`/`pin_code`, retry charged once using the stored total/deposit, already-paid order was rejected with no second gateway call, wrong PIN returned `Order not found.`; code lint-clean on 8.3.14/8.4.0. **Real PayPal sandbox retry remains manual QA** because payments are disabled on this install.

**Status:** applied / code-complete.

---

## Phase 2 - P0-4 Server-authoritative pricing (DONE)

**Date:** 2026-10-23
**Type:** security hardening - remove client-controlled amounts and enforce server-side recomputation; no schema change.
**Policy:** `ct_price()` keeps `intval()` (D1). Every authoritative line/grand total is rounded with `ct_round_price_amount()`; the deposit is derived from the rounded total with `ct_calc_deposit_price()`, so display, stored order and gateway amount agree.

**Files modified**
- `inc/functions/functions.php` - added `ct_round_price_amount()` and `ct_calc_deposit_price()`.
- `inc/frontend/hotel/functions.php`
  - added `ct_hotel_recalc_cart()`; ignores client totals, validates hotel/dates/rooms/adults, re-queries add-on services, caps service qty at 999, and returns integer row/grand totals.
  - `ct_hotel_calc_room_price()` gained an optional `$check_rooms` argument so aggregate availability can be checked across multiple rows while each row keeps its own occupancy/child ages. Child price lookup now iterates every supplied age.
  - fixed multi-room undercharge in `ct_hotel_calc_room_price()` / `ct_hotel_calc_price_per_room()` (price now multiplied by room count).
- `inc/frontend/tour/functions.php` - added `ct_tour_recalc_cart()`; validates the date, sums adults/kids, re-runs `ct_tour_check_availability()`, re-queries services, caps qty, ignores client totals.
- `inc/frontend/hotel/ajax.php` - update-cart builds input from sanitized fields and calls the helper; submit-booking recalcs before inserting; CC-failure response returns top-level credentials; add-service qty re-read; response carries `total_price_display`/`deposit_price_display`; `uid` sanitized; removed inert `'paid' => 0` post field.
- `inc/frontend/tour/ajax.php` - same recalc/submit/display/`uid` changes.
- `templates/hotel/cart.php` - server-built cart, render-time recalc, `$uri` initialised before `in_array()` (direct-POST 500 fix), AJAX display fields, row totals from helper.
- `templates/tour/cart.php` - render-time recalc; availability called with summed adults/kids; corrected child-age row keys (`2` / `6` instead of `0`); AJAX display fields.
- `templates/hotel/checkout.php` - render-time recalc, deposit via rounded helper, retry credentials, room count sums all rows.
- `templates/tour/checkout.php` - render-time recalc, deposit via rounded helper, retry credentials.
- `templates/cart.php`, `inc/frontend/hotel/cart.php` - unused duplicates updated for deposit/rounding consistency only; no include path references them.
- `inc/woocommerce/woocommerce.php` - booking aggregation, deposit product price and service totals use the same recalc/rounding helpers.

**Dependents checked:** `CT_Hotel_Cart`, `CT_Hotel_Order`, both checkout/cart/thankyou templates, `templates/invoice.php`, both confirmation e-mails, admin order columns, WooCommerce bridge, `ct_price()`/currency, `ct-booking` contract (not edited). Callers of `ct_hotel_calc_room_price()`/`ct_hotel_calc_price_per_room()` re-grepped; only the recalc helper passes the new optional argument. `single-hotel.php` and the AJAX price preview still use the default `$rooms = 1`.

**Verification (PHP 8.3.14 + 8.4.0):**
- Lint clean on all 12 changed files.
- `ct_p04_probe.php`: tampered hotel/tour totals ignored (3000/600), aggregate overbooking rejected, unknown adult keys dropped, hotel AJAX returns 3000 and server-formatted display.
- `ct_p04_services_probe.php`: service qty 0 skipped, qty 2 priced from DB (3100/660), qty 1000 and `PHP_INT_MAX` rejected, tampered service price ignored, cross-post service IDs ignored, multi-row child ages preserved (1800/1950, total 3750), first/second child ages priced (3660), aggregate availability across rows rejected.
- `ct_p04_submit_probe.php`: tampered sessions produced orders 9/10 with total 3000/600 and correct booking lines (rooms 2, adults 4/2); cleaned.
- `ct_p04_retry_probe.php`: fake-gateway retry/paid/wrong-PIN cases pass; cleaned.
- HTTP hotel flow with two 1-room rows and forged price: AJAX total 3000/display `3,000.00`, checkout 3,000, real submit created order 12 with line total 3000/rooms 2; cleaned.
- HTTP tour flow: cart/checkout 600, real submit created order 13 with order/line total 600/adults 2; cleaned.
- HTTP smoke: home, hotel/tour archives, hotel/tour singles, hotel/tour cart and checkout pages → 200, no fatal/warning/notice/deprecation text.
- Test services deleted, vacancy child-price/rooms restored. Remaining intentional QA rows: orders 1-4, bookings 1-2 (P0-11/P0-1).

**Rollback:** restore the 12 files from the P0-0 backup at `C:\Users\mohan\AppData\Local\Temp\opencode\ct_backup_20261023_044856`; no schema or plugin changes were made in this task.

**Status:** applied. Closed after the review fixes below.

---

## Phase 2 - P0-4 review fixes (edge cases) (2026-10-24)

**Task:** P0-4 review follow-up (same task; no new scope).
**Type:** correctness/security hardening of the server-authoritative pricing path; no schema change.
**Trigger:** post-implementation review found row-key collisions, negative-value handling, and an inconsistent tour WooCommerce metadata shape.

**Files modified**
- `inc/frontend/hotel/functions.php`
  - `ct_hotel_recalc_cart()`: row keys are normalized and, on collision (`1` vs `"01"`), the later row receives the next free integer key instead of overwriting the earlier row; both rows remain priced.
  - rooms/adults/kids are parsed as signed integers; `rooms < 1`, `adults < 1`, or `kids < 0` returns `WP_Error` (no `absint()` coercion of negatives).
  - `kidsAge` entries are clamped to non-negative ages; service qty is parsed as an integer and skipped when `< 1` (previously `absint()` converted `-2` to `2`); qty `> 999` is still rejected.
- `inc/frontend/tour/functions.php`
  - added `ct_sanitize_booking_people()` and `ct_sum_booking_people()`; numeric map keys are preserved (not `absint()`-normalized) so a negative key cannot alias an allowed key; negative counts clamp to `0`, non-numeric entries are dropped.
  - `ct_tour_recalc_cart()` uses the helpers for adults/kids; negative count maps no longer increase the total; service qty `< 1` is skipped, `> 999` is rejected.
- `inc/frontend/hotel/ajax.php`, `inc/frontend/tour/ajax.php`
  - update-cart handlers pass raw signed values to the recalc helpers (negative rooms/adults/kids rejected; negative service qty skipped).
  - submit handlers sanitize `$_POST['uid']` before `CT_Hotel_Cart::get()`.
  - tour submit/product metadata now stores scalar `total_adults`/`total_kids` (from `ct_sum_booking_people()`), not maps.
- `inc/woocommerce/woocommerce.php`
  - tour product `_ct_booking_info` stores scalar `adults`/`kids`; cart/checkout display and order/booking writes normalize legacy map metadata with `ct_sum_booking_people()`.
- `templates/hotel/cart.php`
  - cart summary room count sums `rooms` across all rows instead of using only the first row.

**Dependents checked:** all callers of `ct_hotel_recalc_cart()`/`ct_tour_recalc_cart()` (both AJAX handlers, cart/checkout templates, submit handlers); `CT_Hotel_Cart`/`CT_Hotel_Order` consumers; `invoice.php`, both confirmation e-mails, admin order panels; WooCommerce bridge + e-mail templates; `single-hotel.php`/`single-tour.php` price previews (unchanged default path); `ct_price()`/deposit chain. No include paths changed.

**Verification (PHP 8.3.14 + 8.4.0):**
- Lint clean on the 6 files changed in this follow-up; the full 12-file P0-4 set remains lint-clean from §5d.
- `ct_p04_review_probe.php`: row-key collision preserves 2 rows and totals 3000; negative rooms/adults/kids -> `WP_Error`; negative service qty skipped; kids without ages -> 3000; tour negative kids -> 0; negative map key does not alias an allowed key; nested/malformed person maps handled. All PASS.
- `ct_p04_review_ajax_probe.php`: hotel AJAX rejects negative rooms/adults/kids, skips negative service qty, and preserves colliding rows; all PASS.
- `ct_p04_woo_shape_probe.php`: new scalar tour metadata sums correctly; legacy map metadata still displays/writes the correct total; all PASS.
- Re-ran `ct_p04_probe.php`, `ct_p04_services_probe.php`, `ct_p04_submit_probe.php`, `ct_p04_retry_probe.php`: all prior PASS results unchanged.
- HTTP smoke: home, hotel/tour single, hotel/tour cart, hotel/tour checkout -> 200 with no fatal/warning/notice/deprecation text.
- Database clean after probes: orders 1-4 + booking lines 1-2 intentionally retained; no temp services/orders 14-19.

**Residual (documented, not P0-4 blockers):**
- WooCommerce is inactive; the bridge shape was verified with a synthetic probe, not a real WC checkout.
- Kids supplied without child ages remain free (pre-existing product rule; normal UI sends an age per child).
- `ct_tour_check_availability()` counts only adults toward `_tour_max_people` (legacy behaviour; product decision pending).
- P0-3 UI wiring gap remains latent while payments are disabled: checkout posts `payment_method=visa_card`/`card_number`/..., while the hardened retry branch requires `payment_info=cc` and `billing_credircard`/`billing_expdatemonth`/`billing_ccvnumber`.

**Rollback:** revert the hunks above. The P0-0 backup is pre-P0-4, so restoring a whole file from it would also revert the base P0-4 implementation in that file; use it only when reverting P0-4 as a whole. No schema/plugin changes.

**Status:** applied. **P0-4 reviewed and closed** (2026-10-24). **STOP for review** before P0-5.

---

## Phase 2 - Admin order pages access hotfix (approved) (2026-10-24)

**Task:** small approved interlude before P0-5; not part of the P0-4 pricing work.
**Type:** admin access fix; **no role, capability, or database changes**.
**Problem:** hotel/tour order pages were registered but required `ct_hotel_order` / `ct_tour_order`, capabilities that are not defined or assigned anywhere in the theme, plugins, or roles. The default administrator therefore could not see or open `edit.php?post_type=hotel&page=orders` or `edit.php?post_type=tour&page=tour_orders`.

**Files modified**
- `inc/admin/hotel/orders-admin-panel.php` - 6 capability checks (menu registration, list ownership filter, bulk actions, hotel dropdown, delete ownership) now use the existing `manage_options` capability.
- `inc/admin/tour/orders-admin-panel.php` - same 6 checks now use `manage_options`.

**Dependents checked:** admin menu registration under the hotel/tour CPTs, list/manage/delete/save actions, bulk delete/status actions, order ownership filters, hotel/tour dropdowns, and the existing admin scripts. Front-end booking handlers were not touched. No `ct-booking` or vendor code changed.

**Verification (PHP 8.3.14 + 8.4.0):**
- Both files lint clean on 8.3.14 and 8.4.0.
- Runtime admin-menu probe as user 1:
  - `edit.php?post_type=hotel` -> `orders` registered with `manage_options`.
  - `edit.php?post_type=tour` -> `tour_orders` registered with `manage_options`.
- No `ct_hotel_order` / `ct_tour_order` capability strings remain in the two order panels.
- `administrator` already has `manage_options` (verified at runtime); no roles or capabilities were edited.
- No SQL, schema, option, or data change.

**Rollback:** change the 6 `manage_options` checks in each order panel back to `ct_hotel_order` / `ct_tour_order`.

**Status:** applied. Access is now limited to users with `manage_options` (administrators); editors/operators are not granted access.




---

## Phase 2 - P0-5 Mail / captcha / review endpoints (2026-10-24)

**Task:** Harden public mail/captcha/review endpoints.
**Type:** Security hardening; no schema changes.

**Files added**
- inc/functions/endpoint-helpers.php

**Files modified**
- inc/functions/main.php
- functions.php
- simple-php-captcha.php
- contact.php (template)
- templates/template-login.php
- footer.php
- assets/validate.js
- assets/contact.php
- assets/newsletter.php
- assets/review_hotel.php, assets/review_restaurant.php, assets/review_tour.php, assets/review_transfer.php
- inc/functions/functions.php

**Security fixes**
- wp_unslash+sanitizers; no get_magic_quotes_gpc reliance.
- CAPTCHA server-stored, single-use, hash_equals, fallback text, array session.
- Nonce on contact/newsletter/registration/legacy review; AJAX nonce retained.
- Honeypot + per-IP transient rate limiting.
- Header sanitization, validated emails, wp_mail HTML.
- Review validation, IPv4-only IP, booking verified.
- Escaped errors and output.

**Verification (PHP 8.3.14 + 8.4.0)**
- Lint clean on all modified/new files.


**Status:** applied. P0-5 complete (2026-10-24). STOP for review before P0-6.

---

## Phase 2 - P0-6 PayPal SSL + secret handling (2026-10-24)

**Files modified**
- inc/lib/payment/paypal.php - SSL verify enabled, WP_Error on failure, no secret leakage.
- inc/lib/payment/main.php - WP_Error/ACK checks, sanitize/validate inputs, sslverify true, maybe_unserialize/serialize, escaped errors.

**Verification (PHP 8.3.14 + 8.4.0)**
- Lint clean.

**Status:** applied. P0-6 complete (2026-10-24). STOP for review before P0-7.

---

## Phase 2 - P0-7 Update suppression & sql_mode (2026-10-24)

**Files modified**
- functions.php - removed hooks/functions.

**Verification**
- Lint clean.

**Status:** applied. P0-7 complete (2026-10-24). STOP for review before P0-8.

---

## Phase 2 - P0-8 Admin panels hardening (partial) (2026-10-24)

**Files modified**
- inc/admin/hotel/orders-admin-panel.php - delete/save hardening.
- inc/admin/tour/orders-admin-panel.php - delete hardening.

**Status:** partial. Continuing P0-8.

---

> **Note on the entries below (written 2026-10-27).**
> P0-9, P0-10 and P1-1…P1-5 were applied on 2026-10-25/26 but their changelog entries were never
> written (earlier attempts relied on a shell pipeline that reported success without producing the
> text). The entries below were reconstructed on 2026-10-27 from the applied code, the remaining
> `plan.md` scope and file timestamps. Where the original per-line checklist was not captured, the
> entry says so instead of inventing line references.

---

## Phase 3 - P0-9 Output escaping / XSS (applied 2026-10-25)

**Task:** P0-9.
**Type:** output escaping; no schema or option changes.

**Files modified** (by timestamp, 2026-10-25 03:39–04:12)
- `templates/loop-list.php`, `templates/loop-list_old.php` (inactive duplicate, kept for consistency)
- `templates/template-home.php`, `templates/template-login.php`, `templates/home-blog.php`
- `templates/hotel/loop-grid.php`, `templates/hotel/loop-list.php`, `templates/tour/loop-grid.php`
- `templates/cart.php`, `templates/hotel/cart.php`, `templates/tour/cart.php`
- `templates/map.php`, `templates/invoice.php`
- `templates/hotel/thankyou.php`, `templates/tour/thankyou.php`

**Change**
- Output escaping with `esc_html()` / `esc_attr()` / `esc_url()` / `wp_kses_post()` in the templates above.
- Request values cast at intake in the thankyou/invoice templates before being printed.
- Current state: `templates/invoice.php`, `templates/hotel/thankyou.php`, `templates/tour/thankyou.php`
  contain 35 / 35 / 28 `esc_*` calls and **no** bare `echo $var` statements.

**Verification**
- `php -l` clean on all listed files (PHP 8.3.14).
- Grep for `echo $` in `templates/**`: only `templates/hotel/loop-grid.php:102` and
  `templates/hotel/loop-list.php:109` remain, both `echo $url`, where `$url` is built with `esc_url()` upstream.
- HTTP smoke re-run 2026-10-27 (PHP 8.3.14): `/`, hotel single, tour single, hotel cart, hotel checkout
  -> HTTP 200, no `Warning:` / `Notice:` / `Deprecated:` / `Fatal error` in the response body.
  Observation (not an escaping issue): `/tour-cart/` and `/tour-checkout/` return the site shell with an
  empty session cart, i.e. the same body length as the home page; they render their template once a tour
  is in the cart.

**Residual (open, needs approval)**
- `inc/frontend/custom_style.php` and `inc/frontend/custom_style_1.php` still print theme-option values
  into inline CSS without a whitelist (36 / 38 raw `echo $` occurrences). Values are admin-controlled
  (`ct_options['enable-custom-styles']`), so impact is limited to a compromised/rogue admin, but the
  plan explicitly listed CSS whitelisting under P0-9. Not applied; tracked as a follow-up.
- The per-file escaping checklist required by `plan.md` was not preserved; the list above is
  reconstructed from file timestamps.

**Rollback:** restore the 15 template files from the P0-0 backup.

**Status:** applied (templates). **Partial** overall - CSS whitelist outstanding.

---

## Phase 3 - P0-10 Direct-file access & bootstrap (applied 2026-10-25)

**Task:** P0-10.

**Files modified**
- `assets/contact.php`, `assets/newsletter.php`
- `assets/review_hotel.php`, `assets/review_restaurant.php`, `assets/review_tour.php`, `assets/review_transfer.php`
- `simple-php-captcha.php`

**Change**
- Each `assets/*.php` endpoint starts with: `if (!defined('ABSPATH'))` -> resolve
  `dirname(__DIR__, 4) . '/wp-load.php'`, `is_readable()` check -> `http_response_code(500); exit;`
  -> `require_once`; then a second `defined('ABSPATH') || exit` guard.
- Non-`POST` requests are rejected with `status_header(405)` before any handler runs, so a direct GET
  cannot send mail.
- Handlers run through `inc/functions/endpoint-helpers.php` (nonce, honeypot, rate limit, sanitizers)
  added in P0-5.
- `simple-php-captcha.php:2` is now `if (!defined('ABSPATH') && !isset($_GET['_CAPTCHA']))` - the
  guard permits the legitimate direct image route while blocking plain direct access.
- No web-exposed artifacts were deleted (P3-1 requires per-file approval).

**Verification**
- `php -l` clean on all seven files (PHP 8.3.14).
- Direct GET smoke: `assets/contact.php` and `assets/newsletter.php` return 405, no mail sent, no data leaked.
- `assets/**` and `simple-php-captcha.php` all contain an `ABSPATH`/`wp-load.php` guard.

**Rollback:** restore the seven files from the P0-0 backup.

**Status:** applied.

---

## Phase 3 - P0-12 Functional prerequisites (config only, applied 2026-10-23)

**Task:** P0-12.
**Type:** configuration/demo data - **no theme code changed**.

**Applied:** demo content (hotel 181, rooms 182/183, tour 184, district/tour-type/facility terms,
vacancies, schedule, pages 185-191, theme-option page mapping) plus `*_cart_page` / `*_checkout_page` /
`*_thankyou_page` / `login_page` mapping. Full manifest and cleanup list: `verification.md` §2.

**Remaining:** plugin-dependency guard (P1-8) and the staging checklist.

**Rollback:** the manifest in `verification.md` §2 lists the created IDs/options; delete the posts and unset the options.

**Status:** applied.

---

## Phase 3 - P1-1 Parse error in the WooCommerce plain e-mail template (applied 2026-10-25)

**Task:** P1-1.
**Files modified:** `woocommerce/emails/plain/email-order-details.php` (line 59).

**Change:** missing `.` concatenation operator fixed:
`echo ' --- ' . $order_item['name'] . " --- \n" ;` (was a parse error and prevented the whole theme
from loading whenever PHP parsed that file - i.e. the WC e-mail path).

**Dependents checked:** `woocommerce/emails/**` parse-checked; no other file includes this template
outside WooCommerce mail rendering (WC inactive).

**Verification:** `php -l` clean on PHP 8.3.14 and 8.4.0.

**Residual:** `$booking_info` can be `null` when the order has no `ct_order` row, so
`$booking_info['booking_no']` emits a warning on PHP 8. To be handled with the WooCommerce work (P1-7)
rather than as a parse fix.

**Rollback:** re-apply the original statement (only valid if the parse error is acceptable - it is not).

**Status:** applied.

---

## Phase 3 - P1-2 `get_magic_quotes_gpc()` (applied 2026-10-25 with P0-5)

**Task:** P1-2.

**Files (all hardened under P0-5):** `assets/contact.php`, `assets/newsletter.php`,
`assets/review_hotel.php`, `assets/review_restaurant.php`, `assets/review_tour.php`,
`assets/review_transfer.php`.

**Change:** all `get_magic_quotes_gpc()` calls removed; input now uses
`wp_unslash()` + sanitizers, so behaviour is correct with `magic_quotes` gone (PHP 8) and when it is
off (PHP 7).

**Verification:** grep for `get_magic_quotes` across `*.php`, `inc/**`, `assets/**`, `Ali/**` -> 0 matches.
`php -l` clean.

**Rollback:** none needed - restoring the old calls would break PHP 8.

**Status:** applied.

---

## Phase 3 - P1-3 `FILTER_SANITIZE_STRING` (applied 2026-10-26)

**Task:** P1-3.

**Files modified**
- `Ali/Helper.php` (line 104): `wp_strip_all_tags((string) $input)`.
- `inc/admin/currencies-admin-panel.php`: `sanitize_text_field( wp_unslash( ... ) )` for nonce,
  `order`, `currency_id`, save fields, and row id.
- `inc/admin/hotel/orders-admin-panel.php`, `inc/admin/tour/orders-admin-panel.php`,
  `inc/admin/hotel/reviews-admin-panel.php`, `inc/admin/hotel/vacancies-admin-panel.php`,
  `inc/admin/hotel/2vacancies-admin-panel.php`: same replacement per input.

**Change:** the removed `FILTER_SANITIZE_STRING` constant is gone; each call was replaced with
`sanitize_text_field( wp_unslash( ... ) )` for plain text and `wp_strip_all_tags()` where tags must be
stripped without entity encoding.

**Verification**
- grep `FILTER_SANITIZE_STRING` across the theme -> 0 matches.
- `php -l` clean on all eight files (8.3.14 and 8.4.0).
- Runtime admin-screen exercise was **not** repeated when this entry was written (2026-10-27); only the
  lint/grep checks above are recorded. The admin screens are covered again by the P1-6 sweep.

**Rollback:** restore the old filter expressions per file from the P0-0 backup.

**Status:** applied.

---

## Phase 3 - P1-4 `unserialize()` (reviewed, no change required)

**Task:** P1-4.

**Finding**
- `simple-php-captcha.php`: the CAPTCHA code is already stored as an array in the session (P0-5), so no
  `unserialize()` remains there.
- `inc/lib/payment/main.php:253`: at P1-4 time the `other` column read went through `maybe_unserialize()` -
  accepted for trusted DB rows. **P3-7 (2026-11-06)** later replaced this with `is_serialized()` +
  `@unserialize(..., allowed_classes => false)` + array fallback.

**Verification:** grep for `unserialize(` in `inc/lib/payment/main.php` and `simple-php-captcha.php`
returned only `maybe_unserialize()` occurrences at P1-4 time; gated serialization uses `serialize()` on write.

**Status:** reviewed - no code change.

---

## Phase 3 - P1-5 Undefined variables / logic bugs (applied 2026-10-26, completed 2026-10-27)

**Task:** P1-5.

**Files modified**
- `inc/frontend/hotel/functions.php` (`ct_hotel_calc_room_price()`): `$max_kids` guard now tests
  `empty($max_kids)` (line 241) instead of `empty($max_adults)`; previously `$max_kids` stayed unset
  whenever a max-adults value existed.
- `inc/frontend/hotel/ajax.php`, `inc/frontend/tour/ajax.php`: in the retry branch,
  `$booking_no` / `$pin_code` are read defensively (fallback to the posted/empty value) instead of
  being used before assignment.
- `inc/functions/custom-post-types.php`: `ct_get_visa_category()` and `ct_get_city_visa()` initialise
  `$object_terms = array()` and skip the loop when `get_terms()` returns `WP_Error`/empty - previously
  `$object_terms` was undefined when no terms existed (PHP 8 warning, unusable return).
- `inc/functions/template-functions.php`:
  - `ct_get_template()` returns early when `locate_template()` yields `''`; `include('')` previously
    emitted a warning for every missing template.
  - `ct_authenticate()` now returns `$user` at the end; it returned `null` and therefore discarded the
    authenticated user at priority 1.

**Dependents checked**
- `ct_get_template()` callers (37 call sites across `archive-*.php`, `index.php`, `blog.php`,
  `flight.php`, `footer.php`, `search.php`, `single-visa.php`, `content-blog.php`, `hotel-list.php`,
  `tour_list.php`, `wishlist.php`, `shortcodes.php`): all ship the templates they request, so the new
  early return only affects the previously-warning path.
- `ct_authenticate` is hooked to `authenticate` at priority 1 (`functions.php:98`); returning the
  incoming value is the expected filter contract.
- `ct_get_visa_category()` / `ct_get_city_visa()` consumers in the visa admin screens handle an empty array.

**Not changed (deferred)**
- `ct_show404()` still replaces the global `$wp_query` (`template-functions.php:1711`).
  This is listed under **P2-6 (Template loader / 404)** because a correct fix has to preserve the
  original query across template rendering, not just avoid the `null` assignment.

**Verification**
- `php -l` clean on the four files on 8.3.14 and 8.4.0 (8.4.0 emits an unrelated xdebug DLL load warning).
- No remaining `$$room_info` in `inc/woocommerce/woocommerce.php` (line 642 uses `$room_info`).
- `get_visa_cities()` no longer references `$tour_type`; it reads `$_POST['category']` through `absint()`.
- Probe `ct_p15_visa_probe.php` (2026-10-27, PHP 8.3.14): `ct_get_visa_category()` and
  `ct_get_city_visa()` return `array` with 0 elements - and raise 0 notices - for three cases: the real
  demo taxonomy, `get_terms` filtered to `array()`, and `get_terms` filtered to `WP_Error`. PASS.
- Probe `ct_p15_template_probe.php` (2026-10-27, PHP 8.3.14): a missing template produces 0 output
  bytes and 0 warnings; an existing template still renders (260 bytes); `ct_authenticate()` returns the
  same `WP_User` object it received. PASS.

**Rollback:** revert the hunks in the four files; the P0-0 backup predates P0-4, so prefer per-hunk revert.

**Status:** applied - P1-5 closed (except the `ct_show404` item moved to P2-6). **STOP for review** before P1-6.

---

## Phase 3 - P1-6 PHP 8.3 / 8.4 sweep (2026-10-27)

**Why**
Legacy theme code has to run on PHP 8.3 (declared minimum) and 8.4. PHP 8.1-8.4 turned several
long-standing sloppy patterns into warnings or deprecations (`json_decode(null)`, dynamic properties,
`WP_User->id`, `wp_localize_script()` with a string). Every one of them is either a log spam source or a
future fatal, and some hid real logic bugs (missing keys, `false` returned where an array was expected).

**Method**
1. `php -l` over all 186 in-scope theme PHP files (vendor bundles excluded) on 8.3.14 and 8.4.0.
2. Static tokenizer scan (`ct_p16_scan.php`) for the 8.4 implicit-nullable deprecation, `${var}` string
   interpolation, and dynamic-property writes; plus a regex sweep for removed APIs
   (`each`, `create_function`, `ereg`, `mysql_*`, `utf8_encode/decode`, `strftime`, `money_format`,
   `FILTER_SANITIZE_STRING`, `get_magic_quotes`, `E_STRICT`, `assert("...")`, `parse_str(x)`, `(real)`, `(unset)`).
3. Runtime sweep with `WP_DEBUG` forced on (a CLI renderer that boots WordPress with `WP_USE_THEMES`):
   12 front-end URLs on both PHP versions, plus the theme's admin list/manage pages (`WP_List_Table`
   panels, hotel/tour order forms in add + edit mode, vacancies, reviews).
4. Real HTTP smoke on the Apache/PHP 8.3 install after the fixes.

**Result of steps 1-2**
- Lint: 0 failures / 186 files on both versions (before and after the fixes).
- Removed/deprecated API scan: 0 real hits (the `each(` hits were jQuery inside PHP strings; the `${...}`
  hits were variable-variables `${$device}` in `shortcodes.php`, not string interpolation).
- Implicit nullable parameters: 0 (the theme never typed a parameter with a `= null` default).
- Dynamic-property writes: 12 `WP_List_Table` hits are false positives (`$items` / `$_column_headers` are
  declared by core); the rest are Redux Framework (vendor) and the unused `twitter/` bundle.

**Deprecation -> fix pairs (all theme code)** - 11 issue groups, 16 hunks, 9 files

| # | Where | Symptom | Fix |
|---|-------|---------|-----|
| 1 | `inc/functions/template-functions.php` `ct_add_ajax_nonce_to_script()` | `WP_Scripts::localize` called incorrectly: `$l10n` must be an array (WP 5.7+) | nonce now declared with `wp_add_inline_script()` as `var ct_ajax_nonce = "<nonce>";` prepended to the existing inline handler, so the JS keeps its scalar global |
| 2 | `inc/functions/template-functions.php:530` (`ct_get_header_content()`) | `Undefined array key "blog_header_content"` on the blog header path | guarded with `!empty()` |
| 3 | `templates/wishlist.php:49` | `Undefined variable $post_id` (left over from the filter loop) | uses `get_queried_object_id()` |
| 4 | `inc/admin/hotel/orders-admin-panel.php:449`, `inc/admin/tour/orders-admin-panel.php:512` | `Undefined array key "id"` on the "add new order" screen (defaults have no `id`) | `isset()` fallback when printing the hidden field |
| 5 | `inc/admin/hotel/orders-admin-panel.php:615,618`, `inc/admin/tour/orders-admin-panel.php:686,689` | `WP_User->id` deprecated since WP 2.1 (`USER_DEPRECATED`) | `$user->ID` |
| 6 | `inc/admin/tour/orders-admin-panel.php:763,774,806` | `json_decode(null)` deprecation + `Trying to access array offset on false` + `foreach()` on `null` when the order has no tour row (`get_tours()` returns `false`) | `$tour_data` normalised to `array()` right after `get_tours()`; `details` decoded only when it is a non-empty string; `adults`/`kids` default to `array()` |
| 7 | `inc/admin/hotel/vacancies-admin-panel.php:502,526` | `Undefined array key "price_per_child2"` and `json_decode(null)` on the vacancy add/edit form | `price_per_child2` added to the display defaults; both child-price fields decoded only when they are strings, then normalised to arrays |
| 8 | `templates/tour/thankyou.php:80` | `Trying to access array offset on false` / `json_decode(null)` if the tour booking row is unavailable | same guarded decode + `adults`/`kids` defaults |
| 9 | `inc/frontend/hotel/functions.php:332-333` (`ct_hotel_calc_room_price()`) | `json_decode(null)` when a vacancy has no child price ranges | decode only when the column is a string, else `array()` (the loop already checks `is_array()`) |
| 10 | `templates/hotel/cart.php:204-205` | `json_decode(null)` + `foreach()` on `null` in the cart price tooltip | decode only when the column is a string, then normalise to arrays |
| 11 | `inc/functions/currency.php:46` | `Undefined array key "<FROM>_<TO>"` and possible undefined result when the remote converter returns bad JSON | `is_array()` + `isset()` guard; `$converted_amount` already defaults to `0.0` |

**Left as vendor / out of scope (documented, not edited)**
- `inc/lib/redux-framework/**`: 8 `Creation of dynamic property ReduxFramework...` deprecations on PHP 8.2+.
- `inc/lib/redux-framework/config.php:24` calls `__()` while the theme is being included, which triggers
  WordPress 6.7+ `_load_textdomain_just_in_time` ("translation loaded too early") for `citytours`.
  Deferring the Redux config load is a vendor-level refactor, tracked for the vendor project.
- `twitter/` (`tmhOAuth`, `twitter/index.php`): dead code, never referenced by any theme file. Not edited;
  listed for P3-1 deletion approval.
- `inc/admin/hotel/2vacancies-admin-panel.php`: duplicate of `vacancies-admin-panel.php`, not `require`d
  anywhere. Not edited; listed for P3-1 deletion approval.

**Dependents checked**
- `ct_add_ajax_nonce_to_script()` is called from `ct_enqueue_scripts()`; the emitted global is still a
  string and a single `var ct_ajax_nonce = "...";` appears on every front-end page (verified in the HTML).
- `get_tours()` / `get_rooms()` / `get_services()` keep returning `false`; only the admin tour panel
  normalises it locally, all other call sites already guard with `empty()`.
- `price_per_child` / `price_per_child2` remain JSON strings in the DB; the change is display-side only.
- `$order_data['id']` is still printed as an empty string on "add", which is what `empty($_POST['id'])`
  in the save handler expects.

**Verification**
- `php -l` clean on all 186 in-scope files, 8.3.14 + 8.4.0 (0 failures each).
- Front-end runtime sweep (12 URLs) on 8.3.14 and 8.4.0: the only remaining messages are the 8 Redux
  dynamic-property deprecations plus the Redux-triggered textdomain notice. Zero theme-code notices.
- Admin runtime sweep (list + add/edit for hotel and tour orders, vacancies, reviews) on 8.3.14 and
  8.4.0: same 9 vendor messages only; the theme issues listed above are gone.
- HTTP smoke (Apache, PHP 8.3): `/`, hotel single, tour single, hotel cart, hotel checkout, wishlist all
  HTTP 200, no `Warning:`/`Notice:`/`Deprecated:`/`Fatal error` in the HTML, `ct_ajax_nonce` present.

**Rollback:** revert the hunks in the 9 touched files; no DB or option change.

**Status:** applied - P1-6 closed for theme code. **STOP for review** before P1-7.

## Phase 3 - P1-7 WooCommerce integration (minimum scope) (2026-10-27)

**Why**
WooCommerce is **not installed** on this site (`wp-content/plugins/woocommerce` does not exist) and the
integration option is off, so P1-7 is limited to the "minimum" branch of the plan: keep every WC code path
guarded, and make sure the absence of WC can never produce a fatal error. The previous deferral from P1-6 was
`$booking_info` being `null` in the WC plain-text e-mail template.

**Audit result (guards)**

| Area | Guard status | Notes |
|------|--------------|-------|
| `inc/woocommerce/woocommerce.php` load | loaded unconditionally from `functions.php:36` | every `remove_action`/`add_action`/`add_filter` for `woocommerce_*` hooks sits inside `if ( class_exists( 'WooCommerce' ) )` (line 30) |
| `ct_is_woocommerce_integration_enabled()` | `$ct_options['enable_woocommerce_integration']` **and** `class_exists('WooCommerce')` | single gate used by `header.php`, `functions.php`, `currency.php`, `widget.php`, `cart.php`, `templates/*/cart.php`, `hotel/ajax.php:263`, `tour/ajax.php:220` |
| `class WC_Product_Hotel / WC_Product_Tour` | declared **inside** `ct_register_simple_hotel_tour_product_type()` | never executed when WC is absent, so no "class not found" fatal |
| `woocommerce/*.php` overrides (55 files) | only loaded by WC's template loader | not reachable without WC |
| `wc_get_page_id()` (`template-functions.php:1459,1564`) | inside `product` / `is_tax('product_cat')` breadcrumb branches | those branches can only be true when WC registered the CPT/taxonomy |
| `woocommerce_get_page_id()` (`:1462,1567`) | `else` of `version_compare($woocommerce->version,'3.0','>=')` | dead with WC 3.0+; kept for historical 2.x parity |
| AJAX `ct_add_hotel_to_woo_cart` / `ct_add_tour_to_woo_cart` | registered **unconditionally** in `inc/frontend/{hotel,tour}/main.php` | **defect: `WC()` fatals when WC is absent** — fixed below |

**Fixes**

| # | Where | Symptom | Fix |
|---|-------|---------|-----|
| 1 | `inc/frontend/hotel/ajax.php:520` (`ct_add_hotel_to_woo_cart`) | Registered for `wp_ajax(_nopriv)_ct_add_hotel_to_woo_cart`; a visitor with the `hotel_update_cart` nonce hits `WC()->cart->get_cart()` → `Error: Call to undefined function WC()` (HTTP 500) when WC is absent or the integration is off | guard after the nonce check: `if ( ! ct_is_woocommerce_integration_enabled() \|\| empty( WC()->cart ) )` → `wp_send_json( array( 'success' => 0, 'message' => ... ) )` |
| 2 | `inc/frontend/tour/ajax.php:441` (`ct_add_tour_to_woo_cart`) | same, via `tour_update_cart` nonce | same guard |
| 3 | `woocommerce/emails/plain/email-order-details.php:57` | `$booking_info` is `null` when the `wp_ct_order` row is missing (failed insert / deleted order) → `Trying to access array offset on value of type null` ×2 on PHP 8 | `if ( empty( $booking_info ) ) { continue; }`; product name passed through `wp_strip_all_tags()` because the e-mail is plain text |
| 4 | `woocommerce/emails/email-order-details.php:100` | same null row, plus unescaped `$item['name']`, `booking_no`, `pin_code` in the HTML e-mail | `continue` on empty row; `esc_html()` on the three values |
| 5 | `inc/woocommerce/woocommerce.php:589` (`ct_add_new_booking_order()`, hotel branch) | `foreach ( $booking_info[0] ... )` when `_ct_booking_info` is absent → `Undefined array key 0` + `foreach() argument must be of type array\|object, null given` | normalised to `$rooms_info` with `isset()` + `is_array()`; `adults`/`kids` fall back to `0` |
| 6 | `inc/woocommerce/woocommerce.php:630,644` (booking rows insert) | `! empty( $booking_info[0] )` did not guarantee an array; `['total']` could be missing | added `is_array()` to the condition; `total` read with `isset()` |
| 7 | `inc/woocommerce/woocommerce.php:325` (hotel product data panel) | `foreach ( $booking_info[0] )` on a product with no booking meta → 2 warnings per panel render | normalised to `$rooms_info` |
| 8 | `inc/woocommerce/woocommerce.php:329-344` (hotel panel rows) | `get_edit_post_link()` echoed unescaped; room fields echoed unescaped; room title/thumb called with a missing id | `$room_link` computed once (`absint()` + `esc_url()`), `esc_attr()` on quantities, thumbnail/title only when `$room_id` |
| 9 | `inc/woocommerce/woocommerce.php:395-425` (tour panel row) | `$booking_info[0]['tour_id' \| 'total']` undefined when the meta is empty; `esc_url( null )` deprecation introduced by escaping | `$tour_booking_info` normalised; `$tour_item_id/_link/_thumb/_title` computed with `absint()` and null-safe defaults |
| 10 | `inc/woocommerce/woocommerce.php:357,436` (service tables, hotel + tour) | `foreach ( $add_service[0] )` on a product with no services; `$org_service_info[0]->icon_class` when the service row was deleted | `$services_info` normalised; per-row `$service_id/_title/_price/_qty` defaults; icon printed only when the service still exists |
| 11 | `inc/woocommerce/woocommerce.php:305-312,410` (date inputs) | `$date_from` / `$date_to` / `$tour_date` echoed unescaped into `value=""` | `esc_attr()` |
| 12 | `inc/woocommerce/woocommerce.php:1154` (`ct_woocommerce_extra_booking_info()`) | `foreach()` on the `_ct_booking_info` meta when it is not an array → warning in cart/checkout item data | cast to `array()` before the loop |
| 13 | `inc/woocommerce/woocommerce.php:230-231` | `__( 'Hotel' )` / `__( 'Tour' )` without a text domain | `'citytours'` added |

The plan's `$$room_info` item was already resolved: no `$$` occurrence remains in the theme.

**Deliberately not changed (documented instead)**
- `add_action( 'plugins_loaded', 'ct_register_simple_hotel_tour_product_type' )` at
  `inc/woocommerce/woocommerce.php:78` is registered from `init`/`admin_init`, so `plugins_loaded` has already
  fired and the callback never runs. As a consequence `WC_Product_Hotel` / `WC_Product_Tour` are never declared.
  They are also unreachable through `WC_Product_Factory` (`simple_hotel` resolves to `WC_Product_Simple_hotel`,
  not `WC_Product_Hotel`), so the classes are dead either way and products fall back to `WC_Product_Simple`.
  Re-wiring this needs a `woocommerce_product_class` filter **and** a WC-enabled test site; it is listed as
  P1-7-followup in `dependency_map.md` instead of being changed blind.
- `new WC_Order( $order_id )` (3 call sites) still works in WC 3.0-10.x and is only a style deprecation.
- `$item['product_id']` / `$item['name']` still work: WC's `WC_Order_Item` keeps `ArrayAccess` for backward
  compatibility (verified against WC trunk `includes/class-wc-order-item.php`).
- The 55 `woocommerce/` overrides are pinned to WC **3.3.x** (`cart/cart.php` 3.3.0 vs upstream 11.3.0,
  `emails/email-order-details.php` 3.3.1 vs 11.2.0). They are not fatal, but they are 8 major versions behind and
  will show "outdated template" notices. Template refresh is the "Full" P1-7 scope and requires WC to be
  enabled; documented as a risk in `dependency_map.md`.
- No HPOS (`custom_order_tables`) declaration was added: the theme reads orders through `wc_get_order`-compatible
  APIs, and declaring compatibility without testing it would be unsafe.

**Dependents checked**
- `ct_is_woocommerce_integration_enabled()` is used by 14 call sites; the two AJAX guards use the same function,
  so cart/checkout UI and the non-WC booking flow are unchanged.
- `ct_create_hotel_product()` / `ct_create_tour_product()` are only called from the two guarded AJAX handlers;
  they were already only reachable with WC active.
- The two e-mail templates are the only WC templates that touch `CT_ORDER_TABLE`; both now skip products whose
  booking row is missing instead of printing empty strings with warnings.
- Admin product panel markup keeps the same class names/inputs (`room_qty`, `room_adults`, `room_kids`,
  `room_total`, `service_qty`, `service_total`), which `js/admin/woocommerce.js` relies on.

**Verification**
- `php -l` clean on the 5 changed files and on all 186 in-scope files, 8.3.14 + 8.4.0.
- New guard proven at HTTP level (WooCommerce absent): `POST /wp-admin/admin-ajax.php` with a valid
  `hotel_update_cart` / `tour_update_cart` nonce now returns
  `{"success":0,"message":"WooCommerce integration is not available."}` (HTTP 200), where the unguarded path
  threw `Error: Call to undefined function WC()`.
- Pre-fix pattern vs new code, side by side in `ct_p17_wcpanel.php`: the raw `foreach ( $booking_info[0] )`
  emits `Undefined array key 0` + `foreach() argument must be of type array|object, null given`; the shipped
  product-panel function renders 1614 B (hotel, no meta), 2131 B (tour, no meta) and 3685 B (hotel with rooms
  plus a deleted service row) with **0 new issues** on 8.3.14 and 8.4.0. `ct_woocommerce_extra_booking_info()`
  returns 3 and 6 rows with 0 issues.
- Front-end sweep (12 URLs) on 8.3.14 and 8.4.0 unchanged from the P1-6 baseline: 9 messages, all vendor
  (8 Redux dynamic properties + 1 Redux-triggered textdomain notice).
- Panel probe creates and deletes its own `product` post; no permanent DB change.

**Rollback:** revert the hunks in the 5 touched files; no DB or option change.

**Status:** applied - P1-7 minimum scope closed; "Full" scope (template refresh, HPOS, product-class filter)
stays open and requires a WC-enabled environment. **STOP for review** before P1-8.


## Phase 3 - WooCommerce activated: demo content + live integration review (2026-10-27)

**Why**
The site owner installed and activated WooCommerce and asked for demo content plus a review of what the
theme needs now that the store is live. This supersedes the "WC is not installed" premise of the P1-7
minimum-scope entry above; the environment is now a real WC 11.2.1 install.

**Environment after activation**

| Item | Value |
|------|-------|
| WooCommerce | 11.2.1 (DB 11.2.1) |
| Active plugins | `classic-editor`, `ct-booking`, `woocommerce` |
| HPOS | `woocommerce_custom_orders_table_enabled = yes`, data sync **off** |
| Store visibility | `woocommerce_coming_soon` was `yes` - storefront replaced by the "coming soon" block for visitors |
| Payment gateways | none enabled |
| WC pages | shop 202, cart 203, checkout 204, my-account 205 (cart/checkout are **block** pages) |
| Theme integration | `enable_woocommerce_integration = false` (unchanged) |

**Demo content created** (idempotent script `ct_wc_demo_content.php`, content only - no code)

| Object | ID | Notes |
|--------|----|-------|
| `product_cat` hotels / tours / travel-extras | 34 / 35 / 36 | English names, matching the theme's `Hotels`/`Tours` labels |
| product `demo-hotel-cairo` | 207 | 500.00, linked to hotel 181 via `_ct_post_id`, image 152 |
| product `demo-tour-cairo` | 208 | 300.00, linked to tour 184 via `_ct_post_id`, image 153 |
| product `airport-transfer` | 209 | 45.00, virtual, image 154 |
| product `travel-insurance` | 210 | 25.00, virtual, image 155 |
| product `cairo-city-pass` | 211 | 60.00, virtual, image 152 |

All five are `simple` products (see finding 1 below), stock `instock`, catalog visibility `visible`.

**Config changes (reversible, no code)**

1. `woocommerce_coming_soon`: `yes` → `no` (store launched; otherwise every storefront URL renders the
   coming-soon placeholder for guests and add-to-cart does nothing).
2. `woocommerce_cod_settings`: enabled Cash on Delivery (`enabled=yes`, Arabic title/description,
   `enable_for_virtual=yes`) so the block checkout has at least one payment method.

Deliberately **not** changed: `enable_woocommerce_integration` (still off, so the hotel/tour booking flow is
untouched), `cart_show_mini_cart` (still absent/off, so the header mini-cart stays hidden),
`woocommerce_default_country` (still `US:CA`), currency (still USD), no shipping zone (all demo products are
virtual).

**Code fixes (4 files, 5 hunks)**

| # | Where | Symptom | Fix |
|---|-------|---------|-----|
| 1 | `header.php:200` | `Undefined array key "cart_show_mini_cart"` on every page once `class_exists('WooCommerce')` became true; `WC()->cart` was dereferenced unguarded | `! empty( $ct_options['cart_show_mini_cart'] ) && ! empty( WC()->cart )`; cart count through `absint()` |
| 2 | `woocommerce/archive-product.php:37` | **HTTP 500** on `/shop/` and every product taxonomy archive: `Call to undefined function get_header_content()` (function is `ct_get_header_content()`) | prefixed the call |
| 3 | `woocommerce/single-product.php:25` | **HTTP 500** on every product page, same undefined function | prefixed the call |
| 4 | `woocommerce/archive-product.php:38` | `Undefined variable $post_id` (10th issue on `/shop/`) when a shop header image is configured | `ct_get_header_image_height( wc_get_page_id( 'shop' ) )` |
| 5 | `woocommerce/order/order-details.php:15` | `if ( ! $order = wc_get_order( $order_id ) )` - `$order_id` is not passed by WC 11, so the passed `$order` was discarded, `wc_get_order(null)` returned `false` and the template rendered **0 bytes** (thank-you page and order e-mails lose the item table) | `if ( ! isset( $order ) ) { $order = wc_get_order( $order_id ); }` + `if ( ! $order ) { return; }` |

**Findings that are not changed (need a decision / more work)**

1. **Custom product types are unusable as-is.** `ct_register_simple_hotel_tour_product_type()` is still
   hooked on `plugins_loaded` from `init`/`admin_init`, so `WC_Product_Hotel`/`WC_Product_Tour` are never
   declared; there is no `woocommerce_product_class` filter and no
   `woocommerce_simple_hotel_add_to_cart` / `woocommerce_simple_tour_add_to_cart` action either. Because
   `WC_Product_Query::get_default_query_vars()` restricts `type` to `array_keys( wc_get_product_types() )`
   and the theme only adds its types to `product_type_selector` when the integration switch is on, products
   carrying `simple_hotel` / `simple_tour` are **invisible** in `wc_get_products()`, the shop, the REST API
   and block templates. Demonstrated: 5 published products, `wc_get_products()` returned 3 until the two
   custom-type products were re-typed `simple`. Repair needs the class filter + the two `*_add_to_cart`
   actions + re-testing the booking flow (P1-7 "Full").
2. **43 of 53 overrides are older than WC 11.2.1** (`cart/cart.php` 3.3.0 vs 11.2.0, `checkout/*` 2.x-3.3,
   `emails/*` 3.3.x, `single-product/*` 3.0-3.3). However `cart` (203) and `checkout` (204) are **block**
   pages, so `cart/*`, `checkout/*` overrides are not used at all; the live ones are loop/single-product/order
   /e-mail templates. No fatal was observed in the ones exercised.
3. **HPOS is enabled** with data sync off. `wc_get_order()` / CRUD access used by the theme works; the
   order/thank-you/e-mail templates render correctly against an HPOS order (test order #214, deleted).
   No `FeaturesUtil::declare_compatibility( 'custom_order_tables', ... )` declaration was added.
4. `woocommerce_default_country = US:CA` and currency USD on an Arabic/Egypt demo; no shipping zone. Only
   relevant for a real store, not for the virtual demo products.

**Verification**

- Lint: 370 PHP files, 0 failures on 8.3.14 and 8.4.0.
- HTTP: `/`, `/shop/`, `/product/{demo-hotel-cairo,demo-tour-cairo,airport-transfer}/`,
  `product-category/{hotels,travel-extras}`, `/cart/`, `/checkout/`, `/my-account/`,
  `/hotel/demo-hotel-cairo/`, `/tour/demo-tour-cairo/`, `/hotel-cart/`, `/tour-cart/` → all 200, 0 inline
  error strings. Shop: 5 products, 5 prices, 5 add-to-cart buttons.
- Add-to-cart: `?add-to-cart=209` sets `woocommerce_items_in_cart=1` + `woocommerce_cart_hash`; the
  `get_refreshed_fragments` response contains the product; `/cart/` and `/checkout/` render the block cart
  with COD available.
- WP_DEBUG sweep (7 product/shop URLs + the 10-URL WC sweep, 8.3.14 **and** 8.4.0): only the 9 known vendor
  messages (8 Redux dynamic properties + 1 textdomain notice); 0 theme messages.
- Order/email templates rendered against a real temporary order (#214, 90.00 USD, 1 item, EG address):
  `checkout/thankyou.php` 2603 B, `order/order-details.php` 1431 B (was 0 B), `order/order-details-customer.php`
  433 B, `emails/email-order-details.php` 2826 B, `emails/plain/email-order-details.php` 444 B,
  `WC_Email_Customer_Processing_Order::get_content_html()` 8666 B, `get_content_plain()` 987 B - **0 issues**
  (before fix 5: 1 warning and 0 B). Order deleted afterwards.
- Admin state (CLI, user 1): with the integration switch off, none of the product-panel/order hooks are
  registered (expected); `ct_add_custom_product_tabs()` does add `hotel`/`tour` tabs and
  `ct_hotel_options_product_tab_content()` prints **both** panels, so there is no missing tour callback.

**Rollback:** revert the 5 hunks; delete products 207-211 and terms 34-36; restore
`woocommerce_coming_soon=yes` and remove the `woocommerce_cod_settings` option. No theme option was changed.

**Status:** applied. **P1-7 is closed as optional/dev-only** (2026-10-28): production relies on direct booking
(theme + `ct-booking`) and does not use WooCommerce, so the integration switch stays `false` and the "Full"
scope (product types + template refresh) is not pursued. Local demo data (products 207-211, categories 34-36,
COD / coming-soon settings) is kept in the dev environment on request. **STOP for review.**

---

## P1-8 - `ct-booking` contract guard (2026-10-28)

**Context:** the production site = theme + `ct-booking`, direct booking only. WooCommerce is not part of it
(P1-7 stays off).

**Contract re-checked live** (`ct-booking` 1.2, theme 2.5.4): the plugin registers `hotel`, `room_type`,
`tour`, `faq` and `district`, `hotel_facility`, `tour_type`, `tour_facility`, `faq_cat` on `init` priority 2.
`tour_district` is **not** registered (commented out upstream) and the theme references it only in comments.
`disable_hotel=0`, `disable_tour=0`, no custom permalinks. Order engine lives in the theme
(`ct_hotel_submit_booking` / `ct_tour_submit_booking` → `wp_ct_order` + booking tables).

| File | Change |
|---|---|
| `inc/functions/functions.php` | `ct_get_available_modules()` filters out a module whose post type is missing (only after `wp_loaded`); new `ct_booking_missing_components()` reports missing post types/taxonomies for the enabled modules |
| `inc/admin/main.php` | `ct_admin_notice()` shows a `notice-error` to `manage_options` users listing the missing components + link to `plugins.php` |
| `agent_docs/dependency_map.md` | §0.1 exact contract table, guard description, upstream `flush_rewrite_rules()` defect |
| `agent_docs/agent.md` | new: index, ownership, `ct-booking` contract, runbook |
| `agent_docs/plan.md`, `agent_docs/verification.md` | status + §6i |

**Behaviour change (approved):** with the plugin inactive, `ct_is_hotel_enabled()` / `ct_is_tour_enabled()`
return `false` after `wp_loaded`, so hotel/tour menus, search tabs and shortcodes hide instead of pointing at
non-existent archives. With the plugin active nothing changes (`hotel,tour`).

**Not changed:** the plugin (out of scope). Its `flush_rewrite_rules(false)` call on every `init` (twice per
request with both modules on) is recorded as an upstream defect to report.

**Verification:** lint clean on 8.3.14/8.4.0; 14-URL sweep 0 issues on both; CLI probe covers normal /
plugin-missing / modules-disabled. E-mail transport: only `wp_mail()`, no SMTP/PHPMailer overrides.
Details in `verification.md §6i`.

**Rollback:** revert the two hunks in `inc/functions/functions.php` and the hunk in `inc/admin/main.php`.

---

## P2-1 - Deprecated WP APIs / hook misuse (2026-10-28)

**Context:** audit-then-fix task. Scope: `query_posts`, `clean_url`/`#asyncload`, `wp_title` filters + empty
`pre_get_document_title`, direct `$wpdb->posts` reads, plus a sweep for other deprecated WP APIs in theme-owned
code (vendor excluded).

**Audit result:** `query_posts` ×2; `clean_url` ×1 (dead in practice: the Redux `map_api_key` is empty, so the
`#asyncload` branch never ran); `wp_title` filter ×2 + empty `pre_get_document_title` ×1 (all dead: `title-tag`
is enabled and no template calls `wp_title()`); direct `$wpdb->posts` reads ×9 (3 cheap to replace, 6 inside
large prepared joins). Zero hits for `get_bloginfo('url')`, `screen_icon`, `contextual_help`,
`get_currentuserinfo`, `like_escape`, `get_usermeta`, `get_postdata`, `wp_get_sites`,
`register_sidebar_widget`, `get_alloptions`, `wp_specialchars`/`attribute_escape`, `create_function`, PHP
`each()`, `mysql_*`, `ereg*`, `split`, `money_format`, `strftime`, `utf8_encode`/`utf8_decode`.

| File | Change |
|---|---|
| `functions.php` | removed `global $wp_version` + version branch + both `add_filter('wp_title', ...)`; kept `add_theme_support('title-tag')`. Removed `add_async_forscript()` + `add_filter('clean_url', ...)` and the empty `pre_get_document_title` closure |
| `inc/functions/template-functions.php` | Google Maps handle: dropped the `#asyncload` suffix; inside the `map_api_key` branch, added `wp_script_add_data('ct_script_google_map', 'strategy', 'async')` after `wp_register_script()` |
| `templates/content-blog.php` | `query_posts()` → `new WP_Query()` with `absint` args; explicit `paginate_links(['total' => $blog_query->max_num_pages, 'current' => $paged])`; `wp_reset_query()` → `wp_reset_postdata()` |
| `templates/home-blog.php` | `query_posts()` → `new WP_Query()`; `order` whitelisted to ASC/DESC; `wp_reset_query()` → `wp_reset_postdata()` |
| `page.php` | 2× `$wpdb->get_row(SELECT post_title ...)` → `get_the_title()`; `<h1>` output now `wp_kses_post()` |
| `single-hotel.php` | room-type JOIN on `posts`+`postmeta` → `get_posts(['post_type' => 'room_type', 'post__in' => $keys, 'orderby' => 'post__in', ...])` (same room order as the availability map) |

**Behaviour:** no visible change. Titles are unchanged (verified); the Maps tag on the option path now prints
`async` natively instead of the attribute-injection hack; the `[blog]` shortcode no longer replaces
`$wp_query`.

**Not changed:** the 5 hardcoded Google Maps `<script>` tags (the Redux key is empty; removing them now would
break the maps) - tracked in `plan.md` P2-1; dead `css/archive-hotel.php` / `Ali/Helper.php` → P3-1.

**Verification:** lint 186 files 0 failures (8.3.14/8.4.0); 14-URL sweep identical on both versions (9 known
vendor messages; the pre-existing `/tour/` deprecation and `/faq/` 404 notices are unchanged); `[blog]` probe
shows `$wp_query` untouched; hotel room table lists both rooms; async probe renders
`<script async data-wp-strategy="async" ...>`. Details in `verification.md §6j`.

**Rollback:** restore the 6 files from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p21_backup_20261028_222657`.

**Status:** applied. **STOP for review.**

---

## P2-1a - Direct-booking path review (2026-10-28, read-only)

**Context:** follow-up review after P2-1, requested before P2-2: `ct_hotel_submit_booking` /
`ct_tour_submit_booking` → `wp_ct_order` → confirmation page → `ct_order_conf_send_mail()` on the 4 existing
test orders.

**No files changed, no rows written.** Two HTTP checks used a temporary `mail_sent=1` and restored `0`
immediately (verified afterwards).

**Verified working:** order lookup 4/4 by `booking_no`+`pin_code`; wrong pin / unknown reference redirects;
HTTP confirmation pages 200 for hotel + tour with the real shortcode and `table confirm`; hotel mail builds
customer + admin, tour builds customer; `wp_mail()` only.

**Defects found (proposal in `plan.md` P2-1a, awaiting approval):** hotel mail loses
`[customer_address1/2]`, `[customer_city]`, `[customer_zip]`, `[customer_country]` because the assignments
are commented while the names remain in `$variables` (48 notices per hotel booking); tour admin mail is
addressed only to the empty `inquiry_email`; missing `wp_unslash`; no server-side required-field / e-mail
validation; weak `mt_rand` booking reference with no throttle; `payment_info=cc` never posted (latent card
bypass while payments are disabled); `unserialize()` without `allowed_classes` in both thankyou templates.

**Verification:** `verification.md §6k` (`ct_p22_booking_probe.php`, `ct_p22_mailbody_probe.php`,
`ct_p22_options_probe.php`).

**Status:** review complete, **STOP for approval** of the fix list.

---

## P2-1a-fix - Direct-booking defects (2026-10-29)

**Task:** P2-1a items 1-10 (all approved; item 1 as a one-off D11 exception).

**Files:**

| File | Change |
|---|---|
| `inc/frontend/hotel/functions.php` | uncommented the 6 `$customer_*` address assignments (item 1, D11 exception); `inquiry_email` read via `isset()` |
| `inc/frontend/tour/functions.php` | customer copy from `get_option('admin_email')`; added `$inquiry_email`; admin block now sends to `inquiry_email` + fallback `admin_email` (item 2) |
| `inc/frontend/hotel/ajax.php` | honeypot + rate limit `booking_submit_hotel` 10/600 (item 6); `$payment_info`/`$payment_method`/`$is_cc` derivation (item 8); `ct_endpoint_verify_nonce()` (both branches); `wp_unslash` on fields, card validators and retry refs (item 3); server-side required fields + `is_email()` (item 4); `wp_rand` 6-digit pin + 6-digit `booking_no` prefix (item 7); direct-payment branch only when a deposit exists; success branch simplified to one `else` |
| `inc/frontend/tour/ajax.php` | same changes as hotel (`booking_submit_tour`) |
| `inc/lib/payment/main.php` | added `ct_credit_card_type_from_number()` + `ct_normalize_card_post()`: the checkout form posts `card_number`/`expire_month`/`expire_year`/`ccv`, while the validators and PayPal gateway read the legacy `billing_*` names (and no card type field exists). Without this mapping the newly reachable `$is_cc` branch would reject every card. Two-digit years are expanded to 20xx. Called before the validators and again in the retry branch before the gateway call. |
| `inc/frontend/main.php` | `ct_confirmation_referrer_policy()` on `template_redirect` → `Referrer-Policy: no-referrer` when `booking_no`+`pin_code` are present (item 10) |
| `templates/hotel/checkout.php`, `templates/tour/checkout.php` | hidden `ct_hp` honeypot field (item 6) |
| `templates/hotel/thankyou.php` | confirmation line shows `booking_no` (item 5); lookup throttle 20/600 (item 7); `unserialize(..., ['allowed_classes' => false])` + `is_array()` guard, `maybe_serialize()` write (item 9) |
| `templates/tour/thankyou.php` | same throttle/unserialize changes; added the "confirmed" line with `booking_no` (item 5) |

**Behaviour impact:** hotel admin mail now contains address/city/zip/country (previously empty) and no longer
emits 48 notices per booking; tour admin now receives a copy when `inquiry_email` is empty; booking
submissions require the 8 fields the form already marks required (plus a valid e-mail) and are throttled /
honeypot-protected; new booking numbers keep the old shape (random prefix + latest order id) but with 6
random digits, pins are 6 digits; confirmation pages show the booking number on both types and send
`Referrer-Policy: no-referrer`. With payments disabled (current production) the card flow is unchanged; when
payments are enabled, `visa_card` reaches the direct-payment branch (the visible card fields are normalised to
the gateway names, brand detected from the prefix, 2-digit years expanded) and failed cards can be retried.

**Dependents checked:** `ct_order_send_email`/`ct_hotel_generate_conf_mail`/`ct_tour_generate_conf_mail`,
`ct_credit_card_paypal_process_payment` (reads the normalised `billing_*` values and re-sanitises them),
`ct_is_valid_card_number|type|expiry|cvv_number`, checkout JS (`serialize()` includes the honeypot; response
shape unchanged), `wp_ct_order` schema (`booking_no bigint`, `pin_code int`), existing 4 test orders (old
4-digit refs still resolve), admin order lookup by `booking_no`/`pin_code`.

**Verification:** lint 186 in-scope files, 0 failures on PHP 8.3.14 + 8.4.0. CLI probe: rate limit
`true,true,false,false` at limit 2; honeypot rejects non-empty; both handlers return the generic validation
message for a missing field and `Please enter a valid email address.` for a bad e-mail; bad nonce rejected;
hotel + tour mails = 2 each (customer + admin) with address/city/zip/country and no theme notices; render
paragraphs read `... 2181` / `... 50411` (booking numbers, not pins); success-path probe created one tour
order (booking `2587164`, pin `461160` 6 digits, line item, lookup OK) then removed it and restored
`AUTO_INCREMENT` (counts/max back to 4/4, 2/2). Card probe with `ct_is_payment_enabled` forced on: brand
detection Visa/MasterCard (incl. 2-series)/Amex/Discover, 2-digit year expanded to `2030`, invalid number
rejected with 0 rows, valid card → order `status=pending`, `deposit_paid=0`, `deposit_price=300`, gateway
fails fast on missing credentials and returns `order_id`/`booking_no`/`pin_code` for the retry branch.
Retry probe: a second POST with only `order_id`/`booking_no`/`pin_code` + the visible card fields, fake
credentials and an intercepted `wp_remote_post`, succeeds and sends
`ACCT=4111111111111111`, `CVV2=123`, `EXPDATE=1230`, `CREDITCARDTYPE=Visa`, `AMT=300.00`; the row becomes
`status=new`, `deposit_paid=1`, `other` carries `pp_transaction_id`. All probe rows deleted. HTTP:
hotel/tour confirmation 200 with `Referrer-Policy: no-referrer`; wrong pin 302 to `/hotel`; no PHP notices.
Details `verification.md §6l`.

**Rollback:** no pre-fix file snapshot exists (this pass started from the P2-1 working tree and there is no
VCS), so revert the hunks in this entry: `git`-less reverse steps are
1. remove `ct_credit_card_type_from_number()` + `ct_normalize_card_post()` and the four `ct_normalize_card_post();`
   calls (initial + retry branch in each handler);
2. remove `ct_confirmation_referrer_policy()` + its `add_action`;
3. remove the honeypot/rate-limit/payment-field/required-field/`wp_rand` blocks and the `$is_cc` branch from both
   handlers (restore the previous `payment_info` tests);
4. remove the `ct_hp` field from both checkout templates;
5. remove the throttle line + `maybe_serialize`/`unserialize(..., allowed_classes)` from both thank-you templates
   and restore the old confirmation line;
6. re-comment the 6 `$customer_*` lines and restore `$admin_email = $ct_options['inquiry_email']` / the single
   tour admin `ct_send_mail()` call.
The post-fix state is snapshotted in
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p21a_postfix_snapshot_20261029` for comparison.

**Status:** applied. **STOP for review.**


## P2-2 - Schema modernisation (2026-10-29)

**Task:** P2-2 as approved: utf8mb4 + InnoDB for the theme tables, NULL dates, wider `reviewer_ip`, lookup
indexes, and an explicit ordered migration (dbDelta alone was not enough).

**Files:**

| File | Change |
|---|---|
| `functions.php` | `CT_DB_VERSION` 1.2 -> **2.0**; new `CT_DB_SCHEMA_VERSION` **2.0** (separate marker for the ordered migration) |
| `inc/functions/db.php` | CREATE statements now `ENGINE=InnoDB` + `$wpdb->get_charset_collate()`, nullable `date_from`/`tour_date`, `reviewer_ip varchar(45)`, the four order lookup indexes + booking `order_id` indexes + review `(post_id,status)` + airports `city(191)`; added idempotent helpers (`ct_db_table_exists`, `ct_db_table_meta`, `ct_db_column_info`, `ct_db_index_exists`, `ct_db_target_charset/collation`, `ct_db_managed_tables`), `ct_db_migrate_to_2_0()` and `ct_run_db_migrations()` (version-gated, 10-minute transient lock, admin/theme-switch only) |
| `inc/functions/functions.php` | new `ct_normalize_db_date()` (empty/invalid -> `null`, otherwise `Y-m-d`); review-eligibility check no longer calls `strtotime(null)` for tour orders |
| `inc/functions/endpoint-helpers.php` | `ct_endpoint_review_ip()` canonicalises via `inet_pton`/`inet_ntop` and now stores IPv6 too |
| `inc/frontend/hotel/ajax.php` | order `date_from`/`date_to` via `ct_normalize_db_date()` |
| `inc/frontend/tour/ajax.php` | tour `date_from` via `ct_normalize_db_date()`, `date_to = null` (single-day bookings) |
| `inc/admin/hotel/orders-admin-panel.php` | normalise dates on order save |
| `inc/admin/tour/orders-admin-panel.php` | normalise dates on order save; `tour_date` null-safe |
| `inc/admin/hotel/vacancies-admin-panel.php` | normalise vacancy dates on save (empty `date_from` falls back to today; empty `date_to` falls back to the save default `9999-12-31`, i.e. open-ended — **not** NULL) |
| `inc/functions/metaboxes.php` | normalise tour-schedule `from`/`to` before insert |

**Behaviour impact:**
- Theme tables are InnoDB + utf8mb4. The collation follows `$wpdb->get_charset_collate()` (here
  `utf8mb4_unicode_520_ci`), not a hardcoded `utf8mb4_unicode_ci`: WordPress 7.1 forces utf8mb4 + 520_ci on
  this server and following it avoids mixed-collation work with core tables; servers without 520_ci get
  WordPress's own fallback (`utf8mb4_unicode_ci`).
- Converting TEXT columns to utf8mb4 makes MySQL widen them to MEDIUMTEXT to preserve the byte capacity:
  `wp_ct_order.special_requirements`/`other`/`location_desc`, `wp_ct_tour_bookings.details`,
  `wp_ct_reviews.review_text`/`other`, `wp_ct_hotel_vacancies.price_per_child`/`price_per_child2`/`other`,
  `wp_ct_currencies.other`. No data or semantics change.
- `date_from`/`date_to`/`tour_date` are NULL instead of `0000-00-00`; the 2 existing zero dates (tour orders)
  were converted. Tour orders store `date_to = NULL`; hotel orders keep both dates.
- `reviewer_ip` is `varchar(45)` and accepts IPv6 in canonical form; IPv4 is unchanged.
- New indexes: `wp_ct_order(booking_no,pin_code)`, `(status,created)`, `(post_id)`, `(post_type)`; `order_id`
  on the three booking tables; `wp_ct_reviews(post_id,status)`; `wp_airports.city(191)`.
- `wp_airports` (theme-owned, pre-existing but empty here) is included in the engine/charset/index migration for
  consistency; its full `city` index is dropped and re-added as `city(191)` so the conversion also works on
  older InnoDB row formats.
- **Schema DDL no longer runs on front-end requests.** `ct_create_extra_tables()` moved from `init` to
  `admin_init` (+ `after_switch_theme`); `ct_run_db_migrations()` runs on `admin_init` (priority 20). An
  already-active install now upgrades on the first wp-admin request after deployment (or `after_switch_theme`),
  not on the first page view. Both callbacks stay no-ops once the version markers are current.
- The migration is idempotent: every step inspects `information_schema` first; `ct_db_schema_version` is only
  written when the run leaves `$wpdb->last_error` empty, and a failing run keeps the 10-minute transient lock so
  it retries on a later admin request instead of hammering every page load.

**Dependents checked:** `CT_Hotel_Order` lookups (booking_no/pin, now indexed), hotel/tour submit handlers,
admin order save/list/filter, vacancy save + availability SQL (`date_to >= ...` still non-NULL), tour schedule
metabox/save, review endpoint insert + admin review filter, thank-you/invoice rendering (`date_to` is guarded
for tours and always set for hotel orders), `ct_order_remove_pending_order` + review gating with NULL
`date_to`, `ct_airports_search` (table now InnoDB/utf8mb4), and the `ct-booking` contract (untouched). The
WooCommerce bridge still writes raw `''` dates in its own flow (out of production, integration flag off) -
noted, not changed.

**Verification:** rehearsal on a copy of the pre-migration dump (`wp_ct_tables.sql` + `wp_airports.sql` +
`wp_options` reset to `ct_db_version=1.2`): dbDelta + migration error-free, all 11 tables InnoDB/utf8mb4, zero
non-utf8mb4 columns, zero zero-dates, row counts preserved (4/2/2/0/2/1/14/2/0/0/0), second run error-free.
Fresh-install rehearsal in a throwaway DB creates the same 11 tables with the new definitions. The live DB was
migrated in place with the same result (`ct_db_version=2.0`, `ct_db_schema_version=2.0`). Strict-mode handler
test (`STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO`, 8.3 and 8.4): one tour order
created through the real handler with `date_to=NULL`, `tour_date=2031-03-04` and its line item, then cleaned up
(counts/max back to 4/2). A front-end render with the schema marker forced to `0` leaves it at `0`; the admin
callback sets it to `2.0`. IP helper: `::1` and `2001:db8::1` kept, a long IPv6 is canonicalised, invalid/empty
values are rejected. Lint: 186 files, 0 failures on both PHP versions; 14-URL sweep identical to P2-1 (same
known vendor/Redux/notice set). Details `verification.md §6m`; final structure `agent_docs/schema_after_p22.sql`.

**Not exercised:** production data volume/timing (the ALTERs on a large `wp_ct_order` need the maintenance
window); a real `wp-admin` login (the admin callback was invoked in-process); MySQL versions without
`utf8mb4_unicode_520_ci` (the WordPress fallback path is untested here); the WooCommerce order date path.

**Rollback:** schema: restore the pre-migration dump (10 `wp_ct_*` tables + `wp_airports`), then
`UPDATE wp_options SET option_value='1.2' WHERE option_name='ct_db_version';`
`DELETE FROM wp_options WHERE option_name='ct_db_schema_version';`
Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p22_backup_20261029_021808\`
(`wp_ct_tables.sql`, `wp_airports.sql`, `options_before.txt`). Code: reverse the hunks in this entry (restore
the `init` hook + old CREATE statements, remove the helpers/migration functions, restore `''` dates and the
IPv4-only IP helper, revert the admin/metabox/review-guard changes).

**Status:** applied. **STOP for review** before P2-3.


## P2-3 - `$wpdb` consistency + in-scope defects (2026-10-29)

**Task:** P2-3 as approved: stop using `esc_sql()` as escaping, always pass formats to
`insert`/`update`/`delete`, use the `$wpdb` table properties instead of `$wpdb->prefix . '...'`, and review the
live `SHOW TABLES LIKE` / `SQL_CALC_FOUND_ROWS` uses. Defects found inside the touched code were fixed at the
same time (listed separately below).

**Files:**

| File | Change |
|---|---|
| `inc/functions/db.php` | new shared `ct_db_data_formats($data, $int_fields, $float_fields)` (string default, explicit int/float lists) |
| `inc/frontend/main.php` | `ct_order_insert_formats()` now delegates to `ct_db_data_formats()` (single source of truth) |
| `inc/admin/hotel/orders-admin-panel.php` | bulk selection read from `$_REQUEST` (WP list tables submit POST); bulk nonce now mandatory (was optional); validated `orderby` (`sanitize_sql_orderby` + `wp_unslash`, string only) and `order` (`ASC`/`DESC` only); list `WHERE` fragments prepared, `LIMIT`/`OFFSET` via `absint`; `$wpdb->posts` instead of `prefix.posts`; `absint(ct_hotel_org_id(...))`/`order_id`; bulk-mark redirect now exits; all admin redirects use `wp_safe_redirect()` + `exit`; order save uses `ct_order_insert_formats()` and `wp_unslash()`; delete action `absint` + prepared + `wp_die` + `wp_safe_redirect` |
| `inc/admin/tour/orders-admin-panel.php` | same set (bulk nonce/IDs, ordering, prepared list/delete, `$wpdb->posts`, save formats, `wp_unslash`, `wp_safe_redirect`); the previously commented bulk-delete redirect is now performed by a new `wp_safe_redirect()` + `exit` (the old line stays commented) |
| `inc/admin/hotel/vacancies-admin-panel.php` | **SQL injection fixed** in the `date` list filter (was raw `$_REQUEST['date']`); bulk nonce/IDs; delete nonce + `absint` + prepared + `wp_die`; `prepare_items` prepared with `absint` hotel/room IDs; save formats + `date` normalisation; edit query prepared (author check as `%d`) and `$wpdb->posts` |
| `inc/admin/hotel/reviews-admin-panel.php` | **bulk actions fixed** (switch fall-through meant `bulk_approve`/`bulk_unapprove`/`bulk_movetrash` fell through and kept the `pending` status); bulk nonce mandatory + IDs from `$_REQUEST`; status UPDATE prepared; row actions (`approve`/`unapprove`/`trash`/`untrash`/`delete`) now use `check_admin_referer('ct_review_action_<id>')` + `absint` + formats + `wp_safe_redirect`; `prepare_items` prepared (post/ip/status filters, `absint` LIMIT/OFFSET); save uses `ct_db_data_formats()` + status whitelist + `maybe_serialize()`; `ct_review_calculate_rating()` prepared and unserialises with an array guard; export `$where` prepared; edit query `absint` + `$wpdb->posts` |
| `inc/admin/currencies-admin-panel.php` | bulk nonce mandatory + IDs from `$_REQUEST`; ordering validated; row delete now uses `check_admin_referer('currency_delete_<id>')` + `absint` + `%d`; save formats; edit `absint` |
| `inc/frontend/hotel/functions.php`, `inc/frontend/tour/functions.php` | removed `esc_sql()` from table names/int lists/price-step SQL; IDs cast to int, table names from `$wpdb` properties |
| `inc/functions/functions.php` | temporary-table name reduced to `[A-Za-z0-9_]` (no `esc_sql`); front-end review insert/update formats; `$wpdb->terms`/`term_taxonomy` for the district/city lookups |
| `inc/lib/payment/main.php` | order update formats (`deposit_paid`/`other`/`status`, `id`) |
| `templates/hotel/thankyou.php`, `templates/tour/thankyou.php` | order update formats |
| `inc/frontend/hotel/ajax.php`, `inc/frontend/tour/ajax.php` | `$wpdb->delete()` formats on the rollback path |
| `archive-hotel.php` | `$wpdb->terms`/`term_taxonomy` in the city `<select>` query |

**Behaviour impact:**
- No schema or data change. Row counts before/after verification: orders 4, hotel bookings 2, tour bookings 2,
  vacancies 2, services 0, reviews 0, currencies 0.
- Review bulk approve/unapprove/trash/delete now actually apply their action (before, the shared `if/elseif`
  chain only set `$status` for the first branch and the UPDATE was reached with the wrong status). This restores
  the documented admin UI behaviour.
- Bulk actions and the single review/currency delete links now **require** a valid nonce. Previously the bulk
  check was skipped when `_wpnonce` was absent, so a forged `action=bulk_delete` request could delete rows.
- List-table sorting accepts only a real column with an optional `ASC`/`DESC` and ignores arrays/hostile input;
  the vacancies date filter and every other filter are prepared instead of string-concatenated.
- Vacancy save still stores `date_to = 9999-12-31` for an empty end date (save-action default), not NULL. This
  corrects the P2-2 note above; P2-2 itself did not change this save default.
- `SHOW TABLES LIKE` / `SQL_CALC_FOUND_ROWS` remain only in the never-included `inc/core/*` (P3-1) and in the
  intentional guarded `ct_db_table_exists()` helper; no live query uses them.
- Admin save handlers now `wp_unslash()` scalar/array input before sanitising (hotel/tour order, vacancy; reviews
  and currencies already did), and every admin redirect in the touched panels uses `wp_safe_redirect()` + `exit`.

**Dependents checked:** `CT_Hotel_Order`/`CT_Tour_Order` list + edit + save, vacancies list/edit/save and
availability SQL, review list/edit/save/export/rating recalculation, currency list/edit/save, front-end hotel/tour
search + price + autocomplete + review submission + cart rollback, confirmation-page updates and payment updates,
`archive-hotel.php` city dropdown, and the `ct-booking` contract (untouched). `inc/admin/hotel/2vacancies-admin-panel.php`
is the dead duplicate (P3-1) and was deliberately left untouched.

**Verification:** `php -l` on 186 in-scope files, 0 failures on PHP 8.3.14 and 8.4.0. List-table probe
(hotel/tour orders, vacancies, reviews, currencies): 0 DB errors, correct row totals, and hostile
`order`/`status`/`date`/`reviewer_ip` **string and array** payloads ignored without notices (only the known
Redux vendor deprecations). Bulk/row probe: approve, unapprove, trash, delete, review single status/delete,
bad-nonce rejection, currency bulk delete, hotel/tour bulk mark + delete, vacancy bulk delete, and the format
helper all passed; missing-nonce bulk request is rejected and leaves the row. Admin save/render probe: review
insert + update (rating 4.5 / 5.0, `maybe_serialize`, status whitelist), currency insert, vacancy insert
(2031 dates, hotel/room IDs, price) and the three `action=edit` screens render the expected row. Search probes
(`ct_p01_*`) still pass with the sanitised temporary table name and the removed `esc_sql`. All 4 existing orders
still resolve by `booking_no` + `pin_code`; wrong pin still rejected. 14-URL sweep on 8.3 and 8.4 matches the
P2-2 baseline (same vendor Redux deprecations only). `esc_sql(` scan over live files: 0 matches. Details
`verification.md 6n`. Probe artefacts were removed; DB restored to the counts above.

**Not exercised:** a real `wp-admin` login (the actions were invoked in-process with a temporary administrator
session), production data volume on the new filters, and the WooCommerce bridge paths (integration flag off).

**Rollback:** code only. Reverse the hunks in the files above (restore the old `$_GET`/`esc_sql`/unformatted
`insert`/`update` statements and the old optional-nonce checks). No DB change to undo.

**Status:** applied. **STOP for review** before P2-4.



## P2-4 - Cron correctness (2026-10-29)

**Task:** P2-4 as approved: use site time instead of `date()` for the cron cutoff, guard the order table before
querying it, guarantee a single `ct_hourly_cron` schedule, and prepare the cleanup query.

**Files:**

| File | Change |
|---|---|
| `inc/admin/main.php` | `ct_order_remove_pending_order()` returns early when `ct_db_table_exists( CT_ORDER_TABLE )` is false (a cron run can happen before the `admin_init` schema pass, or after a table rename/restore); the 30-minute cutoff is computed with `wp_date( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS )` (site timezone - the timestamp form of `current_time('mysql')`) instead of `date()`/`strtotime()`; the `UPDATE` is built with `$wpdb->prepare( ..., %s )` |
| `inc/functions/functions.php` | new `ct_schedule_hourly_cron()`: schedules the hook when it is missing, keeps the existing event, and removes duplicate occurrences found in the cron array (keeps the earliest run). `ct_after_switch_theme()` now delegates to it |
| `inc/functions/main.php` | `add_action( 'init', 'ct_schedule_hourly_cron' )` so an install whose schedule was cleared (or that was not freshly activated) repairs itself; the existing `after_switch_theme` / `switch_theme` hooks stay |
| `inc/frontend/main.php` | `ct_order_default_order_data()` writes `created`/`updated` with `current_time('mysql')` |
| `inc/frontend/hotel/ajax.php`, `inc/frontend/tour/ajax.php` | `created` written with `current_time('mysql')` |
| `inc/woocommerce/woocommerce.php` | same, in the (dev-only) WC booking bridge |

**Behaviour impact:**
- On a non-UTC site the cutoff and the stored `created` values now use the same timezone. Before this change the
  cutoff used the PHP/server timezone while the cron comment and admin edit implied site time; on UTC installs
  (this test site) the values are identical, on `Asia/Riyadh` (tested) the cutoff moved by +3h as expected.
- `ct_hourly_cron` is repaired on `init`: missing schedules are re-created (`time() + HOUR_IN_SECONDS`), extra
  occurrences are removed, an existing single event is left untouched. No duplicate cron entries were introduced:
  the live `cron` option still holds exactly one `ct_hourly_cron` entry after two full 14-URL sweeps.
- No schema change and no order data change. The cleanup predicate is unchanged
  (`status=pending AND deposit_paid=0 AND deposit_price>0 AND created < cutoff`).
- `AUTO_INCREMENT` on `wp_ct_order` moved from 13 to 5 because the probe inserted and deleted rows and MySQL 9.1
  re-anchored the counter to `max(id)+1`; row contents are unchanged (ids 1-4).

**Dependents checked:** `ct_hourly_cron` registration (`inc/admin/main.php`), `switch_theme` /
`after_switch_theme` hooks (`inc/functions/main.php`), every `created`/`updated` writer for `wp_ct_order`
(front-end defaults, hotel/tour submit handlers, WC bridge, admin edit), the P2-2 `ct_db_table_exists()` helper,
and the admin order list filters (they read `created` but do not write it).

**Verification:** `php -l` on the 7 touched files, 0 failures on PHP 8.3.14 and 8.4.0. Probe
`ct_p24_cron_probe.php` (30 assertions, ALL PASS): schedules one future event when missing; a second call is a
no-op; three duplicates collapse to the earliest single event and the operation is idempotent; the cleanup
cancels only the old unpaid pending deposit order (recent, paid, zero-deposit and non-pending orders untouched);
exactly one prepared `UPDATE` runs with no placeholder left; no DB error; the cutoff follows `Asia/Riyadh`
(+3h vs UTC) and is restored afterwards; with the table renamed away the function returns without any query and
no DB error; table/cron/timezone/throw-away rows restored. 14-URL sweeps on 8.3 and 8.4 match the P2-3 baseline
(body sizes and the same known vendor/404 notices). Details `verification.md 6o`.

**Not exercised:** a real WP-Cron spawn loop (the action was called directly) and an actual non-UTC production
site (simulated with the `timezone_string` option).

**Rollback:** code only. Restore `date('Y-m-d H:i:s', strtotime('-30 minutes'))` and the concatenated `UPDATE`,
remove the `ct_db_table_exists()` guard and the `init` hook, restore the old `ct_after_switch_theme()` body, and
revert the four `created`/`updated` writes to `date()`. No DB change.

**Status:** applied. **STOP for review** before P2-5.



## P2-5 - Session / bootstrap + currency rates (2026-10-29)

**Task:** P2-5 as approved: start the PHP session from a proper hook, guard it with `session_status()`, harden the
session cookie (`HttpOnly`/`SameSite`), drop `@` suppression, and remove/gate the dead currency API while caching
rates in a transient.

**Files:**

| File | Change |
|---|---|
| `functions.php` | removed the file-scope `if (!session_id()) { @ob_start(); @session_start(); }` block; new `ct_start_session()` (hooked `init` priority 1) checks `session_status()`/WP-Cron/`headers_sent()`, sets cookie `path`, `domain`, `secure` (HTTPS only), `httponly`, `samesite=Lax`, then calls `session_start()` without `@`; new `ct_get_url_cookie_path()` / `ct_get_site_cookie_path()` / `ct_get_site_cookie_domain()` derive the path from the site URL (`COOKIEPATH`, which WordPress computes from the `home` option, with a `home_url()`-path fallback) so a subdirectory install gets `/wordpress/` and a domain-root install gets `/` - nothing is hard-coded; `_action_fw_flash_message_backend_prepare()` (previously on `plugins_loaded`, a hook a theme never reaches) now runs on `init` priority 2 and delegates to `ct_start_session()`; its unconditional `ob_start()` was removed |
| `simple-php-captcha.php` | both standalone `@session_start()` calls replaced with `session_status() === PHP_SESSION_NONE && ! headers_sent()` + plain `session_start()` (direct `?_CAPTCHA` requests still work without WordPress loaded) |
| `inc/functions/currency.php` | new `ct_get_currency_exchange_rate()` resolves a rate via the `ct_currency_exchange_rate` filter, the `ct_currency_rates` transient, `wp_ct_currencies.exchange_rate` (only when `from` is the default currency), then an opt-in remote provider (`ct_currency_remote_rates_enabled`, default off); bundled dead remote calls moved to `ct_currency_fetch_remote_rate()` (HTTPS, 5s timeout, provider filter) and only run when enabled; `ct_currency_converter()` keeps its signature but delegates (same code returns the amount unchanged); new `ct_flush_currency_rates_cache()`; `ct_init_currency()`/`ct_get_user_currency()` validate `selected_currency` from `$_GET`/`$_COOKIE`/user meta/session against enabled `site_currencies` (raw cookie/meta values were trusted and `array_key_exists()` could throw on a missing option); `ct_get_currency_symbol()` now tolerates a missing table (fresh install before `admin_init`) and matches codes case-insensitively; the preference cookie now uses the same site-URL `path`/`domain` helpers and is `HttpOnly`/`SameSite=Lax`/`secure`-on-HTTPS, sent only when headers are not yet sent; `@$amount *= $exchange_rate` replaced by `(float)` multiplication |
| `inc/admin/currencies-admin-panel.php` | `ct_flush_currency_rates_cache()` after a currency is deleted or updated so the transient cannot serve a stale rate |

**Behaviour impact:**
- The session is no longer started while `functions.php` is being included. It starts on `init`, before any theme
  output, so the cart/captcha/flash-message code keeps working (verified with the P0-4 hotel/tour cart AJAX probe).
- The session cookie path is no longer PHP's default `/`: it follows the site URL. On this subdirectory install it is
  `/wordpress/`; a production install at a domain root gets `/` (WordPress `COOKIEPATH`, computed from the `home`
  option, with a `home_url()`-path fallback). The cookie also gains `HttpOnly; SameSite=Lax`, and `Secure` on HTTPS.
  Because `/wordpress/` is more specific than an old `path=/` cookie, the longer path wins; a visitor with a
  pre-change session may lose an in-progress cart once.
- WP-Cron requests no longer create session files. CLI/`wp-cli` requests still start a session (the CLI probes rely
  on `$_SESSION`); a request that already sent headers skips session start instead of emitting a suppressed warning.
- Multi-currency: this site enables `usd` + `eur` with an empty `wp_ct_currencies` table. Before, `ct_currency_converter()`
  returned `0.0` (dead HTTP API) and switching to EUR zeroed every price; now with no rate the multiplier is `1`, so
  default-currency amounts are shown. Admins must add an `exchange_rate` for each extra currency in
  **wp-admin → Currencies** (or return a rate from `ct_currency_exchange_rate`); the option values in
  `site_currencies` are enable flags, not rates.
- Remote currency APIs stay available but are off by default: `add_filter( 'ct_currency_remote_rates_enabled', '__return_true' )`.
  Successful remote/DB rates are cached in one `ct_currency_rates` transient for `DAY_IN_SECONDS` and cleared on
  currency save/delete.
- Invalid/unknown currency codes in the URL, cookie, user meta **or restored session** now fall back to the default
  currency instead of being stored in the session (a stale/tampered session value also drops the cached rate and
  symbol); the `EUR`/`eur` case is normalized with `sanitize_key()`.
- No schema change; `wp_ct_currencies` is only read (and the probe's temporary `eur`/`gbp` rows were removed).

**Dependents checked:** `ct_currency_converter()` callers (2 in `ct_init_currency`, 1 in `ct_price`),
`ct_get_user_currency()`/`ct_get_currency_symbol()`/`ct_is_multi_currency()`/`ct_get_def_currency()`, the header
currency switcher (`inc/functions/widget.php`) and the currency admin save/delete handlers; every
`$_SESSION['exchange_rate']`/`currency_symbol` reader; the captcha endpoints (`functions.php` captcha helpers and
`simple-php-captcha.php`); the `ct_start_session()` hook order (`init` 1 then the legacy flash callback at 2);
and the P2-4 `wp_doing_cron()` path.

**Verification:** `php -l` on all 186 in-scope files, 0 failures on PHP 8.3.14 and 8.4.0. Probe
`ct_p25_probe.php` (50 assertions, ALL PASS): session active after `init`; cookie params report
`path=/wordpress/`, `httponly=true`, `samesite=Lax`, `secure=false`; the path helper equals `COOKIEPATH`, and the
URL-path fallback returns `/` for `https://example.com` and `/shop/` for `https://example.com/shop` (with or without
a trailing slash), i.e. production root `/` vs subdirectory `/wordpress/`; real HTTP response sets
`PHPSESSID=...; path=/wordpress/; HttpOnly; SameSite=Lax`; no file-scope session start / `@session_start` /
`@ob_start` / `@$amount` left; same currency returns the amount unchanged; unknown rate falls back to 1 with no
HTTP call and no cache entry; a DB row (`eur`, 0.85) is used, cached (`usd_eur` transient) and multiplied correctly;
the filter override (1.5) wins; the opt-in remote provider makes exactly one mocked HTTP call, returns 0.9 and is
cached; a zero DB rate falls back to 1; `ct_init_currency()` accepts `EUR` (case-insensitive), stores the DB rate
and symbol, rejects `<script>` GET and SQL-ish cookie values to `usd`, accepts a valid cookie; `ct_price(100)` renders
`€85.00`; the real HTTP `?selected_currency=eur` request returns 200 and sets `selected_currency=eur; ...; HttpOnly;
SameSite=Lax`; headers-sent and WP-Cron guards refuse to start a session; no theme notices. A separate
`ct_p25_missing_table.php` run (currencies table renamed away, 4 assertions) confirms the symbol/rate helpers return
`false`/`1.0` with no DB error (fresh-install path). `ct_p25_captcha_http.php` (7 assertions) generates a captcha,
sends the session ID to the direct `simple-php-captcha.php?_CAPTCHA` URL and gets a real PNG (200, `image/png`,
PNG signature, no warning). The P0-4 cart probe still
passes (hotel 3000, tour 600). 14-URL sweeps on 8.3 and 8.4 match the P2-4 body sizes exactly and show the same
known Redux/`archive-tour.php`/`template-functions.php` notices. DB unchanged (orders 4, hotel bookings 2, tour
bookings 2, vacancies 2, reviews 0, currencies 0, service bookings 0; markers `2.0`; exactly one `ct_hourly_cron`).
Details `verification.md 6p`.

**Review follow-up (2026-10-29):** the cookie path/domain were called out for review. They were already derived from
WordPress (`COOKIEPATH`/`COOKIE_DOMAIN`), but the implementation now makes that explicit and shared:
`ct_get_url_cookie_path()`, `ct_get_site_cookie_path()` and `ct_get_site_cookie_domain()` were added to
`functions.php`, the session and `selected_currency` cookies both use them, and the hard-coded `/` fallback was
replaced by a `home_url()`-path fallback. `ct_p25_probe.php` grew from 44 to 50 assertions (root-domain `/`,
subdirectory `/shop/`, and helper-vs-`COOKIEPATH` equality); lint and both 14-URL sweeps were re-run unchanged, and
the DB row counts/markers are unchanged.

**Not exercised:** a production HTTPS server (`secure` flag), a browser with a pre-existing `path=/` session cookie,
and a live remote currency provider (the bundled ones are dead; mocked with `pre_http_request`).

**Rollback:** code only. Restore the file-scope session block in `functions.php` and remove `ct_start_session()` /
the `init` hooks, restore the two `@session_start()` lines in `simple-php-captcha.php`, restore the old
`ct_currency_converter()` / `ct_init_currency()` / `ct_get_user_currency()` bodies (or keep the new functions and
just remove the DB/transient path), remove the two `ct_flush_currency_rates_cache()` calls, and delete the
`ct_currency_rates` transient. No DB change.

**Status:** applied. **STOP for review** before P2-6.

## P0-9 residual + `blog_header_conetent` typo - follow-up (2026-10-29)

**Task:** the two small decisions approved after the P2-5 review: fix the latent reflected XSS in the Flight Page
template, and fix the misspelled Redux option key.

**Files:**

| File | Change |
|---|---|
| `flight.php` | replaced the inline `$_REQUEST` concatenation with `ct_get_flight_iframe_url( $_REQUEST )`; the iframe `src` is now printed with `esc_url( $url )` instead of raw `echo $url` |
| `inc/functions/template-functions.php` | new `ct_get_flight_iframe_url( $request )` builds the Amadeus URL with `http_build_query()` from an allow-listed parameter set: `adults` via `absint` (min 1), `flightType` allow-listed to `OneWay`/`RoundTrip`, `from_code`/`to_code` normalised to 3 uppercase letters, dates validated with `strtotime()` and formatted `d/m/Y`, cabin allow-listed to `Y`/`W`/`C`/`F` (the form sends `CabinClasses`; legacy `CabinClass` is accepted as a fallback). Empty parameters (`CabinClass=`, `ReturnDate=`) are preserved. Non-scalar/array request values are ignored. Also fixed the `blog_header_conetent` typo in `ct_get_header_content()` to `blog_header_content` (matches `redux-framework/config.php:692`) |

**Behaviour impact:**
- A Flight Page visitor can no longer inject markup through `flightType`, the airport codes or the dates; unexpected
  values fall back to `OneWay`/empty fields instead of reaching the URL.
- The cabin-class selection now reaches Amadeus: the search form has used `CabinClasses` while the template read the
  singular `CabinClass`, so the field was previously always empty. This is a small functional fix, not just escaping.
- Blog/archive headers now read the option the Redux panel actually saves. On this install
  `blog_header_content` is empty, so no visible change; a site that has filled it will now show that header on archive
  pages instead of falling through to the generic header content.
- `flight.php` still echoes `$header_content` raw at line 27, exactly as before this fix; that output is outside the
  approved `49-57` residual and was not changed. No other `$_REQUEST` read remains in `flight.php`.

**Verification:** `ct_flight_probe.php` 28/28 PASS on PHP 8.3.14 and 8.4.0, covering the base URL, a full RoundTrip
URL, the `CabinClasses`/legacy `CabinClass` paths, invalid cabin, hostile `flightType`/airport codes (no `<`, `>`,
`"` or `'` left in the URL), invalid/array dates, array `adults`, source assertions (helper used, `esc_url` present,
raw `echo $url` and inline `$_REQUEST[` gone, typo gone) and no theme notices. Lint: 186 in-scope files, 0 failures
on 8.3.14 and 8.4.0. Both 14-URL sweeps are byte-identical to the P2-5 baseline (same body sizes and known issue
set). Details `verification.md 6q`.

**P3-1 audit correction (same date):** the deletion list was re-checked against the current tree.
- `Ali/Helper.php` is **included** by `utility-functions.php:2`; it is dead functionality (no `Ali\Helper` callers)
  but not an unreferenced file. It must not be deleted without removing that include. `ct_user_register` stays per D8.
- `js/infobox - Copy.js` / `js/infobox.min - Copy.js` are byte-identical to their originals; the other "duplicates"
  (`css/archive-hotel.php`, `custom_style_1.php`, `2vacancies`, `loop-list_old.php`) are **stale copies, not
  byte-identical** - deletion rationale is "not included/referenced", not "identical".
- Everything else in the P3-1 list remains a candidate pending per-file approval; no file was deleted. `autofill.zip`
  actually holds a stale `footer.php` (13,668 bytes), and `error_log` is a 1.8 KB August-2025 production log
  (captcha `mt_rand()` fatals) that is web-accessible under the theme URL.

**Rollback:** restore the inline `$_REQUEST` block in `flight.php` and remove `ct_get_flight_iframe_url()`; restore
the `blog_header_conetent` spelling in `ct_get_header_content()`. Code only, no DB change.

**Status:** applied. **STOP for review** before the next task.

## P3-1 - Safe deletion group (2026-10-30)

**Task:** user approved the full safe deletion group after the P3-1 review. No other deletion candidate was touched.

**Pre-delete check:** repo-wide grep for each path/filename found no live references. The only hits were the
intentionally commented `require` lines (`functions.php` for `inc/core/model.php`,
`inc/functions/main.php` for `widget-tag-cloud.php`) and documentation. The live root `archive-hotel.php`,
`inc/frontend/custom_style.php`, `templates/loop-list.php` and `inc/admin/hotel/vacancies-admin-panel.php` were
confirmed present and were **not** touched.

**Deleted (14 files + the now-empty `inc/core/` directory):**

| Path | Bytes |
|---|---:|
| `inc/core/admin-notices.php` | 3,952 |
| `inc/core/class.metabox.php` | 282 |
| `inc/core/class.template.php` | 2,849 |
| `inc/core/model.php` | 30,132 |
| `inc/admin/hotel/2vacancies-admin-panel.php` | 31,668 |
| `inc/frontend/custom_style_1.php` | 9,028 |
| `css/archive-hotel.php` | 34,171 |
| `templates/loop-list_old.php` | 5,844 |
| `single-tour.php.bak` | 51,552 |
| `js/infobox - Copy.js` | 22,948 |
| `js/infobox.min - Copy.js` | 8,728 |
| `autofill.zip` | 3,334 |
| `error_log` | 1,864 |
| `inc/functions/widget-tag-cloud.php` | 5,841 |

**Backup / rollback:** every file was copied with its SHA-256 and size into
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p31_safe_backup_20261030` (`manifest.json` inside). Restore the tree
from that folder (recreate `inc/core/`), then lint. No database change.

**Left in place deliberately:** `twitter/` (vendor bundle, separate approval), `ct_wp_title` / `ct_wp_title_old`
(function removal, separate change), `Ali/Helper.php` (included by `utility-functions.php:2`; removing it requires
removing that include), and `ct_user_register` (decision D8). The two commented `require` lines that pointed at the
deleted `inc/core` / `widget-tag-cloud` files remain because D11 says commented code is not deleted; they are now
stale references and need explicit approval to retire.

**Verification:** `php -l` over the remaining **177** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0. Both
14-URL sweeps are byte-identical to the pre-deletion baseline (same body sizes and known issue set). DB unchanged
(orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0, service bookings 0; markers
`2.0`). Details `verification.md 6r`.

**Status:** safe group applied. P3-1 remains **partial** (twitter, `ct_wp_title*`, optional `Ali/Helper` cleanup
pending). **STOP for review.**

## P3-1 - Remaining dead code (2026-10-30)

**Task:** close the P3-1 leftovers after explicit approval (option 1: all three + comment cleanup).

**Changes**
- Deleted `twitter/index.php`, `twitter/lib/tmhOAuth.php`, `twitter/lib/tmhUtilities.php`; the `twitter/` directory
  was removed. Repo-wide grep found no references outside the bundle itself and vendor/doc files.
- Removed `ct_wp_title()` and `ct_wp_title_old()` from `inc/functions/template-functions.php` (no callers; the
  header function list was updated too).
- Removed `include 'Ali/Helper.php';` from `utility-functions.php:2` and deleted `Ali/Helper.php`; the `Ali/`
  directory was removed. No `Ali\Helper` / `Helper::` / `new Helper` call exists outside vendor code.
- Updated the two intentionally commented `require` lines so they carry a “removed in P3-1” note:
  `functions.php:119` (`inc/core/model.php`) and `inc/functions/main.php:14` (`widget-tag-cloud.php`).
  The code stays commented per D11.
- Updated the stale `functions.php` comment that said the legacy `wp_title` filters were removed in P2-1; they were
  actually removed now, in P3-1.

**Security:** `twitter/index.php` contained hardcoded Twitter consumer key/secret and access-token values. Deleting
the file removes the exposure from the theme, but the credentials must still be **revoked/rotated** in the Twitter
developer console - deletion does not invalidate them.

**Rollback:** copy the eight backed-up files from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p31_remnants_backup_20261030` (`manifest.json` has SHA-256/size data),
then lint. `template-functions.php`, `utility-functions.php`, `functions.php` and `inc/functions/main.php` are the
modified files; the rest are the deleted `twitter/` + `Ali/` files. No DB change.

**Verification:** `php -l` over **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0 (177 before this
step). Both 14-URL sweeps are byte-identical to the pre-deletion baseline (same body sizes and known issue set; the
`template-functions.php` null-property notices moved from L1414/1417/1420 to L1315/1318/1321 because the removed
`wp_title` functions shortened the file). No references to `ct_wp_title`, `Ali/Helper`, `tmhOAuth` or `tmhUtilities`
remain outside documentation. DB unchanged (orders 4, hotel 2, tour 2, vacancies 2, reviews 0, currencies 0, service
bookings 0; markers `2.0`). Details `verification.md 6s`.

**Status:** P3-1 **DONE**. `ct_user_register` remains per D8; `inc/plugins/*.zip` remains (TGM references);
`utility-functions.php` stays loaded although its `customPagination()` / `customLog()` have no callers (future
cleanup, not approved here). **STOP for review** before P2-6.

## P2-6 - Template loader / 404 (2026-10-31)

**Task:** finish the template-loader/404 hardening deferred from P1-5.

**Files**

| File | Change |
|---|---|
| `inc/functions/template-functions.php` | `ct_show404()` validates/loads the custom page, sets 404 state, restores the main query on shutdown; added `ct_restore_404_query()`; null guards in `ct_get_header_image_src()` and `ct_breadcrumbs()` |
| `inc/functions/functions.php` | `ct_template_chooser()` keeps 404 templates and only returns non-empty search templates |
| `archive-tour.php` | `paginate_links()` result coalesced to `''` |
| `inc/frontend/hotel/functions.php` | same pagination guard |
| `inc/frontend/tour/functions.php` | same pagination guard |

**Change**
- `ct_get_template()` already checked `locate_template()` before `include` (P1-5), so it was left unchanged.
- `ct_show404()` no longer assigns `null` and then leaks a replacement `$wp_query`. It:
  validates `404_page` with `absint()` and requires a published `page`; builds a `WP_Query` with `page_id`,
  `post_status=publish`, `no_found_rows`; calls `$wp_query->set_404()`, `status_header(404)` and
  `nocache_headers()`; returns `get_page_template()` only when non-empty; and falls back to the original 404
  template for invalid IDs, no posts or no template.
- The original `$wp_query`/`$post` are saved in `$GLOBALS['ct_404_original_query']` /
  `$GLOBALS['ct_404_original_post']`; `ct_restore_404_query()` is hooked to `shutdown` priority 999 and restores
  them after the page template has rendered. `the_post()` + `rewind_posts()` still populate `$post` before
  `get_header()`, so a selected page's header image/SEO metadata render correctly.
- `ct_template_chooser()` now returns immediately for `is_404()`, so invoice/wishlist routing cannot replace a
  selected custom 404 template. Search routing stores `locate_template()` in a variable and returns it only when
  non-empty; a missing file falls through to the normal search template.
- `ct_get_header_image_src()` only reads `$post->ID` when `$post` is a `WP_Post`; `$post_id` is normalized with
  `absint()` (existing `'hotel'`/`'tour'`/`'blog'`/`'shop'` call sites keep their archive/shop fallbacks).
- `ct_breadcrumbs()` derives the archive post type from `$post` when available, otherwise from
  `get_query_var('post_type')`, and forces a string; `/faq/` and other no-post archives no longer emit
  `Attempt to read property "post_type" on null`.
- `paginate_links()` is coalesced with `?? ''` before `str_replace()` in the three live renderers, removing the
  PHP 8.1+ `Passing null to parameter #3` deprecation.

**Security / behaviour:** no new capability, nonce, DB or schema change. Invalid/deleted `404_page` values now
fail closed to the theme 404 template instead of mutating the main query. The custom 404 page still returns HTTP
404 while rendering the chosen page.

**Dependents checked:** `functions.php` (filter registration), `inc/functions/main.php` (`template_include` hook),
`404.php`, `page.php`, `header.php`, `archive.php`, `archive-hotel.php`, `archive-tour.php`,
`inc/frontend/{hotel,tour}/functions.php`, `templates/invoice.php`, `templates/wishlist.php`, and the URL/header
helpers in `template-functions.php`. No caller of `ct_show404()`/`ct_template_chooser()` outside the existing
filters.

**Verification:** `php -l` over **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0.
`ct_p26_probe.php`: **29/29 PASS** on both versions (missing template, empty/invalid/valid `404_page`, 404 state,
query/post save+restore, header/breadcrumb null guards, 404 template chooser guard, pagination source guards,
default HTTP 404, custom HTTP 404 with page content, option restore). Both 14-URL in-process sweeps retain the
baseline body sizes (40740/63723/60466/39894/78390/72060/25768/40712/25760/25792/40740/40740/40740/50992) and
now report **9 issues per URL**, all Redux/core vendor messages; `/faq/` dropped from 13 to 9 and `/tour/` from
10 to 9. The pre/post HTTP A/B is identical on 13 URLs; `?s=cairo&post_type=hotel` shrank by 488 B because the
three breadcrumb warnings disappeared. DB unchanged (orders 4, hotel bookings 2, tour bookings 2, vacancies 2,
reviews 0, currencies 0, service bookings 0; markers `2.0`; `404_page` restored to empty). Details
`verification.md §6t`.

**Backup / rollback:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p26_backup_20261031` contains the five
pre-change files with SHA-256/size data (`manifest.json`). Restore those five files and lint. The applied copies
were also snapshotted in `…\ct_p26_modified_20261031` for the A/B check. Code-only; no DB change.

**Status:** P2-6 **DONE**. **STOP for review** before P3-2.

## P3-2 - Conditional loading (2026-11-01)

**Task:** load admin list tables only in wp-admin and the booking engine only where it is needed, without
dropping AJAX handlers or WP-Cron. No deletions and no DB/schema changes.

**Change (4 files):**
- `functions.php`: `inc/admin/main.php` is wrapped in `if (is_admin())`. `inc/frontend/main.php` now loads when
  `! is_admin() || wp_doing_ajax() || ct_is_theme_order_admin_screen()`.
- `inc/functions/functions.php`: added `ct_is_theme_order_admin_screen()`. It returns true only for the matching
  pair `edit.php?post_type=hotel&page=orders` or `edit.php?post_type=tour&page=tour_orders` (the tour submenu slug
  is **`tour_orders`**, not `orders`); `page`/`post_type` must be strings and are sanitized with
  `sanitize_key( wp_unslash() )`. The function also moved here from `inc/admin/main.php`:
  `ct_order_remove_pending_order()`.
- `inc/functions/main.php`: registers `add_action( 'ct_hourly_cron', 'ct_order_remove_pending_order' )`.
- `inc/admin/main.php`: removed the moved callback and its old `ct_hourly_cron` registration; both were replaced
  by a comment pointing at the new location.

**Why:** `admin-ajax.php` reports `is_admin() === true`, so both bundles still load there: the admin AJAX handlers
(`get_review_rating_fields`) and the front-end booking handlers (hotel/tour cart, checkout, wishlist). The hotel
and tour order screens need `CT_Hotel_Order`, `ct_order_default_order_data()` and `ct_order_insert_formats()`, so
they keep the front-end bundle via `ct_is_theme_order_admin_screen()`. WP-Cron (`wp-cron.php`) is **not** an
admin request, so the cleanup callback now lives in an always-loaded functions file instead of `inc/admin/main.php`.

**Security / behaviour:** no new capability, nonce, role, option, DB or schema change. Non-string
`post_type`/`page` query values cannot trigger a type error; they simply fail the order-screen check. Regular
wp-admin pages no longer define the booking model or register front-end AJAX hooks; front-end pages no longer load
the admin list-table classes.

**Dependents checked:** `CT_Hotel_Order` and the order helpers in `inc/frontend/main.php` (order edit screen);
`CT_Hotel_Order_List_Table`, `CT_Tour_Order_List_Table`, vacancy/review/currency list tables (regular admin);
`ct_hotel_get_room_list()` (`inc/admin/hotel/main.php`, called from `inc/frontend/hotel/ajax.php:543`);
`ct_review_calculate_rating()` (`inc/admin/hotel/reviews-admin-panel.php`, called from
`inc/functions/functions.php:1273`); all `wp_ajax_*` registrations; `ct_hourly_cron` scheduling and cleanup.

**Verification:** `php -l` over **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0.
`ct_p32_probe.php` PASS on both versions in 7 contexts (front end, admin, admin-ajax, cron, hotel order screen,
tour order screen, hostile array query). `ct_p32_order_render_probe.php`: **8/8 PASS** on both versions (real order
1 renders the hotel-order edit form, no DB error, no theme notice); `ct_p32_tour_order_render_probe.php`: **12/12
PASS** on both versions (real tour order 2 edit + add screen at `page=tour_orders`, no DB error, no theme notice).
The P2-4 cron probe is **30/30 PASS** on both versions
(single schedule, dedupe, site-time cutoff, prepared cleanup) and the P2-3 list/render probes still pass. Both 14-URL sweeps retain the
baseline body sizes and **9 issues per URL** (all Redux/core vendor). DB unchanged: orders 4, hotel bookings 2,
tour bookings 2, vacancies 2, reviews 0, currencies 0, service bookings 0; markers `2.0`. Details
`verification.md §6u`.

**Backup / rollback:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p32_backup_20261031` contains the four
pre-change files plus `manifest.json`. Restore those four files and lint. Code-only; no DB change.

**Status:** P3-2 **DONE**. **STOP for review** before P3-3 (asset hygiene).

## P3-3 - Asset hygiene: inline JS/CSS (2026-11-02)

**Task:** escape every dynamic value written inside an inline `<script>` block, stop printing raw
theme-option CSS, and attach the theme-option CSS through WordPress instead of echoing a second
`<style>` element in `wp_head`. No deletions, no DB/schema/option changes, no new capability.

**Change (19 files):**
- `inc/functions/template-functions.php`: added `ct_js_encode()` (uses `wp_json_encode()` with
  `JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT` so a title/URL cannot terminate the
  script element), CSS value sanitizers (`ct_sanitize_css_color`, `..._length`, `..._font_family`,
  `..._keyword`, `..._position`, `..._size`, `..._font_weight`, `..._url`) and
  `ct_sanitize_inline_css()` / `ct_sanitize_inline_js()`. `ct_get_custom_css()` now neutralises
  `</style` in stored custom CSS. `ct_inline_script()` now adds the custom JS through
  `wp_add_inline_script('ct_theme_script', ...)` with `</script` neutralised.
- `inc/frontend/custom_style.php`: theme-option fonts/colours/backgrounds are sanitised against
  whitelists; the generated rules are attached with `wp_add_inline_style('ct_style_main', ...)`.
  The commented-out body rule is still commented out.
- `functions.php`: `ct_load_custom_styles` moved from `wp_head` priority 99 to
  `wp_enqueue_scripts` priority 99 so `wp_add_inline_style()` can attach to the registered
  stylesheet.
- `archive-hotel.php`, `archive-tour.php`, `single-hotel.php`, `single-tour.php`,
  `inc/shortcode/shortcodes.php`: map/date/price values now use `ct_js_encode()` for strings/URLs,
  `(int)`/`(float)` for numbers, and `esc_js()` for translated alert text. Apostrophe pre-escaping
  (`str_replace("'", "\'", ...)`) was removed because JSON encoding handles it. `single-hotel.php`
  and `single-tour.php` no longer pre-escape the JS-only `$titele` with `esc_html()`.
- `contact.php`, `templates/template-home.php`, `templates/template-home-elementor.php`: locale is
  emitted with `ct_js_encode()`.
- `archive-visa.php`, `inc/widgets/blog_search_form.php`: translated strings inside JS strings use
  `esc_js()`; the widget's leftover `console.log()` was removed.
- `templates/hotel/checkout.php`, `templates/tour/checkout.php`: alert strings use `esc_js()`
  (the redundant `esc_html__()` wrapper was removed).
- `templates/map.php`: centre coordinates are cast to float and guarded; the existing string
  fields remain escaped with `esc_js()`.
- `templates/template-login.php`: the hero background URL is emitted with
  `ct_sanitize_css_url()` inside a quoted CSS `url()`.
- `inc/admin/hotel/reviews-admin-panel.php`: the select2 placeholder uses `esc_js()`.
- `inc/lib/multiple_sidebars.php`: the admin sidebar AJAX URL is emitted with
  `esc_js(admin_url('admin-ajax.php'))` instead of raw `site_url()`.

**Security / behaviour:** a post title/URL/description containing `</script>`, quotes, ampersands
or angle brackets can no longer break out of an inline script; theme-option CSS values containing
`</style>`, `;`, `{`, `}` or comments are dropped instead of printed. The custom CSS/JS options are
still admin-controlled and are printed only after `</style`/`</script` neutralisation. The default
`enable-custom-styles=false` path still emits no option CSS. Enabling custom styles now produces a
single `ct_style_main-inline-css` block instead of a second `<style>` in `wp_head`.

**Dependents checked:** every `<script>` and `<style>` block in the in-scope theme files (vendor
bundles excluded); `ct_theme_script` registration/footer loading; `ct_style_main` registration in
`ct_enqueue_scripts()`; `ct_get_custom_css()` callers; hotel/tour archive, single, shortcode map and
checkout templates; login/contact/visa/widget templates; P3-2 order-screen loading.

**Verification:** `php -l` over **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0.
- `ct_p33_style_probe.php`: **32/32 PASS** on both versions (colour/length/font/size/position/
  weight whitelists, JSON hex encoding, inline `</style`/`</script` neutralisation, rendered
  `ct_style_main` and `ct_theme_script` data).
- `ct_p33_css_render_probe.php`: **8/8 PASS** on both versions with custom styles enabled and
  hostile option values; the valid sticky colour survives, the hostile header/size values are
  dropped, the custom JS is escaped and no raw style/script breakout is present.
- `ct_p33_js_render_probe.php`: **PASS** for hotel archive, single hotel, tour archive and single
  tour on both versions; an injected `</script><script>alert(1)</script>` title is rendered as
  `\u003C\/script\u003E` in the map JSON, with no raw script breakout.
- `ct_p33_shortcode_probe.php`: **PASS** for `[hotels]` and `[tours]` map output on both versions.
- `ct_p33_banner_probe.php`: **4/4 PASS** on both versions; a hostile banner colour is dropped and
  a valid colour is kept.
- `ct_p33_sidebar_probe.php`: **PASS** on both versions with a hostile `site_url` filter; the
  sidebar AJAX URL is escaped and no raw script breakout appears.
- P3-2 order-screen regression probes still pass: hotel **8/8**, tour **12/12** on both versions.
- Both 14-URL sweeps (`ct_p26_sweep.ps1`, `E_ALL`): **9 issues per URL**, all Redux/core vendor.
  Body sizes are unchanged on the 10 non-map URLs; the four map URLs grow by the expected JSON
  escaping: hotel/single hotel **+397 B**, tour/single tour **+345 B** (e.g. hotel 63723 -> 64120,
  single hotel 78390 -> 78787, tour 60466 -> 60811, single tour 72060 -> 72405). No theme notice.
- Metrics: 52-67 queries and ~0.88-0.91 s in-process render time on the five representative URLs;
  no query-count increase (home was 52 after the change versus 54 on the pre-change sample, while
  hotel/tour/single counts were unchanged). TTFB samples stayed in the same 0.23-0.33 s range.
- DB unchanged: orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0,
  service bookings 0; `ct_db_version=2.0`, `ct_db_schema_version=2.0`.

**Backup / rollback:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p33_backup_20261102` holds the
pre-change copies of the first 13 changed files plus `manifest.json`; `rollback_notes.md` records the
exact original snippets for the six additional files changed afterwards. The post-change snapshot is
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p33_modified_20261102` (19 files + hashes). Restore the
13 files and reverse the six snippets in `rollback_notes.md`, then lint. Code-only; no DB change.

**Out of scope / follow-up:** raw `the_title()` output in ordinary HTML headings (for example
`single-hotel.php` and `single-tour.php`) is not an inline-JS value and was not changed here; it
remains an open escaping item for a separate task. P3-3 only fixed titles read into map/JS data.

**Status:** P3-3 **DONE**. **STOP for review** before P3-4 (i18n/consistency).

## P3-4 - i18n/consistency (2026-11-03)

**Task:** make theme-owned translation calls use the `citytours` text domain, remove the stray BOM/header
output, confirm short tags are absent, and close the remaining obvious output-escaping gaps found by the
P3-4 scan. No deletions, no DB/schema/option changes, no new capability. Vendor bundles, WooCommerce
templates and `ct-booking` are out of scope.

**Change (18 files):**
- **Text domains** - replaced active wrong or missing domains:
  - `header.php`: `ct` -> `citytours` (2 calls).
  - `functions.php`: menu labels `header-menu` / `footer-menu` -> `citytours`; added `citytours` to
    the three registration CAPTCHA error strings. The commented `tour-hotel` / `hotel-menu` lines stay
    commented.
  - `inc/admin/hotel/orders-admin-panel.php`, `inc/admin/tour/orders-admin-panel.php`: `ct` -> `citytours`
    (4 calls each).
  - `inc/frontend/tour/ajax.php`, `templates/loop-list.php`, `inc/functions/metaboxes.php`: `trav` ->
    `citytours` (1 / 3 / 22 calls).
  - `inc/functions/custom-post-types.php`: `textdomain` / `text_domain` -> `citytours` in the active
    visa/country taxonomy labels; the two commented `parent_item` lines stay commented.
  - `utility-functions.php`: `robin` -> `citytours` (3 pagination strings).
  - `inc/admin/admin_pages/install-demos.php`: added `citytours` to three previously domain-less calls.
  - `inc/woocommerce/woocommerce.php`: added `citytours` to the one theme-owned meta-box label; all
    WooCommerce-domain strings and templates remain unchanged. The integration switch stays off.
- **File header / short tags** - `header.php`: removed the UTF-8 BOM. The response now starts with
  `<!DOCTYPE html>` instead of `?<!DOCTYPE html>`. Full in-scope scan: 0 BOM, 0 short open tags,
  0 short echo tags.
- **Escaping** (targeted, non-HTML values only):
  - `archive-hotel.php`: district name passed through `esc_html()` inside the translated title.
  - `archive-tour.php`: tour-type name passed through `esc_html()`.
  - `contact_info.php`: phone number in the `tel:` attribute and text, and work-time text, escaped.
  - `flight.php`: header content now uses `wp_kses_post()` instead of raw output.
  - `single-hotel.php`: date placeholders/`data-date-format`, `date_from` / `date_to` values and the
    cart form `action` escaped; review-field labels escaped.
  - `inc/frontend/hotel/cart.php`: row keys/room IDs escaped; service ID cast with `absint()`; the
    `$_REQUEST` service quantity is `wp_unslash()` + `sanitize_text_field()` before `esc_attr()` output.
  - `inc/functions/widget.php`: contact phone/email/note and icon class escaped.
  - `inc/admin/hotel/orders-admin-panel.php`, `inc/admin/tour/orders-admin-panel.php`: related-order
    edit URL escaped with `esc_url()`.
  - `inc/admin/admin_pages/install-demos.php`: plugin class/image/name/version, installed version and
    system-status title/note escaped (`wp_kses_post()` for the intentionally marked-up note); TGM action
    buttons remain intentional HTML.

**Security / behaviour:** active theme strings now resolve through `citytours`; on the Arabic site the
header fallback labels now translate (`Home` -> `الرئيسية`, `Configure` -> `تهيئة`), which is the intended
i18n effect. Hostile option/widget/request values can no longer inject attributes or script through the
touched outputs. No capability, nonce, role, option, DB or schema change. Raw `the_title()` output in
ordinary HTML headings remains a separate open item (not silently folded into this task).

**Dependents checked:** all in-scope translation calls (`token_get_all()` audit); `header.php` fallback
menus; the two order panels; tour AJAX; hotel/tour loop templates and metabox labels; country/visa
taxonomy labels; pagination helper; install-demos admin page; optional WooCommerce integration;
contact-info template/widget; hotel cart; single-hotel date/cart/review blocks; flight page; P3-2
conditional loading and P3-3 asset paths.

**Verification:** `php -l` over **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0.
- `ct_p34_static_probe.php`: **7/7 PASS** on both versions (173 files, 0 BOM, 0 short open/echo tags,
  0 missing/ unexpected domains, `header.php` starts with `<?php`).
- `ct_p34_escape_probe.php`: **8/8 PASS** on both versions with hostile contact/widget values; no raw
  `<script>` and the expected escaped output.
- Text-domain spot check under locale `ar`: `Home` -> `الرئيسية`, `Configure` -> `تهيئة`.
- P3-2 regression: hotel order **8/8 PASS**, tour order **12/12 PASS** on both versions.
- P3-3 regression on both versions: style **32/32**, CSS render **8/8**, banner **4/4**, shortcode/JS/sidebar
  PASS.
- Both 14-URL sweeps: **9 issues per URL**, all Redux/core vendor. Body sizes are **+10 B on most URLs**
  versus P3-3 (e.g. home 40740 -> 40750, hotel 64120 -> 64130), explained by the newly translated header
  fallback labels; the **single hotel page is +20 B** (78787 -> 78807) because its cart form action now runs
  through `esc_url()`, which encodes the two `&` separators. No theme notice. The old response’s leading `?`
  is gone.
- DB unchanged: orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0,
  service bookings 0; `ct_db_version=2.0`, `ct_db_schema_version=2.0`.

**Backup / rollback:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p34_backup_20261103` holds the 18
pre-change files plus `manifest.json`; post-change snapshot with hashes is
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p34_modified_20261103`. Restore the 18 files and lint.
Code-only; no DB change.

**Status:** P3-4 **DONE**. Review **PASS (2026-11-06)**; **APPROVED (2026-11-06)**. Next was P3-5 (final docs).

## P3-5 - Final docs + read-only security scan (2026-11-04)

**Task:** close the documentation track by bringing the handbook, architecture, dependency map, plan and
verification log up to the post-P3-4 state; add a repeatable manual QA checklist; and run a final read-only
security scan over the theme-owned code and web-exposed artifacts. **No PHP, vendor bundle, `ct-booking` file,
option, role, capability or database row was changed.** Deletions and code fixes found by the scan were left for
separate approval because P3-5 is docs-only.

**Docs changed (6 existing + 1 new):**
- `agent_docs/agent.md` - added `qa-checklist.md` to the document index; recorded the final `ct-booking` 1.2
  contract check; moved `woocommerce/` to the optional/out-of-scope row; corrected the runbook from the stale
  `ct_p18_sweep.ps1` to `ct_p26_sweep.ps1`; added the P3-5 harnesses and docs backup; updated current status and
  the security findings, including the removable `error_log`/`.bak` exposure.
- `agent_docs/architecture.md` - recorded the P2-5 `init` session hook, P3-2 conditional loading, P3-3 inline-asset
  contract and P3-4 i18n/escaping state; corrected `CT_DB_VERSION` from 1.2 to 2.0; updated the asset-endpoint,
  SQL and PayPal trust boundaries; marked the verified-defects table as a historical audit record; added the P3-5
  artifact findings.
- `agent_docs/dependency_map.md` - recorded the P3-3 asset and P3-4 i18n contracts; corrected the `functions.php`
  ownership row (session starts on `init`, not before WordPress); added the P3-5 artifact table and made the
  WooCommerce boundary explicitly optional/dev-only.
- `agent_docs/plan.md` - marked P3-5 **DONE (2026-11-04)** with docs, scan, verification and rollback details.
- `agent_docs/verification.md` - appended **§7** with the scan scope, static counts, HTTP artifact/endpoint
  probes, finding disposition, regression evidence and open QA; corrected stale open items (admin SQL, booking
  dates, asset nonces, P0-9 sign-off) and corrected §6d because the original P1-4 review missed six raw
  `unserialize()` calls.
- `agent_docs/qa-checklist.md` - **new** manual acceptance checklist with local fixture IDs, automated preflight,
  public routes, hotel/tour booking flows, forms, admin smoke, security/deployment checks, cross-browser review
  and a sign-off table. It explicitly records that P3-5 did not execute the full manual pass.
- `agent_docs/changelog.md` - this entry.

**Final scan result (read-only):**
- 173 in-scope PHP files; 120 theme-owned files scanned; 53 WooCommerce templates excluded. Vendor
  Redux/Meta Box/TGM/WPBakery/importer bundles were not treated as custom code.
- **0** `eval`/`assert`/`create_function`/`system`/`exec`/`shell_exec`/`passthru`/`popen`/`proc_open`/`pcntl_exec`;
  **0** direct `mail()`; **0** `base64_decode()`/`parse_str()`; **0** SQL sink fed directly by a superglobal;
  **0** superglobal echo; **0** hardcoded PayPal/Twitter secret.
- **8** raw `unserialize()` calls (6 unrestricted, 2 thank-you calls with `allowed_classes=false`);
  **34** `extract()` calls in widget/shortcode patterns; **1** dead `file_put_contents()` in `customLog()`;
  **1** PayPal `curl_exec()` with SSL verification; **5** hardcoded Google Maps key instances; **13** raw
  `the_title()` headings in 10 files.
- Web-exposed artifacts: `assets/error_log` **200 / 1,486,418 bytes**; `vacancies-admin-panel.php.bak`
  **200 / 0 bytes** because its `ABSPATH` guard exits. Both were removed in P3-5a.
- Endpoint probes: `assets/{contact,newsletter,review_hotel}.php` GET **405**, nonce-less POST rejected; legacy
  cart AJAX handlers reject a missing nonce (but use `print` + `exit`; fixed in P3-5b); admin-ajax
  nonce/capability probe **6/6 PASS**; wishlist returns JSON `success:0`.

**Verification:** `php -l` **173 files / 0 failures** on PHP 8.3.14 and 8.4.0; P3-4 static **7/7** and escape
**8/8** on both; P3-2 load contexts **ALL PASS**, hotel order **8/8**, tour order **12/12** on both; P3-3 style
**32/32**, CSS **8/8**, banner **4/4**, shortcode/JS/sidebar PASS on both; both 14-URL sweeps **9 vendor/core
issues per URL** with the same body sizes as P3-4; DB unchanged (orders 4, hotel bookings 2, tour bookings 2,
vacancies 2, reviews 0, currencies 0, service bookings 0; schema **2.0**); docs encoding check 0 BOM / 0
replacement characters. Details in `verification.md §7`.

**Backup / rollback:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p35_backup_20261104` holds the **6**
pre-change docs plus `manifest.json`; post-change hashes are in
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p35_modified_20261104`. To roll back, restore the six docs from
the backup and delete the new `agent_docs/qa-checklist.md`; no code or DB rollback is needed.

**Status:** P3-5 **DONE (2026-11-04)**. Review **PASS (2026-11-06)**; **APPROVED (2026-11-06)**. Artifact deletion,
`.htaccess`/web-server deny rules, the `print`/`exit` cart handlers, raw `the_title()` output, unrestricted
`unserialize()` and the hardcoded Maps key are separate approval items.

## P3-5a - Exposed artifact removal (2026-11-04)

**Task:** remove the two web-exposed files confirmed by the P3-5 scan after explicit per-path approval. This is a
deletion-only follow-up; no PHP/theme code, DB row, option or capability was changed. Internal `agent_docs/` storage
is owner-excluded from production deployment and was not part of this deletion task.

**Deletion protocol:**
- Repo-wide grep found no code references to either path; the only remaining mentions are documentation that
  records the scan (this changelog, `verification.md`, `qa-checklist.md`).
- Pre-deletion backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_security_cleanup_backup_20261104`
  (`assets/error_log`, `inc/admin/hotel/vacancies-admin-panel.php.bak`, `manifest.json`).
- Deleted:
  - `assets/error_log` - 1,486,418 bytes, SHA-256 `F0021FBF68F66CD055DFA3E7CD68E38689B207426D1928DDA246977C6FDC604D`
  - `inc/admin/hotel/vacancies-admin-panel.php.bak` - 27,568 bytes, SHA-256 `2CCE071B5A4CA915C3F0D3E316BF3845AB01BF4A9AD150F5C0A364B311C2D77B`

**Verification:** both URLs now return **HTTP 404** (previously `error_log` 200 / 1.48 MB; `.bak` 200 / 0 bytes).
PHP lint is **173 files / 0 failures** on 8.3.14 and 8.4.0; P3-4 static probe is **7/7**. DB unchanged.

**Backup / rollback:** copy the two files back from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_security_cleanup_backup_20261104`; no code or DB rollback is needed.
Docs backup for this follow-up: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p35a_backup_20261104`.

**Status:** P3-5a **DONE (2026-11-04)**. Review **PASS (2026-11-06)**; **APPROVED (2026-11-06)**. The `print`/`exit`
cart handlers, raw `the_title()`, unrestricted `unserialize()` and the hardcoded Maps key remained separate
approval items at this point.

## P3-5b - Cart AJAX nonce failures (2026-11-04)

**Task:** replace the four legacy cart nonce failures that used `print` + `exit` with a JSON response, preserving
the existing jQuery contract. No DB, option, capability or JS change.

**Files changed:**
- `inc/frontend/hotel/ajax.php` - `ct_hotel_update_cart`, `ct_add_hotel_to_woo_cart`
- `inc/frontend/tour/ajax.php` - `ct_tour_update_cart`, `ct_add_tour_to_woo_cart`

**Change:** each handler now reads `_wpnonce` only when it is a string, applies
`sanitize_text_field(wp_unslash(...))`, verifies it with `wp_verify_nonce()`, and on failure returns
`wp_send_json(array('success' => 0, 'message' => __('Sorry, your nonce did not verify.', 'citytours')))`. Valid
nonces follow the existing path unchanged. The ABSPATH guard `exit` at the top of both files is unchanged.

**Verification:** HTTP POST to all four actions with no nonce -> **200**, JSON `success:0` (**4/4**); a malformed
`_wpnonce[]` array -> **200**, JSON `success:0` (**4/4**, no fatal); cart probe **8/8** (four missing-nonce rejects +
four valid-nonce accepts); valid hotel/tour requests still return `success:1` with cart data; WooCommerce handlers
return the expected "integration is not available" JSON. PHP lint **173 / 0** on 8.3.14 and 8.4.0; P3-4 static
**7/7**; static scan `SENSITIVE_ARTIFACTS=0` and no new exec/SQL/echo sink; DB unchanged.

**Backup / rollback:** pre-change `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p35b_backup_20261104` (two PHP
files + `manifest.json`); docs backup `…\ct_p35b_docs_backup_20261104`; post-change snapshot
`…\ct_p35b_modified_20261104`. Restore the two PHP files to roll back; no DB rollback is needed.

**Status:** P3-5b **DONE (2026-11-04)**. Review **PASS (2026-11-06)**; **APPROVED (2026-11-06)**. Raw `the_title()`,
unrestricted `unserialize()` and the hardcoded Maps key remain separate approval items.

## P3-5c - Raw title escaping (2026-11-05)

**Task:** escape the 13 raw `the_title()` headings in ordinary templates. No DB, option, capability or JS change.

**Files changed:**
- `single-hotel.php` (3), `single-tour.php` (2)
- `single-post.php`, `single-visa.php`, `single.php`
- `templates/home-blog.php`, `templates/loop-blog.php`, `templates/loop-visa.php`
- `templates/template-faq.php`, `templates/template-full-width.php`

**Change:** each heading now uses `echo esc_html( get_the_title() );`. The two occurrences inside the
commented-out hero blocks in `single-hotel.php`/`single-tour.php` were changed too because PHP in comments still
executes; the comments remain intact. No other title call was changed.

**Verification:** theme static scan `RAW_THE_TITLE=0`; P3-5c/P3-5d probe **19/19** on PHP 8.3.14 and 8.4.0
(includes a `the_title` filter payload: raw `<script>` absent, `&lt;script&gt;` and `&amp;` present); HTTP smoke
**7/7** (**200**, no Fatal/Warning/Notice/Deprecated: home, hotel 181, tour 184, post, contact, hotel cart, tour
cart); lint **173 / 0** on both versions; P3-4 static **7/7**, escape **8/8**; admin hotel order **8/8**, tour
order **12/12**, review add screen PASS; DB counts unchanged.

**Backup / rollback:** pre-change `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p35c_backup_20261104` (13 PHP
files + `manifest.json`); docs backup `…\ct_p35cd_docs_backup_20261105`; post-change snapshot
`…\ct_p35cd_modified_20261105`. Restore the 13 PHP files to roll back; no DB rollback is needed.

**Status:** P3-5c **DONE (2026-11-05)**. Review **PASS (2026-11-06)**; **APPROVED (2026-11-06)**. The hardcoded
Google Maps key remains a separate approval item.

## P3-5d - Safe unserialize (2026-11-05)

**Task:** block object instantiation in the six legacy `unserialize()` calls and keep the existing array data
contract. No DB, option, capability or JS change.

**Files changed:**
- `inc/admin/hotel/orders-admin-panel.php` (2 calls)
- `inc/admin/hotel/reviews-admin-panel.php` (1 call)
- `inc/admin/tour/orders-admin-panel.php` (1 call)
- `single-hotel.php`, `single-tour.php` (1 call each)

**Change:** each call now uses `is_serialized()` + `@unserialize(..., array( 'allowed_classes' => false ))` and an
`is_array()` fallback. Non-serialized, plain, malformed and object payloads therefore become arrays instead of
objects/warnings. The two `templates/*/thankyou.php` calls already blocked classes and were not changed. Write
paths still store arrays (`serialize($ratings)`, `maybe_serialize($other_booking_data)`).

**Verification:** static scan `UNSERIALIZE=8` (7 files), all 8 with `allowed_classes => false`; combined probe
**19/19** on PHP 8.3.14 and 8.4.0 (serialized array preserved; object payload returns `__PHP_Incomplete_Class`
only in the raw check and falls back to an array; plain/malformed values fall back to arrays; four orders and both
`_review_detail` meta values array-safe; no theme notices or DB errors); admin hotel order **8/8**, tour order
**12/12**, review add screen PASS; lint **173 / 0**; DB unchanged (orders 4, hotel bookings 2, tour bookings 2,
vacancies 2, reviews 0, currencies 0, service bookings 0; schema **2.0**).

**Backup / rollback:** pre-change `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p35c_backup_20261104` (13 PHP
files + `manifest.json`); docs backup `…\ct_p35cd_docs_backup_20261105`; post-change snapshot
`…\ct_p35cd_modified_20261105`. Restore the 13 PHP files to roll back; no DB rollback is needed.

**Status:** P3-5d **DONE (2026-11-05)**. Review **PASS (2026-11-06)**; **APPROVED (2026-11-06)**. The hardcoded
Google Maps key remains a separate approval item.

## CB-1 — ct-booking rewrite flush (2026-11-05)

**Task:** `plan.md` §7 CB-1. Scope expanded by the user on 2026-11-05: the active `ct-booking` 1.2 plugin is a
local hardening fork and must meet the same PHP 8.3/8.4, security and documentation standards as the theme.

**Files changed:**
- `wp-content/plugins/ct-booking/ct-booking.php`

**Change:** removed the two `flush_rewrite_rules(false)` calls from `register_hotel_post_type()` and
`register_tour_post_type()`. Added `REWRITE_OPTION = 'ct_booking_rewrite_signature'`,
`REWRITE_VERSION = '1.2'`, and `maybe_flush_rewrite_rules()` on `init` priority 99. The method hashes the
plugin version, `disable_hotel`, `disable_tour`, `hotel_permalink` and `tour_permalink`; it flushes and
`update_option()` only when the stored signature differs. Activation/upgrade, disable-flag and permalink
changes therefore still flush once. No CPT/taxonomy, table, capability or schema change; one new option row is
created.

**Dependents checked:** `CT_Booking::addContentTypes()`, all four post types and six taxonomies, the theme's
`ct_get_available_modules()` / `ct_booking_missing_components()` / `ct_admin_notice()` contract guards,
rewrite-dependent hotel/tour URLs, and `uninstall.php` (still a no-op). The theme's own `visa` registration was
also checked, recorded as **CB-1b**, and fixed there on the same date; not a CB-1 regression.

**Verification:** lint **2/2** on PHP 8.3.14 + 8.4.0; `ct_cb_probe.php` **23/23** on both versions (one
`flush_rewrite_rules` call, signature matches, 4 CPTs + 6 taxonomies intact, hotel/tour rewrite rules present).
Temporary mu-plugin evidence: first plugin-only request `rewrite=1`, next request `rewrite=0`, forced signature
change `rewrite=1`; at CB-1 time a normal theme request still showed `rewrite=1` because of CB-1b (fixed below).
HTTP home/hotel 181/tour 184 **200**, 0 Fatal/Warning/Notice/Deprecated. DB counts unchanged (orders 4, hotel bookings 2, tour bookings 2,
vacancies 2, reviews 0, currencies 0, service bookings 0; schema 2.0); one new option
`ct_booking_rewrite_signature`. Details `verification.md §8.1`.

**Backup / rollback:** pre-change `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb_backup_20261105`
(7 plugin files + `SHA256SUMS.txt`); post-change snapshot `…\ct_cb_modified_20261105`; docs backup
`…\ct_cb_docs_backup_20261105`; docs snapshot `…\ct_cb_docs_modified_20261105`. Restore `ct-booking.php` and
delete `ct_booking_rewrite_signature`; no schema rollback.

**Status:** CB-1 **DONE (2026-11-05)**; CB-1b/CB-2 review **PASS (2026-11-06)**, **APPROVED (2026-11-06)**;
CB-3/CB-4 **DONE and APPROVED**.

## CB-1b — theme `visa` rewrite flush (2026-11-05)

**Task:** `plan.md` §7 CB-1b. Theme code; approved separately after CB-1.

**Files changed:**
- `inc/functions/custom-post-types.php`

**Change:** removed the `flush_rewrite_rules(false)` call from `register_visa_post_type()`. Added
`ct_maybe_flush_rewrite_rules()` on `init` priority 99 and the `ct_theme_rewrite_signature` option (md5 of
`CT_VERSION` + `visa`/`visa-category`/`state` + `visa_permalink`). It flushes and `update_option()` only when
the signature changes, so theme activation/update and `visa_permalink` changes still flush once. No CPT/taxonomy,
table, capability or schema change; one new option row is created. The theme file now has exactly one
`flush_rewrite_rules` call, inside the new helper.

**Dependents checked:** `visa`, `visa-category` and `state` registration and rewrite rules; the visa archive and
query URLs; `CT_VERSION`; the plugin's CB-1 signature and hotel/tour rules. The two signature checks run at the
same `init` priority and WordPress deduplicates their flush request on the first request after a change. Other
`flush_rewrite_rules` calls are in the excluded importer/vendor bundles.

**Verification:** full theme lint **173/173** and plugin lint **2/2** on PHP 8.3.14 + 8.4.0;
`ct_cb1b_probe.php` **19/19** and `ct_cb_probe.php` **23/23** on both versions. Temporary mu-plugin evidence
(inactive copy `…\ct_cb1b_probe_mu_20261105.php.txt`; log `…\ct_cb1b_probe.log`), with both signature options
deleted: first request `rewrite=1`, second and third `rewrite=0`; forcing the theme
signature `rewrite=1` (theme option updated, plugin unchanged); forcing the plugin signature `rewrite=1` (plugin
option updated, theme unchanged). Rules **353**, with `visa`, `visa-category`, `state`, `hotel` and `tour` rules
present. HTTP home / hotel 181 / tour 184 / visa archive / visa query **200**, 0
Fatal/Warning/Notice/Deprecated. DB unchanged (orders 4, products 5, product categories 34-36 present, terms 38);
one new option `ct_theme_rewrite_signature`. Details `verification.md §8.2`.

**Backup / rollback:** pre-change `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb1b_backup_20261105`
(`custom-post-types.php` + `manifest.txt`); post-change snapshot `…\ct_cb1b_modified_20261105`; docs backup
`…\ct_cb1b_docs_backup_20261105`; docs snapshot `…\ct_cb1b_docs_modified_20261105`. Restore
`inc/functions/custom-post-types.php` and delete `ct_theme_rewrite_signature`; no schema rollback.

**Status:** CB-1b **DONE (2026-11-05)**. Review **PASS (2026-11-06)**; **APPROVED (2026-11-06)**. CB-2 is **DONE**
below; CB-3/CB-4 are **DONE and APPROVED**.

## CB-2 — room-type menu capability guard (2026-11-05)

**Task:** `plan.md` §7 CB-2. Plugin code; no theme change.

**Files changed:**
- `wp-content/plugins/ct-booking/ct-booking.php`

**Change:** `register_room_type_post_type()` now uses
`if (is_admin() && current_user_can('manage_options'))` around
`$args['show_in_menu'] = 'edit.php?post_type=hotel'`. Front-end requests skip the capability check;
administrators with `manage_options` retain the room-type submenu under Hotels. No CPT/taxonomy, table,
capability, option or schema change.

**Dependents checked:** room-type registration and admin menu placement, the `hotel` parent menu, the
CB-1/CB-1b rewrite signatures, all four CPTs and six taxonomies, and the front-end hotel/tour/visa routes.
No dependent file was changed.

**Verification:** `ct_cb2_probe.php` **9/9** on PHP 8.3.14 + 8.4.0. Front-end direct registration with user 1
(`is_admin()` false): `show_in_menu=true`, **0** `manage_options` checks. Simulated admin (`WP_ADMIN` true +
user 1): `show_in_menu='edit.php?post_type=hotel'`, **1** `manage_options` check originating in
`register_room_type_post_type()`. Plugin lint **2/2**; `ct_cb_probe.php` **23/23** on both versions. HTTP home /
hotel 181 / tour 184 / visa archive **200**, 0 Fatal/Warning/Notice/Deprecated. DB rows unchanged (orders 4,
products 5, product categories 34-36 present, terms 38); four normal WooCommerce/theme transients appeared
during the smoke, with no CB-2 option or schema change. Details `verification.md §8.3`; evidence log
`…\ct_cb2_probe_evidence_20261105.log`.

**Backup / rollback:** pre-change `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb2_backup_20261105`
(7 plugin files + `SHA256SUMS.txt`); post-change snapshot `…\ct_cb2_modified_20261105`; docs backup
`…\ct_cb2_docs_backup_20261105`; docs snapshot `…\ct_cb2_docs_modified_20261105`. Restore `ct-booking.php`;
no schema or DB rollback.

**Status:** CB-2 **DONE (2026-11-05)**. Review **PASS (2026-11-06)**; **APPROVED (2026-11-06)**. CB-3/CB-4 are
**DONE and APPROVED**.

## CB-3 — plugin PHP requirement and version bump (2026-11-06)

**Task:** `plan.md` §7 CB-3. Plugin metadata and contract docs; no theme change.

**Files changed:**
- `wp-content/plugins/ct-booking/ct-booking.php`
- `agent_docs/agent.md`
- `agent_docs/architecture.md`
- `agent_docs/dependency_map.md`
- `agent_docs/plan.md`
- `agent_docs/verification.md`
- `agent_docs/changelog.md`
- `agent_docs/qa-checklist.md`

**Change:** plugin header `Version: 1.2` -> `Version: 1.2.1`; added `Requires PHP: 8.3`; `REWRITE_VERSION`
1.2 -> 1.2.1 so it remains in sync with the header. No code logic, CPT/taxonomy, table, capability or schema
change. The plugin signature changed from `a98c56e2a9cca3f607fc08dda916c0fe` to
`9673db0383f96a544934745de7de6c8b`; the first request after the version change flushes once.

**Dependents checked:** plugin header parsing and `REWRITE_VERSION`; the CB-1 rewrite signature and
`ct_booking_rewrite_signature`; all four CPTs and six taxonomies; hotel/tour/visa routes; the theme contract and
version references in all seven docs. No dependent code was changed.

**Verification:** `ct_cb3_probe.php` **13/13** on PHP 8.3.14 + 8.4.0: `get_file_data()` returns
`Version=1.2.1` and `Requires PHP=8.3`; `CT_Booking::REWRITE_VERSION` is `1.2.1`, matches the header, and the
runtime PHP satisfies it; the stored signature is `9673db03…`; rules **353** with hotel/tour present. Plugin lint
**2/2**; `ct_cb_probe.php` **23/23** and `ct_cb2_probe.php` **9/9** on both versions. Actual version bump: first
request 200 changed the signature once, next request 200 made no signature/rewrite change. Forced old signature:
first request changed the signature and fired `generate_rewrite_rules` once; second request fired it 0 times. The
`rewrite_rules` option itself did not change because the generated rules were already current. HTTP home / hotel
181 / tour 184 / visa archive **200**, 0 Fatal/Warning/Notice/Deprecated. DB: options 479, signature rows 1/1,
orders 4, products 5, product categories 34-36 present, terms 38; no table or row deletion. Details
`verification.md §8.4`; evidence log `…\ct_cb3_probe_evidence_20261106.log`, flush logs
`…\ct_cb3_flush_version_bump_20261106.log` and `…\ct_cb3_flush_forced_20261106.log`, inactive probe copy
`…\ct_cb3_probe_mu_20261106.php.txt`.

**Backup / rollback:** pre-change `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb3_backup_20261106`
(7 plugin files + `SHA256SUMS.txt`); post-change snapshot `…\ct_cb3_modified_20261106`; docs backup
`…\ct_cb3_docs_backup_20261106`; docs snapshot `…\ct_cb3_docs_modified_20261106`. Restore `ct-booking.php`; no
schema or DB rollback. Restoring the old version will trigger one signature flush on the next request.

**Status:** CB-3 **DONE (2026-11-06)**; **APPROVED (2026-11-06)**. CB-4 **DONE (below)**.

## CB-4 - final plugin verification (2026-11-06)

**Task:** `plan.md` §7 CB-4. Verification/docs only; **no plugin or theme code change** and no schema, role,
capability or option change. The plugin remains at the CB-3 state.

**Files changed:** `agent_docs/agent.md`, `agent_docs/architecture.md`, `agent_docs/dependency_map.md`,
`agent_docs/plan.md`, `agent_docs/verification.md`, `agent_docs/changelog.md`, `agent_docs/qa-checklist.md`.

**Verification:** `get_plugin_data()` returns `Version=1.2.1` and `RequiresPHP=8.3`; `REWRITE_VERSION` is
`1.2.1`; `is_plugin_active()` is yes; plugin directory **7 files / 2 PHP files** and `uninstall.php` is a no-op
guard. Plugin lint **2/2** and full theme lint **173 / 0** on PHP 8.3.14 + 8.4.0. Probes: `ct_cb3` **13/13**,
`ct_cb` **23/23**, `ct_cb2` **9/9**, `ct_cb1b` **19/19**; translation **134/134**; caps snapshot shows the
pre-existing `service_provider` role and no CB-4 role/capability change. Normal requests (home, hotel 181, tour
184, visa, hotel/tour archives, unauth wp-admin) made
**0** `generate_rewrite_rules` calls and **0** signature/`rewrite_rules` option updates. HTTP smoke resolved 11
front-end URLs **200** (empty hotel/tour carts via **302**), unauth wp-admin **302** to login, 0
Fatal/Warning/Notice/Deprecated. DB: posts 138, WC orders 0,
`wp_ct_order` 4, products 5 (207-211), terms 38, product categories 34-36 present (3), options 479, signature
rows 1/1; no table or row deletion. The 14-URL sweep on both PHP versions reports the known **8 Redux** vendor
deprecations plus one theme `ct_rating_smiles()` null-to-`round()` deprecation (5 on the hotel single); no
plugin-owned issue. Any plugin defect found? **None.**

**Dependents checked:** plugin header/version/signature, all four CPTs and five plugin taxonomies, the theme's
`visa`/`visa-category`/`state` additions, 353 rewrite rules, `ct_booking_rewrite_signature`,
`ct_theme_rewrite_signature`, `rewrite_rules`, the seven docs and the local DB content counts. No dependent code
was changed.

**Evidence:** `…\ct_cb4_final_evidence_20261106.log`, `…\ct_cb4_flush_evidence_20261106.log`,
`…\ct_cb4_http_20261106\summary.txt`, `…\ct_cb4_sweep_83.txt`, `…\ct_cb4_sweep_84.txt`; inactive mu-probe copy
`…\ct_cb4_probe_mu_20261106.php.txt`. Details `verification.md §8.5`.

**Backup / rollback:** no production code change, so no code rollback. Final plugin snapshot
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb4_plugin_final_20261106` (7 files + `SHA256SUMS.txt`); docs
backup `…\ct_cb4_docs_backup_20261106`; docs snapshot `…\ct_cb4_docs_modified_20261106`. Restore docs from the
backup; DB is unchanged.

**Status:** CB-1 through CB-4 **DONE**; **CB-1b, CB-2, CB-3 and CB-4 APPROVED (2026-11-06)**.

## P3-6 - Rating helper null/non-numeric guard (2026-11-06)

**Task:** `plan.md` §6 P3-6; closes the theme-owned residual logged by the CB-4 sweep. No DB, option,
capability or JS change.

**Files changed:**
- `inc/functions/functions.php` (helper at 1004-1013; review-list call at 1076)
- `single-hotel.php` (2 rating-summary reads)
- `single-tour.php` (2 rating-summary reads)

**Change:** `ct_rating_smiles()` now uses `is_numeric($review) ? (int) round((float) $review) : 0`, clamps the
result to **0-5**, and escapes the icon class with `esc_attr()`. The four rating-summary reads use
`$review_detail[$i] ?? 0`; the review-list call uses `$review['review_rating'] ?? 0`. This removes the
`round(null)` deprecation and the four undefined-array-key warnings from the hotel single page. Missing,
null, empty, non-numeric, negative and above-5 values render zero/valid filled icons instead of warnings;
valid 0-5 ratings render unchanged.

**Verification:** baseline probe **8/12** on PHP 8.3.14 + 8.4.0 (null deprecation; empty and non-numeric
strings threw `TypeError`), then **12/12** on both versions. Full theme lint **173 / 0**; P3-4 static **7/7**
and escape **8/8** on both versions. The 14-URL sweep now reports **9 issues per URL** = 8 Redux
dynamic-property deprecations + the pre-existing WordPress `_load_textdomain_just_in_time` notice from
`inc/lib/redux-framework/config.php:24`; **no** `round()` or undefined-key warnings. Body sizes unchanged.
HTTP home, hotel/tour archives, hotel 181, tour 184, hotel/tour carts and `/shop/` finish **200** with 0
Fatal/Warning/Notice/Deprecated patterns (empty carts follow their existing 302 redirects). DB unchanged:
theme orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0, service bookings
0, schema 2.0; posts 138, WC orders 0, products 5 (207-211), terms 38, options 479, signature rows 1/1.
Evidence: `…\ct_p36_baseline_20261106.log`, `…\ct_p36_probe_after_20261106.log`,
`…\ct_p36_lint_20261106.log`, `…\ct_p36_regression_probes_20261106.log`, `…\ct_p36_sweep_83.txt`,
`…\ct_p36_sweep_84.txt`, `…\ct_p36_http_20261106.txt`, `…\ct_p36_db_20261106.log`.

**Backup / rollback:** pre-change PHP `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p36_backup_20261106`
(3 files + `manifest.json`); docs backup `…\ct_p36_docs_backup_20261106`; post-change snapshot
`…\ct_p36_modified_20261106`. Restore the 3 PHP files to roll back; no DB rollback is needed.

**Status:** P3-6 **DONE (2026-11-06)**; **APPROVED (2026-11-06)**.

## Review sign-off - P3-6, CB-3, CB-4 (2026-11-06)

**Decision:** the project owner approved **P3-6**, **CB-3** and **CB-4**.

**Scope:** documentation/status only. No PHP, plugin, schema, option, capability or database change was made
during sign-off.

**Remaining:** P3-4/P3-5/P3-5a/P3-5b/P3-5c/P3-5d, CB-1b and CB-2 have review **PASS (2026-11-06)** and
need owner sign-off; P3-7 (2026-11-06) closes the two review residuals and awaits owner review; the manual QA
checklist and production rollout remain open.

**Backup / rollback:** pre-change docs `C:\Users\mohan\AppData\Local\Temp\opencode\ct_signoff_backup_20261106`
(5 docs + `manifest.json`); post-change snapshot `.\ct_signoff_docs_20261106`; evidence
`.\ct_signoff_20261106.log`. Restore the five docs; no code or DB rollback.

## Remaining-task review - P3-4, P3-5, P3-5a-d, CB-1b, CB-2 (2026-11-06)

**Task:** read-only re-review of the pending P3-4, P3-5, P3-5a, P3-5b, P3-5c, P3-5d, CB-1b and CB-2 tasks.
No code, schema, option, capability or database change was made.

**Result:** **PASS at review time; APPROVED (2026-11-06).** P3-4 static **7/7**, escaping **8/8**; P3-5b cart probe **8/8**
(live missing/malformed nonce **4/4 + 4/4** JSON `success:0`); P3-5c/P3-5d **19/19**; CB-1b **19/19**;
CB-2 **9/9**; CB-1 **23/23**; CB-3 **13/13**. Theme+plugin lint **175 / 0** on PHP 8.3.14 + 8.4.0; admin
hotel order **8/8**, tour order **12/12**, review add PASS; artifacts **404**; HTTP smoke **200** with 0 error
patterns; DB unchanged (orders 4, products 5, terms 38, options 479, signature rows 1/1); docs encoding clean.
Details and the two non-blocking residuals are in `verification.md §9`.

**Backup / rollback:** pre-change docs `C:\Users\mohan\AppData\Local\Temp\opencode\ct_remaining_review_backup_20261106`
(5 docs + `manifest.json`); snapshot `.\ct_remaining_review_docs_20261106`; evidence
`.\ct_remaining_review_20261106.log`. Restore the five docs; no code or DB rollback.

## P3-7 - Review residual hardening (2026-11-06)

**Task:** close the two non-blocking residuals from the remaining-task review, plus two related occurrences
found while verifying (the payment `other` read and the product-page breadcrumb sibling). The task makes no DB,
schema, option, capability or JS write.

**Files changed:**
- `inc/admin/hotel/reviews-admin-panel.php:661` - rating-detail read now uses `is_serialized()` +
  `@unserialize(..., ['allowed_classes' => false])` with an array fallback.
- `inc/functions/template-functions.php:1561,1666` - WooCommerce shop breadcrumbs escape the permalink with
  `esc_url()`, the title attribute with `esc_attr()` and the label with `esc_html__()`. Line 1666 was the
  reported `product_cat` residual; line 1561 is the product-page sibling found during verification.
- `inc/lib/payment/main.php:253` - the second theme-owned `maybe_unserialize()` call (order `other` data) uses
  the same safe pattern. The WP importer call remains excluded vendor scope.

**Verification:** P3-7 probe **24/24** on PHP 8.3.14 + 8.4.0; P3-4 static **7/7**, escape **8/8**; P3-5c/P3-5d
**19/19**; review add PASS; hotel order **8/8**, tour order **12/12**; theme lint **173 / 0** + plugin **2 / 0**;
security scan **10** raw `unserialize()` calls all with `allowed_classes=false`, `maybe_unserialize` only in the
excluded WP importer. HTTP home, `/hotel/`, `/tour/`, `/visa/`, hotel 181, tour 184, contact, cart, `/shop/`,
product 207 and product categories 34/36 **200** with 0 error patterns; product/category breadcrumb escaped;
artifacts **404**. DB: orders 4, bookings 2/2, vacancies 2, reviews 0, currencies 0, service bookings 0; posts
138, WC orders 0, products 5 (207-211), terms 38, signature rows 1/1. Option rows **477** vs the prior 479:
no P3-7 code path writes options; the difference is consistent with transient churn during HTTP smoke, and
all checked persistent options remain. Evidence: `…\ct_p37_verify_20261106.log`, `…\ct_p37_regression_20261106.log`,
`…\ct_p37_scan_20261106.txt`, `…\ct_p37_lint_20261106.log`, `…\ct_p37_dbcheck.php`,
`…\ct_p37_options_diff.php`.

**Backup / rollback:** pre-change PHP `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p37_backup_20261106`
(3 files + `manifest.json`); docs backup `…\ct_p37_docs_backup_20261106`; post-change snapshot
`…\ct_p37_modified_20261106`. Restore the three PHP files and the five docs; no DB rollback.

**Status:** P3-7 **DONE (2026-11-06)**; **APPROVED (2026-11-06)**. Closes the two §9 residual items; manual QA
and production rollout remain open.

## Owner approval - P3-7 + remaining review batch (2026-11-06)

**Decision:** the project owner approved **P3-7**, together with the previously pending **P3-4**, **P3-5**,
**P3-5a**, **P3-5b**, **P3-5c**, **P3-5d**, **CB-1b** and **CB-2**. P3-6, CB-3 and CB-4 were approved earlier
on the same date.

**Scope:** documentation/status only. No PHP, plugin, schema, option, capability or database change was made
during sign-off. The code review for the batch passed on 2026-11-06 and P3-7 closed its two non-blocking
residuals.

**Next:** execute `qa-checklist.md`; production rollout remains gated on manual QA and the open PayPal/Maps/
currency/credential items.

**Backup / rollback:** pre-change docs
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_signoff_all_20261106` (5 docs + `SHA256SUMS.txt`); restore the
five docs; no code or DB rollback.

---

## QA-01 / QA-01b - Checkout terms-page warning guard (2026-11-07)

**Task:** close the two PHP 8 undefined-array-key warnings found during manual QA on the populated hotel and tour
checkout screens. Owner selected this fix after the QA report; scope is the two checkout templates only.

**Date:** 2026-11-07
**Files:**
- `templates/hotel/checkout.php`
- `templates/tour/checkout.php`

**Change:**
- Hotel checkout now derives `$terms_page_id` with `isset()` + `absint()` and `$terms_url` with
  `ct_get_permalink_clang()`; the policy block renders the link only when a terms page is configured.
- Tour checkout uses the same guard for `tour_terms_page`.
- When no terms page is configured, the existing translated consent sentence is rendered as plain text with
  `wp_strip_all_tags()` + `esc_html()`; the link markup is not emitted. The link path uses `esc_url()`.
- Commented historical code remains commented. No option, capability, schema or DB change.

**Dependents checked:** both templates are loaded only from their checkout routes; no other caller reads the
terms variables. `ct_get_permalink_clang()` already returns an escaped permalink. The form, nonce, honeypot,
pricing summary and payment fields are unchanged.

**Verification:**
- Full in-scope theme lint: **173 files / 0 failures** on PHP 8.3.14 and 8.4.0.
- Populated hotel checkout (`uid=1812026-11-082026-11-09`) and tour checkout (`uid=18411/08/2026`) returned
  **200**, rendered the forms and no PHP `Warning`/`Notice`/`Deprecated`/`Fatal error`; the policy now shows the
  Arabic translated consent text with no dead Terms link.
- The warning line is gone; no new order was created. DB remains 4 theme orders / 2 hotel bookings / 2 tour
  bookings / 0 reviews / 0 currencies. Evidence: `ct_qa01_final_20261107.log`.

**Rollback:** restore `templates/hotel/checkout.php` and `templates/tour/checkout.php` from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa01_backup_20261107` (two files + `SHA256SUMS.txt`); post-change
snapshot `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa01_modified_20261107`; no DB rollback.

**Status:** **APPLIED / DONE (2026-11-07)**; owner-approved fix. QA remains partial until the remaining blocked
items are cleared.

---

## Demo content fixtures - contact/login/FAQ/wishlist (2026-11-07)

**Task:** add the missing local QA fixtures so the published contact, login/registration, FAQ and wishlist routes
can be exercised. This is content/option work only; no PHP, schema, capability, payment, currency or production
setting changed.

**Date:** 2026-11-07

**Files:** no PHP/theme files changed; database content/options plus the five QA docs (`qa-checklist.md`,
`verification.md`, `plan.md`, `agent.md`, `changelog.md`).

**Fixtures:**
- Page **176** `/login/`: title `تسجيل الدخول`, template `templates/template-login.php`, `citytours[login_page]=176`.
- Page **178** `/contact-us/`: title `اتصل بنا`, template `contact.php`.
- New page **218** `/terms-and-conditions/` (`الشروط والأحكام`); `hotel_terms_page` and `tour_terms_page` set to **218**.
- New page **219** `/faqs/` (`الأسئلة الشائعة`), template `templates/template-faq.php`.
- `faq_cat` terms **39** `الحجوزات`, **40** `الدفع`, **41** `الحساب`; six published `faq` posts **220–225**.

**Verification:** `/login/`, `/login/?action=register`, `/contact-us/`, `/faqs/`, `/wishlist/` and
`/terms-and-conditions/` return **200**; `/faq/` reaches `/faqs/` **200**; login invalid-credential error,
registration nonce/captcha fields, contact nonce/honeypot/captcha rejection, FAQ accordion/anchors and
logged-out wishlist prompt were exercised. Populated hotel/tour checkout link to the new terms page with **0**
PHP warnings. **QA-02/QA-03 are resolved.** No user, order, booking or review was created; DB remains 4 theme
orders / 2+2 bookings / 0 reviews / 0 currencies. New findings: **QA-06** contact page includes Google Maps JS
twice; **QA-07** registration disabled while signup remains exposed.

**Rollback:** restore the pre-change database dump
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_content_backup_20261107\wordpress_before_demo_content.sql`
(1,035,677 bytes, SHA256 `A8CE06FF…20D30F`). Docs backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_demo_docs_backup_20261107`. Evidence:
`ct_qa_demo_final_20261107.log`. No code rollback.

**Status:** **APPLIED / DONE (2026-11-07)**; at that time QA remained **PARTIAL / HOLD** for registration success,
authenticated wishlist round-trip, order creation/e-mail, destructive admin actions, QA-04/QA-06/QA-07, PHP 8.4
HTTP, cross-browser/accessibility, Maps/PayPal and production rollout. Registration/wishlist were verified later
(2026-11-08); see the next entry.

---

## Registration/captcha + authenticated wishlist QA (2026-11-08)

**Task:** with owner approval, temporarily enable registration and create one disposable user to exercise the
real registration/captcha path and authenticated hotel/tour wishlist add/remove. No theme/plugin code changed.

**Date:** 2026-11-08

**Files:** no PHP/theme files changed; database options/user data plus the five QA docs.

**Pre-change backup:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_registration_backup_20261108\wp_options_users_usermeta.sql`
(561,789 bytes; `wp_options` + `wp_users` + `wp_usermeta`). Evidence:
`ct_qa_registration_final_20261108.log`.

**Changes and verification:**
- `users_can_register` temporarily set to **1**; registration page `/login/?action=register` **200**.
- Correct session captcha + nonce created subscriber **8** `qa_captcha_test`; redirect
  `/login/?checkemail=registered` with the Arabic check-email message; no PHP warnings.
- Wrong captcha was rejected with `ERROR: CAPTCHA is incorrect.` and created no user.
- Logged-in hotel **181** and tour **184** wishlist add/remove passed; user meta changed `[] -> ['181'] -> []`
  and `[] -> ['184'] -> []`; `/wishlist/` showed the hotel then the Arabic empty state; no PHP warnings.
- **QA-08 found:** the registration form's `pwd` field is ignored by core `register_new_user()`; login with the
  chosen password failed. `wp_set_password()` was used only to continue QA.
- Cleanup: deleted user **8** (`wp_delete_user`), usermeta **0**, restored `users_can_register=0`, removed QA
  rate-limit transients. Final DB: users **7**, posts **149**, terms **41**, options **488**, orders **4**,
  hotel/tour bookings **2/2**, vacancies **2**, reviews **0**, currencies **0**, rewrite rules **353**.

**Rollback:** restore `wp_options`/`wp_users`/`wp_usermeta` from the backup above if needed; no code rollback.
The disposable user and setting were already cleaned up.

**Status:** **VERIFIED / CLEANED UP (2026-11-08)**; QA-07 was open at that time (signup exposure while registration
is disabled) and QA-08 was new (ignored password field). Both were resolved in the next entry.

---

## Registration enablement + password wiring + privacy fixture (2026-11-08)

**Task:** with owner authorisation, enable registration, wire the registration password field, and add the missing
content/options/pages needed for the test environment.

**Date:** 2026-11-08

**Files:** `functions.php`, `header.php`, `templates/template-login.php`; page **3** content/status; options
`users_can_register`, `wp_page_for_privacy_policy`; five QA docs.

**Backups:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_reg_impl_backup_20261108` (three PHP files +
`SHA256SUMS.txt`, targeted `wp_options`/`wp_users`/`wp_usermeta` SQL, page-3/option snapshot); modified snapshot
`ct_reg_impl_modified_20261108`; docs snapshot `ct_reg_impl_docs_backup_20261108`. Evidence:
`ct_qa_registration_enable_pwd_20261108.log`.

**Change:**

- `custom_captcha_check()` now also validates a minimum 8-character `pwd`; registration failures redirect back to
  the theme form with the message and retained username/email.
- New `ct_apply_registration_password()` on `user_register` (priority 5) verifies `ct_register_nonce` and applies
  the submitted password with `wp_set_password()`. Successful registration redirects to `?registration=success`.
- `header.php` signup link and the login-template registration branch are guarded by
  `get_option('users_can_register')`; the login page shows success/disabled notices.
- Registration password field is required with `minlength=8`, `autocomplete=new-password` and `id=password1`;
  username/email are required; terms/privacy consent links were added.
- `users_can_register=1`; page **3** published as `سياسة الخصوصية` with Arabic demo content;
  `wp_page_for_privacy_policy=3`; terms page **218** remains linked by both theme options.

**Verification:** short password rejected with the 8-character message and no user; valid `qa_pwd_wire`
registration created subscriber 9, `wp_check_password()` accepted the chosen password, stored hash length 63, and
browser login reached the home page; wrong captcha still rejected with no user; test user deleted. Temporarily
setting `users_can_register=0` hid the signup link, replaced the register form with the login form and the
disabled notice, then was restored to **1**. `/`, `/login/`, `/login/?action=register`, `/privacy-policy/` and
`/terms-and-conditions/` returned **200** with 0 PHP warnings; privacy/terms links resolve. Full in-scope lint
**172/0** on PHP 8.3.14 and 8.4.0. Final DB: users **7**, posts **150** (page-3 revision), terms **41**, options
**490**, theme orders **4**, hotel/tour bookings **2/2**, vacancies **2**, currencies **0**; QA rate-limit
transients removed; no test user/order remains.

**Rollback:** restore the three PHP files from `ct_reg_impl_backup_20261108`; restore page 3 and the three options
from `page3_and_options_before.json`; or restore the targeted options/users SQL dump. No schema/capability change.

**Status:** **APPLIED / VERIFIED (2026-11-08)**. **QA-07 and QA-08 are resolved.** QA remains **PARTIAL / HOLD**
for order creation/e-mail, destructive admin actions, QA-04/QA-06, PHP 8.4 HTTP, cross-browser/accessibility,
Maps/PayPal and production rollout.

---

## P1-6a — Redux Theme Options fatal fix (2026-11-08)

**Task:** fix the owner-reported errors on
`http://localhost/wordpress/wp-admin/admin.php?page=theme_options`.

**Date:** 2026-11-08

**Files:** 15 Redux field files under
`inc/lib/redux-framework/ReduxCore/`: `background/field_background.php`, `button_set/field_button_set.php`,
`checkbox/field_checkbox.php`, `color/field_color.php`, `dimensions/field_dimensions.php`,
`editor/field_editor.php`, `info/field_info.php`, `link_color/field_link_color.php`, `media/field_media.php`,
`section/field_section.php`, `select/field_select.php`, `switch/field_switch.php`, `text/field_text.php`,
`textarea/field_textarea.php`, and `extensions/import_export/import_export/field_import_export.php`.

**Root cause:** 15 Redux field constructors had been partially changed to
`( $parent, $field, $value )`, but `ReduxCore/framework.php:1622`/`:3416` and
`ReduxCore/core/enqueue.php:323` still instantiate fields as `( $field, $value, $parent )`. The constructor
therefore stored the field array in `$this->parent` and the value string in `$this->field`, producing 133
warnings and a fatal at `field_text.php:72` (`Cannot access offset of type string on string`).

**Change:** restored `( $field = array(), $value = '', $parent = null )` in all 15 constructors. The
`$parent = null` default keeps PHP 8 from treating the old order as an optional-before-required deprecation.
In `field_checkbox.php`, an array value is now normalised to `'1'`/`''` before the hidden input and
`checked()` call, removing the `Array to string conversion` warning when the currency option list is empty.
No option, database, capability, role, post, order or plugin change. The three temporary user-1 session tokens
created for the HTTP checks were removed afterwards; the owner's existing Chrome browser session was preserved.

**Dependents checked:** all `new $field_class` call sites (`framework.php` render/enqueue, `core/enqueue.php`
enqueue, customizer extension) use the restored old order; no remaining `$parent`-first field constructor was
found. The full Theme Options page rendered every section and container.

**Verification:** PHP 8.3.14 lint **15/15** and PHP 8.4.0 lint **15/15**; `field_checkbox.php` re-linted after
the value normalisation. Authenticated GET of Theme Options: **HTTP 200**, **1,089,033 bytes**, complete HTML
(`</html>`), title `CityTours Theme Options`, **0** `Fatal error`/`Warning:`/`Notice:`/`Deprecated:`/`Uncaught`/
`Cannot access offset`/`Array to string` strings, and **0** new `php_error.log` lines. Before the fix the same
page produced the fatal at `field_text.php:72`; the old log entries remain for history.

**Rollback:** restore the 15 files from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_redux_constructor_fix_20261108` (copies plus `SHA256SUMS.txt`).
Evidence: `ct_theme_options_redux_fix_20261108.log`.

**Status:** **APPLIED / VERIFIED LOCALLY (2026-11-08)**; review pending. This is a deliberate vendor-bundle
exception for a local admin fatal; a Redux vendor upgrade remains out of scope. **QA-05's local fatal/warnings
are resolved**, while the vendor-upgrade decision stays open.

---

## QA-06 - Google Maps loading/console fix (2026-11-09)

**Task:** remove the browser-console errors on the theme and plugin-owned hotel/tour pages, including the
duplicate Google Maps API load, `initMap is not a function`, the missing `AdvancedMarkerElement` library, the
empty `map_api_key` (`NoApiKeys`) and the `google.maps` race in the info-box/map assets.

**Date:** 2026-11-09

**Files:** `inc/functions/template-functions.php`, `archive-hotel.php`, `archive-tour.php`, `contact.php`,
`single-hotel.php`, `single-tour.php`, `templates/map.php`, `inc/shortcode/shortcodes.php`; option
`citytours` (`map_api_key`); stale `citytours-transients` cache option.

**Backups/evidence:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_maps_fix_20261109` (eight PHP files,
`citytours_option_before.json`, `SHA256SUMS.txt`); post-change snapshot
`ct_maps_fix_modified_20261109`; docs snapshot `ct_maps_fix_docs_backup_20261109`; evidence
`ct_maps_fix_20261109.log`.

**Change:**

- The theme now registers one Maps API URL from `ct_script_google_map`:
  `https://maps.googleapis.com/maps/api/js?loading=async&callback=ctGoogleMapsCallback&libraries=marker`
  plus the `map_api_key` option when set. The old `callback=initMap` and the five hardcoded API tags were
  removed from `archive-hotel.php`, `archive-tour.php`, `contact.php`, `single-hotel.php` and
  `single-tour.php`.
- `ct_google_maps_bootstrap()` prints a small head script defining `ctWithGoogleMaps()`,
  `ctLoadMapAssets()` and `ctGoogleMapsCallback()`. Map callbacks wait for both DOM-ready and the API callback.
  The info-box and map scripts are registered but loaded dynamically after the API callback, so their
  top-level `google.maps` references no longer race the loader.
- `renderMap()` call sites in the archives, contact page, both singles, `templates/map.php` and the two
  shortcode map branches now run through `ctWithGoogleMaps()`. `single-hotel.php` queues `initMap()` the same
  way and uses `addEventListener('gmp-click', ...)` on the advanced marker.
- `citytours['map_api_key']` was populated with the key that had been hardcoded in the five templates; the old
  `citytours-transients` Redux cache option was deleted so it regenerates. No other option, post, user, order,
  product, role, capability, schema or plugin change.

**Verification:** PHP 8.3.14 and 8.4.0 lint **8/8** modified files OK. The ten public routes
(`/`, `/hotel/`, `/tour/`, both demo singles, `/contact-us/`, `/login/`, `/faqs/`, `/wishlist/`, `/cart/`)
returned **200**; `/checkout/` redirects to `/cart/`. Each response contained exactly **one** Maps API script
tag with `loading=async`, `callback=ctGoogleMapsCallback`, `window.ctMapAssets` and `window.ctWithGoogleMaps`;
no old key + `callback=initMap` tag and no PHP warning markers. Chromium sweep: **0 JS exceptions**; the
previous `initMap is not a function`, `google is not defined`, `OverlayView is not a constructor`,
`AdvancedMarkerElement` undefined and `NoApiKeys` errors are gone. One API loader request per page; no local
asset 404s. Opening the map on both archives and both singles renders a 450px map; the contact map is visible
at 450px. The only remaining console message is Google's `google.maps.Marker` deprecation warning emitted by
the vendor `js/map.min.js`; it is non-fatal and needs a separate Map-ID/AdvancedMarker vendor change, so it was
recorded rather than edited. `php_error.log` was unchanged by the browser sweep (815,510 bytes, last write
2026-11-08 09:46:04); a later read-only diagnostic with the wrong singular table names added two `wpdb`
table-name errors, documented in `verification.md` section 17.

**Rollback:** restore the eight files from `ct_maps_fix_20261109` under their original relative paths; restore
the `citytours` option from `citytours_option_before.json` (or set `map_api_key` back to `''`) and regenerate
the Redux cache. No schema or data rollback is required.

**Status:** **APPLIED / VERIFIED LOCALLY (2026-11-09)**. **QA-06 is resolved**; Google Maps key configuration
is done. The vendor `google.maps.Marker` deprecation warning, production key referrer/billing check and
production rollout remain open.

---

## QA-09 - Booking creation + admin order QA (2026-11-10)

**Task:** exercise the real hotel and tour booking handlers with disposable data, verify order/booking rows and
non-destructive wp-admin order list/filter/edit/save/status flows, then remove only the test rows.

**Date:** 2026-11-10

**Backups/evidence:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_bookings_20261110_010815` contains
`before_tables.sql` (the four order/booking tables), the before/after counts and max IDs, the created-row snapshot
`created_rows_before_cleanup.txt`, handler output and admin response HTML/headers, and `workdir.txt`. The temporary
admin cookie for user 1 (`manage_options`) was used only for HTTP QA and was not copied into the docs.

**Creation:** both orders were submitted through the real `ct_hotel_submit_booking()` /
`ct_tour_submit_booking()` handlers using the checkout nonce and `payment_method=bank_transfer`. Payments are
disabled, so no gateway was invoked.

- Hotel: hotel **181** / room **182**, **2027-01-10 -> 2027-01-12**, 1 room / 2 adults, total **1000.00**.
  Created order **43**, booking **7932814**, PIN **232033**; `wp_ct_hotel_bookings` row **3** had hotel 181,
  room 182, 1 room, 2 adults, 0 kids, total 1000.00. The order was `status=new`, `deposit_paid=1`,
  `mail_sent=0`, `payment_method=bank_transfer`.
- Tour: tour **184**, **2027-01-10**, 2 adults, total **600.00**. Created order **44**, booking **26240743**,
  PIN **670406**; `wp_ct_tour_bookings` row **3** had tour 184, date 2027-01-10, 2 adults, 0 kids, total
  600.00. The order was `status=new`, `deposit_paid=1`, `mail_sent=0`, `payment_method=bank_transfer`.
- A `pre_wp_mail` probe recorded **no** mail attempt, and no payment/PayPal call was observed. The thank-you page
  was deliberately not opened, so the confirmation-mail trigger was not exercised.

**Admin QA:** authenticated GETs returned **200** for the hotel list (`edit.php?post_type=hotel&page=orders`)
and tour list (`edit.php?post_type=tour&page=tour_orders`). The lists contained the disposable orders plus the
existing hotel orders **1/3** and tour orders **2/4**. Unauthenticated requests returned **302** to `wp-login.php`
with `reauth=1`. Hotel filters returned: `post_id=181` -> 43/3/1; `date_from=2027-01-10` -> 43;
`date_to=2027-01-12` -> 43; `booking_no=7932814` -> 43; `status=new` -> 43/3/1; `status=confirmed` -> 0.
Tour filters returned: `post_id=184` -> 44/4/2; `date=2027-01-10` -> 44; `booking_no=26240743` -> 44;
`status=new` -> 44/4/2. The date filters are exact matches on the selected column, not range filters.

Both edit forms rendered with the expected values. A no-op save of order **43** and order **44** returned
`updated=true` and the `Order saved` notice. Bulk **Mark as Confirmed** and **Mark as New** changed only the
disposable order status and returned `bulk_update=true&items=1`; existing orders 1-4 stayed `new`, and their
`created`/`updated` values were unchanged.

**Finding - QA-09 (2026-11-10; admin edit save data loss):** the edit save paths rebuild rows from the posted form
and the shared default-order array, but the forms do not carry every persisted field.

- Hotel save resets `wp_ct_order.location` and `location_desc` to empty because those fields are absent from the
  form and are replaced by defaults. The disposable order changed from `Cairo Intl Airport` / `Terminal 3, gate 5`
  to empty on a no-op save.
- Tour save performs the same `location`/`location_desc` reset and deletes/reinserts `wp_ct_tour_bookings`
  without the `details` column. The disposable tour booking's `details` became **NULL** on a no-op save; the
  rebuild also has no `st_id` input, so a non-zero `st_id` would be replaced by the default (not exercised).
- Hotel save rebuilds `wp_ct_hotel_bookings` without `room_price` / `tax`, so non-zero values would be reset to
  `0.00`; the disposable row already had zeroes, so the test did not demonstrate a changed value.
- `updated` changes on save, which is expected. The owner approved a follow-up fix; see below.

**Fix - QA-09 (2026-11-10, applied/verified):** backups are in
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa09_fix_20261110`
(`hotel-orders-admin-panel.php.bak`, `tour-orders-admin-panel.php.bak`).

- `inc/admin/hotel/orders-admin-panel.php` and `inc/admin/tour/orders-admin-panel.php`: on update, load the
  existing order and use its persisted value for any `ct_order_default_order_data('update')` field that the form
  did not post (for example `location`, `location_desc` and `address2`); `updated` is still refreshed.
- Hotel child-row rebuild: read the existing rows for the order before deleting them and carry
  `room_price`/`tax` into the rebuilt row matched by `room_booking_id` + `order_id`; new rows still default to
  `0.00`.
- Tour child-row rebuild: read the existing row before deleting it and carry `st_id` plus non-NULL `details`
  into the rebuilt row matched by `tour_booking_id` + `order_id`; new rows still default to `st_id=0` /
  `details=NULL`.
- No schema, capability, role or WooCommerce setting changed.

**QA-09 verification (2026-11-10):** disposable orders **45** (hotel) and **46** (tour) were seeded with
non-zero values (`location`/`location_desc`, hotel `room_price=850.00` / `tax=100.00`, tour `st_id=1` /
`details={"adults":{"adult_1":2},"kids":[]}`), opened in wp-admin and saved with every browser-submitted form
field, including the save button. Both returned `updated=true`; the preserved values were unchanged, order and
child-row IDs stayed the same, and existing orders **1-4** / booking rows **1-2** were unchanged. Submitting the
same forms without `id`/booking IDs then exercised the insert path: order **47** / hotel booking **5**
(`room_price=0.00`, `tax=0.00`) and order **48** / tour booking **5** (`st_id=0`, `details=NULL`) were created
correctly. All test rows were deleted; counts returned to orders **4**, hotel bookings **2**, tour bookings **2**,
add-service **0**. Both files lint clean on PHP **8.3.14** and **8.4.0**; `php_error.log` last write remained
**2026-11-09 06:42:53**. Temporary admin session tokens were destroyed and the cookie material was removed.

**Cleanup:** deleted only `wp_ct_order` **43/44**, `wp_ct_hotel_bookings` order_id **43**,
`wp_ct_tour_bookings` order_id **44** and any matching add-service rows in a transaction. Final counts are
orders **4**, hotel bookings **2**, tour bookings **2**, add-service bookings **0**; the QA rate-limit transients
were removed. Core counts remained users **7**, posts **150**, terms **41**, products **5**, reviews **0**,
currencies **0**, WC orders **0**. Setting spot-checks stayed unchanged (`woocommerce_currency=USD`,
`woocommerce_calc_taxes=no`, `users_can_register=1`, `default_role=subscriber`,
`wp_page_for_privacy_policy=3`). `php_error.log` was unchanged (last write **2026-11-09 06:42:53**); no new
booking/admin lines were added. The existing orders 1-4 and their booking rows were not edited.

**Rollback:** restore the two files from `ct_qa09_fix_20261110` to undo the QA-09 fix; no schema change. If the
original test rows had to be restored, use `before_tables.sql`; all four tables are in that dump.

**Status:** **VERIFIED / CLEANED UP (2026-11-10)** for booking creation and non-destructive admin order QA.
**QA-09 is resolved** (admin edit save data loss); destructive admin actions, confirmation e-mail delivery, PayPal
sandbox QA and production rollout remain approval-gated.

---

## RDX-1 - Bundled ReduxCore PHP 8.2/8.4 cleanup (2026-11-11)

**Task:** RDX-1 (plan 7b; owner-approved vendor exception, first use after P1-6a)
**Date:** 2026-11-11
**Files (38, all under `inc/lib/redux-framework/ReduxCore/`):**
- `framework.php`
- `inc/extensions/customizer/extension_customizer.php`
- `inc/extensions/import_export/extension_import_export.php`
- `inc/extensions/import_export/import_export/field_import_export.php`
- `inc/extensions/options_object/extension_options_object.php`
- `inc/extensions/options_object/options_object/field_options_object.php`
- `inc/fields/background/field_background.php`, `border/field_border.php`, `button_set/field_button_set.php`,
  `checkbox/field_checkbox.php`, `color/field_color.php`, `color_gradient/field_color_gradient.php`,
  `color_rgba/field_color_rgba.php`, `date/field_date.php`, `divide/field_divide.php`, `editor/field_editor.php`,
  `gallery/field_gallery.php`, `info/field_info.php`, `link_color/field_link_color.php`, `media/field_media.php`,
  `multi_text/field_multi_text.php`, `palette/field_palette.php`, `password/field_password.php`,
  `radio/field_radio.php`, `raw/field_raw.php`, `section/field_section.php`, `select/field_select.php`,
  `select_image/field_select_image.php`, `slider/field_slider.php`, `slides/field_slides.php`,
  `sortable/field_sortable.php`, `sorter/field_sorter.php`, `spacing/field_spacing.php`,
  `spinner/field_spinner.php`, `switch/field_switch.php`, `text/field_text.php`, `textarea/field_textarea.php`,
  `typography/field_typography.php` (all below `inc/fields/`)
- `config.php` was **not** changed.

**Change:** behaviour-neutral PHP 8.2/8.4 compatibility. Added `= null` to `$parent` in 18 field constructors;
declared `$parent`/`$field`/`$value` on 32 field classes and the 2 extension field classes (plus
`$is_field`/`$extension_dir`/`$extension_url` on the `options_object` field); declared
`old_opt_name`, `transients`, `transients_check`, `field_types`, `field_head`, `apiHasRun`, `googleArray`,
`validation_ran`, `field_name`, `upload_dir`, `upload_url` on the framework/extension classes. `null` defaults are
used where existing `isset()` checks mean "not loaded yet". `field_checkbox.php` now normalises array values with
a scalar-only loop instead of `array_map('strval')`. No field logic, constructor order, option key, section,
template, Markdown or asset change.

**Dependents checked:** `functions.php:93-97`, `Redux::setArgs/setSection` in `config.php`, the 288 `$ct_options`
reads, `inc/functions/template-functions.php` (`ct_remove_redux_menu`), Theme Options admin page, home, hotel
**33535**, tour **33537**.

**Verification:** backup `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx1_backup_20261111`; final `php -l`
**104/104** on PHP **8.3.14** and **8.4.0**; authenticated Theme Options GET **200** with 148 field containers,
26 sections and 258 inputs (same as before) and 0 error markers in the HTML; request log delta had **0**
implicit-nullable, **0** dynamic-property and **0** array-to-string entries; front-end home/hotel/tour **200**
with no new Redux lines. Full evidence in `verification.md` 19.3. No DB write or schema change.

**Rollback:** restore `ReduxCore` from `ct_rdx1_backup_20261111`. No database rollback needed.

**Status:** **APPLIED / REVIEW PENDING (2026-11-11)**.

---

## CB-5 - Bundled ct-booking.zip sync (2026-11-11)

**Task:** CB-5 (plan 7)
**Date:** 2026-11-11
**Files:**
- `inc/plugins/ct-booking.zip` - rebuilt from the active 1.2.1 plugin directory (old zip replaced; backup kept)
- `inc/functions/template-functions.php` - TGM `version` changed from `1.2` to `1.2.1` (line 1370)

**Change:** the theme's installer bundle now matches the hardened live plugin instead of upstream 1.2. The zip
contains one top-level `ct-booking/` folder with forward-slash entries: `ct-booking.php`, `uninstall.php` and
`languages/{ct-booking-ar.mo,ct-booking-ar.po,ct-booking.pot,en_US.mo,en_US.po}`. TGM therefore compares the
installed 1.2.1 against 1.2.1 and no longer offers the stale build. No live plugin file, DB row, option,
capability or schema was changed.

**Dependents checked:** `ct_register_required_plugins()` (`inc/functions/template-functions.php`),
`tgmpa_register` hook in `functions.php:163`, active `ct-booking/ct-booking.php`, home page.

**Verification:** backup
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb5_backup_20261111` (`ct-booking.zip.bak` 6,513 bytes,
`template-functions.php.bak`). New zip **10,251 bytes**, SHA-256
`3FD4AF0BADE019F12EA18F4D6FCB66438EDCA8ABA0006BA54F02F7260AF10928`. Extracted zip vs live plugin:
**0 hash differences** across all 7 files and **0 missing files** in either direction; **0** backslash entry
names. Zip header: `Version: 1.2.1`, `Requires PHP: 8.3`, `Text Domain: ct-booking`. Lint on **8.3.14** and
**8.4.0**: `template-functions.php`, `ct-booking.php`, `uninstall.php` all clean. Live plugin hashes before/after
are identical (7/7); active plugin list unchanged; home returned **200**; DB untouched.

**Rollback:** restore `ct-booking.zip.bak` to `inc/plugins/ct-booking.zip` and set the TGM `version` back to
`1.2` (or restore `template-functions.php.bak`).

**Status:** **APPLIED / REVIEW PENDING (2026-11-11)**.

---

## RDX-3 - Theme Options acceptance + PHP 8.4 validation fixes (2026-11-11)

**Task:** RDX-3 (plan 7b; owner-approved vendor exception)
**Date:** 2026-11-11
**Files (21, all under `inc/lib/redux-framework/ReduxCore/`):**
- `framework.php` - declared `$no_output = null`, `$no_panel_section = array()`, `$wp_data = array()`
- `inc/validation/**/validation_*.php` - all **20** validation classes now declare
  `public $parent; $field; $value; $current; $error; $warning;`
- `config.php` was **not** changed.

**Change:** behaviour-neutral PHP 8.2+ declarations found while exercising the real save/defaults/import-export
paths on PHP 8.4. The RDX-1 pass covered field classes but not validation classes. Uninitialised declarations
preserve the previous `isset()`/null behaviour; the framework properties use `null`/empty-array defaults for the
same reason. No option key, field logic, constructor order, section, template or asset change.

**Verification:** real HTTP AJAX on PHP 8.3.14: no-op save **success** (only the expected 21 non-rendered keys
dropped: 20 Woo settings while WooCommerce is inactive + orphan `custom_css[citytours`), modified save persisted
`hotel_posts=13`, Reset All returned `reload` (148 defaults), export **200** (159 keys, 0 value diffs), import
restored all **158** original values exactly. PHP 8.4.0 CLI invoked the same `wp_ajax_citytours_ajax_save` handler
and reproduced the same no-op/defaults/import hashes; post-fix log deltas contain **0** Redux
warnings/notices/deprecations/uncaught (only the pre-existing `_load_textdomain_just_in_time`). Theme Options
**200** (1,001,153 bytes, 148 fields, 26 sections, 258 inputs, 0 error markers); home/hotel **33535**/tour
**33537** **200**. `citytours` was restored byte-for-byte to **36,558** bytes / SHA-256 `037871F3...6118D` / 158
keys after every destructive test; `ct_order` 1403/1404 unchanged. Backup/tooling:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx3_20261111` (includes `validation_backup/`).

**Rollback:** restore the 20 validation files from `validation_backup/` and remove the three `framework.php`
declarations; no DB rollback needed. Full evidence in `verification.md` 19.4 and `qa-checklist.md` 12.12.

**Status:** **APPLIED / REVIEW PENDING (2026-11-11)**.

---

## RDX-2 - Request-scope Redux loading (2026-11-12)

**Task:** RDX-2 (plan 7b; owner-approved loading change)
**Date:** 2026-11-12
**Files:**
- `functions.php` - load `ReduxCore/framework.php` + `config.php` only for admin, Customizer preview, demo mode,
  or front-end requests with `enable-custom-styles`; otherwise set `$GLOBALS['ct_options']` from
  `get_option('citytours')`

**Change:** normal front-end requests no longer include the Redux framework/config or register the 26 Theme
Options sections. `$ct_options` is bootstrapped from the stored option, so the 403 theme/plugin reads keep
working. Redux is still loaded on admin pages, `admin-ajax.php`, Customizer previews and front-end requests
with Theme Options custom styles enabled (all four front-end typography output fields are gated by
`enable-custom-styles`). No option key, config, schema, capability, template or test fixture change.

**Dependents checked:** `functions.php` Redux bootstrap, `inc/lib/redux-framework/config.php` `get_pages()` and
section registration, `inc/functions/custom_style.php` (front-end dynamic CSS),
`inc/functions/template-functions.php` (`$ct_options` consumers and the `redux/citytours/panel/before` hook),
`inc/admin/importer/importer.php` (admin-only `ReduxFrameworkInstances`), `inc/frontend/custom_style.php`,
`ct-booking` `$ct_options` reads, Customizer preview, home/hotel/tour/login/REST.

**Verification:** five-run A/B with a temporary `SAVEQUERIES` mu-plugin: home **156 -> 151**, hotel **118 -> 114**,
tour **110 -> 106**. Removed per request: 5 `_redux_activation_redirect` reads/writes, `get_pages()` and the
`ct_get_all_available_currencies()` query from the config currency field options; 2-3 individual page reads
appear because `get_pages()` had also warmed the page cache. Front-end: home **200** (183,035 bytes), hotel
**33535** **200** (98,685), tour **33537** **200** (102,765), custom login **200** (66,887), REST types **200**
(8,685); 0 Redux/error markers on the three front-end pages. Theme Options **200** with 148 fields/26
sections/258 inputs and 0 error markers. Customizer preview and `enable-custom-styles=1` both still load Redux
(`redux_class=yes`) with dynamic CSS/WebFontConfig. `php -l` clean on 8.3.14 and 8.4.0. Exact `citytours`
option restore: 36,558 bytes, SHA-256 `037871F3...6118D`; `citytours-transients` `D0BC7B0B...A69AA6`; orders
1403/1404 and posts 33535/33536/33537 unchanged. Temporary audit mu-plugin removed; `mu-plugins` empty.
Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx2_20261112`.

**Rollback:** restore `functions.php` from `ct_rdx2_20261112/functions.php.before`; no DB rollback needed. Full
evidence in `verification.md` 19.5 and `qa-checklist.md` 12.13.

**Status:** **APPLIED / REVIEW PENDING (2026-11-12)**.

---

## RDX-4 phase 1 - WooCommerce Cart section ID (2026-11-13)

**Task:** RDX-4 phase 1 (config alignment; owner directed phase-by-phase implementation)
**Date:** 2026-11-13
**Files:**
- `inc/lib/redux-framework/config.php` - added explicit `'id' => 'cart'` to the WooCommerce Cart subsection

**Change:** The Cart section previously derived its ID from the localized title; the Arabic title
`سلة التسوق` sanitized to an empty string, so `Redux::processFieldsArray()` silently dropped the four Cart
fields. The explicit ID registers the section as `cart` and restores the four fields without changing any
option key, field ID, default or saved value. The four fields are read by `woocommerce/cart/*` and
`header.php`; impact is latent while WooCommerce is inactive and its integration option is off.

**Dependents checked:** `Redux::setSection()`/`processFieldsArray()`; WooCommerce Cart templates;
`header.php` mini-cart; Theme Options base inventory (27 sections/148 fields) and WooCommerce-stub inventory
(32 sections/169 fields/157 option fields); duplicate section/field IDs; saved `citytours` option.

**Verification:** `php -l` clean on 8.3.14 and 8.4.0. WooCommerce-stub CLI inventory: **32** sections,
**169** field containers, **157** option fields, **0** duplicate IDs; Cart section `cart` has **4** fields;
all four `cart_*` fields registered with `section_id=cart`. Base inventory unchanged: **27/148/136**.
Saved option unchanged: **36,558** bytes, SHA-256 `037871F3...6118D`, 158 keys; transients `D0BC7B0B...A69AA6`;
orders 1403/1404 and posts 33535/33536/33537 unchanged; home/hotel **33535**/tour **33537** **200**. New
`config.php` SHA-256 `1D0F8F25...9F0A3`. Backup: `...\ct_rdx4_fix1_20261113` (`config.php.before`, pre-fix
inventories).

**Rollback:** restore `config.php.before` to `inc/lib/redux-framework/config.php`; no DB rollback needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-13)**.

---

## RDX-4 phase 2 - explicit IDs for remaining WooCommerce sections (2026-11-13)

**Task:** RDX-4 phase 2 (config alignment; owner continued phase-by-phase implementation)
**Date:** 2026-11-13
**Files:**
- `inc/lib/redux-framework/config.php` - added explicit `'id'` values to the `Woocommerce Integration`, `Shop` and `Single Product` subsections

**Change:** added `'id' => 'woocommerceintegration'`, `'id' => 'shop'` and `'id' => 'singleproduct'`.
The values are the exact IDs Redux previously derived from the English titles, so the registered section tree,
field IDs and option keys are unchanged. The explicit IDs close the same empty-section-ID failure mode that
phase 1 fixed for Cart if these titles are translated later. No default, saved value or option key changed.

**Dependents checked:** `Redux::setSection()`/`processFieldsArray()`; WooCommerce Shop, Single Product,
integration and Cart templates; raw section tree; Theme Options base and WooCommerce-stub inventories;
duplicate/empty section IDs; saved `citytours` option.

**Verification:** `php -l` clean on 8.3.14 and 8.4.0. Exact three-line diff. WooCommerce-stub section tree is
**byte-identical before/after** (SHA-256 `2D0FB519EBD16EB6FB8A003EFE71F4935277A82E4D677110CC40ED921B316AEE`):
**32** sections / **169** field containers / **157** option fields / **0** empty or duplicate section IDs.
Target sections: `woocommerceintegration` **1** field, `shop` **7**, `singleproduct` **9**, `cart` **4**. Base
inventory unchanged: **27 / 148 / 136**. Saved option unchanged: **36,558** bytes, SHA-256
`037871F3...6118D`, 158 keys; transients `D0BC7B0B...A69AA6`; orders 1403/1404, posts 33535/33536/33537 and
user 11317 unchanged; home/hotel **33535**/tour **33537** **200**. New `config.php` SHA-256
`A5C5DAAB...FF7E6D`. Backup: `...\ct_rdx4_fix2_20261113` (`config.php.before`, before/after section trees).

**Rollback:** restore `config.php.before` to `inc/lib/redux-framework/config.php`; no DB rollback needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-13)**.

---

## RDX-4 phase 3 - wire the four missing-read settings (2026-11-13)

**Task:** RDX-4 phase 3 (config alignment; owner continued phase-by-phase implementation)
**Date:** 2026-11-13
**Files:**
- `inc/lib/redux-framework/config.php` - added `header_content`, `fix_ex_rate`, `visa_permalink` and `product_header_content` settings; updated the Permalinks help copy

**Change:** added the four settings that theme code already reads but the Redux config did not define:
`header_content` (Header Style, editor), `fix_ex_rate` (Currency Settings, switch, default false),
`visa_permalink` (Permalinks, text, default empty) and `product_header_content` (Single Product, editor,
WooCommerce-conditional). `ct_get_header_content()` already uses the two header keys, the visa rewrite
registration already reads `visa_permalink`, and the currency admin already gates its editable exchange-rate
field on `fix_ex_rate`. The Permalinks help now mentions Visa. No option key was written; every new setting
keeps its existing fallback until an administrator saves it.

**Dependents checked:** `ct_get_header_content()` callers (page, post, blog, archive, hotel, tour, product,
flight, visa, wishlist); visa post-type rewrite signature; currency admin edit form; Theme Options base and
WooCommerce-stub inventories; duplicate field IDs; saved `citytours` option.

**Verification:** `php -l` clean on 8.3.14 and 8.4.0. Diff is **28 insertions / 1 deletion** (four field blocks
plus the Permalinks copy line). WooCommerce-stub inventory: **32** sections / **173** field containers / **161**
option fields / **0** duplicate field IDs. Base inventory: **27 / 151 / 139** (previously **27 / 148 / 136**).
Registration: `header_content` in `header-settings` (editor), `fix_ex_rate` in `currency-settings` (switch,
default `false`), `visa_permalink` in `permalink-settings` (text, default `''`), `product_header_content` in
`singleproduct` (editor, WooCommerce only). Saved option unchanged: **36,558** bytes, SHA-256
`037871F3...6118D`, 158 keys; transients `D0BC7B0B...A69AA6`; orders 1403/1404, posts 33535/33536/33537 and
user 11317 unchanged; rewrite signature stable; home/hotel **33535**/tour **33537** **200**. New `config.php`
SHA-256 `81CB98CD...6540C`. Backup: `...\ct_rdx4_fix3_20261113`.

**Rollback:** restore `config.php.before` to `inc/lib/redux-framework/config.php`; no DB rollback needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-13)**.

---

## RDX-4 phase 4 - correct the cs_pos default (2026-11-14)

**Task:** RDX-4 phase 4 (remaining defaults/copy; owner continued phase-by-phase implementation)
**Date:** 2026-11-14
**Files:**
- `inc/lib/redux-framework/config.php` - changed the `cs_pos` default from invalid `before` to `right_space`

**Change:** the Currency Symbol Position field offered only `left`, `right`, `left_space` and `right_space`,
but defaulted to `before`. The live option is `right_space`, so the default now matches the site's current
value and remains a valid choice on reset/new install. `ct_get_price_format()` still falls back to `left` when
the saved option is empty; that fallback was not changed. No option key or other setting was changed.

**Dependents checked:** `ct_get_price_format()` normal/special formats, live `citytours` option, Theme Options
defaults, front-end price rendering, option/transient/fixture state.

**Verification:** `php -l` clean on 8.3.14 and 8.4.0. Exact one-line diff (`before` -> `right_space`). Redux
reports default `right_space` and allows it; live option remains `right_space`. With the live option the normal
format is `%2$s&nbsp;%1$s` and special format `<span>%2$s&nbsp;<sup>%1$s</sup></span>`; with an empty option the
unchanged fallback is still left (`%1$s%2$s`). Saved option unchanged: **36,558** bytes, SHA-256
`037871F3...6118D`, 158 keys; transients `D0BC7B0B...A69AA6`; fixtures unchanged; rewrite signature stable;
home/hotel **33535**/tour **33537** **200** with identical byte counts. New `config.php` SHA-256
`FC59FF92...47C8`. Backup: `...\ct_rdx4_fix4_20261114`.

**Rollback:** restore `config.php.before` to `inc/lib/redux-framework/config.php`; no DB rollback needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-14)**.

---

## RDX-4 phase 5 - correct map_api_key textdomain (2026-11-14)

**Task:** RDX-4 phase 5 (remaining copy/code issue; owner continued phase-by-phase implementation)
**Date:** 2026-11-14
**Files:**
- `inc/lib/redux-framework/config.php` - changed the `map_api_key` title/subtitle/description textdomain from `trav` to `citytours`

**Change:** the three Google Map API Key strings were wrapped in `__()` with the `trav` textdomain, but the theme
loads `citytours`; they could never receive the theme's Arabic translations. All three now use `citytours`. No
option key, default, field ID or saved value changed.

**Dependents checked:** `map_api_key` registration, theme textdomain/translation loading, Theme Options copy,
option/transient/fixture state, front-end pages.

**Verification:** `php -l` clean on 8.3.14 and 8.4.0. Diff is **3 insertions / 3 deletions**, all three strings
in the same field. Static scan finds **0** remaining `'trav'` textdomain literals in `config.php`; the field is
still registered as `map_api_key`/`text`. Saved option unchanged: **36,558** bytes, SHA-256
`037871F3...6118D`, 158 keys; transients `D0BC7B0B...A69AA6`; fixtures unchanged; rewrite signature stable;
home/hotel **33535**/tour **33537** **200** with identical byte counts. New `config.php` SHA-256
`71833FC4...1AFD`. Backup: `...\ct_rdx4_fix5_20261114`.

**Rollback:** restore `config.php.before` to `inc/lib/redux-framework/config.php`; no DB rollback needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-14)**.

**Owner decision (2026-11-14):** unused/no-op fields will **not** be deleted or hidden. They remain registered and
documented; no schema/option cleanup is planned.

---

## TD-1 - theme textdomain load order and taxonomy-meta init (2026-11-15)

**Task:** TD-1 (early `citytours` textdomain warning; follow-up to RDX-4)
**Date:** 2026-11-15
**Files:**
- `functions.php` - moved `load_theme_textdomain()` + `register_nav_menus()` into `ct_setup_theme()` on `after_setup_theme` priority `0`; deferred the `config.php` include to `ct_load_redux_config()` on priority `1`
- `inc/functions/taxonomy-meta.php` - moved `Tax_Meta_Class` setup from file scope into `ct_taxonomy_meta_init()` on `init` priority `1`

**Change:** WordPress 6.7+ loads `citytours` translations on the first `__()` call. The old file-scope
`register_nav_menus()` and `config.php` translations ran before `after_setup_theme`, producing
`_load_textdomain_just_in_time`, leaving early strings untranslated and printing an 851-byte PHP notice at the
top of every front-end page. The textdomain is now loaded at `after_setup_theme` priority 0, before the deferred
`config.php` at priority 1 and Redux's `createRedux` at priority 10. The taxonomy meta labels now register on
`init` priority 1, which removes the remaining early admin translation call. No option key, schema, role,
capability or template changed.

**Dependents checked:** `functions.php` bootstrap order, `config.php` load timing, Redux `createRedux` hook,
`ct_remove_redux_menu`, nav-menu registration, taxonomy meta screens, Theme Options render, front-end/hotel/tour
templates, option/transient/fixture state.

**Verification:** `php -l` clean on 8.3.14 and 8.4.0. Front verifier: textdomain loaded, **0** warnings, menus
`header`/`footer`/`header-menu`, Redux not loaded, 158 option keys. Admin verifier: textdomain loaded, **0**
warnings, `config_action_priority=1`, Redux instance present with **27** sections. A negative control with the old
`functions.php` reproduced the warning. Authenticated HTTP: Theme Options **200** / 999,646 B with Redux present;
Tour Types **200** / 529,337 B with `ct_tax_icon_class` present; both clean. Front HTTP: home **200** / 182,184 B,
hotel **33535** **200** / 97,834 B, tour **33537** **200** / 101,914 B. Each page is exactly **851 B** smaller
than the 19.11 baseline; the removed block is the visible `_load_textdomain_just_in_time` notice. Saved option
unchanged: **36,558** bytes, SHA-256 `037871F3...6118D`, 158 keys; transients `D0BC7B0B...A69AA6`; fixtures and
rewrite signature unchanged; `mu-plugins` empty. Exact option/transient restore verified after every admin test;
QA session-token metadata for user **11317** restored. New hashes: `functions.php`
`330C28EE...B3C1`, `taxonomy-meta.php` `DB71DAAF...25E8`. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_textdomain_fix_20261114` (`functions.php.before`,
`taxonomy-meta.php.before`, verifier and restore scripts).

**Residual:** `languages/ar.po` has no Google Map API Key entries, so the map field copy still falls back to
English; adding them is a separate translation-only change. The admin `get_pages()`/currency-option overhead is
unchanged.

**Rollback:** restore `functions.php.before` and `taxonomy-meta.php.before` to their theme paths; no DB rollback
needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-15)**.

---

## TDX-1 - Customizer `$controls` dynamic-property declaration (2026-11-15)

**Task:** TDX-1 (PHP 8.2+ dynamic property in the bundled Redux Customizer extension; follow-up to RDX-1/TD-1)
**Date:** 2026-11-15
**Files:**
- `inc/lib/redux-framework/ReduxCore/inc/extensions/customizer/extension_customizer.php` - declared
  `private $controls = array();` with the other declared properties

**Change:** `ReduxFramework_extension_customizer` wrote `$this->controls[...]` at line **561** and read it at line
**625** without declaring the property, so PHP 8.2+ reported `Creation of dynamic property
ReduxFramework_extension_customizer::$controls is deprecated` on every Customizer request (in the HTML and in
`php_error.log`). The property is now declared once, next to `$options`. This is a recorded vendor exception in the
bundled ReduxCore; the Redux **3.5.7.10** version and all field/config logic are unchanged, and the class only
fills and reads the array itself, so behaviour is identical.

**Dependents checked:** Redux Customizer extension loading, `field_render()` lookup of a section field by ID,
redraw/save flows, Theme Options (non-Customizer) render, Customizer section/panel registration, option/transient
state, fixtures.

**Verification:** `php -l` clean on 8.3.14 and 8.4.0; 811 -> 812 lines, byte diff shows exactly the one inserted
line; SHA-256 `165C7A08...8B30` -> `526165AF...CA1B`. Baseline authenticated `wp-admin/customize.php`: **200** /
**2,159,898** bytes with the deprecation in the HTML and in the **25,538**-byte log delta. After the fix, the same
request returned **200** / **2,159,609** bytes (**289** B smaller), no `dynamic property` or `extension_customizer`
log lines, and `customize-control`/`#customize-theme-controls` still present. Saved option **36,558** bytes /
`037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6`; orders **1403/1404**, posts
**33535/33536/33537**, user **11317** unchanged; rewrite signature stable; `mu-plugins` empty. Exact
option/transient restore and QA session-token restore verified after the request. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_tdx1_controls_20261115` (`extension_customizer.php.before`,
`.after`, `customizer_before.html`, `customizer_after.html`).

**Residual:** none for this deprecation. PHP **8.4** HTTP validation still needs the Apache/PHP switch; the vendor
`google.maps.Marker` warning is unchanged.

**Rollback:** restore `extension_customizer.php.before` to the theme path; no DB rollback needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-15)**.

---

## RDX-4 phase 6 - Theme Options field-option query scoping (2026-11-16)

**Task:** RDX-4 phase 6 (admin `get_pages()`/currency-option load overhead; follow-up to RDX-2/RDX-4)
**Date:** 2026-11-16
**Files:**
- `inc/lib/redux-framework/config.php` - added `ct_options_fields_needed()`; `$options_pages` and the two currency selects now build their option lists only on screens that render them

**Change:** `config.php` is included on every admin/admin-ajax request so Redux can register its menu, but it
called `get_pages( 'sort_column=post_parent,menu_order' )` at include time to fill the 14 page selectors and
called `ct_get_all_available_currencies()` twice for the two currency fields. Both are only rendered by Theme
Options, the Customizer and Customizer ajax. The new helper returns true for `admin.php?page=theme_options`,
`customize.php`, and `admin-ajax.php` with `wp_customize` or an action containing `customize`; it returns false
otherwise (including non-admin requests). `$options_pages` now starts as `array( '' => 'Select a page:' )` and
only merges the page list when the helper is true; both currency fields share
`$ct_currency_options = ct_options_fields_needed() ? ct_get_all_available_currencies() : array();`. No option
key, field, default, save path, schema or template changed; the `data => 'pages'` alternative was rejected
because it caps at 20 pages and drops the placeholder.

**Dependents checked:** Redux menu registration, Theme Options page render and save, Customizer render/save and
Customizer ajax, the two currency selects, the 14 page selects, admin dashboard/order/post-edit screens,
front-end and demo-mode config loading, option/transient state, fixtures.

**Verification:** `php -l` clean on 8.3.14 and 8.4.0; file 81,330 -> **82,754** bytes, 1893 -> 1934 lines;
SHA-256 `71833FC4...1AFD` -> `D04A89FF...FF38`. Temporary query-audit mu-plugin, 5-screen A/B with the config
swapped back and forth: dashboard **116 -> 115**, order **1403** edit **101 -> 100**, new hotel form
**122 -> 121**, Theme Options **93 -> 93**, Customizer **119 -> 119**. Query diff on the three scoped screens:
`-1` page query, `-1 SELECT * FROM wpstg0_ct_currencies`, `+1 SELECT * FROM wpstg0_posts WHERE ID = 809 LIMIT 1`
(the core privacy-policy lookup that `get_pages()` used to prime), so the net saving is **1 query** plus the
full page result set per non-Theme-Options admin request. All five screens returned **200** with identical byte
sizes and identical HTML after normalising per-session nonces, timestamps and the auto-draft ID. Final clean
Theme Options GET: **200** / 999,646 B, **14** page dropdowns with **34** options each including page **809**,
`def_currency` still populated; `page=currencies` **200** / 345,930 B. Saved option **36,558** bytes /
`037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6`; orders **1403/1404**, posts
**33535/33536/33537**, user **11317** unchanged; rewrite signature stable; `mu-plugins` empty. Test auto-drafts
**33547-33550** deleted (pre-existing **33540-33546** untouched); QA session token and option restored after
every run. Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_admin_scope_20261115` (`config.php.before`,
`.after`, `measure.ps1`, `diff_audit.php`, `cmp_html.php`, query logs).

**Residual:** the page list is only built on Theme Options, `customize.php` and Customizer ajax; a future admin
screen that renders these fields outside those contexts would show only the `Select a page:` placeholder.
`enable-custom-styles` is empty on this copy, so normal front-end requests never include `config.php`; if it is
enabled later the helper also skips both queries there.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-16)**.

---

## Owner sign-off - 2026-11-16

**Approved:** RDX-1, RDX-2, RDX-3, CB-5, RDX-4 phases 1-6, TD-1 and TDX-1. The owner instruction was
**"اعتمد ماهو منفذ"** (approve what has been implemented). This sign-off covers the test copy `agazatmasr` only;
it does **not** authorise a production rollout, OPcache/`php.ini` tuning, or the other approval-gated items
(maps migration, PayPal sandbox, confirmation-email delivery, P1-6a vendor exception, production key
restrictions). All review-pending statuses recorded for those tasks on 2026-11-11 … 2026-11-16 are now
**approved**.

---

## TDX-2 - Arabic map strings in the language pack (2026-11-16)

**Task:** complete the deferred Arabic translation of the three `map_api_key` strings in Theme Options
(follow-up to RDX-4 phase 5; the last item after phase 6).

**Root cause found first:** WordPress **7.1** changed `load_theme_textdomain()`. It no longer loads a file; it
only records the theme path as a fallback in `WP_Textdomain_Registry`. `WP_Textdomain_Registry::get_path_from_lang_dir()`
searches `wp-content/languages/themes/` first and only falls back to the theme `languages/` directory when no
language pack exists (verified in `wp-includes/l10n.php` and `class-wp-textdomain-registry.php`). On this site
the live file is therefore `wp-content/languages/themes/citytours-ar.mo` (**538** translated strings), not
`themes/citytours/languages/ar.mo`. The three map strings were present in the language-pack PO with an empty
`msgstr`, so translating only the theme files had no visible effect.

**Files changed:**
- `languages/ar.po` / `languages/ar.mo` (theme): three `msgstr` values added and source refs corrected to
  `config.php:222-224`; MO rebuilt from the old MO so the existing **27** translations are preserved
  (**27 -> 30** entries).
- `wp-content/languages/themes/citytours-ar.po` / `citytours-ar.mo` (language pack; owner approved this scope
  on 2026-11-16): same three `msgstr` values and source refs; MO rebuilt from the old MO so all **536** existing
  entries are preserved (**536 -> 539** entries).

**Translations:**

| `msgid` | `msgstr` |
|---|---|
| `Google Map API Key` | `مفتاح Google Maps API` |
| `Input API key to show Google Maps` | `أدخل مفتاح API لعرض خرائط Google` |
| `If you don't have Map API key, you can get from <a href="…">Here</a>` | `إذا لم يكن لديك مفتاح Map API، يمكنك الحصول عليه من <a href="…">هنا</a>` |

**Verification:** CLI `__()` for the three strings now returns Arabic (previously English) while `View on map`
and `Filters` still resolve; an authenticated `wp-admin/admin.php?page=theme_options` GET returned **200** /
**999,737** B with the Arabic field title, subtitle and description (`data-id="map_api_key"`), and the English
`Google Map API Key` label is absent. The MO rebuilds were checked entry by entry: all existing translations and
headers are byte-identical, the **5** plural entries keep their plural forms, and both POs are valid UTF-8.
Theme `ar.po` **200,600 -> 200,878** B (`C4F56C43...D5A9A` -> `8F58D73E...68C7D`), theme `ar.mo`
**2,065 -> 2,445** B (`5D44ED25...BE0D9` -> `4EFE2D28...2B53`), language-pack PO **222,111 -> 222,389** B
(`C06644D3...C7E1` -> `5A4F82A3...B9D54`), language-pack MO **45,348 -> 43,000** B
(`20B5E281...0F2` -> `D6239210...66E5A`). The language-pack MO is smaller because `MO::export_to_file`
re-encoded the same 536 entries without the old file's extra table/padding; every entry and header was verified
identical.

**State restored:** `citytours` **36,558** B / **158** keys / `037871F3...6118D`; `citytours-transients`
**63** B / `D0BC7B0B...A69AA6`; orders **1403/1404**, posts **33535/33536/33537**, user **11317** unchanged;
rewrite signature `1bd9de70...` / `eb3dcd41...` stable; `mu-plugins` empty. The admin GET left
`fix_ex_rate`/`visa_permalink` and a bumped `last_save` behind from an earlier run; both were removed and the
transient was restored to `last_save=1794308321`, reproducing the documented baseline hashes exactly. The QA
session token was restored.

**Residual:** the language pack is outside the theme, so a future theme update or a WordPress language-pack
update can overwrite the three entries again (the theme `ar.po` keeps them as a fallback for installs without a
language pack). Two unrelated PO/MO drifts already existed and were left untouched: `All countires` and
`%s customer review` are translated in the language-pack PO but were missing from the pre-task MO.

**Rollback:** restore `langpack-ar.po.before` / `langpack-ar.mo.before` and the theme `ar.po.before` /
`ar.mo.before` from `C:\Users\mohan\AppData\Local\Temp\opencode\ct_map_i18n_20261116`; no DB rollback needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-16)**.

---

## CSS-1 - Migrate the orphan `custom_css[citytours` payload (2026-11-16)

**Task:** close the last RDX-4 open item: owner review of the 871-byte payload stored under the malformed
option key `custom_css[citytours`, followed by migration if the rules are still wanted.

**Owner decision:** on 2026-11-16 the owner reviewed the payload and answered **"نعم — رحّلها إلى custom_css"**
(yes, migrate it). This is the explicit approval required by the orphan-CSS policy; no production rollout.

**Payload review:** 871 B / 61 lines / SHA-256 `8df70c436e5499d87a1ffd8dcfaecae3c553a48d58db3da4f79ce4dddf410533`.
All rules are site-specific and functional, not demo leftovers:

| Selector | Purpose |
|---|---|
| `.footer-links .block:first-child` + `.social-links` (max-width 600px) | stack the mobile footer blocks |
| `.blog1` (min-width 991px) | two-column blog grid and image sizing |
| `#elementor-panel-state-loading` | hide the Elementor loading overlay |
| `.mob-style` + `.elementor-page-28742 …` (max-width 500px) | Elementor page **28742** column ordering |

`custom_css` and `custom_js` were both empty; no `_custom_css`/`custom_css` post meta or term meta existed
anywhere. `ct_sanitize_inline_css()` only escapes `</style`, so the payload survives untrimmed.

**Change (data only, no code):** inside the `citytours` option, `custom_css` was set to the reviewed payload and
the malformed `custom_css[citytours` key was removed. The two known admin-GET strays (`fix_ex_rate`,
`visa_permalink`) were removed in the same reconcile step. No theme or plugin file changed.

**Results:**

| Item | Before | After |
|---|---|---|
| `citytours` option | 36,610 B / 160 keys / `7B31D0FE...B31D7` (baseline + 2 strays) | **36,523 B / 157 keys / `2AEAA3B8...1A027`** |
| `custom_css` | 0 B | **871 B** / `8DF70C43...10533` |
| `custom_css[citytours` | 871 B | **removed** |
| `custom_js` | 0 B | 0 B |
| `citytours-transients` | 63 B / `D0BC7B0B...A69AA6` | unchanged |

**Verification:** front page HTTP **200** / 183,145 B; the payload is emitted in
`<style id='ct_style_main-inline-css'>` (915 B block = newline + the 871 B payload + WordPress's
`/*# sourceURL=... */` comment) and all eight distinctive selectors are present. Authenticated Theme Options GET
returned **200** / 1,001,423 B with `name="citytours[custom_css]"`, the Redux options blob carrying the exact
871 B value, and no malformed-key occurrence; the ace-editor `<pre>`/`<textarea>` show 869 B because the HTML
markup drops the payload's two trailing newlines for display only. PHP 8.4 CLI reproduces the same option hash,
sanitizer identity, `!important` rules and page-28742 ordering. Fixtures, rewrite signature and `mu-plugins`
unchanged; the QA session token and `last_save=1794308321` were restored.

**Residual:** the malformed key was created by an older save/import path; the current field posts
`citytours[custom_css]` correctly, so no active writer recreates it, but there is no defensive filter that would
drop a stray key containing `[`. Adding one is a code change and was **not** done here. Separately, the
registered `fix_ex_rate`/`visa_permalink` fields (phase 3) are still re-materialised by Redux on admin-side
initialisation, so an admin request after this task can re-add those two keys and bump `last_save`; strip them
after each admin check, as documented since RDX-4.

**Rollback:** restore `citytours.raw.before` from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_custom_css_20261116` (byte-exact pre-migration option), or set
`custom_css` back to `''` and re-add the removed key. The reviewed payload is also archived as
`orphan_custom_css.css`.
**Status:** **APPLIED (2026-11-16)**.

---

## PHP 8.4 HTTP validation + template `$posts` reference fix (2026-11-17)

**Task:** close the "real PHP 8.4 HTTP" item and triage the single `Warning</b>` seen on the hotel and tour single
pages. The WAMP multiple-PHP switch and `Restart-Service wampapache64` still fail, so the site was served by PHP
**8.4.0**'s built-in server on `127.0.0.1:8090` (docroot `C:\wamp64\www`, `Host: localhost`, `display_errors=1`,
`E_ALL`, `opcache.enable=0`) with a test-only router that adds `X-CT-PHP-Version`. This is the `cli-server` SAPI,
not Apache/mod_php; Apache stays on PHP **8.3.14** (`mod_fcgid`).

**Initial results:** home **200** / 182,913 B, login **200** / 66,765 B, hotel **200** / 98,563 B, tour **200** /
102,643 B, `blog2` **200** / 116,070 B, `wp-login.php` **302** → `/wordpress/login/`, probe **200** / 122 B (157
option keys, `custom_css` 871 B, orphan key absent); every response reported `php=8.4.0`. The only diagnostic was
one `Warning: Undefined array key 0 in …/class-wp-query.php on line 3884` on hotel **33535** and tour **33537**.

**Root cause:** `WP::register_globals()` (`wp-includes/class-wp.php:671`) binds
`$GLOBALS['posts'] = & $wp_query->posts`. `single-hotel.php` and `single-tour.php` assigned their related-post
result to `$posts` at template scope, so `$posts = get_posts($args)` replaced the main query's posts array with the
related list while `post_count` stayed 1. At the end of the main loop `have_posts()` calls `rewind_posts()`, which
reads `$this->posts[0]` and warned because the array was empty. Probes showed `loop_end post_count=1
current_post=0 posts_keys=[]` and the empty state appearing between the related query's `posts_pre_query` and the
template's `wp_reset_postdata()`. Contributing data issue, unchanged: `get_post_meta($post_id, '_hotel_related')` /
`'_tour_related'` are read without `true`, so `post__in` is a nested array (`[[]]`) and the related query returns
nothing - which is why the main array became empty instead of being replaced by real related posts.

**Change:** renamed the template variable (`$posts` → `$related_posts`, two lines per file) in
`single-hotel.php` and `single-tour.php`. Template only: no DB, option, fixture, plugin or WP-core change.

**Verification:**

| Check | Before | After |
|---|---|---|
| PHP 8.4.0 hotel 33535 | 200 / 98,563 B / 1 `Warning</b>` | **200 / 98,426 B / none** |
| PHP 8.4.0 tour 33537 | 200 / 102,643 B / 1 `Warning</b>` | **200 / 102,506 B / none** |
| PHP 8.4.0 home / login / `blog2` / probe | 200 / 200 / 200 / 200 | unchanged bytes, `errors=[]` |
| `/__ct_render` loop probe | `posts_keys=[]`, `last_error=Undefined array key 0` | `posts_keys=[0]`, `last_error=none` |
| Apache 8.3.14 home / hotel / tour | (warning previously documented) | **0** warnings; 182,866 / 98,379 / 102,459 B |
| `php -l` on both templates (8.3.14 + 8.4.0) | - | no syntax errors |
| State after the run | - | `citytours` 36,523 B / 157 keys / `2AEAA3B8…1A027`; transients `D0BC7B0B…A69AA6`; no strays; fixtures 1403/1404, 33535-33537, 11317 unchanged; `redux_loaded=no` |

The 8.4 server was stopped and port **8090** released. Evidence:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_php84_http_20261117` (`router84.php`, `fetch84.php`, pre/post
reports and bodies, `trace.log`, `rollback_single_posts.md`).

**Residual:** with a late error handler above Query Monitor's, PHP 8.4 emits
`str_replace(): Passing null to parameter #3 ($subject) … deprecated` from `capital_P_dangit()`
(`wp-includes/formatting.php:5784`) when the theme passes null content to `the_content`/`the_excerpt`:
`single-hotel.php:161`, `templates/tour/loop-grid.php:20`, `templates/home-blog.php:71`,
`templates/template-home-elementor.php:151`. Query Monitor sets `display_errors=0`, so they are absent from every
response body; guarding those calls is a separate code change. Contact/FAQ/terms pages were not in the matrix
because page IDs 178/218/219 no longer resolve. `cli-server` cannot replace an Apache/mod_php run, and the
Apache/PHP switch remains unavailable.

**Rollback:** rename `$related_posts` back to `$posts` in the two templates; no DB rollback needed.
**Status:** **APPLIED / REVIEW PENDING (2026-11-17)**.

---

## Related-meta normalisation + `the_content` probe-artifact correction (2026-11-17)

**Task:** close the two §19.17 follow-ups - the "hidden" PHP 8.4 `capital_P_dangit()` deprecation and the nested
`_hotel_related`/`_tour_related` value in `post__in`. Test copy only; no cache layer, no DB/data change, no Redux
change.

**Finding 1 - the deprecation was a test-harness artifact.** `router84.php` probed `the_content` in its action
loop (`add_action()` with a zero-return closure, `accepted_args` 0). `WP_Hook::apply_filters()` passes `null` in
that case, so `capital_P_dangit()` received `null` and PHP 8.4 reported
`str_replace(): Passing null to parameter #3 ($subject) … deprecated` (`wp-includes/formatting.php:5784`). A value
tracer showed the content intact (`len=220` at priorities 0-9.5, `221` at 10.5) and `null` at the probe closure;
the chain dump listed the extra `10=closure`/`11=closure` probes. The harness now uses
`add_filter('the_content', …, 10, 1)` returning the value. A DB probe confirmed 0 `NULL` `post_content` and 0
`NULL` `post_excerpt` rows, so the theme call sites never receive null: **no theme guard was added**.

**Finding 2 - nested related meta.** `_hotel_related`/`_tour_related` is stored either as one row per ID (real
content) or as a single serialised array (fixtures **33535/33537** → `[[]]`). Passing the raw value to `post__in`
produced `… ID IN (0) …` - a query that can never match.

**Change:**
1. `inc/functions/functions.php` (~line 977): new `ct_normalize_related_ids()` - flattens one level, skips
   non-scalars, `absint()`, unique, `array_values()`.
2. `single-hotel.php:26` / `single-tour.php:48`: read the meta through the helper.
3. `single-hotel.php:292` / `single-tour.php:350`: `$related_posts = !empty($related_ht) ? get_posts($args) : array();`
   (preserves "zero related items" output for `[[]]` and avoids the useless query).

**Verification:**

| Check | Before | After |
|---|---|---|
| PHP 8.4.0 `/__ct_render` hotel / tour / home | (harness faked 22 deprecations) | **98,426 / 102,506 / 182,913 B, 0 deprecations, `last_error=none`** |
| PHP 8.4.0 fixtures | - | 98,426 / 102,506 B, 0 related cards, 0 diagnostics |
| Apache 8.3.14 hotel **186** / tour **595** | 130,528 / 127,180 B, 4 cards | **identical bytes and related markup** (`before_*.html` vs `after_*.html`) |
| Apache 8.3.14 fixtures | - | 98,379 / 102,459 B, 0 related cards, 0 diagnostics |
| Nested `post__in` query | `ID IN (0)` - 1 query, 0 rows | **0 queries** (`!empty()` guard) |
| Helper unit probe | - | flat/serialised/mixed/deep/negative shapes normalised as specified |
| `php -l` (8.3.14 + 8.4.0) | - | clean on the three files |
| State / fixtures | - | option 36,523 B / 157 keys / `2AEAA3B8…1A027`; transients `D0BC7B0B…A69AA6`; `custom_css` unchanged; fixtures 1403/1404, 33535-33537, 11317 unchanged |

**Evidence:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_related_fix_20261117` (`probe_helpers.php`,
`probe_query_cost.php`, `probe_query_sql.php`, `before_*`/`after_*` HTML) and
`…\ct_null_content_20261117`; corrected router in `…\ct_php84_http_20261117\router84.php`. Details
`verification.md` §19.18, `qa-checklist.md` §12.26.

**Rollback:** revert the two template reads/guards and delete the helper block; no DB rollback.
**Status:** **APPLIED / REVIEW PENDING (2026-11-17)**.

---

## Residual fixes — QA-04, map positions and diagnostic `tour_id` query (2026-11-18)

**Task:** close the three remaining code/diagnostic residuals. Test copy only; no cache layer, no DB/data change,
no Redux/role/schema change. Fixtures 1403/1404, posts 33535-33537 and user 11317 were not touched.

**Files:**
- `inc/functions/currency.php` — request-scope `static $cookie_sent` in `ct_init_currency()`, set after the single
  `setcookie()` call; session values, validation, user-meta update and cookie attributes unchanged.
- `inc/functions/functions.php` — new `ct_normalize_map_position()` after `ct_normalize_related_ids()`; blank input
  returns `[]`, any non-blank input returns two floats, missing components become `0` (same as the old cast).
- `single-hotel.php` / `single-tour.php` — main, related and centre map positions now use the helper; the two
  unconditional main-map echoes use `isset(...) ? (float) ... : 0` instead of direct string offsets.
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_inspect_content.php` — temporary read-only diagnostic only:
  `ct_tour_schedule_meta WHERE tour_id` replaced by a join to `ct_tour_schedules` on `schedule_id`.
- `agent_docs/verification.md` §19.19, `qa-checklist.md` §12.27, this file, `plan.md`, `agent.md`.

**Change / why:** QA-04 sent four identical `selected_currency` cookies per request when the currency symbol row
was missing; the map templates read `$pos[0]`/`$pos[1]` from a raw string and emitted PHP 8 warnings for empty
metadata; the `tour_id` log query was a stale diagnostic that queried a non-existent column. No schema change: a
read-only check confirmed every declared lookup index exists, so the old `dbDelta duplicate key` lines are
historical noise.

**Dependents checked:** all seven `ct_init_currency()` call sites (`get_header`, `ct_price()`,
`ct_calc_deposit_price()`, both booking AJAX handlers and the session fallback); all `$hotel_pos` / `$tour_pos` /
`$each_pos` reads in both single templates; both schedule tables' columns and the theme/plugin grep for
`ct_tour_schedule_meta` (no product caller).

**Verification:**

| Check | Result |
|---|---|
| QA-04 harness (PHP 8.4 `cli-server`, 4 calls with empty symbol) | **4 → 1** `Set-Cookie: selected_currency`; same session values |
| Real HTTP `?selected_currency=eur` / `1` / `zzz` | 1 header each, unchanged value/attributes |
| Map helper probe (8.3 + 8.4) | empty/whitespace/null → `[]`; valid/spaced/negative pairs and arrays normalised; single/non-numeric values fall back to `0` |
| PHP 8.4 `/__ct_render` hotel **33024** (empty loc) | 200 / 110,095 B, 0 warnings, `last_error=none` |
| PHP 8.4 hotel 186 / tour 595 / fixtures / home | 200, 0 warnings, 0 deprecations, `last_error=none` |
| Apache 8.3 hotel **186** / tour **595** | 200 / 130,528 / 127,180 B, 4 related cards; markup identical to `before_*.html` after date/nonce normalisation |
| Corrected diagnostic script + index check | lint clean, 0 DB errors, no missing declared index |
| `php -l` (8.3.14 + 8.4.0) | clean on all four theme files |
| State | option 36,523 B / 157 keys / `2AEAA3B8…1A027`; transients 63 B / `D0BC7B0B…A69AA6`; `custom_css` 871 B; fixtures/rewrite unchanged; `redux_loaded=no`; port 8090 released |

**Evidence:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_residual_fix_20261118` (`qa04_router.php`,
`probe_map_helper.php`, `map_fixtures.php`, `schedule_schema.php`, `index_check.php`, `currency_baseline.php`,
`after_map_*.html`).

**Rollback:** restore the pre-2026-11-18 versions of the four PHP files; no DB rollback.
**Status:** **APPLIED / REVIEW PENDING (2026-11-18)**.



