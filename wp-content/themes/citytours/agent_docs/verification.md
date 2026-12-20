# CityTours — Verification Log (dev/staging)

> Environment: `http://localhost/wordpress`, theme `citytours` active, `ct-booking` 1.2.1 active,
> WordPress 7.1, PHP CLI **8.3.14 and 8.4.0**; Apache runs **8.3.14** (`mod_fcgid`) and PHP **8.4.0** HTTP was
> exercised through its built-in server (§19.17), MySQL 9.x, `WP_DEBUG=false`.
> This file is cumulative: the P0-0/P0-1 note below is historical, and later PHP changes are recorded in
> `changelog.md` and the later sections. DB rows were created only as demo content (P0-12) and booking test orders.

---

## 1. Baseline artifacts (P0-0)

| Artifact | Location |
|---|---|
| Full theme backup (62 MB) | `C:\Users\mohan\AppData\Local\Temp\opencode\ct_backup_20261023_044856` |
| Schema snapshot (structure + row counts) | `agent_docs/schema_baseline.sql` |
| Demo seeder (not web-exposed) | `C:\Users\mohan\AppData\Local\Temp\opencode\ct_seed_demo.php` |
| Booking integration probe | `C:\Users\mohan\AppData\Local\Temp\opencode\ct_booking_probe.php` |
| P0-1 injection probe | `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p01_probe.php` |
| P0-1 pricing/popular probes | `ct_p01_price.php`, `ct_p01_normal.php`, `ct_p01_popular.php` |
| Function/schema probe | `C:\Users\mohan\AppData\Local\Temp\opencode\ct_probe2.php`, `ct_probe3.php` |

Backup restore drill: copy the folder back over `wp-content/themes/citytours` (vendor included).

---

## 2. Demo content created (P0-12) — idempotent, safe to delete

| Object | ID | Details |
|---|---|---|
| District terms | 13 → 14 → 15 | مصر → القاهرة → مدينة نصر (country → state → city) |
| `tour_type` | 16 | ثقافية / `cultural` |
| `hotel_facility` | 17, 18 | wifi, pool |
| `tour_facility` | 19 | guide |
| Hotel | **181** | `demo-hotel-cairo`, 4★, address, `_hotel_price` 500, min stay 1, deposit 100, pay online 0 |
| Room types | **182, 183** | double (2 adults / 1 kid, 500/night), family (4 adults / 2 kids, 800/night) |
| Vacancies | 2 rows | yesterday → +120 days, 5 rooms each |
| Tour | **184** | `demo-tour-cairo`, 300/person, max 10, repeated, start 2020-01-01, end 2030-12-31 |
| Tour schedule | 1 + 7 meta rows | 09:00–18:00, open all days |
| Pages | 185–191 | hotel cart/checkout/confirmation, tour cart/checkout/confirmation, wishlist |
| Theme options | `citytours` | the 7 page IDs above |

No `wp_ct_order`, `wp_ct_hotel_bookings`, or `wp_ct_tour_bookings` rows existed before the tests and none were created (inserts fail — see §4).

**Cleanup (when approved):** delete posts 181–191, terms 13–19, their meta/term relationships, the two vacancy rows, the tour schedule + meta rows, and remove the 7 keys from the `citytours` option.

---

## 3. What works

| Test | Result |
|---|---|
| HTTP `/`, `/hotel/`, `/login/`, `/contact-us/` | 200, no fatal |
| Single hotel page render | 200; room names listed |
| Tour search (`ct_tour_get_search_result`) | count = 1 after setting `_tour_start_date`/`_tour_end_date` and **removing** `_tour_available_days` (see note) |
| `ct_tour_calc_tour_price` | 600 for 2 adults × 300 |
| `ct_tour_check_availability` | true |
| `ct_hotel_get_available_rooms` | `[182 => 5, 183 => 5]` |

**Note:** `_tour_available_days` must be **absent/blank** to mean “all days”. The search SQL compares `meta_value` to a single day number, so a serialized multi-select array never matches. This is a code/UI inconsistency to fix in P2.

---

## 4. Verified failures (pre-P0-11 baseline — now resolved)

| # | Test | Observed | Root cause |
|---|---|---|---|
| F1 | Hotel price AJAX `ct_hotel_calc_price_per_room_ajax` | `{"price":"Sorry, The room you are booking now is just taken…"}` | `Unknown column 'price_per_child2'` (also `promotion`, `active`) in `wp_ct_hotel_vacancies` |
| F2 | Hotel archive / `ct_hotel_get_search_result` | 0 hotels, `Unknown column 't1.hotel_id'` after temp-table creation failed | same missing `vacancies.active` |
| F3 | Hotel booking submit (real handler, valid nonce, session cart) | `{"success":0,"result":"Sorry, An error occurred…"}`; `wp_ct_order` still 0 rows | `Unknown column 'payment_method' in 'field list'` |
| F4 | Tour booking submit (real handler, valid nonce, session cart) | same as F3; `wp_ct_order` 0 rows | same `payment_method`; after fixing, `wp_ct_tour_bookings.details` would fail next |
| F5 | District/state dropdowns `get_districts_byparent`, `filterByCountryId` | `{"success":0}` | `Unknown column 't.term_order'` — WP core `wp_terms` has only `term_id, name, slug, term_group` |
| F6 | Airport search `ct_airports_search` | `null` | table `wp_airports` does not exist |
| F7 | Hotel page price display | shows “just taken” instead of price | consequence of F1 |

**All of F1–F7 were fixed by P0-11** (schema extended + code fixes). Current results are in §5.

### Schema vs code diff (single source of truth)

| Table | Columns the code uses | Before P0-11 | After P0-11 |
|---|---|---|---|
| `wp_ct_hotel_vacancies` | `price_per_child2`, `active`, `promotion` | ❌ | ✅ (and `price_per_child` corrected to `text`) |
| `wp_ct_order` | `payment_method`, `location`, `location_desc`, `paid`, `operator_id` | ❌ | ✅ |
| `wp_ct_tour_bookings` | `details` | ❌ | ✅ |
| `wp_terms` (core) | `term_order` | ❌ (never exists in core) | ✅ code now uses `t.name` |
| `wp_airports` | whole table | ❌ | ✅ created (empty until data imported) |

**Interpretation:** the theme code (v2.5.4) was newer than both `db.php` and the installed schema. The installer never added the newer columns, so every search, price calculation and booking insert failed. P0-11 added them and bumped `CT_DB_VERSION` to 1.2; the `init` hook runs `dbDelta` once on already-active installs, then no-ops. Production parity must be checked with the same query set.

---

## 5. Post-P0-11 test results (2026-10-23)

**Environment:** PHP 8.3.14 and 8.4.0 CLI, WP 7.1, demo content from §2. Migration applied via the theme's own `init` hook; `ct_db_version = 1.2`.

**Schema (verified with `SHOW COLUMNS`)**
- `wp_ct_hotel_vacancies`: `price_per_child` = `text`, `price_per_child2` = `text`, `active` = `tinyint(1) default 1`, `promotion` = `tinyint(1) default 0`.
- `wp_ct_order`: `payment_method`, `location`, `location_desc`, `paid`, `operator_id` present.
- `wp_ct_tour_bookings`: `details` present.
- `wp_airports`: created.

**Runtime**
| Test | Result |
|---|---|
| `ct_hotel_get_available_rooms(181, …)` | `[182 => 5, 183 => 5]` |
| `ct_hotel_calc_price_per_room` | **1000** for 2 nights (500/night) |
| `ct_hotel_calc_room_price` | `total_price = 1000` |
| `ct_hotel_get_search_result` | `count = 1`, no DB error |
| `get_districts_byparent(13)` | returns القاهرة (term 14) |
| `filterByCountryId` | `success:0` only because demo state term is taxonomy `district`, not `state` (data, not code) — SQL no longer errors |
| `ct_airports_search` | `[]`, no DB error (table empty) |
| Hotel booking submit (real handler) | `success:1`, order 1 + hotel booking 1, total **1000.00** |
| Tour booking submit (real handler) | `success:1`, order 2 + tour booking 1, total **600.00**, `details = {"adults":2,"kids":0}` |
| Saved checkout fields | `payment_method=paypal`, `location=Cairo Intl Airport`, `location_desc=Terminal 3, gate 5` on both orders |
| Admin operator join (`LEFT JOIN wp_users ON operator_id`) | query succeeds (`display_name` null because `operator_id=0`) |
| Lint (8.3 + 8.4) on all 8 touched files | no syntax errors |

**Test rows left in DB for admin QA:** `wp_ct_order` ids 1–2 (P0-11) and 3–4 (P0-1 booking re-test), `wp_ct_hotel_bookings` ids 1–2, `wp_ct_tour_bookings` ids 1–2. Truncate these four tables to clean.

---

## 5b. Post-P0-1 test results (2026-10-23)

**Environment:** PHP 8.3.14 + 8.4.0 CLI, WP 7.1, demo content, real theme handlers. No plugin or vendor edits.

**Lint**
- Every in-scope PHP file (vendor `inc/lib`, `inc/js_composer`, `inc/plugins` excluded) lints clean on **8.3.14** and **8.4.0**.
- The former parse error at `woocommerce/emails/plain/email-order-details.php:59` is gone.

**Injection probe** (`ct_p01_probe.php`; payloads `' OR 1=1 -- `, `1) OR 1=1 -- `, `1 OR 1=1`, `price; DROP TABLE wp_posts`, and the same strings in term/ID/date fields)
| Sink | Result |
|---|---|
| Hotel search keyword / numeric filters / count filters | PASS, no DB error, 0 injected rows |
| Tour search keyword / numeric filters / count filters | PASS, no DB error, 0 injected rows |
| `ct_hotel_ajax_search` (autocomplete) | PASS, `{"success":true,"data":[]}` |
| `get_districts_byparent`, `filterByCountryId`, `get_tour_type_cities`, `get_visa_cities` | PASS, `success:0` (invalid parent) |
| `ct_airports_search` | PASS, `[]` (empty table, no error) |
| `ct_get_reviews`, `CT_Hotel_Order::get_order_id` | PASS, no DB error |

**Normal behaviour after the change**
| Test | Result |
|---|---|
| `ct_hotel_get_search_result` | `count = 1` (hotel 181) |
| `ct_tour_get_search_result` | `count = 1` (tour 184); keyword miss → 0 |
| `ct_hotel_calc_room_price(181, 182, +2d, +4d, 1, 2, 0)` | `total_price = 1000`, no error |
| Same call with injection-shaped IDs / `rooms = 0` | resolves to 1000 (IDs cast, rooms clamped), no error |
| `ct_hotel_calc_price_per_room` / `ct_hotel_average_price` | 1000 / 500.00, no error |
| `ct_hotel_get_special_hotels('popular', …)` with and without district | returns hotel 181, no error |
| `ct_tour_get_special_tours('popular', …)` with and without type | returns tour 184, no error |
| Real hotel checkout (`ct_booking_probe.php`) | `success:1`, order 3 + hotel booking 2 |
| Real tour checkout | `success:1`, order 4 + tour booking 2, `details` saved |

**Notes**
- The temp-table collision is visible only when hotel **and** tour search run in the same PHP/MySQL connection (the CLI probe). Separate AJAX requests are unaffected; still tracked for P2.
- Response payloads/keys are unchanged; only input handling and bound values changed.
- Admin SQL sinks were intentionally left for P0-8.
- `archive-hotel.php` now takes the first element when `country` arrives as an array (previously an array was placed into the district slot).
- HTTP smoke (Apache, no fatals): `/`, `/hotel/`, `/tour/`, demo checkout page `?page_id=185` → all HTTP 200.

---

**Manual browser QA still required**
1. Hotel page → pick dates → book → cart → checkout → confirmation (HTTP session, not CLI).
2. Tour page → same flow.
3. Admin order list + edit/save both orders; vacancies screen save with child-age JSON.
4. Airport autocomplete on the homepage (currently returns no suggestions until data is imported).
5. Re-test on a staging copy with `WP_DEBUG=true` for deprecations.

**Re-run**
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_booking_probe.php` (real handlers; cleans voluntarily via `ct_clean_orders.php`).
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p01_probe.php` (SQLi payloads across all P0-1 sinks).
- `ct_verify_p011b.php` / `ct_verify_p011c.php` (schema/search/rows).
- `ct_check_schema.php` (columns + version).
- Post-migration schema snapshot: `agent_docs/schema_after_p011.sql` (compare with `schema_baseline.sql` to see exactly what P0-11 changed).

---

## 5c. Post-P0-2 test results (2026-10-23)

**Environment:** PHP 8.3.14 + 8.4.0 CLI, WP 7.1, demo content, Apache at `http://localhost/wordpress/`.

**Lint**
- All P0-2 modified PHP files lint clean on **8.3.14** and **8.4.0**.

**Front-end nonce emission (HTTP)**
- `/`, `/hotel/`, `/tour/`, `?page_id=185`, `?p=181`, `?p=184`: HTTP 200, no fatal/parse errors.
- Each page contains `var ct_ajax_nonce = "..."` immediately before the `ajaxSend` inline hook and before `functions.min.js`.

**HTTP `admin-ajax.php` matrix** (anonymous nonce from the page)
| Action | Missing `nonce` | Valid `nonce` |
|---|---|---|
| `get_districts_byparent` | 403 (`-1`) | 200 JSON |
| `ct_hotel_ajax_search` | 403 (`-1`) | 200 JSON |
| `get_more_reviews` | 403 (`-1`) | 200 JSON |
| `ct_hotel_calc_price_per_room_ajax` | 403 (`-1`) | 200, `price = 1000` |
| `ct_get_hotel_list` / `ct_get_tour_list` | (handler check present) | 200 HTML |
| `get_tour_type_cities`, `get_visa_cities`, `airports_search`, `filterByCountryId` | (handler check present) | 200 JSON |
| `add_to_wishlist` | 200 JSON `nonce did not verify` | 200 JSON `Please login` |
| Admin actions (`hotel_*`, `get_review_rating_fields`) | 400 (no `nopriv` handler) | 403 anonymous / normal as admin (probe) |

**Admin probe** (`ct_p02_probe.php`, user 1 vs anonymous, `DOING_AJAX`)
| Handler | Missing nonce | Admin + nonce | Anonymous + nonce |
|---|---|---|---|
| `hotel_order_postid_change` | 403 | 200 JSON room/service lists | 403 (capability) |
| `hotel_get_hotel_room_list` | 403 | 200 room options | 403 (capability) |
| `hotel_get_room_hotel_id` | 403 | not called (handler `exit`s in CLI) | - |
| `get_review_rating_fields` | 403 | 200 rating rows | 403 (capability) |
| `add_sidebar` / `remove_sidebar` | 403 | not called (would write options) | - |

**Admin asset probe** (`ct_p02_admin_probe.php`)
- `ct_admin_hotel_admin_js`, `ct_admin_vacancy_script`, `ct_admin_hotel_script`, `ct_admin_tour_script`: localized `ct_ajax_nonce` = yes, inline `ajaxSend` = yes.

**Notes**
- `ct_product_quickview` could not be exercised end-to-end because WooCommerce is inactive; its nonce/cast guard is present and lint-clean.
- `ct_hotel_update_cart` / `ct_tour_update_cart` / checkout / woo-cart keep their existing specific nonces, so their contracts are unchanged.
- At P0-2 time the CC-retry branch still bypassed nonces; it was hardened in **P0-3** (see §5d).

**Re-run**
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p02_probe.php`
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p02_admin_probe.php`

---

## 5d. Post-P0-3 / P0-4 test results (2026-10-23)

**Environment:** PHP 8.3.14 + 8.4.0 CLI, WP 7.1, demo hotel 181 / rooms 182-183 / tour 184, Apache at `http://localhost/wordpress/`. Payments disabled (`pay_paypal` false; `ct_is_payment_enabled()` false), WooCommerce inactive.

**Lint**
- All 12 P0-4 files lint clean on **8.3.14** and **8.4.0**.
- No parse errors in any touched template.

**P0-3 fake-gateway retry probe** (`ct_p04_retry_probe.php`; temporarily forces payments on and fakes the PayPal HTTP response)
| Case | Result |
|---|---|
| New-order CC declined | `success:0`, top-level `order_id`/`booking_no`/`pin_code`; order pending, unpaid |
| Retry with correct credentials | `success:1`; exactly one gateway call; order marked paid |
| Retry of paid order | rejected (`This order has already been paid.`); **no** second gateway call |
| Wrong PIN | rejected (`Order not found.`) |
| Stored amount used | total/deposit read from DB (3000), posted amounts ignored |

Real PayPal sandbox end-to-end retry remains **manual QA** (payments are disabled on this install).

**P0-4 helper / service probe** (`ct_p04_services_probe.php`; self-creates and deletes temporary services, temporarily sets child-price bands and restores them)
| Case | Expected | Result |
|---|---|---|
| Hotel base (2 rooms x 3 nights x 500) | 3000 | PASS |
| Hotel + service qty 2 @ 50 | 3100 | PASS (DB price used) |
| Tampered service `price`/`total` | ignored | PASS |
| Service qty 0 | skipped -> 3000 | PASS |
| Service qty 1000 / `PHP_INT_MAX` | `WP_Error` | PASS |
| Service belonging to another post | ignored -> 3000 | PASS |
| Two rows, 1 room each, one child age 5 / age 8 | 1800 + 1950 = 3750 | PASS (per-row ages preserved) |
| One row, 2 rooms, two child ages 5/8 | 3660 | PASS (first + second child tiers) |
| Aggregate rooms exceed vacancy | `WP_Error` | PASS |
| Tour base (2 adults @ 300) | 600 | PASS |
| Tour + service qty 2 @ 30 | 660 | PASS |
| Tour service qty 1000 | `WP_Error` | PASS |
| Tour service belonging to another post | ignored -> 600 | PASS |

**P0-4 submit probe** (`ct_p04_submit_probe.php`)
- Hotel tampered session -> order 9 total `3000.00`, line total `3000.00`, rooms 2, adults 4.
- Tour tampered session -> order 10 total `600.00`, line total `600.00`, adults 2.
- Both orders and lines cleaned.

**P0-4 HTTP flow (Apache, real nonces/session)**
- Hotel: forged `price[182]=1` on cart POST; AJAX update returned `total_price=3000`, `total_price_display="3,000.00"`; checkout rendered 3,000; real `ct_hotel_submit_booking` created order 12 with line total 3000 and rooms 2. Cleaned.
- Tour: `/tour-cart/` and `/tour-checkout/` rendered 600; real `ct_tour_submit_booking` created order 13 with order/line total 600 and adults 2. Cleaned.
- Two-row hotel update preserved both rows and produced the correct aggregate total (3000), while checkout/submit aggregated the booking line to rooms 2.
- HTTP smoke: `/`, `/hotel/`, `/tour/`, hotel/tour singles, hotel/tour cart and checkout pages -> 200, no fatal/warning/notice/deprecation text.

**Data cleanup**
- Temporary services deleted; vacancy rooms/child-price JSON restored; test orders 9-13 and their lines deleted.
- Intentional QA rows retained: orders 1-4, hotel booking lines 1-2, tour booking lines 1-2.

**Re-run**
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p04_probe.php`
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p04_services_probe.php`
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p04_submit_probe.php`
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p04_retry_probe.php`

---

## 5e. P0-4 review-fix test results (2026-10-24)

**Scope:** row-key collisions, signed counts/quantities, tour person-map normalization, WooCommerce tour metadata shape, and the hotel room summary.

**Environment:** PHP 8.3.14 + 8.4.0 CLI, WP 7.1, demo hotel 181 / rooms 182-183 / tour 184, Apache at `http://localhost/wordpress/`. Payments disabled; WooCommerce inactive.

**Lint**
- 6 review-fix files clean on **8.3.14** and **8.4.0**: `inc/frontend/hotel/functions.php`, `inc/frontend/tour/functions.php`, `inc/frontend/hotel/ajax.php`, `inc/frontend/tour/ajax.php`, `inc/woocommerce/woocommerce.php`, `templates/hotel/cart.php`.
- The full 12-file P0-4 set remains clean from §5d.

**Helper edge cases** (`ct_p04_review_probe.php`)
| Case | Result |
|---|---|
| Row keys `1` and `"01"` collide | PASS - both rows kept, `rows=2`, total `3000` |
| Negative kids | PASS - `WP_Error` |
| Negative rooms | PASS - `WP_Error` |
| Negative service qty | PASS - skipped (`qty=0`, total `1500`) |
| Kids without ages | PASS - free (`3000`, known residual) |
| Tour adults map | PASS - total `600`, adults `2` |
| Tour negative kids | PASS - `total_kids=0` |
| Tour negative map key | PASS - does not alias key `2`; `total_kids=0` |
| Hotel rows | PASS - nested row array returned |

**AJAX handler** (`ct_p04_review_ajax_probe.php`)
| Case | Result |
|---|---|
| Negative service qty | PASS - `add_service=[]`, total `1500` |
| Negative rooms | PASS - `success:0` validation error |
| Negative kids | PASS - `success:0` validation error |
| Row-key collision | PASS - 2 rows preserved, total `3000` |

**WooCommerce tour shape** (`ct_p04_woo_shape_probe.php`)
| Case | Result |
|---|---|
| New product metadata | PASS - scalar `adults=2`, `kids=1`, total `600` |
| Legacy map metadata | PASS - normalized to `adults=2`, `kids=1` |
| Bridge read path | PASS - scalar and legacy shapes produce the same totals |

**Regression**
- `ct_p04_probe.php`, `ct_p04_services_probe.php`, `ct_p04_submit_probe.php`, `ct_p04_retry_probe.php`: all prior PASS cases unchanged.
- Submit/retry probes created and cleaned temporary orders 17-19.
- HTTP smoke: home, hotel/tour single, hotel/tour cart, hotel/tour checkout -> **200**, no fatal/warning/notice/deprecation text.
- DB after probes: orders `4`, hotel booking lines `2`, tour booking lines `2`, add-on services `0`, `max_order=4` (intentional QA rows only).

**Re-run**
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p04_review_probe.php`
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p04_review_ajax_probe.php`
- `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p04_woo_shape_probe.php`
- The four probes listed in §5d.
- 8.4 lint: `C:\wamp64\bin\php\php8.4.0\php.exe -c C:\Users\mohan\AppData\Local\Temp\opencode\php84-no-xdebug.ini -l <file>` (the installed 8.4 ini has a broken xdebug entry).

---

## 5f. Admin order page access hotfix (2026-10-24)

**Problem:** the hotel/tour order panels required `ct_hotel_order` / `ct_tour_order`; neither capability exists or is assigned, so administrators saw no Orders menu and direct URLs were denied.

**Change:** the 6 capability checks in each order panel now use `manage_options`. No role/capability/database change was made.

**Verification**
- `php -l` clean on 8.3.14 and 8.4.0 for both files.
- Runtime menu probe as administrator (user 1):
  - `edit.php?post_type=hotel` -> `orders`, capability `manage_options`.
  - `edit.php?post_type=tour` -> `tour_orders`, capability `manage_options`.
- No `ct_hotel_order` / `ct_tour_order` strings remain in the two files.
- `administrator` has `manage_options` at runtime.
- Access is now limited to administrators; editors/operators remain denied.

**Re-run:** load the two admin URLs as an administrator and confirm the order list renders.

---

## 6. Open items

- Apache's loaded PHP module is still not separately confirmed (`phpinfo.php` is absent); CLI PHP 8.3.14 and 8.4.0 are the tested runtimes. Check the WAMP tray/Apache config before production.
- `WP_DEBUG` is off → PHP 8 deprecations not observable. Requires a staging copy with `WP_DEBUG=true` (P0-0/P1-6).
- `wp_airports` is now created by `db.php`, but **empty**. Airport autocomplete returns no suggestions until data is imported (separate data task, not code).
- Hotel and tour search use the same temp-table name (`ct_get_temp_table_name()` = `Search` + session id) inside one MySQL connection. Two searches in the same request (not two AJAX requests) would reuse the first table's columns. Track for P2.
- ~~`ct_hotel_submit_booking` still contains `'paid' => 0` inside the `$post_fields` list~~ — removed in **P0-4**; it was already dropped by the schema allow-list.
- ~~Tour orders store `date_to = 0000-00-00` (schema default)~~ — **P2-2 closed this**: booking date columns are now `date DEFAULT NULL`, and `wp_ct_tour_bookings.date_to` defaults to `9999-12-31` instead of a zero date.
- ~~Admin SQL sinks (`inc/admin/**`) are still unparameterised by design~~ — **P0-8 completed the admin hardening**: request-driven SQL uses `prepare()`/typed values, list-table sort/filter inputs are whitelisted, and destructive actions verify nonces + `manage_options`. The P3-5 scan found no SQL sink fed directly by a superglobal.
- Test row ids 1–4 (orders), hotel booking lines 1–2 and tour booking lines 1–2 are intentionally left for admin QA; truncate before production or when done.
- `inc/admin/importer/importer.php` AJAX actions (`ct_import_options`, `ct_reset_menus`, `ct_reset_widgets`, `ct_import_dummy`, `ct_import_widgets`) still have no nonce/capability check. This is the WP-importer bundle, excluded from edits by scope; flag for the vendor/upgrade track.
- **P0-3 (code-complete):** retry branch requires `checkout` nonce + `booking_no`+`pin_code`, validates order state/type/deposit, and was verified with a fake gateway. **Manual PayPal sandbox retry** still required when payments are enabled.
  - **Latent UI wiring gap:** checkout templates post `payment_method=visa_card` with `card_number`/`expire_month`/`ccv`, while the hardened branch tests `payment_info=cc` and reads `billing_credircard`/`billing_expdatemonth`/`billing_ccvnumber`. No `payment_info` field is emitted, so the retry path is unreachable from the rendered form. Payments are disabled; map the fields (or emit the expected hidden fields) before enabling payments.
- **P0-4 (done, reviewed 2026-10-24):** client amounts/service prices are ignored; totals are recomputed/rounded server-side. Review probes cover row-key collisions, negative counts/quantities, tour person-map aliasing, and WooCommerce tour metadata (see §5e). Residual product-rule note: a crafted hotel cart that sets `kids` without supplying an age is still priced as free children (legacy rule); the normal UI supplies an age per child. Consider requiring one age per child in a later UX/validation pass.
- `ct_tour_check_availability()` counts only adults toward `_tour_max_people`; kids are ignored (legacy behaviour). Confirm the product rule before changing it.
- `inc/frontend/hotel/functions.php:241` checks `empty($max_adults)` before zeroing `$max_kids`; the condition should test `$max_kids`. Pre-existing minor, not a P0-4 blocker.
- P0-4 demo vacancy 182 has empty child-price JSON, so child-age pricing in the demo shows no child charge until real age bands are entered. Helper behaviour was verified with temporary bands and restored.
- `templates/cart.php` and `inc/frontend/hotel/cart.php` are unused duplicates; they were updated for consistency only and still have no include path.
- `add_to_wishlist` intentionally keeps a `nopriv` registration so guests receive the JSON login prompt; the handler still requires `ct_ajax` + login. Revisit if guest wishlist buttons are removed.
- ~~Direct `assets/*.php` endpoints (`contact.php`, `newsletter.php`, `review_*.php`) remain nonce-less until **P0-5**~~ — **P0-5 is complete**: the endpoints bootstrap WordPress through `wp-load.php`, reject GET (405), verify their own nonce, apply honeypot + rate limit and send through `wp_mail()`. P3-5 re-probed GET **405** and nonce-less POST **rejected**; see §7.3.

### 5g. P0-5 Mail / captcha / review endpoints (2026-10-24)
- Endpoint helpers added; direct endpoints bootstrap WP with nonce/honeypot/rate.
- Mail helpers CRLF/header-safe, validated emails, actual return.
- CAPTCHA array session, no serialize, single-use, hash_equals, random_int, fallback.
- Registration/review/contact/newsletter hardened.
- ct_p05_probe.php PASS on PHP 8.3.14.

### 5h. P0-6 PayPal SSL + hardening (2026-10-24)
- PayPal cURL verify peer/host enabled; errors return WP_Error, no credential leakage, no debug prints.
- Express Checkout hardened against WP_Error/empty ACK, outputs escaped.
- DoDirectPayment uses wp_remote_post with sslverify true, validates inputs, uses maybe_unserialize/serialize (P3-7 later replaced the read with the safe `allowed_classes=false` pattern), whitelists card fields, sanitizes, format amounts/currency.
- Response parsing uses rawurldecode safely.
- Lint clean PHP 8.3.14/8.4.0.

### 5i. P0-7 Update suppression & sql_mode (2026-10-24)
- Removed plugin update suppression for akismet/sliderpro/js_composer.
- Removed global sql_mode override on init.
- Lint clean PHP 8.3.14.

### 5j. P0-8 Admin panels hardening (partial) (2026-10-24)
- Hotel/tour order delete: require manage_options, nonce verified, use prepared statements with absint order_id, no ownership checks for non-admins (admins only), use wp_die.
- Hotel order save: manage_options check, nonce, validate hotel post type, absint IDs, sanitize arrays, prepared inserts/updates, use current_time.
- Tour order delete and other files remain for full P0-8; continue per plan.
- Lint clean PHP 8.3.14.

### 5k. P0-9 Output escaping / XSS (applied 2026-10-25; recorded 2026-10-27)
- Escaped output in 15 templates (`loop-list*`, `template-home`, `template-login`, `home-blog`,
  hotel/tour loop grids, `cart` + hotel/tour carts, `map`, `invoice`, hotel/tour `thankyou`).
- `invoice.php`, `hotel/thankyou.php`, `tour/thankyou.php`: 35 / 35 / 28 `esc_*` calls, 0 bare
  `echo $var`.
- `php -l` clean; HTTP smoke 2026-10-27: home, hotel/tour single, hotel cart, hotel checkout -> 200, no
  warning/notice/deprecation text.
- **Residual addressed in P3-3 (code complete):** `inc/frontend/custom_style.php` now sanitises option CSS against
  whitelists and attaches it with `wp_add_inline_style()`; `custom_style_1.php` was removed in P3-1.
  The real-browser check and P3-3 sign-off remain open.
- Exact per-file checklist was not preserved; list reconstructed from timestamps.

### 5l. P0-10 Direct-file access & bootstrap (applied 2026-10-25)
- `assets/contact.php`, `newsletter.php`, `review_{hotel,restaurant,tour,transfer}.php`: safe
  `wp-load.php` bootstrap (`is_readable` -> 500), `ABSPATH` guard, POST-only (`status_header(405)`).
- `simple-php-captcha.php`: guard allows only the `_CAPTCHA` image route.
- Direct GET verified 2026-10-27: `assets/contact.php` and `assets/newsletter.php` -> HTTP 405.
- No files deleted (P3-1 gate).

### 5m. P0-12 Functional prerequisites (config only, applied 2026-10-23)
- Demo content, page mapping and menus applied; manifest in §2. No theme code change.
- Remaining: P1-8 plugin guard and the staging checklist.

### 6a. P1-1 WooCommerce plain e-mail parse error (applied 2026-10-25)
- `woocommerce/emails/plain/email-order-details.php:59` missing `.` fixed.
- `php -l` clean on 8.3.14 and 8.4.0.
- Residual: `$booking_info` may be `null` (warning on 8.x) - handle with P1-7.

### 6b. P1-2 `get_magic_quotes_gpc()` (applied 2026-10-25 with P0-5)
- 0 matches for `get_magic_quotes` across `*.php`, `inc/**`, `assets/**`, `Ali/**`.
- Input path is `wp_unslash()` + sanitizers.

### 6c. P1-3 `FILTER_SANITIZE_STRING` (applied 2026-10-26)
- 0 matches for `FILTER_SANITIZE_STRING` in the theme.
- Replaced with `sanitize_text_field( wp_unslash() )` / `wp_strip_all_tags()` in `Ali/Helper.php`,
  `inc/admin/currencies-admin-panel.php`, and the hotel/tour order, review, vacancy and 2vacancies panels.
- `php -l` clean (8.3.14 + 8.4.0).

### 6d. P1-4 `unserialize()` (reviewed 2026-10-26; rechecked P3-5, P3-7)
- CAPTCHA uses an array session; at P1-4 time `inc/lib/payment/main.php` used `maybe_unserialize()` for the DB
  `other` column. The original P1-4 review did **not** cover the admin order/review panels or the single
  hotel/tour review blocks.
- **P3-5 correction:** the final scan still found **8 raw `unserialize()` calls**: 6 unrestricted calls in
  `inc/admin/hotel/orders-admin-panel.php:576,822`, `inc/admin/hotel/reviews-admin-panel.php:443`,
  `inc/admin/tour/orders-admin-panel.php:943`, `single-hotel.php:363` and `single-tour.php:398`; the two
  thank-you templates already pass `array('allowed_classes' => false)`. Treat these as serialized-data
  review items before production; see §7.4. **P3-5d fixed the six on 2026-11-05; see §7.10.**
- **P3-7 (2026-11-06):** the remaining `maybe_unserialize()` reads in `reviews-admin-panel.php:661` and
  `inc/lib/payment/main.php:253` were replaced with the safe pattern. Current scan: **10 raw calls**, all with
  `allowed_classes=false`; see §10.

### 6e. P1-5 Undefined variables / logic bugs (2026-10-26, closed 2026-10-27)
- Fixed: `$max_kids` guard (`hotel/functions.php:241`); defensive `$booking_no`/`$pin_code` in hotel and
  tour AJAX retry; `$object_terms` initialisation + `WP_Error` guard in `custom-post-types.php`;
  `ct_get_template()` early return; `ct_authenticate()` returns `$user`.
- Already correct: `$$room_info` (now `$room_info`), `get_visa_cities()` has no `$tour_type`.
- Deferred: `ct_show404()` query replacement -> P2-6.
- Probes (8.3.14): `ct_p15_visa_probe.php` PASS (real / empty / `WP_Error` term sets, 0 notices);
  `ct_p15_template_probe.php` PASS (missing template = 0 bytes, 0 warnings; existing renders;
  `ct_authenticate` returns same `WP_User`).
- `php -l` clean on 4 changed files, 8.3.14 + 8.4.0.

### 6f. P1-6 PHP 8.3 / 8.4 sweep (applied 2026-10-27)
Scope: 186 in-scope theme PHP files (vendor bundles excluded: `inc/lib/redux-framework`,
`inc/lib/meta-box`, `inc/lib/tax-meta-class`, `inc/lib/importer`, `inc/lib/class-tgm-plugin-activation.php`,
`inc/js_composer`, `inc/admin/importer`).

**Lint** - `php -l` on 8.3.14 and 8.4.0: 0 failures on all 186 files, before and after the fixes.

**Static scan** (tokenizer + regex, `ct_p16_scan.php` + `ct_p16_static.ps1`)
- implicit nullable parameters (8.4): 0
- `${var}` string interpolation (8.2): 0 (the 6 `${...}` hits are variable-variables in `shortcodes.php`)
- removed APIs (`each`, `create_function`, `ereg/eregi/split`, `mysql_*`, `utf8_encode/decode`, `strftime`,
  `money_format`, `E_STRICT`, `assert("...")`, 1-arg `parse_str`, `(real)`, `(unset)`, `__autoload`,
  `date_sunrise/sunset`, `strptime`, `fgetss`): 0
- `FILTER_SANITIZE_STRING` / `get_magic_quotes`: 0 (closed in P1-2 / P1-3)
- dynamic-property writes: 12 `WP_List_Table` false positives (core declares `$items` and
  `$_column_headers`); remaining hits are Redux (vendor) and `twitter/` (dead vendor bundle)

**Runtime sweep** (`ct_p16_render2.php` / `ct_p16_admin_render.php`, `WP_DEBUG` forced via
`auto_prepend_file`, output swallowed, every notice/deprecation captured with its file:line)
- Front-end, 12 URLs on 8.3.14 and 8.4.0: `/`, hotel single, tour single, hotel cart, hotel checkout,
  tour cart, tour checkout, wishlist, search, hotel archive, tour archive, 404.
- Admin: hotel + tour order lists, hotel order add/edit, tour order add/edit, vacancy list/add/edit,
  review list/add/edit (rendered through the real callbacks with `WP_List_Table` and `WP_Screen` loaded).
- Before fixes the theme produced 6 distinct issues; after fixes the only messages left are
  **8 Redux Framework dynamic-property deprecations** and the **Redux-triggered
  `_load_textdomain_just_in_time` notice** - all vendor code.

**Fixed (11 issue groups, 16 hunks, 9 files)**
1. `template-functions.php` - `wp_localize_script()` given a string; now `wp_add_inline_script()`
   (`var ct_ajax_nonce = "<nonce>";`).
2. `template-functions.php:530` - `blog_header_content` undefined key -> `!empty()` guard.
3. `templates/wishlist.php:49` - undefined `$post_id` -> `get_queried_object_id()`.
4. hotel + tour order panels - `$order_data['id']` undefined on "add" -> `isset()` fallback.
5. hotel + tour order panels - `$user->id` -> `$user->ID` (WP_User deprecation).
6. tour order panel - `get_tours()` returns `false`; `json_decode(null)`, array-offset-on-false and
   `foreach(null)` -> normalise to `array()`, guarded decode, `adults`/`kids` defaults.
7. vacancy panel - `price_per_child2` missing from display defaults + `json_decode(null)` ->
   key added, both child-price fields decoded only when strings and normalised to arrays.
8. `templates/tour/thankyou.php` - same `get_tours()`/`json_decode(null)` pattern -> guarded.
9. `inc/frontend/hotel/functions.php:332-333` - `json_decode(null)` -> string check + `array()`.
10. `templates/hotel/cart.php:204-205` - `json_decode(null)` + `foreach(null)` -> string check + arrays.
11. `inc/functions/currency.php:46` - undefined key from the dead remote converter -> `is_array()` +
    `isset()` guard.

**HTTP smoke** (Apache, PHP 8.3, no `WP_DEBUG`): `/` 47179 B, hotel single 82858 B, tour single 76761 B,
hotel cart 69174 B, hotel checkout 46207 B, wishlist 47159 B - all HTTP 200, no
`Warning:`/`Notice:`/`Deprecated:`/`Fatal error`, exactly one `var ct_ajax_nonce = "...";` per page.

**Open / deferred**
- Redux Framework deprecations + early-textdomain notice: vendor, needs a vendor update or a config-load
  refactor (out of scope by plan).
- `twitter/` and `inc/admin/hotel/2vacancies-admin-panel.php`: dead code, no edits, candidates for P3-1.
- `template-functions.php:524` still reads the misspelled option key `blog_header_conetent`; the correct
  key is `blog_header_content` (`redux-framework/config.php:692`). Left untouched because the fix changes
  archive header output - needs an explicit go/no-go.
- AJAX booking-submit paths (hotel/tour) were not executed in this sweep (they write orders); their
  deprecation risk was covered statically, and the shared helpers they call were exercised by the pages.

### 6g. P1-7 WooCommerce integration - minimum scope (applied 2026-10-27)

Environment fact: WooCommerce is **not installed** (`wp-content/plugins/woocommerce` absent) and
`enable_woocommerce_integration` is off. Everything below is therefore verified with WC absent; the
"Full" scope (template refresh, HPOS, product-class filter) needs a WC-enabled test site.

**Guard audit** (static)
- `functions.php:36` loads `inc/woocommerce/woocommerce.php` unconditionally, but every `woocommerce_*`
  hook registration is inside `if ( class_exists( 'WooCommerce' ) )` (line 30).
- `ct_is_woocommerce_integration_enabled()` (`enable_woocommerce_integration` **and** `class_exists`) gates
  14 call sites in `header.php`, `functions.php`, `currency.php`, `widget.php`, `cart.php`,
  `templates/{hotel,tour,cart}.php`, `hotel/ajax.php:263`, `tour/ajax.php:220`.
- `class WC_Product_Hotel` / `WC_Product_Tour` are declared inside a function body, so nothing is declared
  at file load; no `extends WC_Product` fatal without WC.
- `wc_get_page_id()` (`template-functions.php:1459,1564`) sits in `product` / `is_tax('product_cat')`
  breadcrumb branches - unreachable unless WC registered the CPT/taxonomy.
- Defect found: `ct_add_hotel_to_woo_cart` / `ct_add_tour_to_woo_cart` were registered unconditionally in
  `inc/frontend/{hotel,tour}/main.php` and reached `WC()` unguarded.

**Proof of the defect and of the fix**
```
function_exists(WC)=no            class_exists(WooCommerce)=no
ct_is_woocommerce_integration_enabled()=false
WC()->cart->get_cart()  ->  Error: Call to undefined function WC()
```
Before the fix the same request (valid nonce, WC absent) reached that line and returned HTTP 500.
After the fix, over real HTTP with freshly minted nonces:

| Request | Result |
|---------|--------|
| `POST /wordpress/wp-admin/admin-ajax.php` `action=ct_add_hotel_to_woo_cart`, `_wpnonce=<hotel_update_cart>`, `hotel_id=181`, dates | HTTP 200 `{"success":0,"message":"WooCommerce integration is not available."}` |
| same with `action=ct_add_tour_to_woo_cart`, `_wpnonce=<tour_update_cart>`, `tour_id=184`, `date` | HTTP 200 `{"success":0,"message":"WooCommerce integration is not available."}` |

**WooCommerce admin/cart code exercised directly** (`ct_p17_wcpanel.php`: creates a temporary `product`
post, calls the theme callbacks, deletes the post)

| Case | Output | New issues (8.3.14 / 8.4.0) |
|------|--------|------------------------------|
| pre-fix pattern `foreach ( $booking_info[0] )` with no meta | - | 2 (`Undefined array key 0`, `foreach() argument must be of type array\|object, null given`) |
| hotel product data panel, no booking meta | 1614 B | 0 / 0 |
| tour product data panel, no booking meta | 2131 B | 0 / 0 |
| hotel panel with 1 room + 1 deleted service (`service_id=999999`) | 3685 B, 1 room row, 1 service row | 0 / 0 |
| `ct_woocommerce_extra_booking_info()`, hotel meta empty / populated | 3 / 6 items | 0 / 0 |

Total probe issues after the fixes: 10 = 8 Redux deprecations + the 2 intentional pre-fix-pattern warnings.
No other theme message on either PHP version.

**Lint**
- Changed files (`inc/woocommerce/woocommerce.php`, `inc/frontend/hotel/ajax.php`,
  `inc/frontend/tour/ajax.php`, `woocommerce/emails/email-order-details.php`,
  `woocommerce/emails/plain/email-order-details.php`): clean on 8.3.14 and 8.4.0.
- Full in-scope suite: 186 files, 0 failures on both versions.

**Front-end regression sweep** (12 URLs, `ct_p16_render2.php`, `WP_DEBUG` forced): identical to the P1-6
baseline - 9 vendor messages only (8 Redux dynamic properties + 1 Redux-triggered textdomain notice),
same body sizes (home 37523 B, hotel single 75173 B, tour single 68843 B, hotel cart 23862 B,
hotel checkout 37495 B, tour cart 23854 B, tour checkout 23886 B, wishlist 38502 B) on 8.3.14 and 8.4.0.

**Open / deferred**
- `plugins_loaded` registration at `inc/woocommerce/woocommerce.php:78` never fires (added from
  `init`/`admin_init`); `WC_Product_Hotel` / `WC_Product_Tour` are dead code and the product types fall back
  to `WC_Product_Simple`. Fixing needs `woocommerce_product_class` + a WC-enabled test site.
- 55 `woocommerce/` template overrides are pinned to WC 3.3.x (e.g. `cart/cart.php` 3.3.0 vs upstream
  11.3.0, `emails/email-order-details.php` 3.3.1 vs 11.2.0) - "outdated template" notices, not fatals.
- HPOS compatibility not declared (needs testing).
- WC e-mail templates cannot be rendered here (no `WC_Order`, no WC mailer); the null-row guard is verified
  by code path + `php -l`, not by sending a mail.
- `new WC_Order()` style deprecation and `$item['product_id']` array access kept: `WC_Order_Item` still
  implements `ArrayAccess` in WC trunk (`includes/class-wc-order-item.php`, verified upstream).


### 6h. WooCommerce activated - demo content + live review (2026-10-27)

**Environment:** WooCommerce **11.2.1** is now installed and active (the "not installed" premise of §6g no
longer holds). HPOS on (`woocommerce_custom_orders_table_enabled=yes`, sync off), `classic-editor` and
`ct-booking` active, theme integration switch still **off**.

**First observed state (before any change)**

| Check | Result |
|-------|--------|
| `/shop/`, `/product/*` for guests | HTTP 200 but the **"coming soon"** block ("أشياء رائعة تلوح في الأفق"); 0 products, 0 prices, 0 add-to-cart buttons |
| Layout suspicion | `woocommerce_coming_soon = yes` - WooCommerce "Launch your store" was never completed |
| Products | 0 |
| Payment gateways | none |
| `cart_show_mini_cart` | missing from `$ct_options` (Redux default not materialised) |

**Changes applied** - see the matching `changelog.md` section for the table. Summary: 3 config/content steps
(launch store, enable COD, create 5 products + 3 categories) and 5 code hunks in 4 files.

**Defects proven live (with WC active) and fixed**

| # | Location | Evidence before fix | After fix |
|---|----------|---------------------|-----------|
| 1 | `header.php:200` | `PHP Warning: Undefined array key "cart_show_mini_cart"` on 9 of 10 swept URLs (only reachable once WC exists) | no warning; count `absint()`-ed; guarded against a null `WC()->cart` |
| 2 | `woocommerce/archive-product.php:37` | `PHP Fatal error: Call to undefined function get_header_content()` → HTTP **500** on `/shop/` and product category archives | 200, 5 products |
| 3 | `woocommerce/single-product.php:25` | same fatal → HTTP **500** on every product page | 200, price + add-to-cart |
| 4 | `woocommerce/archive-product.php:38` | `PHP Warning: Undefined variable $post_id` (10 issues on `/shop/` = 9 vendor + 1 theme) | back to 9 vendor-only issues |
| 5 | `woocommerce/order/order-details.php:15` | `Undefined variable $order_id`, template returned **0 bytes**; thank-you page and order e-mails lost the item table | 1431 B, 0 issues |

**Live storefront checks**

| URL | Status | Body | Notes |
|-----|--------|------|-------|
| `/shop/` | 200 | 60197 B | 5 products / 5 prices / 5 add-to-cart buttons |
| `/product/demo-hotel-cairo/` | 200 | 59164 B | summary, price, add-to-cart present |
| `/product/demo-tour-cairo/` | 200 | 59134 B | - |
| `/product/airport-transfer/` | 200 | 63342 B | 3 related products |
| `/product-category/hotels/` | 200 | 52273 B | 1 product |
| `/product-category/travel-extras/` | 200 | 56504 B | 3 products |
| `/cart/` | 200 | 555243 B | block cart, item present after add-to-cart |
| `/checkout/` | 200 | 555243 B | block checkout, COD offered |
| `/my-account/` | 200 | 52110 B | - |
| `/hotel/demo-hotel-cairo/`, `/tour/demo-tour-cairo/`, `/hotel-cart/`, `/tour-cart/` | 200 | 87458 / 81128 / 73256 / 50743 B | theme booking flow unchanged |

Cart mechanics: `?add-to-cart=209` → `woocommerce_items_in_cart=1`, `woocommerce_cart_hash` set;
`?wc-ajax=get_refreshed_fragments` returns a 2206 B fragment containing the product.

**Custom product type finding (not fixed - needs decision)**

Products 207/208 were first created with `product_type` = `simple_hotel` / `simple_tour` (the theme's types).
Result: published = 5, `wc_get_products()` = **3**, shop listed neither. Cause chain, verified:

```
wp_get_object_terms(207,'product_type')        -> simple_hotel
wc_get_product(207)->get_type()                -> simple        (WC_Product_Simple fallback)
class_exists('WC_Product_Hotel')               -> no            (plugins_loaded hook never fires)
has_action('plugins_loaded','ct_register_...') -> false
WC_Product_Factory::get_product_classname(...,'simple_hotel') -> WC_Product_Simple
wc_get_product_types()                         -> simple,grouped,external,variable
WC_Product_Query::get_default_query_vars()['type'] = array_keys( wc_get_product_types() )   // :31
```

`has_action('woocommerce_simple_hotel_add_to_cart')` is also `false`, so even with a class in place the
single-product add-to-cart form would have no callback. The demo products were therefore re-typed to `simple`
(content-only change) so the current integration-off store is coherent.

**Order / e-mail template probe** (`ct_wc_order_templates.php`, temporary order, deleted afterwards)

| Template | Bytes | New issues |
|----------|-------|------------|
| `checkout/thankyou.php` | 2603 | 0 |
| `order/order-details.php` | 0 → **1431** | 1 → **0** |
| `order/order-details-customer.php` | 433 | 0 |
| `emails/email-order-details.php` | 2826 | 0 |
| `emails/plain/email-order-details.php` | 444 | 0 |
| `WC_Email_Customer_Processing_Order::get_content_html()` | 8666 | 0 |
| `WC_Email_Customer_Processing_Order::get_content_plain()` | 987 | 0 |

**Template drift:** theme templates = 53 PHP files, all with a core counterpart; 10 up to date, **43 older**
than WC 11.2.1. Pages 203/204 are block cart/checkout, so `cart/*` + `checkout/*` overrides are not rendered
there; the exercised loop/single-product/order/e-mail templates produced no warnings.

**Lint:** 370 PHP files, 0 failures, 8.3.14 + 8.4.0 (includes the 4 changed files).

**WP_DEBUG sweep:** `/shop/` + 6 product/category/search URLs and the 10-URL WC sweep → 9 vendor messages
only (8 Redux dynamic properties + 1 textdomain notice), 0 theme messages, identical on 8.3.14 and 8.4.0.

**Not verified**
- Real admin screens (`wp-admin/post.php?post=207`) - no admin login in the harness; the integration-off hook
  state was checked programmatically instead.
- A full checkout submission through the block checkout (would create an order); COD availability and the
  order/e-mail templates were verified separately.
- The integration-on path (booking → WC order → `ct_add_new_booking_order`), blocked on the decision below.

---

### 6i. P1-8 `ct-booking` contract guard (applied 2026-10-28)

**Contract re-checked live** (`ct-booking` 1.2, theme 2.5.4): `hotel`, `room_type`, `tour`, `faq` registered;
`district`, `hotel_facility`, `tour_type`, `tour_facility`, `faq_cat` registered; `tour_district` **not**
registered (commented out in the plugin) and referenced by the theme only in comments; `disable_hotel=0`,
`disable_tour=0`, both permalink options empty (defaults `hotel` / `tour`).

**Changes**
- `inc/functions/functions.php` - `ct_get_available_modules()` removes a module when its post type is not
  registered (checked only after `wp_loaded`, since registration happens at `init` priority 2).
- `inc/functions/functions.php` - new `ct_booking_missing_components()`: returns the missing post types and
  taxonomies for the modules enabled by option, plus `checked` / `complete` flags.
- `inc/admin/main.php` - `ct_admin_notice()` renders a `notice-error` for `manage_options` users when the
  contract is broken, listing the missing components and linking to `plugins.php`.

**CLI probe** (`ct_p18_probe.php`; unregisters types in memory only - no DB change, plugin not deactivated):

| Scenario | `ct_get_available_modules()` | missing post types | missing taxonomies | notice |
|---|---|---|---|---|
| normal | `hotel,tour` | - | - | no contract notice (only the pre-existing "install pages" welcome) |
| plugin missing (all types unregistered) | *(empty)* | `faq, hotel, room_type, tour` | `faq_cat, district, hotel_facility, tour_type, tour_facility` | 955 B, lists all 9 |
| both modules disabled + types unregistered | *(empty)* | `faq` | `faq_cat` | 879 B, lists only `faq, faq_cat` |

**Lint:** `inc/functions/functions.php`, `inc/admin/main.php` - no syntax errors on 8.3.14 and 8.4.0
(8.4 prints only the known xdebug DLL warning).

**Runtime sweep** (14 URLs: `/`, hotel/tour/faq archives, hotel/tour singles, hotel/tour cart + checkout,
search, `?post_type=hotel`, `?post_type=tour`, `/shop/`): **0 issues** on 8.3.14 and 8.4.0 with `E_ALL`.

**HTTP:** home, `/hotel/`, `/tour/`, hotel/tour singles, `/hotel-checkout/`, `/shop/`, `/cart/` = 200;
`/faq/` → `/faqs`, `/hotel-cart/` → `/hotel`, `/tour-cart/` + `/tour-checkout/` → `/`, `/checkout/` → `/cart/`
(expected empty-cart / empty-checkout redirects). One transient Apache 503 during the run; an immediate
re-check returned 200 (server blip, not a theme response).

**E-mail transport (requested check - no sending):** the theme calls only `wp_mail()` -
`ct_endpoint_send_mail()` (`inc/functions/endpoint-helpers.php:114`), `ct_send_mail()`
(`inc/functions/functions.php:853`) and `ct_send_ical_event()` (`inc/functions/functions.php:809`). No
`mail()`, PHPMailer/SMTP bootstrap, `phpmailer_init`, `wp_mail_from` or `wp_mail_content_type` override in
custom code; headers pass through `ct_endpoint_header_name()` / `ct_endpoint_header_value()`. Delivery
itself was not exercised.

**Not verified**
- The admin notice on a real `wp-admin` screen (no admin login in the harness); it was rendered by calling
  `ct_admin_notice()` directly as user 1.
- A real plugin deactivation (the CPTs were unregistered in memory instead of deactivating the plugin).

---

### 6j. P2-1 deprecated APIs / hook misuse (applied 2026-10-28)

**Static audit** (`ct_p21_scan.ps1` / `ct_p21_scan2.ps1`, vendor excluded): `query_posts` ×2,
`clean_url` ×1, `#asyncload` ×1, `add_filter('wp_title')` ×2, `pre_get_document_title` ×1 (empty closure),
direct `$wpdb->posts` reads ×9. Zero hits for `get_bloginfo('url')`, `screen_icon`, `contextual_help`,
`get_currentuserinfo`, `like_escape`, `get_usermeta`, `get_postdata`, `wp_get_sites`,
`register_sidebar_widget`, `get_alloptions`, `wp_specialchars`/`attribute_escape`, `create_function`, PHP
`each()`, `mysql_*`, `ereg*`, `split`, `money_format`, `strftime`, `utf8_encode`/`utf8_decode`. After the
change: `query_posts` 0, `clean_url`/`#asyncload` only in the explanatory comment, `wp_title` filter 0,
`pre_get_document_title` 0, `add_async_forscript` 0 references.

**Dead-code evidence:** `add_theme_support('title-tag')` is declared, no template calls `wp_title()`, and the
live `<title>` is WordPress' default (`MQ WordPress` on `/`, `<title> – MQ WordPress` elsewhere) - so the
`ct_wp_title*` filters never ran. The Redux `map_api_key` is empty, so the `#asyncload` branch never registered
a URL - the live `<script id="ct_script_google_map-js" src="...?ver=4.9.7&ver=7.1.4">` had no `async`.

**Lint:** 186 in-scope PHP files, 0 failures on 8.3.14 and 8.4.0.

**Title / Maps markup before/after:** identical. `/` = `MQ WordPress`; `/hotel/` and `/tour/` =
`<post title> &#8211; MQ WordPress`; no `#asyncload` and no stray `' async defer ` in the HTML.

**Option-path probe** (`ct_p21_async_probe.php`, `$ct_options['map_api_key']` faked, WP 7.1.4):

```
src      = https://maps.googleapis.com/maps/api/js?ver=4.9.7&key=P21_TEST_KEY&sensor=false&callback=initMap
strategy = async
tag      = <script async data-wp-strategy="async" id="ct_script_google_map-js" src="..."></script>
```

**`[blog]` probe** (`ct_p21_blog_probe.php`): `$wp_query` state (is_home, post_count, max_num_pages, post IDs)
is **identical** before and after `[blog style="home"]` and `[blog]`; home style renders the post and its
title; `paginate_links(['total' => 4, 'current' => 2])` returns `page-numbers` markup; the only captured
messages are the 8 known Redux dynamic-property deprecations.

**Room table probe** (`ct_p21_rooms_probe.php`): `ct_hotel_get_available_rooms(181)` → keys `[182,183]`;
`get_posts()` → 2 `WP_Post`; both titles present in `/hotel/demo-hotel-cairo/`; 3 `room_type_id[]` occurrences
(2 room inputs + the JS selector at `single-hotel.php:706`).

**Booking header probe** (HTTP, code points checked): `/sample-page/?hotel_id=181` →
`<h1 class="page-title">حجـز فندق القاهرة التجريبي</h1>`; `/contact-us/?tour_id=184` →
`<h1 class="page-title">حجـز جولة القاهرة الثقافية</h1>`. Both start with `U+062D U+062C U+0640 U+0632`
("حجـز" = Booking), confirming the `get_the_title()` + `wp_kses_post()` path.

**Runtime sweep** (14 URLs, `E_ALL`, 8.3.14 and 8.4.0): identical body sizes and issue counts on both. Per URL:
9 known vendor messages (8 Redux dynamic properties + 1 Redux-triggered textdomain notice). Pre-existing and
untouched by this task:

- `/tour/`: `DEPRECATED str_replace(): Passing null to parameter #3` at `archive-tour.php:325` (1 message).
- `/faq/` (rendered as 404 after the `/faqs` redirect): 4× `Attempt to read property "..."/"ID" on null` at
  `template-functions.php:254, 1414, 1417, 1420` → P2-6 (404/template loader).

The P1-8 entry's "0 issues" counted non-vendor messages only; the vendor count above is the P1-6 baseline.

**HTTP:** 7 URLs 200 (`/`, `/hotel/`, `/tour/`, `/sample-page/?hotel_id=181`,
`/contact-us/?tour_id=184`, hotel single, tour single).

**Not verified:** WordPress < 6.3 behaviour (no `strategy` support → the Maps script would load without
`async`; target is 7.1); the `[blog]` pagination branch with more than one page (the site has 1 published post -
`paginate_links` with explicit `total`/`current` was exercised directly instead).

---

### 6k. Direct-booking review (read-only, 2026-10-28)

**Method:** CLI probe `ct_p22_booking_probe.php` on 8.3.14 + 8.4.0 against the 4 existing `wp_ct_order` rows:
`CT_Hotel_Order($booking_no, $pin_code)` → `get_order_info()` / `get_rooms()` / `get_tours()` /
`get_services()`; mail dry-run with a `pre_wp_mail` filter (returns `true`, captures to/subject/body, nothing
is sent); confirmation rendered through the real `[hotel_booking_confirmation]` / `[tour_booking_confirmation]`
shortcodes with `ct_order_conf_mail_not_sent` detached. Two HTTP fetches used a temporary `mail_sent=1`
(snapshot, then restored to `0`) so the page would not mail; `ct_p22_mailbody_probe.php` captured the hotel
mail bodies. `ct_p22_options_probe.php` read the order/mail options.

**Results**
- Lookup 4/4: orders `2181/1531`, `50411/4898`, `54942/4515`, `14343/7813` resolve to the right id/type and
  line rows (hotel 1 booking line each; tour returns one `get_tours()` row with 9 columns). Wrong pin (`1111`)
  and unknown reference (`999999/9999`) return `false`.
- HTTP: `/hotel-confirmation/?booking_no=2181&pin_code=1531` and
  `/tour-confirmation/?booking_no=50411&pin_code=4898` → 200, contain `class="table confirm"` and
  `Demo Tester` (hotel page also shows the pin); no `Fatal`/`Warning`/`Deprecated` in the body. Wrong pin or
  no params → 302 to `/hotel` (hotel) / `/` (tour). After the test all 4 rows are back to `mail_sent=0`,
  `status=new`, `deposit_paid=1`.
- Mail path: hotel → 2 `wp_mail()` calls (customer + admin), tour → 1 (customer); subjects correct;
  `From`/`Reply-To` = admin address with `localhost` display name (`$_SERVER['SERVER_NAME']`); still
  `wp_mail()` only.
- **Defects found:** hotel mail body has empty `[customer_address1]`, `[customer_address2]`,
  `[customer_city]`, `[customer_zip]` (assignments commented at `hotel/functions.php:475-481` while the names
  stay in `$variables` at 509-516) → **24 undefined-variable + 24 `str_replace(null)` messages per hotel
  booking**; the tour admin copy is addressed only to the empty `inquiry_email`
  (`tour/functions.php:389, 504`) → no admin mail for tours (hotel has a fallback copy to `admin_email`).
- **Input/security findings:** `sanitize_text_field($_POST[...])` without `wp_unslash` (`hotel/ajax.php:224`,
  `tour/ajax.php:182`, retry 413-414 / 355-356); required fields and `is_email()` exist only in the jQuery
  rules; `booking_no = mt_rand(1000,9999) . latest_order_id`, `pin = mt_rand(...)` (`hotel/ajax.php:228-231`,
  `tour/ajax.php:158-160`) on a page that shows customer PII with no throttle; no rate limit/honeypot on
  either public submit handler; `payment_info=cc` is never posted by the checkout form, so the card branch is
  dead (latent unpaid-confirmation path once `ct_is_payment_enabled()` is filtered true);
  `unserialize()` on `other` without `allowed_classes` (both `thankyou.php`, line 54); booking reference
  secrets travel in the URL (`Referer` leakage).
- Reference display: hotel prints the **pin** as the booking number (`hotel/thankyou.php:90`); tour prints
  neither booking number nor pin (`tour/thankyou.php:96-107`).

**Not changed:** review-only. Fix proposal is in `plan.md` P2-1a, awaiting approval.

---

### 6l. P2-1a direct-booking fixes (applied 2026-10-29)

**Method:** `ct_p21a_fix_probe.php` (CLI, 8.3.14) with `wp_die` handlers replaced by an exception so
`ct_hotel_submit_booking()` / `ct_tour_submit_booking()` can run in-process; `pre_wp_mail` intercepts every
mail (nothing is sent); confirmation pages rendered through the real shortcodes with the mail action
detached. `ct_p21a_create_probe.php` runs one full tour booking through the real handler, checks the result,
then deletes the rows it created and restores `AUTO_INCREMENT`. `ct_p21a_card_probe.php` forces
`ct_is_payment_enabled()` on and drives the handler with the visible checkout card field names
(`card_number`/`expire_month`/`expire_year`/`ccv`); the gateway fails fast because no PayPal credentials are
configured, so no network call is made. `ct_p21a_retry_probe.php` creates that pending order, then retries it
with fake credentials while `pre_http_request` captures `wp_remote_post` (no real network call). HTTP checks
with `curl.exe`.

**Results (all pass)**
- Lint: 186 in-scope files, 0 failures on PHP 8.3.14 and 8.4.0.
- `ct_endpoint_rate_limit('probe', 2, 60)` → `true, true, false, false`; `ct_endpoint_honeypot_ok()` →
  `false` with `ct_hp` set, `true` when empty.
- Hotel handler: missing `first_name` → generic validation message; `email=not-an-email` →
  `Please enter a valid email address.`; `ct_hp` set → generic validation message; bad `_wpnonce` →
  nonce message. Tour handler: same for missing field / bad e-mail. No order row inserted by any of these.
- Mail dry-run on all 4 test orders: **2 mails each** (customer + `mohannad88@gmail.com`); every body has
  `Test st` / `Cairo` / `12345` / `EG` and the booking number; 0 theme notices/deprecations (the 48 hotel
  notices from §6k are gone). `inquiry_email` is empty in this install, so the tour fallback path is the one
  exercised.
- Render: hotel paragraph = `تم تاكيد طلب الحجز الخاص بك الآن 2181.` and tour =
  `... 50411.` → booking number, pin no longer used as the reference; no error text.
- Success path: one tour order created via the handler → `success=1`, `order_id=5`,
  `booking_no=2587164` (7 digits), `pin_code=461160` (6 digits, matches `^[1-9][0-9]{5}$`), lookup by the new
  pair works, `status=new`, `deposit_paid=1`, `mail_sent=0`, 1 booking line, `payment_method=bank_transfer`.
  Cleanup verified: orders 4 / max id 4, tour bookings 2 / max id 2, `AUTO_INCREMENT` restored.
- HTTP: `hotel-confirmation` + `tour-confirmation` → 200 with `Referrer-Policy: no-referrer`; wrong pin →
  302 to `/hotel`; no `Warning`/`Notice`/`Fatal` in the body. These two fetches rendered the real
  confirmation pages, so the mail action ran once each (orders `2181`/`50411`, `mail_sent` 0→1, delivery
  ignored); `mail_sent` was restored to `0` afterwards, leaving all 4 test rows exactly as before.
- Hooks: `ct_confirmation_referrer_policy()` exists and is attached to `template_redirect`.
- Card mapping (`ct_p21a_card_probe.php`): brand detection returns the expected brand for Visa
  (`4111…`), MasterCard (`5555…`, 2-series `2223…`), Amex (`3782…`), Discover (`6011…`), and `''` for
  JCB/`1234`; `ct_normalize_card_post()` turns `card_number=4111 1111 1111 1111`, `expire_month=12`,
  `expire_year=30`, `ccv=123` into `billing_credircard=4111111111111111`, `billing_cardtype=Visa`,
  `billing_expdatemonth=12`, `billing_expdateyear=2030`, `billing_ccvnumber=123`; all four validators pass.
  An invalid number is rejected (`Credit card number you entered is invalid.`) with **0 rows** inserted.
  A valid card creates the order with `status=pending`, `deposit_paid=0`, `deposit_price=300.00`, then the
  gateway returns `PayPal API credentials are not configured.` with top-level `order_id`/`booking_no`/
  `pin_code` (the shape the checkout JS stores for the retry branch). Probe rows deleted; counts, max ids and
  `AUTO_INCREMENT` restored.
- Retry branch (`ct_p21a_retry_probe.php`): the order above is retried with only `order_id`/`booking_no`/
  `pin_code` + `card_number=4111 1111 1111 1111`, `expire_month=12`, `expire_year=30`, `ccv=123` (no
  `billing_*` names), fake credentials and `pre_http_request` intercepting `wp_remote_post`. Result
  `success=1`, and the captured sandbox request contains `ACCT=4111111111111111`, `CVV2=123`,
  `EXPDATE=1230`, `CREDITCARDTYPE=Visa`, `AMT=300.00`, `METHOD=DoDirectPayment` — i.e. the retry branch
  normalises the visible field names too. Row afterwards: `status=new`, `deposit_paid=1`,
  `other=a:1:{s:17:"pp_transaction_id";s:11:"PROBE-TXN-1";}`. Cleanup verified (counts/max/AUTO_INCREMENT).

**Not exercised:** a live PayPal DoDirectPayment call (no sandbox credentials in this install and
`pay_paypal` is off); the gateway request itself is unchanged and still needs sandbox QA. Admin-side
`unserialize()` calls in the order/review panels were outside this item and are unchanged.

**Rollback:** no pre-fix snapshot exists (no VCS); reverse the hunks listed in `changelog.md` P2-1a-fix.
Post-fix snapshot for comparison:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p21a_postfix_snapshot_20261029` (10 files).


### 6m. P2-2 schema modernisation (applied 2026-10-29)

**Method:** three rehearsals plus the live run.
1. Pre-change dump: `ct_p22_backup_20261029_021808\wp_ct_tables.sql` (10 `wp_ct_*` tables, structure + data),
   `wp_airports.sql`, `options_before.txt` (`ct_db_version=1.2`, no `ct_db_schema_version`).
2. Upgrade rehearsal: the dump was restored into a throwaway DB (`wordpress_p22_upgrade`) together with a copy
   of `wp_options` reset to `ct_db_version=1.2`; `ct_p22_upgrade_probe.php` ran the real
   `ct_create_extra_tables()` + `ct_run_db_migrations()`, then the DB was dropped.
3. Fresh-install rehearsal: `ct_p22_fresh_probe.php` created a throwaway DB and ran the real
   `ct_create_extra_tables()` with no `wp_options` (so dbDelta always runs), then dropped it.
4. Live migration: the working DB was upgraded in place by the same functions (`ct_p22_migrate_probe.php`,
   `ct_p22_verify.php`, `ct_p22_rerun_migration.php`).
5. Strict-mode handler: `ct_p22_strict_probe.php` sets the MySQL session to
   `STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO` and creates one tour order
   through `ct_tour_submit_booking()`, then deletes it and restores `AUTO_INCREMENT`.
6. Hook routing: `ct_db_schema_version` was set to `0`, a real `/wordpress/` render was run through
   `ct_p16_render2.php`, then the admin callbacks were invoked in-process (`ct_p22_admin_sim.php`).

Final structure snapshot (no data): `agent_docs/schema_after_p22.sql`.

**Before -> after (live DB, all 11 theme tables)**

| Check | Before | After |
|---|---|---|
| Engine | MyISAM (11/11) | InnoDB (11/11) |
| Table/column charset | utf8mb3_general_ci | utf8mb4 / utf8mb4_unicode_520_ci (0 non-utf8mb4 columns) |
| `wp_ct_order` indexes | PRIMARY | booking_lookup, status_created, post_id, post_type + PRIMARY |
| booking tables | PRIMARY | `order_id` + PRIMARY (3 tables) |
| `wp_ct_reviews` | PRIMARY | `post_status (post_id,status)` + PRIMARY |
| `wp_airports.city` | full `city` index | `city(191)` + `code` |
| `reviewer_ip` | varchar(15) | varchar(45) |
| `wp_ct_tour_bookings.tour_date` | `date DEFAULT '0000-00-00'` | `date DEFAULT NULL` |
| `wp_ct_hotel_vacancies.date_from` | `date DEFAULT '0000-00-00'` | `date DEFAULT NULL` |
| Zero dates | 2 (`wp_ct_order.date_to`, tour rows) | 0 |
| Options | `ct_db_version=1.2`, no schema marker | `ct_db_version=2.0`, `ct_db_schema_version=2.0` |

Row counts were preserved: order 4, hotel bookings 2, tour bookings 2, add-service bookings 0, vacancies 2,
tour schedules 1, schedule meta 14, add services 2, reviews 0, currencies 0, airports 0. The 4 test orders keep
their values (`2181/1531`, `50411/4898`, `54942/4515`, `14343/7813`, `status=new`, `deposit_paid=1`,
`mail_sent=0`); the two tour rows now read `date_to=NULL` instead of `0000-00-00`.

**Results (all pass)**
- Upgrade rehearsal: dbDelta + migration `last_error` empty, all 11 tables InnoDB/utf8mb4, 0 non-utf8mb4
  columns, 0 zero dates, all row counts equal before/after, second `ct_run_db_migrations()` call error-free;
  `ct_db_version` 1.2 -> 2.0, `ct_db_schema_version` unset -> 2.0.
- Fresh-install rehearsal: all 11 tables created InnoDB/utf8mb4 with the new dates/indexes, `reviewer_ip`
  varchar(45), `wp_airports.city` prefix `191`.
- Live run: same schema result, data intact, no `$wpdb->last_error`; no `ct_rl_*` options left; migration lock
  cleared.
- Strict-mode handler on 8.3.14 and 8.4.0: `success=1`, order `date_from=2031-03-04`, **`date_to=NULL`**
  (`date_to_is_null=true`), `tour_date=2031-03-04`, `total_price=300.00`, 1 line item, `booking_no`/`pin_code`
  returned; cleanup restored counts/max ids (4/2) and `AUTO_INCREMENT`.
- Post-migration order lookup (`CT_Hotel_Order(booking_no, pin_code)`, `ct_p22_lookup_probe.php`): 4/4 test
  pairs resolve (hotel 1 and 3 with 1 room row each; tour 2 and 4 with 1 line and `date_to=null`); the wrong-pin
  pair returns `false`.
- Hook routing: after the front-end render the marker was still `0`; the admin callback run set it to `2.0`
  with no errors (so no DDL runs on front-end requests).
- IP helper: `127.0.0.1` -> `127.0.0.1`, `::1` -> `::1`, `2001:db8::1` -> `2001:db8::1`,
  `2001:0db8:0000:0000:0000:0000:0000:0001` -> `2001:db8::1`, `999.1.1.1` -> `''`, `''` -> `''`.
- `ct_normalize_db_date()`: `''` -> `null`, `'0000-00-00'` -> `null`, `'2031-03-04'` -> `'2031-03-04'`,
  `'not-a-date'` -> `null`, `null` -> `null`.
- Lint: 186 in-scope files, 0 failures on PHP 8.3.14 and 8.4.0. 14-URL sweep (both versions): identical body
  sizes and the same known issue set as P2-1 (Redux dynamic-property deprecations, `archive-tour.php:325`
  `str_replace(null)`, 4 `null`-property notices on the 404 path, the early textdomain notice).
- Migration gate: the schema marker is written only when the run leaves `$wpdb->last_error` empty; on success the
  10-minute lock is released (rehearsal: `migration_lock_left=false`, second run error-free).

**Not exercised:** production table sizes/timing (the live tables here are tiny; the ALTERs on a large
`wp_ct_order` need the documented maintenance window); a real `wp-admin` login (the admin callback was invoked
in-process); a MySQL server without `utf8mb4_unicode_520_ci` (WordPress would fall back to
`utf8mb4_unicode_ci`; not tested here); a deliberately failing ALTER (the marker/lock failure path is
code-reviewed only); the WooCommerce order date path (integration off, out of production).

**Rollback:** restore `wp_ct_tables.sql` + `wp_airports.sql` from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p22_backup_20261029_021808\`, then set
`ct_db_version=1.2` and delete `ct_db_schema_version` (see `options_before.txt`); reverse the code hunks listed
in `changelog.md` P2-2.


### 6n. P2-3 `$wpdb` consistency + in-scope defects (applied 2026-10-29)

**Method:** read + lint + in-process probes against the real theme code and the live DB. No `wp-admin` login is
available in this harness, so the list tables / actions / save handlers were invoked directly with a temporary
administrator session (`wp_set_current_user(1)`). Every probe creates only throw-away rows and removes them in a
`register_shutdown_function` (the handlers call `exit`/`wp_die`), and the DB row counts were checked afterwards.

Probe files (all in `C:\Users\mohan\AppData\Local\Temp\opencode\`):
- `ct_p23_list_probe.php` - instantiates each `WP_List_Table` subclass and calls `prepare_items()` with
  default, hostile-string and hostile-array request values.
- `ct_p23_bulk_probe.php` - one mode per bulk/row action (the handlers exit).
- `ct_p23_save_probe.php` - admin review/currency/vacancy save actions with valid nonces.
- `ct_p23_render_probe.php` - `action=edit` screens for the three panels.

**Results (all pass)**
- Lint: 186 in-scope files, 0 failures on PHP 8.3.14 and 8.4.0.
- List tables (hotel orders, tour orders, vacancies, reviews, currencies): `prepare_items()` returns 2/2/2/0/0
  rows for the default case, `$wpdb->last_error` empty, and no theme notices. Hostile values
  (`order=asc,(select 1)`, `status=<script>`, `date=2026-10-29' OR 1=1 -- `, `reviewer_ip=1.2.3.4' OR 1=1 -- `,
  and the same fields as arrays) are ignored or safely filtered; row counts stay 2/2/2/0/0. Only the known Redux
  vendor deprecations are emitted.
- Bulk/row actions (each asserted in the DB before cleanup):
  - review `bulk_approve` -> `approved`; `bulk_movetrash` -> `trashed`; `bulk_delete` -> row gone;
  - review `unapprove` (single) -> `pending`; single `delete` -> row gone;
  - wrong row nonce -> `wp_die`, row kept;
  - bulk action with **no nonce** -> `wp_die`, row kept (this was the CSRF hole: the old code skipped the check);
  - currency `bulk_delete` -> row gone;
  - hotel `bulk_mark_new` -> `new`; hotel `bulk_delete` -> row gone;
  - tour `bulk_mark_new` -> `new`; tour `bulk_delete` -> row gone;
  - vacancy `bulk_delete` -> row gone;
  - `ct_db_data_formats()` -> `%s,%d,%f` for string/int/float input.
- Save/render:
  - review insert: rating `4.5` from `[4,4,5,5]`, `status=approved`, `booking_no=12345`,
    `review_rating_detail` round-trips as `array(4.0,4.0,5.0,5.0)`; review update: rating `5.0`, `status=trashed`;
  - currency insert: `exchange_rate=2.25`;
  - vacancy insert: `hotel_id=181`, `room_type_id=182`, `date_from=2031-05-01`, `date_to=2031-05-05`,
    `rooms=2`, `price_per_room=321.0`;
  - all three `action=edit` screens render the temporary row (name/text, code/label, dates/price).
- Search/price/autocomplete probes (`ct_p01_probe.php`, `ct_p01_popular.php`, `ct_p01_dates.php`,
  `ct_p01_normal.php`, `ct_p01_price.php`): all PASS, including the injection cases, with the sanitised temporary
  table name and the removed `esc_sql()` calls.
- Order lookup (`ct_p22_lookup_probe.php`): the 4 real pairs still resolve (`1`,`2`,`3`,`4`), wrong pin still
  `false`.
- `esc_sql(` over the live files (vendor, dead `2vacancies`, `inc/core`, `css/archive-hotel.php`,
  WooCommerce excluded): 0 matches. `$wpdb->prefix .` now only appears in the table constants, the WPML
  `icl_translations` name, and one commented line.
- Admin redirects: every redirect in the touched panels (list bulk actions, row delete/status, save) is
  `wp_safe_redirect()` followed by `exit`; the tour bulk-delete path that used to fall through now redirects like
  the hotel one. Save handlers `wp_unslash()` input before sanitising.
- `SHOW TABLES LIKE` / `SQL_CALC_FOUND_ROWS`: no live use (only `inc/core/*`, never included, and the guarded
  `ct_db_table_exists()` helper).
- 14-URL sweep on 8.3 and 8.4: HTTP 200 and body sizes match the P2-2 baseline
  (`/` 40740, `/hotel/` 63723, `/tour/` 60466, `/faq/` 39894, hotel single 78390, tour single 72060,
  carts/checkouts 25768/40712/25760/25792, search 40740, archives 40740, `/shop/` 50992) with the same known
  issue set. The hotel single page matches the P2-2 baseline (78390); an intermediate P2-3 sweep showed 78488
  because a temporary approved probe review was visible then (it has been removed).
- DB restored: orders 4, hotel bookings 2, tour bookings 2, vacancies 2, add-service bookings 0, reviews 0,
  currencies 0; `ct_db_version=2.0`, `ct_db_schema_version=2.0`.

**Note:** `ct_hotel_vacancy_save_action()` stores `9999-12-31` (the save default) when `date_to` is empty; the
P2-2 changelog note saying "NULL" was wrong and has been corrected.

**New finding (not changed, outside P2-3):** `flight.php:49-57` concatenates raw `$_REQUEST` values into the
Amadeus iframe URL and echoes it without `esc_url()`; a page using the "Flight Page" template would allow
reflected XSS through e.g. `flightType`. No local page uses the template. Tracked in `plan.md` P0-9 residual /
`agent.md` open items; fix needs approval.

**Not exercised:** a real `wp-admin` login (actions were invoked in-process); production data volume on the new
filters; the WooCommerce bridge paths (integration flag off).


### 6o. P2-4 cron correctness (applied 2026-10-29)

**Method:** read + lint + one in-process probe against the live theme and DB. The probe saves and restores the
`cron` option, the `timezone_string`/`gmt_offset` options and the `wp_ct_order` table (renamed away for the
missing-table case), inserts throw-away orders and deletes them at the end, and captures every `UPDATE
wp_ct_order` through the `query` filter. Probe file:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p24_cron_probe.php`.

**Code under test**
- `ct_order_remove_pending_order()` (`inc/admin/main.php`): early return when `ct_db_table_exists(CT_ORDER_TABLE)`
  is false; cutoff `wp_date( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS )`; prepared `UPDATE ... created < %s`.
- `ct_schedule_hourly_cron()` (`inc/functions/functions.php`) hooked on `init` (`inc/functions/main.php`) and on
  `after_switch_theme`.
- `created`/`updated` writes use `current_time('mysql')` in `inc/frontend/main.php`,
  `inc/frontend/hotel/ajax.php`, `inc/frontend/tour/ajax.php`, `inc/woocommerce/woocommerce.php`.

**Results (30/30 assertions pass)**
- Lint: the 7 touched files are clean on PHP 8.3.14 and 8.4.0.
- Scheduling: after `wp_clear_scheduled_hook()`, `ct_schedule_hourly_cron()` creates exactly one event with a
  future timestamp; a second call leaves the timestamp unchanged (`next=1793241206` during the run).
- Dedupe: three events scheduled at +1h/+2h/+3h collapse to one event and the earliest timestamp is kept; a second
  call is a no-op. After two complete 14-URL sweeps the live `cron` option still contains exactly one
  `ct_hourly_cron` occurrence.
- Cleanup predicate (throw-away rows, `location` marker): old pending + unpaid + `deposit_price=10` -> `cancelled`;
  recent pending -> `pending`; old paid pending -> `pending`; old zero-deposit pending -> `pending`; old `new` ->
  `new`. Exactly one prepared `UPDATE` ran, no `%s` left in the SQL, `$wpdb->last_error` empty.
- Timezone: with `timezone_string=Asia/Riyadh` the cutoff became `2026-10-29 04:03:26` while UTC was
  `2026-10-29 01:03:26` (exactly `wp_date('Y-m-d H:i:s', time()-1800)`); the option was restored afterwards.
- Missing table: `RENAME TABLE wp_ct_order TO wp_ct_order_p24bak` -> function returns without issuing any query and
  with no DB error; table renamed back and `ct_db_table_exists()` true.
- Restore: throw-away rows deleted (4 real orders remain, ids 1-4, `status=new`), cron array byte-count equal to
  the saved copy, timezone options back to `''`/`0`, `ct_db_version=2.0`, `ct_db_schema_version=2.0`.
- 14-URL sweeps on 8.3 and 8.4: identical body sizes to P2-3 (40740/63723/60466/39894/78390/72060/25768/40712/
  25760/25792/40740/40740/40740/50992) and the same known issue set (Redux vendor deprecations, the P2-6 404/
  `archive-tour.php:325` notices).

**Side effect:** `AUTO_INCREMENT` on `wp_ct_order` is now 5 (was 13) because the probe inserted/deleted rows and
MySQL 9.1 re-anchored the counter to `max(id)+1`; no row content changed.

**Not exercised:** a real WP-Cron spawn (`wp_cron()` / HTTP loopback) - the action was invoked directly; a real
non-UTC production server (simulated via the option); `jobs` scheduled by other plugins (untouched).


### 6p. P2-5 session bootstrap + currency rates (applied 2026-10-29)

**Method:** source read, lint, two in-process probes, one captcha HTTP probe, one cart/AJAX probe and two 14-URL
sweeps. The main probe writes temporary `wp_ct_currencies` rows (`eur` 0.85, `gbp` 0.0), deletes them and clears
the `ct_currency_rates` transient at the end; the HTTP checks use `wp_remote_get()` against
`http://localhost/wordpress/`. Probe files: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p25_probe.php`,
`ct_p25_missing_table.php` and `ct_p25_captcha_http.php`.

**Code under test**
- `ct_start_session()` (`functions.php`) hooked on `init` priority 1; the old file-scope
  `if (!session_id()) { @ob_start(); @session_start(); }` is removed.
- `functions.php` cookie helpers: `ct_get_url_cookie_path()` (URL path -> trailing-slashed path or `/`),
  `ct_get_site_cookie_path()` (`COOKIEPATH`, else the `home_url()` path) and `ct_get_site_cookie_domain()`
  (`COOKIE_DOMAIN` when set). Nothing hard-codes `/wordpress/`; both the session and `selected_currency` cookies use
  them, so a subdirectory install gets `/wordpress/` and a domain-root install gets `/`.
- `_action_fw_flash_message_backend_prepare()` moved from `plugins_loaded` (never fires for a theme) to `init`
  priority 2 and delegates to `ct_start_session()`.
- `simple-php-captcha.php`: `session_status()` + `headers_sent()` guards, no `@`.
- `inc/functions/currency.php`: `ct_get_currency_exchange_rate()` (filter -> transient -> DB `exchange_rate` ->
  opt-in remote), `ct_currency_fetch_remote_rate()`, `ct_flush_currency_rates_cache()`, a delegating
  `ct_currency_converter()`, validated `ct_init_currency()`/`ct_get_user_currency()`, a table-guarded
  `ct_get_currency_symbol()`, no `@$amount`.
- `inc/admin/currencies-admin-panel.php`: cache flush after delete/update.

**Results (50/50 assertions pass)**
- Session: `session_status()` is `PHP_SESSION_ACTIVE` after `init`; `session_get_cookie_params()` reports
  `path=/wordpress/`, `httponly=true`, `samesite=Lax`, `secure=false`; a real HTTP `GET /wordpress/` returns 200
  and `Set-Cookie: PHPSESSID=...; path=/wordpress/; HttpOnly; SameSite=Lax` (no `Secure` on HTTP).
  `ct_start_session()` is idempotent while a session is active.
- Site-URL cookie path: `ct_get_site_cookie_path()` equals the session cookie's `path` and `COOKIEPATH`
  (`/wordpress/` here); `ct_get_url_cookie_path()` returns `/` for `https://example.com` and
  `https://example.com/`, and `/shop/` for `https://example.com/shop` and `https://example.com/shop/`
  (domain root vs subdirectory). `ct_get_site_cookie_domain()` returns a string (`''` without `COOKIE_DOMAIN`).
- Source assertions: no `@session_start`/`@ob_start` in `functions.php` or `simple-php-captcha.php`, no `@$amount`
  in `currency.php`, `add_action( 'init', 'ct_start_session', 1 )` present, no file-scope session block.
- Currency resolution: `usd->usd` returns the amount unchanged; `usd->eur` with no row returns `1.0` (fallback),
  makes **no** HTTP request and writes no transient; after inserting `eur` `exchange_rate=0.85` the converter
  returns `0.85`, stores `['usd_eur' => 0.85]` in the `ct_currency_rates` transient and converts 200 -> 170;
  a `ct_currency_exchange_rate` filter returning 1.5 wins; with `ct_currency_remote_rates_enabled` true and a
  mocked `pre_http_request`, `usd->gbp` makes exactly one call, returns 0.9 and is cached (second call makes no
  extra request); a `gbp` row with `exchange_rate=0` falls back to `1.0`.
- Validation: `$_GET['selected_currency']='EUR'` stores `eur`, `exchange_rate=0.85`, symbol `€`;
  `'<script>alert(1)</script>'` falls back to `usd`; cookie `"eur'; DROP"` falls back to `usd`; cookie `eur` is
  accepted; a stale/tampered `$_SESSION['user_currency']` is reset to `usd` and the cached rate/symbol are
  discarded; `ct_price(100)` renders `€85.00`; the real `?selected_currency=eur` request returns 200 with
  `selected_currency=eur; expires=...; path=/wordpress/; HttpOnly; SameSite=Lax`.
- Guards: after `session_write_close()` + unflushed output, `headers_sent()` is true and `ct_start_session()`
  returns false without starting a session; with `DOING_CRON` defined it also returns false (WP-Cron never starts
  a session). No theme notice was recorded during the probe.
- Missing table: with `wp_ct_currencies` renamed away (`ct_p25_missing_table.php`, 4/4 assertions),
  `ct_get_currency_symbol('eur')` returns `false`, `ct_currency_converter(1,'usd','eur')` returns `1.0` and
  `$wpdb->last_error` stays empty; the table was renamed back.
- Captcha direct request (`ct_p25_captcha_http.php`, 7/7 assertions): `ct_captcha_create()` stores the config in the
  `init`-started session; a separate HTTP GET of `simple-php-captcha.php?_CAPTCHA=1...` with that `PHPSESSID`
  returns 200, `Content-Type: image/png`, a valid PNG signature (2164 bytes) and no warning/output corruption -
  the `/wordpress/` cookie path is still sent to the theme directory.
- Cart regression: the P0-4 probe still passes end to end (hotel AJAX 3000, tour AJAX 600, deposit rounding
  16682), i.e. the session-backed cart/`$_SESSION` writes work after the bootstrap move.
- Lint: 186 in-scope files, 0 failures on PHP 8.3.14 and 8.4.0.
- 14-URL sweeps on 8.3 and 8.4: body sizes identical to P2-4 (40740/63723/60466/39894/78390/72060/25768/40712/
  25760/25792/40740/40740/40740/50992) and the same known issue set (Redux vendor deprecations,
  `archive-tour.php:325`, `template-functions.php` L2 notices, the Redux early-textdomain notice).
- DB after cleanup: orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0, service
  bookings 0; `ct_db_version=2.0`, `ct_db_schema_version=2.0`; exactly one `ct_hourly_cron` in the `cron` option;
  no `ct_currency_rates` transient.

**Side effects:** the probe inserted/deleted `wp_ct_currencies` rows twice, so `AUTO_INCREMENT` moved from 9 to 13
(MySQL 9.1 re-anchors to `max(id)+1` after the delete); the table is empty and row content is unchanged. The
session cookie path change is a one-time browser-side effect (an old `path=/` `PHPSESSID` can be ignored in favour
of the new `/wordpress/` cookie).

**Review follow-up (2026-10-29):** the site-URL cookie-path helpers and their 6 assertions were added after the first
verification pass; `ct_p25_probe.php` now reports 50/50. Lint (186 files, 8.3/8.4) and both 14-URL sweeps were
re-run with identical body sizes/known issues, and the DB counts/markers were re-checked unchanged.

**Not exercised:** an HTTPS production server (`secure`), a browser carrying a pre-change `path=/` session cookie,
and a live remote currency provider (the bundled endpoints are dead; mocked with `pre_http_request`).

### 6q. P0-9 residual (flight iframe) + `blog_header_conetent` typo (applied 2026-10-29)

**Method:** source read, `ct_flight_probe.php` (28 assertions) on both PHP versions, full lint and two 14-URL sweeps.
No local page uses the "Flight Page" template, so the helper was tested directly rather than through a rendered page.

**Code under test**
- `ct_get_flight_iframe_url( $request )` (`inc/functions/template-functions.php`): base URL when `adults` is empty;
  otherwise `absint` adults (min 1, arrays -> 1), `flightType` allow-list (`OneWay`/`RoundTrip`, default `OneWay`),
  `from_code`/`to_code` reduced to `[A-Za-z]` and accepted only when exactly 3 letters (uppercased), `DepartureDate`/
  `ReturnDate` validated with `strtotime()` and formatted `d/m/Y`, cabin allow-list `Y`/`W`/`C`/`F` from
  `CabinClasses` (legacy `CabinClass` fallback); the query is built with `http_build_query()` so empty parameters
  (`CabinClass=`, `ReturnDate=`) stay present as before.
- `flight.php`: calls the helper and prints `esc_url( $url )`; no inline `$_REQUEST` access, no raw `echo $url`.
- `ct_get_header_content()` now reads `blog_header_content` (Redux field id); the misspelled key is gone.

**Results (28/28 assertions pass)**
- Empty request -> `https://www.epower.amadeus.com/touricotours/?Culture=ar-SA`.
- Full RoundTrip request -> `AdtCount=2`, `CabinClass=Y`, `From=CAI`, `To=AMM`, `DepartureDate=15/12/2030`,
  `ReturnDate=20/12/2030`, `FlightType=RoundTrip`, `Culture=ar-SA`, `Method=Search`, `Page=Result`.
- `CabinClasses=C` legacy fallback works; invalid `Z` is dropped; invalid dates become empty; array `adults` -> 1 and
  array dates are ignored.
- Hostile `flightType` (`"><script>alert(1)</script>`) -> `OneWay`; hostile airport codes -> empty; the resulting URL
  contains none of `<`, `>`, `"`, `'`.
- Source checks: helper call present, `esc_url` present, raw `echo $url` absent, inline `$_REQUEST[` absent,
  `blog_header_conetent` absent, correct key present; no theme notices during the probe.
- Lint: 186 files, 0 failures on PHP 8.3.14 and 8.4.0. Both 14-URL sweeps are byte-identical to §6p (same body sizes
  and the same known Redux/`archive-tour.php`/`template-functions.php` notices). No DB change.

**P3-1 audit correction:** `Ali/Helper.php` is included by `utility-functions.php:2` (dead class, not dead file);
`ct_user_register` remains per D8; `js/* - Copy.js` are byte-identical duplicates while the other "duplicates" are
stale copies. `autofill.zip` contains a stale `footer.php`; `error_log` is an old production log. No deletion was
performed.

### 6r. P3-1 safe deletion group (applied 2026-10-30)

**Method:** repo-wide reference grep before deleting, copy every file + SHA-256 manifest to a backup folder, delete,
then lint and both 14-URL sweeps.

**Pre-delete reference check**
- `inc/core/*`: no `ST_Model`/`ST_Metabox`/`STTemplate`/`ST_Admin_Notices` usage outside the folder; only the
  commented `require_once(CT_INC_DIR . '/core/model.php')` at `functions.php:119`.
- `widget-tag-cloud.php`: only the commented require at `inc/functions/main.php:14`.
- `2vacancies-admin-panel.php`, `custom_style_1.php`, `templates/loop-list_old.php`, `single-tour.php.bak`,
  `js/infobox - Copy.js`, `js/infobox.min - Copy.js`, `autofill.zip`: no live references.
- `css/archive-hotel.php`: no include; `archive-hotel.php` references belong to the live root file
  (`inc/functions/functions.php:927`, `taxonomy-district.php:1`).
- `error_log`: runtime log artifact, no code reference to the file.
- Live originals confirmed present: root `archive-hotel.php`, `inc/frontend/custom_style.php`, `templates/loop-list.php`,
  `inc/admin/hotel/vacancies-admin-panel.php`.

**Deleted:** the 14 files listed in `changelog.md` P3-1 (all inside `inc/core/`, the duplicate admin/frontend/template
files, `css/archive-hotel.php`, `single-tour.php.bak`, the two `js` copies, `autofill.zip`, `error_log`,
`widget-tag-cloud.php`); the empty `inc/core/` directory was removed. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p31_safe_backup_20261030` (with `manifest.json` SHA-256/size data).

**Results**
- `php -l`: **177** remaining in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0 (was 186 before deletion).
- 14-URL sweeps on 8.3 and 8.4: body sizes identical to §6q (40740/63723/60466/39894/78390/72060/25768/40712/
  25760/25792/40740/40740/40740/50992) and the same known issue set (Redux vendor deprecations,
  `archive-tour.php:325`, `template-functions.php` L2 notices, the Redux early-textdomain notice).
- DB unchanged: orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0, service bookings 0;
  `ct_db_version=2.0`, `ct_db_schema_version=2.0`.
- Not deleted at this stage: `twitter/`, `ct_wp_title`/`ct_wp_title_old`, `Ali/Helper.php` (needs its include
  removed), and `ct_user_register` (D8). The first three were deleted later in §6s; `ct_user_register` stays.

**Not exercised:** restoring the backup (rollback path is documented but not rehearsed); no production tree was
touched.

### 6s. P3-1 remaining dead code (applied 2026-10-30)

**Approved scope:** option 1 - delete `twitter/`, delete `Ali/Helper.php` (after removing its include), remove
`ct_wp_title` / `ct_wp_title_old`, and annotate the two stale commented `require` lines.

**Pre-delete checks**
- `twitter/`: 3 PHP files; no reference to `tmhOAuth` / `tmhUtilities` / `twitter/index.php` / `twitter/lib/` outside
  the bundle, vendor code and docs.
- `ct_wp_title` / `ct_wp_title_old`: only definitions, the header function list, and documentation; no
  `add_filter('wp_title', …)` or other call.
- `Ali/Helper.php`: only reference is `include 'Ali/Helper.php';` at `utility-functions.php:2`; no `Ali\Helper`,
  `Helper::`, `new Helper` or `extends Helper` outside `inc/lib/meta-box` (`RWMB_Helper`, unrelated).

**Changes applied**
- `twitter/` (3 files) and `Ali/Helper.php` deleted; empty `twitter/` and `Ali/` directories removed. Backup:
  `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p31_remnants_backup_20261030` (8 manifest entries: the 4 deleted
  files + the 4 modified files).
- `inc/functions/template-functions.php`: both `wp_title` functions and their two header-list entries removed; the
  file still starts with the ABSPATH guard and the `ct_register_sidebar()` block is intact.
- `utility-functions.php`: `include 'Ali/Helper.php';` removed; `customPagination()` / `customLog()` remain (no
  callers in the theme).
- `functions.php:119` and `inc/functions/main.php:14`: the commented `require` lines remain commented per D11 and now
  say the referenced file was removed in P3-1.
- `functions.php`: the comment claiming the `wp_title` filters were removed in P2-1 now correctly says P3-1.

**Results**
- `php -l`: **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0.
- 14-URL sweeps on both versions: same body sizes as §6r (40740/63723/60466/39894/78390/72060/25768/40712/25760/
  25792/40740/40740/40740/50992) and the same known issue set. The `template-functions.php` null-property line numbers
  are now L252/L1315/L1318/L1321 (the file shrank by the removed functions).
- Grep after the change: no `ct_wp_title`, `Ali/Helper`, `tmhOAuth` or `tmhUtilities` hits in PHP.
- Runtime probe: **6/6 PASS** on PHP 8.3.14 and 8.4.0 - `function_exists('ct_wp_title')` and
  `function_exists('ct_wp_title_old')` are false; `class_exists('Ali\\Helper')` is false; `customPagination` /
  `customLog` still exist.
- DB unchanged: orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0, service bookings 0;
  markers `2.0`.

**Security:** the deleted `twitter/index.php` contained hardcoded consumer key/secret and access tokens. The theme no
longer exposes them, but they still need to be revoked/rotated in the Twitter developer console.

**Not exercised:** restoring the remnants backup; the Twitter credentials were not tested or revoked from this
environment; no production tree was touched.

### 6t. P2-6 template loader / 404 (applied 2026-10-31)

**Approved scope:** check `locate_template()` before include; make `ct_show404()` save/restore `$wp_query`, set
404 status and return the template path; clean the 404-path null notices and the related pagination deprecation.

**Changes applied**
- `inc/functions/template-functions.php`:
  - `ct_show404()` validates `404_page` (`absint`, published `page`), loads it through `WP_Query`
    (`page_id`, `post_status=publish`, `no_found_rows`), calls `set_404()`, `status_header(404)` and
    `nocache_headers()`, returns `get_page_template()` only when non-empty, and falls back to the original 404
    template otherwise.
  - the original `$wp_query`/`$post` are saved and `ct_restore_404_query()` is hooked to `shutdown` priority 999
    so the main query is restored after the page template renders; `the_post()`/`rewind_posts()` still populate
    `$post` before `get_header()`.
  - `ct_get_header_image_src()` reads `$post->ID` only for a `WP_Post` and normalizes `$post_id` with `absint()`.
  - `ct_breadcrumbs()` uses a string `$archive_post_type` from `$post` or `get_query_var('post_type')`.
- `inc/functions/functions.php`: `ct_template_chooser()` returns the incoming template for `is_404()` and only
  returns non-empty `locate_template()` results for hotel/tour search.
- `archive-tour.php`, `inc/frontend/hotel/functions.php`, `inc/frontend/tour/functions.php`:
  `paginate_links($args) ?? ''` before `str_replace()`.
- `ct_get_template()` needed no change: the empty-`locate_template()` guard was added in P1-5.

**Lint**
- **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0 (same scope/exclusions as §6s).

**Runtime probe** (`ct_p26_probe.php`, both PHP versions): **29/29 PASS**
- `ct_get_template()` missing file: 0 bytes, 0 notices.
- `ct_show404()`: empty option and invalid ID return the original template and leave the query untouched; page 2
  returns a template path, sets `is_404()`, uses a page query, sets `$post` to page 2, saves the original query,
  raises no theme notice, then `ct_restore_404_query()` restores the query/post and clears the saved state.
- header image with `$post = null`: returns a string, no notice.
- breadcrumbs on an archive with `$post = null`: renders `<ul>…</ul>`, no notice.
- `ct_template_chooser()` with `is_404()` and a wishlist page as `$post`: keeps the supplied 404 template.
- pagination source guards present in all three renderers.
- HTTP default 404: status 404 and `404.php` markers (`>404</h1>`, `error404`); HTTP custom 404 with
  `404_page=2`: status 404, body contains the page content, and the `citytours` option is byte-restored.

**14-URL sweeps** (`ct_p26_sweep.ps1` / `ct_p16_render2.php`, `E_ALL`, both PHP versions)
- Body sizes: 40740 / 63723 / 60466 / 39894 / 78390 / 72060 / 25768 / 40712 / 25760 / 25792 / 40740 / 40740 /
  40740 / 50992 — identical to §6s.
- Issues: **9 per URL** on both versions, all vendor/core (`8` Redux dynamic-property deprecations + the Redux
  early-textdomain notice). `/faq/` went from 13 to 9, `/tour/` from 10 to 9; no theme notice remains.
- Pre/post HTTP A/B: 13/14 URLs byte-identical. `?s=cairo&post_type=hotel` changed 70214 -> 69726 B because the
  three `ct_breadcrumbs()` null-property warnings disappeared; no other HTTP response changed.

**DB / option state:** orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0, service
bookings 0; `ct_db_version=2.0`, `ct_db_schema_version=2.0`; `citytours['404_page']` is empty again after the
temporary HTTP test. No schema or row change.

**Not exercised:** a real custom 404 page on production (the local `404_page` was empty; page 2 was used
temporarily and restored); a custom page template selected through page meta; multisite; a production PHP-FPM/
Apache configuration other than this WAMP stack; rollback from the backup was not rehearsed (the applied copies
were snapshotted, and the five files were A/B-swapped during verification).

### 6u. P3-2 conditional loading (applied 2026-11-01)

**Method:** copy the four files to `…\ct_p32_backup_20261031` with SHA-256/size data, then run separate PHP
processes for each request context. `WP_ADMIN`, `DOING_AJAX` and `DOING_CRON` were defined before `wp-load.php`.
The hotel-order process set `$_GET['post_type']='hotel'`/`$_GET['page']='orders'`; the tour-order process set
`post_type=tour`/`page=tour_orders`. A hostile process used `$_GET['post_type'] = array('hotel')`.

**Load matrix** (`ct_p32_probe.php`, 7–12 assertions per context, both PHP versions) — all PASS:

| Context | admin bundle (`CT_Admin_Page`) | admin list tables | front-end booking engine (`CT_Hotel_Order`) | order-screen helper | cron callback |
|---|---|---|---|---|---|
| front end | no | no | yes | false | exists + registered |
| regular wp-admin | yes | yes | no | false | exists + registered |
| `admin-ajax.php` | yes | yes | yes | false | exists + registered |
| WP-Cron | no | no | yes | false | exists + registered |
| hotel order screen (`page=orders`) | yes | yes | yes | true | exists + registered |
| tour order screen (`page=tour_orders`) | yes | yes | yes | true | exists + registered |
| hostile array query | yes | yes | no | false | exists + registered |

The `admin-ajax` run additionally confirmed the front-end booking/wishlist handlers and the admin
review-rating handler are all registered, and that `ct_hotel_get_room_list()` /
`ct_review_calculate_rating()` are defined in that combined context. Both order-screen runs confirmed
`ct_order_default_order_data()`/`ct_order_insert_formats()` exist; the tour run also confirmed
`CT_Tour_Order_List_Table` loads.

**Order screen renders (both versions)**
- `ct_p32_order_render_probe.php`: **8/8 PASS**. Order id 1 rendered the hotel-order edit form (12,963 bytes),
  contained the save button and the real order id, with no DB error and no theme notice.
- `ct_p32_tour_order_render_probe.php`: **12/12 PASS**. Real tour order 2 rendered the edit form at
  `page=tour_orders` (11,578 bytes) with the real order id, then the add screen rendered (11,852 bytes); both had
  the save button and used the front-end order helper, with no DB error or theme notice.

**Regression probes**
- `ct_p24_cron_probe.php`: **30/30 PASS** on both versions after the callback move (single `ct_hourly_cron` event,
  dedupe, missing-table guard, site-time cutoff, exactly one prepared `UPDATE`).
- `ct_p23_list_probe.php`: hotel/tour orders, vacancies, reviews, currencies list tables still return the expected
  rows with no DB error (only vendor Redux notices).
- `ct_p23_render_probe.php`: review, currency and vacancy edit views still render with 0 theme notices.

**Lint:** **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0.

**14-URL sweeps** (`ct_p26_sweep.ps1`, `E_ALL`, both versions)
- Body sizes: 40740 / 63723 / 60466 / 39894 / 78390 / 72060 / 25768 / 40712 / 25760 / 25792 / 40740 / 40740 /
  40740 / 50992 — identical to §6t.
- Issues: **9 per URL** on both versions, all vendor/core (Redux); no theme notice.

**DB / option state:** orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0, service
bookings 0; `ct_db_version=2.0`, `ct_db_schema_version=2.0`. No schema or row change.

**Not exercised:** a real logged-in wp-admin HTTP request (the probes simulate `WP_ADMIN` in-process); a real
`wp-cron.php` spawn (covered indirectly by the P2-4 callback probe); a production PHP-FPM/Apache stack other than
this WAMP install; rollback from the backup (restore instructions are in `changelog.md` P3-2).

### 6v. P3-3 asset hygiene: inline JS/CSS (applied 2026-11-02)

**Method:** read every in-scope `<script>`/`<style>` block, add escaping/sanitising helpers, then run
two PHP versions against the live theme and DB. No `wp-admin` login and no production browser were
used. Hostile values were injected through WordPress filters/options in-process.

**Changes verified**
- `ct_js_encode()` emits quoted JSON with `JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT`;
  a title containing `</script><script>alert(1)</script>` renders as
  `\u003C\/script\u003E\u003Cscript\u003Ealert(1)\u003C\/script\u003E` in the map data.
- Theme-option CSS values are whitelisted. `ct_sanitize_css_color` accepts only hex/rgb/hsl and the
  safe keywords; lengths/positions/sizes/font weights use numeric/keyword whitelists; font families
  are reduced to letters, digits, spaces, commas, quotes and hyphens; URLs go through
  `esc_url_raw()` and quote/backslash/newline stripping.
- `ct_load_custom_styles()` now runs on `wp_enqueue_scripts` priority 99 and attaches its CSS with
  `wp_add_inline_style('ct_style_main', ...)`. `ct_inline_script()` attaches custom JS with
  `wp_add_inline_script('ct_theme_script', ...)`; both `</style` and `</script` are neutralised.
- `ct_get_custom_css()` neutralises `</style` in stored site/post custom CSS.
- The shortcode banner CSS and login hero URL use the CSS sanitizers instead of raw option values.
- The admin sidebar-generator AJAX URL uses `esc_js(admin_url('admin-ajax.php'))` instead of raw
  `site_url()`.

**Probe results (both PHP 8.3.14 and 8.4.0)**
- `ct_p33_style_probe.php`: **32/32 PASS** (sanitizer accept/reject cases, JSON hex encoding,
  inline CSS/JS breakout neutralisation, rendered `ct_style_main`/`ct_theme_script` data).
- `ct_p33_css_render_probe.php`: **8/8 PASS** with `enable-custom-styles` forced on and hostile
  values. The valid sticky colour renders, hostile header/size values are dropped, the custom JS is
  escaped, and no raw `</style><script>` breakout appears.
- `ct_p33_js_render_probe.php`: **PASS** on `/hotel/`, `/hotel/demo-hotel-cairo/`, `/tour/` and
  `/tour/demo-tour-cairo/`; no raw `</script><script>alert(1)</script>` in the map data.
- `ct_p33_shortcode_probe.php`: **PASS** for `[hotels]` and `[tours]` map shortcodes; map titles are
  JSON-escaped.
- `ct_p33_banner_probe.php`: **4/4 PASS**; valid banner colour kept, hostile colour dropped, no
  style breakout.
- `ct_p33_sidebar_probe.php`: **PASS** with a hostile `site_url` filter; the sidebar AJAX URL is
  HTML-escaped and no raw `</script><script>` sequence appears.
- P3-2 regression: `ct_p32_order_render_probe.php` **8/8 PASS**; tour order probe **12/12 PASS**.

**Lint:** **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0.

**14-URL sweeps** (`ct_p26_sweep.ps1`, `E_ALL`, both versions)
- Issues: **9 per URL** on both versions, all Redux/core vendor; no theme notice.
- Body sizes: the 10 non-map URLs are unchanged; the four map pages grow by the expected JSON
  escaping: hotel/single hotel **+397 B**, tour/single tour **+345 B**.
  - hotel archive: 63723 -> 64120
  - single hotel: 78390 -> 78787
  - tour archive: 60466 -> 60811
  - single tour: 72060 -> 72405
- All other sizes remain 40740 / 39894 / 25768 / 40712 / 25760 / 25792 / 40740 / 40740 / 40740 /
  50992.

**Metrics (five representative URLs, in-process render)**
- Queries: 52 (home), 56 (hotel archive), 54 (tour archive), 67 (single hotel), 59 (single tour).
  No increase against the pre-change sample; home was 52 after versus 54 on the earlier sample while
  the other four were unchanged.
- Render time: ~0.88-0.91 s in-process; 3-sample TTFB medians stayed in the same 0.23-0.33 s range.

**DB / option state:** unchanged - orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews
0, currencies 0, service bookings 0; `ct_db_version=2.0`, `ct_db_schema_version=2.0`.

**Not exercised / out of scope:** raw `the_title()` output in ordinary HTML headings (not an inline-JS
value; closed later in P3-5c); a real browser with the custom-styles option enabled (the rendered CSS path was
exercised in-process); a real logged-in wp-admin request; a production web server other than this
WAMP install; rollback from the backup.

**Backup:** `…\ct_p33_backup_20261102` (13 pre-change files + manifest + `rollback_notes.md` for the
six files changed after the first backup); post-change snapshot in
`…\ct_p33_modified_20261102` (19 files).

### 6w. P3-4 i18n/consistency (applied 2026-11-03)

**Method:** tokenised every in-scope PHP file with `token_get_all()` to inspect the final argument of
`__()`, `_e()`, `esc_html__()`, `esc_html_e()`, `esc_attr__()`, `esc_attr_e()`, `_x()`, `_ex()`, `_n()` and
`_nx()`; byte-scanned for BOM/short tags; reviewed every unescaped `echo $...` hit and changed only
non-HTML values. Vendor bundles, WooCommerce templates and `ct-booking` were excluded.

**Changes verified**
- Active theme-owned translation calls now use `citytours` (or the WooCommerce domain where appropriate):
  `header.php`, `functions.php`, the hotel/tour order panels, tour AJAX, `templates/loop-list.php`,
  `inc/functions/metaboxes.php`, `custom-post-types.php`, `utility-functions.php` and `install-demos.php`.
  The two commented menu entries and the two commented `parent_item` taxonomy labels remain commented.
- `header.php` has no UTF-8 BOM; the rendered response starts directly with `<!DOCTYPE html>` instead of
  the previous `?<!DOCTYPE html>`. The fallback menu labels now resolve through the Arabic `citytours`
  catalogue: `Home` -> `الرئيسية`, `Configure` -> `تهيئة`.
- Escaping added to archive term names, contact phone/work-time, flight header content (`wp_kses_post`),
  single-hotel date attributes/cart action/review labels, hotel-cart request quantity, contact-info
  widget, order edit URLs and install-demos plugin/status output.
- No short open tags or short echo tags were found (raw regex over 173 in-scope files).

**Probe results (both PHP 8.3.14 and 8.4.0)**
- `ct_p34_static_probe.php`: **7/7 PASS** - 173 files, 0 BOM, 0 short open/echo tags, 0 missing domains,
  0 unexpected domains, `header.php` starts with `<?php`.
- `ct_p34_escape_probe.php`: **8/8 PASS** - hostile phone/work-time option values and hostile widget
  phone/email/note values produce no raw `<script>`; escaped text/attributes are present.
- Locale probe under `ar`: `Home` and `Configure` return the expected Arabic translations.
- P3-2 regression: `ct_p32_order_render_probe.php` **8/8 PASS**; tour order probe **12/12 PASS**.
- P3-3 regression: `ct_p33_style_probe.php` **32/32**, `ct_p33_css_render_probe.php` **8/8**,
  `ct_p33_banner_probe.php` **4/4**, `ct_p33_js_render_probe.php` / `ct_p33_shortcode_probe.php` /
  `ct_p33_sidebar_probe.php` **PASS**.

**Lint:** **173** in-scope PHP files, 0 failures on PHP 8.3.14 and 8.4.0.

**14-URL sweeps** (`ct_p26_sweep.ps1`, `E_ALL`, both versions)
- Issues: **9 per URL** on both versions, all Redux/core vendor; no theme notice.
- Sizes are **+10 B on most URLs** versus the P3-3 baseline because the header fallback menu now uses the
  Arabic translations; the single hotel page is **+20 B** because the cart form action is now `esc_url()`-encoded
  (two `&` separators). Current sizes:
  `40750 / 64130 / 60821 / 39904 / 78807 / 72415 / 25778 / 40722 / 25770 / 25802 / 40750 / 40750 / 40750 / 51002`.
- The old first body byte was the stray `?` produced before `<!DOCTYPE html>`; the current body starts with
  `<!DOCTYPE html>`.

**DB / option state:** unchanged - orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews
0, currencies 0, service bookings 0; `ct_db_version=2.0`, `ct_db_schema_version=2.0`.

**Not exercised / out of scope:** a real logged-in `wp-admin` render of `install-demos.php`; a live
Flight Page template (no local page uses it); a hostile term name rendered through the archive templates
(the assignment is escaped in source but the term was not mutated); a hostile `add_service_*` request
through a populated hotel cart (the sanitising code path is in place, but no live cart row was created); a
real browser; raw `the_title()` output in ordinary HTML headings (closed later in P3-5c).

**Backup:** `…\ct_p34_backup_20261103` (18 pre-change files + `manifest.json`); post-change snapshot with
hashes in `…\ct_p34_modified_20261103` (18 files).

---

## 7. Final security scan + P3-5 docs (2026-11-04)

### 7.1 Scope and method

P3-5 is a **docs-only** task: no PHP, vendor bundle, `ct-booking` file or database row was changed. The
pre-change docs were copied to `…\ct_p35_backup_20261104` (6 files + `manifest.json`); the new
`agent_docs/qa-checklist.md` has no prior version.

The final scan used `ct_p35_security_scan.php` (read-only), `ct_p35_nonce_probe.php`, direct HTTP requests to
`http://localhost/wordpress`, the existing P3-4/P3-3/P3-2 probes, both PHP versions, and `ct_p34_db_probe.php`.
The scanner covered **173** in-scope PHP files; **120** are theme-owned and **53** are WooCommerce template
overrides (excluded by scope). Vendor Redux/Meta Box/TGM/WPBakery/importer files were not scanned as custom code.

### 7.2 Static scan result

| Signal | Count / result |
|---|---|
| `eval` / `assert` / `create_function` / `system` / `exec` / `shell_exec` / `passthru` / `popen` / `proc_open` / `pcntl_exec` | **0** |
| Direct `mail()` | **0** (all three mail sites use `wp_mail()`) |
| `base64_decode()` / `parse_str()` | **0 / 0** |
| SQL sink fed directly by a superglobal | **0** |
| `echo`/`print` of a superglobal | **0** |
| Request-driven `curl` / `wp_remote_*` | **0** |
| Hardcoded PayPal / Twitter secret | **0** (other-secret pattern) |
| `esc_sql()` in live custom code | **0** (P2-3) |
| `check_ajax_referer()` / `wp_verify_nonce()` / `wp_create_nonce()` / `check_admin_referer()` | **17 / 25 / 11 / 5** |
| `current_user_can()` | **55** |
| `unserialize()` | **8** in 7 files; 2 thank-you calls use `allowed_classes=false`, 6 admin/single calls do not |
| `extract()` | **34** in 4 files; widget args and `shortcode_atts()` patterns |
| Request-driven `include`/`require` | **7**; six fixed `wp-load.php` paths in `assets/*.php` + one `locate_template` include |
| `file_put_contents()` | **1** - dead `customLog()` in `utility-functions.php` (no callers) |
| `error_log()` | **5** in 3 files (booking DB error paths + wishlist guard) |
| `curl_exec()` | **1** - PayPal; `CURLOPT_SSL_VERIFYPEER`/`VERIFYHOST` enabled, errors returned as `WP_Error` |
| `md5()` / `sha1()` | **5** in 4 files - rate-limit key, Gravatar hash and cache keys, not password storage |
| Raw `the_title()` in HTML | **13** in 10 files |
| Hardcoded Google Maps key | **5** in 5 templates (`archive-hotel.php`, `archive-tour.php`, `contact.php`, both singles) |
| `redirect` carrying `$_GET` | **2** - both to the configured login page via `add_query_arg()`, not an open redirect |

The scan also confirmed the existing guards: the six `assets/*.php` endpoints bootstrap WordPress through an
absolute `wp-load.php`, reject non-POST, verify their own nonce, apply honeypot + rate limit and use `wp_mail()`.
The 24 theme files without an `ABSPATH` guard are root templates/partials loaded by WordPress; all direct-load
endpoints have a guard.

### 7.3 HTTP artifact / endpoint probes (pre-removal)

| Request | Result |
|---|---|
| `GET /assets/error_log` | **200**, 1,486,418 bytes - legacy production log (paths + old warnings); removed in P3-5a |
| `GET /inc/admin/hotel/vacancies-admin-panel.php.bak` | **200**, 0 bytes (its `ABSPATH` guard exits; source not disclosed); removed in P3-5a |
| `GET /assets/{contact,newsletter,review_hotel}.php` | **405** |
| `POST /assets/{contact,newsletter,review_hotel}.php` without nonce | **200** with the nonce error page; no mail sent |
| `POST admin-ajax.php` `ct_hotel_update_cart` / `ct_tour_update_cart` / `ct_add_hotel_to_woo_cart` / `ct_add_tour_to_woo_cart` without nonce | **200**, JSON `success:0` + nonce message; no cart write |
| `POST admin-ajax.php` `ct_ajax_get_more_reviews` / `ct_ajax_get_review_rating_fields` without nonce | **400** (rejected) |
| `POST admin-ajax.php` `add_to_wishlist` without nonce | **200**, JSON `success:0`, Arabic nonce error |

The admin-ajax nonce/capability probe passed 6/6 assertions (admin handler missing nonce, valid admin nonce,
insufficient capability; review-rating handler missing nonce + insufficient capability; public review handler
missing nonce). The P3-5b cart probe passed **8/8**: all four cart handlers return JSON `success:0` for a missing
nonce and still accept a valid nonce; HTTP probe confirms the same. No `print`/`exit` remains at the four sites
(`inc/frontend/hotel/ajax.php:14,559`, `inc/frontend/tour/ajax.php:14,477`).

### 7.4 Findings and disposition

| Severity | Finding | Disposition |
|---|---|---|
| **Medium** | `assets/error_log` was web-accessible and leaked legacy filesystem paths/errors | **Removed in P3-5a**; URL now **404** |
| **Low** | Stale executable `vacancies-admin-panel.php.bak` was reachable | **Removed in P3-5a**; URL now **404** |
| **Low** | Four legacy cart nonce failures used `print` + `exit` instead of a JSON response | **Fixed in P3-5b**; now JSON `success:0`, probe **8/8** |
| **Low** | 13 raw `the_title()` headings and 6 unrestricted `unserialize()` calls | **Fixed in P3-5c/P3-5d**; static title scan **0**, all **8** unserialize calls block classes |
| **Low / open** | 5 hardcoded Google key instances | Tracked separately; not changed |
| **No finding** | No code-execution primitive, direct mail, superglobal SQL/echo sink or hardcoded PayPal/Twitter secret | None |

The original P3-5 pass was docs-only and applied no deletion, `.htaccess` or code fix. After explicit per-path
approval, **P3-5a** removed the two artifacts above. **P3-5b** then replaced the four cart `print` + `exit` nonce
failures with JSON responses; no `.htaccess` was added.

### 7.5 Regression evidence (P3-5 re-run)

- **Lint:** **173** in-scope PHP files, **0 failures** on PHP 8.3.14 and 8.4.0.
- **P3-4 probes:** static **7/7**, escaping **8/8** on both versions.
- **P3-2:** all 7 load contexts **ALL PASS**; hotel order render **8/8**, tour order render **12/12** on both versions.
- **P3-3:** style **32/32**, CSS render **8/8**, banner **4/4**, shortcode/JS/sidebar **PASS** on both versions.
- **14-URL sweeps:** **9 vendor/core issues per URL** on both versions, identical body sizes to P3-4:
  `40750 / 64130 / 60821 / 39904 / 78807 / 72415 / 25778 / 40722 / 25770 / 25802 / 40750 / 40750 / 40750 / 51002`.
- **DB:** orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0, service bookings 0;
  `ct_db_version=2.0`, `ct_db_schema_version=2.0`.
- **Docs encoding:** 0 BOM and 0 replacement characters across the six edited docs + `qa-checklist.md`; Arabic
  text and arrows remain valid UTF-8.

### 7.6 Not exercised / open QA

The manual checklist was created but **not executed end-to-end** in P3-5. Real-browser checks, a hostile archive
term rendered through the templates, a live Flight Page, a populated hostile hotel-cart request, a real logged-in
`wp-admin` install-demos render, PayPal sandbox retry, the Google Maps option path, a real custom `404_page` and
production database migration remain outstanding. Those are listed in `agent.md` and `qa-checklist.md`; they are
not silently marked as passed here.

### 7.7 P3-5a follow-up - exposed artifact removal (2026-11-04)

After explicit per-path approval, the two scan artifacts were removed:

| Path | Pre-delete evidence | Post-delete |
|---|---|---|
| `assets/error_log` | 1,486,418 bytes; SHA-256 `F0021FBF68F66CD055DFA3E7CD68E38689B207426D1928DDA246977C6FDC604D` | **404** |
| `inc/admin/hotel/vacancies-admin-panel.php.bak` | 27,568 bytes; SHA-256 `2CCE071B5A4CA915C3F0D3E316BF3845AB01BF4A9AD150F5C0A364B311C2D77B` | **404** |

Repo-wide grep found no code references. Backup:
`…\ct_security_cleanup_backup_20261104` (two files + `manifest.json`). Docs backup:
`…\ct_p35a_backup_20261104`; post-change hashes: `…\ct_p35a_modified_20261104`. Lint is **173 / 0** on both PHP
versions and the P3-4 static probe is **7/7**; DB unchanged. The post-removal static scan reports
`SENSITIVE_ARTIFACTS=0`; no `.htaccess` was added.

### 7.8 P3-5b - Cart AJAX nonce failures (2026-11-04)

The four legacy cart handlers no longer use `print` + `exit` on a nonce failure:

| File | Functions |
|---|---|
| `inc/frontend/hotel/ajax.php` | `ct_hotel_update_cart`, `ct_add_hotel_to_woo_cart` |
| `inc/frontend/tour/ajax.php` | `ct_tour_update_cart`, `ct_add_tour_to_woo_cart` |

Each handler now accepts `_wpnonce` only when it is a string, applies `sanitize_text_field(wp_unslash(...))`,
calls `wp_verify_nonce()` and returns JSON `{"success":0,"message":"..."}` on failure. This keeps the existing JS
contract (`response.success` / `response.message`) and leaves the valid-nonce path unchanged. No JS, DB or option
change was made.

**Evidence:** HTTP POST to all four actions with no nonce -> **200**, JSON `success:0` (**4/4**); a malformed
`_wpnonce[]` array -> **200**, JSON `success:0` (**4/4**, no fatal); the direct cart probe -> **8/8** (missing
nonce rejected, valid nonce accepted); valid hotel/tour requests still return `success:1` with cart data, and the
WooCommerce handlers return the expected "integration is not available" JSON. Lint **173 / 0** on PHP 8.3.14 and
8.4.0; static scan reports no new exec/SQL/echo sink and `SENSITIVE_ARTIFACTS=0`; DB unchanged.

**Backup / rollback:** pre-change `…\ct_p35b_backup_20261104` (two PHP files + `manifest.json`); docs backup
`…\ct_p35b_docs_backup_20261104`; post-change snapshot `…\ct_p35b_modified_20261104`. Restore the two PHP files
from the backup to roll back; no DB rollback is needed.

**Backup / snapshot:** P3-5 docs in `…\ct_p35_backup_20261104` / `…\ct_p35_modified_20261104`; P3-5a artifacts in
`…\ct_security_cleanup_backup_20261104`. **P3-5, P3-5a and P3-5b DONE; review PASS (2026-11-06), APPROVED (2026-11-06).**

### 7.9 P3-5c - Raw title escaping (2026-11-05)

Replaced all 13 raw `the_title()` headings with `echo esc_html( get_the_title() );`:

| File | Occurrences |
|---|---|
| `single-hotel.php` | 3 |
| `single-tour.php` | 2 |
| `single-post.php`, `single-visa.php`, `single.php` | 1 each |
| `templates/home-blog.php`, `templates/loop-blog.php`, `templates/loop-visa.php` | 1 each |
| `templates/template-faq.php`, `templates/template-full-width.php` | 1 each |

The two occurrences inside the commented-out hero blocks in `single-hotel.php`/`single-tour.php` were changed
too (PHP in comments still executes); the comments remain. No DB, option, JS or capability change.

**Evidence:** static scan `RAW_THE_TITLE=0` over 120 theme-owned files; P3-5c/P3-5d probe **19/19** on PHP 8.3.14
and 8.4.0, including the `the_title` filter payload (`<script>alert(1)</script>` absent after `esc_html()`,
`&lt;script&gt;` and `&amp;` present); HTTP smoke **7/7** with **200** and no Fatal/Warning/Notice/Deprecated
(home, hotel 181, tour 184, a post, contact, hotel cart, tour cart); lint **173 / 0** on both versions; P3-4
static **7/7** and escape **8/8**; admin hotel order **8/8**, tour order **12/12**, review add screen PASS; DB
counts unchanged.

**Backup / rollback:** pre-change PHP `…\ct_p35c_backup_20261104` (13 files + `manifest.json`); docs backup
`…\ct_p35cd_docs_backup_20261105`; post-change snapshot `…\ct_p35cd_modified_20261105`. Restore the 13 PHP files
from the backup to roll back; no DB rollback is needed.

### 7.10 P3-5d - Safe unserialize (2026-11-05)

The six legacy calls now use `is_serialized()` + `@unserialize(..., array( 'allowed_classes' => false ))` with an
`is_array()` fallback:

| File | Line | Value |
|---|---|---|
| `inc/admin/hotel/orders-admin-panel.php` | 576 / 825 | `$order_data['other']` (`$other_data`, `$cc_infos`) |
| `inc/admin/hotel/reviews-admin-panel.php` | 443 | `$review_data['review_rating_detail']` |
| `inc/admin/tour/orders-admin-panel.php` | 943 | `$order_data['other']` (`$cc_infos`) |
| `single-hotel.php` | 363 | `_review_detail` meta |
| `single-tour.php` | 398 | `_review_detail` meta |

The two `templates/hotel/thankyou.php` / `templates/tour/thankyou.php` calls already used the class-blocking
option; the write paths store arrays (`serialize($ratings)` / `maybe_serialize($other_booking_data)`). No DB,
option or capability change.

**Evidence:** static scan reports `UNSERIALIZE=8` and all 8 calls include `allowed_classes => false`; the probe
**19/19** on PHP 8.3.14 and 8.4.0 confirms a serialized array is preserved, a serialized object is not
instantiated (`__PHP_Incomplete_Class` in the raw check), and object/plain/malformed payloads fall back to an
array; the four existing orders and both `_review_detail` meta values are array-safe; no theme notices or DB
errors. Admin hotel order **8/8**, tour order **12/12**, review add screen PASS on both versions. Lint
**173 / 0**; DB counts unchanged (orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0,
currencies 0, service bookings 0; schema **2.0**).

**Backup / rollback:** pre-change PHP `…\ct_p35c_backup_20261104` (13 files + `manifest.json`); docs backup
`…\ct_p35cd_docs_backup_20261105`; post-change snapshot `…\ct_p35cd_modified_20261105`. Restore the 13 PHP files
from the backup to roll back; no DB rollback is needed.

**Backup / snapshot:** P3-5c/P3-5d PHP in `…\ct_p35c_backup_20261104`; docs in
`…\ct_p35cd_docs_backup_20261105`; post-change snapshot `…\ct_p35cd_modified_20261105`. **P3-5, P3-5a, P3-5b,
P3-5c and P3-5d DONE; review PASS (2026-11-06), APPROVED (2026-11-06).**

### 7.11 P3-6 - Rating helper null/non-numeric guard (2026-11-06)

Closed the theme-owned residual logged by CB-4. `ct_rating_smiles()` now normalizes numeric input with
`is_numeric()` + `round((float))`, clamps to **0-5**, and escapes the icon class with `esc_attr()`. The four
rating-summary reads now use `?? 0`, so a missing `_review_detail` key no longer emits an undefined-array-key
warning before the helper is called:

| File | Line | Change |
|---|---|---|
| `inc/functions/functions.php` | 1004-1013 | numeric guard, 0-5 clamp, `esc_attr()` on the icon class |
| `inc/functions/functions.php` | 1076 | `ct_rating_smiles($review['review_rating'] ?? 0)` |
| `single-hotel.php` | 387 / 397 | `ct_rating_smiles($review_detail[$i] ?? 0)` |
| `single-tour.php` | 424 / 435 | `ct_rating_smiles($review_detail[$i] ?? 0)` |

Valid 0-5 values render exactly as before; `null`, empty, non-numeric, negative and above-5 values render
0-5 filled icons instead of a deprecation, `TypeError` or warning. No DB, option, capability or JS change.

**Probe:** `ct_p36_probe.php` baseline **8/12** on PHP 8.3.14 and 8.4.0 (null emitted the `round()` deprecation;
empty and non-numeric strings threw `TypeError`), then **12/12** after the change on both versions. The 12 cases
cover null, empty string, zero, integer, float, numeric string, above-5, negative, non-numeric and the
`icon-star` class set; every case renders exactly five icons and records zero errors. Probe log:
`…\ct_p36_baseline_20261106.log`, `…\ct_p36_probe_after_20261106.log`.

**Regression checks:** full theme lint **173 / 0** on PHP 8.3.14 + 8.4.0 (`…\ct_p36_lint_20261106.log`);
P3-4 static **7/7** and escape **8/8** on both versions (`…\ct_p36_regression_probes_20261106.log`). The
14-URL sweep now reports **9 issues per URL** = the 8 Redux dynamic-property deprecations plus the
pre-existing WordPress `_load_textdomain_just_in_time` notice originating at
`inc/lib/redux-framework/config.php:24`; there is **no** `round()` deprecation and **no** undefined-array-key
warning. Body sizes are unchanged. Evidence: `…\ct_p36_sweep_83.txt`, `…\ct_p36_sweep_84.txt`.

**HTTP smoke:** home, hotel archive, tour archive, hotel 181, tour 184, hotel cart, tour cart and `/shop/`
all finish **200** with **0** Fatal/Warning/Notice/Deprecated patterns; the empty hotel/tour carts follow
their existing **302** redirects to the hotel archive/home. Evidence: `…\ct_p36_http_20261106.txt`.

**Database:** unchanged - theme orders **4**, hotel bookings **2**, tour bookings **2**, vacancies **2**,
reviews **0**, currencies **0**, service bookings **0**, schema **2.0**; posts **138**, WC orders **0**,
products **5** (207-211), terms **38**, options **479**, theme/plugin signature rows **1/1**
(`1bd9de70…` / `9673db03…`). Evidence: `…\ct_p36_db_20261106.log`.

**Docs encoding:** `ct_p35_docs_check.ps1` reports `RESULT fail=0`; all seven docs decode as UTF-8 with **0**
BOM and **0** replacement characters (`…\ct_p36_docs_check_20261106.log`).

**Backup / rollback:** pre-change PHP `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p36_backup_20261106`
(3 files + `manifest.json`); docs backup `…\ct_p36_docs_backup_20261106`; post-change snapshot
`…\ct_p36_modified_20261106`. Restore the 3 PHP files to roll back; no DB rollback is needed.

**Status:** P3-6 **DONE (2026-11-06)**; **APPROVED (2026-11-06)**.

---

## 8. CB - ct-booking plugin hardening (2026-11-05)

### 8.1 CB-1 - Rewrite flush

**Scope / baseline:** `wp-content/plugins/ct-booking` is 2 PHP files (19,021 B main + 279 B uninstall); active
1.2; registers 4 CPTs + 6 taxonomies; **134/134** translation calls use `ct-booking`; no superglobals, SQL,
output, `unserialize`/`eval`/exec, file writes, mail, redirects or nonces; `uninstall.php` is a no-op. Lint
**2/2** on PHP 8.3.14 + 8.4.0. Pre-change backup: `…\ct_cb_backup_20261105` (7 plugin files +
`SHA256SUMS.txt`).

**Change:** removed the two `flush_rewrite_rules(false)` calls from `register_hotel_post_type()` and
`register_tour_post_type()`. Added `REWRITE_OPTION = ct_booking_rewrite_signature`, `REWRITE_VERSION = 1.2`, and
`maybe_flush_rewrite_rules()` on `init` priority 99. Signature = md5 of version + `disable_hotel` +
`disable_tour` + `hotel_permalink` + `tour_permalink`; flush and `update_option()` only when the stored value
differs. No CPT/taxonomy, table, capability or option other than the new signature row was changed.

**Isolated per-request evidence** (temporary mu-plugin probe counted `pre_update_option_rewrite_rules`;
probe removed after the test; inactive copy saved in `…\ct_cb_rewrite_probe_mu_20261105.php.txt`, log in
`…\ct_cb_probe_evidence_20261105.log`):

| Request / why | `rewrite` updates | Signature |
|---|---:|---|
| plugin-only, option deleted (activation-equivalent) | **1** | added, `a98c56e2…` |
| plugin-only, next request (signature matches) | **0** | unchanged |
| plugin-only, signature forced to `force-change` | **1** | updated, `a98c56e2…` |
| normal theme request (plugin probe, before CB-1b) | **1** | unchanged |

The last row was **CB-1b**, not a plugin regression: `inc/functions/custom-post-types.php` still called
`flush_rewrite_rules(false)` on every `init` at CB-1 time. It was fixed in CB-1b (§8.2); CB-1 removed the plugin
half of the per-request cost.

**Probe / smoke:**
- `ct_cb_probe.php`: **23/23** on PHP 8.3.14 and 8.4.0 (static counts + signature + CPT/taxonomy contract +
  `hotel`/`tour` rewrite rules). `SIGNATURE=a98c56e2…`; `RULES=353`.
- HTTP `GET /`, hotel 181 (`/hotel/demo-hotel-cairo/`), tour 184 (`/tour/demo-tour-cairo/`): **200**, **0**
  Fatal/Warning/Notice/Deprecated; sizes 50,753 / 88,475 / 81,483 B.
- PHP 8.4 runtime probe: plugin loads and the contract is intact; the only observed deprecation remains the
  Redux vendor `ReduxFramework::$apiHasRun` notice, not plugin code.
- DB: orders 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0, service bookings 0;
  `ct_db_version=2.0`, `ct_db_schema_version=2.0`; one new option `ct_booking_rewrite_signature`. No table or
  row deletion.
- Docs encoding: `ct_p35_docs_check.ps1` exit 0; 0 BOM and 0 replacement characters across the seven docs.

**Not exercised:** a real plugin activation/deactivation through `wp-admin` (the option-delete request is the
activation-equivalent), a real Redux permalink save (signature change was simulated), and a real HTTP request
served by PHP 8.4 (CLI 8.4 only; the Apache site runs 8.3.14).

**Backup / rollback:** pre-change `…\ct_cb_backup_20261105`; post-change snapshot
`…\ct_cb_modified_20261105`; docs backup `…\ct_cb_docs_backup_20261105`; docs snapshot
`…\ct_cb_docs_modified_20261105`. Restore `ct-booking.php` and delete `ct_booking_rewrite_signature`; no schema
rollback.

**Status:** CB-1 **DONE (2026-11-05)**. CB-1b and CB-2 are **DONE and APPROVED (2026-11-06)**;
CB-3 and CB-4 are **DONE and APPROVED**.

### 8.2 CB-1b - Theme `visa` rewrite flush

**Scope:** `inc/functions/custom-post-types.php` (theme code). CB-1b was approved separately after CB-1 because
the theme still regenerated `rewrite_rules` on every request.

**Change:** removed the `flush_rewrite_rules(false)` call from `register_visa_post_type()`. Added
`ct_maybe_flush_rewrite_rules()` on `init` priority 99 and the `ct_theme_rewrite_signature` option. Signature =
md5 of `CT_VERSION` + `visa` + `visa-category` + `state` + `visa_permalink`; flush and `update_option()` only when
the stored value differs. Theme activation/update and `visa_permalink` changes still flush once. No
CPT/taxonomy, table, capability or schema change; the theme file now has exactly one `flush_rewrite_rules` call.

**Isolated per-request evidence** (temporary mu-plugin probe counted `pre_update_option_rewrite_rules`; both
signature options were deleted through a raw DB connection before the first request; probe removed afterwards;
inactive copy in `…\ct_cb1b_probe_mu_20261105.php.txt`, log in `…\ct_cb1b_probe.log`):

| Request / why | `rewrite` updates | Signature result |
|---|---:|---|
| first, both options deleted (activation-equivalent) | **1** | both added, `1bd9de70…` / `a98c56e2…` |
| second, signatures match | **0** | unchanged |
| third, signatures match | **0** | unchanged |
| theme signature forced to `force-theme` | **1** | theme updated to `1bd9de70…`; plugin unchanged |
| plugin signature forced to `force-plugin` | **1** | plugin updated to `a98c56e2…`; theme unchanged |

WordPress deduplicated the two `flush_rewrite_rules(false)` requests on the first request. The plugin's CB-1
signature and the theme's CB-1b signature update independently.

**Probe / smoke:**
- `ct_cb1b_probe.php`: **19/19** on PHP 8.3.14 and 8.4.0 (one theme flush, both signature formulas, `visa` /
  `visa-category` / `state` registration, `visa` / `visa-category` / `state` / `hotel` / `tour` rewrite rules).
- `ct_cb_probe.php`: **23/23** on both versions; plugin signature unchanged.
- Full theme lint **173/173** and plugin lint **2/2** on PHP 8.3.14 + 8.4.0.
- HTTP `GET /`, hotel 181, tour 184, `/visa/`, `/?post_type=visa`: **200**; **0**
  Fatal/Warning/Notice/Deprecated. Rewrite rule count **353**.
- DB: `wp_ct_order` 4, products 5 (IDs 207-211), product categories 34-36 present (3 term-taxonomy rows),
  terms 38, posts 138, options 479; one new option `ct_theme_rewrite_signature`. No table or row deletion.
- Docs encoding: `ct_p35_docs_check.ps1` exit 0; 0 BOM and 0 replacement characters across the seven docs.

**Not exercised:** a real theme switch/update and a real Redux `visa_permalink` save (the option-delete and
forced-signature requests are the equivalents); a real HTTP request served by PHP 8.4 (CLI 8.4 only; Apache runs
8.3.14). Local `visa` content is empty, so the populated archive/term templates were not exercised.

**Backup / rollback:** pre-change `…\ct_cb1b_backup_20261105` (`custom-post-types.php` + `manifest.txt`);
post-change snapshot `…\ct_cb1b_modified_20261105`; docs backup `…\ct_cb1b_docs_backup_20261105`; docs snapshot
`…\ct_cb1b_docs_modified_20261105`. Restore `inc/functions/custom-post-types.php` and delete
`ct_theme_rewrite_signature`; no schema rollback.

**Status:** CB-1b **DONE (2026-11-05)** and **APPROVED (2026-11-06)**. CB-2 is **DONE and APPROVED
(2026-11-06)**; CB-3 and CB-4 are **DONE and APPROVED**.

### 8.3 CB-2 - Room-type menu capability guard

**Scope:** `wp-content/plugins/ct-booking/ct-booking.php`, function `register_room_type_post_type()`.

**Change:** changed the `show_in_menu` condition from `if (current_user_can('manage_options'))` to
`if (is_admin() && current_user_can('manage_options'))`. Front-end requests now skip the capability check;
administrators with `manage_options` keep the room-type submenu under Hotels (`edit.php?post_type=hotel`). No
CPT/taxonomy, table, capability, option or schema change.

**Probe:** `ct_cb2_probe.php` **9/9** on PHP 8.3.14 and 8.4.0 (evidence log
`…\ct_cb2_probe_evidence_20261105.log`):
- static: the old unguarded snippet is absent and the `is_admin()` guard is present;
- front-end direct registration with user 1 (`is_admin()` false): `show_in_menu=true` and **0**
  `manage_options` checks;
- simulated admin (`WP_ADMIN` true + user 1): `show_in_menu='edit.php?post_type=hotel'` and **1**
  `manage_options` check originating in `register_room_type_post_type()`.

**Probe / smoke:**
- Plugin lint **2/2** on PHP 8.3.14 + 8.4.0; `ct_cb_probe.php` **23/23** on both versions.
- HTTP `GET /`, hotel 181, tour 184, `/visa/`: **200**; **0** Fatal/Warning/Notice/Deprecated.
- DB rows: `wp_ct_order` 4, products 5 (IDs 207-211), product categories 34-36 present (3 term-taxonomy rows),
  terms 38; no table or row deletion. Options moved 479 -> 483 because four normal
  WooCommerce/action-scheduler/theme-file transients appeared during the smoke; CB-2 added no option or schema.
- Docs encoding: `ct_p35_docs_check.ps1` exit 0; 0 BOM and 0 replacement characters across the seven docs.

**Not exercised at task time:** a real wp-admin login/session and rendered Hotels -> Room Types submenu; the
admin branch was simulated in CLI with `WP_ADMIN` and user 1. Front-end behavior was smoke-tested over HTTP
(no user). **Manual QA follow-up (2026-11-07, §11):** a real wp-admin session for user 1 rendered the dashboard
and the Hotels -> Room Types screen, closing this real-session caveat; no capability or DB change was made.

**Backup / rollback:** pre-change `…\ct_cb2_backup_20261105` (7 plugin files + `SHA256SUMS.txt`); post-change
snapshot `…\ct_cb2_modified_20261105`; docs backup `…\ct_cb2_docs_backup_20261105`; docs snapshot
`…\ct_cb2_docs_modified_20261105`. Restore `ct-booking.php`; no schema or DB rollback.

**Status:** CB-2 **DONE (2026-11-05)**; review **PASS (2026-11-06)**, **APPROVED (2026-11-06)**. CB-3 and CB-4 are **DONE and APPROVED**.

### 8.4 CB-3 - Plugin PHP requirement and version bump

**Scope:** `wp-content/plugins/ct-booking/ct-booking.php` header and `REWRITE_VERSION`.

**Change:** header `Version: 1.2` -> `Version: 1.2.1`; added `Requires PHP: 8.3`; `REWRITE_VERSION` 1.2 ->
1.2.1. No code logic, CPT/taxonomy, table, capability or schema change. The signature changed from
`a98c56e2a9cca3f607fc08dda916c0fe` to `9673db0383f96a544934745de7de6c8b`, so the first request after the version
change flushes once.

**Probe:** `ct_cb3_probe.php` **13/13** on PHP 8.3.14 and 8.4.0 (evidence log
`…\ct_cb3_probe_evidence_20261106.log`):
- `get_file_data()` returns header `Version=1.2.1` and `Requires PHP=8.3`;
- `CT_Booking::REWRITE_VERSION` is `1.2.1`, matches the header, and the runtime PHP satisfies the requirement;
- the stored plugin signature is `9673db03…`, matches the 1.2.1 formula, and rewrite rules are **353** with
  `hotel` and `tour` rules present.

**Per-request evidence:**
- Actual version bump: first request `/wordpress/?ct_cb3=first` **200** changed the signature
  `a98c56e2…` -> `9673db03…`; the next request **200** made no signature or rewrite change. Log
  `…\ct_cb3_flush_version_bump_20261106.log`.
- Forced old signature: first request changed the signature and fired `generate_rewrite_rules` **once**; the
  second request fired it **0** times. The `rewrite_rules` option itself did not change because the generated
  rules were already current. Log `…\ct_cb3_flush_forced_20261106.log`; inactive probe copy
  `…\ct_cb3_probe_mu_20261106.php.txt`.

**Probe / smoke:**
- Plugin lint **2/2** on PHP 8.3.14 + 8.4.0; `ct_cb_probe.php` **23/23** and `ct_cb2_probe.php` **9/9** on both.
- HTTP `GET /`, hotel 181, tour 184, `/visa/`: **200**; **0** Fatal/Warning/Notice/Deprecated.
- DB: options **479**, plugin/theme signature rows **1/1**, `wp_ct_order` 4, products 5 (IDs 207-211),
  product categories 34-36 present, terms 38; no table or row deletion.
- Docs encoding: `ct_p35_docs_check.ps1` exit 0; 0 BOM and 0 replacement characters across the seven docs.

**Not exercised:** WordPress's `Requires PHP` activation/update guard on PHP < 8.3; only 8.3.14 and 8.4.0 are
installed. The header was verified with `get_file_data()` and the plugin was linted/loaded on both versions.

**Backup / rollback:** pre-change `…\ct_cb3_backup_20261106` (7 plugin files + `SHA256SUMS.txt`); post-change
snapshot `…\ct_cb3_modified_20261106`; docs backup `…\ct_cb3_docs_backup_20261106`; docs snapshot
`…\ct_cb3_docs_modified_20261106`. Restore `ct-booking.php`; no schema or DB rollback. Restoring the old version
will trigger one signature flush on the next request.

**Status:** CB-3 **DONE (2026-11-06)**. CB-4 **DONE (2026-11-06)**; see §8.5. **CB-3 and CB-4 review: APPROVED (2026-11-06).**

### 8.5 CB-4 - Final plugin verification

**Scope:** read-only final verification of `wp-content/plugins/ct-booking/**` plus the contract, rewrite and DB
state. **No code, schema, capability or option change was made in CB-4.** The plugin remains at the CB-3 state.

**Environment:** `http://localhost/wordpress/`, theme `citytours` active, `ct-booking` **1.2.1** active,
WordPress 7.1.4, MySQL 9.x; PHP CLI **8.3.14** and **8.4.0**. The Apache site serves PHP **8.3.14**; PHP 8.4.0
was validated through CLI probes and the CLI renderer. No active mu-plugin/test harness remains.

**Plugin metadata and contract:**
- `get_plugin_data()` returns `Name=CTBooking`, `Version=1.2.1`, `RequiresPHP=8.3`, `TextDomain=ct-booking`,
  `DomainPath=/languages/`; `CT_Booking::REWRITE_VERSION` is `1.2.1` and matches the header.
- `is_plugin_active('ct-booking/ct-booking.php')` is **yes**. The plugin directory contains **7 files / 2 PHP
  files**; `uninstall.php` is still a no-op guard (`WP_UNINSTALL_PLUGIN` + `exit` only).
- The plugin registers `hotel`, `room_type`, `tour`, `faq` and the `district`, `hotel_facility`, `tour_type`,
  `tour_facility`, `faq_cat` taxonomies; the theme adds `visa`, `visa-category` and `state`. No role,
  capability, CPT/taxonomy or schema change.

**Probes and lint:**
- `ct_cb3_probe.php` **13/13** on both PHP versions: header `Version=1.2.1`, `Requires PHP=8.3`,
  `REWRITE_VERSION` sync, runtime PHP satisfies, stored signature `9673db03…`, **353** rules with hotel/tour.
- `ct_cb_probe.php` **23/23**, `ct_cb2_probe.php` **9/9**, `ct_cb1b_probe.php` **19/19** on both versions.
- Translation probe **134/134** calls use `ct-booking`; the caps snapshot shows the pre-existing
  `service_provider` role plus the standard roles, and confirms that CB-4 added no role or capability.
- Plugin lint **2/2** and full theme lint **173 / 0** on PHP 8.3.14 + 8.4.0.
- Evidence: `…\ct_cb4_final_evidence_20261106.log`; probe-only log `…\ct_cb4_probe_evidence_20261106.log`.

**Normal-request rewrite evidence:** a temporary mu-plugin logged `generate_rewrite_rules` and updates to
`ct_booking_rewrite_signature`, `ct_theme_rewrite_signature` and `rewrite_rules`. After the log was cleared,
home, hotel 181, tour 184, `/visa/`, hotel archive, tour archive and an unauthenticated `/wp-admin/` request
produced **0** log lines: no flush and no signature/option update. The probe was removed; inactive copy
`…\ct_cb4_probe_mu_20261106.php.txt`; summary `…\ct_cb4_flush_evidence_20261106.log`.

**HTTP smoke:** 11 front-end URLs resolved **200** with **0** Fatal/Warning/Notice/Deprecated in the response
bodies (home, hotel 181, tour 184, both hotel/tour permalinks, `/visa/`, hotel/tour archives, hotel/tour carts,
`/shop/`). The two empty hotel/tour cart requests start with **302** to the hotel archive / home before
resolving. Unauthenticated `/wp-admin/` returns the expected **302** to `wp-login.php`. Evidence:
`…\ct_cb4_http_20261106\summary.txt`.

**Database:** posts **138**; WooCommerce orders **0** (HPOS); theme `wp_ct_order` **4**; products **5**
(IDs 207-211); terms **38**; product-category terms 34-36 present (**3** term-taxonomy rows); options **479**;
theme/plugin signature rows **1/1** (`1bd9de70…` / `9673db03…`). No table or row was deleted.

**Runtime sweep:** At CB-4 time, 14 URLs on each PHP version reported the known **8 Redux vendor
deprecations** plus one theme `ct_rating_smiles()` null-to-`round()` deprecation at
`inc/functions/functions.php:1006` (1 issue on most URLs, 5 on the hotel single) and the pre-existing core
`_load_textdomain_just_in_time` notice on the hotel single; **no plugin-owned issue**. The theme residual was
closed in **P3-6** (2026-11-06, §7.11); it remains part of the CB-4 historical baseline. Evidence:
`…\ct_cb4_sweep_83.txt`, `…\ct_cb4_sweep_84.txt`.

**Docs encoding:** `ct_p35_docs_check.ps1` exit **0**; 0 BOM and 0 replacement characters across the checked
docs after the CB-4 edits.

**Not exercised:** a real wp-admin login/session and rendered Hotels -> Room Types submenu (CB-2 remains
CLI-simulated); WordPress's `Requires PHP` activation/update guard on PHP < 8.3; a real HTTP request served by
PHP 8.4 (CLI only); a populated visa archive/term template and cart/checkout with items.

**Backup / rollback:** no production code change, so no code rollback is required. Final plugin snapshot
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb4_plugin_final_20261106` (7 files + `SHA256SUMS.txt`); docs
backup `…\ct_cb4_docs_backup_20261106`; docs snapshot `…\ct_cb4_docs_modified_20261106`. Restoring the docs from
the backup is the only rollback; the DB is unchanged.

**Status:** CB-1 through CB-4 **DONE**; **CB-1b, CB-2, CB-3 and CB-4 APPROVED (2026-11-06)**.

**Review sign-off (2026-11-06):** the project owner approved P3-6, CB-3 and CB-4, then approved P3-7 together
with the previously pending P3-4/P3-5/P3-5a-d, CB-1b and CB-2. No code, schema, capability or option change was
made during sign-off. Manual QA and production rollout remain open.

### 8.6 CB-5 - Bundled ct-booking.zip sync (2026-11-11)

**Scope:** theme-side installer bundle only. No change to the active plugin directory, DB, options, capabilities
or schema. Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb5_backup_20261111`
(`ct-booking.zip.bak` 6,513 bytes, `template-functions.php.bak`).

**Finding:** `inc/plugins/ct-booking.zip` still contained upstream **1.2** (6,513 bytes) while the active fork is
**1.2.1** (20,449-byte `ct-booking.php`, `Requires PHP: 8.3`, signature-based rewrite flush). TGM declared
`version => '1.2'`, so it would not flag the mismatch. The zip also lacked `languages/ct-booking-ar.po/.mo`.

**Change:** rebuilt the zip from `C:\wamp64\www\wordpress\wp-content\plugins\ct-booking` with one top-level
`ct-booking/` folder and forward-slash entry names via PHP `ZipArchive`; bumped TGM to `1.2.1`
(`inc/functions/template-functions.php:1370`). New zip **10,251 bytes**, SHA-256
`3FD4AF0BADE019F12EA18F4D6FCB66438EDCA8ABA0006BA54F02F7260AF10928`.

**Verification:**
- Extracted zip vs live plugin: **0 SHA-256 differences** across all **7** files and **0** missing files in
  either direction; **0** entries contain a backslash.
- Zip `ct-booking.php` header: `Version: 1.2.1`, `Requires PHP: 8.3`, `Text Domain: ct-booking`.
- `php -l` on **8.3.14** and **8.4.0**: `template-functions.php`, live `ct-booking.php`, `uninstall.php` all
  clean (3/3 per version).
- Live plugin SHA-256 set before/after is identical (7/7); `active_plugins` unchanged; home **200**
  (183,035 bytes). No DB write.
- TGM array at line 1367-1370: `slug=ct-booking`, `source=/plugins/ct-booking.zip`, `version=1.2.1`.

**Rollback:** restore `ct-booking.zip.bak` and either restore `template-functions.php.bak` or set the version
line back to `1.2`. No DB rollback.
**Status:** DONE / REVIEW PENDING (2026-11-11).

---

## 9. Remaining-task review (2026-11-06)

**Scope:** read-only re-review of the pending **P3-4**, **P3-5**, **P3-5a**, **P3-5b**, **P3-5c**, **P3-5d**,
**CB-1b** and **CB-2** tasks. No code, schema, option, capability or database change was made during this review.

**Re-run evidence (PHP 8.3.14 + 8.4.0):**
- P3-4 static **7/7**, escaping **8/8**; Arabic locale maps `Home`/`Configure` to `الرئيسية`/`تهيئة`.
- P3-5b cart probe **8/8**; live admin-ajax with missing and malformed nonce returned **200** JSON `success:0`
  for all four actions (**4/4 + 4/4**).
- P3-5c/P3-5d probe **19/19**; `RAW_THE_TITLE=0`; all **8** raw `unserialize()` calls pass
  `allowed_classes=false`; object payload is not instantiated.
- CB-1b **19/19**, CB-2 **9/9**, CB-1 **23/23**, CB-3 **13/13**; rewrite rules **353**; signatures
  `1bd9de7019c050fa6f15255d2fbf0b0d` (theme) and `9673db0383f96a544934745de7de6c8b` (plugin).
- Admin regression: hotel order **8/8**, tour order **12/12**, review add screen PASS.
- Lint: theme **173** + plugin **2** files, **0** failures on both PHP versions.
- HTTP: both removed artifacts **404**; home, hotel 181, tour 184, post, contact, hotel cart and tour cart
  **200**, 0 Fatal/Warning/Notice/Deprecated; home starts `<!DOCTYPE html>`.
- DB unchanged: `wp_ct_order` 4, hotel bookings 2, tour bookings 2, vacancies 2, reviews 0, currencies 0,
  service bookings 0; posts 138, WC orders 0, products 5, terms 38, options 479, signature rows 1/1.
- Docs encoding: 0 BOM / 0 replacement characters.

**Result:** **PASS at review time; APPROVED (2026-11-06).** No blocking finding. Two non-blocking residuals are outside
the reviewed task scopes: `maybe_unserialize()` at `inc/admin/hotel/reviews-admin-panel.php:661` (rating detail
is written as numeric-only arrays; no HTTP object path) and the WooCommerce-only shop title in
`inc/functions/template-functions.php:1666` (admin-controlled; the integration remains optional/off).

**Follow-up (2026-11-06):** both residuals were closed in **P3-7** (§10); one identical
`maybe_unserialize()` occurrence and the product-page breadcrumb sibling were included. The audit trail above
is preserved as the pre-fix review.

---

## 10. P3-7 - Review residual hardening (2026-11-06)

**Task:** close the two non-blocking residuals from §9, plus two related occurrences found during verification
(the payment `other` read and the product-page breadcrumb sibling). The task makes no DB, schema, option,
capability or JS write.

**Files changed:**
- `inc/admin/hotel/reviews-admin-panel.php:661`: `maybe_unserialize()` replaced with
  `is_serialized()` + `@unserialize(..., ['allowed_classes' => false])` and an array fallback.
- `inc/functions/template-functions.php:1561,1666`: WooCommerce shop breadcrumbs now use
  `esc_url(get_permalink($shop_page_id))`, `esc_attr(get_the_title($shop_page_id))` and
  `esc_html__('Shop', 'citytours')`. Line **1666** was the reported `product_cat` residual; line **1561** is the
  product-page sibling found while verifying, previously raw URL/label.
- `inc/lib/payment/main.php:253`: the second theme-owned `maybe_unserialize()` call (`$order_data['other']`) uses
  the same safe pattern. The WP importer call remains excluded vendor scope.

**Behavior preserved:** serialized rating/order arrays still deserialize; serialized objects are returned as
`__PHP_Incomplete_Class` by `allowed_classes=false` and then fall back to an empty array; non-serialized scalars
and malformed payloads fall back to arrays. The review panel still skips non-array rating detail. Shop links keep
the translated label and valid URL; hostile title/URL payloads are encoded/removed.

**Verification (PHP 8.3.14 + 8.4.0):**
- P3-7 probe **24/24** on both versions: no `maybe_unserialize()` in the three changed files, safe pattern
  present in the review and payment paths, all three breadcrumb escapes present with no raw shop title/URL,
  **10** in-scope raw `unserialize()` calls all pass `allowed_classes=false`, object payload not instantiated,
  malformed/plain payloads fall back to arrays, malicious title encoded and `javascript:` URL removed.
- P3-4 static **7/7**, escaping **8/8**; P3-5c/P3-5d **19/19**; review add screen PASS; hotel order **8/8**;
  tour order **12/12**.
- Lint: theme **173 / 0**, plugin **2 / 0** on both PHP versions.
- Security scan: `UNSERIALIZE=10 (files=8)`, all with `allowed_classes=false`; `maybe_unserialize` remains only
  in the excluded `inc/lib/importer/wordpress-importer.php`; `DANGEROUS_EXEC=0`, `RAW_THE_TITLE=0`,
  `SENSITIVE_ARTIFACTS=0`.
- HTTP: home, `/hotel/`, `/tour/`, `/visa/`, hotel 181, tour 184, contact, cart, `/shop/`, product 207 and
  product categories 34/36 all **200** with 0 Fatal/Warning/Notice/Deprecated patterns; product/category
  breadcrumb renders the escaped `Shop` link. Both removed artifacts **404**.
- DB: `wp_ct_order` 4, hotel/tour bookings 2/2, vacancies 2, reviews 0, currencies 0, service bookings 0;
  posts 138, WC orders 0, products 5 (207-211), terms 38, signature rows 1/1, theme/plugin signatures unchanged.
  Option rows **477** vs the prior snapshot **479**: no P3-7 code path writes options; the two-row difference is
  consistent with transient churn during HTTP smoke. All checked persistent options (`ct_theme_rewrite_signature`,
  `ct_booking_rewrite_signature`, `ct_db_version`, `ct_db_schema_version`, `rewrite_rules`, `active_plugins`,
  `cron`, WooCommerce page/version options) are present.
- Docs encoding: 0 BOM / 0 replacement characters after the update.

**Not exercised:** live PayPal DoDirectPayment (no sandbox credentials); the changed `other` read is covered by
the same safe-pattern/object-payload probe as the review path. Manual QA and production sign-off remain open.

**Backup / rollback:** pre-change PHP `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p37_backup_20261106`
(3 files + `manifest.json`); docs backup `…\ct_p37_docs_backup_20261106`; post-change snapshot
`…\ct_p37_modified_20261106`. Restore the three PHP files and the five docs to roll back; no DB rollback.

**Status:** P3-7 **DONE (2026-11-06)**; **APPROVED (2026-11-06)**. This closes the two §9 residuals; it does not
replace manual QA or production sign-off.

---

## 11. Manual QA execution (2026-11-07)

**Scope:** local manual pass of `qa-checklist.md`; **PARTIAL / HOLD**. The observation pass made no PHP, plugin,
schema, option, capability or production setting change and created no order. The owner then approved the
**QA-01/QA-01b** checkout fix, which was applied and verified afterward (§12). Detailed row-by-row results are in
`qa-checklist.md §12`.

**Environment:** Apache 2.4.62 / PHP 8.3.14 for HTTP; PHP 8.4.0 for CLI and `cli-server` HTTP probes (§19.17);
locale `ar`. A real wp-admin session for user 1 was created for the pass; its token expired and no admin cookie was
retained.

**Results:**

- **Public routes:** `/`, `/hotel/`, `/tour/`, hotel 181, tour 184, `/contact-us/`, `/login/`, WC product 207,
  WC categories 34/36, search/query archives and `/visa/` returned **200**; `/nonexistent-qa-url/` and both removed
  P3-5a artifacts returned **404**. `/faq/` redirects to `/faqs` and then **404s** because there are 0 published
  `faq` posts. Pages 176/178 are empty with the default template, so the contact form, login form and captcha do
  not render.
- **Hotel:** room 182/183 cart add, server-side hidden-price tamper (posted 1 -> total 500), quantity 2 -> 1,000,
  zero-count rejection, populated checkout validation/nonce/honeypot, invalid-nonce submit `success:0`, and
  confirmation 2181/1531 all passed. Reversed/same-day dates render the no-availability message without warnings.
- **Tour:** date + 2 adults -> 600, cart update, zero/negative rejection, populated checkout validation/nonce/
  honeypot, invalid-nonce submit `success:0`, and confirmation 50411/4898 all passed. Invalid PIN/missing PIN did
  not leak order data.
- **Endpoints:** legacy contact/newsletter GET **405**, missing nonce rejected, valid nonce + invalid e-mail
  rejected, honeypot rejected; legacy review endpoints GET **405** and missing nonce rejected; review AJAX
  `get_more_reviews` **403**, `submit_review` and wishlist missing nonce JSON `success:0`. No mail was sent.
- **Currency/session:** `eur` accepted, invalid `zzz` falls back to `usd`, prices stay 500.00 at 1:1 because the
  currency table is empty; `PHPSESSID` is `HttpOnly; SameSite=Lax` (no `Secure` on local HTTP).
- **wp-admin:** real dashboard/menu, Theme Options, hotel/tour order lists, vacancies, reviews, currencies,
  demos, sidebars, room types, order edit 1-4 and add screens rendered. No save/delete/bulk action was run.
  Theme Options emitted 133 PHP warnings, mostly Redux `field_text.php` (vendor/config-owned).
- **Console:** no theme JavaScript errors on the checkout pages; only the known Google Maps `NoApiKeys` and
  missing `loading=async` warnings.
- **DB:** unchanged after the pass - 4 theme orders, 2 hotel bookings, 2 tour bookings, 2 vacancies, 0 reviews,
  0 currencies. The invalid-nonce submits did not insert a fifth order.

**New defects:**

- **QA-01 (medium, fixed 2026-11-07):** `templates/hotel/checkout.php:231` undefined
  `$ct_options['hotel_terms_page']` warning on a populated checkout. Fixed and re-verified; see §12.
- **QA-01b (medium, fixed 2026-11-07):** `templates/tour/checkout.php:235` undefined
  `$ct_options['tour_terms_page']` warning on a populated checkout. Fixed and re-verified; see §12.
- **QA-02 (fixture):** `faq` has 0 published posts; `/faq/` -> `/faqs` **404**.
- **QA-03 (fixture):** pages 176/178 are empty and use the default template; no contact/login/captcha form.
- **QA-04 (low, closed 2026-11-18 - §19.19):** four duplicate `Set-Cookie: selected_currency=...` headers when the
  selected currency had no symbol row (empty `wp_ct_currencies`); a request-scope `static` guard now sends it once.
- **QA-05 (vendor/config):** 133 PHP warnings on Theme Options, mostly Redux `field_text.php`.

**Not exercised:** order creation/confirmation e-mail, admin save/delete/bulk, published contact/login/captcha,
wishlist round-trip, rate-limit exhaustion, real PHP 8.4 HTTP, cross-browser/viewport/accessibility, P0-9
real-browser CSS sign-off, PayPal sandbox, production rollout. **Production sign-off is not granted.**

---

## 12. QA-01/QA-01b - Checkout terms-page warning guard (2026-11-07)

**Task:** close the two PHP 8 undefined-array-key warnings found on the populated hotel and tour checkout
screens; owner approved the fix after the manual QA report. No schema, option, capability or DB change.

**Files changed:** `templates/hotel/checkout.php`, `templates/tour/checkout.php`.

**Change:** each template now computes `$terms_page_id` with `isset()` + `absint()` and `$terms_url` with
`ct_get_permalink_clang()`. The policy block renders the escaped link only when a terms page exists; when the
option is absent/empty it renders the existing translated consent sentence as plain text via
`wp_strip_all_tags()` + `esc_html()`, so no empty/dead link is emitted. The form, nonce, honeypot, totals and
payment fields are unchanged. The old commented `if` blocks remain commented.

**Verification (PHP 8.3.14 + 8.4.0):** full in-scope theme lint **173 / 0**; populated hotel checkout
(`uid=1812026-11-082026-11-09`) and tour checkout (`uid=18411/08/2026`) return **200**, render the booking form
and policy, and contain **0** `Warning:`/`Notice:`/`Deprecated:`/`Fatal error` patterns. The policy shows the
Arabic translated consent text with no dead link. No order was created; DB remains 4 theme orders / 2 hotel
bookings / 2 tour bookings / 0 reviews / 0 currencies. `ct_get_permalink_clang()` already returns an escaped
permalink; the configured-link branch additionally applies `esc_url()`. Evidence log:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa01_final_20261107.log`.

**Backup / rollback:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa01_backup_20261107` (`hotel-checkout.php`,
`tour-checkout.php`, `SHA256SUMS.txt`); post-change snapshot `…\ct_qa01_modified_20261107`; restore both templates; no
DB rollback.

**Status:** **APPLIED / DONE (2026-11-07)**. QA remains **PARTIAL / HOLD** for the blocked order-creation and
admin/destructive checks; production sign-off is not granted.

---

## 13. Demo content fixtures + follow-up form/FAQ/wishlist checks (2026-11-07)

**Task:** create the missing local demo pages/content and option mappings needed to exercise contact,
login/registration/captcha, FAQ and wishlist without touching code, schema, capabilities or production settings.
The owner had authorised demo content insertion for continued QA.

**Pre-change backup:** full database dump
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_content_backup_20261107\wordpress_before_demo_content.sql`
(**1,035,677** bytes, SHA256 `A8CE06FFCFA31C4994906A446E1A7EBA188A5A3E6D0B6ACDAE4F6762DF20D30F`). Docs backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_demo_docs_backup_20261107`. Evidence:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_demo_final_20261107.log`.

**Fixtures created / assigned:**

- Page **176** `/login/`: title `تسجيل الدخول`, template `templates/template-login.php`;
  `citytours[login_page] = 176`.
- Page **178** `/contact-us/`: title `اتصل بنا`, template `contact.php`.
- New page **218** `/terms-and-conditions/`: title `الشروط والأحكام`, Arabic demo terms content;
  `citytours[hotel_terms_page] = 218` and `citytours[tour_terms_page] = 218`.
- New page **219** `/faqs/`: title `الأسئلة الشائعة`, template `templates/template-faq.php`.
- New `faq_cat` terms **39** `الحجوزات` / `bookings`, **40** `الدفع` / `payments`, **41** `الحساب` / `account`;
  six published `faq` posts **220–225** (two per category).
- No `users_can_register`, payment, currency, WooCommerce or code setting changed. No order, booking, review or
  user was created.

**HTTP and form results (Apache/PHP 8.3.14):**

- `/login/` **200**; standard `loginform` present with `log`/`pwd`/`rememberme`/`redirect_to`, lost-password and
  signup links. Invalid credentials returned `/login/?login=failed&user=qa_no_such_user` with the Arabic error;
  no page warning.
- `/login/?action=register` **200**; `registerform` present with `ct_register_nonce` and a captcha image
  (`simple-php-captcha.php`). With `users_can_register=0`, a dummy submit returned
  `/login/?registration=disabled` and created no user; successful registration/captcha remains untested.
- `/contact-us/` **200**; `#contactform` present with `ct_contact_nonce`, offscreen `ct_hp` honeypot, required
  fields and captcha. A dummy POST with a wrong captcha rendered `كود التحقق غير صحيح`; no mail was sent and no
  PHP warning appeared. The browser console shows a duplicate Google Maps API error, separate from the known
  `NoApiKeys`/`loading=async` warnings.
- `/faqs/` **200**; 3 category headings, 6 accordion panels and `#cat_nav` links rendered. The accordion expanded
  (`panel-collapse collapse in`, height 137) and category anchors scrolled to the target section. `/faq/` now
  redirects through `/faqs` to `/faqs/` **200** with no loop.
- `/wishlist/` **200**; `templates/wishlist.php` rendered `مفضلاتك` and the login-required message. Hotel **181**
  showed the logged-out wishlist prompt, and its login link resolved to `/login/` after the option was set.
- `/terms-and-conditions/` **200**. Populated hotel checkout (`uid=1812026-11-082026-11-09`) and tour checkout
  (`uid=18411/07/2026`) each rendered one `/terms-and-conditions/` link, retained nonce + `ct_hp`, and reported
  **0** PHP warnings.
- `/faqs` returns a normal WordPress **301** to `/faqs/`; the header's slashless link therefore adds one
  canonical redirect, not a defect.

**Database after the fixtures:** users **7** (no dummy registration user), posts **149**, terms **41**, options
**490**; theme orders still **4**, hotel bookings **2**, tour bookings **2**, vacancies **2**, reviews **0**,
currencies **0**; `rewrite_rules` **353**; signatures still
`ct_theme_rewrite_signature=1bd9de70…` and `ct_booking_rewrite_signature=9673db03…`.

**Findings:**

- **QA-02 — RESOLVED (2026-11-07):** page 219, the FAQ template, 3 `faq_cat` terms and 6 published FAQ posts make
  `/faqs/` render; `/faq/` reaches it with no 404.
- **QA-03 — RESOLVED (2026-11-07):** page templates and `login_page=176` make the contact, login and registration
  forms render with nonce/captcha/honeypot fields.
- **QA-06 (low; found 2026-11-07, resolved 2026-11-09 in section 17):** contact page loaded Google Maps
  JavaScript twice (one direct no-key URL and the keyed copy), causing a console error; no PHP error.
- **QA-07 (found 2026-11-07; resolved in §15):** `users_can_register=0` while the header/template still offered
  signup and the direct register form was reachable; submission silently returned
  `/login/?registration=disabled`. Registration was enabled and the UI guarded on 2026-11-08.

**Status:** demo fixtures **DONE (2026-11-07)**; QA-02/QA-03 closed. At that time registration success and the
authenticated wishlist round-trip were still pending; both were verified in §14, and QA-07/QA-08 were resolved in
§15. QA remains **PARTIAL / HOLD** for order creation/e-mail, destructive admin actions, QA-04, PHP 8.4 HTTP,
cross-browser/accessibility, PayPal and production rollout. QA-06 was resolved later in section 17.

---

## 14. Registration/captcha + authenticated wishlist follow-up (2026-11-08)

**Task:** with owner approval, temporarily enable registration and create one disposable user to exercise the
real registration/captcha path, then verify authenticated hotel/tour wishlist add/remove and restore state.

**Pre-change backup:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_registration_backup_20261108\wp_options_users_usermeta.sql`
(561,789 bytes; `wp_options`, `wp_users`, `wp_usermeta`). Evidence:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_registration_final_20261108.log`. No code was changed.

**State before the follow-up:** `users_can_register=0`, `default_role=subscriber`, users **7**; no test user/email.
The registration page and captcha image rendered at `/login/?action=register`.

**Results:**

- Temporary `users_can_register=1`; the page captcha code was read from the browser's server-side PHP session
  (not bypassed) and submitted through the normal `registerform`.
- Valid registration created subscriber **8** `qa_captcha_test` / `qa-captcha@example.test`, redirected to
  `/login/?checkemail=registered`, and showed the Arabic check-email message. No PHP warnings.
- Wrong captcha returned to `/login/?action=register` with `ERROR: CAPTCHA is incorrect.`, retained the form
  values and created no user.
- **QA-08 (medium/code, open):** the form's `pwd` field is ignored by core `register_new_user()` (core accepts
  only login/email and generates its own password). Login with the chosen password failed immediately after
  registration. For QA only, `wp_set_password()` set a known password; do not treat the form's password field as
  functional until fixed.
- Authenticated hotel wishlist: add **181** -> user meta `wishlist=['181']`; `/wishlist/` rendered the hotel;
  remove -> `[]`; reload showed the Arabic empty state. Tour **184** add/remove also passed. No PHP warnings and
  no AJAX nonce alert (`ct_ajax_nonce` present).
- Cleanup: test user deleted, usermeta **0**, `users_can_register=0`, QA rate-limit transients removed. Final DB:
  users **7**, posts **149**, terms **41**, options **488**, orders **4**, hotel/tour bookings **2/2**, vacancies
  **2**, reviews **0**, currencies **0**, rewrite rules **353**. Browser returned to logged-out state. All seven
  public routes returned **200** after cleanup; a final dummy registration still returned
  `/login/?registration=disabled` and created no user.

**Findings at that time:** QA-07 was open (signup exposure while registration was disabled); QA-08 was new
(the ignored password field). Both were resolved in §15. QA remains **PARTIAL / HOLD** for order creation/e-mail,
destructive admin actions, QA-04/QA-06, PHP 8.4 HTTP, cross-browser/accessibility, Maps/PayPal and production
rollout.

---

## 15. Registration enablement + password wiring + privacy fixture (2026-11-08)

**Task:** owner directed enabling registration, wiring the registration password field, and adding the missing
content/options/pages needed for the test environment.

**Pre-change backup:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_reg_impl_backup_20261108` contains
`functions.php`, `header.php`, `templates/template-login.php`, `SHA256SUMS.txt`, a targeted
`wp_options`/`wp_users`/`wp_usermeta` SQL dump, and `page3_and_options_before.json`. Modified-file snapshot:
`ct_reg_impl_modified_20261108`. Evidence: `ct_qa_registration_enable_pwd_20261108.log`.

**Code changes:**

- `functions.php`: `custom_captcha_check()` validates nonce, rate limit, captcha and a minimum 8-character
  password; failures redirect back to the theme registration page with the error and retained username/email.
  `ct_apply_registration_password()` hooks `user_register` at priority 5, verifies `ct_register_nonce`, and calls
  `wp_set_password()` with the submitted `pwd` (WordPress stores the hash).
- `header.php`: signup link wrapped in `get_option('users_can_register')`.
- `templates/template-login.php`: registration branch guarded; username/email/password are required; password
  uses `id=password1`, `autocomplete=new-password`, `minlength=8`; terms/privacy consent links added; successful
  registration redirects to `?registration=success`; login page shows success/disabled notices.

**Content/options:** `users_can_register=1`; `default_role=subscriber`; page **3** published as
`سياسة الخصوصية` with Arabic demo content; `wp_page_for_privacy_policy=3`; terms page **218** remains linked by
both theme options. `get_privacy_policy_url()` resolves to `/privacy-policy/`.

**Verification:**

- Short password with correct captcha: returned to `/login/?action=register` with
  `ERROR: Please choose a password of at least 8 characters.`; no user created.
- Valid registration `qa_pwd_wire` with the real session captcha/nonce: subscriber **9**, redirect
  `/login/?registration=success`, success alert. `wp_check_password()` accepted the chosen password and rejected
  a wrong one; the stored hash was 63 characters; browser login with that password reached the home page. Test
  user deleted; users returned to **7**.
- Wrong captcha with a valid password: `ERROR: CAPTCHA is incorrect.`; no user created.
- Temporarily restored `users_can_register=0`: the header signup link disappeared, `/login/?action=register`
  showed the login form plus `Registration is currently disabled.`, and no register form rendered; option restored
  to **1**.
- `/`, `/login/`, `/login/?action=register`, `/privacy-policy/`, `/terms-and-conditions/` returned **200** with
  0 PHP warnings. Privacy page has Arabic content, no tutorial markers, and a working contact link; registration
  links to terms **218** and `/privacy-policy/`.
- Full in-scope theme lint: **172 files / 0 failures** on PHP 8.3.14 and 8.4.0.

**Final DB:** users **7**, posts **150** (page-3 revision), terms **41**, options **490**; theme orders **4**,
hotel/tour bookings **2/2**, vacancies **2**, currencies **0**. QA rate-limit transients removed; no test user or
order remains.

**Rollback:** restore the three PHP files from `ct_reg_impl_backup_20261108`; restore page 3 and the three options
from `page3_and_options_before.json`; or restore the targeted options/users SQL dump for a broader rollback. No
schema or capability changed.

**Status:** **APPLIED / VERIFIED (2026-11-08)**. **QA-07 and QA-08 are resolved.**

---

## 16. Redux Theme Options fatal fix (2026-11-08)

**Trigger:** owner reported errors loading
`http://localhost/wordpress/wp-admin/admin.php?page=theme_options`. The page was ending in a fatal and emitting
133 PHP warnings.

**Pre-change backup:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_redux_constructor_fix_20261108`
contains the 15 modified Redux files under their original relative paths plus `SHA256SUMS.txt`.
Evidence: `ct_theme_options_redux_fix_20261108.log`.

**Root cause:** 15 field constructors under `ReduxCore/inc/fields/` (plus the import/export field) had been
changed to `( $parent, $field, $value )`, but the Redux caller still used `( $field, $value, $parent )` at
`ReduxCore/framework.php:1622`, `ReduxCore/framework.php:3416` and `ReduxCore/core/enqueue.php:323`. As a
result, `$this->parent` held the field array and `$this->field` held the value string. The first rendered text
field raised `PHP Fatal error: Uncaught TypeError: Cannot access offset of type string on string` at
`ReduxCore/inc/fields/text/field_text.php:72`; the same mismatch produced warnings in `field_text`,
`field_info`, `field_checkbox`, `field_section` and `field_import_export`.

**Code changes:**

- Restored the original constructor order `( $field = array(), $value = '', $parent = null )` in 15 field
  files. `$parent = null` avoids the PHP 8 optional-before-required deprecation while keeping the existing
  call sites compatible.
- `field_checkbox.php`: normalise an array value to `'1'` or `''` before writing the hidden input and calling
  `checked()`. This removes the `Array to string conversion` warning triggered by the empty currency option
  list (`wp_ct_currencies` is empty) without changing stored options.

**Verification:**

- PHP 8.3.14 lint: **15/15**; PHP 8.4.0 lint: **15/15**. `field_checkbox.php` was linted again after the value
  normalisation.
- Authenticated GET with a temporary user-1 session (no admin content changed): **HTTP 200**, **1,089,033
  bytes**, complete HTML with `</html>`, title `CityTours Theme Options`, **0** occurrences of `Fatal error`,
  `Warning:`, `Notice:`, `Deprecated:`, `Uncaught`, `Cannot access offset` or `Array to string` in the response.
- `php_error.log` byte delta for that request: **0**; no new fatal/warning/notice/deprecation lines.
- Static call-site check: `framework.php:1622/3416`, `core/enqueue.php:323` and
  `extension_customizer.php:756` all use the restored old constructor order; no `$parent`-first field
  constructor remains.
- No database, option, post, order, user, role, capability or plugin change. The old fatal and warning entries
  remain in the historical `php_error.log`; they predate the fix. The three temporary user-1 session tokens
  created for the HTTP checks were removed afterwards; the existing Chrome browser session was preserved
  (`wp_usermeta.session_tokens` count returned to 1).

**Rollback:** restore the 15 files from `ct_redux_constructor_fix_20261108` using the relative paths and
`SHA256SUMS.txt`.

**Status:** **APPLIED / VERIFIED LOCALLY (2026-11-08)**; review pending. This is a deliberate vendor-bundle
exception for a local admin fatal. **QA-05's local fatal/warnings are resolved**; a Redux vendor upgrade remains
out of scope.

---

## 17. QA-06 - Google Maps loading/console fix (2026-11-09)

**Trigger:** owner reported browser-console errors while loading theme pages and the plugin-owned hotel/tour
pages. The observed problems were duplicate Maps API requests, `Uncaught TypeError: initMap is not a function`,
`Cannot read properties of undefined (reading 'AdvancedMarkerElement')`, `NoApiKeys`, and a `google is not
defined` race in the info-box/map assets.

**Pre-change backup:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_maps_fix_20261109` contains the eight
modified PHP files under their relative paths, `citytours_option_before.json` (with an empty `map_api_key`) and
`SHA256SUMS.txt`. Post-change snapshot: `ct_maps_fix_modified_20261109`; docs snapshot:
`ct_maps_fix_docs_backup_20261109`. Evidence: `ct_maps_fix_20261109.log`.

**Code changes:**

- `inc/functions/template-functions.php`: one API URL is registered with `loading=async`,
  `callback=ctGoogleMapsCallback`, `libraries=marker` and the Redux key. The old `initMap` callback and the
  async strategy attribute are gone. `ct_google_maps_bootstrap()` prints a head queue
  (`ctWithGoogleMaps`, `ctLoadMapAssets`, `ctGoogleMapsCallback`) that waits for DOM-ready and the API
  callback. `wp_add_inline_script(..., 'before')` prints `window.ctMapAssets` with the info-box/map URLs and the
  old `theme_url`/`button_text`/`tour_icon`/`hotel_icon` localization. The info-box and map scripts are
  registered but loaded dynamically after the API callback, removing the top-level `google.maps` race.
- Removed the five hardcoded Maps API tags from `archive-hotel.php`, `archive-tour.php`, `contact.php`,
  `single-hotel.php` and `single-tour.php`.
- Wrapped the `renderMap()` calls in `ctWithGoogleMaps()` in both archives, contact, both singles,
  `templates/map.php` and the two shortcode map branches. `single-hotel.php` also queues `initMap()` and uses
  `addEventListener('gmp-click', ...)` on the advanced marker.

**Configuration change:** `citytours['map_api_key']` is now
the configured key (the same key that had been hardcoded in the templates). The stale
`citytours-transients` cache option was deleted so Redux regenerates it. No other option changed. This exposes
no new key: the same key was already present in five templates.

**Verification:**

- PHP 8.3.14 lint: **8/8** modified files; PHP 8.4.0 lint: **8/8**.
- Public HTTP sweep: `/`, `/hotel/`, `/tour/`, `/hotel/demo-hotel-cairo/`, `/tour/demo-tour-cairo/`,
  `/contact-us/`, `/login/`, `/faqs/`, `/wishlist/` and `/cart/` returned **200**; `/checkout/` redirected to
  `/cart/`. Every response had exactly **one** `maps.googleapis.com/maps/api/js` script tag with
  `loading=async` and `callback=ctGoogleMapsCallback`, plus `window.ctMapAssets` and `window.ctWithGoogleMaps`;
  no old key + `callback=initMap` tag; **0** `Fatal error`/`Warning:`/`Notice:`/`Deprecated:`/
  `Array to string conversion` markers.
- Chromium browser sweep: **0 JS exceptions**. The old `initMap is not a function`, `google is not defined`,
  `google.maps.OverlayView is not a constructor`, `AdvancedMarkerElement` undefined and `NoApiKeys` messages
  are gone. Each page made one API loader request; no local theme asset returned a failure. The
  `analytics.google.com/g/collect` request is external and was blocked/204; it is not theme-owned.
- Map rendering: clicking `View on map` on `/hotel/`, `/tour/`, hotel 181 and tour 184 opened
  `#collapseMap`, produced one map child and a **450px** map. The contact map is visible at **450px**.
- `php_error.log`: the final browser sweep added no lines (was **815,510** bytes, last write
  **2026-11-08 09:46:04**). A later read-only count diagnostic used the wrong singular table names and added two
  `wpdb` "table does not exist" lines at **2026-11-09 04:42:53** (current **815,820** bytes). The corrected
  plural-table query reports hotel/tour bookings **2/2**; no theme request or map code produced those lines.
- Remaining console message: Google's `google.maps.Marker` deprecation warning from the vendor
  `js/map.min.js`. It is non-fatal. Removing it requires a Map-ID/AdvancedMarker migration in the vendor map
  library and is outside this fix; it is recorded, not edited.
- Data unchanged: users **7**, posts **150**, terms **41**, orders **4**, hotel/tour bookings **2/2**,
  vacancies **2**, reviews **0**, currencies **0**, products **5**. Comparing the live `citytours` option with
  `citytours_option_before.json` shows exactly one changed key: `map_api_key` (`''` -> 39 characters).

**Rollback:** restore the eight files from `ct_maps_fix_20261109`; restore `citytours['map_api_key']` to `''`
from `citytours_option_before.json` (or set it back) and regenerate the Redux cache. No schema, user, order,
product, role, capability or plugin change.

**Status:** **APPLIED / VERIFIED LOCALLY (2026-11-09)**. **QA-06 is resolved** and the Maps key is configured.
The vendor Marker deprecation warning, production key referrer/billing check and production rollout remain open.

---

## 18. Booking creation + admin order QA (2026-11-10)

**Trigger:** the manual QA pass had not exercised real order creation or any wp-admin order mutations. The owner
approved disposable booking-order creation/cleanup and non-destructive admin actions for this QA. Existing theme
orders **1-4**, booking rows, WooCommerce products 207-211, categories 34-36 and settings were not to be changed.

**Backup/evidence:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_bookings_20261110_010815` contains
`before_tables.sql` (`wp_ct_order`, `wp_ct_hotel_bookings`, `wp_ct_tour_bookings`,
`wp_ct_add_service_bookings`), before/after counts and max IDs, the created-row snapshot
`created_rows_before_cleanup.txt`, handler output, admin HTML/headers, the form-field parser and `workdir.txt`.
Temporary admin-auth cookies were generated for user **1** (`administrator`, `manage_options`) and used only for
this pass; they were not written into the docs.

**Creation path:**

- The hotel order was submitted through the real `ct_hotel_submit_booking()` handler with the checkout nonce,
  a valid `CT_Hotel_Cart` session entry, an empty honeypot and `payment_method=bank_transfer`. Fixture: hotel
  **181**, room **182**, **2027-01-10 -> 2027-01-12**, 1 room / 2 adults. Result: order **43**, booking
  **7932814**, PIN **232033**; total **1000.00**; `wp_ct_hotel_bookings` row **3** (`hotel_id=181`,
  `room_type_id=182`, rooms 1, adults 2, kids 0, total 1000.00). Order state: `status=new`,
  `deposit_paid=1`, `mail_sent=0`, `payment_method=bank_transfer`, `currency_code=usd`,
  `exchange_rate=1.00000000`.
- The tour order used the real `ct_tour_submit_booking()` handler with the same nonce/empty-honeypot pattern.
  Fixture: tour **184**, **2027-01-10**, 2 adults. Result: order **44**, booking **26240743**, PIN **670406**;
  total **600.00**; `wp_ct_tour_bookings` row **3** (`tour_id=184`, date 2027-01-10, adults 2, kids 0,
  total 600.00). Order state: `status=new`, `deposit_paid=1`, `mail_sent=0`,
  `payment_method=bank_transfer`, `currency_code=usd`, `exchange_rate=1.00000000`.
- Payments are disabled, so `ct_is_payment_enabled()` kept the request offline; no gateway was called. A
  temporary `pre_wp_mail` filter logged **no** mail attempt. The thank-you pages were not visited, so
  `ct_order_conf_send_mail()` was not triggered; delivery remains out of scope.

**Admin access and lists:**

- Authenticated GET of `edit.php?post_type=hotel&page=orders` returned **200** and rendered the hotel list with
  orders **43, 3, 1**. Authenticated GET of `edit.php?post_type=tour&page=tour_orders` returned **200** and
  rendered tour orders **44, 4, 2**. The test rows showed the expected customer names, totals and booking
  numbers.
- Unauthenticated GETs of both lists and the hotel edit URL returned **302** with a `Location` to
  `wp-login.php?...&reauth=1`, confirming the admin gate.
- Hotel filters: `post_id=181` -> **43,3,1**; `date_from=2027-01-10` -> **43**;
  `date_to=2027-01-12` -> **43**; `booking_no=7932814` -> **43**; `status=new` -> **43,3,1**;
  `status=confirmed` -> **0**; `orderby=id&order=asc` -> **1,3,43**. Tour filters: `post_id=184` ->
  **44,4,2**; `date=2027-01-10` -> **44**; `booking_no=26240743` -> **44**; `status=new` -> **44,4,2**;
  `status=confirmed` -> **0**; `orderby=id&order=asc` -> **2,4,44**. Both lists use exact matches for the
  date fields, not range predicates; that is the current behavior, not a failed assertion.
- Both edit forms rendered with the persisted values and nonces. The no-op saves returned
  `updated=true` plus the `Order saved` notice for orders **43** and **44**. The hotel save kept the order and
  hotel-booking row IDs (43 / 3); the tour save kept the order and tour-booking row IDs (44 / 3). Existing
  orders **1-4** retained `status=new` and their original `created`/`updated` timestamps.
- Bulk **Mark as Confirmed** and **Mark as New** on only the test rows returned
  `bulk_update=true&items=1`; order 43 and order 44 moved `new -> confirmed -> new` as expected. No delete or
  bulk-delete action was run.

**Finding - QA-09 (2026-11-10; admin edit save data loss):** the save paths start from
`ct_order_default_order_data('update')` and rebuild child rows from posted form arrays, but some persisted fields
are not present in the forms.

- Hotel save (`inc/admin/hotel/orders-admin-panel.php`, `ct_hotel_order_save_action()`) replaces `location` and
  `location_desc` with defaults because the form does not post them. The disposable order changed from
  `location=Cairo Intl Airport`, `location_desc=Terminal 3, gate 5` to empty values after a no-op save.
- Tour save (`inc/admin/tour/orders-admin-panel.php`, `ct_tour_order_save_action()`) has the same
  `location`/`location_desc` reset and deletes/reinserts `wp_ct_tour_bookings` with only `tour_id`, `tour_date`,
  `adults`, `kids`, `total_price` and `order_id`. The disposable booking's `details` was **NULL** after the no-op
  save (it was present before); a non-zero `st_id` would also be lost (the fixture's `st_id` was 0, so that part
  was not exercised).
- Hotel child-row rebuild inserts `hotel_id`, `room_type_id`, `rooms`, `adults`, `kids`,
  `total_price` and `order_id` but not `room_price`/`tax`, so those columns reset to `0.00`. The disposable row
  already held zeroes, so the change was not observable; a real order with non-zero values would lose them.
- `updated` changes on save, which is expected. The owner approved a follow-up fix; verification follows.

**Fix verification - QA-09 (2026-11-10):**

- **Approval/backups:** owner approved the fix. Original files are backed up in
  `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa09_fix_20261110`
  (`hotel-orders-admin-panel.php.bak`, `tour-orders-admin-panel.php.bak`).
- **Code behavior:** both save actions now load the existing order and use its persisted value for any default
  update field that the form did not post. The hotel child-row rebuild reads existing `room_price`/`tax` before
  deleting and reinserts them for the matching `room_booking_id`; the tour rebuild reads and reinserts `st_id`
  and non-NULL `details` for the matching `tour_booking_id`. New rows still use `room_price=0.00`, `tax=0.00`,
  `st_id=0` and `details=NULL`.
- **Fixture and real-form save:** disposable order **45** (hotel) was seeded with
  `location=QA09 Hotel Pickup`, `location_desc=QA09 Hotel Terminal`, room `room_price=850.00` / `tax=100.00`;
  order **46** (tour) with `location=QA09 Tour Pickup`, `location_desc=QA09 Tour Terminal`, tour booking
  `st_id=1` and `details={"adults":{"adult_1":2},"kids":[]}`. Each edit page was fetched with an authenticated
  user-1 session, all browser-submitted fields were extracted, and the form was posted with `save=Save order`.
  Both saves returned `updated=true`. Post-save checks: order **45** kept `location`/`location_desc` and booking
  **4** kept `850.00`/`100.00`; order **46** kept `location`/`location_desc` and booking **4** kept `st_id=1` plus
  the same `details` JSON. Order and child-row IDs stayed **45/4** and **46/4**; existing orders **1-4** and
  booking rows **1-2** were unchanged.
- **Insert path:** the same forms were posted without `id` or booking IDs. Order **47** / hotel booking **5**
  (`room_price=0.00`, `tax=0.00`) and order **48** / tour booking **5** (`st_id=0`, `details=NULL`) were created
  correctly, confirming the new format arrays. All four orders and their child rows were then deleted; counts
  returned to orders **4**, hotel bookings **2**, tour bookings **2**, add-service **0**.
- **Tooling:** both files lint clean on PHP **8.3.14** and **8.4.0**. `php_error.log` was unchanged (last write
  **2026-11-09 06:42:53**). Both temporary admin session tokens were destroyed and the cookie material was
  removed; an authenticated admin request then returned **302** to `wp-login.php?...&reauth=1`.

**Cleanup and post-checks:** a transaction deleted only order **43/44**, hotel booking order_id **43**, tour
booking order_id **44** and any matching add-service rows. Final table counts: orders **4** (max id **4**),
hotel bookings **2**, tour bookings **2**, add-service bookings **0**. The two QA rate-limit transients
(`_transient_ct_rl_*` / `_transient_timeout_ct_rl_*`) were deleted. Core counts: users **7**, posts **150**,
terms **41**, products **5**, reviews **0**, currencies **0**, WC orders **0**; `wp_ct_hotel_vacancies` remains
**2**. Setting spot-checks stayed unchanged (`woocommerce_currency=USD`, `woocommerce_calc_taxes=no`,
`users_can_register=1`, `default_role=subscriber`, `wp_page_for_privacy_policy=3`). Existing orders **1-4** and
their booking rows were unchanged. `php_error.log` was unchanged (last write **2026-11-09 06:42:53**); no
booking/admin lines were added during this pass.

**Rollback:** restore the two files from `ct_qa09_fix_20261110` to undo the QA-09 fix; no schema change.
`before_tables.sql` contains all four affected tables if the original test rows need to be recreated.

**Status:** **VERIFIED / CLEANED UP (2026-11-10)** for booking creation, non-destructive admin QA and the QA-09
admin-save fix. **QA-09 is resolved.** Destructive admin actions, confirmation e-mail delivery, PayPal sandbox QA
and production rollout remain gated.

## 19. Live-copy audit - agazatmasr (2026-11-10)

**Scope/environment:** test environment only; WordPress root `C:\wamp64\www\wordpress`, site
`http://localhost/wordpress`, DB `agazatmasr`, prefix `wpstg0_`, PHP 8.3.14 / MySQL 9.1.0 / Apache 2.4.62.
Full pre-write dump: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_agazat_qa_20261110\agazatmasr_before.sql`
(110,163,268 bytes). No theme code was changed in this audit; QA-09 was already applied and documented.

**Test administrator:** user **11317**, login `qa_admin_agazat`, role `administrator`, email
`qa-admin@example.test`; created without an email notification. Authenticated dashboard request returned **200**.
Credentials/IDs are in `qa_user.json`; remove the account when the review is finished.

**Read-only order review:** hotel orders **1401, 1396, 1395, 1394, 1393** and tour orders
**1402, 1400, 1399, 1398, 1397**. Detail pages returned **200**, no fatal errors, and customer/date/total/status
values matched the DB. Lists: hotel **849** orders (85 pages) and tour **445** orders (45 pages), 10 rows/page.
Observations: order **1401** has `total_adults=2` while its hotel booking row **1059** has `adults=0`; existing
hotel booking rows keep `room_price=0.00`/`tax=0.00`, and every sampled tour booking keeps `st_id=0`. These are
data-shape observations, not reproduced code failures.

**New QA content (published, author 11317):** hotel **33535**
(`فندق اختبار QA – 2026-11-10`, `qa-test-hotel-20261110`), room type **33536**
(`غرفة اختبار QA – ديلوكس`, `qa-test-room-20261110`), vacancy **25796** (`2026-11-11` -> `2026-12-31`,
5 rooms, 1000/room, 500/person), tour **33537** (`رحلة اختبار QA – 2026-11-10`,
`qa-test-tour-20261110`). Front-end hotel/tour returned **200** with no fatal errors and no "No Rooms
Available"; one/two-night quotes were **1000/2000**; admin edit/list/room-filter screens returned **200**.

**Booking write test (real AJAX handlers, `bank_transfer`, payment disabled):**
hotel order **1403** / hotel booking **1060** / booking_no **5943041402** / PIN **509036**, hotel **33535**,
**2026-11-11 -> 2026-11-12**, 1 room / 2 adults, total **1000.00**; tour order **1404** / tour booking **468** /
booking_no **3418951403** / PIN **685977**, tour **33537**, **2026-11-20**, 2 adults, total **3200.00**. Both orders
are `status=new`, `deposit_paid=1`, `mail_sent=0`; no gateway was called and the thank-you pages were not opened.
Authenticated hotel/tour order lists and edit pages returned **200** and matched the DB. The two orders are left
in place for owner review; deletion/cleanup is pending approval.

**Performance (warm, single-request timings):** home **0.99-1.24 s**, hotel archive **1.08 s**, tour archive
**0.86 s**, hotel detail **0.86-0.90 s**, tour detail **0.74-0.91 s**, admin dashboard **0.87 s**, hotel/tour order
lists **1.11/1.13 s**, hotel/tour lists **1.13/1.06 s**, new hotel/tour forms **1.28-1.36/1.18-1.44 s**, Theme
Options **1.33 s**. Cold outliers: first admin dashboard **9.18 s**, first new-hotel form **8.83 s**, first empty
cart request **45.9 s** (subsequent cart requests **1.30-1.49 s**), and hotel booking AJAX **5.70 s** (tour
booking AJAX **0.85 s**). The cart and hotel-booking outliers need re-measurement before being treated as
reproducible.

**Issues/residuals recorded:** QA-04 duplicate `selected_currency` cookies with an empty currency table and the
`Uninitialized string offset 0/1` warnings at `single-hotel.php:631-632` for empty `_hotel_loc` were both closed on
**2026-11-18** (§19.19); the old `dbDelta` duplicate-key log lines for `ct_hotel_bookings.order_id` and
`ct_order.post_id` were historical - a read-only index check on 2026-11-18 found every declared lookup index present
and the ordered migration guards each `ADD KEY` with `ct_db_index_exists()`; cron
`invalid_schedule` errors for Jetpack/PMIP/Action Scheduler; empty `wpstg0_ct_currencies`; no custom `404_page`;
Twitter credential rotation; production Maps key referrer/billing/quota; old-MySQL compatibility; real PHP 8.4
HTTP validation; cross-browser/accessibility; P0-9 real-browser CSS sign-off; vendor `google.maps.Marker`
deprecation.

**Status:** live-copy audit **complete**; only authorised DB writes (QA user and QA content/orders) were made.
No production rollout. Test orders **1403/1404**, content **33535/33536/33537** and user **11317** remain in the
test environment by owner instruction (2026-11-10); they are not to be deleted.

### 19.1 Performance deep-dive and admin media-enqueue fix (2026-11-10, later run)

**Method:** a true Apache/MySQL service restart was unavailable from the medium-integrity shell
(`Restart-Service wampapache64` denied). Cold runs used a temporary localhost-only
`ct_opcache_reset_9f3a.php` (`opcache_reset()`), followed immediately by the target request; the file was deleted
after measurement. A temporary `wp-content/mu-plugins/ct-perf-probe.php` logged `hrtime` marks, per-callback
durations, query deltas and `http_api_debug`; it was deleted after use. `.htaccess` was restored and its SHA256
matched the pre-test backup. `performance_schema.events_statements_history_long` was reverted to `NO`. No
cachegrind files were produced. Temporary measurement orders **1405/1406** and their hotel-booking rows were
deleted; **1403/1404** were untouched. Measured pages returned HTTP **200**.

**Cold/warm results (seconds; cold = immediately after OPcache reset):**

| Target | Cold | Warm |
|---|---:|---:|
| Home | 5.70 (first cold 44.95, one-off) | 1.09 |
| Admin dashboard | 13.77 | 0.49-0.76 |
| New hotel form | 6.60 | 1.72-2.15 |
| Hotel order detail 1403 | 4.43 | 0.55-0.98 |
| Cart (302 to /hotel) | 5.28 (first-ever 45.9, one-off) | ~1.0 |
| Hotel booking AJAX | 5.31 | 0.32 |
| Hotel detail | 4.94 | 0.23-0.32 |
| Tour detail | 4.95 | 0.19-0.21 |

The earlier "warm" 9.7/5.5/2.15 s home values were not steady state; they were per-worker/OPcache/transient
warm-up. The order detail page showed 3.3-4.1 s on the first two requests after a reset, then 0.55-0.98 s.

**Cause breakdown (probe):**
- Home cold: core/config before `muplugins_loaded` **~2.1 s**; plugin load **~0.4 s**;
  `after_setup_theme` **~0.6 s**; `init` callbacks **~1.35 s**; head/enqueue/content/footer **~1.1 s**;
  shutdown **~0.02 s**.
- `init` warm: `Elementor\Plugin::init` **317 ms** (17 queries), `Vc_Manager::init` **98 ms** (7 queries).
  Cold: Elementor **~0.9-1.0 s**, WPBakery **~0.1-0.2 s**.
- Home front end: `Elementor\Frontend::register_scripts` **119.6 ms**;
  `Elementor\Modules\DesignSystemSync\Module::enqueue_sync_stylesheet` **75.9 ms** (24 queries);
  `wp_enqueue_global_styles` **31.4 ms**; `Elementor\Frontend::apply_builder_in_content` **212.9 ms**
  (143 queries). Elementor total **~0.73 s** and **186/250** queries.
- Booking AJAX: the `ct_hotel_submit_booking` handler itself was **64 ms cold / 22 ms warm**; the remaining
  5.31 s was `admin-ajax.php`/plugin/theme bootstrap.
- SQL was not the bottleneck: home top statement **6.7 ms**; order detail top statements **17.7 ms**
  (`usermeta`, 18,011 rows), **16.1 ms** (`postmeta`, 17,558 rows), **8.6 ms** (`users`), **7.5 ms**
  (attachments); order-detail SQL total was roughly **0.1 s**.
- OPcache: `opcache.enable=On`, memory **128 MB**, max files **10,000**, interned strings **8 MB**, JIT
  **disabled**, file cache **empty**. PHP runs via **mod_fcgid** (FastCGI); per-worker OPcache plus Windows
  file-cache/Defender cold start explains the 5-45 s spread.
- Autoload: **1,247** entries, **~572 KB**; largest `wpseo-premium-redirects-export-plain` **118 KB**,
  `citytours` **36.5 KB**, `rank_math_content_ai_prompts` **36.4 KB**, `revslider-addons` **33.7 KB**,
  `wphb_scripts_collection` **27 KB**, `rewrite_rules` **25 KB**. Direct cost is small (~5-7 ms).
- No external HTTP requests were recorded during the probe runs; the 44.95 s first cold run is consistent with
  first-time file/OPcache/antivirus cold start, not a remote API timeout.

**Fix - admin media enqueue (applied 2026-11-10):**
- File `inc/shortcode/featured_districts.php`, function `enqueue_media_uploader_district_image()`.
- Change: return unless `get_current_screen()->taxonomy` is `district`; then call `wp_enqueue_media()` and
  `district-meta-box`.
- Verification: dashboard HTML no longer contains `district-meta-box`; the district list
  (`edit-tags.php?taxonomy=district&post_type=hotel`) and term edit
  (`term.php?taxonomy=district&post_type=hotel&tag_ID=39`) still contain it and load media. PHP 8.3.14 lint
  clean. Other plugins still load `media-editor`/`media-views` on the dashboard, so further reduction needs a
  separate caller check.
- Performance after the fix (no probe, two OPcache-reset cycles): cold dashboard **4.68/4.49 s** (was 13.77 s
  with the probe and the 1.5 s media callback); warm **0.32/0.49 s**. The comparison is not perfectly controlled
  (probe presence and worker variance), but the functional removal is confirmed.
- No schema, role, capability or DB changes. Test content remains by owner instruction.

**Residual observations:** `wpstg0_ct_tour_schedule_meta` has `schedule_id`, but the log contains a query using
`tour_id`; on **2026-11-18** the caller was located in the temporary diagnostic script
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_inspect_content.php` (not theme/plugin code), and its query was
corrected to join `ct_tour_schedules` on `schedule_id` (§19.19). `class-wp-query.php` "Undefined array key 0"
warnings were later fixed on 2026-11-17 (§19.17). The 08-Nov Redux fatal (`field_text.php:72`) is pre-existing
and was not reproduced.

### 19.2 Query-count reduction without caching (2026-11-11)

**Method:** a temporary `mu-plugins/ct-query-audit.php` logged every `query` filter call only for
`?ct_query_audit=9f3a`; it was removed after measurement. No page/object-cache layer was added or tested.
`performance_schema.events_statements_history_long` stayed `NO`; `.htaccess` SHA256 matched the backup
(`E2A2ED998C609207631A25A97FFF155BF0B7581B8F04F9150EADABA287C49B8C`); `wp-content/mu-plugins` is empty.
Test data **1403/1404**, **33535/33536/33537** and user **11317** were not changed.

**Measured query counts (warm requests, HTTP 200):**

| Target | Before | After |
|---|---:|---:|
| Home | 252 | 156 |
| Hotel order 1403 | 111 | 101 |
| Tour order 1404 | not measured | 101 |
| Tour detail 33537 | 137 | 110 |
| Hotel detail 33535 | - | 118 |
| Dashboard | - | 117 |
| New hotel form | - | 122 |

The home audit run also dropped from **1.63 s to 0.86 s**. These are warm timings, not OPcache-reset cold
runs, so they are evidence of reduced work rather than a controlled benchmark.

**Causes and fixes:**
- Home: `ct_hotel_average_price()` ran one vacancy query per date (3 dates x 6 hotels = 18). It now runs one
  date-range query per hotel; the results for 24 hotel/date combinations matched before/after.
- Home: removed an unused `get_tax_meta()` call in the home tour search form (28 option queries; 5 legitimate
  tour-card icon lookups remain). Tour-card icons now preload `tax_meta_<term_id>` options in one query.
- Home: thumbnails for 6 hotels, 6 tours and 3 blog posts preload attachment posts/meta once through
  `ct_prime_post_thumbnail_cache()`. District and tour-type card images preload termmeta and attachments
  through `ct_prime_term_image_cache()`.
- Home: the tour loop primes term relationships with `update_object_term_cache()` and uses `get_the_terms()`
  instead of per-card `wp_get_post_terms()`. Review counts use `ct_preload_review_counts()` plus a
  request-scoped `ct_review_count_cache()`.
- Currency: `ct_get_all_available_currencies()` has a request-scoped static cache, removing the duplicate
  bootstrap query.
- Admin hotel/tour orders: the hotel/tour selector `WP_Query` now uses `no_found_rows`, disables postmeta and
  term caches, and renders raw `post_title` instead of calling `get_the_title()`; the operator selector uses
  `get_users(array('fields' => array('ID','display_name'), 'count_total' => false))`. This avoids loading every
  hotel/tour meta row and every user's usermeta. Disabling the postmeta cache initially exposed a WPBakery
  `the_title` filter N+1 (215 queries for 215 hotels); the raw-title path removes that filter call.
- Tour detail: removed an unused `get_tax_meta()` call inside the tour-type `<select>` loop (27 queries).

**Verification:**
- PHP **8.3.14** and **8.4.0** lint clean on all changed files.
- `ct_hotel_average_price()` returns identical values under 8.3 and 8.4 for all 24 combinations tested.
- Order **1403** still selects hotel **33535** / room **33536**; order **1404** still selects tour **33537**.
- Home, hotel/tour detail, dashboard, new-hotel form and both order detail pages returned HTTP **200**.
- The temporary audit mu-plugin was removed; no theme references to the audit logger remain.

**Residual:** home still has 6 `ct_hotel_average_price()` queries (one per displayed hotel), 6 blog
`WP_Query` internal queries, and 5+5 hotel/tour query-function internals; these are proportional to the
displayed set, not per-date or per-meta N+1. Plugin overhead remains dominant: Elementor image-size lookups
(21), WPBakery color-picker (8), Redux welcome (6), WPBakery manager (6), plus dashboard/new-form vendor
queries. Those are outside the theme scope. A future batch across all hotel prices is possible but is not
required for the current proportional target.

### 19.3 RDX-1 - Bundled ReduxCore PHP 8.2/8.4 cleanup (2026-11-11)

**Scope:** owner-approved vendor exception for `inc/lib/redux-framework/ReduxCore/**` (plan 7b, RDX-1).
`inc/lib/redux-framework/config.php` was **not** changed. No option key, CPT, schema, capability or template
change. Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx1_backup_20261111`.

**Change (38 files):**
- 18 field constructors now declare `$parent = null` (the previous `$field = array(), $value = '', $parent`
  form produced PHP 8.0+ "optional parameter before required parameter" deprecations): `border`,
  `color_gradient`, `color_rgba`, `date`, `divide`, `gallery`, `multi_text`, `palette`, `password`, `radio`,
  `raw`, `select_image`, `slider`, `slides`, `sortable`, `sorter`, `spacing`, `spinner`.
- 32 field classes and the 2 extension field classes now declare `$parent`, `$field` and `$value`; the
  `options_object` field class also declares `$is_field`, `$extension_dir`, `$extension_url`. This removes the
  per-field `Creation of dynamic property ReduxFramework_*::$parent|$field|$value` deprecations (PHP 8.2+).
- `ReduxFramework` declares `$old_opt_name`, `$transients`, `$transients_check`, `$field_types`, `$field_head`,
  `$apiHasRun`, `$googleArray`, `$validation_ran`. The `options_object` and `import_export` extension classes
  declare `$field_name`; the customizer extension declares `$upload_dir` / `$upload_url`.
  `$old_opt_name`, `$transients`, `$transients_check` and `$apiHasRun` use `null` defaults on purpose because
  the existing code uses `isset()` to detect "not loaded yet".
- `field_checkbox.php` replaces `array_map('strval', $this->value)` with a scalar-only loop, removing the
  `Array to string conversion` warning for a nested/empty checkbox value.

**Verification:**
- `php -l`: **104/104** ReduxCore files pass on PHP **8.3.14** and **8.4.0**. (An intermediate run exposed two
  duplicate `$parent` declarations in `field_dimensions.php` / `field_image_select.php`, which already used
  `protected` properties; the duplicate public blocks were removed before the final lint.)
- Authenticated `GET /wp-admin/admin.php?page=theme_options`: HTTP **200**, **1,001,153 bytes**, **148**
  `redux-field-container`, **26** `redux-section`, **258** `name="citytours[` inputs - identical counts to the
  pre-change page. HTML contains **0** `Fatal error` / `Uncaught` / `Warning:` / `Deprecated:` markers.
- Log delta for that request: **7** lines, all WordPress core notices (`_load_textdomain_just_in_time`,
  `WP_Scripts::add|localize`); **0** implicit-nullable, **0** `Creation of dynamic property`, **0**
  `Array to string conversion`, **0** Redux warnings/deprecations. Five of the core notices name
  `redux-field-*-js` handles and are script-ordering notices, not Redux compatibility errors.
- Front-end smoke: home **200** (183,035 bytes), hotel **33535** **200** (98,685 bytes), tour **33537**
  **200** (102,765 bytes). The only appended lines were four textdomain notices and two
  `WP_Query::get_posts()` `Undefined array key 0` warnings in `wp-includes/class-wp-query.php:3884`; no Redux
  line was added.
- No DB write/save was submitted; the stored `citytours` option and all test fixtures/orders were untouched.

**Rollback:** restore `ReduxCore` from `ct_rdx1_backup_20261111`; no database or config rollback needed.
**Status:** DONE / REVIEW PENDING (2026-11-11).

### 19.4 RDX-3 - Theme Options save/defaults/import-export acceptance (2026-11-11)

**Scope:** owner-approved vendor exception for `inc/lib/redux-framework/ReduxCore/**` (plan 7b, RDX-3).
`config.php`, option keys, CPTs, capabilities, schema and templates were not changed. Test environment:
`http://localhost/wordpress`, WordPress **7.1.4**, theme **2.5.4**, MySQL **9.1.0**, DB `agazatmasr`,
prefix `wpstg0_`, QA administrator **11317**. PHP **8.3.14** was tested over HTTP; PHP **8.4.0** used the
working CLI config `php84-noxdebug.ini` (Apache/PHP switching and a service restart remain approval-gated).
Backup/tooling directory: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx3_20261111`.

**Method:** the real Theme Options HTML was fetched with the QA session, the form was serialized with its
textareas taken from the raw markup, and the payload was posted to the real
`wp_ajax_citytours_ajax_save` endpoint (`action=citytours_ajax_save`, form nonce `redux_ajax_noncecitytours`,
`opt_name=citytours`). The payload contained **239** pairs / **54,889** bytes and parsed to **141**
`citytours[...]` keys. The four form-only keys (`compiler`, `redux-section`, `import_code`, `import_link`)
are unset by a normal save. The remaining **137** keys matched the stored option strictly (0 hard, value or
type differences), so a no-op save isolates Redux's own handling rather than test-tool differences.

**HTTP 8.3 results:**

| Step | Response / stored result | Notes |
|---|---|---|
| No-op save | HTTP **200**, `{"status":"success"}`, 137 keys | DB diff = exactly **21 removals**, 0 changes/additions: 20 WooCommerce settings (`enable_woocommerce_integration`, `shop_*`, `product_*`, `cart_*`) and the orphan `custom_css[citytours`. WooCommerce is inactive, so those sections are not rendered. |
| Modified save | HTTP **200**, `hotel_posts=13` in response and DB | Proves a changed value persists, not just a rewrite of identical data. Restored afterwards. |
| Reset All | HTTP **200**, `{"status":"success","action":"reload"}`, 148 keys | `copyright` changed from the Arabic site text to the default `Citytours 2015`; 187 stored values differed from the pre-test option, as expected for a full reset. |
| Export | HTTP **200**, 39,286 bytes, 159 keys | `Content-Disposition: attachment; filename="redux_options_citytours_backup_11-11-2026.json"`; `redux-backup='1'`; after removing that marker, 0 missing/extra keys and **0** value differences against the 158 stored keys. |
| Import (original export) | HTTP **200**, `{"status":"success"}`, 161 keys | All 158 original keys/values restored exactly; extras are only `redux-backup='1'`, `redux-section=''`, `import_link=''`. Imported option SHA-256 `6626833D...43AC17` matched the later 8.4 CLI import. |
| Exact restore | `citytours` **36,558** bytes, SHA-256 `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D`, 158 keys; `citytours-transients` 63 bytes, SHA-256 `D0BC7B0B...A69AA6` | The same hashes were restored after every destructive step and re-checked at the end. |

**PHP 8.4 CLI results:** a CLI runner loaded WordPress/Redux, set user **11317**, generated the same nonce,
applied `wp_slash()` to emulate WordPress's HTTP magic-quotes layer, and invoked
`do_action('wp_ajax_citytours_ajax_save')` with the identical payloads. No-op save, defaults and import all
returned success; the no-op/defaults/import option hashes were identical to the HTTP 8.3 results (import
`6626833D...43AC17`). This exercises the same validation/save/import code paths, not a separate CLI API.

**PHP 8.4 findings and fixes (behaviour-neutral):**
- The first 8.4 no-op save logged **16** `Creation of dynamic property` deprecations from
  `Redux_Validation_email` and `Redux_Validation_color`; the import run also logged
  `ReduxFramework::$no_output`. The RDX-1 pass had covered the field classes but not the validation classes.
- All **20** validation classes under `inc/validation/` now declare `public $parent; $field; $value; $current;
  $error; $warning;` (uninitialised declarations preserve the previous `isset()`/null behaviour).
- `framework.php` now also declares `$no_output = null`, `$no_panel_section = array()` and
  `$wp_data = array()`; `null`/empty defaults preserve the existing `isset()` checks.
- Post-fix 8.4 log deltas: `PHP 8.3`/`8.4` `php -l` clean for all changed files; **0** dynamic-property,
  **0** implicit-nullable, **0** array-to-string, **0** Redux warnings/notices/deprecations/uncaught. Only the
  pre-existing WordPress `_load_textdomain_just_in_time` notice naming `citytours` remains (one per request).

**Post-test smoke:** Theme Options **200**, **1,001,153** bytes, **148** `redux-field-container`, **26**
`redux-section`, **258** `name="citytours[` inputs, **0** Fatal/Parse/Uncaught/Warning/Deprecated markers.
Home **200** (183,035 bytes), hotel **33535** **200** (98,685 bytes), tour **33537** **200** (102,765 bytes).
`wpstg0_ct_order` rows **1403** (hotel **33535**) and **1404** (tour **33537**) are unchanged; no content,
schema, capability or active-plugin change.

**Residual / risks:**
- A normal save still drops option keys that the current admin page does not render. With WooCommerce
  inactive this is 20 legacy Woo settings plus the orphan `custom_css[citytours`; the Woo settings return to
  defaults if WooCommerce is later activated. This is upstream Redux 3.5.7.10 behaviour (the form has no
  `redux-no_panel` field); fixing it would need a separate config/Redux decision.
- Import intentionally leaves Redux marker keys `redux-backup`, `redux-section` and `import_link`. The theme
  ignores them; a later normal save keeps `redux-backup` and removes the two empty keys.
- PHP 8.4 was validated through the same AJAX handler via CLI, not through Apache HTTP; a real 8.4 HTTP run
  needs the approval-gated PHP/Apache switch and service restart. *(Closed 2026-11-17: PHP 8.4.0 HTTP was
  exercised with the built-in server, see §19.17; Apache itself still runs 8.3.14.)*
- WooCommerce is installed but inactive in this test copy, so its own settings sections were not part of the
  rendered form.

**Rollback:** restore the 20 files under
`ReduxCore/inc/validation/` from `ct_rdx3_20261111/validation_backup/` and remove the three added declarations
from `framework.php`; no database rollback needed (the option row was restored byte-for-byte).
**Status:** DONE / REVIEW PENDING (2026-11-11).

### 19.5 RDX-2 - Request-scope Redux loading (2026-11-12)

**Scope:** `functions.php` only. `inc/lib/redux-framework/config.php` and `ReduxCore/**` were not changed; no
option key, CPT, schema, capability or template change. Test environment: `http://localhost/wordpress`,
WordPress **7.1.4**, theme **2.5.4**, DB `agazatmasr`, prefix `wpstg0_`, QA administrator **11317**, PHP
**8.3.14** for HTTP. Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx2_20261112`
(`functions.php.before`, SHA-256 `2B195AA5...64CF9`; final `functions.php.after`, SHA-256
`CE66302E...4478E`).

**Change:** `functions.php` now evaluates `is_admin() || is_customize_preview() || isset($redux_demo)` before
loading Redux. On a normal front-end request it reads `get_option('citytours')` once and sets
`$GLOBALS['ct_options']`; `ReduxCore/framework.php` and `config.php` are not loaded. Redux is still loaded when
`enable-custom-styles` is on, because all four typography fields with front-end output (`body-font`,
`menu-font`, `menu-popup-font`, `menu-sticky-font`) are gated by that option. Admin, `admin-ajax.php` and
Customizer previews retain the previous path.

**Query-count A/B (5 runs per page, same URLs/session, `SAVEQUERIES` audit mu-plugin):**

| Page | Before (Redux loaded) | After (front-end fallback) | Delta |
|---|---:|---:|---:|
| Home | 156 | 151 | **-5** |
| Hotel 33535 | 118 | 114 | **-4** |
| Tour 33537 | 110 | 106 | **-4** |

The front-end audit reported `redux_class=no` and `ct_options=158` after the change (`redux_class=yes`,
`ct_options=160` before). Removed queries: **5** `_redux_activation_redirect` transient reads/writes, the
`get_pages()` query from `config.php`, and the `ct_get_all_available_currencies()` query from the config
currency field options. The 2-3 extra individual `SELECT ... wpstg0_posts WHERE ID = ...` reads are the
page-cache priming that `get_pages()` used to provide; they offset part of the removal but the net is still
negative. No query was added by the fallback itself.

**Behaviour checks:**
- Front-end: home **200** / 183,035 bytes, hotel **33535** **200** / 98,685 bytes, tour **33537** **200** /
  102,765 bytes, custom login **200** / 66,887 bytes, `/wp-json/wp/v2/types` **200** / 8,685 bytes. The three
  front-end pages contain **0** `redux`, `dynamic-css`, `options-output`, `WebFontConfig` or
  `redux-google-fonts` markers and **0** Fatal/Uncaught/Warning/Deprecated/Notice markers.
- Admin: Theme Options **200**, **1,001,482** bytes (audit plugin removed), **148** `redux-field-container`,
  **26** `redux-section`, **258** `name="citytours[` inputs, **0** error markers; Redux still loads.
  Admin query counts were unchanged from the pre-change baseline where measured: dashboard **116**, hotel
  order **1403** **101**, Theme Options **93**, new hotel form **122**.
- Customizer preview: a crafted `?customize_changeset_uuid=...&wp_customize=on` request with the QA cookie
  loaded Redux (`redux_class=yes`, `ct_options=160`) and the `customize-preview` assets, so previews keep the
  previous path.
- Custom styles: temporarily setting `enable-custom-styles=1` made the front-end load Redux again
  (`redux_class=yes`) and emitted `WebFontConfig` with `Montserrat:400` and the `ct_style_main-inline-css`
  block. The exact option was restored immediately afterwards.
- Option/fixtures: `citytours` **36,558** bytes, SHA-256
  `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D`, 158 keys; `citytours-transients`
  63 bytes, SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`. Orders **1403**
  (hotel **33535**) and **1404** (tour **33537**) and posts **33535/33536/33537** are unchanged.
- `php -l`: `functions.php` clean on PHP **8.3.14** and **8.4.0**. `config.php` hash is unchanged.

**Residual / risks:**
- Front-end Redux still loads when `enable-custom-styles` is enabled. This is required for the four typography
  output fields; if a future config adds an `output`/`compiler`/typography field outside that gate, RDX-2 must be
  revisited.
- Admin and `admin-ajax.php` still load `framework.php` + `config.php`, including the per-request `get_pages()`;
  scoping that work to the Theme Options screen is RDX-4, not RDX-2.
- Removing `get_pages()` loses its incidental page-cache priming, producing 2-3 individual page reads. A
  targeted preload of the page IDs used by the header/footer could recover them in a later task.
- The Customizer preview test exposed a pre-existing PHP 8.3 deprecation:
  `Creation of dynamic property ReduxFramework_extension_customizer::$controls` at
  `extension_customizer.php:561`. It is not caused by RDX-2 (previews loaded Redux before and after) and is a
  candidate for a small RDX-1 follow-up.
- PHP 8.4 was checked with `php -l` only; real 8.4 HTTP still needs the approval-gated Apache/PHP switch and
  service restart. *(Closed 2026-11-17: PHP 8.4.0 HTTP was exercised with the built-in server, see §19.17;
  Apache itself still runs 8.3.14.)*

**Rollback:** restore `functions.php` from `ct_rdx2_20261112/functions.php.before`; no database rollback needed.
**Status:** DONE / REVIEW PENDING (2026-11-12).

### 19.6 RDX-4 - `config.php` / theme alignment audit (read-only, 2026-11-13)

**Scope:** read-only audit of `inc/lib/redux-framework/config.php` against every literal `$ct_options` reader in
the theme and active plugins. No config, template, plugin, option, schema, role or capability change.

**Method:** WordPress + Redux bootstrapped with PHP **8.3.14**; `Redux::loadRedux( 'citytours' )` called
explicitly because RDX-2 skips Redux on normal CLI/front-end requests. Inventoried `Redux::getSections()`,
`Redux::getFields()`, `Redux::getDefaults()` and the live `citytours` option; scanned 3,543 theme/plugin files
for literal reads; used a CLI-only `class WooCommerce {}` stub to include the WooCommerce-conditional sections
without activating the plugin. Evidence is in `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_20261113\`;
the full report is `agent_docs/rdx4-config-alignment.md`.

**Inventory:**

| Measure | WooCommerce inactive | WooCommerce stub |
|---|---:|---:|
| Sections | 27 | 32 |
| Field containers | 148 | 165 |
| Option fields | 136 | 153 |
| Duplicate section/field IDs | 0 | 0 |
| Saved `citytours` keys | 158 | 158 |
| Config option fields with no saved key | 0 | 1 |

The stub adds 17 WooCommerce option fields. The four Cart fields are expected to add four more (**169**
containers / **157** option fields) once the Cart section gets a non-empty ID.

**Findings:**

- **Cart section loses all four fields.** `config.php:1715` has no explicit `id`; the localized title
  `سلة التسوق` makes `sanitize_html_class()` return `''`; `Redux::setSection()` stores the empty ID and
  `Redux::processFieldsArray()` (`class.redux_api.php:312-321`) refuses to register fields without a section ID.
  `cart_show_cross_sells`, `cart_cross_sells_columns`, `cart_cross_sells_count` and `cart_show_mini_cart` are
  read by `woocommerce/cart/*` and `header.php`, but are not registered. Latent while WooCommerce is inactive.
- **`ct-booking` alignment is complete:** all four reads (`disable_hotel`, `disable_tour`, `hotel_permalink`,
  `tour_permalink`) exist in config. No other active plugin reads `$ct_options`.
- **14 registered no-op fields:** `email`, `credit_card`, the four `main-flight-settings` fields, the four
  top-bar fields, `hotel_district_filter`, `shop_view_mode`, `tripadvisor` and `mixcloud`. 13 are registered in
  the current config (`credit_card` is hidden unless PayPal is enabled). Notably `header_top_bar_wishlist=0` but
  `header.php` hardcodes the wishlist links, and the saved flight image/height/layout/content are ignored by
  `flight.php`; the eight other social fields are used by `footer.php` and are not dead.
- **Missing reads:** `visa_permalink`, `product_header_content`, `header_content` and `fix_ex_rate` have theme
  code but no config field. `cc_off_charge` and `vld_credit_card` are legacy raw-card display gates with no
  field or saved value; they stay disabled and should be removed in a later cleanup rather than re-enabled.
- **Defaults/copy:** `cs_pos` default was corrected in phase 4 (`before` -> `right_space`); `def_currency`
  defaults to `usd` while the current table only has code `1`; the `map_api_key` textdomain was corrected in
  phase 5 (`trav` -> `citytours`); `copyright` default is stale (`Citytours 2015`). The demo importer seed still
  contains legacy PayPal sandbox credentials.
- **Orphan data:** `custom_css[citytours` contains **871** bytes of CSS; `custom_css` is empty and
  `ct_get_custom_css()` does not read the malformed key. The distinctive `footer-links .block:first-child`
  rule is absent from the rendered home page. Do not migrate or delete without a backup and owner review.
  *(Resolved by owner-approved CSS-1 on 2026-11-16: the payload was migrated to `custom_css`; see §19.16.)*
- **Query overhead:** `config.php:8` still runs `get_pages()` and the currency fields call
  `ct_get_all_available_currencies()` on every admin/admin-ajax include. RDX-2 removed these from normal
  front-end requests only; scoping them to the Theme Options screen is a separate change.

**State verification:** `verify_state.php` confirms `citytours` **36,558** bytes / SHA-256
`037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D` / 158 keys; `citytours-transients`
63 bytes / SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`; orders **1403**
(hotel **33535**) and **1404** (tour **33537**), posts **33535/33536/33537** and user **11317** unchanged;
`config.php` SHA-256 `476E419DE1EC0F99E3265A3B00FF6A44DB927E19FCB6DE79111C9395CD758606` (pre-fix) and
`functions.php` SHA-256 `CE66302E3ED556FBE5E9A8CC06AAA4D822FB493089504D5F66F78BEEED94478E` unchanged;
`mu-plugins` empty; rewrite signature present and stable.

**Residual / risks:** the Cart bug only surfaces when WooCommerce is activated; the other title-derived
WooCommerce sections (`shop`, `singleproduct`, `woocommerceintegration`) were given explicit IDs in phase 2
(§19.8), and the four missing-read settings were added in phase 3 (§19.9). The owner decided in phase 5 to retain
all no-op fields; they will not be removed or hidden. The PayPal seed credentials still need owner/security review
before any data or repository change. *(The orphan CSS was later migrated under CSS-1, §19.16.)*

**Rollback:** for the read-only report, none. Phases 1-6 have rollbacks in §19.7-§19.11 and §19.14.
**Status:** READ-ONLY REPORT DONE / PHASES 1-6 APPLIED / REVIEW PENDING (phases 1-5 2026-11-14; phase 6 2026-11-16).

### 19.7 RDX-4 phase 1 - WooCommerce Cart section ID (2026-11-13)

**Change:** `inc/lib/redux-framework/config.php` only; added `'id' => 'cart'` to the WooCommerce Cart
subsection. No option key, field ID, default or saved value changed. The other title-derived WooCommerce
sections were not touched in this phase.

**Why:** the localized Cart title (`سلة التسوق`) made `sanitize_html_class()` return `''`; the empty section ID
caused `Redux::processFieldsArray()` to drop the four Cart fields. The explicit ID is registration-only.

**Verification:**

- `php -l` clean on PHP **8.3.14** and **8.4.0**.
- WooCommerce-stub CLI inventory: **32** sections, **169** field containers, **157** option fields, **0**
  duplicate section/field IDs. Cart section: `cart`, title `سلة التسوق`, **4** fields. All four
  (`cart_show_cross_sells`, `cart_cross_sells_columns`, `cart_cross_sells_count`, `cart_show_mini_cart`) are
  registered with `section_id=cart`.
- Base inventory without the stub is unchanged: **27** sections, **148** fields, **136** option fields.
- `citytours` unchanged: **36,558** bytes, SHA-256
  `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D`, 158 keys. `citytours-transients`:
  SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`.
- Orders **1403/1404**, posts **33535/33536/33537**, user **11317** unchanged; rewrite signature stable;
  `mu-plugins` empty. Home **200** (183,035 bytes), hotel **33535** **200** (98,685), tour **33537** **200**
  (102,765).
- Isolated one-line diff; backup `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix1_20261113`
  (`config.php.before`, pre-fix inventories). New `config.php` SHA-256
  `1D0F8F25691AD77A61685409EB1567476E7E7C64A1D763832AB2C563D969F0A3`.

**Residual:** WooCommerce remains inactive, so this is verified with the CLI-only stub rather than a live
WooCommerce admin page; activating WooCommerce remains out of scope. The other title-derived sections
(`shop`, `singleproduct`, `woocommerceintegration`) were given explicit IDs in phase 2 (§19.8).

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** APPLIED / REVIEW PENDING (2026-11-13).

### 19.8 RDX-4 phase 2 - explicit IDs for remaining WooCommerce sections (2026-11-13)

**Change:** `inc/lib/redux-framework/config.php` only; added `'id' => 'woocommerceintegration'`,
`'id' => 'shop'` and `'id' => 'singleproduct'` to the three remaining title-derived WooCommerce subsections.
The values match the IDs Redux previously derived from the English titles, so registration is unchanged. No
option key, field ID, default or saved value changed.

**Why:** the same empty-section-ID failure that dropped the Cart fields would occur if these titles were
translated. The explicit IDs remove that dependency.

**Verification:**

- `php -l` clean on PHP **8.3.14** and **8.4.0**.
- Exact three-line diff (`3 insertions`), no other config line changed.
- WooCommerce-stub section tree is **byte-identical before/after** the edit: SHA-256
  `2D0FB519EBD16EB6FB8A003EFE71F4935277A82E4D677110CC40ED921B316AEE`.
- Inventory: **32** sections, **169** field containers, **157** option fields, **0** empty or duplicate
  section IDs. Target sections: `woocommerceintegration` **1** field, `shop` **7**, `singleproduct` **9**,
  `cart` **4**. All four Cart fields remain registered with `section_id=cart`.
- Base inventory without the stub is unchanged: **27** sections, **148** fields, **136** option fields.
- `citytours` unchanged: **36,558** bytes, SHA-256
  `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D`, 158 keys. `citytours-transients`:
  SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`.
- Orders **1403/1404**, posts **33535/33536/33537**, user **11317** unchanged; rewrite signature stable;
  `mu-plugins` empty. Home **200** (183,035 bytes), hotel **33535** **200** (98,685), tour **33537** **200**
  (102,765).
- Backup `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix2_20261113` (`config.php.before`,
  `sections_before.json`, `sections_after.json`). New `config.php` SHA-256
  `A5C5DAABD4FC70EAA4602A4396CFCCFA49187D05E23E2D394450CEE5D5FF7E6D`.

**Residual:** WooCommerce remains inactive, so registration was verified with the CLI-only stub rather than a
live WooCommerce admin page. Activating WooCommerce remains out of scope.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** APPLIED / REVIEW PENDING (2026-11-13).

### 19.9 RDX-4 phase 3 - missing-read settings (2026-11-13)

**Change:** `inc/lib/redux-framework/config.php` only; added the four settings that theme code already read but
the config did not define:

| Setting | Section | Type | Default | Reader |
|---|---|---|---|---|
| `header_content` | `header-settings` | editor | empty | `ct_get_header_content()` generic fallback |
| `fix_ex_rate` | `currency-settings` | switch | `false` | `inc/admin/currencies-admin-panel.php:258` |
| `visa_permalink` | `permalink-settings` | text | `''` | `register_visa_post_type()` / rewrite signature |
| `product_header_content` | `singleproduct` (WooCommerce-only) | editor | empty | `ct_get_header_content()` product branch |

The Permalinks help copy now mentions Visa. No default was changed for an existing setting and no option key
was written.

**Verification:**

- `php -l` clean on PHP **8.3.14** and **8.4.0**.
- Diff: **28 insertions / 1 deletion** (four field blocks plus the one-line help copy change).
- WooCommerce-stub inventory: **32** sections, **173** field containers, **161** option fields, **0**
  duplicate field IDs. Base inventory: **27 / 151 / 139** (previously **27 / 148 / 136**).
- All four fields register in the expected section with the expected type/default; `product_header_content` is
  correctly absent when the WooCommerce stub is not declared.
- `citytours` unchanged: **36,558** bytes, SHA-256
  `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D`, 158 keys. `citytours-transients`:
  SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`.
- Orders **1403/1404**, posts **33535/33536/33537**, user **11317** unchanged; rewrite signature stable;
  `mu-plugins` empty. Home **200** (183,035 bytes), hotel **33535** **200** (98,685), tour **33537** **200**
  (102,765) — identical bytes to the pre-change baseline.
- Backup `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix3_20261113` (`config.php.before`,
  `verify_fix3.php`, `verify_fix3*.json`). New `config.php` SHA-256
  `81CB98CD0A0B3AB16D3815E33E4BBC38FE3A3FA4AE8336C307720FA7CFC6540C`.

**Residual:** WooCommerce remains inactive, so `product_header_content` was verified only with the CLI stub;
no live WooCommerce admin page was exercised. The new settings are inert until saved, by design.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** APPLIED / REVIEW PENDING (2026-11-13).

### 19.10 RDX-4 phase 4 - `cs_pos` default (2026-11-14)

**Change:** `inc/lib/redux-framework/config.php` only; `cs_pos` default `before` -> `right_space`.

**Why:** `before` was not one of the four field options (`left`, `right`, `left_space`, `right_space`). The live
saved value is `right_space`, so the corrected default matches the active site and is valid on reset/new install.
`ct_get_price_format()` still falls back to `left` when the option is empty; that fallback is intentionally
unchanged.

**Verification:**

- `php -l` clean on PHP **8.3.14** and **8.4.0**.
- Exact **one-line** diff (`before` -> `right_space`); no other file changed.
- Redux `cs_pos` field: default `right_space`, options `left,right,left_space,right_space`, default allowed.
- Live option remains `right_space`; normal format `%2$s&nbsp;%1$s`; special format
  `<span>%2$s&nbsp;<sup>%1$s</sup></span>`. With an empty option the fallback remains `%1$s%2$s`.
- `citytours` unchanged: **36,558** bytes, SHA-256
  `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D`, 158 keys. `citytours-transients`:
  SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`.
- Orders **1403/1404**, posts **33535/33536/33537**, user **11317** unchanged; rewrite signature stable;
  `mu-plugins` empty. Home **200** (183,035 bytes), hotel **33535** **200** (98,685), tour **33537** **200**
  (102,765) — identical to the phase-3 baseline.
- Backup `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix4_20261114` (`config.php.before`,
  `verify_fix4.php`, `verify_fix4.json`). New `config.php` SHA-256
  `FC59FF92489B909509D20F048BB8CBC629669800F9B8B631CDDAB54080B847C8`.

**Residual:** changing a default affects only a Theme Options reset or a fresh install; the live saved value was
not modified. `def_currency`, `map_api_key` copy and stale `copyright` remain separate items.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** APPLIED / REVIEW PENDING (2026-11-14).

### 19.11 RDX-4 phase 5 - `map_api_key` textdomain (2026-11-14)

**Change:** `inc/lib/redux-framework/config.php` only; the title, subtitle and description of `map_api_key` now
use the `citytours` textdomain instead of `trav`.

**Why:** the theme loads the `citytours` textdomain, so the three `trav` strings could never receive the theme's
Arabic translations.

**Verification:**

- `php -l` clean on PHP **8.3.14** and **8.4.0**.
- Diff: **3 insertions / 3 deletions**, all three strings in the same field.
- Static scan: **0** remaining `'trav'` literals in `config.php`; the map field block uses `citytours` for all
  three strings.
- `map_api_key` remains registered (`text`), with title `Google Map API Key`.
- `citytours` unchanged: **36,558** bytes, SHA-256
  `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D`, 158 keys. `citytours-transients`:
  SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`.
- Orders **1403/1404**, posts **33535/33536/33537**, user **11317** unchanged; rewrite signature stable;
  `mu-plugins` empty. Home **200** (183,035 bytes), hotel **33535** **200** (98,685), tour **33537** **200**
  (102,765) — identical to the phase-4 baseline.
- Backup `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix5_20261114` (`config.php.before`,
  `verify_fix5.php`, `verify_fix5.json`). New `config.php` SHA-256
  `71833FC4BE0255C1D7D81814BB625BBF89C440584948F709226D53FFE5351AFD`.

**Owner decision (2026-11-14):** no-op/unused fields are retained; no field will be deleted or hidden.

**Residual:** the admin `get_pages()`/currency-option overhead remained at this point (closed by phase 6, §19.14);
the orphan `custom_css[citytours` data was migrated later under CSS-1 (§19.16). The stale
`copyright`/`def_currency` defaults are not code fixes and stay as-is unless requested.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** APPLIED / REVIEW PENDING (2026-11-14).

### 19.12 TD-1 - theme textdomain load order and taxonomy-meta init (2026-11-15)

**Change:** two theme files.

- `functions.php`: `ct_setup_theme()` now calls `load_theme_textdomain( 'citytours', ... )` and
  `register_nav_menus()` on `after_setup_theme` priority **0**; `ct_load_redux_config()` (the
  `config.php` include) is deferred to `after_setup_theme` priority **1**, before Redux's own
  `createRedux` registration on priority **10**.
- `inc/functions/taxonomy-meta.php`: `Tax_Meta_Class`/`addText()` now run inside
  `ct_taxonomy_meta_init()` on `init` priority **1** instead of at file scope.

**Why:** WordPress 6.7+ loads translations lazily at the first `__()` call. The old file-scope
`register_nav_menus()`/`config.php` translations ran before `after_setup_theme`, which triggered
`_load_textdomain_just_in_time` for `citytours`, left early strings untranslated, and (with display enabled)
printed an 851-byte PHP notice at the top of every front-end page. The taxonomy meta labels had the same
early-call problem on admin screens.

**Verification:**

- `php -l` clean for both files on PHP **8.3.14** and **8.4.0**.
- `functions.php` SHA-256 `330C28EEB5B04F55811356B2234E85E168C0B82A7424500E09FAE0BDB316B3C1`;
  `inc/functions/taxonomy-meta.php` SHA-256
  `DB71DAAFE0233D989D83E877B39D9201776634A2D1F7B0909C5D38A9BF2325E8`.
- In-process front verifier: `textdomain_loaded=true`, `textdomain_warnings=[]`, nav menus
  `header`/`footer`/`header-menu`, `redux_class=false`, `ct_options_keys=158`, `saved_keys=158`.
- In-process admin verifier: `textdomain_loaded=true`, `textdomain_warnings=[]`, nav menus registered,
  `config_action_priority=1`, Redux instance present, **27** sections, `ct_options_keys=160` in memory,
  `saved_keys=158`.
- Negative control: temporarily restoring `functions.php.before` reproduced the
  `_load_textdomain_just_in_time` warning; restoring the new file removed it. The new file hash was verified
  afterwards.
- Authenticated HTTP: Theme Options **200** / **999,646** bytes with Redux present and no textdomain warning;
  `edit-tags.php?taxonomy=tour_type` **200** / **529,337** bytes with `ct_tax_icon_class` present and no
  warning.
- Front-end HTTP: home **200** / **182,184** bytes, hotel **33535** **200** / **97,834**, tour **33537**
  **200** / **101,914**. Each page is **851** bytes smaller than the 19.11 baseline (183,035 / 98,685 /
  102,765); a line diff against `final_home.html` shows the removed bytes are exactly the visible
  `_load_textdomain_just_in_time` notice at the top of the document.
- State after every check: `citytours` **36,558** bytes, 158 keys, SHA-256
  `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D`; `citytours-transients` **63**
  bytes, SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`. Orders **1403/1404**,
  posts **33535/33536/33537**, user **11317** unchanged; rewrite signature stable; `mu-plugins` empty.
- Loading Theme Options adds `fix_ex_rate`/`visa_permalink` in Redux memory and writes them on GET; every test
  was followed by `restore_option.php`, which returned the exact 158-key option and 63-byte transient hashes
  above. The QA session token metadata for user **11317** was created temporarily and restored
  (`"restored": true`).

**Residual:** the Arabic map-API-key strings are not in `languages/ar.po`, so the map field copy still falls
back to English; adding them is a translation-only change and has not been done. *(Completed later in TDX-2,
§19.15, 2026-11-16.)* The admin `get_pages()` / currency-option overhead is unchanged.

**Rollback:** restore `functions.php.before` and `taxonomy-meta.php.before` from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_textdomain_fix_20261114`; no DB rollback needed.
**Status:** APPLIED / REVIEW PENDING (2026-11-15).

### 19.13 TDX-1 - Customizer `$controls` dynamic-property declaration (2026-11-15)

**Change:** one bundled ReduxCore file (recorded vendor exception, Redux **3.5.7.10** unchanged):
`inc/lib/redux-framework/ReduxCore/inc/extensions/customizer/extension_customizer.php:45` now declares
`private $controls = array();` next to `$options`, with a `TDX-1` comment.

**Why:** `ReduxFramework_extension_customizer` assigned `$this->controls[...]` at line **561** and read it at line
**625** without declaring the property, so PHP 8.2+ emitted `Creation of dynamic property
ReduxFramework_extension_customizer::$controls is deprecated`. The baseline authenticated Customizer request both
printed the deprecation in the response HTML and appended it to `php_error.log`. Declaring the property is
behaviour-neutral: the array is only ever populated and read inside the same class.

**Verification:**

- `php -l` clean on PHP **8.3.14** and **8.4.0**.
- File SHA-256 `165C7A08...8B30` (before) -> `526165AF...CA1B` (after). Line count 811 -> 812; a
  byte-level line diff against `extension_customizer.php.before` shows exactly one inserted line and no other
  change.
- Baseline (before fix), authenticated `wp-admin/customize.php`: HTTP **200** / **2,159,898** bytes,
  `html_deprecation=present`, log delta **25,538** bytes including
  `Creation of dynamic property ReduxFramework_extension_customizer::$controls ... on line 561`.
- After fix, same authenticated request: HTTP **200** / **2,159,609** bytes, `html_deprecation=absent`,
  `log_dynamic_property=none`, `log_extension_customizer=none`; log delta **25,251** bytes (remaining lines are the
  pre-existing WordPress/WPBakery notices). The response is **289** bytes smaller, consistent with the removed
  deprecation markup. `customize-control` and `#customize-theme-controls` are still present, so the Customizer
  renders normally.
- State after every check: `citytours` **36,558** bytes, 158 keys, SHA-256
  `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D`; `citytours-transients` **63** bytes,
  SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`. Orders **1403/1404**, posts
  **33535/33536/33537**, user **11317** unchanged; rewrite signature `1bd9de70...` / `eb3dcd41...` stable;
  `mu-plugins` empty.
- The Customizer GET again wrote `fix_ex_rate`/`visa_permalink` defaults (160-key / 36,610-byte option in memory);
  `restore_option.php` returned the exact 158-key option and 63-byte transient hashes above. The temporary QA
  session token metadata for user **11317** was restored.
- A separate, unrelated authenticated admin browser session (access log `POST /wp-admin/options-permalink.php` at
  03:27:32 and 03:27:46) re-injected the same two Redux defaults as a normal admin-page side effect (160 keys /
  36,610 bytes / `7B31D0FE...B31D7`); `restore_option.php` was run once more and returned the exact 158-key /
  63-byte hashes above. The rewrite signature stayed `1bd9de70...` / `eb3dcd41...`, so no permalink change persisted.
- Untouched: `functions.php` `330C28EE...B3C1`, `config.php` `71833FC4...1AFD`.

**Residual:** none for this deprecation. The remaining PHP 8.2/8.4 items are the PHP **8.4** HTTP run (needs the
Apache/PHP switch, blocked by the service-restart failure) and the vendor `google.maps.Marker` warning.

**Rollback:** restore `extension_customizer.php.before` from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_tdx1_controls_20261115`; no DB rollback needed.
**Status:** APPLIED / REVIEW PENDING (2026-11-15).

### 19.14 RDX-4 phase 6 - Theme Options field-option query scoping (2026-11-16)

**Change:** one file, `inc/lib/redux-framework/config.php` (theme config, not vendor except that the
file lives under the bundled Redux directory).

- Added `ct_options_fields_needed()` (guarded by `function_exists`) and used it to build `$options_pages`
  (the 14 page selectors) only on requests that can render the fields. The default is now
  `array( '' => 'Select a page:' )`; `get_pages( 'sort_column=post_parent,menu_order' )` runs only when the
  helper returns true.
- The two currency settings (`def_currency`, `site_currencies`) now share
  `$ct_currency_options = ct_options_fields_needed() ? ct_get_all_available_currencies() : array();`
  instead of calling the currency-table query twice at include time.

The helper returns true for the Theme Options screen (`admin.php?page=theme_options`), the Customizer
(`customize.php`) and Customizer ajax (`admin-ajax.php` with `wp_customize` or an action containing
`customize`). It returns false for every other admin/admin-ajax request and for non-admin requests (front-end
custom styles, demo mode, Customizer preview), where the fields are never rendered.

**Why:** `config.php` is included on every admin request so Redux can register its menu and settings, but the
page list and currency list are only used to populate select/checkbox fields. Every dashboard, order, post-edit
and ajax request paid for `get_pages()` (all published pages with full row data) and a `SELECT *` on the
currency table. RDX-4 §3.6 flagged this; phase 6 scopes it without changing any option key, field, default or
save path.

**Verification (query audit, temporary mu-plugin, removed afterwards):**

A full query log was captured with a temporary mu-plugin (active only with `?ct_query_audit=1`) and a
5-screen A/B run; the config was swapped to `config.php.before` and back, with the same warm option state.

| Screen | Before | After | Delta |
|---|---|---|---|
| `wp-admin/index.php` (dashboard) | **116** | **115** | **-1** |
| hotel order **1403** edit | **101** | **100** | **-1** |
| `post-new.php?post_type=hotel` | **122** | **121** | **-1** |
| `admin.php?page=theme_options` | **93** | **93** | 0 |
| `customize.php` | **119** | **119** | 0 |

Query-level diff on the three scoped screens: `-1 SELECT wpstg0_posts.* ... post_type = 'page' ...` (the
`get_pages()` query) and `-1 SELECT * FROM wpstg0_ct_currencies`, `+1 SELECT * FROM wpstg0_posts WHERE ID = 809
LIMIT 1`. Post **809** is the site's privacy-policy page; WP core (`class-wp-privacy-policy-content.php`) loads it
on every admin request, and before phase 6 that lookup was free because `get_pages()` had primed the page-object
cache. The net saving is therefore **1 query** per non-Theme-Options admin request plus the removed full page
result set; Theme Options and Customizer keep the queries they need.

**Functional checks:**

- `php -l` clean on PHP **8.3.14** and **8.4.0**. File 81,330 -> **82,754** bytes, 1893 -> 1934 lines; SHA-256
  `71833FC4BE0255C1D7D81814BB625BBF89C440584948F709226D53FFE5351AFD` ->
  `D04A89FF635B35613D04E86058A20F3C8CE2153A457948AEF3BFBB481260FF38`.
- All five screens returned **200** with identical byte sizes before/after (417,742 / 416,430 / 592,377 /
  999,860 / 2,160,247 with the audit parameter). After normalising per-session nonces, timestamps and the
  auto-draft ID, the HTML is identical; the only remaining differences are the Redux timer text, the RSS
  widget's timeout milliseconds and the auto-draft ID.
- Final clean Theme Options GET (no audit parameter, no mu-plugin): **200** / **999,646** bytes, exactly the
  pre-task TD-1 capture. All **14** page dropdowns render with **34** options each and include page **809**;
  the `def_currency` select still renders its currency-table option (`value="1"`); `page=currencies` returns
  **200** / **345,930** bytes.
- State after every check: `citytours` **36,558** bytes, 158 keys, SHA-256 `037871F3...6118D`;
  `citytours-transients` **63** bytes, SHA-256 `D0BC7B0B...A69AA6`. Orders **1403/1404**, posts
  **33535/33536/33537**, user **11317** unchanged; rewrite signature `1bd9de70...` / `eb3dcd41...` stable;
  `mu-plugins` empty. The `post-new.php` runs created auto-drafts **33547-33550**; all four were deleted and the
  pre-existing auto-drafts **33540-33546** were left untouched. The temporary QA session token was restored after
  every run.

**Residual / limits:** the net win is **1** query on this install because the removed `get_pages()` also primed
the page cache. The page list is only available on `theme_options`, `customize.php` and Customizer ajax; a future
admin screen that renders a Redux field outside those contexts would show only the `Select a page:` placeholder.
On this copy `enable-custom-styles` is empty, so normal front-end requests never include `config.php`; if it is
enabled later, the helper also skips both queries on those front-end requests.

**Rollback:** restore `config.php.before` from
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_admin_scope_20261115`; no DB rollback needed.
**Status:** APPLIED / REVIEW PENDING (2026-11-16).

### 19.15 TDX-2 - Arabic map strings in the language pack (2026-11-16)

**Owner sign-off (2026-11-16):** RDX-1, RDX-2, RDX-3, CB-5, RDX-4 phases 1-6, TD-1 and TDX-1 are approved
("اعتمد ماهو منفذ") on the test copy; production rollout and the other approval-gated items remain separate.

**Scope:** three `map_api_key` strings in Theme Options, in both the theme translation files and (with owner
approval) the live language pack. Backups:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_map_i18n_20261116` (`ar.po.before`, `ar.mo.before`,
`langpack-ar.po.before`, `langpack-ar.mo.before`, rebuild and test scripts).

**Why the theme file alone did not work:** in WordPress **7.1**, `load_theme_textdomain()` only calls
`WP_Textdomain_Registry::set_custom_path()`; it does not load a file. `_load_textdomain_just_in_time()` asks the
registry for a path, and `get_path_from_lang_dir()` scans `wp-content/languages/themes/` first, falling back to
the custom theme path only when no language pack exists. The live file is therefore
`wp-content/languages/themes/citytours-ar.mo`. The three strings were already in the language-pack PO with an
empty `msgstr`, so the initial theme-only edit (30 entries) could not change the rendered page.

**Entries added (identical in both POs):**

| `msgid` | `msgstr` |
|---|---|
| `Google Map API Key` | `مفتاح Google Maps API` |
| `Input API key to show Google Maps` | `أدخل مفتاح API لعرض خرائط Google` |
| `If you don't have Map API key, you can get from <a href="…">Here</a>` | `إذا لم يكن لديك مفتاح Map API، يمكنك الحصول عليه من <a href="…">هنا</a>` |

Source refs were corrected from `config.php:171-173` to `config.php:222-224` in both files.

**File results:**

| File | Before | After | SHA-256 |
|---|---|---|---|
| theme `languages/ar.po` | 200,600 B | **200,878 B** | `C4F56C43...D5A9A` -> `8F58D73E...68C7D` |
| theme `languages/ar.mo` | 2,065 B | **2,445 B** | `5D44ED25...BE0D9` -> `4EFE2D28...2B53` |
| language pack `citytours-ar.po` | 222,111 B | **222,389 B** | `C06644D3...C7E1` -> `5A4F82A3...B9D54` |
| language pack `citytours-ar.mo` | 45,348 B | **43,000 B** | `20B5E281...0F2` -> `D6239210...66E5A` |

**MO rebuild checks:**

- Theme MO: **27 -> 30** entries; all 27 old translations preserved; UTF-8 valid.
- Language-pack MO: **536 -> 539** entries; every old entry's full `translations` array and every header are
  identical (`full_translation_diffs=0`, `headers_equal=yes`); the **5** plural entries keep their 6 forms. The
  file is smaller because `MO::export_to_file` re-encoded the same entries without the old file's extra
  table/padding, not because data was dropped.
- Pre-existing drift left untouched: `All countires` and `%s customer review` are translated in the
  language-pack PO but were absent from the pre-task MO.

**Live checks:**

| Check | Result |
|---|---|
| CLI `__()` for the three strings | **TRANSLATED** (previously `UNTRANSLATED`) |
| `View on map` / `Filters` regression | still translated |
| Authenticated `admin.php?page=theme_options` GET | **200** / **999,737** B |
| Rendered field title / subtitle / description | Arabic (`data-id="map_api_key"`) |
| English `Google Map API Key` label | absent |
| Saved option after restore | 36,558 B / `037871F3...6118D` / 158 keys |
| Transients after restore | 63 B / `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537, user 11317 unchanged |
| Rewrite signature / `mu-plugins` | `1bd9de70...` / `eb3dcd41...` stable; empty |

**State note:** an earlier admin GET had left `fix_ex_rate=false` and `visa_permalink=''` in the saved option and
bumped the transient's `last_save` to `1794801089`. Both keys were removed and the transient was rewritten with
`last_save=1794308321`, which reproduces the documented option and transient hashes exactly. The QA session token
was restored with `restore_session.php`.

**Residual / limits:** the language pack is outside the theme; a language-pack update can overwrite the three
entries again. The theme `ar.po`/`ar.mo` keep the translations as a fallback for installs without a language pack.
PHP **8.4** HTTP validation was completed on 2026-11-17 with PHP 8.4.0's built-in server (§19.17); the
Apache/PHP switch itself is still unavailable, so Apache keeps serving PHP 8.3.14.

**Rollback:** copy `langpack-ar.po.before` / `langpack-ar.mo.before` and `ar.po.before` / `ar.mo.before` back from
the backup directory; no DB rollback needed.
**Status:** APPLIED / REVIEW PENDING (2026-11-16).

### 19.16 CSS-1 - Orphan `custom_css[citytours` migrated (2026-11-16)

**Owner approval:** the owner reviewed the payload and answered **"نعم — رحّلها إلى custom_css"** on 2026-11-16.
This satisfies the backup + explicit-approval gate; it does not authorise a production rollout.
Backup/evidence: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_custom_css_20261116`
(`citytours.raw.before`, `citytours.json.before`, `orphan_custom_css.css`, `keys.before.txt`,
`citytours.raw.after`, `citytours.raw.final`, migration and verification scripts).

**Pre-state:** the option held **160** keys - the documented 158-key baseline plus the two admin-GET strays
`fix_ex_rate` and `visa_permalink` (**36,610** B / `7B31D0FE...B31D7`). `custom_css` and `custom_js` were empty,
the malformed key held **871** B, and no `_custom_css`/`custom_css` post or term meta existed.

**Payload:** SHA-256 `8DF70C436E5499D87A1FFD8DCFAECAE3C553A48D58DB3DA4F79CE4DDDF410533`, 61 lines. Site-specific
rules only: mobile footer stacking, `.blog1` two-column grid (≥991px), `#elementor-panel-state-loading`, and
Elementor page **28742** column ordering (≤500px). `ct_sanitize_inline_css()` only escapes `</style`, so no rule
is altered.

**Migration:** `custom_css := payload`, `unset(custom_css[citytours, fix_ex_rate, visa_permalink)` through
`update_option()`; no theme/plugin file changed. A guard aborted if the payload hash or key delta did not match.

| Item | Before | After |
|---|---|---|
| `citytours` | 36,610 B / 160 keys / `7B31D0FE...B31D7` | **36,523 B / 157 keys / `2AEAA3B8...1A027`** |
| `custom_css` | 0 B | **871 B / `8DF70C43...10533`** |
| `custom_css[citytours` | 871 B | **absent** |
| `custom_js` | 0 B | 0 B |
| `citytours-transients` | 63 B / `D0BC7B0B...A69AA6` | 63 B / `D0BC7B0B...A69AA6` |

**Live checks:**

| Check | Result |
|---|---|
| Front page | **200** / **183,145** B |
| `ct_style_main-inline-css` block | **915** B = newline + payload + WordPress `/*# sourceURL=... */`; payload byte-identical at offset 1 |
| Distinctive selectors on the page | all **8** present (footer media, footer block, social links, loading overlay, `.blog1`, grid columns, page-28742 ordering, `.mob-style`) |
| Authenticated Theme Options GET | **200** / **1,001,423** B, no PHP fatal/warning |
| Redux options blob `"custom_css"` | **871** B, byte-identical to the payload |
| Form field | `name="citytours[custom_css]"` present; malformed-key string absent |
| Ace `<pre>` / `<textarea>` | **869** B - display markup drops the two trailing newlines only |
| PHP 8.4 CLI | same option hash, sanitizer identity, `!important` and page-28742 rules intact |
| Fixtures / rewrite / `mu-plugins` | orders 1403/1404, posts 33535/33536/33537, user 11317 unchanged; `1bd9de70...` / `eb3dcd41...`; empty |
| Post-test reconcile | strays re-added by the admin GET removed; transient `last_save=1794308321`; QA session token restored |

**Residual:** the malformed key came from an older save/import path; the current field posts the correct name, so
no active writer recreates it, but no defensive `pre_update_option_citytours` filter drops keys containing `[`.
That would be a code change and was not made here. The registered `fix_ex_rate`/`visa_permalink` fields are still
re-materialised by Redux on admin-side initialisation, so a later admin request can re-add those two keys and bump
`last_save`; strip them after each admin check.

**Rollback:** restore `citytours.raw.before` byte-for-byte, or set `custom_css` to `''` and re-add the orphan key
with the archived `orphan_custom_css.css` value.
**Status:** APPLIED (2026-11-16).

### 19.17 PHP 8.4 HTTP validation (`cli-server`) and the template `$posts` reference bug (2026-11-17)

**Environment:** the WAMP multiple-PHP switch and `Restart-Service wampapache64` still fail, so PHP 8.4.0 HTTP was
run with PHP's built-in server instead of Apache:
`php.exe -d display_errors=1 -d error_reporting=E_ALL -d opcache.enable=0 -S 127.0.0.1:8090 -t C:\wamp64\www router84.php`.
The test-only router adds `X-CT-PHP-Version` to every response and exposes `/__ct_wp_probe` (WordPress loaded, option
summarised) and `/__ct_render?path=…` (full template render with `loop_end`/`the_post`/`pre_get_posts` probes, no WP
file edited). Requests send `Host: localhost` so canonical URLs match. This is the **`cli-server` SAPI, not
Apache/mod_php**; Apache remains on PHP **8.3.14** (`mod_fcgid`, confirmed in the `Server` header).

**Initial run (before the fix):**

| URL | Status | Bytes | PHP header | Diagnostics |
|---|---|---|---|---|
| `/wordpress/` | 200 | 182,913 | 8.4.0 | none |
| `/wordpress/login/` | 200 | 66,765 | 8.4.0 | none |
| `/wordpress/hotel/qa-test-hotel-20261110/` | 200 | 98,563 | 8.4.0 | 1 `Warning</b>` |
| `/wordpress/tour/qa-test-tour-20261110/` | 200 | 102,643 | 8.4.0 | 1 `Warning</b>` |
| `/wordpress/blog2/` | 200 | 116,070 | 8.4.0 | none |
| `/wordpress/wp-login.php` | 302 | 0 | 8.4.0 | `Location: http://localhost/wordpress/login/` |
| `/__ct_wp_probe` | 200 | 122 | 8.4.0 | 157 option keys, `custom_css` 871 B, orphan key absent |

The only displayed diagnostic was one
`Warning: Undefined array key 0 in …/wp-includes/class-wp-query.php on line 3884` on hotel **33535** and tour
**33537** (same finding as the pre-existing note in §19.3 - not Redux-related and not PHP-8.4-specific).

**Root cause:** `WP::register_globals()` (`wp-includes/class-wp.php:671`) binds
`$GLOBALS['posts'] = & $wp_query->posts`. `single-hotel.php` and `single-tour.php` assigned the related-post result
to `$posts` at template (global) scope, so `$posts = get_posts($args)` **replaced the main query's posts array**
with the related list while `post_count` stayed 1. At the end of the loop `have_posts()` calls `rewind_posts()`,
which reads `$this->posts[0]` and warns because the array is now empty.
Instrumentation proved the sequence: `loop_end post_count=1 current_post=0 posts_keys=[]`; the empty state first
appears between the related query's `posts_pre_query` (main `posts=1`) and the template's `wp_reset_postdata()`
`the_post` action (`posts=0`), with the main query object id (`1321`) unchanged throughout.

Contributing data issue, left unchanged: `get_post_meta($post_id, '_hotel_related')` / `'_tour_related'` are read
without `true`, so `post__in` receives a nested array (`[[]]`) and the related query returns no rows. Because the
list was empty, the main query's array became empty too; with a non-empty related list the warning would not fire
but the main query object would still be corrupted.

**Fix:** renamed the template variable in both files (`$posts` → `$related_posts`, two lines each; no other
`$posts` usage in either file). Template-only change, no DB/data/plugin/WP-core change. `php -l` clean on
**8.3.14** and **8.4.0**.

**After the fix (same harness, PHP 8.4.0, `E_ALL`):**

| URL | Status | Bytes | Errors |
|---|---|---|---|
| `/wordpress/` | 200 | 182,913 | `[]` |
| `/wordpress/login/` | 200 | 66,765 | `[]` |
| `/wordpress/hotel/qa-test-hotel-20261110/` | 200 | **98,426** (was 98,563) | `[]` |
| `/wordpress/tour/qa-test-tour-20261110/` | 200 | **102,506** (was 102,643) | `[]` |
| `/wordpress/blog2/` | 200 | 116,070 | `[]` |
| `/wordpress/wp-login.php` | 302 | 0 | `[]`, same `Location` |
| `/__ct_wp_probe` | 200 | 122 | `[]` |

- `/__ct_render` probe: hotel and tour report `LOOP_END post_count=1 current_post=0 found_posts=1
  posts_keys=[0] first_key_exists=yes`, `shutdown last_error=none`, and no warning in the body.
- Apache **8.3.14** re-check after the fix: home **200** / 182,866 B, hotel **200** / 98,379 B, tour **200** /
  102,459 B - **0** `Warning`/`Notice` strings on all three.
- DB/state after the run (`verify_state.php`, 8.3 CLI): `citytours` **36,523** B / **157** keys /
  `2AEAA3B8…1A027`; transients **63** B / `D0BC7B0B…A69AA6`; no strays; fixtures orders **1403/1404**, posts
  **33535/33536/33537**, user **11317** unchanged; rewrite signatures stable; `mu-plugins` empty; front-end
  `redux_loaded=no`. Server stopped, port **8090** no longer listening.

**Corrected 2026-11-17 (see §19.18):** the `capital_P_dangit()` deprecation recorded here was an artifact of this
test harness, not a theme bug. `router84.php` probed `the_content` in its **action** loop, so the zero-return
callback replaced the value with `null` (WP_Hook passes `null` when `accepted_args` is 0); the corrected
`add_filter()` probe returns the value and produces **0** deprecations. A read-only DB probe also confirmed that no
`post_content`/`post_excerpt` row is `NULL`, so the four theme call sites never receive null in practice. No theme
guard was added.
Other limits: the contact, FAQ and terms pages were not in the target list because page IDs 178/218/219 no longer
resolve through `get_permalink()`; `cli-server` is single-threaded and cannot replace an Apache/mod_php run.

**Evidence:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_php84_http_20261117` (`router84.php`, `fetch84.php`,
`targets.json`, `http84_report_prefix.json`, `http84_report_postfix.json`, pre/post bodies, `trace.log`,
`rollback_single_posts.md`).

**Rollback:** rename `$related_posts` back to `$posts` in the two templates (restores the warning); no DB rollback.
**Status:** APPLIED / REVIEW PENDING (2026-11-17).

### 19.18 Related-meta normalisation + `the_content` probe-artifact correction (2026-11-17)

**Scope:** close the two follow-ups from §19.17 - the "hidden" PHP 8.4 `capital_P_dangit()` deprecation and the
nested `_hotel_related`/`_tour_related` value passed to `post__in`. No cache layer, no DB/data change, no Redux
change; SAVEQUERIES/OPcache remain untouched.

**1. The deprecation was a harness artifact, not a theme bug.**
`router84.php` probed `the_content` inside its *action* loop (`add_action('the_content', function () { … })`, no
return, `accepted_args` 0). `WP_Hook::apply_filters()` passes `null` when `accepted_args` is 0, so
`capital_P_dangit()` received `null` and PHP 8.4 emitted
`str_replace(): Passing null to parameter #3 ($subject) … deprecated` at `wp-includes/formatting.php:5784`.
Evidence from the value tracer on hotel 33535 - `len=220` at priority 0/8.5/9.5, `len=221` at 10.5, `len=0` at
11.25 with a backtrace pointing at the probe closure - and from the chain dump, which listed an extra
`10=closure` / `11=closure` next to the real core/theme callbacks.

Harness fix (test files only): removed `the_content` from the action-probe list and added
`add_filter('the_content', fn($c) { log; return $c; }, 10, 1)`. Re-running `/__ct_render` on PHP **8.4.0**
(`E_ALL`, `opcache.enable=0`, late `template_redirect` error handler above Query Monitor's) gave **0**
deprecations, `shutdown last_error=none`, hotel **98,426** B, tour **102,506** B, home **182,913** B - identical to
§19.17. A read-only DB probe confirmed `count(post_content IS NULL) = 0` and `count(post_excerpt IS NULL) = 0`
across all post types, so the four theme call sites never receive null. **No theme guard was added.**

**2. Related meta is now normalised before use.**
The meta is stored in two shapes: real demo content has one row per related ID (`get_post_meta()` → flat list of
numeric strings), while fixtures **33535/33537** store a single serialised empty array (`a:0:{}` →
`get_post_meta()` → `[[]]`). Passing the raw value to `post__in` produced a nested value; `WP_Query` turned it into
`… wpstg0_posts.ID IN (0) …` - a query that can never match (measured on 33535; the identical second call was
served from WP_Query's result cache).

Change:

- `inc/functions/functions.php` (after `ct_body_class()`, ~line 977): new `ct_normalize_related_ids($value)` -
  flattens one level, skips non-scalars, `absint()`, de-duplicates, `array_values()`.
- `single-hotel.php:26` and `single-tour.php:48`: read the meta through the helper.
- `single-hotel.php:292` and `single-tour.php:350`: only run `get_posts()` when the normalised list is non-empty
  (`!empty($related_ht) ? get_posts($args) : array()`), which also preserves the previous "zero related items"
  output for `[[]]`.
- The map loops (`single-hotel.php:777/823`, `single-tour.php:781/823`) now receive flat integers instead of
  possibly-nested arrays.

**Verification (read-only unless noted):**

| Check | Result |
|---|---|
| Helper unit probe (8.3 CLI) | flat 4 rows → `[12263,3950,3302,2445]`; `[[]]` → `[]`; `[[12263,'3950']]` → `[12263,3950]`; `['565',[1219,'0'],'',null,1219]` → `[565,1219]`; `''` → `[]`; `'12263,3950'` → `[12263]`; `[[[7]]]` → `[]`; `[-5,'12']` → `[5,12]` |
| Nested SQL (old path) | `SELECT … WHERE 1=1 AND ID IN (0) AND post_type IN ('hotel','tour') … LIMIT 0, 4` - 0 rows, 1 query; new path **0** queries |
| PHP 8.4.0 `/__ct_render` hotel / tour / home | 200 / **98,426** / **102,506** / **182,913** B, 0 `Warning`/`Deprecated`, 0 captured deprecations, `last_error=none` |
| PHP 8.4.0 fixtures | hotel 33535 **98,426** B and tour 33537 **102,506** B, 0 related cards, 0 diagnostics |
| Apache 8.3.14 hotel **186** / tour **595** | 200 / **130,528** B and **127,180** B; **4** `tour_container` cards each; body **byte-identical** to the pre-change capture (`before_hotel_186.html`, `before_tour_595.html`) |
| Apache 8.3.14 fixtures | 200 / 98,379 B and 102,459 B; 0 related cards; 0 `Warning`/`Deprecated` |
| `php -l` 8.3.14 + 8.4.0 | clean on the three touched files |
| State / fixtures | option **36,523** B / **157** keys / `2AEAA3B8…1A027`; transients **63** B / `D0BC7B0B…A69AA6`; `custom_css` 871 B / `8DF70C43…10533`; fixtures 1403/1404, 33535-33537, 11317 unchanged; `redux_loaded=no` |

**Evidence:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_related_fix_20261117`
(`probe_helpers.php`, `probe_query_cost.php`, `probe_query_sql.php`, `before_*.html`, `after_*.html`) and
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_null_content_20261117` (`probe.php`, `probe2.php`, `probe3.php`);
`ct_php84_http_20261117\router84.php` holds the corrected probe.

**Rollback:** revert the two template lines to the raw `get_post_meta()` read and `get_posts($args)`, and remove the
`ct_normalize_related_ids()` block from `inc/functions/functions.php`. No DB rollback; no data was written.
**Status:** APPLIED / REVIEW PENDING (2026-11-17).

### 19.19 QA-04, map-coordinate guard and the diagnostic `tour_id` query (2026-11-18)

**Scope:** the last three residual code/diagnostic items. No cache layer, no DB/data mutation, no Redux change, no
role/schema change. Fixtures 1403/1404, posts 33535-33537 and user 11317 were not touched.

**1. QA-04 - duplicate `selected_currency` cookie (closed).**
`ct_init_currency()` is called from `get_header` (`inc/functions/main.php:27`), `ct_price()` (`currency.php:424`),
`ct_calc_deposit_price()` (`functions.php:75`) and both booking AJAX handlers. With an empty currency table
`ct_get_currency_symbol()` returns false, `$_SESSION['currency_symbol']` stays empty and every `ct_price()` call
re-invoked `ct_init_currency()`, which re-sent `Set-Cookie: selected_currency`. Reproduced with a read-only HTTP
harness (`qa04_router.php`, PHP 8.4 `cli-server`): four calls produced **4** identical headers.

Fix: a request-scope `static $cookie_sent = false` in `ct_init_currency()` (`inc/functions/currency.php:275`); the
`setcookie()` block runs only once and sets the flag. Session values (`user_currency`, `exchange_rate`,
`currency_symbol`), validation, user-meta update and cookie attributes are unchanged.

| Check | Before | After |
|---|---|---|
| Harness: 4 `ct_init_currency()` calls with an empty symbol each time | 4 `Set-Cookie: selected_currency` | **1**; same final session values |
| Real HTTP `?selected_currency=eur` / `1` / `zzz` | 1 header (live table has a symbol row) | 1 header |
| `php -l` 8.3.14 + 8.4.0 | - | clean |

**2. Empty/short `_hotel_loc` / `_tour_loc` warnings (closed).**
`single-hotel.php:631-632` cast `$hotel_pos[0]`/`[1]` from a raw string; when `_hotel_loc` was empty (hotels
**33024**, **557**) PHP 8 emitted `Uninitialized string offset 0/1`. The same pattern existed for related markers
and in `single-tour.php`.

Fix: `ct_normalize_map_position()` in `inc/functions/functions.php` (after `ct_normalize_related_ids()`) turns
missing/blank values into `array()` and any non-blank value into a two-float array (`lat`, `lng`); missing components
become `0`, preserving the old cast result. Used at `single-hotel.php:25` and at every related/centre position read
(`single-hotel.php:784,828`; `single-tour.php:44,788,828`); the two unconditional main-map echoes use
`isset(...) ? (float) ... : 0`.

| Check | Result |
|---|---|
| Helper unit probe (8.3 + 8.4) | `''`/whitespace/null → `[]`; `'29.3795127,34.8019485,14'` → `[29.3795,34.8019]`; `' 29.5 , 34.6 '` → `[29.5,34.6]`; `'12.3'` → `[12.3,0]`; `'abc'` → `[0,0]`; array pair → floats; `[]` → `[]`; negative pair preserved |
| PHP 8.4.0 `/__ct_render` hotel **33024** (empty loc) | 200 / 110,095 B, **0** warnings, `last_error=none` |
| PHP 8.4.0 hotel 186 / tour 595 / fixtures / home | 200, 0 warnings, 0 deprecations, `last_error=none`; fixtures/hotel bytes unchanged (98,426 / 102,506 / 182,913) |
| Apache 8.3.14 hotel 186 / tour 595 | 200 / 130,528 / 127,180 B, **4** related cards; markup identical to `before_*.html` after normalising date fields and per-request nonces |
| `php -l` (8.3.14 + 8.4.0) | clean on `currency.php`, `functions.php`, both single templates |

**3. The `tour_id` log query (closed - diagnostic tooling, no product code).**
The query in the old QA log came from the temporary read-only probe
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_inspect_content.php:62`, which queried
`wpstg0_ct_tour_schedule_meta WHERE tour_id=%d` although that table has `schedule_id`. No theme/plugin caller
exists. The probe was corrected to
`SELECT sm.* FROM …ct_tour_schedule_meta sm INNER JOIN …ct_tour_schedules s ON s.id = sm.schedule_id WHERE s.tour_id=%d`;
it lints clean and runs with 0 DB errors. A separate index check confirmed all declared lookup indexes
(`booking_lookup`, `status_created`, `post_id`, `post_type`, `order_id`, `post_status`) are present, so the old
`dbDelta duplicate key` log lines are historical noise - no schema or code change.

**State:** option **36,523** B / **157** keys / `2AEAA3B8…1A027`; transients **63** B / `D0BC7B0B…A69AA6`;
`custom_css` 871 B; fixtures and rewrite signatures unchanged; `redux_loaded=no`. All test servers stopped, port
**8090** released.

**Evidence:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_residual_fix_20261118` (`qa04_router.php`,
`probe_map_helper.php`, `map_fixtures.php`, `schedule_schema.php`, `index_check.php`, `currency_baseline.php`,
`before_*`/`after_map_*` HTML).

**Rollback:** restore the pre-2026-11-18 versions of the four PHP files (remove `static $cookie_sent` and
`ct_normalize_map_position()`, restore the raw meta reads/`explode()` calls); no DB rollback.
**Status:** APPLIED / REVIEW PENDING (2026-11-18).


