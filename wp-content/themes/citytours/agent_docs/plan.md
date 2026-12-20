# CityTours Theme — Remediation Plan (rev. 2)

> **No task is executed without a per-task approval gate.** Completed tasks are marked DONE below.
> Revision 2 incorporates: `ct-booking` 1.2 is active and required, the theme is now the active theme,
> the real `wp_ct_*` schema is known, and the first runtime probe has been run.
> Sources: `agent_docs/architecture.md`, `agent_docs/dependency_map.md`, source review, `php -l` (8.4), DB schema dump, one `$wpdb->insert` probe on a throwaway clone.

---

## 0. Decisions locked in this revision

| # | Decision | Source |
|---|---|---|
| D1 | `ct_price()` **keeps `intval()`** — no decimal display change | user |
| D2 | Deployment target **PHP 8.3 minimum**, code must also be clean on **8.4** | user |
| D3 | Vendor libraries are **out of scope** (separate project); `ct-booking` was out of scope until **2026-11-05**, when the user authorised a local PHP/security hardening fork (CB tasks). **2026-11-11:** the owner added `inc/lib/redux-framework/ReduxCore` to the repair plan and authorised a local compatibility pass (RDX tasks). Vendor **upgrades** (Redux 4.x etc.) remain out of scope | user |
| D4 | The theme depends on `ct-booking`; the plugin may be edited **only** under approved CB tasks, with the same lint/verification/rollback rules; upstream upgrades remain separate | user + discovery |
| D5 | Schema truth = live DB (`wp_ct_order` etc.), not the code's assumptions. Code is fixed to match schema; new columns only where a real requirement exists | discovery (probe) |
| D6 | "دفع المتبقي" is **not** a balance-payment feature. It is the **credit-card retry** path used when the first CC charge fails. It will be **kept and secured** (nonce + order ownership + correct vars) | discovery + user |
| D7 | Pricing consistency = **Option A**: keep `intval()` display **and** round the authoritative total to a whole number before storing/charging | user |
| D8 | `ct_user_register` is **left as-is** (function + commented hook) — no deletion | user |
| D9 | Schema modernisation (MyISAM→InnoDB, utf8mb4) **approved**, with backup + maintenance window | user |
| D10 | Creating demo content and running booking tests is **authorised** | user |
| D11 | **Never delete in-use code**: add/fix the schema instead of trimming used keys. Commented code is fixed but stays commented | user |
| D12 | `wp_ct_order` gains `payment_method`, `location`, `location_desc`, `paid`, `operator_id`; `wp_ct_tour_bookings` gains `details`; `wp_ct_hotel_vacancies.price_per_child` becomes `text` (JSON) | derived from D11 |

### Pricing rule (settled)
`ct_price()` keeps `intval()`. The authoritative total is recomputed server-side and **rounded to an integer** at the same point where it is displayed, so the customer is charged exactly what is shown. Decimals are never taken from the client.

### Runtime status
- P0-0 baseline: **done** (`agent_docs/schema_baseline.sql`, backup in temp).
- P0-12 demo content: **done** (hotel 181, rooms 182/183, tour 184, pages 185–191; see `verification.md`).
- Booking tests: initial run **failed as predicted** (schema mismatches). After **P0-11** the same real handlers now save one hotel order + line and one tour order + line with no DB errors. See `verification.md §5`.
- P0-3 retry hardening: **code-complete**; fake-gateway probes prove one charge, paid-order rejection and wrong-PIN rejection. Real PayPal sandbox retry remains **manual QA** because payments are disabled on this install.
- P0-3 integration note: the checkout UI still posts `payment_method=visa_card`/`card_number`/..., while the hardened retry branch expects `payment_info=cc` and `billing_credircard`/`billing_expdatemonth`/`billing_ccvnumber`. The branch is unreachable from the rendered form; latent because payments are disabled. Fix before enabling payments.
- P0-4 server-authoritative pricing: **done and reviewed**; base probes plus row-key collision, negative-value, and WooCommerce tour-shape review probes pass; lint clean on 8.3.14/8.4.0. See `verification.md §5d` and `§5e`.

---

## 1. Ground rules for Phase 2

1. One task at a time; explicit "go" per task ID.
2. Before editing: re-read the files; confirm the finding still exists.
3. After editing: `php -l` every touched file (8.3 **and** 8.4); grep all callers in the **Dependents** column; verify `require`/`include`/`get_template_part` paths; check the `ct-booking` contract if CPTs/taxonomies are involved.
4. `WP_DEBUG` is `false` on this install → runtime deprecation checks need a staging copy with `WP_DEBUG=true` (explicit approval before touching `wp-config.php`).
5. Append to `agent_docs/changelog.md`: task ID, files, before/after, dependents checked, lint result, rollback note.
6. Stop after each task for review.
7. Vendor bundles are never edited. `ct-booking` may be edited only under approved **CB** tasks; record lint, verification, rollout and rollback. Outside CB, change the caller or document the limitation.
8. Unanalysable code / contradiction with this plan → stop and ask.
9. Deletions only in P3-1, item-by-item.

---

## 2. Execution order

| Order | ID | Severity | Title |
|---|---|---|---|
| 1 | **P0-0** | Blocker | Baseline: backups, schema snapshot, `WP_DEBUG` staging harness — **DONE** |
| 2 | **P0-1** | Critical | SQL injection elimination — **DONE** |
| 3 | **P0-2** | Critical | Nonce / capability / CSRF layer — **DONE** |
| 4 | **P0-3** | Critical | Credit-card retry hardening (IDOR) — **DONE (code); manual gateway QA pending** |
| 5 | **P0-11** | Critical | **Schema reconciliation**: search, pricing and booking inserts fail on the live schema — **DONE** |
| 6 | **P0-4** | Critical | Server-authoritative pricing (with `intval` rule) — **DONE (review fixes applied 2026-10-24)** |
| 7 | **P0-5** | Critical | Mail / captcha / review endpoints |
| 8 | **P0-6** | Critical | PayPal SSL + secret handling |
| 9 | **P0-7** | High | Remove update suppression + global `sql_mode` override |
| 10 | **P0-8** | High | Admin panels hardening |
| 11 | **P0-9** | High | Output escaping / XSS |
| 12 | **P0-10** | High | Direct-file access & bootstrap hardening |
| 13 | **P0-12** | High | Functional prerequisites: pages, options, cron, plugin guard — **demo content DONE** |
| 14 | P1-1 … P1-8 | Blocker/High | PHP 8.3 + WooCommerce + plugin compatibility |
| 15 | P2-1 … P2-6 | Medium | WP/MySQL modernisation - **P2-1 DONE (2026-10-28); P2-1a + fixes DONE (2026-10-29); P2-2 DONE (2026-10-29); P2-3 DONE (2026-10-29); P2-4 DONE (2026-10-29); P2-5 DONE (2026-10-29); P2-6 DONE (2026-10-31)** |
| 16 | P3-1 … P3-7 | Low | Cleanup, performance, docs - **P3-1 DONE (2026-10-30); P3-2 DONE (2026-11-01); P3-3 DONE (2026-11-02); P3-4 DONE + APPROVED (2026-11-03 / sign-off 2026-11-06); P3-5 DONE + APPROVED (2026-11-04 / sign-off 2026-11-06); P3-5a DONE + APPROVED (2026-11-04, artifact removal); P3-5b DONE + APPROVED (2026-11-04, cart nonce JSON); P3-5c DONE + APPROVED (2026-11-05, raw titles); P3-5d DONE + APPROVED (2026-11-05, safe unserialize); P3-6 DONE + APPROVED (2026-11-06, rating helper null guard); P3-7 DONE + APPROVED (2026-11-06, review residuals)** |
| 17 | RDX-1 → RDX-4 / CB-5 | High | ReduxCore compatibility pass + bundled `ct-booking` zip sync — **RDX-1 + RDX-2 + RDX-3 + CB-5 DONE / REVIEW PENDING (2026-11-12); RDX-4 READ-ONLY REPORT + PHASES 1-6 APPLIED / REVIEW PENDING (2026-11-16)** |

---

## 3. P0 — Security & blockers

### P0-0 — Baseline (no functional change)
**Why:** the theme is now live; we need a safe revert path and a measurable baseline.
**Do:**
- Snapshot custom theme code (excluding vendor) to a timestamped archive outside the webroot.
- Dump schema of all `wp_ct_*` tables to `agent_docs/schema_baseline.sql` (structure only) and record row counts.
- Record enabled options that the theme reads (`hotel_cart_page`, … , `enable_payment`, `decimal_prec`, `currency_code`, `disable_hotel`, `disable_tour`, `enable_woocommerce_integration`).
- Add `agent_docs/verification.md` with the manual test matrix used later.
- If approved: enable `WP_DEBUG`/`WP_DEBUG_LOG` on a **copy**, not here.
**Dependents:** none (artifacts only).
**Verification:** restore-simulation on a scratch folder; `php -l` on a random sample.
**Rollback:** delete `agent_docs/` additions + archive.

---

### P0-1 — SQL injection elimination

**Confirmed and severity-graded**

| # | File:line | Context | Exploitability |
|---|---|---|---|
| 1 | `inc/frontend/hotel/functions.php:18` | `LIKE '%" . stripslashes($_POST['search']) . "%'` | **Direct** (no escaping at all) |
| 2 | `inc/frontend/hotel/functions.php:25` | `IN (" . esc_sql(implode(',', $district)) . ")` | **Direct** (numeric context, `esc_sql` doesn't quote) |
| 3 | `inc/frontend/tour/functions.php:455` | `LIKE '%{$s}%'` where `$s` came only through `sanitize_text_field` | **Direct** (quotes preserved) |
| 4 | `inc/frontend/tour/functions.php:485` | `... > {$adults}` | **Direct** (numeric) |
| 5 | `inc/frontend/tour/functions.php:482-484` | dates in quotes (already `esc_sql`'d) | Low; fix anyway |
| 6 | `inc/functions/functions.php:1233` | `tt.parent = {$country_id}` after `esc_sql` | **Direct** (numeric) |
| 7 | `inc/functions/functions.php:1269` | same | **Direct** |
| 8 | `inc/functions/functions.php:1333` | `LIKE "%{$term}%"` after `esc_sql` | Low–medium (quoted; `\` edge cases) |
| 9 | `archive-hotel.php:168` | `tt.parent = '".$country."'` | **Direct** (no escaping visible at sink) |
| 10 | `page.php:45,51` | `ID = ".esc_sql($id)` | **Direct** (numeric) |
| 11 | `inc/admin/**` + `inc/woocommerce/woocommerce.php` | see P0-8/P0-2 | varies |

**Change:** `$wpdb->prepare()` everywhere with explicit types; `absint()` for IDs; `$wpdb->esc_like()` + bound `%s` for LIKE; build `IN` lists from `array_map('absint', …)` + `implode` **or** generated placeholders; whitelist `ORDER BY` (already partially done in tour/hotel search — verify). Remove `extract($args)` in `ct_*_get_search_result()` and read keys explicitly (it currently lets any caller overwrite locals).
**Dependents:** `archive-hotel.php`, `archive-tour.php`, `archive-visa.php`, `templates/home_*_search_form.php`, `inc/shortcode/search-container/`, `inc/widgets/blog_search.php`, hotel/tour loops, `page.php`, admin list tables, `inc/woocommerce/woocommerce.php`.
**Verification:** `php -l`; grep for `SELECT|UPDATE|DELETE|INSERT` outside `prepare` (only static-variable-free queries allowed); staging payloads: `'`, `' OR '1'='1`, `1 OR 1=1`, `1) UNION SELECT …`.
**Risk:** medium — result counts/pagination must be re-tested.

**Status: DONE** (2026-10-23). Implemented across the 11 rows above plus four additional sinks found during execution:
- Hotel/tour search: request values are typed (`absint`, `sanitize_key`, `ct_strtotime` date validation), `LIKE` uses `esc_like` + bound `%s`, every `IN ()` list is built from integers, and `extract($args)` is gone from both count and result functions.
- Availability/pricing: `ct_hotel_get_available_rooms`, `ct_hotel_calc_room_price`, `ct_hotel_calc_price_per_room`, `ct_hotel_average_price` and tour availability now bind IDs/dates/rooms; `rooms` is clamped to `>= 1` before division.
- Dropdowns/reviews/currency: district, state/city, tour-type, visa-category, add-services, review count/list, airport term and currency-symbol queries are prepared; airport `term` is `sanitize_text_field` (no `esc_sql`).
- `archive-hotel.php` city dropdown binds an integer `country` list; `page.php` binds hotel/tour IDs, returns a safe title when the post is missing, and sanitizes `uid`.
- `CT_Hotel_Order` (`booking_no`/`pin_code`/order id), WC bridge `other` lookup, `single-hotel.php` room-ID list, `templates/hotel/cart.php` vacancy lookup and both WooCommerce email overrides are prepared.
- Popular hotel/tour queries fixed (wrong `t1` alias, stray `)`, unquoted district/type, type not cast) and now prepared.
- Incidental: parse error in `woocommerce/emails/plain/email-order-details.php:59` fixed (`echo ' --- ' . …`).
- Admin SQL sinks (`inc/admin/**`) remain for **P0-8**, as planned.

**Verification:** in-scope PHP 8.3.14 + 8.4.0 lint clean; injection probe (`ct_p01_probe.php`) all PASS with no `$wpdb->last_error`; normal hotel search count = 1, tour search count = 1; hotel price = 1000; popular hotel/tour retrieval works with and without district/type; real hotel + tour checkout still succeed. Full log in `verification.md §5b`.

---

### P0-2 — Nonce / capability / CSRF layer (COMPLETE)

**Original state (verified):** cart/checkout/woo-cart already verified nonces. Missing on search/suggest, reviews (`get_more_reviews`; `submit_review` already used a `post-{id}` nonce), `add_to_wishlist`, admin AJAX (`hotel_order_postid_change`, `hotel_get_hotel_room_list`, `hotel_get_room_hotel_id`, `get_review_rating_fields`, `add_sidebar`, `remove_sidebar`), and the CC-retry branch (P0-3).

**Applied approach:**
- New helper `ct_add_ajax_nonce_to_script($handle)` in `inc/functions/template-functions.php`: localizes `ct_ajax_nonce = wp_create_nonce('ct_ajax')` and attaches an inline jQuery `ajaxSend` hook that adds `nonce` to all `admin-ajax.php` requests for that handle. It only fills a missing `nonce` (object or serialized string data; GET too), so endpoint-specific nonces such as `_wpnonce` / `ajax_mini_cart` are preserved and minified JS does not need editing.
- Front end: hook attached to `ct_theme_script` (the global enqueued script), covering `functions(.min).js`, `footer(.min).js`, inline archive/search/checkout templates, review widgets, and `assets/validate.js` form posts.
- Admin: hook attached to `ct_admin_hotel_admin_js`, `ct_admin_vacancy_script`, `ct_admin_hotel_script`, `ct_admin_tour_script`; inline `get_review_rating_fields` data and the `sack`-based sidebar add/remove calls carry the same nonce explicitly.
- Read/public handlers now call `check_ajax_referer('ct_ajax', 'nonce')`: hotel/tour search, price calc, hotel/tour list, all dependent-dropdown/airport/visa handlers, `get_more_reviews`, `ct_product_quickview`.
- Write handler `add_to_wishlist` verifies the same nonce with a JSON error (keeps the login-required message). Existing cart/checkout/woo-cart/review nonces were left intact.
- Admin handlers now require the nonce **and** a capability: `edit_posts` for hotel order/room/review helpers, `manage_options` for sidebar add/remove. Sidebar input is sanitized (`sanitize_text_field`, `absint` row number) and escaped into the returned JS.
- `nopriv` registrations were left in place for guest-facing endpoints (search/cart/checkout/reviews/wishlist login prompt). Admin handlers remain `wp_ajax_` only, so they now require login + capability + nonce.

**Dependents checked:** every `wp_ajax_*` registration in non-vendor code, `js/functions(.min).js`, `js/footer(.min).js`, `js/admin/{admin,order,hotel_vacancy}.js`, inline JS in `archive-hotel.php` / `archive-tour.php` / `single-hotel.php` / `single-tour.php` / `templates/cart.php` / `templates/hotel/cart.php`, `inc/widgets/blog_search_form.php`, and the `sack` sidebar generator.

**Verification:** PHP 8.3.14 + 8.4.0 lint clean; HTTP `admin-ajax.php` returns 403 for missing nonce and 200 with a valid nonce (search, price, hotel/tour list, reviews, dependent dropdowns); real admin handlers return 200 for admin + valid nonce and 403 for anonymous + missing nonce/capability; front-end pages emit `ct_ajax_nonce` before the `ajaxSend` hook. Full log in `verification.md §5c`.

**Risk:** high (many JS files) — mitigated by the central hook instead of editing minified assets. **STOP for review** before P0-3.

---

### P0-3 — Credit-card retry hardening (IDOR) — DONE (code); manual gateway QA pending

**What it actually is (verified):** `templates/hotel/checkout.php:409-411` and `templates/tour/checkout.php:382-384` — after a failed CC charge, the JS stores `response.order_id` in `#order_id` and the user resubmits. In `inc/frontend/hotel/ajax.php:382-404` / `inc/frontend/tour/ajax.php:331-351` the handler:
- skips the nonce check (it lives in the `empty($_POST['order_id'])` branch),
- loads the order by raw `$_POST['order_id']`,
- charges the card via `ct_credit_card_paypal_process_payment($order_info)`,
- uses undefined `$booking_no` / `$pin_code` in the success response (bug).

**Impact:** CSRF-able charge attempt against any order ID; order enumeration; no verification that the order is pending/unpaid or belongs to this session; double-charge possible.

**Change:**
- Verify nonce `checkout` for **all** CC attempts, including retry.
- Require `booking_no` and `pin_code` on retry and load the order via `CT_Hotel_Order($booking_no, $pin_code)` (never trust a bare `order_id` alone). Also verify the loaded order id matches if `order_id` is present.
- Validate: order exists, `post_type` matches (hotel/tour), `status` in `pending`/`new`, `deposit_paid == 0`, payment context is CC.
- Prevent double-charge: if already paid/confirmed (e.g. `deposit_paid == 1` or status not pending/new) reject.
- Always read amounts from DB (`total_price`, `deposit_price`, `currency_code`, `exchange_rate`) — ignore posted amounts.
- Initialise `$booking_no`/`$pin_code` from the loaded order and return them correctly.
- Update checkout JS/templates to post `booking_no` and `pin_code` on retry (store them from the first failed CC response).
- Keep idempotency in mind and log failures.

**Dependents:** both `checkout.php` templates (JS + hidden fields), both `submit_booking` handlers, `CT_Hotel_Order`, `inc/lib/payment/main.php`, `thankyou.php`, admin order panels.

**Verification:** new order CC success/fail; failed CC → retry with correct credentials succeeds once; retry with wrong `booking_no/pin_code` → rejected; retry of already-paid order → rejected; forged `order_id` alone → rejected; nonce missing → rejected.

**Decision:** keep the feature secured (not removed).

**Status (2026-10-23): applied / code-complete.** Fake-gateway verification passed: a failed new-order CC returned top-level `order_id`/`booking_no`/`pin_code`; the retry charged **once** using the stored total/deposit; an already-paid order was rejected without a second gateway call; a wrong PIN returned `Order not found.` Real PayPal sandbox retry remains **manual QA** because payments are disabled on this install.

---

### P0-11 — Schema reconciliation (search, pricing and bookings currently fail)

**Proven at runtime** (see `verification.md §4`): the 2.5.4 code expects columns that neither the live DB nor `db.php` creates. Every hotel search, price calculation and booking insert fails.

| Table | Missing column(s) | Code that fails |
|---|---|---|
| `wp_ct_hotel_vacancies` | `price_per_child2`, `active`, `promotion` | hotel archive/search, `ct_hotel_calc_price_per_room`, `ct_hotel_calc_room_price` |
| `wp_ct_order` | `payment_method`, `location`, `location_desc`, `paid`, `operator_id` | `wpdb->insert()` in both checkout handlers → **no order is ever saved** |
| `wp_ct_tour_bookings` | `details` (code-only) | tour booking line insert |
| `wp_terms` (core) | `term_order` (never exists) | `get_districts_byparent`, `filterByCountryId` |
| `wp_airports` | whole table | `ct_airports_search` |

**Status: DONE** — resolution chosen under **D11/D12**: extend the schema, never trim in-use keys.

**What was implemented**

| Area | Change |
|---|---|
| Vacancies schema | added `price_per_child2 text`, `active tinyint(1) NOT NULL DEFAULT 1`, `promotion tinyint(1) NOT NULL DEFAULT 0`; corrected `price_per_child` from `decimal(16,2)` to `text` (the admin panel stores JSON age ranges; the old type silently stored `0`) |
| Order schema | added `payment_method varchar(50)`, `location varchar(255)`, `location_desc text`, `paid tinyint(1) DEFAULT 0`, `operator_id bigint(20) unsigned` |
| Tour bookings schema | added `details text` (kept the existing write; adults/kids JSON) |
| Migration | `CT_DB_VERSION` 1.1 → **1.2**; `ct_create_extra_tables()` also hooked on `init`, so already-active installs run `dbDelta` once and then no-op (version-gated) |
| `ct_order_default_order_data()` | removed `'id' => ''` from the insert payload (AUTO_INCREMENT) |
| Order inserts | new `ct_order_insert_formats()` helper; both checkout handlers pass explicit formats, check the result, and log `$wpdb->last_error` without leaking it to the customer |
| Booking line inserts | return values checked; on failure the header + any lines are deleted so the cart can be retried without duplicate/orphan orders |
| `term_order` | replaced with `t.name` / `'orderby' => 'name'` in `get_districts_byparent`, `filterByCountryId` and both tour search forms (core `wp_terms` has no such column) |
| `wp_airports` | created via `dbDelta` (`id`, `airport`, `city`, `country`, `code`, `normalise`); `ct_airports_search()` guards a missing table, initialises `$results = array()`, and uses `$wpdb->prepare()` with `LIKE` (also fixes the `ANSI_QUOTES` failure + SQLi sink) |
| Tour checkout data loss | tour `$post_fields` now saves `location` and `location_desc` (the template already collects them; the handler dropped them) |

**Files:** `functions.php`, `inc/functions/db.php`, `inc/functions/functions.php`, `inc/frontend/main.php`, `inc/frontend/hotel/ajax.php`, `inc/frontend/tour/ajax.php`, `inc/shortcode/search-container/home_tours_search_form.php`, `templates/home_tours_search_form.php`; new snapshot `agent_docs/schema_after_p011.sql`.

**Verification (PHP 8.3.14 + 8.4.0):** all files lint clean; hotel search count = 1; hotel price = 1000; hotel and tour bookings each saved 1 order + 1 line with `payment_method`, `location`, `location_desc` populated; tour `details` = `{"adults":2,"kids":0}`; district dropdown returns data; airport search returns `[]` with no DB error; admin operator `LEFT JOIN` works. Full log in `verification.md §5`.

**Residual notes (not blockers):** the airports table stays empty until airport data is imported (autocomplete returns no suggestions, no error); hotel and tour search share the same temp-table name within a single request (`Search`), so calling both in one request reuses the first structure — separate AJAX requests are unaffected (track under P2/performance). The inert `'paid' => 0` entry was removed during P0-4.

**Risk:** high; DB structure changed. Backup already taken in P0-0; production applies via the `init` migration on the first request after deploy.

---

### P0-4 — Server-authoritative pricing (D1/D7 = keep `intval` display, round charge) — DONE / REVIEWED (2026-10-24)

**Confirmed:** `templates/hotel/cart.php:36-57` is the only place that trusts a client price (`$_REQUEST['price'][$key]`). The two cart AJAX handlers do recompute room/tour prices, but they trust service quantities, never round the authoritative totals, and do not re-run calc at checkout. Both checkout handlers then store the session total as-is. `templates/cart.php` and `inc/frontend/hotel/cart.php` are unused copies (no include path) and do not read a client price.

**Policy (D1 + D7, Option A):**
- Authoritative amount = `ct_hotel_calc_room_price()` / `ct_tour_calc_tour_price()` recomputed at **cart-add**, **cart-render**, **checkout**, and **before payment**.
- Never accept `price`, `total_price`, `total`, `deposit_price`, or any amount from the request. Re-fetch add-on prices/titles from `wp_ct_add_services`; reject negative room/person counts and skip non-positive add-on quantities.
- Round every authoritative line total and the grand total to a whole number (`ct_round_price_amount()`), then compute the deposit from that rounded total (`ct_calc_deposit_price()`), so the displayed total/deposit and the amount sent to the gateway are identical.
- Persist the recomputed cart; recompute again in `ct_*_submit_booking` and in the WooCommerce product bridge so stale sessions cannot change the charge.
- Keep `ct_price()`'s `intval()` display unchanged (D1).

**Implementation (final):**
- New helpers in `inc/functions/functions.php`: `ct_round_price_amount()`, `ct_calc_deposit_price()`.
- New helpers `ct_hotel_recalc_cart()` (hotel/functions.php) and `ct_tour_recalc_cart()` (tour/functions.php) that normalize/validate rows, re-query services, and return the rounded authoritative cart or `WP_Error`.
- Hotel cart keeps **one row per submitted room row**; availability is checked against the **aggregate room count per room type** via the new optional `$check_rooms` argument on `ct_hotel_calc_room_price()`, while each row is priced with its own occupancy and child ages. Room price is multiplied by room count; child prices stay per child. This prevents multi-row carts from losing child ages or bypassing aggregate availability.
- Row keys are normalized collision-safe: if `1` and `"01"` collide, the later row receives the next free integer key instead of overwriting the first row.
- Signed counts are validated: negative rooms/adults/kids return `WP_Error`; negative child ages clamp to `0`; add-on quantities are parsed as integers, skipped when `< 1`, and rejected above **999**. Prices/titles are re-queried from `wp_ct_add_services`, and a service that does not belong to the hotel/tour is ignored.
- Tour person maps use `ct_sanitize_booking_people()`/`ct_sum_booking_people()`: numeric keys are preserved (negative keys cannot alias allowed keys), negative counts clamp to `0`, and only allowed adult/child buckets are counted.
- `ct_hotel_update_cart` / `ct_tour_update_cart` build an input cart from sanitized request fields and pass it through the helper. Responses include `total_price_display` and `deposit_price_display`; cart JS prefers those server-formatted values.
- Tour recalc validates the date and re-runs `ct_tour_check_availability()` with summed adults/kids; the tour cart template no longer passes arrays into the availability function (PHP 8 would throw).
- Both cart templates recalc at render; both submit handlers recalc before inserting; both checkout/cart templates display the same rounded deposit helper result. Hotel checkout room counts sum all rows.
- WooCommerce bridge: uses the same helpers for product price/order total/deposit and repairs the hotel booking-info aggregation.
- Removed the inert `'paid' => 0` from the hotel order post-field list (it was already dropped by the schema allow-list).

**Dependents:** both `ajax.php`, `class.cart.php`, `class.order.php`, `templates/hotel/cart.php`, `templates/tour/cart.php`, `templates/cart.php`, `inc/frontend/hotel/cart.php`, both `checkout.php`, `templates/*/thankyou.php`, `invoice.php`, both confirmation e-mails, admin columns, WC bridge, `currency.php`.

**Verification:** post tampered `price`/`total_price`/service qty (0/1/negative/huge) → ignored or rejected; service price/total fields ignored; cross-post service IDs ignored; multi-row child prices and aggregate availability verified; helper returns `WP_Error` for invalid rooms/dates/overbooking; cart, order, booking lines, invoice, e-mail and deposit agree; lint 8.3/8.4 clean; HTTP smoke and real hotel + tour cart→checkout→submit flows with tampered amounts.

**Review fixes (2026-10-24):** row-key collisions preserve both rows (2 rows / 3000), negative rooms/adults/kids return `WP_Error`, negative service qty is skipped rather than flipped positive, tour person maps cannot alias allowed keys, and tour WooCommerce metadata uses scalar `total_adults`/`total_kids` while still reading legacy maps. `ct_p04_review_probe.php`, `ct_p04_review_ajax_probe.php`, `ct_p04_woo_shape_probe.php` and all prior P0-4 probes pass. Full log in `verification.md §5d` and `§5e`. **P0-4 closed.**

**Risk:** high; requires demo content + dates. If recompute fails, checkout must abort rather than fall back to the session total.

---

### P0-5 — Mail / captcha / review endpoints

**Confirmed:** `assets/contact.php:48` and `assets/review_*.php` use `get_magic_quotes_gpc()` (**fatal on PHP 8**); `isEmail()` duplicated 5×; raw `mail()`; no nonce; captcha state in `$_SESSION`; captcha image path from `$_SERVER`; serialized config in `simple-php-captcha.php:118`.
**Change:**
- Replace magic-quotes logic with `wp_unslash()` + `sanitize_*`.
- `wp_mail()` with sanitised `From`/`Subject` (strip CR/LF) and `sanitize_email`.
- Nonce + honeypot + per-IP transient rate limit.
- Captcha: verify → invalidate → regenerate; use `get_template_directory()`/`wp_tempnam()` or a data URI instead of `DOCUMENT_ROOT`.
- Replace serialize/unserialize with an array.
**Dependents:** `contact.php`, review forms in `single-hotel.php`/`single-tour.php`/`templates/hotel/thankyou.php`, `functions.php` registration captcha, `templates/template-login.php`.
**Verification:** valid/invalid captcha, CRLF injection attempt, double submit, PHP 8.3/8.4 lint.

---

### P0-6 — PayPal
**Confirmed:** SSL verify/host off; on cURL error it prints the endpoint + credentials and `exit()`s; response is not fully validated.
**Change:** enable verification; return `WP_Error`; log without secrets; validate `ACK`, amount, currency, `custom`/booking reference; verify receiver e-mail + `payment_status`; make IPN/return idempotent.
**Dependents:** `payment/main.php`, both checkout/thankyou, order status writes, admin panels.
**Verification:** sandbox success/failure/replay. If no sandbox credentials → mark "static-only, needs staging".
**Open decision:** if the project only uses PayPal Standard redirect (no CC), the CC code path may be removable — confirm before touching.

---

### P0-7 — Update suppression & `sql_mode`
**Confirmed:** `functions.php:126-134` hides updates for `akismet`, `sliderpro`, `js_composer`; `functions.php:136-143` sets a global `sql_mode` on every `init` (removing `ONLY_FULL_GROUP_BY`, adding `STRICT_ALL_TABLES` — inconsistent with the comment).
**Change:** remove both hooks/functions. If `ONLY_FULL_GROUP_BY` breaks a specific query, fix that query instead.
**Dependents:** any `GROUP BY` in hotel/tour search, admin list tables.
**Verification:** lint; `SHOW VARIABLES LIKE 'sql_mode'` unchanged; Updates screen shows the 3 plugins.

---

### P0-8 — Admin panels hardening
**Files:** `inc/admin/hotel/{orders,vacancies,reviews}-admin-panel.php`, `inc/admin/tour/{orders,bookings}-admin-panel.php`, `inc/admin/currencies-admin-panel.php`, `inc/admin/hotel/main.php`, `inc/admin/main.php`.
**Change:** `check_admin_referer` per action; `current_user_can`; `$wpdb->prepare`; `absint`; whitelist sort/order; escape all output; remove `$_REQUEST` in SQL; validate `id` before `CT_Hotel_Order`.
**Dependents:** menu slugs, order writes, e-mail triggers, list-table columns, `ct_order_remove_pending_order`.
**Verification:** admin smoke test for list/filter/bulk/save/delete; lint.

**Interim access fix (2026-10-24):** the hotel/tour order pages now use the existing `manage_options` capability instead of the undefined/unassigned `ct_hotel_order` / `ct_tour_order`. This was an approved interlude so administrators can open the pages; it does not change roles, capabilities, or the database. Remaining SQL/output/CSRF hardening in these panels is still part of P0-8.

---

### P0-9 — Output escaping / XSS (applied 2026-10-25; CSS whitelist code added in P3-3, pending P3-3 sign-off)
**Change:** escape at output; `wp_json_encode` for JS; whitelist CSS values in `custom_style.php`; cast `$_REQUEST` in thankyou/invoice; `esc_url`/`esc_attr`/`wp_kses_post`.
**Dependents:** all templates; per-file checklist in changelog.
**Verification:** grep for `echo $` / `<?= $` without an `esc_*`; lint.
**Residual fixed 2026-10-29:** `flight.php` now calls `ct_get_flight_iframe_url( $_REQUEST )` (new helper in
`inc/functions/template-functions.php`) and prints the result with `esc_url()`. The helper accepts only the form
parameters, casts `adults` with `absint`, allow-lists `flightType` (`OneWay`/`RoundTrip`), normalises the 3-letter
IATA codes, validates dates to `d/m/Y`, allow-lists cabin classes (`Y`/`W`/`C`/`F`, with a legacy `CabinClass`
fallback for the form's `CabinClasses` field), and builds the URL with `http_build_query()` (empty parameters such as
`CabinClass=`/`ReturnDate=` are kept, as before). Unknown/array request keys
are ignored. Verified with `ct_flight_probe.php` (28 assertions, XSS payloads included); see `verification.md §6q`.
The CSS whitelist item remains open.

---

### P0-10 — Direct-file access & bootstrap (applied 2026-10-25)
**Change:** `assets/*.php` + `simple-php-captcha.php` — safe bootstrap, method checks, nonce; add `defined('ABSPATH') || exit` where missing; remove web-exposed artifacts (after P3-1 approval).
**Verification:** direct GET must not send mail or leak data.

---

### P0-12 — Functional prerequisites (config, not code)
**Verified:** all `*_cart_page` / `*_checkout_page` / `*_thankyou_page` options and `login_page` were unset; there were 0 hotels/tours/rooms/terms; `ct_hourly_cron` is scheduled; `enable_payment` is unset.
**Status:** demo content **applied** (authorised): hotel 181, rooms 182/183, tour 184, district/tour-type/facility terms, vacancies, schedule, pages 185–191, theme-option page mapping. Manifest + cleanup list in `verification.md §2`.
**Remaining:** plugin-dependency guard (see P1-8) and staging checklist. No theme code changes yet.

---

## 4. P1 — PHP 8.3 and compatibility

### P1-1 — Parse error (fatal) — DONE (2026-10-25)
`woocommerce/emails/plain/email-order-details.php:59` — missing `.`. Fix; lint 8.3/8.4.

### P1-2 — `get_magic_quotes_gpc()` (removed in 8.0) — DONE (2026-10-25, with P0-5)
`assets/contact.php`, `assets/review_{hotel,restaurant,tour,transfer}.php`, `assets/newsletter.php`. Executed together with P0-5 (tracked separately for the PHP-8 checklist).

### P1-3 — `FILTER_SANITIZE_STRING` (removed in 8.2) — DONE (2026-10-26)
`Ali/Helper.php:104`, `inc/admin/currencies-admin-panel.php:84`, admin hotel/tour panels. Inspect each call: `sanitize_text_field()`, `wp_strip_all_tags()`, or `htmlspecialchars()` as appropriate.

### P1-4 — `unserialize()` — REVIEWED, no change (2026-10-26)
`simple-php-captcha.php:118` (session), `inc/lib/payment/main.php:198` (DB `other`). Use arrays/JSON for
session; at P1-4 time `maybe_unserialize()` was accepted for trusted DB data, and **P3-7** later replaced it
with the safe `is_serialized()` + `@unserialize(..., allowed_classes => false)` pattern.

### P1-5 — Undefined variables / logic bugs — DONE (2026-10-27; `ct_show404` moved to P2-6)
| File | Bug |
|---|---|
| `inc/frontend/hotel/ajax.php:366` / `tour:311` | `$booking_no`, `$pin_code` undefined on retry |
| `inc/frontend/hotel/functions.php` `ct_hotel_calc_room_price()` | `$max_kids` only set when `$max_adults` empty |
| `inc/woocommerce/woocommerce.php:641` | `foreach ( $booking_info[0] as $$room_info )` |
| `inc/functions/functions.php` `get_visa_cities()` | `$tour_type` undefined (verify) |
| `inc/functions/template-functions.php:646` | `include` of possibly-empty `locate_template()` |
| `inc/functions/template-functions.php:1681` | `ct_show404()` destroys `$wp_query` |
| `inc/functions/template-functions.php:1764` | `ct_authenticate()` returns `null` — harmless at prio 1, but should return `$user` |
| `inc/functions/custom-post-types.php:308,331` | `$object_terms` uninitialised if no terms |

### P1-6 — PHP 8.3/8.4 sweep — DONE for theme code (2026-10-27; Redux items are vendor; P1-6a is the admin fatal exception)
- Lint all custom PHP on 8.3 and 8.4: **186 in-scope files, 0 failures on both** (vendor bundles excluded).
- Static scan: 0 implicit-nullable params, 0 `${var}` interpolation, 0 removed APIs, 0 `FILTER_SANITIZE_STRING`;
  the 12 dynamic-property hits are `WP_List_Table` false positives (core declares those props).
- Runtime capture with `WP_DEBUG` forced inside a CLI renderer (no `wp-config.php` edit):
  12 front-end URLs plus the theme's admin list/add/edit panels, on 8.3.14 and 8.4.0.
- Fixed 11 issue groups (16 hunks) in 9 files: `wp_localize_script()` string → inline script; `blog_header_content` key;
  `$post_id` in `wishlist.php`; `$order_data['id']` on "add"; `$user->id` → `$user->ID`;
  `get_tours()` / `json_decode(null)` in the tour order form and tour thankyou;
  `price_per_child2` in the vacancy form; `json_decode(null)` in hotel pricing and the cart tooltip;
  remote-currency key guard.
- Remaining messages are vendor only: 8 Redux dynamic properties + the Redux-triggered early-textdomain notice.
- Deferred: AJAX booking-submit execution (writes orders); `twitter/` and `2vacancies-admin-panel.php` dead code
  (P3-1). The `blog_header_conetent` typo was fixed on 2026-10-29 (`blog_header_content`; see `verification.md §6q`).

### P1-6a — Redux Theme Options fatal fix — DONE / REVIEW PENDING (2026-11-08)
- Owner-reported errors on `/wp-admin/admin.php?page=theme_options`. The page ended with
  `PHP Fatal error: Uncaught TypeError: Cannot access offset of type string on string` in
  `ReduxCore/inc/fields/text/field_text.php:72`, preceded by 133 warnings.
- Root cause: 15 Redux field constructors had been partially reordered to `( $parent, $field, $value )` while
  `ReduxCore/framework.php:1622/3416` and `ReduxCore/core/enqueue.php:323` still instantiate
  `( $field, $value, $parent )`. That made `$this->parent` an array and `$this->field` a string.
- Fix: restored the original constructor order as `( $field = array(), $value = '', $parent = null )` in the 15
  field files, and normalised an array checkbox value in `field_checkbox.php` so the empty-currency case no
  longer triggers `Array to string conversion`.
- Verification: 15 modified files lint **15/15** on PHP 8.3.14 and **15/15** on 8.4.0; authenticated GET of
  Theme Options returned **200**, **1,089,033 bytes**, full HTML, **0** Fatal/Warning/Notice/Deprecated/Uncaught
  markers and **0** new `php_error.log` lines. Backup: `ct_redux_constructor_fix_20261108`; evidence:
  `ct_theme_options_redux_fix_20261108.log`.
- Note: this is a deliberate vendor-bundle exception for a local admin fatal. The vendor-upgrade decision
  remains out of scope. Review required.

### P1-7 — WooCommerce integration — MINIMUM SCOPE DONE (2026-10-27); WC LIVE REVIEW DONE (2026-10-27); Full scope open
WooCommerce is now **installed and active (11.2.1, HPOS on)**; the theme integration switch is still **off**.
- **Minimum (always):** fix `$$room_info`, keep all WC code guarded by `class_exists('WooCommerce')`, ensure no fatal when WC is absent. The WC plain e-mail parse error was already fixed in **P0-1**. Verify `woocommerce/` overrides against a current WC version **only if** WC will be enabled.
- **Full (only if WC is planned):** CRUD getters (`$order->get_id()`, `$item->get_product_id()`), HPOS declaration, template refresh.

Done in the minimum branch (13 hunks, 5 files):
- `ct_add_hotel_to_woo_cart` / `ct_add_tour_to_woo_cart` (registered unconditionally) fatally called `WC()`
  with WC absent → integration + cart guard returning JSON. Proven over HTTP with real nonces.
- `$booking_info` null in both `woocommerce/emails/*/email-order-details.php` templates → `continue` on a
  missing order row, plus `esc_html()` in the HTML mail.
- `_ct_booking_info` / `_ct_add_service` undefined-key and `foreach(null)` warnings in the product data
  panels, `ct_add_new_booking_order()` and `ct_woocommerce_extra_booking_info()` → normalised arrays.
- Escaping of the panel dates, room/service fields and edit links; missing `citytours` text domain on the
  product-type labels.
- `$$room_info`: already gone (no `$$` in the theme).

Done in the live-WC review (2026-10-27, 5 hunks / 4 files — details in `changelog.md` and `verification.md` §6h):
- Demo store brought online: "coming soon" off, COD enabled, 5 demo products + 3 categories (content only).
- `header.php:200` undefined `cart_show_mini_cart` key + unguarded `WC()->cart`.
- **HTTP 500 on `/shop/`, product archives and every product page**: `get_header_content()` → `ct_get_header_content()`
  (`woocommerce/archive-product.php:37`, `woocommerce/single-product.php:25`).
- `woocommerce/archive-product.php:38` undefined `$post_id` → `wc_get_page_id( 'shop' )`.
- `woocommerce/order/order-details.php:15` discarded the passed `$order` and rendered 0 bytes.

Still open (Full scope):
- `plugins_loaded` registration never fires → `WC_Product_Hotel`/`WC_Product_Tour` are dead code and
  `simple_hotel`/`simple_tour` are **excluded from every WC product query** (`WC_Product_Query` defaults to
  `array_keys( wc_get_product_types() )`), so those products vanish from shop/REST. Needs a
  `woocommerce_product_class` filter, `woocommerce_{simple_hotel,simple_tour}_add_to_cart` actions, and a
  re-test of the booking → order flow. **Decision needed before enabling the integration switch.**
- 43 of 53 overrides are older than 11.2.1 (cart/checkout are block pages, so those overrides are unused);
  template refresh still open.
- HPOS compatibility declaration (HPOS is on; order/e-mail templates verified against an HPOS order).
- Not verified end-to-end: checkout submission, integration-on booking → WC order.


### P1-8 - `ct-booking` contract guard - DONE (2026-10-28)
- Add an admin notice if `post_type_exists('hotel')` is false.
- Replace fragile assumptions with `post_type_exists()` / `taxonomy_exists()` where cheap.
- Document the contract in `agent.md` (plugin version, CPT slugs, taxonomies, option keys).
- Do **not** edit the plugin. Report its `flush_rewrite_rules()`-on-every-`init` issue to the maintainer.

**Delivered**
- `inc/functions/functions.php`: `ct_get_available_modules()` now drops a module whose post type is not
  registered (checked only after `wp_loaded`, because the plugin registers at `init` priority 2). New
  `ct_booking_missing_components()` returns the missing post types/taxonomies for the modules enabled by
  option, with `checked`/`complete` flags.
- `inc/admin/main.php`: `ct_admin_notice()` prints a `notice-error` for `manage_options` users listing the
  missing components and linking to `plugins.php`.
- `tour_district` is deliberately excluded (shipped commented out upstream; the theme only mentions it in
  comments).
- Contract documented in `dependency_map.md §0.1` and `agent_docs/agent.md`; the upstream
  `flush_rewrite_rules()` defect is recorded there (plugin not edited).
- Live contract re-checked: `hotel`, `room_type`, `tour`, `faq` + `district`, `hotel_facility`, `tour_type`,
  `tour_facility`, `faq_cat` registered; `disable_hotel=0`, `disable_tour=0`, default permalinks.

**Verification:** lint clean on 8.3.14 + 8.4.0; 14-URL runtime sweep 0 issues on both; CLI probe covers
normal / plugin-missing / modules-disabled with the expected module list, missing list and notice HTML.
E-mail transport confirmed to use only `wp_mail()` (no SMTP/PHPMailer overrides). Details in
`verification.md §6i`.

---

## 5. P2 — WP/MySQL modernisation

### P2-1 — Deprecated WP APIs / hook misuse
Audit-then-fix: `pre_get_document_title` empty closure, `clean_url` abuse (→ `wp_script_add_data(...,'strategy','async')`), `query_posts`, `get_bloginfo('url')`, `screen_icon`, `contextual_help`, `wp_title` filter, direct `$wpdb->posts` interpolation.

**DONE (2026-10-28).** See `verification.md §6j` and the `changelog.md` P2-1 section.

- Fixed: 2 `query_posts()` calls → `WP_Query` + `wp_reset_postdata()` (`templates/content-blog.php`,
  `templates/home-blog.php`); `clean_url`/`#asyncload` hack → `wp_script_add_data('ct_script_google_map',
  'strategy', 'async')`; dead `wp_title` filters + `global $wp_version` branch + empty
  `pre_get_document_title`; 3 direct `$wpdb->posts` reads → `get_the_title()` / `get_posts()`
  (`page.php`, `single-hotel.php`).
- Audited clean (0 hits): `get_bloginfo('url')`, `screen_icon`, `contextual_help`, `get_currentuserinfo`,
  `like_escape`, `get_usermeta`, `get_postdata`, `wp_get_sites`, `register_sidebar_widget`, `get_alloptions`,
  `wp_specialchars`/`attribute_escape`, `create_function`, `each()`, `mysql_*`, `ereg*`, `split`,
  `money_format`, `strftime`, `utf8_encode/decode`.
- Deferred: `ct_wp_title`/`ct_wp_title_old` were now unreferenced → removed in P3-1. Complex `$wpdb->posts` joins in the
  search/availability SQL stay (table names are trusted, values prepared); `esc_sql($wpdb->posts)` is handled
  by P2-3.
- New findings (not changed): the Google Maps key is hardcoded in 5 live templates (`archive-hotel.php`,
  `archive-tour.php`, `contact.php`, `single-hotel.php`, `single-tour.php`) while the Redux `map_api_key` is
  empty, so those pages load **two** Maps scripts. Removing the hardcoded tags before populating the option
  would break the maps → separate task. `css/archive-hotel.php` and `Ali/Helper.php` were deleted in P3-1
  (`Ali/Helper.php` only after its include was removed from `utility-functions.php`).

### P2-1a — Direct-booking path review (read-only) — DONE (2026-10-28); fixes DONE (2026-10-29)

Scope: `ct_hotel_submit_booking` / `ct_tour_submit_booking` → `wp_ct_order` insert → confirmation page
(`thankyou.php`) → `ct_order_conf_send_mail()` on the 4 existing test orders. **No code changed, no rows
written.** Evidence: `verification.md §6k`.

**Working:** lookup 4/4 by `booking_no`+`pin_code`; wrong pin / unknown reference → redirect; HTTP
confirmation pages 200 for hotel + tour with the real shortcode, customer name, `table confirm`, no PHP
errors; hotel mail = customer + admin, tour = customer; `wp_mail()` only; `wp_ct_order` snapshot identical
after the review.

**Findings / proposed fixes:**

1. **Hotel mail data loss (defect).** `[customer_address1/2]`, `[customer_city]`, `[customer_zip]`,
   `[customer_country]` render empty: the assignments are commented at
   `inc/frontend/hotel/functions.php:475-481` but the names stay in `$variables` (509-516). This also emits
   24 undefined-variable + 24 `str_replace(null)` messages **per hotel booking**. Tour has them active
   (434-440) and is correct. D11 conflict → choose: (a) uncomment the 6 assignments (restores the admin
   mail data, behaviour change), or (b) build the replacement map from defined variables only (no warnings,
   but the admin placeholders stay literal). **Needs explicit go/no-go.**
2. **Tour admin mail is never addressed** when `inquiry_email` is empty
   (`inc/frontend/tour/functions.php:389, 504`); hotel sends a fallback copy to `get_option('admin_email')`
   (`hotel/functions.php:412, 550`). Proposal: mirror the hotel fallback.
3. **`wp_unslash` missing** on every booking field (`hotel/ajax.php:224`, `tour/ajax.php:182`) and on the
   retry `booking_no`/`pin_code` (413-414 / 355-356) → `O'Brien` is stored as `O\'Brien`. Proposal: the
   usual `sanitize_text_field(wp_unslash(...))`.
4. **No server-side validation.** Required first/last name, e-mail, phone, address, city, zip, payment
   method exist only as jQuery rules (`templates/*/checkout.php`); a direct POST saves an order with empty
   fields / invalid e-mail, marks it confirmed, and the customer mail silently fails (`mail_sent` stays 0).
   Proposal: validate server-side + `is_email()`, return the existing JSON error shape.
5. **Reference display.** Hotel shows the **pin** as "Your Booking Order is Now Confirmed %s"
   (`hotel/thankyou.php:90`); tour shows neither (`tour/thankyou.php:96-107`). Proposal: show
   `booking_no` (+ pin) consistently on both.
6. **No rate limit / honeypot** on the two public (`nopriv`) handlers → order + mail spam. Reuse
   `ct_endpoint_rate_limit()` (e.g. 5 / 10 min per IP) and optionally `ct_endpoint_honeypot_ok()` with a
   hidden field in both checkout forms.
7. **Weak booking reference.** `booking_no = mt_rand(1000,9999) . latest_order_id`, `pin = mt_rand(...)`
   (`hotel/ajax.php:228-231`, `tour/ajax.php:158-160`); the confirmation page exposes name/e-mail/phone/
   address with no throttle. Proposal: `wp_rand()` + a 6-digit pin (or 8-digit booking number) and a
   failed-lookup throttle. Behaviour change (reference format).
8. **Latent card-payment bypass** (payments hard-disabled today). The form posts `payment_method=visa_card`
   and nothing posts `payment_info=cc` (`hotel/ajax.php:169, 375`; `tour/ajax.php:126, 318`), so the card is
   never charged. Once `ct_is_payment_enabled()` is filtered true, a deposit order falls through to the
   PayPal form for every method, or a no-deposit order is marked confirmed unpaid. Proposal: derive
   `payment_info` from `payment_method` server-side, gated on `ct_is_payment_enabled()`, and define the
   no-deposit + card case.
9. **`unserialize()` on `other`** without `allowed_classes` (both `thankyou.php`, line 54) → use the safe
   `is_serialized()` + `@unserialize(..., allowed_classes => false)` + `is_array()` pattern now used in
   `inc/lib/payment/main.php:253` after P3-7.
10. **Secrets in the URL.** `booking_no`/`pin_code` are sent in the `Referer` header to third-party assets
    (fonts/maps) of the confirmation page. Proposal: `Referrer-Policy: no-referrer` on those pages, or a
    POST/session handoff.

**Fixes applied (2026-10-29) — approved scope: all 10 items.**

- Item 1 (D11 exception approved for this item only): the 6 customer assignments are **uncommented** in
  `inc/frontend/hotel/functions.php`; the admin mail now renders address/city/zip/country and the
  48 notices per hotel booking are gone. `inquiry_email` is read through `isset()`.
- Item 2: tour admin mail now mirrors hotel — `$admin_email = get_option('admin_email')` for the customer
  copy, one copy to `inquiry_email` (when set) and one fallback to `admin_email`.
- Item 3: `sanitize_text_field(wp_unslash(...))` on all booking fields, on card fields passed to the
  validators, and on the retry `booking_no`/`pin_code`; both nonce checks use `ct_endpoint_verify_nonce()`.
- Item 4: server-side required-field check (first/last name, e-mail, phone, address1, city, zip, payment
  method) + `is_email()`; returns the existing JSON error shape. Messages reuse existing translated strings
  plus `Please enter a valid email address.`
- Item 5: both confirmation pages show `booking_no` in the "confirmed" line (hotel no longer shows the pin;
  tour now shows the reference).
- Item 6: `ct_endpoint_honeypot_ok()` + `ct_endpoint_rate_limit(<action>, 10, 600)` at the top of both
  submit handlers; hidden `ct_hp` field added to both checkout forms.
- Item 7: booking references use `wp_rand()` — 6-digit pin, 6-digit random prefix + latest order id for
  `booking_no` (fits `bigint`; pin fits `int`); confirmation lookups are throttled (20 / 10 min / IP).
- Item 8: `$is_cc` is derived server-side (`payment_info=cc` or, when payments are enabled,
  `payment_method=visa_card`); card validation and the direct-payment branch use it, and the charge only
  runs when a deposit price exists. With payments disabled (current production) behaviour is unchanged.
  The retry branch is now reachable, so a failed card can be retried from the checkout form. Because the
  form posts `card_number`/`expire_month`/`expire_year`/`ccv` while the validators and gateway read the
  legacy `billing_*` names (there is no card type field), `ct_normalize_card_post()` + 
  `ct_credit_card_type_from_number()` in `inc/lib/payment/main.php` map the values (brand from prefix,
  2-digit year → 20xx) before validation, and the retry branch normalises again before the gateway call.
- Item 9: `other` is read with `is_serialized()` + `unserialize(..., ['allowed_classes' => false])` and an
  `is_array()` guard; writes use `maybe_serialize()`.
- Item 10: `Referrer-Policy: no-referrer` sent from `template_redirect` whenever the request carries
  `booking_no`+`pin_code` (`ct_confirmation_referrer_policy()` in `inc/frontend/main.php`).

Evidence: `verification.md §6l`. No pre-fix snapshot exists (no VCS), so rollback is the reverse-hunk list
in `changelog.md`; the post-fix state is in
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p21a_postfix_snapshot_20261029` (10 files).

### P2-2 — Schema modernisation — DONE (2026-10-29), awaiting review
- `utf8mb3` → `utf8mb4` for all theme tables (10 `wp_ct_*` + `wp_airports`). Collation follows
  `$wpdb->get_charset_collate()` (here `utf8mb4_unicode_520_ci`) instead of a hardcoded `utf8mb4_unicode_ci`, so
  the schema matches WordPress core on the server; older servers get WP's `utf8mb4_unicode_ci` fallback.
  MySQL widens the converted TEXT columns to MEDIUMTEXT (byte-capacity preservation) — documented, no semantics
  change.
- `reviewer_ip varchar(15)` → `varchar(45)` (chosen over `varbinary(16)` to keep the admin review filter/display
  SQL untouched), validated/canonicalised with `inet_pton`/`inet_ntop` — IPv4 unchanged, IPv6 now stored.
- MyISAM → InnoDB (11/11 tables).
- Indexes added: `wp_ct_order(booking_no,pin_code)`, `(status,created)`, `(post_id)`, `(post_type)`; booking tables
  `(order_id)`; reviews `(post_id,status)`; `wp_airports.city(191)` (prefix keeps older InnoDB row formats within
  the 767-byte limit).
- Schema is split into an explicit ordered, idempotent migration: `ct_db_migrate_to_2_0()` (inspected via
  `information_schema`; date columns → `DEFAULT NULL`, zero dates → NULL, `reviewer_ip`, engine/charset, indexes)
  behind `ct_run_db_migrations()` with a separate `ct_db_schema_version` marker and a 10-minute transient lock.
  `dbDelta` keeps its own `ct_db_version` gate; both callbacks now run on `admin_init` (+ `after_switch_theme`)
  only — no DDL on front-end requests (behaviour change vs P0-11's `init`: an already-active install upgrades on
  the first wp-admin request after deploy).
- Date writes are normalised in code (`ct_normalize_db_date()`): empty/invalid → `NULL`; tour order `date_to` is
  `NULL`, `tour_date` remains the tour day. Review eligibility handles NULL `date_to` without `strtotime(null)`.
- **Constraint:** verified on the live test DB and by a rehearsal on a copy of the pre-migration dump plus a
  fresh-install rehearsal (`verification.md §6m`). Production still needs a production-copy rehearsal, a backup
  and a maintenance window before `admin_init` runs the ALTERs.
- **Rollback:** restore `ct_p22_backup_20261029_021808` (`wp_ct_tables.sql`, `wp_airports.sql`) and reset
  `ct_db_version` to `1.2` / delete `ct_db_schema_version`; reverse the code hunks (see `changelog.md` P2-2).

### P2-3 — `$wpdb` consistency — DONE (2026-10-29)
Remove `esc_sql`-as-escaping, use formats on insert/update, consistent prefixes, drop `SHOW TABLES LIKE` (only in dead `inc/core`; the guarded `ct_db_table_exists()` in `db.php` is intentional), review `SQL_CALC_FOUND_ROWS` (deprecated in MySQL 8.0.17; the actual server here is MySQL 9.1 → verify and replace with `COUNT(*)`).

- `esc_sql()` is gone from live code; IDs are `absint()`, table names use `$wpdb->posts` / `$wpdb->terms` /
  `$wpdb->term_taxonomy`, and every `insert`/`update`/`delete` passes formats (shared
  `ct_db_data_formats()` helper; `ct_order_insert_formats()` delegates to it).
- In-scope defects fixed: reviews bulk `switch` fall-through (approve/unapprove/trash did nothing), vacancy
  `date` filter SQL injection, list-table `order`/`orderby` validation (string + `ASC|DESC` only), bulk-action
  nonce was optional (CSRF) and is now mandatory, bulk IDs read from `$_REQUEST` because WP list tables submit
  POST, single review/currency delete links carry nonces, row/delete handlers use `wp_die` + `wp_safe_redirect`.
- `SHOW TABLES LIKE` / `SQL_CALC_FOUND_ROWS` had no live use; the only hits were in the never-included `inc/core/*`
  (deleted in P3-1) and the guarded helper; nothing live to replace.
- **Constraint:** verified in-process (no real `wp-admin` login available) with throw-away rows; see
  `verification.md §6n`. `ct_hotel_vacancy_save_action()` still stores `9999-12-31` for an empty `date_to`
  (the P2-2 note saying NULL was corrected); that open-ended default is existing behaviour, not a P2-3 change.

### P2-4 — Cron correctness — DONE (2026-10-29)
Use `current_time('mysql')` instead of `date()`; guard table existence; ensure single schedule; make the cleanup query prepared.

- `ct_order_remove_pending_order()` now returns early when `ct_db_table_exists( CT_ORDER_TABLE )` is false, uses a
  site-time cutoff (`wp_date( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS )`) and a prepared `UPDATE`
  (`created < %s`).
- `ct_schedule_hourly_cron()` (`inc/functions/functions.php`) is hooked on `init` (plus `after_switch_theme`): it
  creates the event when missing, keeps an existing one and removes duplicate occurrences (earliest run kept).
- `created`/`updated` writes for orders now use `current_time('mysql')` (`inc/frontend/main.php`, both submit
  handlers, WC bridge) so the stored time and the cutoff share the site timezone.
- Verified with `ct_p24_cron_probe.php` (30 assertions), lint on 8.3/8.4 and both 14-URL sweeps; one
  `ct_hourly_cron` entry remains. Details in `verification.md §6o` and `changelog.md` P2-4.

### P2-5 — Session / bootstrap — DONE (2026-10-29)
Move session start to a proper hook, guard with `session_status()`, set `httponly`/`samesite`, remove `@` suppression; remove/gate the dead currency API call and cache rates in a transient.

- New `ct_start_session()` (`functions.php`) is hooked on `init` priority 1 (the previous file-scope `@ob_start()` +
  `@session_start()` block is gone). It returns early when a session is already active, when sessions are disabled,
  on WP-Cron requests, and when headers were already sent; it never suppresses errors.
- The session cookie is now set with `HttpOnly`, `SameSite=Lax`, `secure` only over HTTPS, and a path/domain tied to
  the site URL: `ct_get_site_cookie_path()` uses WordPress `COOKIEPATH` (derived from the `home` option) with a
  `home_url()`-path fallback, so this subdirectory install gets `/wordpress/` while a domain-root install gets `/`;
  `ct_get_site_cookie_domain()` uses `COOKIE_DOMAIN` when set. The `selected_currency` cookie uses the same helpers.
- `_action_fw_flash_message_backend_prepare()` was hooked on `plugins_loaded`, which never fires for a theme
  (`functions.php` loads after that hook). It now runs on `init` priority 2 and delegates to `ct_start_session()`
  (behaviour kept, no `ob_start()`).
- `simple-php-captcha.php` keeps its standalone session bootstrap (direct `?_CAPTCHA` requests do not load
  WordPress) but uses `session_status()` + `headers_sent()` guards instead of `@session_start()`.
- Currency: `ct_currency_converter()` now resolves a rate through `ct_get_currency_exchange_rate()`:
  `ct_currency_exchange_rate` filter → `ct_currency_rates` transient → `wp_ct_currencies.exchange_rate`
  (admin-managed, default currency base) → opt-in remote provider. The bundled remote APIs (dead upstream) only
  run when `ct_currency_remote_rates_enabled` is true, and successful results are cached for a day.
  `ct_flush_currency_rates_cache()` clears the transient after a currency row is saved or deleted.
- **Behaviour change:** when no rate exists the converter returns 1 instead of 0, so prices are no longer zeroed.
  Multi-currency sites must keep `exchange_rate` values in **wp-admin → Currencies** (or supply the filter);
  a selected currency with no row now shows default-currency amounts rather than `0.00`.
- `ct_init_currency()`/`ct_get_user_currency()` validate `selected_currency` from `$_GET`, `$_COOKIE` and user meta
  against the enabled `site_currencies` list (previously raw cookie/meta values were trusted and
  `array_key_exists()` could throw on a missing option); the preference cookie is `HttpOnly`/`SameSite=Lax` too.
  The `@` suppression on the price multiplication was removed.
- Verified with `ct_p25_probe.php` (50 assertions, including the site-URL cookie-path derivation), the missing-table
  probe (`ct_p25_missing_table.php`, 4 assertions), the captcha HTTP probe (`ct_p25_captcha_http.php`, 7 assertions),
  the P0-4 cart/AJAX probe (session-backed cart still works),
  lint on 8.3/8.4 (186 files, 0 failures) and both 14-URL sweeps (body sizes + known issue set unchanged).
  Details in `verification.md §6p` and `changelog.md` P2-5.

### P2-6 — Template loader / 404 — DONE (2026-10-31)
- `ct_get_template()` already bailed out on an empty `locate_template()` result (P1-5); no further change.
- `ct_show404()` now validates `404_page` (`absint`, published `page`), loads it with a `WP_Query`, calls
  `set_404()` + `status_header(404)`/`nocache_headers()`, returns `get_page_template()` only when non-empty, and
  restores the original `$wp_query`/`$post` on `shutdown` via `ct_restore_404_query()`. Invalid or unpublished
  IDs fall back to the normal 404 template.
- `ct_template_chooser()` keeps the selected 404 template (`is_404()` guard) and only returns non-empty search
  templates.
- Null guards in `ct_get_header_image_src()` (no `WP_Post`) and `ct_breadcrumbs()` (archive `$post_type`);
  `paginate_links()` null coalesced in `archive-tour.php`, `inc/frontend/hotel/functions.php` and
  `inc/frontend/tour/functions.php`.
- Verified with `ct_p26_probe.php` (29 assertions), lint **173 files / 0 failures** on 8.3.14 + 8.4.0, and both
  14-URL in-process sweeps (body sizes unchanged; only the 9 known Redux/core vendor messages remain).
  Details in `verification.md §6t` and `changelog.md` P2-6.

---

## 6. P3 — Cleanup / performance / docs

### P3-1 — Delete dead/duplicate files — DONE (2026-10-30)
**Deleted (18 files):** the 14-file safe group — `inc/core/*` (4 files; directory removed),
`inc/admin/hotel/2vacancies-admin-panel.php`, `inc/frontend/custom_style_1.php`, `css/archive-hotel.php`,
`templates/loop-list_old.php`, `single-tour.php.bak`, `js/infobox - Copy.js`, `js/infobox.min - Copy.js`,
`autofill.zip`, `error_log`, `inc/functions/widget-tag-cloud.php` — plus the four leftover files:
`twitter/index.php`, `twitter/lib/tmhOAuth.php`, `twitter/lib/tmhUtilities.php` (directories removed) and
`Ali/Helper.php` (its `include` in `utility-functions.php` was removed first).
The now-unreferenced `ct_wp_title` / `ct_wp_title_old` functions were removed from
`inc/functions/template-functions.php`.

**Checks:** repo-wide grep found no live references before each deletion. Lint is **173 files / 0 failures** on PHP
8.3.14 and 8.4.0; both 14-URL sweeps are identical to the pre-deletion baseline; DB unchanged.
Backups/manifests: `…\ct_p31_safe_backup_20261030` and `…\ct_p31_remnants_backup_20261030`.
`ct_user_register` stays as-is per decision D8; `inc/plugins/*.zip` stays (TGM references). The two `require` lines
that pointed at deleted `inc/core` / `widget-tag-cloud` files stay commented (D11) and now carry a
“removed in P3-1” note.

**Security note:** `twitter/index.php` contained hardcoded Twitter consumer key/secret and access tokens. Deleting the
file removes the exposure, but those credentials must still be **revoked/rotated** in the Twitter developer console.

**Residual (not P3-1 candidates):** `utility-functions.php` still defines `customPagination()` / `customLog()`, which
have no callers in the theme; the file is still loaded from `functions.php`. Removing it is a separate cleanup and was
not approved here.

### P3-2 — Conditional loading — DONE (2026-11-01)
`inc/admin/main.php` now loads only when `is_admin()` (which includes `admin-ajax.php`); `inc/frontend/main.php`
loads on the front end, on `admin-ajax.php`, and on the two hotel/tour order screens
(`edit.php?post_type=hotel&page=orders` and `edit.php?post_type=tour&page=tour_orders`). Regular wp-admin screens
no longer load the booking engine.

The pending-order cleanup callback moved from `inc/admin/main.php` to the always-loaded
`inc/functions/functions.php`, and `inc/functions/main.php` registers it on `ct_hourly_cron`; WP-Cron is not an
`is_admin()` request. `ct_is_theme_order_admin_screen()` (same helper file) detects only the two order screens and
rejects non-string query values.

Files: `functions.php`, `inc/functions/functions.php`, `inc/functions/main.php`, `inc/admin/main.php`.
Verification: lint **173 / 0** on PHP 8.3.14 + 8.4.0; `ct_p32_probe.php` PASS in 7 contexts,
`ct_p32_order_render_probe.php` **8/8** and `ct_p32_tour_order_render_probe.php` **12/12 PASS**, P2-4 cron and
P2-3 admin probes still PASS; both 14-URL sweeps unchanged. Details `verification.md §6u`; rollback `changelog.md` P3-2.
**Next: P3-4.**

### P3-3 — Asset hygiene — DONE (2026-11-02)
~~Replace async hack~~ (done in P2-1 via `wp_script_add_data()`); escape inline JS; `wp_add_inline_style` with sanitised CSS values; measure query count + TTFB before/after.

Added `ct_js_encode()` (JSON hex flags), CSS value whitelists/neutralisers and
`ct_sanitize_inline_css()`/`ct_sanitize_inline_js()` in `inc/functions/template-functions.php`.
Theme-option CSS is now sanitised and attached with `wp_add_inline_style('ct_style_main', ...)` from
`wp_enqueue_scripts` priority 99; custom JS uses `wp_add_inline_script('ct_theme_script', ...)`.
Map/date/price/translation values in hotel/tour archives, singles, shortcodes, checkout, contact,
visa, search widget, admin sidebar and login/banner CSS use JSON/`esc_js()`/CSS sanitizers. Files: 19
(listed in `changelog.md` P3-3). Verification: lint **173 / 0** on PHP 8.3.14 + 8.4.0; P3-3 probes 32/32, 8/8,
4/4, shortcode/sidebar PASS, JS render PASS on four URLs; P3-2 order probes still pass; both 14-URL sweeps
have **9 vendor/core issues per URL** and only the expected +397/+345 B JSON growth on map pages.
Details `verification.md §6v`; rollback `changelog.md` P3-3.
**Next: P3-4.**

### P3-4 — i18n / consistency — DONE (2026-11-03)
Text domain audit (`citytours` vs `ct-booking` in the plugin — plugin strings stay), escaping, file headers, remove short tags.

- **Text domains:** fixed active theme-owned calls in 11 files: `header.php` (`ct`), `functions.php`
  (`header-menu` / `footer-menu` and three missing domains), both order panels (`ct`), tour AJAX,
  `templates/loop-list.php` and `inc/functions/metaboxes.php` (`trav`), `custom-post-types.php`
  (`textdomain` / `text_domain`), `utility-functions.php` (`robin`), and three missing domains in
  `install-demos.php`. One theme string in the optional WooCommerce integration file now has the
  `citytours` domain. Vendor Redux/WPBakery, WooCommerce templates and the `ct-booking` plugin are untouched.
- **Headers / short tags:** removed the UTF-8 BOM from `header.php` (the old response began with a
  stray `?` before `<!DOCTYPE html>`); 0 short open tags and 0 short echo tags in all 173 in-scope files.
- **Escaping:** archive district/tour-type names, contact phone/work-time, the flight page header
  content (`wp_kses_post`), single-hotel date attributes/cart URL/review labels, the hotel-cart
  `$_REQUEST` service quantity, the contact-info widget, order edit URLs and install-demos plugin/status
  output now pass through the appropriate `esc_*`/`wp_kses_post` function.
- **Not folded in:** raw `the_title()` output in ordinary HTML headings remained a separate escaping item at this
  point (closed in P3-5c); vendor/admin markup that is intentionally HTML is unchanged.

**Verification:** lint **173 / 0** on PHP 8.3.14 + 8.4.0; P3-4 static probe **7/7**, escaping probe **8/8**;
P3-2 order probes **8/8** + **12/12**; P3-3 probes still 32/32, 8/8, 4/4 and shortcode/JS/sidebar PASS. Both
14-URL sweeps keep **9 vendor/core issues per URL**; body sizes are **+10 B on most URLs** because the header
fallback menu labels now use the `citytours` translations (`Home`/`Configure` → Arabic), and **+20 B on the single
hotel page** (the extra 10 B is the two `&` characters in the cart form action now encoded by `esc_url()`). DB unchanged.
Details `verification.md §6w`; rollback `changelog.md` P3-4.
**Review (2026-11-06): APPROVED (2026-11-06).** Next was P3-5 (completed below).

### P3-5 — Final docs — DONE (2026-11-04)
Final handbook/index/ownership/plugin contract/runbook, updated architecture and dependency map, final read-only
security scan, and a manual front-end QA checklist using the existing demo content.

- **Docs:** `agent.md` now has the QA-checklist index entry, current ownership/boundary rows, a final `ct-booking`
  contract statement, the corrected `ct_p26_sweep.ps1` runbook, P3-5 harness/backup entries, final status, and the
  scan findings. `architecture.md` records the `init` session hook, conditional loading, P3-3/P3-4 state, current
  trust boundaries and the artifact findings. `dependency_map.md` records the P3-3 asset + P3-4 i18n contracts and
  the P3-5 artifact table. `verification.md §7` holds the scan/QA evidence.
- **New checklist:** `qa-checklist.md` (preconditions, local fixture IDs 181/182/183/184/185-191, 176/178,
  orders 1-4, automated preflight, public routes, hotel/tour booking, forms, admin smoke, security/deployment,
  cross-browser and sign-off).
- **Security scan (read-only):** 173 in-scope PHP files linted; 120 theme-owned files scanned; 53 WooCommerce
  templates excluded. No `eval`/`system`/`exec` family, direct `mail()`, `base64_decode`, `parse_str`, SQL sink fed
  directly by a superglobal, or hardcoded PayPal/Twitter secret. Findings at the P3-5 point: `assets/error_log`
  (1.48 MB, HTTP 200), stale `inc/admin/hotel/vacancies-admin-panel.php.bak`, 13 raw `the_title()` headings, 6
  unrestricted `unserialize()` calls, 5 hardcoded Google Maps key instances, and 4 legacy cart nonce failures that
  use `print` + `exit` instead of `wp_die`. None were changed in the docs-only P3-5 task; P3-5a-P3-5d later closed
  all except the Google Maps key.
- **Verification:** docs encoding check (no BOM/replacement characters); lint **173 / 0** on PHP 8.3.14 + 8.4.0;
  P3-4 static **7/7** and escape **8/8**; P3-2 order probes **8/8** + **12/12**; P3-2 load contexts PASS; P3-3 probes
  unchanged; both 14-URL sweeps **9 vendor/core issues per URL**; DB unchanged.
- **Backup:** `…\ct_p35_backup_20261104` (6 pre-change docs + `manifest.json`); post-change snapshot in
  `…\ct_p35_modified_20261104`. No PHP/file deletion was performed in P3-5.
**Review (2026-11-06): APPROVED (2026-11-06).**

### P3-5a — Exposed artifact removal — DONE (2026-11-04)
Per-path-approved follow-up to the P3-5 scan. Deleted `assets/error_log` (1,486,418 bytes) and
`inc/admin/hotel/vacancies-admin-panel.php.bak` (27,568 bytes) after a repo-wide grep found no code references.
Pre-delete backup: `…\ct_security_cleanup_backup_20261104`; docs backup: `…\ct_p35a_backup_20261104`. Both URLs now
return **404**. Lint **173 / 0** on PHP 8.3.14 + 8.4.0; P3-4 static **7/7**; DB unchanged. The `print`/`exit`,
raw-title, `unserialize()` and Maps-key items remained open at this point. Details `changelog.md` P3-5a /
`verification.md §7.7`. **Review (2026-11-06): APPROVED (2026-11-06).**

### P3-5b — Cart AJAX nonce failures — DONE (2026-11-04)
Changed the four cart handlers in `inc/frontend/hotel/ajax.php` and `inc/frontend/tour/ajax.php`: a missing,
non-string or invalid `_wpnonce` now returns JSON `{"success":0,"message":"..."}` instead of `print` + `exit`.
Valid nonces are unchanged. Evidence: HTTP missing/malformed nonce **4/4 + 4/4**, cart probe **8/8**, lint
**173 / 0** on PHP 8.3.14 + 8.4.0, static scan no new exec/SQL/echo sink, DB unchanged. Backups:
`…\ct_p35b_backup_20261104` (PHP) and `…\ct_p35b_docs_backup_20261104`; snapshot `…\ct_p35b_modified_20261104`.
Details `changelog.md` P3-5b / `verification.md §7.8`. **Review (2026-11-06): APPROVED (2026-11-06).**

### P3-5c — Raw title escaping — DONE (2026-11-05)
Escaped all 13 `the_title()` headings in 10 files with `echo esc_html( get_the_title() );`, including the two
occurrences inside commented-out hero blocks (the comments remain). Static scan `RAW_THE_TITLE=0`; title-filter
probe 4/4; HTTP smoke 7/7; lint **173 / 0** on PHP 8.3.14 + 8.4.0; P3-4 static **7/7** and escape **8/8**;
DB unchanged. Backup: `…\ct_p35c_backup_20261104`; docs backup `…\ct_p35cd_docs_backup_20261105`; snapshot
`…\ct_p35cd_modified_20261105`. Details `changelog.md` P3-5c / `verification.md §7.9`.
**Review (2026-11-06): APPROVED (2026-11-06).**

### P3-5d — Safe unserialize — DONE (2026-11-05)
Added `is_serialized()` + `@unserialize(..., array( 'allowed_classes' => false ))` and array fallbacks to the
six legacy calls in `inc/admin/hotel/orders-admin-panel.php` (2), `inc/admin/hotel/reviews-admin-panel.php` (1),
`inc/admin/tour/orders-admin-panel.php` (1), `single-hotel.php` (1) and `single-tour.php` (1). The two thank-you
calls already blocked classes. Combined probe **19/19** on both PHP versions (object payload not instantiated,
plain/malformed data falls back to arrays); admin hotel order **8/8**, tour order **12/12**, review add screen
PASS; lint **173 / 0**; DB unchanged. Backup: `…\ct_p35c_backup_20261104`; docs backup
`…\ct_p35cd_docs_backup_20261105`; snapshot `…\ct_p35cd_modified_20261105`. Details `changelog.md` P3-5d /
`verification.md §7.10`. **Review (2026-11-06): APPROVED (2026-11-06).**

### P3-6 — Rating helper null/non-numeric guard — DONE (2026-11-06)
`ct_rating_smiles()` now normalizes its rating with `is_numeric()` + `round((float))`, clamps the result to
**0-5**, and escapes the icon class with `esc_attr()`. The four rating-summary reads in `single-hotel.php` /
`single-tour.php` now use `$review_detail[$i] ?? 0`, and the review-list call uses
`$review['review_rating'] ?? 0`. Valid 0-5 ratings render unchanged; missing, null, empty or non-numeric
values render zero filled icons instead of a PHP 8.1+ `round(null)` deprecation, a `TypeError`, or an
undefined-array-key warning.

Probe **12/12** on PHP 8.3.14 + 8.4.0 (baseline **8/12**); lint **173 / 0**; P3-4 static **7/7** and escape
**8/8**; the 14-URL sweep has no `round()` or undefined-key warnings, only the 8 Redux vendor deprecations
and the pre-existing WordPress `_load_textdomain_just_in_time` notice from the Redux config; HTTP smoke
**8/8 200**, 0 error patterns; body sizes unchanged; DB unchanged (orders 4, products 5, terms 38, options
479, signatures 1/1). Backup: `…\ct_p36_backup_20261106`; docs backup `…\ct_p36_docs_backup_20261106`;
snapshot `…\ct_p36_modified_20261106`. Details `changelog.md` P3-6 / `verification.md §7.11`.
**Review: APPROVED (2026-11-06).** No further P3-6 code change.

### P3-7 — Review residual hardening — DONE (2026-11-06)
Closed the two non-blocking residuals from the remaining-task review, plus two related occurrences found during
verification (the payment `other` read and the product-page breadcrumb sibling). The task makes no DB, option,
capability or JS write.

- `inc/admin/hotel/reviews-admin-panel.php:661`: the rating-detail read now uses `is_serialized()` +
  `@unserialize(..., 'allowed_classes' => false)` with an array fallback.
- `inc/functions/template-functions.php:1561,1666`: WooCommerce shop breadcrumbs now use `esc_url()` for the
  permalink, `esc_attr()` for the title attribute and `esc_html__()` for the label. Line **1666** was the reported
  residual; line **1561** is the product-page sibling found while verifying.
- `inc/lib/payment/main.php:253`: the second theme-owned `maybe_unserialize()` call (order `other` data) now uses
  the same safe pattern. The WP importer call remains excluded vendor scope.

Probe **24/24** on PHP 8.3.14 + 8.4.0; P3-4 static **7/7** / escaping **8/8**; P3-5c/P3-5d **19/19**; admin
review PASS, hotel order **8/8**, tour order **12/12**; theme lint **173 / 0** + plugin lint **2 / 2**; security
scan `UNSERIALIZE=10` all with `allowed_classes=false`, `maybe_unserialize` only in the excluded WP importer.
HTTP product/product-category pages **200** with the escaped shop breadcrumb; home, archives, singles, contact,
cart and shop **200** with 0 error patterns; removed artifacts **404**. DB: orders 4, bookings 2/2, vacancies 2,
reviews 0, currencies 0, products 5, terms 38, posts 138, signature rows 1/1; option rows 477 vs the prior 479
(consistent with transient churn during HTTP smoke; all checked persistent options remain). Backup
`…\ct_p37_backup_20261106`; docs backup `…\ct_p37_docs_backup_20261106`; snapshot
`…\ct_p37_modified_20261106`. Details `changelog.md` P3-7 / `verification.md §10`.
**Review: APPROVED (2026-11-06).**

**Owner sign-off (2026-11-06):** P3-7 approved, together with the previously pending P3-4/P3-5/P3-5a-d,
CB-1b and CB-2. P3-6/CB-3/CB-4 were approved earlier on the same date. No code, schema, option, capability
or database change was made during sign-off. The manual QA pass was the next task and is now executed (see below).

**Manual QA (2026-11-07):** executed and recorded in `qa-checklist.md §12` / `verification.md §11`; result
**PARTIAL / HOLD**, with no order created and no DB/production change. The pass covered the public routes,
real wp-admin render (including Room Types), hotel/tour cart and checkout through confirmation with existing
orders, endpoint nonce/GET/honeypot checks, and currency/session behavior. New items for owner review:
**QA-01** hotel checkout undefined `hotel_terms_page` warning, **QA-01b** tour checkout undefined
`tour_terms_page` warning, **QA-04** duplicate `selected_currency` cookies with the empty currency table;
**QA-02/QA-03** are FAQ/contact/login fixture gaps; **QA-05** is Redux/config-owned admin warnings. The owner
approved the **QA-01/QA-01b** fix, which is now **APPLIED / DONE (2026-11-07)**: guarded terms-page IDs, escaped
configured link and translated plain-text fallback; full lint **173 / 0**, populated hotel/tour checkout 0
warnings, no DB change (`verification.md §12`).

**Demo-content follow-up (2026-11-07):** local QA fixtures were added with the owner's authorisation: page 176
login template + `login_page=176`, page 178 contact template, new page 218 terms + both terms-page options, new
page 219 FAQs template, 3 `faq_cat` terms and 6 published FAQ posts. `/login/`, `/login/?action=register`,
`/contact-us/`, `/faqs/`, `/wishlist/` and `/terms-and-conditions/` render; `/faq/` reaches `/faqs/`; hotel/tour
checkout now link to the configured terms page with 0 warnings. This closes **QA-02/QA-03**. New findings:
**QA-06** contact page loads Google Maps JS twice; **QA-07** registration is disabled but the signup form/link
remains reachable and silently redirects to `/login/?registration=disabled`. No code, order, user, schema or
production setting changed; DB remains 4 theme orders / 2+2 bookings / 0 reviews / 0 currencies. Full evidence
`verification.md §13` / `qa-checklist.md §12.4a` / `ct_qa_demo_final_20261107.log`. Order creation/email,
destructive admin actions, QA-04/QA-06/QA-07, PHP 8.4 HTTP, cross-browser/accessibility and production rollout
remain open.

**Registration/wishlist follow-up (2026-11-08):** with approval, `users_can_register` was temporarily enabled and
one disposable subscriber was created through the real captcha/nonce registration form. Valid registration and
wrong-captcha rejection passed; hotel 181 and tour 184 wishlist add/remove passed with the correct user meta and
empty-state page. Cleanup deleted the user, restored `users_can_register=0`, removed QA rate-limit transients and
left orders/bookings/reviews/currencies unchanged. New finding **QA-08**: the registration form's `pwd` field is
ignored by core `register_new_user()` (login with the chosen password fails; a generated password is used).
QA-07 remains open at that time. Owner decision is needed for QA-07 (enable registration or hide signup) and QA-08
(remove the field or wire it into user creation). Evidence `verification.md §14` / `qa-checklist.md §12.4b` /
`ct_qa_registration_final_20261108.log`.

**Registration enablement + password wiring (2026-11-08, APPLIED / VERIFIED):** the owner directed enabling
registration, wiring the `pwd` field, and adding missing content/options/pages. `users_can_register=1`;
`custom_captcha_check()` validates an 8-character minimum; `ct_apply_registration_password()` applies the submitted
password via `wp_set_password()` after nonce verification; successful registration redirects to
`?registration=success`; the header/template are guarded when registration is disabled. Page **3** was published as
the Arabic privacy policy and linked from the registration form with terms page **218**. Valid registration/login
with the chosen password, short-password rejection, wrong-captcha rejection and the disabled guard passed; test
user deleted, QA rate-limit transients removed. Full in-scope lint **172/0** on PHP 8.3.14/8.4.0; final users **7**,
posts **150**, options **490**, orders **4**, hotel/tour bookings **2/2**. **QA-07/QA-08 are resolved.** Evidence
`verification.md §15` / `qa-checklist.md §12.4c` / `ct_qa_registration_enable_pwd_20261108.log`.

**QA-06 Google Maps loading/console fix (2026-11-09, APPLIED / VERIFIED LOCALLY):** with owner approval, the
theme now loads the Maps JavaScript API once, from the Redux `map_api_key` option, with `loading=async`,
`callback=ctGoogleMapsCallback` and `libraries=marker`. The five hardcoded API tags were removed from the
archives, contact and both singles; `renderMap()` calls wait on `ctWithGoogleMaps()`, and the info-box/map
scripts load only after the API callback. `single-hotel.php` queues `initMap()` and uses
`addEventListener('gmp-click', ...)`. The empty key was populated with the key that had been hardcoded in the
templates; no other option changed. PHP 8.3/8.4 lint **8/8** each; ten public routes **200**, one API loader per
page, no PHP warning markers; Chromium sweep **0 JS exceptions**, maps render at 450px when opened, no local
asset failures, `php_error.log` unchanged by the browser sweep (two later read-only diagnostic `wpdb` lines are
documented). The only remaining console message is the vendor
`google.maps.Marker` deprecation warning in `js/map.min.js`, recorded as non-blocking. Backup
`ct_maps_fix_20261109`; evidence `ct_maps_fix_20261109.log`; details `changelog.md` QA-06 /
`verification.md §17`. **QA-06 is resolved; Google Maps key configuration is done.** Production rollout, the
vendor Marker/Map-ID migration and the production key referrer/billing check remain open.

**Booking creation + admin order QA + QA-09 fix (2026-11-10, VERIFIED / CLEANED UP):** with the owner's
disposable-data approval, one hotel order (hotel 181 / room 182, 2027-01-10 -> 2027-01-12, 2 adults, **1000.00**)
and one tour order (tour 184, 2027-01-10, 2 adults, **600.00**) were submitted through the real AJAX handlers
with `bank_transfer`. Both rows persisted with `status=new`, `deposit_paid=1`, `mail_sent=0`; no gateway or mail
attempt occurred, and the thank-you pages were not opened. Authenticated hotel/tour order lists, filters, edit
forms, no-op saves and bulk status changes were exercised on the test rows only; unauthenticated access redirected
to login. Cleanup deleted the two test orders and booking rows; baseline counts are back to orders **4**, hotel
bookings **2**, tour bookings **2**, add-service **0**, with users **7**, posts **150**, terms **41**, products
**5**, reviews **0**, currencies **0**. **QA-09 was fixed with owner approval:** the update path now reuses
persisted order fields absent from the forms; the hotel child-row rebuild preserves `room_price`/`tax`; the tour
rebuild preserves `st_id`/non-NULL `details`. Real edit-form no-op saves on disposable orders **45/46** kept the
preserved values and row IDs, insert-path orders **47/48** saved correctly, existing orders 1-4 and bookings 1-2 were
unchanged, and every test row was deleted. Both files lint clean on PHP 8.3.14/8.4.0; `php_error.log` was
unchanged and temporary admin sessions were destroyed. Evidence `verification.md §18` / `changelog.md` QA-09;
backups `ct_qa_bookings_20261110_010815` and `ct_qa09_fix_20261110`. Destructive admin actions, confirmation-mail
delivery, PayPal sandbox and production rollout remain gated.

---

## 7. CB - ct-booking plugin hardening (scope expanded 2026-11-05)

**Why:** the theme and `ct-booking` 1.2.1 are operationally coupled; the plugin now follows the same PHP
8.3/8.4, security and documentation standards as the theme. Scope is `wp-content/plugins/ct-booking/**`, plus
the theme rewrite-flush fix explicitly approved as **CB-1b**; vendor bundles and WooCommerce templates remain
out of scope.

**CB-0 baseline (read-only, 2026-11-05):** 2 PHP files; active 1.2; 4 CPTs + 6 taxonomies; **134/134**
translation calls use `ct-booking`; no superglobal/SQL/output/`unserialize`/file/mail/redirect surface;
`uninstall.php` is a no-op; lint **2/2** on PHP 8.3.14 + 8.4.0. Pre-change backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb_backup_20261105`.

| ID | Status | Task |
|---|---|---|
| CB-1 | **DONE (2026-11-05)** | Replace the two per-`init` `flush_rewrite_rules(false)` calls with one signature-based flush (`ct_booking_rewrite_signature`, `REWRITE_VERSION`). |
| CB-1b | **DONE (2026-11-05)** | Theme `inc/functions/custom-post-types.php` called `flush_rewrite_rules(false)` on every `init` for `visa`; replaced with one signature-based flush (`ct_theme_rewrite_signature`, `CT_VERSION` + visa/taxonomy slugs + `visa_permalink`). |
| CB-2 | **DONE (2026-11-05)** | Wrapped the `current_user_can('manage_options')` call in `register_room_type_post_type()` with `is_admin()`; front-end requests skip the check and the admin room-type submenu is unchanged. |
| CB-3 | **DONE + APPROVED (2026-11-06)** | Added `Requires PHP: 8.3` to the plugin header, bumped the plugin version to **1.2.1**, synced `REWRITE_VERSION`, and updated the contract docs. |
| CB-4 | **DONE + APPROVED (2026-11-06)** | Final plugin verification/docs: lint 8.3/8.4, CB probe, HTTP/admin smoke, no unexpected DB rows, docs encoding. |
| CB-5 | **DONE / REVIEW PENDING (2026-11-11)** | Synced the bundled `inc/plugins/ct-booking.zip` with the hardened active plugin **1.2.1** (including the Arabic translations) and bumped the TGM requirement from `1.2` to `1.2.1`, so a reinstall/activation cannot overwrite the fork with the stale upstream 1.2 build. |

**CB-1 change:** `CT_Booking` now defines `REWRITE_OPTION = 'ct_booking_rewrite_signature'` and
`REWRITE_VERSION = '1.2'` (now `1.2.1`; see CB-3), hooks `maybe_flush_rewrite_rules()` on `init` priority 99,
and computes a signature from the version, `disable_hotel`, `disable_tour`, `hotel_permalink` and
`tour_permalink`. It flushes and updates
the option only when that signature changes. The two registration methods no longer flush. No CPT/taxonomy,
schema or capability change.

**CB-1 verification:** `ct_cb_probe.php` **23/23** on PHP 8.3.14 + 8.4.0; isolated request evidence: first
plugin-only request `rewrite=1`, second `rewrite=0`, forced signature change `rewrite=1`. At CB-1 time a normal
theme request was still `rewrite=1` because of CB-1b; after CB-1b it is `rewrite=0`. HTTP home/hotel 181/tour 184
**200** with 0 Fatal/Warning/Notice/Deprecated; DB counts unchanged; one new option row. Details
`verification.md §8.1`; rollback `changelog.md` CB-1.

**CB-1b change (theme code, approved separately 2026-11-05):** removed the `flush_rewrite_rules(false)` call from
`register_visa_post_type()`. Added `ct_maybe_flush_rewrite_rules()` on `init` priority 99 and the
`ct_theme_rewrite_signature` option (md5 of `CT_VERSION` + `visa`/`visa-category`/`state` + `visa_permalink`).
It flushes and updates the option only when the signature changes; the CPT/taxonomy registration contract is
unchanged.

**CB-1b verification:** theme lint **173/173** and plugin lint **2/2** on PHP 8.3.14 + 8.4.0;
`ct_cb1b_probe.php` **19/19** and `ct_cb_probe.php` **23/23** on both versions. Isolated request evidence with
both signature options deleted: first `rewrite=1`, second and third `rewrite=0`; forcing the theme signature gave
`rewrite=1` with only the theme signature updated; forcing the plugin signature gave `rewrite=1` with only the
plugin signature updated. Rewrite rule count **353** with `visa`, `visa-category`, `state`, `hotel` and `tour`
rules present. HTTP home/hotel 181/tour 184/visa archive/visa query **200**, 0 Fatal/Warning/Notice/Deprecated;
DB counts unchanged (orders 4, products 5, product categories 34-36 present, terms 38). Details
`verification.md §8.2`; rollback `changelog.md` CB-1b.
**Review (2026-11-06): APPROVED (2026-11-06).**

**CB-2 change (2026-11-05):** `register_room_type_post_type()` now uses
`if (is_admin() && current_user_can('manage_options'))` for the `show_in_menu` assignment. Front-end requests
skip the capability check; administrators with `manage_options` still get the room-type submenu under Hotels. No
CPT/taxonomy, schema, capability or option change.

**CB-2 verification:** `ct_cb2_probe.php` **9/9** on PHP 8.3.14 + 8.4.0; front-end `show_in_menu=true` with
**0** `manage_options` checks; simulated admin `show_in_menu='edit.php?post_type=hotel'` with **1** check
originating in `register_room_type_post_type()`. Plugin lint **2/2**; `ct_cb_probe.php` **23/23** on both
versions. HTTP home/hotel 181/tour 184/visa archive **200**, 0 Fatal/Warning/Notice/Deprecated; DB rows
unchanged (four normal WooCommerce/theme transients appeared during the smoke; no CB-2 option or schema change).
Details `verification.md §8.3`; rollback `changelog.md` CB-2.
**Review (2026-11-06): APPROVED (2026-11-06).**

**CB-3 change (2026-11-06):** the plugin header is now `Version: 1.2.1` and `Requires PHP: 8.3`;
`REWRITE_VERSION` is `1.2.1` and stays in sync with the header. The version component changed the plugin
signature from `a98c56e2…` to `9673db03…`, so the next request after an update flushes once. No
CPT/taxonomy, schema, capability or code-logic change.

**CB-3 verification:** `ct_cb3_probe.php` **13/13** on PHP 8.3.14 + 8.4.0 (header Version/Requires PHP,
`REWRITE_VERSION` sync, runtime PHP satisfies, stored 1.2.1 signature, 353 rules with hotel/tour); `ct_cb_probe.php`
**23/23** and `ct_cb2_probe.php` **9/9** on both. Plugin lint **2/2**. Actual version bump: first request updated
signature once, second request made no change. Forced old signature: first request updated the signature and fired
`generate_rewrite_rules` once, second request made no change; the `rewrite_rules` option itself did not change
because the generated rules were already current. HTTP home/hotel 181/tour 184/visa archive **200**, 0
Fatal/Warning/Notice/Deprecated; options 479, signature rows 1/1, orders 4, products 5, terms 38; no table or row
deletion. Details `verification.md §8.4`; rollback `changelog.md` CB-3. **Review: APPROVED (2026-11-06).**

**CB-4 final verification (2026-11-06):** no code, schema, capability or option change. The plugin directory
contains **7 files / 2 PHP files**; `uninstall.php` remains a no-op guard. `get_plugin_data()` returns
`Version=1.2.1` and `Requires PHP=8.3`; `REWRITE_VERSION` is `1.2.1`; the stored signature is `9673db03…`;
rewrite rules are **353**. Plugin lint **2/2** and theme lint **173 / 0** on PHP 8.3.14 + 8.4.0; probes
`ct_cb3` **13/13**, `ct_cb` **23/23**, `ct_cb2` **9/9**, `ct_cb1b` **19/19**; translation calls **134/134**
use `ct-booking`. CB-4 added no role or capability (the pre-existing `service_provider` role remains).
Normal requests (home, hotel 181, tour 184, visa, hotel/tour archives, unauth wp-admin)
produced **0** `generate_rewrite_rules` calls and **0** signature/`rewrite_rules` option updates. HTTP smoke
resolved **11** front-end URLs **200** (the two empty hotel/tour carts via **302**); unauth wp-admin **302**;
**0** Fatal/Warning/Notice/Deprecated. DB: options **479**, signature rows
**1/1**, `wp_ct_order` **4**, WC orders **0**, products **5** (207-211), terms **38**, product categories 34-36
present; no table or row deletion. The 14-URL sweep on both PHP versions reports the known **8 Redux**
vendor deprecations plus the pre-existing WordPress `_load_textdomain_just_in_time` notice; the theme
`ct_rating_smiles()` null-to-`round()` and undefined-key warnings were closed in **P3-6** (§6). No
plugin-owned issue. Docs encoding passes. Details `verification.md §8.5`; no code rollback.
**Review: APPROVED (2026-11-06).** No further CB-3/CB-4 code change.

**CB-5 finding (read-only, 2026-11-11):** the theme still ships and installs `inc/plugins/ct-booking.zip`
(upstream **1.2**), while the active plugin is the hardened **1.2.1** fork. `ct_register_required_plugins()`
(`inc/functions/template-functions.php:1362-1371`) declares `version => '1.2'`, so TGM does not flag the
mismatch. Comparing the zip with `wp-content/plugins/ct-booking`:
- `ct-booking.php` **differs** (zip has `Version: 1.2`, two per-`init` `flush_rewrite_rules(false)` calls and
  no `Requires PHP`; live has `1.2.1`, `Requires PHP: 8.3`, signature-based flush).
- `languages/en_US.po` and `en_US.mo` **differ**; `languages/ct-booking-ar.po/.mo` exist **only** live;
  `uninstall.php` and `ct-booking.pot` are identical.
- A delete/reinstall through **Appearance -> Install Required Plugins** would therefore silently regress
  CB-1/CB-3 (per-request rewrite flush, missing PHP requirement, lost Arabic translations).

**CB-5 delivered (2026-11-11):** rebuilt the zip from the active `wp-content/plugins/ct-booking` directory with a
single top-level `ct-booking/` folder and forward-slash entry names (PHP `ZipArchive`), replacing the old 6,513-byte
1.2 zip with a 10,251-byte 1.2.1 zip. `ct_register_required_plugins()` now declares `version => '1.2.1'`
(`inc/functions/template-functions.php:1370`). Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb5_backup_20261111` (`ct-booking.zip.bak`,
`template-functions.php.bak`). Verification: zip/live SHA-256 **0 differences** across all 7 files; zip header
**`Version: 1.2.1` / `Requires PHP: 8.3` / `Text Domain: ct-booking`**; **0** backslash entry names; theme
`template-functions.php` and plugin `ct-booking.php` / `uninstall.php` lint clean on **8.3.14** and **8.4.0**;
live plugin hashes unchanged; active plugin/DB untouched; home **200**. No DB/schema/option change.
Rollback: restore the backed-up 1.2 zip and the `'version' => '1.2'` line.

---

## 7b. RDX - Bundled ReduxCore compatibility (scope added 2026-11-11)

**Why:** the owner asked for `inc/lib/redux-framework/ReduxCore` to be added to the repair plan and for its
code to be updated to fit the theme. Redux **3.5.7.10** is the theme's options engine: it is loaded from
`functions.php:93-97` on **every** request (front-end and admin), defines the global `$ct_options` used by
**288** theme reads, and serves `admin.php?page=theme_options` (`manage_options`). P1-6a already fixed one
vendor fatal there under an owner exception; this section makes the remaining compatibility work explicit
instead of leaving it as an untracked vendor defect. **No Redux upgrade** (4.x/5.x) is included.

**Ownership / boundary:** this is the **second recorded owner-approved vendor exception** (after P1-6a) and is
limited to `inc/lib/redux-framework/ReduxCore/**` plus `inc/lib/redux-framework/config.php`. Meta Box,
tax-meta-class, TGM, `inc/js_composer`, sliders and WordPress/WooCommerce core remain **do not edit**.

**Baseline (read-only, 2026-11-11):**
- `ReduxCore` contains **104 PHP files**; `php -l` is **104/104 pass** on PHP 8.3.14 and **104/104 pass** on 8.4.0
  (parse errors are not the problem).
- `C:\wamp64\logs\php_error.log` holds **2,358** Redux lines; the sampled log exposed **47** deprecation/warning
  sites (plus the field-class dynamic-property lines below):
  - **36** `Optional parameter $field/$value declared before required parameter $parent` in **18** field
    constructors that declared `$parent` **without** `= null` (`border`, `color_gradient`, `color_rgba`, `date`,
    `divide`, `gallery`, `multi_text`, `palette`, `password`, `radio`, `raw`, `select_image`, `slider`, `slides`,
    `sortable`, `sorter`, `spacing`, `spinner`). PHP 8.0+ deprecates these; PHP 8.4 upgrades the notice wording.
  - **10** `Creation of dynamic property ... is deprecated` on the framework/extension classes (PHP 8.2+):
    `ReduxFramework::$old_opt_name`, `$transients`, `$transients_check`, `$field_types`, `$field_head`,
    `$apiHasRun`; extensions `$field_name` (options_object, import_export), `$upload_dir`/`$upload_url`
    (customizer). A full Theme Options render exposed **more**: every field class assigned `$parent`, `$field`
    and `$value` dynamically (32 classes + the 2 extension field classes), and `ReduxFramework::$googleArray`
    / `$validation_ran` were also dynamic.
  - **1** `Array to string conversion` in `inc/fields/checkbox/field_checkbox.php:119` (partially addressed by
    P1-6a; it recurred on 2026-11-11).
- No active use of removed PHP 8.x functions (`create_function`, `each`, `get_magic_quotes_gpc`,
  `FILTER_SANITIZE_STRING`); the only hits are commented-out lines in `framework.php`.
- `config.php` runs `get_pages()` at include time and registers ~50 sections on **every** request, including
  front-end requests that only need the stored option array.
- Current state: Theme Options **200** after P1-6a (2026-11-08); the recurring entries above are deprecations,
  not fatals, but they pollute the log and are a PHP 9 forward-compatibility risk.

| ID | Status | Task |
|---|---|---|
| RDX-1 | **DONE / REVIEW PENDING (2026-11-11)** | PHP 8.2/8.4 deprecation cleanup, behaviour-neutral: added `= null` to `$parent` in the 18 field constructors; declared `$parent`/`$field`/`$value` on 32 field classes and the 2 extension field classes; declared the framework/extension properties (`old_opt_name`, `transients`, `transients_check`, `field_types`, `field_head`, `apiHasRun`, `googleArray`, `validation_ran`, `field_name`, `upload_dir`, `upload_url`); normalised the checkbox array value at `field_checkbox.php:119`. 38 files, no constructor order, field logic, option key, Markdown or template change. |
| RDX-2 | **DONE / REVIEW PENDING (2026-11-12)** | Request-scope loading: Redux is loaded only for admin, Customizer preview, demo mode, or front-end requests with Theme Options custom styles enabled. Normal front-end requests bootstrap `$GLOBALS['ct_options']` from `get_option('citytours')` and skip `config.php`, removing the per-request `get_pages()`, the currency-field query and 5 Redux activation-redirect transient queries. Admin/admin-ajax and Customizer preview keep the previous Redux/config path. Five-run A/B: home **156 -> 151**, hotel **118 -> 114**, tour **110 -> 106**; exact option restore; `php -l` clean on 8.3.14 and 8.4.0. |
| RDX-3 | **DONE / REVIEW PENDING (2026-11-11)** | Theme Options acceptance on PHP 8.3 + 8.4. HTTP 8.3 AJAX: no-op **save** success (only the **21** keys that the page does not render were dropped: 20 WooCommerce settings while Woo is inactive + the orphan `custom_css[citytours`); a modified save persisted `hotel_posts=13`; **Reset All** returned `reload` and wrote 148 defaults; **export** returned 159 keys/0 value diffs; **import** restored all 158 original values exactly. PHP 8.4 CLI reproduced save/defaults/import with identical option hashes. Acceptance exposed **21** missing PHP 8.2+ declarations (20 validation classes + `ReduxFramework::$no_output/$no_panel_section/$wp_data`), fixed behaviour-neutrally. Log deltas after the fix contain 0 Redux warnings/notices/deprecations/uncaught. Exact raw option restore after every destructive test. No config/schema/option-key change. |
| RDX-4 | **PHASES 1-6 APPLIED / REVIEW PENDING (2026-11-16)** | `config.php` ↔ theme alignment: **phase 1** added explicit `'id' => 'cart'` and restored the four Cart fields; **phase 2** added explicit `'id'` values for `woocommerceintegration`, `shop` and `singleproduct`; **phase 3** registered the four settings the theme already reads (`header_content`, `fix_ex_rate`, `visa_permalink`, `product_header_content`); **phase 4** corrected the invalid `cs_pos` default to `right_space`; **phase 5** fixed the `map_api_key` textdomain (`trav` → `citytours`); **phase 6** scoped the Theme Options page/currency option queries to screens that render the fields (dashboard **116 → 115**, order 1403 **101 → 100**, new hotel **122 → 121**, Theme Options **93 → 93**, Customizer **119 → 119**). Owner decided to **retain all no-op fields** (no deletion/hiding). **CSS-1 (2026-11-16)** closed the remaining item: owner-reviewed 871 B payload migrated from `custom_css[citytours` to `custom_css`. Report: `agent_docs/rdx4-config-alignment.md`. |
| TD-1 | **DONE / REVIEW PENDING (2026-11-15)** | Theme textdomain load order: `load_theme_textdomain()` + `register_nav_menus()` now run in `ct_setup_theme()` on `after_setup_theme` priority **0**; the `config.php` include is deferred to priority **1**, before Redux `createRedux` at priority **10**. `Tax_Meta_Class` setup moved from file scope to `ct_taxonomy_meta_init()` on `init` priority **1**. Removes the early `citytours` translation warning on front/admin, registers menus correctly and removes the 851-byte notice block from every front-end page. Front/admin verifiers report 0 warnings; Theme Options and Tour Types render clean; option/transients/fixtures restored exactly. |
| TDX-1 | **DONE / REVIEW PENDING (2026-11-15)** | Customizer `$controls` dynamic property: declared `private $controls = array();` on `ReduxFramework_extension_customizer` (`ReduxCore/.../extension_customizer.php`), which previously assigned and read the property undeclared at lines 561/625. Removes the `Creation of dynamic property ...::$controls is deprecated` output from every Customizer request (HTML and `php_error.log`) with no behaviour change. `php -l` clean on 8.3.14/8.4.0; one-line diff; Customizer **200** and still renders; option/transients/fixtures restored exactly. |

**RDX-1 delivered (2026-11-11):** 38 files changed under `ReduxCore`; `config.php` untouched. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx1_backup_20261111`. Final `php -l` is **104/104 pass** on
8.3.14 and 8.4.0. Authenticated GET of Theme Options returned **200**, **1,001,153 bytes**, **148** field
containers, **26** sections and **258** inputs (identical to the pre-change render), with **0**
Fatal/Warning/Deprecated/Uncaught markers in the HTML. The log lines appended by that request contained **0**
implicit-nullable, **0** dynamic-property and **0** array-to-string entries; only the pre-existing WordPress
`_load_textdomain_just_in_time` / `WP_Scripts::add|localize` notices remained, five of which name Redux script
handles. Home, hotel **33535** and tour **33537** returned **200** with no new Redux deprecations. No DB write,
option key, schema or capability change. Rollback: restore `ReduxCore` from the backup directory.

**RDX-2 delivered (2026-11-12):** `functions.php` now loads Redux/config only for `is_admin()`, Customizer
preview, demo mode, or front-end requests where `enable-custom-styles` is on; normal front-end requests set
`$GLOBALS['ct_options']` from `get_option('citytours')`. The four typography output fields are all gated by
`enable-custom-styles`, so the custom-styles condition preserves front-end dynamic CSS/Google fonts. Five-run
A/B runs measured home **156 -> 151**, hotel **118 -> 114**, tour **110 -> 106**. Removed queries were 5
`_redux_activation_redirect` reads/writes, the `get_pages()` query and the `ct_get_all_available_currencies()`
query from the config field options; 2-3 individual page reads appeared because `get_pages()` had also been
warming the page cache. Front-end HTML sizes were unchanged (183,035 / 98,685 / 102,765 bytes) with no Redux
markers; Theme Options is **200** with 148 fields/26 sections/258 inputs and 0 error markers. Customizer
preview and `enable-custom-styles=1` both still loaded Redux (`redux_class=yes`) with dynamic CSS/WebFontConfig
present. The exact `citytours` option was restored (36,558 bytes, SHA-256 `037871F3...6118D`); orders
1403/1404 and posts 33535/33536/33537 unchanged. `php -l` clean on 8.3.14 and 8.4.0. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx2_20261112` (`functions.php.before`). Rollback: restore that
file.

**RDX-3 delivered (2026-11-11):** Theme Options was exercised end-to-end, not just rendered. HTTP 8.3 AJAX
save/defaults/import-export all returned success; the Theme Options page is **200**, **1,001,153 bytes**, **148**
field containers, **26** sections and **258** `name="citytours[` inputs with **0** error markers. The no-op save
produced exactly the 21 expected removals (20 Woo settings while WooCommerce is inactive + the orphan
`custom_css[citytours`) and no value changes; the modified save persisted `hotel_posts=13`; defaults wrote 148
keys; export produced 159 keys with 0 value differences; import restored all 158 original values plus the three
Redux marker keys (`redux-backup`, `redux-section`, `import_link`). PHP 8.4 CLI exercised the same
`wp_ajax_citytours_ajax_save` handler and reproduced the same no-op/defaults/import hashes. The first 8.4 runs
exposed 16 validation-class deprecations plus one `ReduxFramework::$no_output` deprecation; 20 validation
classes now declare `$parent/$field/$value/$current/$error/$warning`, and `framework.php` declares
`$no_output`/`$no_panel_section`/`$wp_data`, all with `isset()`-compatible defaults. Post-fix log deltas contain
**0** Redux warnings/notices/deprecations/uncaught; only the pre-existing `_load_textdomain_just_in_time` notice
remains. The exact pre-test `citytours` option (SHA-256 `037871F3...6118D`, 36,558 bytes, 158 keys) and
`citytours-transients` were restored after every destructive test. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx3_20261111` (option snapshots + 20 validation files).
Rollback: restore the 20 validation files from `validation_backup/` and remove the three framework declarations.

**RDX-4 read-only audit delivered (2026-11-13):** `agent_docs/rdx4-config-alignment.md`. Runtime inventory is
**27** sections/**148** field containers with WooCommerce inactive, **136** option fields; a CLI-only
`class WooCommerce {}` stub gives **32**/**165** and **153** option fields. The WooCommerce **Cart** section has
no explicit `id`; its localized title sanitizes to `''`, so `Redux::processFieldsArray()` drops all four Cart
fields (`cart_show_cross_sells`, `cart_cross_sells_columns`, `cart_cross_sells_count`, `cart_show_mini_cart`).
They remain saved and are read by `woocommerce/cart/*` and `header.php`; impact is latent while WooCommerce is
inactive. All four `ct-booking` keys are present. The scan found **14** registered no-op fields (13 currently
registered in the WooCommerce-inactive config): `email`, `credit_card`, the four flight fields, the four top-bar fields, `hotel_district_filter`,
`shop_view_mode`, `tripadvisor` and `mixcloud`. Missing reads are `visa_permalink`, `product_header_content`,
`header_content` and `fix_ex_rate`; `cc_off_charge`/`vld_credit_card` are dead but security-positive and should
stay disabled. `cs_pos` defaults to invalid `before`; `def_currency` defaults to `usd` while the table only has
code `1`; the orphan `custom_css[citytours` key holds 871 bytes of CSS that `ct_get_custom_css()` does not read
(resolved by CSS-1 on 2026-11-16, §7 latter part).
`config.php` still runs `get_pages()` and the currency-option query on every admin/admin-ajax load. At report
time no config, theme, option, schema or fixture change had been made; the exact option/transient hashes and
fixture rows were re-verified. The smallest proposed fix was an explicit `'id' => 'cart'` (registration-only);
it was approved and applied as phase 1 below.

**RDX-4 phase 1 delivered (2026-11-13):** added the explicit `'id' => 'cart'` to the WooCommerce Cart
subsection in `config.php`; no other config line changed. The WooCommerce-stub inventory is now **32**
sections, **169** field containers and **157** option fields with **0** duplicate section/field IDs; the Cart
section is registered as `cart` with all four fields, each carrying `section_id=cart`. The base inventory is
unchanged (**27/148/136**) because the section remains WooCommerce-conditional. Saved `citytours` is
unchanged (**36,558** bytes, SHA-256 `037871F3...6118D`, 158 keys); transients `D0BC7B0B...A69AA6`; orders
1403/1404 and posts 33535/33536/33537 unchanged; home/hotel/tour **200**. `php -l` clean on 8.3.14 and 8.4.0.
New `config.php` SHA-256 `1D0F8F25...9F0A3`; backup
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix1_20261113` (`config.php.before`, pre-fix inventories).
At that point, remaining RDX-4 items (missing reads, no-op field policy, `cs_pos` default, orphan CSS, admin
query scoping) were still pending separate approval.

**RDX-4 phase 2 delivered (2026-11-13):** added explicit `'id'` values for `woocommerceintegration`,
`shop` and `singleproduct` in `config.php`; these are the exact IDs Redux previously derived from the English
titles. The WooCommerce-conditional section tree is byte-identical before/after the change (SHA-256
`2D0FB519...16AEE`), with **32** sections, **169** field containers and **157** option fields, **0** empty or
duplicate section IDs. The base inventory stays **27/148/136**; saved `citytours`, transients, orders, posts and
user 11317 are unchanged; home/hotel/tour **200**. `php -l` clean on 8.3.14 and 8.4.0. New `config.php` SHA-256
`A5C5DAAB...FF7E6D`; backup
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix2_20261113` (`config.php.before`, before/after section
trees). Remaining RDX-4 items are still pending separate approval.

**RDX-4 phase 3 delivered (2026-11-13):** registered the four settings the theme already reads:
`header_content` (Header Style editor), `fix_ex_rate` (Currency Settings switch, default false),
`visa_permalink` (Permalinks text, default empty) and `product_header_content` (Single Product editor,
WooCommerce-only). The Permalinks help now mentions Visa. Inventory is **32** sections/**173** fields/**161**
option fields with the stub, **27/151/139** without it, and **0** duplicate field IDs. No option key was
written: saved `citytours` remains **36,558** bytes / `037871F3...6118D` / 158 keys, transients
`D0BC7B0B...A69AA6`, fixtures unchanged, rewrite signature stable, home/hotel/tour **200**. `php -l` clean on
8.3.14 and 8.4.0. New `config.php` SHA-256 `81CB98CD...6540C`; backup
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix3_20261113`. Remaining RDX-4 items (no-op field policy,
`cs_pos` default, orphan CSS, admin query scoping) still need separate approval.

**RDX-4 phase 4 delivered (2026-11-14):** corrected the `cs_pos` default from the invalid `before` to
`right_space`, matching the live saved value and the field's allowed options. The one-line change leaves the live
option, price-format fallback, option/transient hashes and fixtures unchanged; home/hotel/tour remain **200**
with identical bytes. `php -l` clean on 8.3.14 and 8.4.0. New `config.php` SHA-256 `FC59FF92...47C8`; backup
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix4_20261114`. Remaining RDX-4 items (no-op field policy,
`map_api_key` textdomain/stale `copyright`, orphan CSS, admin query scoping) still need separate approval.

**RDX-4 phase 5 delivered (2026-11-14):** changed the three `map_api_key` strings from the `trav` textdomain to
`citytours`, so Theme Options copy can use the theme's translations. Diff is 3/3 lines; static scan finds no
remaining `'trav'` literal in `config.php`. Live option/transients/fixtures are unchanged and home/hotel/tour
remain **200** with identical bytes. `php -l` clean on 8.3.14 and 8.4.0. New `config.php` SHA-256
`71833FC4...1AFD`; backup `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix5_20261114`.

**Owner decision (2026-11-14):** all no-op/unused fields are retained; no field will be deleted or hidden.
Remaining RDX-4 work after phases 1-5 was the admin `get_pages()`/currency-option load overhead (phase 6) and
owner review of the orphan `custom_css[citytours` data (**CSS-1**, migrated 2026-11-16). Stale copy/default values
stay as-is unless separately requested.

**TD-1 delivered (2026-11-15):** `functions.php` now loads the `citytours` textdomain and registers the nav menus
from `ct_setup_theme()` on `after_setup_theme` priority **0**; the `config.php` include is deferred to
`ct_load_redux_config()` on priority **1**, before `createRedux` on priority **10**. `Tax_Meta_Class` setup in
`inc/functions/taxonomy-meta.php` moved from file scope to `ct_taxonomy_meta_init()` on `init` priority **1**.
Front and admin verifiers report the textdomain loaded with **0** warnings; menus are `header`/`footer`/
`header-menu`; admin still loads Redux (27 sections) while normal front-end does not. The old `functions.php`
reproduced the warning as a negative control. HTTP: Theme Options **200** / 999,646 B and Tour Types **200** /
529,337 B, both clean; home **200** / 182,184 B, hotel **33535** **200** / 97,834 B, tour **33537** **200** /
101,914 B. Each front-end page is exactly **851 B** smaller than the 19.11 baseline because the visible
`_load_textdomain_just_in_time` notice is gone. `php -l` clean on 8.3.14 and 8.4.0. Saved option/transients and
all fixtures were restored/unchanged. New hashes: `functions.php` `330C28EE...B3C1`, `taxonomy-meta.php`
`DB71DAAF...25E8`; backup `C:\Users\mohan\AppData\Local\Temp\opencode\ct_textdomain_fix_20261114`. Remaining:
Arabic map strings in `languages/ar.po`, and the admin query scoping (now phase 6 below).

**TDX-1 delivered (2026-11-15):** `ReduxFramework_extension_customizer` now declares `private $controls = array();`
instead of creating the property dynamically at line **561** and reading it at line **625**. The baseline
authenticated `wp-admin/customize.php` returned **200** / 2,159,898 bytes with the deprecation in the HTML and log;
after the fix the same request returned **200** / 2,159,609 bytes (**289** B smaller) with no `dynamic property` or
`extension_customizer` log lines, and the Customizer controls still render. `php -l` clean on 8.3.14 and 8.4.0;
the diff is exactly one inserted line (811 -> 812); file hash `165C7A08...8B30` -> `526165AF...CA1B`. Option/
transients and all fixtures were restored/unchanged. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_tdx1_controls_20261115`. Remaining after TDX-1: Arabic map strings
in `languages/ar.po` (the admin query scoping is now phase 6 below).

**RDX-4 phase 6 delivered (2026-11-16):** `config.php` now builds `$options_pages` and the two currency option
lists only when `ct_options_fields_needed()` is true (`admin.php?page=theme_options`, `customize.php`, or
Customizer ajax), instead of on every admin/admin-ajax include. The page selectors keep the `Select a page:`
placeholder and the full 34-option list (page **809** included); `def_currency` still reads the currency table.
Temporary query-audit A/B: dashboard **116 -> 115**, order **1403** **101 -> 100**, new hotel form
**122 -> 121**, Theme Options **93 -> 93**, Customizer **119 -> 119**; the three scoped screens lose the page
query and the `ct_currencies` `SELECT *` and gain one core `get_post(809)` privacy-page lookup, for a net
**1 query** saved per request. All five screens returned **200** with identical sizes and normalised HTML; final
clean Theme Options **200** / 999,646 B, `page=currencies` **200** / 345,930 B. `php -l` clean on 8.3.14 and
8.4.0; file 81,330 -> **82,754** bytes, 1893 -> 1934 lines; hash `71833FC4...1AFD` -> `D04A89FF...FF38`.
Option/transients/fixtures unchanged and restored; test auto-drafts **33547-33550** deleted. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_admin_scope_20261115`.

**Owner sign-off (2026-11-16):** the owner approved all implemented work ("اعتمد ماهو منفذ"): RDX-1, RDX-2,
RDX-3, CB-5, RDX-4 phases 1-6, TD-1 and TDX-1. This is test-copy approval only; production rollout and the other
approval-gated items stay out of scope.

**TDX-2 delivered (2026-11-16):** the three `map_api_key` Arabic strings are now translated on the live site.
WordPress **7.1** makes `load_theme_textdomain()` a fallback registration only, and
`WP_Textdomain_Registry::get_path_from_lang_dir()` prefers `wp-content/languages/themes/citytours-ar.mo` over the
theme `languages/ar.mo`; the strings already existed in the language-pack PO with an empty `msgstr`, so the
theme-only edit had no visible effect. With owner approval the same three entries were filled in the language
pack: theme `ar.po`/`ar.mo` **27 -> 30** entries (200,600 -> 200,878 B; 2,065 -> 2,445 B) and language-pack
`citytours-ar.po`/`.mo` **536 -> 539** entries (222,111 -> 222,389 B; 45,348 -> 43,000 B; the MO shrank because
the re-export dropped the old file's padding - all 536 entries and headers verified identical, 5 plural entries
kept). CLI `__()` returns Arabic for all three strings; an authenticated Theme Options GET returned **200** /
999,737 B with `مفتاح Google Maps API`, `أدخل مفتاح API لعرض خرائط Google` and the Arabic description, and the
English label is absent. Saved option **36,558** B / `037871F3...6118D` / 158 keys, transients **63** B /
`D0BC7B0B...A69AA6`, fixtures and rewrite signature unchanged; the QA session and the stray
`fix_ex_rate`/`visa_permalink` writes were restored. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_map_i18n_20261116`. A language-pack update can overwrite the
three strings again; the theme PO keeps them as fallback.

**CSS-1 delivered (2026-11-16):** the last RDX-4 open item is closed. The owner reviewed the 871-byte payload
under the malformed key `custom_css[citytours` and explicitly approved migration ("نعم — رحّلها إلى custom_css").
The rules are site-specific (mobile footer stacking, two-column `.blog1` grid, Elementor loading overlay,
Elementor page **28742** column ordering), so `custom_css` was set to the payload and the malformed key removed;
the two admin-GET strays were removed in the same step. Data only - no file changed. Saved option
**36,523** B / `2AEAA3B8...1A027` / **157** keys; `custom_css` **871** B / `8DF70C43...10533`; transients
**63** B / `D0BC7B0B...A69AA6`. Front page **200** emits the payload in `ct_style_main-inline-css`; an
authenticated Theme Options GET **200** / 1,001,423 B shows `name="citytours[custom_css]"` with the exact value
and no malformed key. Fixtures, rewrite signature, `mu-plugins` and the QA session unchanged. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_custom_css_20261116`. Remaining RDX-4 items: none (the importer
seed PayPal scrub is a separate security task).

**PHP 8.4 HTTP validation (2026-11-17, APPLIED / REVIEW PENDING):** with the Apache/PHP switch still unavailable,
PHP **8.4.0** HTTP was exercised with PHP's built-in server (`127.0.0.1:8090`, `Host: localhost`,
`display_errors=1`, `E_ALL`, `opcache.enable=0`, test-only router adding `X-CT-PHP-Version`). Seven targets
returned the expected status (`wp-login.php` 302 to `/wordpress/login/`) and reported `php=8.4.0`; home, login and
`blog2` were clean. The single `Warning: Undefined array key 0` at `class-wp-query.php:3884` on hotel **33535** and
tour **33537** was traced to `WP::register_globals()`, which binds `$GLOBALS['posts']` as a reference to
`$wp_query->posts`: both single templates assigned the related-post result to `$posts`, replacing the main query's
posts array. Renamed the variable to `$related_posts` in `single-hotel.php` / `single-tour.php` (template only);
hotel **98,426** B and tour **102,506** B now carry **0** diagnostics, the loop probe reports `posts_keys=[0]` and
`last_error=none`, and an Apache **8.3.14** re-check of home/hotel/tour is also warning-free. State and fixtures are
unchanged (option 36,523 B / 157 keys / `2AEAA3B8…1A027`, transients `D0BC7B0B…A69AA6`). Evidence §19.17 / §12.25;
backup and pre/post bodies in `ct_php84_http_20261117`. **Follow-ups (closed 2026-11-17, next paragraph):** the
hidden `capital_P_dangit()` null-subject deprecation at four `the_content`/`the_excerpt` call sites and the nested
`_hotel_related`/`_tour_related` `post__in` shape that kept the related sections empty. The `cli-server` run does
not replace an Apache/mod_php run; the switch, OPcache tuning and the other approval-gated items remain out of
scope.

**Related-meta normalisation + `the_content` probe correction (2026-11-17, APPLIED / REVIEW PENDING):** the two
§19.17 follow-ups are closed. (1) The "hidden" PHP 8.4 `capital_P_dangit()` deprecation was a **harness artifact**:
`router84.php` probed `the_content` as a zero-return action, and `WP_Hook` passes `null` when `accepted_args` is 0.
`add_filter()` with `accepted_args >= 1` returns the value and yields **0** deprecations; a DB probe shows no
`NULL` `post_content`/`post_excerpt`, so no theme guard was added. (2) `ct_normalize_related_ids()` (in
`inc/functions/functions.php`, ~977) flattens the multi-row **or** serialised `_hotel_related`/`_tour_related` meta,
and both single templates now skip the related query when the list is empty (`single-hotel.php:26/292`,
`single-tour.php:48/350`). This removes the `ID IN (0)` query without changing output: Apache 8.3.14 hotel **186**
(130,528 B) and tour **595** (127,180 B) keep **4** related cards and are byte-identical to the pre-change capture;
PHP 8.4.0 `/__ct_render` reports 0 warnings/deprecations (`last_error=none`) with hotel 98,426 / tour 102,506 / home
182,913 B; fixtures stay at 0 related cards; option **36,523** B / **157** keys / `2AEAA3B8…1A027` and transients
`D0BC7B0B…A69AA6` are unchanged. Evidence `ct_related_fix_20261117` / `ct_null_content_20261117`; details
`verification.md` §19.18, `qa-checklist.md` §12.26. Remaining approval-gated items (Apache/PHP switch, OPcache
tuning, PayPal sandbox, Maps migration, email delivery, production rollout) are still parked.

**Residual fixes — QA-04, map positions and diagnostic `tour_id` query (2026-11-18, APPLIED / REVIEW PENDING):**
the last three residual items are closed. (1) `ct_init_currency()` now sends `Set-Cookie: selected_currency` once
per request via a request-scope `static $cookie_sent`; the PHP 8.4 harness went **4 → 1** headers with unchanged
session values, and real HTTP each sends one header. (2) New `ct_normalize_map_position()` in
`inc/functions/functions.php` normalises `_hotel_loc` / `_tour_loc` for the main, related and centre markers in
both single templates, removing PHP 8 `Uninitialized string offset 0/1` warnings for empty metadata without
changing valid coordinates; hotel **33024** renders 200 / 110,095 B with 0 warnings under 8.4, and Apache 8.3
hotel **186** / tour **595** keep 4 related cards and identical markup after date/nonce normalisation. (3) The
`tour_id` query in the old log came from the temporary probe `ct_inspect_content.php`, not theme/plugin code; it
now joins `ct_tour_schedules` on `schedule_id` (0 DB errors), and a read-only index check found every declared
lookup index present, so the old `dbDelta duplicate key` lines are historical noise - no schema change. `php -l`
clean on 8.3.14/8.4.0; option **36,523** B / **157** keys / `2AEAA3B8…1A027`, transients 63 B /
`D0BC7B0B…A69AA6`, `custom_css` 871 B, fixtures/rewrite unchanged; `redux_loaded=no`, port 8090 released.
Evidence `ct_residual_fix_20261118`; details `verification.md` §19.19, `qa-checklist.md` §12.27. No production
rollout; approval-gated and out-of-scope items remain parked.


---

## 8. Out of scope (separate projects)

- Upgrading Redux, Meta Box, Visual Composer, Revolution/LayerSlider, TGM, tax-meta-class. (The local
  ReduxCore **compatibility** pass in §7b is not an upgrade; the bundled `ct-booking.zip` sync is CB-5.)
- Upstream `ct-booking` releases without re-audit (the local hardening fork is §7).
- Redesign / Elementor / Gutenberg migration.
- Server, PHP version, MySQL, TLS, WAF, backups.
- Full WooCommerce enablement + HPOS migration.
- Rewriting the booking engine architecture.
- Vendor upgrades (Redux, Meta Box, WPBakery, Revolution/LayerSlider, TGM, tax-meta-class, importer).
- Creating production content. The demo content in `verification.md §2` is test-only and will be removed on request.

---

## 9. Approval protocol

Reply with one of:
1. `approve plan` — accept, then I ask before each task.
2. `approve plan, start P0-0` — accept + start baseline.
3. `change: <edits>` — revise first.
4. `hold`.

Additionally, please answer these 4 items:

| # | Question | Blocks |
|---|---|---|
| Q1 | Pricing consistency: **Option A** (round charge to integer) or **Option B** (decimal charge, truncated display)? | P0-4 |
| Q2 | Credit-card retry path: **keep and secure** (recommended) or **remove**? | P0-3 |
| Q3 | `ct_user_register`: **delete** (function + commented hook) or **leave as-is**? | P3-1 |
| Q4 | Schema: allow **MyISAM→InnoDB + utf8mb4** conversion on the production copy (with backup/window)? | P2-2 — **answered yes; implemented and verified locally (2026-10-29)** |

Note on Q3: it is **not** a disabled feature. The function exists at `inc/functions/template-functions.php:1706`, but its registration `add_action('user_register', 'ct_user_register')` is **commented out** at `functions.php:92`, so it never executes and the custom password-write logic is dead code.

