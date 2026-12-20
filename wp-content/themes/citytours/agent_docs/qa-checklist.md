# CityTours — Manual Front-End QA Checklist

> **Purpose:** repeatable manual acceptance pass for the `citytours` theme + `ct-booking` 1.2.1
> booking flow. This checklist is **staging/local only**; it is not a production sign-off and does
> not replace the evidence in `verification.md`.
>
> **Status:** created by P3-5 (2026-11-04). P3-5 did not execute the full manual pass; automated
> preflight and HTTP checks are recorded in `verification.md §7`. On 2026-11-06 the owner approved
> P3-6, CB-3, CB-4, P3-7 and the reviewed batch P3-4/P3-5/P3-5a-d/CB-1b/CB-2. P3-7 closed the two
> residuals from that review. The manual pass was executed on **2026-11-07**, with a registration and
> authenticated-wishlist follow-up on **2026-11-08**, then registration enablement/password wiring and the
> privacy-policy fixture later the same day. Booking creation and non-destructive admin QA were executed on
> **2026-11-10** (§12.8). **QA-07/QA-08 are resolved**; **QA-09 (admin edit save data loss) is resolved** after the
> owner-approved follow-up fix and disposable-data verification; the pass remains **PARTIAL / HOLD** (see §12) and
> does not replace production sign-off.

---

## 1. Preconditions

| Item | Expected value |
|---|---|
| Site | `http://localhost/wordpress/` (WAMP, Apache 2.4.62) |
| PHP | 8.3.14 primary; repeat the smoke checks on 8.4.0 |
| Theme | `citytours` active (`template` = `stylesheet` = `citytours`) |
| Required plugin | `ct-booking` 1.2.1 active (`Requires PHP: 8.3`) |
| Optional plugin | `classic-editor`; `woocommerce` may be active locally but the theme integration is **off** |
| Locale | `ar` (Arabic); check both Arabic and English strings where the theme falls back |
| Permalinks | `/%postname%/` |
| WooCommerce integration | `enable_woocommerce_integration` empty/off; WooCommerce is not production scope |
| Payments | `pay_paypal` empty; do **not** use real cards. PayPal sandbox QA is still open |
| Maps | `map_api_key` is configured and the single loader is in place; the vendor Marker deprecation warning is noted in section 12.7 |
| Currency data | `wp_ct_currencies` has 0 rows; `eur` may be enabled but displays 1:1 until an exchange rate exists |
| Email | Delivery is out of scope; verify only that code paths call the default WordPress mail functions |

### Local fixtures — do not delete or recreate

| Fixture | IDs / values |
|---|---|
| Hotel | **181** `demo-hotel-cairo` |
| Hotel rooms | **182** double, **183** family |
| Tour | **184** `demo-tour-cairo` |
| Pages | **185** hotel cart, **186** hotel checkout, **187** hotel confirmation, **188** tour cart, **189** tour checkout, **190** tour confirmation, **191** wishlist |
| Login page | **176** `/login/` — `templates/template-login.php`; `citytours[login_page]=176` |
| Contact page | **178** `/contact-us/` — `contact.php` |
| Terms page | **218** `/terms-and-conditions/` — `citytours[hotel_terms_page]=218`, `citytours[tour_terms_page]=218` |
| FAQ page | **219** `/faqs/` — `templates/template-faq.php` |
| FAQ content | `faq_cat` **39** الحجوزات, **40** الدفع, **41** الحساب; `faq` posts **220–225** (two per category) |
| Theme orders | 4 rows: **1–4** (`1`/`3` hotel, `2`/`4` tour) |
| Booking rows | 2 hotel bookings, 2 tour bookings |
| Vacancies | 2 rows |
| WC fixtures (optional) | products **207–211**, categories **34–36** |

The pages, FAQ terms/posts and theme-option mappings added on 2026-11-07 are local QA fixtures. Pre-change database
dump: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_content_backup_20261107\wordpress_before_demo_content.sql`
(1,035,677 bytes; SHA256 `A8CE06FF…20D30F`). Do not treat them as production content.

The disposable booking orders created for the 2026-11-10 pass (hotel 43, tour 44) were deleted after verification;
the four theme orders **1-4** and their booking rows remain the baseline fixtures.

### Safety

1. Back up the database and the current theme before destructive checks.
2. Use the existing test orders; do not edit or delete production orders.
3. Do not change `enable_woocommerce_integration`, payment credentials or production options.
4. If a test needs a new order, record its ID here and clean it up with approval.
5. Keep `WP_DEBUG=false` on this install; use a copy for debug logging.

---

## 2. Automated preflight

Run these before the manual pass and attach the output to the review:

| Check | Command / probe | Pass condition |
|---|---|---|
| PHP lint | `ct_p16_lint.ps1` | 173 in-scope files, 0 failures on 8.3.14 and 8.4.0 |
| i18n/static | `ct_p34_static_probe.php` | 7/7 PASS (domains, BOM, short tags) |
| P3-4 escaping | `ct_p34_escape_probe.php` | 8/8 PASS |
| P3-5c/P3-5d hardening | `ct_p35c_probe.php`, `ct_p35c_admin_review_probe.php` | combined **19/19** PASS; review add screen PASS |
| P3-6 rating helper | `ct_p36_probe.php` | **12/12** PASS on both PHP versions; no `round()`/undefined-key warnings |
| P3-7 review residuals | `ct_p37_probe.php` | **24/24** PASS on both PHP versions; safe `unserialize`, escaped shop breadcrumbs |
| P3-3 assets | `ct_p33_style_probe.php`, `ct_p33_css_render_probe.php`, `ct_p33_js_render_probe.php` | 32/32, 8/8 and JS render PASS |
| Conditional load | `ct_p32_probe.php` (all contexts) | ALL PASS |
| Order screens | `ct_p32_order_render_probe.php`, `ct_p32_tour_order_render_probe.php` | hotel 8/8, tour 12/12 |
| CB rewrite/menu | `ct_cb1b_probe.php`, `ct_cb2_probe.php` | CB-1b **19/19**, CB-2 **9/9** on both PHP versions; 353 rules; current signatures |
| 14-URL sweep | `ct_p26_sweep.ps1` on 8.3.14 and 8.4.0 | no new warnings/fatals; only the 8 Redux deprecations plus the pre-existing core `_load_textdomain_just_in_time` notice per URL; no theme rating warnings |
| Nonce/capability | `ct_p35_nonce_probe.php`, `ct_p35b_cart_probe.php` + HTTP cart probes | admin/public **6/6 PASS**; cart handlers **8/8** (missing nonce -> JSON `success:0`, valid nonce accepted) |
| Security scan | `ct_p35_security_scan.php` | review counts and findings in `verification.md §7` |
| DB state | `ct_p34_db_probe.php` | orders 4, hotel bookings 2, tour bookings 2, vacancies 2, schema 2.0 |

---

## 3. Public route smoke

Open each URL in a clean browser profile. Expected for every row: HTTP 200 (except deliberate 404
checks), no PHP warning/fatal, no BOM or stray character before `<!DOCTYPE html>`, no broken layout.

| URL | What to check |
|---|---|
| `/` | home sections, search forms, footer, Arabic and fallback labels |
| `/hotel/` | archive title, filters, map, pagination, room/price cards |
| `/tour/` | archive title, filters, map, pagination, tour cards |
| `/faq/` | accordion/tabs, no duplicated headings |
| `/hotel/demo-hotel-cairo/` | gallery, dates, room list, cart form, reviews, map |
| `/tour/demo-tour-cairo/` | gallery, schedule/date, people selector, cart form, reviews, map |
| `/hotel-cart/` | empty and populated states; server-side totals |
| `/hotel-checkout/` | required fields, payment choice, totals, nonce present |
| `/tour-cart/` | empty and populated states; server-side totals |
| `/tour-checkout/` | required fields, payment choice, totals, nonce present |
| `/?s=cairo&post_type=hotel` | search results, query preservation, pagination |
| `/?post_type=hotel` | archive/query fallback |
| `/?post_type=tour` | archive/query fallback |
| `/contact-us/` | contact form, phone/work time, map, no unescaped option HTML |
| `/product/demo-hotel-cairo/` | optional WC; product breadcrumb "Shop" URL/title/label escaped, no warnings |
| `/product-category/hotels/` | optional WC; category breadcrumb uses the same escaped "Shop" link |
| `/login/` | login form, captcha image, redirect parameters |
| `/nonexistent-qa-url/` | 404 status and theme 404 layout (custom `404_page` is empty locally) |

Also check `?page=2` on archives, one invalid date range, and one invalid search term.

---

## 4. Hotel booking flow

1. Open hotel **181**; choose valid dates and a room, then submit the price preview.
2. Confirm the displayed price is recalculated from server data; changing hidden price fields must
   not change the cart total.
3. Add the room to the cart; confirm the cart row, quantity, add-ons and currency display.
4. Change dates/rooms on the cart page; confirm totals update and stale rows do not overwrite each
   other.
5. Open checkout; check required-field validation, honeypot (`ct_hp`) and any visible consent text.
6. Submit with payment disabled/offline; confirm the order is created in `wp_ct_order` with the
   correct `post_type=hotel`, booking number, total and `status`.
7. Confirm the confirmation page **187** works with a valid booking number + PIN and rejects an
   invalid pair without leaking order data.
8. Confirm the confirmation e-mail code path is reached (do not judge delivery).
9. In wp-admin, open the hotel order list/edit screen; verify totals, customer data, statuses and
   delete/bulk actions require the expected nonce and `manage_options` where applicable.
10. Repeat one failed/edge case: invalid date, room with no vacancy, negative/zero counts.

---

## 5. Tour booking flow

1. Open tour **184**; choose a valid date/time, adults and kids, then submit the price preview.
2. Confirm server-side recalculation and that posted amounts are ignored.
3. Add to the tour cart; verify the row, people counts, total and currency.
4. Update the cart and open checkout; verify required fields, honeypot and totals.
5. Submit with payment disabled/offline; confirm a `post_type=tour` order and booking rows.
6. Confirm the tour confirmation page **190** with the booking number + PIN; reject an invalid pair.
7. In wp-admin, open the tour order list/edit screen and repeat the hotel checks.
8. Test one tour with no schedule/availability and one invalid people count.

---

## 6. Forms, reviews, wishlist and login

| Area | Manual check |
|---|---|
| Contact page | Submit valid/invalid data; verify nonce failure, honeypot and rate-limit messages; confirm no script/HTML is echoed |
| Legacy contact endpoint | POST only; a GET must return 405; missing/invalid nonce must not send mail |
| Newsletter endpoint | POST only; invalid e-mail, nonce failure and rate limit; no address disclosure |
| Legacy review endpoints | hotel/tour/restaurant/transfer; rating bounds, length limit, nonce, honeypot, rate limit |
| Review AJAX | `get_more_reviews`, `submit_review`; missing `nonce` is rejected; review content is escaped in list/detail views |
| Wishlist | add/remove as logged-in and logged-out user; nonce and JSON error handling; wishlist page **191** |
| Login/registration | captcha refreshes, wrong captcha, valid login redirect, no PHP warnings |
| Currency switch | switch to an enabled currency; invalid cookie/query value falls back safely; prices do not become `0.00` |

---

## 7. wp-admin smoke (logged-in administrator)

- Theme options load and save; no PHP notices.
- Hotel/tour order lists: filter, sort, pagination, bulk action and one row delete.
- Vacancies: add/edit/delete, date filters, no SQL errors.
- Reviews: filter, approve/unapprove, bulk action, single delete.
- Currencies: add an exchange rate, save/delete, clear/flush cache behavior.
- Install demos screen: output is escaped; do not run a destructive import without a backup.
- Sidebar generator: AJAX URL and nonce present; no mixed-content or missing-nonce errors.
- Migration notice: with the schema at 2.0 there should be no false warning; do not run migrations
  against production from this checklist.

---

## 8. Security and deployment checks

1. Confirm the two P3-5a removals return **404**:
   - `/wp-content/themes/citytours/assets/error_log`
   - `/wp-content/themes/citytours/inc/admin/hotel/vacancies-admin-panel.php.bak`
2. Confirm the production `.htaccess`/web-server config blocks directory listing and direct access
   to logs and backups.
3. Confirm the session cookie has `HttpOnly` and `SameSite=Lax`; on HTTPS confirm `Secure`.
4. Confirm `assets/*.php` endpoints return 405 to GET and reject a missing nonce.
5. Confirm the four cart AJAX actions (`ct_hotel_update_cart`, `ct_tour_update_cart`,
   `ct_add_hotel_to_woo_cart`, `ct_add_tour_to_woo_cart`) return JSON `success:0` when the nonce is missing.
6. Confirm no raw `$_GET`/`$_POST` is echoed and ordinary headings render escaped titles
   (`esc_html( get_the_title() )`, P3-5c).
7. Confirm Google Maps is loaded with an approved key/restriction; do not ship the hardcoded key.
8. Confirm the six P3-5d `unserialize()` guards and the two thank-you calls block classes
   (`allowed_classes => false`) and fall back to arrays before production.

---

## 9. Cross-browser / visual / accessibility

- Chrome, Firefox and Edge (latest) at 1440 px, 1024 px and 390 px widths.
- Check header/menu, search forms, maps, date pickers, modals, cart/checkout, tabs/accordions.
- Check focus states, labels, keyboard use for date pickers and forms, and alt text on hero/gallery
  images.
- Confirm Arabic right-to-left layout, header/footer fallback labels and no text overflow.
- Confirm no console errors from theme JS; known vendor/core warnings are recorded in the sweep.

---

## 10. Sign-off

| Field | Value |
|---|---|
| Reviewer | OpenCode local QA pass (not a human owner sign-off) |
| Date | 2026-11-07; booking/admin follow-up 2026-11-10 |
| Theme version / build | `citytours` 2.5.4 |
| PHP versions | 8.3.14 Apache HTTP / 8.4.0 CLI + `cli-server` HTTP probes (§12.25) |
| Automated preflight | pass (2026-11-06 evidence, re-used) |
| Hotel flow | pass through order creation + offline persistence; confirmation e-mail not sent |
| Tour flow | pass through order creation + offline persistence; confirmation e-mail not sent |
| Admin smoke | pass for list/filter/edit/no-op save/bulk status on disposable orders; destructive delete/bulk delete not run |
| Contact/login/FAQ/wishlist | render pass; registration/captcha and hotel/tour wishlist add/remove pass; registration now enabled with password wiring and a privacy fixture; QA-07/QA-08 resolved |
| Security/deployment | partial - endpoint/nonce/cookie/admin-auth checks pass; production items blocked |
| New defects found | QA-01/QA-01b (fixed 2026-11-07); QA-02/QA-03 resolved by demo fixtures; QA-04 fixed 2026-11-18 (§12.27); QA-06 resolved 2026-11-09; QA-05 local fatal/warnings fixed 2026-11-08 (vendor upgrade out of scope); QA-07/QA-08 resolved 2026-11-08; QA-09 resolved 2026-11-10 (admin edit save data loss) |
| Approval | **hold - owner review required**; not a production sign-off |

---

## 11. Known gaps that are not QA surprises

- Google Maps duplicate loading, the five hardcoded key tags and the empty `map_api_key` were fixed on
  2026-11-09 (section 12.7); only the vendor `google.maps.Marker` deprecation warning remains.
- PayPal sandbox retry/DoDirectPayment needs credentials; `pay_paypal` is empty.
- Currency table empty while `eur` may be enabled; prices fall back to 1:1.
- Custom `404_page` is empty locally; the theme 404 path is what is tested here.
- WordPress/WooCommerce vendor notices are outside the theme-owned QA scope.
- The 2026-11-06 owner approval covers P3-4/P3-5/P3-5a-d/CB-1b/CB-2, P3-6, P3-7, CB-3 and CB-4. It is not a
  manual QA or production sign-off.
- The 2026-11-06 code review for P3-4/P3-5/P3-5a-d/CB-1b/CB-2 passed with no blocking finding. **P3-7
  (2026-11-06)** closed the two non-blocking residuals from `verification.md §9` (the `maybe_unserialize()`
  review/order paths and the WooCommerce shop breadcrumb URL/title/label); all items are approved.
- **CB-1b (resolved 2026-11-05):** the theme's `visa` registration now uses the same signature-based flush as
  the plugin (`ct_theme_rewrite_signature`), so normal requests no longer regenerate `rewrite_rules`. A real
  Redux `visa_permalink` save was not exercised; the signature change was simulated.
- Local `visa` content is empty (0 published posts, 0 `visa-category` terms); `/visa/` returns **200** but the
  populated visa archive/term paths were not exercised.
- **CB-2 (real admin session exercised 2026-11-07):** the room-type `is_admin()` capability guard was verified
  with `WP_ADMIN`/user 1 and with a real wp-admin session. The Hotels -> Room Types screen rendered; no new
  capability was added. Re-check after deploy.
- **CB-3 (metadata only):** the `Requires PHP: 8.3` header was verified with `get_file_data()`; WordPress's
  plugin screen/activation guard on PHP < 8.3 was not exercised because only PHP 8.3.14 and 8.4.0 are installed.
- **CB-4 (automated final pass, 2026-11-06):** plugin header 1.2.1 / `Requires PHP: 8.3`, `REWRITE_VERSION`
  1.2.1, signature `9673db03…`, 353 rules; plugin lint **2/2**, theme lint **173 / 0** on both PHP versions;
  probes **13/13**, **23/23**, **9/9**, **19/19**, i18n **134/134**; normal requests made **0** rewrite flushes;
  HTTP smoke resolved 11 front-end URLs **200** (empty hotel/tour carts via **302**) and unauth wp-admin **302**
  with 0 error patterns; DB unchanged (options 479, `wp_ct_order` 4, products 5, terms 38). No plugin-owned
  runtime issue; the pre-existing `service_provider` role is untouched.
- **P3-6 (resolved 2026-11-06):** `ct_rating_smiles()` now normalizes numeric input, clamps to 0-5 and
  escapes the icon class; the rating-summary reads use `?? 0`. The `round(null)` deprecation and the four
  undefined-array-key warnings on the hotel single are gone. The 14-URL sweep still reports the 8 Redux
  dynamic-property deprecations plus the pre-existing WordPress `_load_textdomain_just_in_time` notice from
  `inc/lib/redux-framework/config.php:24`; both are vendor/config-owned and not rating-related.
- **P3-7 (resolved 2026-11-06):** the review rating-detail and order `other` data use
  `is_serialized()` + `@unserialize(..., allowed_classes => false)`; the review panel skips non-array data. The
  WooCommerce product/product-category shop breadcrumbs escape URL, title attribute and label. Probe **24/24**
  on both PHP versions; HTTP product 207 and categories 34/36 **200** with 0 error patterns and the escaped
  "Shop" link. This closes the two residuals from `verification.md §9`.
- **Not exercised:** the `Requires PHP` activation guard on PHP < 8.3; a real HTTP request under PHP 8.4 (CLI only);
  populated visa archive/term; confirmation e-mail delivery; destructive admin delete/bulk-delete actions; PayPal
  sandbox; real-browser cross-viewport and accessibility checks. Order creation and non-destructive admin
  list/filter/edit/no-op-save/bulk-status actions were exercised on 2026-11-10 (§12.8). `uninstall.php` is still a
  no-op, so the two signature options remain on uninstall.
- **QA-09 (resolved 2026-11-10):** the admin order save was losing persisted fields absent from the forms:
  `location`/`location_desc` on both order types, tour booking `details`/`st_id`, and hotel booking
  `room_price`/`tax`. The owner-approved fix loads the existing header/child rows before rebuilding and carries
  those values forward; new rows still use the original defaults. Verified with real edit-form no-op saves on
  disposable orders 45/46 (non-zero `room_price=850.00`/`tax=100.00`, `st_id=1`, non-empty `details`) and with
  insert-path orders 47/48; all test rows were deleted and existing rows were unchanged. Evidence `§12.8`,
  `verification.md §18` and `changelog.md` QA-09.
- **Registration setting (resolved 2026-11-08):** `users_can_register=1`; the signup link and
  `/login/?action=register` form render. The header and template are also guarded, so disabling the option hides
  the link/form and the login page shows a disabled notice (QA-07 closed).
- **Registration password (resolved 2026-11-08):** the registration handler now applies the submitted `pwd`
  after nonce validation, and successful registration redirects to the login page with `?registration=success`;
  the chosen password logs in (QA-08 closed).
- **Privacy fixture (2026-11-08):** page **3** was published as `سياسة الخصوصية` with Arabic demo content;
  `wp_page_for_privacy_policy=3`; the registration form links both terms page **218** and the privacy page.
- **Contact map (finding from 2026-11-07; resolved 2026-11-09):** the contact page loaded Google Maps JavaScript
  twice (one direct no-key URL plus the keyed copy), producing a browser console error; there was no PHP error
  (QA-06). The fix is recorded in section 12.7.
- The `assets/error_log` and `vacancies-admin-panel.php.bak` files were removed in P3-5a (expect 404).

---

## 12. Manual QA execution record (2026-11-07)

**Status:** PARTIAL / HOLD for owner review. No order was created during the original 2026-11-07 pass; the
approved disposable booking/admin follow-up on **2026-11-10** created and then deleted two test orders (§12.8).
The owner-approved **QA-01/QA-01b** checkout fix was applied afterward and verified; demo content fixtures were
then added (§12.4a) and resolve the **QA-02/QA-03** blockers. **QA-07/QA-08 were resolved in §12.4c**
(registration enabled, `pwd` wired, privacy page published); **QA-04** was observed here but was fixed on
2026-11-18 (§12.27); **QA-06** is resolved (section 12.7) and **QA-09** was resolved by the owner-approved save
fix recorded in §12.8. The database is back
to **4** theme orders, **2** hotel bookings, **2** tour bookings, **2** vacancies, **0** reviews and **0**
currencies after the follow-up cleanup.

**Environment:** local WAMP, Apache 2.4.62 / PHP 8.3.14 for HTTP; PHP 8.4.0 for CLI and `cli-server` HTTP probes
(§12.25). Locale `ar`.
A real wp-admin session for user 1 was created for this pass; the temporary session token has expired and no
cookie was retained after QA.

### 12.1 Public routes

**Pass (HTTP 200, no PHP warning/fatal in the tested page):** `/`, `/hotel/`, `/tour/`, `/hotel/demo-hotel-cairo/`,
`/tour/demo-tour-cairo/`, `/contact-us/`, `/login/`, WC product **207**, WC category **34/36**, search and
`?post_type=` query archives, and `/visa/`. `/nonexistent-qa-url/` returns **404**. Both removed P3-5a artifacts
return **404**.

**Fixture/config gaps (not theme code regressions):**

- **QA-02:** `/faq/` sends a **302** to `/faqs`, which returns **404** because the `faq` post type has **0**
  published posts. The post type and rewrite rules are registered.
- **QA-03:** page **178** (`/contact-us/`) and page **176** (`/login/`) are published but have empty
  `post_content` and the default page template. No contact form, login form or captcha renders. The
  `contact.php` "Contact US Page" template exists but is not assigned. Contact and login/captcha manual checks
  are therefore blocked.
- Empty `/hotel-cart/` and `/tour-cart/` redirect (302) as designed; direct `/hotel-checkout/` with no cart
  returns **200** with the "invalid data" state.
- Hotel **181** with reversed or same-day dates renders "no rooms available" for that date range with no PHP
  warnings; the earlier valid dates still work.

**Resolved after this observation:** **QA-02** and **QA-03** were resolved by the demo fixtures in §12.4a:
`/faqs/` now renders the FAQ page and templates/options are assigned for login and contact.

### 12.2 Hotel booking flow

**Pass:**

- Added room **182** (500/night) and room **183** (800/night); the cart showed the correct room row and dates.
- Changed the hidden `price[182]` field to `1` and submitted; the server recalculated the cart total to
  **500.00**, so the client price was ignored.
- Changed the cart quantity from 1 to 2; the AJAX update returned `total_price=1000` and the page showed
  **1,000.00** after the update/reload. The room summary also showed 2 rooms after reload.
- A zero-room update returned JSON `success:0` ("validation error") instead of creating a zero-total cart.
- Checkout rendered the customer fields, offline payment choices, `_wpnonce`, `ct_hp` honeypot and the server
  summary. jQuery validation rejects empty first name, last name, e-mail, phone and payment method.
- An admin-ajax submit with a valid cart/session but an invalid nonce returned `success:0`, `order_id:0`; no
  order was inserted (DB still 4 orders).
- Confirmation page **187** with booking **2181** / PIN **1531** rendered the order details. A wrong PIN and a
  missing PIN did not expose order data.

**New defect (fixed 2026-11-07):**

- **QA-01:** `templates/hotel/checkout.php:231` read `$ct_options['hotel_terms_page']` without a guard. With
  the current options, the populated checkout emitted
  `Warning: Undefined array key "hotel_terms_page"` and the Terms and Conditions link pointed at the default
  permalink fallback. Fixed with `isset()` + `absint()`, an escaped configured-link path, and a plain translated
  fallback when no page is configured; lint and populated-checkout HTTP re-check pass with no warning.

**Follow-up:** actual hotel order creation, booking-row persistence and post-submit success response were
verified with disposable order **43** on 2026-11-10 (§12.8). Confirmation e-mail delivery was not exercised.

### 12.3 Tour booking flow

**Pass:**

- Tour **184** accepted a date and then 2 adults; the server returned `total_price=600` and the cart summary
  showed **600.00**.
- Zero adults and negative adults returned JSON `success:0`; the cart was restored to 2 adults and 600.00.
- Checkout rendered the same customer/payment/honeypot/nonce fields and server summary; empty required fields
  are rejected by jQuery validation.
- Invalid-nonce admin-ajax submit returned `success:0`, `order_id:0`; no order was inserted.
- Confirmation page **190** with booking **50411** / PIN **4898** rendered the order; a wrong PIN did not expose
  order data.

**New defect (fixed 2026-11-07):**

- **QA-01b:** `templates/tour/checkout.php:235` read `$ct_options['tour_terms_page']` without a guard. The
  populated checkout emitted `Warning: Undefined array key "tour_terms_page"` and the Terms link used the
  fallback permalink. Fixed with the same guard/fallback pattern; lint and populated-checkout HTTP re-check pass
  with no warning.

**Follow-up:** actual tour order creation, booking-row insert and success response were verified with disposable
order **44** on 2026-11-10 (§12.8). Confirmation e-mail delivery was not exercised.

### 12.4 Forms, reviews, wishlist and currency

- Legacy `assets/contact.php` and `assets/newsletter.php`: GET returns **405**; missing nonce returns the nonce
  error; a valid nonce with an invalid e-mail returns the e-mail error; a filled honeypot returns the
  submission error. No mail was sent.
- Legacy `assets/review_{hotel,tour,restaurant,transfer}.php`: GET returns **405**; a POST without a nonce is
  rejected for all four.
- Review AJAX: `get_more_reviews` without a nonce returns **403** `-1`; `submit_review` and `add_to_wishlist`
  without a nonce return JSON `success:0`.
- Currency: `?selected_currency=eur` is accepted and sets the enabled `selected_currency` cookie; an invalid
  `zzz` value falls back to `usd`. With `wp_ct_currencies` empty, the price remains **500.00** (1:1) and no
  symbol is shown; it does not become `0.00`.
- **QA-04 (low, observed 2026-11-07; fixed 2026-11-18 - §12.27):** the currency request emitted **four identical
  `Set-Cookie: selected_currency=...` headers** in one response when the selected currency had no symbol row.
  Root cause was the empty currency table plus the repeated `empty($_SESSION['currency_symbol'])` initialization;
  it was not a price-integrity failure. A request-scope guard now sends the header once.
- Session cookie observed: `PHPSESSID`, path `/wordpress/`, `HttpOnly`, `SameSite=Lax`. `Secure` is absent on
  local HTTP as expected; HTTPS was not available to test.
- Checkout console: no theme JavaScript errors; the only warnings were the known Google Maps `NoApiKeys` and
  missing `loading=async` warnings.
- **Not exercised at that time:** wishlist add/remove round-trip and newsletter/review rate-limit exhaustion;
  the wishlist round-trip was verified later in §12.4b.

### 12.4a Demo content fixtures and follow-up checks (2026-11-07)

**Fixtures added** (pre-change DB dump:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_content_backup_20261107\wordpress_before_demo_content.sql`,
1,035,677 bytes):

- Page **176** assigned `templates/template-login.php`, title `تسجيل الدخول`; `citytours[login_page]=176`.
- Page **178** assigned `contact.php`, title `اتصل بنا`.
- New page **218** `/terms-and-conditions/` (`الشروط والأحكام`); `citytours[hotel_terms_page]` and
  `citytours[tour_terms_page]` both set to `218`.
- New page **219** `/faqs/` (`الأسئلة الشائعة`) with `templates/template-faq.php`.
- New `faq_cat` terms **39** `الحجوزات` / `bookings`, **40** `الدفع` / `payments`, **41** `الحساب` / `account`;
  six published `faq` posts **220–225** (two per category).
- No code, `users_can_register`, payment, currency or WooCommerce setting changed.

**Results:**

- `/login/` **200**; the standard `loginform` (`log`/`pwd`), lost-password link and signup link render. Invalid
  credentials return `/login/?login=failed&user=...` with the Arabic error and no page warnings.
- `/login/?action=register` **200**; `registerform`, `ct_register_nonce` and a captcha image render. At fixture time
  the site still had `users_can_register=0`; a dummy submit redirects to `/login/?registration=disabled` and creates
  no user (QA-07). The owner-approved follow-up in §12.4b later tested successful registration and captcha.
- `/contact-us/` **200**; `#contactform` renders `ct_contact_nonce`, the offscreen `ct_hp` honeypot, required
  fields and captcha. A dummy POST with a wrong captcha rendered `كود التحقق غير صحيح`; no mail was sent and no
  PHP warnings occurred. The console showed duplicate Google Maps API loading (QA-06) plus the known
  `NoApiKeys`/`loading=async` warnings; this was fixed on 2026-11-09 (section 12.7).
- `/faqs/` **200**; 3 category headings, 6 FAQ panels and `#cat_nav` links render. The accordion expands
  (`panel-collapse collapse in`) and category anchors scroll to the target section. `/faq/` now redirects through
  `/faqs` to `/faqs/` **200**, with no redirect loop.
- `/wishlist/` **200**; `templates/wishlist.php` renders the `مفضلاتك` heading and the login-required message.
  Hotel **181** shows the logged-out wishlist prompt and its login link resolves to `/login/`. Add/remove
  round-trip still needs an authenticated user.
- `/terms-and-conditions/` **200**; content renders. Populated hotel checkout
  (`uid=1812026-11-082026-11-09`) and tour checkout (`uid=18411/07/2026`) each link to
  `/terms-and-conditions/`, keep their nonce/honeypot, and render 0 PHP warnings.
- DB after fixtures: posts **149**, terms **41**, users **7**, options **490**; theme orders still **4**,
  hotel/tour bookings **2/2**, vacancies **2**, reviews **0**, currencies **0**; rewrite rules **353**;
  theme/plugin signatures unchanged. No user or order was created.

**New findings for owner review:**

- **QA-06 (low, found 2026-11-07; resolved 2026-11-09):** the contact page included the Google Maps JavaScript
  API twice (one direct no-key URL plus the keyed copy), producing a browser console error. There was no PHP
  error. The approved fix is recorded in section 12.7.
- **QA-07 (found 2026-11-07; resolved in §12.4c):** `users_can_register=0` while the header/template still
  exposed signup and the direct registration form rendered. Submission silently returned
  `/login/?registration=disabled`. Registration was enabled and the signup UI was guarded on 2026-11-08.

### 12.4b Registration and authenticated wishlist follow-up (2026-11-08)

**Approval:** owner approved temporarily enabling registration and creating one disposable test user. Targeted
pre-change backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_registration_backup_20261108\wp_options_users_usermeta.sql`
(561,789 bytes; `wp_options` + `wp_users` + `wp_usermeta`). Evidence:
`ct_qa_registration_final_20261108.log`.

**Results:**

- Both registration and wishlist submit use the normal WordPress core/theme flow; no code was changed.
- Valid registration: `/login/?action=register` with the correct session captcha created subscriber **8**
  `qa_captcha_test` / `qa-captcha@example.test`; redirected to `/login/?checkemail=registered` with the Arabic
  check-email message. No PHP warnings.
- Wrong captcha: returned to `/login/?action=register` with `ERROR: CAPTCHA is incorrect.`, retained the form
  values and created no user. No PHP warnings.
- Authenticated hotel wishlist: add **181** -> user meta `wishlist=['181']`; `/wishlist/` rendered the hotel;
  remove -> `[]`; reload showed `قائمة مفضلاتك فارغه`.
- Authenticated tour wishlist: add **184** -> `['184']`; remove -> `[]`. No page warnings or AJAX nonce alert;
  the page exposed `ct_ajax_nonce`.
- **QA-08 (found 2026-11-08; resolved in §12.4c):** the registration form posts `pwd`, but core
  `register_new_user()` accepts only login/email and generates its own password. Login with the chosen password
  failed immediately after registration; `wp_set_password()` was used only to continue QA. The field was wired
  into user creation later the same day.
- Cleanup after that follow-up: test user deleted (`wp_delete_user`), user meta **0**, `users_can_register=0`,
  QA rate-limit transients removed. Final at that time: users **7**, posts **149**, terms **41**, options **488**,
  orders **4**, hotel/tour bookings **2/2**, vacancies **2**, reviews **0**, currencies **0**, rewrite rules
  **353**. Browser returned to logged-out state. All seven public routes returned **200** after cleanup; a final
  dummy registration still returned `/login/?registration=disabled` and created no user. QA-07 and QA-08 were
  addressed in §12.4c.

### 12.4c Registration enablement + password wiring + privacy fixture (2026-11-08)

**Approval:** owner directed enabling registration, wiring the password field, and adding required
content/options/pages for the test environment.

**Backups/evidence:** pre-change files/options in
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_reg_impl_backup_20261108`; modified-file snapshot in
`ct_reg_impl_modified_20261108`; evidence `ct_qa_registration_enable_pwd_20261108.log`.

**Code changes:**

- `functions.php`: `custom_captcha_check()` additionally validates a minimum 8-character `pwd`; the new
  `ct_apply_registration_password()` (`user_register`, priority 5) verifies `ct_register_nonce` and applies
  `pwd` with `wp_set_password()`.
- `header.php`: signup link guarded by `get_option('users_can_register')`.
- `templates/template-login.php`: registration branch guarded; password field is required with
  `minlength=8`, `autocomplete=new-password`, `id=password1`; username/email required; terms/privacy links
  added; success redirect is `?registration=success`; login page shows success/disabled notices.

**Content/options:** `users_can_register=1`; `default_role=subscriber`; page **3** published as
`سياسة الخصوصية` with Arabic demo content; `wp_page_for_privacy_policy=3`; existing terms page **218** remains
linked from both theme options.

**Verification:**

- Short password with correct captcha: `ERROR: Please choose a password of at least 8 characters.`; no user.
- Valid registration `qa_pwd_wire`: subscriber **9**, redirect `/login/?registration=success`, success alert;
  `wp_check_password()` accepted the chosen password and rejected a wrong one; browser login reached the home
  page. Test user deleted; users back to **7**.
- Wrong captcha with a valid password: `ERROR: CAPTCHA is incorrect.`; no user.
- Temporarily setting `users_can_register=0` hid the header signup link and replaced the registration form with
  the login form plus `Registration is currently disabled.`; option restored to **1**.
- `/`, `/login/`, `/login/?action=register`, `/privacy-policy/` and `/terms-and-conditions/` all **200** with
  0 PHP warnings; privacy page has Arabic content and no tutorial markers; registration links to terms **218**
  and the privacy page.
- Full in-scope theme lint **172/0** on PHP 8.3.14 and 8.4.0.

**Final state:** users **7**, posts **150** (page-3 revision), terms **41**, options **490**; theme orders
**4**, hotel/tour bookings **2/2**, vacancies **2**, currencies **0**; QA rate-limit transients removed. No
test user or order remains. **QA-07 and QA-08 are resolved.**

### 12.5 wp-admin smoke

- A real login for user 1 was achieved with a generated temporary session cookie.
- Rendered successfully: dashboard/menu, Theme Options, hotel and tour order lists, vacancies, reviews,
  currencies, install demos, sidebars and room types. Order edit screens **1-4** and add screens for
  orders/reviews/currencies/vacancies rendered with forms and nonces. No save, delete or bulk action was run.
- **QA-05 (vendor/config):** Theme Options emitted **133 PHP warnings**, mostly from Redux
  `field_text.php`, and ended in a fatal. This is outside the theme-owned code scope but is a real local admin
  finding; **fixed locally on 2026-11-08** (see follow-up below).
- **QA-05 follow-up (2026-11-08):** 15 Redux field constructors were restored to the order used by the Redux
  caller, and the empty-currency checkbox value warning was normalised. Authenticated GET of Theme Options
  returned **200**, complete HTML, **0** Fatal/Warning/Notice/Deprecated/Uncaught/`Array to string` markers and
  **0** new `php_error.log` lines; PHP 8.3/8.4 lint **15/15** each. Backup
  `ct_redux_constructor_fix_20261108`; evidence `ct_theme_options_redux_fix_20261108.log`. Vendor upgrade remains
  out of scope.
- The three temporary QA session tokens were removed after the 2026-11-08 follow-up; only the owner's existing
  Chrome browser session remains.

### 12.6 Remaining QA / deployment items

- Order creation and non-destructive admin list/filter/edit/no-op-save/bulk-status actions were verified with
  disposable data on 2026-11-10 (§12.8). Confirmation e-mail delivery, destructive admin delete/bulk-delete
  actions and production order data still need explicit approval and a separate pass.
- Registration/captcha success, password wiring, signup-disable guard and the privacy-policy fixture are verified
  in §12.4c; **QA-07/QA-08 are resolved**.
- Wishlist hotel/tour add/remove is verified in §12.4b; the logged-out prompt and template selection are also
  verified.
- Contact map duplicate Google Maps API loading and the related console errors were fixed in section 12.7
  (2026-11-09); map loading was approved and verified.
- **QA-09 (resolved 2026-11-10):** admin edit save data loss was fixed and re-verified with disposable hotel and
  tour orders plus the insert path; see §12.8.
- Real PHP 8.4 HTTP (now exercised through PHP 8.4.0's built-in server, §12.25), cross-browser/viewport
  checks, accessibility, P0-9 CSS real-browser sign-off, PayPal sandbox and production rollout remain open.
- **Result:** manual pass is **PARTIAL / HOLD**. QA-01/QA-01b were fixed and verified in the follow-up
  (2026-11-07; evidence `ct_qa01_final_20261107.log`); QA-02/QA-03 were resolved by demo fixtures
  (`ct_qa_demo_final_20261107.log`); registration/captcha and wishlist round-trip were verified in §12.4b;
  registration enablement/password wiring and the privacy fixture were verified in §12.4c
  (`ct_qa_registration_enable_pwd_20261108.log`); **QA-04 was fixed on 2026-11-18 (§12.27); QA-06 and QA-09 are
  resolved** (sections 12.7 and 12.8); QA-05's local fatal and warnings were fixed on 2026-11-08
  (`ct_theme_options_redux_fix_20261108.log`), with the Redux vendor upgrade still out of scope.

### 12.7 Google Maps console fix (2026-11-09)

**Approval:** owner said "start the fix" after the QA-06 proposal.

**Backups/evidence:** pre-change files and empty-key option in
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_maps_fix_20261109`; post-change snapshot
`ct_maps_fix_modified_20261109`; docs snapshot `ct_maps_fix_docs_backup_20261109`; evidence
`ct_maps_fix_20261109.log`.

**Change:** one Maps API loader in `inc/functions/template-functions.php` now uses `loading=async`,
`callback=ctGoogleMapsCallback`, `libraries=marker` and the Redux `map_api_key`. The five hardcoded API tags
were removed; `renderMap()` calls wait on `ctWithGoogleMaps()`; the info-box/map scripts load after the API
callback; `single-hotel.php` queues `initMap()` and uses `addEventListener('gmp-click', ...)`. The empty
`map_api_key` was populated with the key previously hardcoded in the templates and the stale
`citytours-transients` cache was deleted. No other option or data changed.

**Verification:** PHP 8.3.14/8.4.0 lint **8/8** each. `/`, `/hotel/`, `/tour/`, both demo singles,
`/contact-us/`, `/login/`, `/faqs/`, `/wishlist/` and `/cart/` returned **200**; `/checkout/` redirected to
`/cart/`. Every page had exactly one Maps API script tag, no old `callback=initMap` tag and no PHP warning
markers. Chromium sweep: **0 JS exceptions** (the duplicate-load, `initMap`, `OverlayView`,
`AdvancedMarkerElement` and `NoApiKeys` errors are gone); no local asset failures; maps render at 450px when
opened. `php_error.log` was unchanged by the browser sweep; two later read-only diagnostic `wpdb` lines are
documented in `verification.md` section 17. The only remaining console message is Google's `google.maps.Marker`
deprecation warning from the vendor `js/map.min.js`; it is non-fatal and is recorded rather than edited.

**Status:** **QA-06 is resolved** and the Maps key is configured. Production rollout, the vendor
Marker/Map-ID migration and the production key's HTTP-referrer/billing check remain open.

### 12.8 Booking creation and admin order QA (2026-11-10)

**Approval:** owner approved disposable booking-order creation/cleanup and non-destructive admin actions; existing
orders 1-4, WooCommerce fixtures and settings were to remain unchanged.

**Backups/evidence:** `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_bookings_20261110_010815` (before-table
dump, counts/max IDs, created-row snapshot, handler output, admin HTML/headers and form-field parser).

**Creation:**

- Hotel order via `ct_hotel_submit_booking()`: hotel **181**, room **182**, **2027-01-10 -> 2027-01-12**,
  1 room / 2 adults, `bank_transfer`. Order **43**, booking **7932814**, PIN **232033**, total **1000.00**;
  `wp_ct_hotel_bookings` row **3**; `status=new`, `deposit_paid=1`, `mail_sent=0`.
- Tour order via `ct_tour_submit_booking()`: tour **184**, **2027-01-10**, 2 adults, `bank_transfer`. Order
  **44**, booking **26240743**, PIN **670406**, total **600.00**; `wp_ct_tour_bookings` row **3**;
  `status=new`, `deposit_paid=1`, `mail_sent=0`.
- Payment is disabled, so no gateway was called. A `pre_wp_mail` probe saw no mail attempt; the thank-you page
  was not opened, so the confirmation-mail trigger was not exercised.

**Admin checks (test rows only):**

- Hotel list **200** with orders 43/3/1; tour list **200** with orders 44/4/2. Unauthenticated list/edit requests
  returned **302** to `wp-login.php?...&reauth=1`.
- Hotel filters: `post_id=181` -> 43/3/1; `date_from=2027-01-10` -> 43; `date_to=2027-01-12` -> 43;
  `booking_no=7932814` -> 43; `status=new` -> 43/3/1; `status=confirmed` -> 0; id-ascending -> 1/3/43. Tour:
  `post_id=184` -> 44/4/2; `date=2027-01-10` -> 44; `booking_no=26240743` -> 44; `status=new` -> 44/4/2;
  `status=confirmed` -> 0; id-ascending -> 2/4/44. Date filters are exact equality, not ranges.
- Both edit forms rendered. No-op saves returned `updated=true` / `Order saved`; order/booking IDs stayed 43/3
  and 44/3.
  Bulk **Mark as Confirmed** then **Mark as New** moved only 43 and 44 (`new -> confirmed -> new`,
  `items=1`). Existing orders 1-4 stayed `new` with unchanged timestamps; no delete or bulk-delete was run.

**Finding - QA-09 (2026-11-10; admin save data loss):** the admin save rebuild lost persisted fields not present
in the form: `location`/`location_desc` on both order types, `wp_ct_tour_bookings.details` (set to NULL; `st_id`
also had no form input and would reset), and hotel `room_price`/`tax` (reset to 0.00). The hotel and tour
disposable orders demonstrated the `location` and tour-`details` losses. The owner approved a follow-up fix.

**Fix - QA-09 (2026-11-10, resolved):** `inc/admin/hotel/orders-admin-panel.php` and
`inc/admin/tour/orders-admin-panel.php` now load the existing order before saving and reuse its persisted value
for any default field absent from the form. The hotel child-row rebuild carries `room_price`/`tax` from the
existing row matched by `room_booking_id`; the tour rebuild carries `st_id` and non-NULL `details` from the row
matched by `tour_booking_id`. New rows keep the original defaults. Disposable orders **45** (hotel:
`location=QA09 Hotel Pickup`, `location_desc=QA09 Hotel Terminal`, `room_price=850.00`, `tax=100.00`) and **46**
(tour: `location=QA09 Tour Pickup`, `location_desc=QA09 Tour Terminal`, `st_id=1`, non-empty `details`) were
saved through the real edit forms with every browser-submitted field; the preserved values and row IDs were
unchanged and orders 1-4/bookings 1-2 stayed untouched. Insert-path orders **47**/hotel booking **5** and **48**/tour booking
**5** were also created correctly (`room_price=0.00`/`tax=0.00`, `st_id=0`/`details=NULL`). All test rows were
deleted. Both files lint clean on PHP 8.3.14/8.4.0; `php_error.log` stayed at its prior last-write time; the
temporary admin session tokens and cookie material were removed. Backup `ct_qa09_fix_20261110`; evidence
`verification.md §18` / `changelog.md` QA-09.

**Cleanup:** deleted only order 43/44 and the matching hotel/tour/add-service rows. Final counts: orders **4**,
hotel bookings **2**, tour bookings **2**, add-service **0**; users **7**, posts **150**, terms **41**, products
**5**, reviews **0**, currencies **0**. Setting spot-checks stayed unchanged (`woocommerce_currency=USD`,
`woocommerce_calc_taxes=no`, `users_can_register=1`, `default_role=subscriber`,
`wp_page_for_privacy_policy=3`). QA rate-limit transients were removed; `php_error.log` was unchanged (last write
2026-11-09 06:42:53).

**Status:** booking creation, non-destructive admin QA and the QA-09 admin-save fix **VERIFIED / CLEANED UP**;
**QA-09 resolved**. Destructive admin actions, confirmation e-mail delivery, PayPal sandbox and production
rollout remain gated.

### 12.9 Live-copy audit - agazatmasr (2026-11-10)

**Scope:** test environment only; DB `agazatmasr`, prefix `wpstg0_`. Full backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_agazat_qa_20261110\agazatmasr_before.sql`. No theme code change.

**Test user:** **11317** / `qa_admin_agazat`, administrator, `qa-admin@example.test`; dashboard **200**.

**Existing orders reviewed read-only:** hotel **1401/1396/1395/1394/1393**; tour **1402/1400/1399/1398/1397**.
Detail/list pages **200**, no fatals, DB values matched. Data-shape notes: order **1401** has `total_adults=2`
but hotel booking **1059** has `adults=0`; sampled hotel rows keep `room_price=0.00`/`tax=0.00`; sampled tour rows
keep `st_id=0`.

**New content:** hotel **33535**, room **33536**, vacancy **25796** (2026-11-11 -> 2026-12-31, 5 rooms,
1000/room), tour **33537**; front-end/admin screens **200**; one/two-night quote **1000/2000**.

**New test orders (left for review):** hotel **1403** / booking **1060** / booking_no **5943041402**, total
**1000.00**; tour **1404** / booking **468** / booking_no **3418951403**, total **3200.00**. Both `status=new`,
`deposit_paid=1`, `mail_sent=0`, `bank_transfer`; no gateway, no thank-you page opened. Admin list/detail **200**.
Cleanup pending approval.

**Performance:** warm pages **0.74-1.44 s**; cold outliers: dashboard **9.18 s**, new-hotel form **8.83 s**,
first cart request **45.9 s**, hotel booking AJAX **5.70 s** (tour **0.85 s**). Re-measure before treating outliers
as reproducible.

**Open issues:** cron `invalid_schedule`; empty currency table (test data, price stays 1:1); no custom 404;
Twitter credential rotation; Maps key restrictions/billing; old-MySQL compatibility; real PHP 8.4 HTTP via
Apache/mod_php (validated through `cli-server`, §12.25); cross-browser/accessibility; P0-9 CSS sign-off; vendor
Maps Marker deprecation. QA-04, the empty-`_hotel_loc` warnings and the old `dbDelta` duplicate-key log lines
were closed on 2026-11-18 (§12.27).

**Status:** audit complete; test data **33535/33536/33537**, orders **1403/1404** and user **11317** remain in the
test environment by owner instruction. No production rollout.

**Performance deep-dive (2026-11-10, later run):** cold runs used a temporary localhost-only OPcache-reset file
(deleted afterwards); a temporary mu-plugin probe measured hook/callback/HTTP timings (deleted afterwards).
`.htaccess` was restored, `performance_schema.events_statements_history_long` was reverted to `NO`, and no
cachegrind files were left. Cold/warm: home **5.70/1.09 s** (first cold **44.95 s**, one-off); dashboard
**13.77/0.49-0.76 s**; new hotel form **6.60/1.72-2.15 s**; order detail 1403 **4.43/0.55-0.98 s**; cart
**5.28/~1.0 s** (first-ever **45.9 s**, one-off); hotel booking AJAX **5.31/0.32 s** (handler only **64/22 ms**);
hotel detail **4.94/0.23-0.32 s**; tour detail **4.95/0.19-0.21 s**. The earlier 9.7/5.5/2.15 s "warm" home values
were per-worker/OPcache/transient warm-up, not steady state. Elementor dominated the front end (`Plugin::init`
317 ms warm / ~0.9-1.0 s cold; `register_scripts` 119.6 ms; DesignSystemSync 75.9 ms / 24 queries;
`apply_builder_in_content` 212.9 ms / 143 queries; total ~0.73 s and 186/250 queries). WPBakery
`Vc_Manager::init` was 98 ms warm / ~0.1-0.2 s cold. SQL was not the cause: home top statement 6.7 ms; order
detail top 17.7 ms (`usermeta`, 18k rows), 16.1 ms (`postmeta`, 17.5k rows), 8.6 ms (`users`), 7.5 ms
(attachments). No external HTTP was recorded. OPcache is 128 MB / 10,000 files / 8 MB interned, JIT off, no file
cache; PHP runs via mod_fcgid, so per-worker OPcache plus Windows file-cache/Defender explains the cold spread.
Autoload is 1,247 entries / ~572 KB (largest Yoast redirects 118 KB, `citytours` 36.5 KB, Rank Math prompts
36.4 KB, `revslider-addons` 33.7 KB, `wphb_scripts_collection` 27 KB).

**Fix - admin media enqueue (2026-11-10, verified):** `inc/shortcode/featured_districts.php`
`enqueue_media_uploader_district_image()` now returns unless `get_current_screen()->taxonomy === 'district'`.
Dashboard HTML no longer contains `district-meta-box`; district list/term-edit screens still load it and the
media uploader. PHP 8.3.14 lint clean. After the fix, cold dashboard was **4.68/4.49 s** (no probe; previously
13.77 s with the probe and a 1.5 s media callback) and warm **0.32/0.49 s**. Other plugins still enqueue
`media-editor`/`media-views` on the dashboard. No schema/role/DB changes; test content remains.

**Residual:** the `wpstg0_ct_tour_schedule_meta` log query used `tour_id`, but the table has `schedule_id`; on
2026-11-18 the caller was located in the temporary diagnostic script
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_inspect_content.php` (not theme/plugin code) and its query was
corrected to join `ct_tour_schedules` on `schedule_id` (§12.27). The `class-wp-query.php` "Undefined array key 0"
warnings were pre-existing and were fixed on 2026-11-17 (§12.25); the 08-Nov Redux fatal was pre-existing too.

**Query-count reduction (2026-11-11, verified):** a temporary mu-plugin query logger ran only with the secret
audit parameter and was removed afterwards. No page/object-cache layer was added or tested.
`performance_schema.events_statements_history_long` stayed `NO`, `.htaccess` matched its backup, and
`wp-content/mu-plugins` is empty. Test orders **1403/1404**, content **33535/33536/33537** and user **11317**
are unchanged.

| Target | Before | After |
|---|---:|---:|
| Home | 252 | 156 |
| Hotel order 1403 | 111 | 101 |
| Tour order 1404 | not measured | 101 |
| Tour detail 33537 | 137 | 110 |
| Hotel detail 33535 | - | 118 |
| Dashboard | - | 117 |
| New hotel form | - | 122 |

Main causes fixed: one hotel-price query per date (18 on home) became one range query per hotel; hotel/tour/blog
thumbnails, district/tour-type images, tour terms and review counts now preload in batches; an unused
`get_tax_meta()` call was removed from the home search form and the tour detail type selector (28 + 27 option
queries); duplicate currency loading now uses a request-scoped static cache. Admin hotel/tour order selectors
no longer load all postmeta/usermeta, and render raw titles to avoid a WPBakery title-filter N+1. PHP **8.3.14**
and **8.4.0** lint are clean; the 24-case price comparison is identical on both versions; order **1403** still
selects hotel **33535**/room **33536** and order **1404** still selects tour **33537**. Remaining home queries
are proportional to the 6 displayed hotels/tours; Elementor/WPBakery/Redux overhead is still the largest
plugin-side cost and is outside this theme fix.

### 12.10 Bundled ReduxCore acceptance - RDX-1 (2026-11-11)

**Scope:** owner-approved compatibility pass on `inc/lib/redux-framework/ReduxCore/**` (plan 7b). `config.php`,
option keys, capabilities, schema, templates and assets were not changed. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx1_backup_20261111`.

| Check | Result |
|---|---|
| `php -l` 104 ReduxCore files on PHP 8.3.14 | **0 failures** |
| `php -l` 104 ReduxCore files on PHP 8.4.0 | **0 failures** |
| Theme Options GET (`?page=theme_options`, authenticated) | **HTTP 200**, 1,001,153 bytes, 148 field containers, 26 sections, 258 inputs |
| Theme Options HTML error markers | **0** Fatal/Uncaught/Warning/Deprecated |
| Log delta: implicit-nullable / dynamic-property / array-to-string | **0 / 0 / 0** |
| Remaining log delta | WordPress core textdomain + `WP_Scripts::add|localize` notices (5 mention `redux-field-*-js` handles; script-order notices, not Redux errors) |
| Home / hotel 33535 / tour 33537 | **200 / 200 / 200**; no new Redux lines |
| DB/schema/options | no save, no write, test fixtures and orders unchanged |

**Residual:** Redux **3.5.7.10** still emits WordPress `WP_Scripts::add|localize` notices for some field handles
(registered after `select2-js`), and `config.php` still loads ~50 sections on admin requests and
calls `__()` before `init`. Those were RDX-2/RDX-4, not RDX-1; RDX-2 is now done (12.13) and the admin-side
`get_pages()`/currency scoping is RDX-4 phase 6 (12.22). The `_load_textdomain_just_in_time` notice is
pre-existing. No Redux deprecation, dynamic-property or array-to-string entry remains.

**Rollback:** restore `ReduxCore` from the backup directory. No DB rollback needed.
**Status:** applied / review pending (2026-11-11).

### 12.11 Bundled ct-booking installer bundle - CB-5 (2026-11-11)

**Scope:** `inc/plugins/ct-booking.zip` + TGM `version` only. Active plugin, DB, options and schema untouched.
Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb5_backup_20261111`.

| Check | Result |
|---|---|
| Zip rebuilt from live 1.2.1 plugin | 10,251 bytes, SHA-256 `3FD4AF0B...AF10928` |
| Extracted zip vs live plugin (7 files) | **0** hash differences, **0** missing |
| Zip entry names | 0 backslashes; single `ct-booking/` top-level folder |
| Plugin header in zip | `Version: 1.2.1`, `Requires PHP: 8.3`, `Text Domain: ct-booking` |
| TGM requirement | `version => '1.2.1'` (`template-functions.php:1370`) |
| Lint 8.3.14 / 8.4.0 | `template-functions.php`, `ct-booking.php`, `uninstall.php` clean |
| Live plugin before/after | 7/7 hashes identical; `active_plugins` unchanged |
| Home page | **200** (183,035 bytes) |

**Residual:** the zip is a deployment artifact only; it is not loaded at runtime. WordPress's `Requires PHP`
guard on PHP < 8.3 and a real delete/reinstall exercise remain unexecuted (destructive/approval-gated).

**Rollback:** restore `ct-booking.zip.bak` and the TGM version line from `template-functions.php.bak`.
**Status:** applied / review pending (2026-11-11).

### 12.12 Theme Options acceptance - RDX-3 (2026-11-11)

**Scope:** owner-approved compatibility pass on `inc/lib/redux-framework/ReduxCore/**` (plan 7b). `config.php`,
option keys, capabilities, schema, templates and test fixtures were not changed. Test copy: WordPress 7.1.4,
MySQL 9.1.0, DB `agazatmasr`, QA admin **11317**. Backup/tooling:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx3_20261111`.

| Check | Result |
|---|---|
| Theme Options GET (PHP 8.3, authenticated) | **HTTP 200**, 1,001,153 bytes, 148 fields, 26 sections, 258 named inputs, 0 error markers |
| No-op AJAX save (real form payload) | **success**; only **21** non-rendered keys removed (20 Woo settings while Woo inactive + orphan `custom_css[citytours`), 0 value changes |
| Save with changed value (`hotel_posts` 12 -> 13) | Response and DB both **13**; restored afterwards |
| Reset All (`citytours[defaults]=Reset All`) | `{"status":"success","action":"reload"}`; 148 default keys; `copyright` = `Citytours 2015` |
| Export (`redux_download_options-citytours`) | **200**, 39,286 bytes, 159 keys, `redux-backup='1'`, **0** value differences vs stored 158 keys |
| Import (original export) | **success**, 161 keys; **all 158 original values restored exactly**; extras only `redux-backup`, `redux-section=''`, `import_link=''` |
| PHP 8.4 CLI save/defaults/import | Same handler and payloads; success; import hash identical to the 8.3 HTTP result |
| PHP 8.4 log delta after fix | **0** dynamic-property, implicit-nullable, array-to-string, Redux warning/notice/deprecation/uncaught; only pre-existing `_load_textdomain_just_in_time` |
| PHP 8.3/8.4 lint of changed files | **0 failures** (20 validation classes + `framework.php`) |
| Exact option restore | `citytours` 36,558 bytes, SHA-256 `037871F3...6118D`, 158 keys; `citytours-transients` 63 bytes, `D0BC7B0B...A69AA6` |
| Post-test smoke | Theme Options/home/hotel **33535**/tour **33537** **200**; `ct_order` 1403 (hotel 33535) and 1404 (tour 33537) unchanged |

**Fixed during acceptance:** 20 `Redux_Validation_*` classes now declare `$parent/$field/$value/$current/$error/
$warning`; `ReduxFramework` now declares `$no_output`, `$no_panel_section` and `$wp_data`. No behaviour, option
key, constructor order or template change.

**Residual:** a normal save still drops option keys that the current page does not render (upstream Redux
behaviour; 20 Woo settings + the orphan `custom_css` key here). Import leaves the three Redux marker keys. PHP
8.4 was exercised through the same AJAX handler via CLI, not Apache HTTP, because switching Apache/PHP needs
approval and a service restart.

**Rollback:** restore the 20 validation files from `ct_rdx3_20261111/validation_backup/` and remove the three
added `framework.php` declarations; no DB rollback needed (the option row was restored byte-for-byte).
**Status:** applied / review pending (2026-11-11).

### 12.13 Request-scope Redux loading - RDX-2 (2026-11-12)

**Scope:** `functions.php` only. `config.php`, `ReduxCore/**`, option keys, CPTs, capabilities, schema and
templates untouched. Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx2_20261112`.

| Check | Result |
|---|---|
| Normal front-end load path | Redux class not loaded; `$GLOBALS['ct_options']` set from `get_option('citytours')` (158 keys) |
| Admin / `admin-ajax.php` / Customizer preview | Redux still loaded (`redux_class=yes`, 160 keys with Redux markers) |
| `enable-custom-styles=1` front-end | Redux loaded; `WebFontConfig` (`Montserrat:400`) and `ct_style_main-inline-css` present |
| Query A/B (5 runs) | Home **156 -> 151**, hotel **118 -> 114**, tour **110 -> 106** |
| Removed per-request queries | 5 `_redux_activation_redirect` reads/writes + `get_pages()` + `ct_get_all_available_currencies()`; 2-3 individual page reads offset part of the win |
| Home / hotel 33535 / tour 33537 | **200 / 200 / 200**; 183,035 / 98,685 / 102,765 bytes; 0 Redux/error markers |
| Custom login / REST types | **200** / 66,887 bytes; **200** / 8,685 bytes |
| Theme Options GET | **200**, 148 fields, 26 sections, 258 inputs, 0 error markers; Redux loaded |
| Admin query counts | dashboard **116**, hotel order 1403 **101**, Theme Options **93**, new hotel **122** (same as baseline) |
| `php -l` 8.3.14 / 8.4.0 | `functions.php` clean; `config.php` hash unchanged at RDX-2 time (later changed by RDX-4 phase 1) |
| Exact option restore | `citytours` 36,558 bytes, SHA-256 `037871F3...6118D`, 158 keys; transients `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403 (hotel 33535), 1404 (tour 33537) and posts 33535/33536/33537 unchanged |
| Temporary audit mu-plugin | removed; `mu-plugins` empty |

**Residual:** front-end still loads Redux when `enable-custom-styles` is on (required for the four gated
typography output fields); admin/admin-ajax still include `config.php` (section registration), but the
`get_pages()`/currency option queries were later scoped to the screens that render them in RDX-4 phase 6
(§12.22); the Customizer `$controls` dynamic-property deprecation was later fixed in TDX-1 (§12.21).

**Rollback:** restore `functions.php` from the backup directory; no DB rollback needed.
**Status:** applied / review pending (2026-11-12).

### 12.14 Config/theme alignment - RDX-4 read-only (2026-11-13)

**Scope:** read-only audit of `inc/lib/redux-framework/config.php` against literal `$ct_options` readers. No
config, template, plugin, option, schema or fixture change. Full report: `agent_docs/rdx4-config-alignment.md`.

| Check | Result |
|---|---|
| Runtime inventory | Pre-fix **27 / 148 / 136** (WooCommerce inactive) and **32 / 165 / 153** with a CLI-only stub; current after phases 1-6 is **27 / 151 / 139** and **32 / 173 / 161** |
| Cart section | No explicit `id`; Arabic title `سلة التسوق` sanitizes to `''`; all four Cart fields are not registered (fixed in phase 1) |
| `ct-booking` contract | all four keys (`disable_hotel`, `disable_tour`, `hotel_permalink`, `tour_permalink`) present |
| Missing reads | `visa_permalink`, `product_header_content`, `header_content`, `fix_ex_rate` (all four registered in phase 3); `cc_off_charge`/`vld_credit_card` dead but security-positive |
| No-op fields | **14** config-defined (13 current); owner decided in phase 5 to retain all of them, without deletion or hiding; the eight other social fields are dynamically used by `footer.php` |
| Defaults / orphans | `cs_pos` default `before` fixed to `right_space` in phase 4; `map_api_key` textdomain fixed in phase 5; `def_currency` default `usd` vs table code `1`; `custom_css[citytours` (871 B) unread, migrated to `custom_css` under CSS-1 (§12.24); `last_tab` UI state |
| Query overhead | phase 6 scoped `get_pages()` + `ct_get_all_available_currencies()` to Theme Options, `customize.php` and Customizer ajax; other admin requests save **1** net query (§12.22) |
| State | option 36,558 B / `037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6`; fixtures unchanged; pre-fix `config.php` hash; `functions.php` unchanged; phases 1-6 change only the `config.php` hash (see §12.15-§12.19, §12.22) |
| Approval | phases 1-6 applied the ID fixes, missing-read settings, `cs_pos` default, map textdomain and field-option query scoping; the orphan CSS was migrated under CSS-1 (§12.24), closing the last RDX-4 item |

**Rollback:** none for the read-only report; phase 1-6 rollbacks are recorded in §12.15-§12.19 and §12.22.
**Status:** report done; phases 1-6 applied / review pending (2026-11-16).

### 12.15 WooCommerce Cart section ID - RDX-4 phase 1 (2026-11-13)

**Scope:** `inc/lib/redux-framework/config.php` only; explicit `'id' => 'cart'` on the WooCommerce Cart
subsection. No option key, field ID, default or saved value change. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix1_20261113`.

| Check | Result |
|---|---|
| `php -l` 8.3.14 / 8.4.0 | clean / clean |
| WooCommerce-stub inventory | **32** sections / **169** fields / **157** option fields / **0** duplicates |
| Cart section | `cart`, title `سلة التسوق`, **4** fields |
| Cart fields | all four registered with `section_id=cart` |
| Base inventory (WooCommerce inactive) | **27** sections / **148** fields / **136** option fields, unchanged |
| Saved option | 36,558 B / `037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537 and user 11317 unchanged |
| HTTP | home **200** / 183,035 B; hotel 33535 **200** / 98,685 B; tour 33537 **200** / 102,765 B |
| Diff | one added line; `config.php` SHA-256 `1D0F8F25...9F0A3` |

**Residual:** WooCommerce is inactive, so registration was verified with the CLI-only stub; a live
WooCommerce admin page was not exercised.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** applied / review pending (2026-11-13).

### 12.16 Remaining WooCommerce section IDs - RDX-4 phase 2 (2026-11-13)

**Scope:** `inc/lib/redux-framework/config.php` only; explicit `'id'` values for `woocommerceintegration`,
`shop` and `singleproduct`, matching the previously title-derived IDs. No option key, field ID, default or
saved value change. Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix2_20261113`.

| Check | Result |
|---|---|
| `php -l` 8.3.14 / 8.4.0 | clean / clean |
| Diff | **3 insertions**, no other `config.php` line changed |
| WooCommerce-stub section tree | byte-identical before/after; SHA-256 `2D0FB519...16AEE` |
| Inventory | **32** sections / **169** fields / **157** option fields / **0** empty or duplicate IDs |
| Target sections | `woocommerceintegration` **1** field / `shop` **7** / `singleproduct` **9** / `cart` **4** |
| Base inventory (WooCommerce inactive) | **27** sections / **148** fields / **136** option fields, unchanged |
| Saved option | 36,558 B / `037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537 and user 11317 unchanged |
| HTTP | home **200** / 183,035 B; hotel 33535 **200** / 98,685 B; tour 33537 **200** / 102,765 B |
| New `config.php` | SHA-256 `A5C5DAAB...FF7E6D` |

**Residual:** WooCommerce is inactive, so registration was verified with the CLI-only stub; a live
WooCommerce admin page was not exercised.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** applied / review pending (2026-11-13).

### 12.17 Missing-read settings - RDX-4 phase 3 (2026-11-13)

**Scope:** `inc/lib/redux-framework/config.php` only; added `header_content` (Header Style editor),
`fix_ex_rate` (Currency Settings switch, default false), `visa_permalink` (Permalinks text, default empty) and
`product_header_content` (Single Product editor, WooCommerce-only); Permalinks help now mentions Visa. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix3_20261113`.

| Check | Result |
|---|---|
| `php -l` 8.3.14 / 8.4.0 | clean / clean |
| Diff | **28 insertions / 1 deletion** (four field blocks + help copy) |
| WooCommerce-stub inventory | **32** sections / **173** fields / **161** option fields / **0** duplicate IDs |
| Base inventory | **27** sections / **151** fields / **139** option fields |
| Registration | `header_content` → `header-settings`; `fix_ex_rate` → `currency-settings`; `visa_permalink` → `permalink-settings`; `product_header_content` → `singleproduct` (stub only) |
| Defaults | `fix_ex_rate=false`; `visa_permalink=''`; editors empty |
| Saved option | 36,558 B / `037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537 and user 11317 unchanged; rewrite signature stable |
| HTTP | home **200** / 183,035 B; hotel 33535 **200** / 98,685 B; tour 33537 **200** / 102,765 B |
| New `config.php` | SHA-256 `81CB98CD...6540C` |

**Residual:** WooCommerce is inactive, so `product_header_content` was verified with the CLI stub only; a live
WooCommerce admin page was not exercised. The new settings are inert until saved.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** applied / review pending (2026-11-13).

### 12.18 `cs_pos` default - RDX-4 phase 4 (2026-11-14)

**Scope:** `inc/lib/redux-framework/config.php` only; changed `cs_pos` default from `before` to `right_space`.
Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix4_20261114`.

| Check | Result |
|---|---|
| `php -l` 8.3.14 / 8.4.0 | clean / clean |
| Diff | exact **1 line** (`before` -> `right_space`) |
| Field | default `right_space`; options `left,right,left_space,right_space`; default valid |
| Live option | `right_space`; normal `%2$s&nbsp;%1$s`; special `<span>%2$s&nbsp;<sup>%1$s</sup></span>` |
| Empty-option fallback | still left (`%1$s%2$s`), intentionally unchanged |
| Saved option | 36,558 B / `037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537, user 11317 unchanged; rewrite signature stable |
| HTTP | home **200** / 183,035 B; hotel 33535 **200** / 98,685 B; tour 33537 **200** / 102,765 B |
| New `config.php` | SHA-256 `FC59FF92...47C8` |

**Residual:** the default only applies on reset/fresh install; the saved value was not modified. `def_currency`,
`map_api_key` copy and stale `copyright` remain separate items.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** applied / review pending (2026-11-14).

### 12.19 `map_api_key` textdomain - RDX-4 phase 5 (2026-11-14)

**Scope:** `inc/lib/redux-framework/config.php` only; changed the `map_api_key` title/subtitle/description from
`trav` to `citytours`. Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix5_20261114`.

| Check | Result |
|---|---|
| `php -l` 8.3.14 / 8.4.0 | clean / clean |
| Diff | **3 insertions / 3 deletions** (three strings in one field) |
| Static scan | **0** remaining `'trav'` literals in `config.php`; all three map strings use `citytours` |
| Field | `map_api_key` still registered as `text`, title `Google Map API Key` |
| Saved option | 36,558 B / `037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537, user 11317 unchanged; rewrite signature stable |
| HTTP | home **200** / 183,035 B; hotel 33535 **200** / 98,685 B; tour 33537 **200** / 102,765 B |
| New `config.php` | SHA-256 `71833FC4...1AFD` |

**Owner decision:** no-op/unused fields are retained; no deletion or hiding.

**Residual:** the admin `get_pages()`/currency query overhead was closed by phase 6 (§12.22); the orphan CSS was
migrated under CSS-1 (§12.24). Stale `copyright`/`def_currency` defaults are not code fixes.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** applied / review pending (2026-11-14).

### 12.20 Theme textdomain load order - TD-1 (2026-11-15)

**Scope:** `functions.php` (`after_setup_theme` 0/1) and `inc/functions/taxonomy-meta.php` (`init` 1).
Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_textdomain_fix_20261114`.

| Check | Result |
|---|---|
| `php -l` 8.3.14 / 8.4.0 | clean / clean |
| `functions.php` hash | `330C28EE...B3C1` |
| `taxonomy-meta.php` hash | `DB71DAAF...25E8` |
| Front verifier | textdomain loaded; **0** warnings; menus `header`/`footer`/`header-menu`; Redux not loaded; 158 keys |
| Admin verifier | textdomain loaded; **0** warnings; `config_action_priority=1`; Redux instance; 27 sections |
| Negative control | old `functions.php` reproduces the notice; new file removes it |
| Admin HTTP | Theme Options **200** / 999,646 B, Redux present; Tour Types **200** / 529,337 B, icon field present; both clean |
| Front HTTP | home **200** / 182,184 B; hotel 33535 **200** / 97,834 B; tour 33537 **200** / 101,914 B |
| Notice removed | each page is exactly **851 B** smaller than the 19.11 baseline; diff shows the visible notice block removed |
| Saved option | 36,558 B / `037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537, user 11317 unchanged; rewrite signature stable; `mu-plugins` empty |

**Residual:** `languages/ar.po` still lacks the Google Map API Key strings; the admin `get_pages()`/currency
query overhead was later scoped in RDX-4 phase 6 (12.22).

**Rollback:** restore `functions.php.before` and `taxonomy-meta.php.before` from the backup directory; no DB
rollback needed.
**Status:** applied / review pending (2026-11-15).

### 12.21 Customizer `$controls` declaration - TDX-1 (2026-11-15)

**Scope:** `inc/lib/redux-framework/ReduxCore/inc/extensions/customizer/extension_customizer.php` (one declared
property; Redux version unchanged). Backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_tdx1_controls_20261115`.

| Check | Result |
|---|---|
| `php -l` 8.3.14 / 8.4.0 | clean / clean |
| Diff vs `.before` | exactly one inserted line (`private $controls = array();`), 811 -> 812 lines |
| File hash | `165C7A08...8B30` -> `526165AF...CA1B` |
| Baseline Customizer GET | **200** / 2,159,898 B; deprecation present in HTML and log (line 561) |
| Fixed Customizer GET | **200** / 2,159,609 B; `html_deprecation=absent`; log `dynamic property`/`extension_customizer` = none |
| Customizer renders | `customize-control` and `#customize-theme-controls` present |
| Log delta | 25,538 B -> 25,251 B; only pre-existing WordPress/WPBakery notices remain |
| Saved option | 36,558 B / `037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537, user 11317 unchanged; rewrite signature stable; `mu-plugins` empty |

**Residual:** none for this deprecation; PHP **8.4** HTTP validation is still blocked by the Apache/PHP switch.

**Rollback:** restore `extension_customizer.php.before` from the backup directory; no DB rollback needed.
**Status:** applied / review pending (2026-11-15).

### 12.22 Theme Options field-option query scoping - RDX-4 phase 6 (2026-11-16)

**Scope:** `inc/lib/redux-framework/config.php` only. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_admin_scope_20261115`.

| Check | Result |
|---|---|
| `php -l` 8.3.14 / 8.4.0 | clean / clean |
| File | 81,330 -> 82,754 B; `71833FC4...1AFD` -> `D04A89FF...FF38` |
| Dashboard queries | **116 -> 115** |
| Order **1403** edit queries | **101 -> 100** |
| New hotel form queries | **122 -> 121** |
| Theme Options queries | **93 -> 93** |
| Customizer queries | **119 -> 119** |
| Query diff | -`get_pages()`, -`SELECT * FROM wpstg0_ct_currencies`, +1 core privacy-page `get_post(809)` |
| Rendering | all five screens **200**; identical sizes; normalised HTML identical |
| Theme Options fields | **14** page dropdowns x **34** options incl. page 809; `def_currency` still populated |
| Currencies screen | **200** / 345,930 B |
| Final clean Theme Options GET | **200** / 999,646 B (same as TD-1 baseline) |
| Saved option | 36,558 B / `037871F3...6118D` / 158 keys; transients `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537, user 11317 unchanged; rewrite signature stable; `mu-plugins` empty |
| Test cleanup | auto-drafts 33547-33550 deleted; pre-existing 33540-33546 untouched |

**Residual:** net saving is 1 query per non-Theme-Options admin request (the removed page query was also warming
the page cache); page lists exist only on Theme Options, Customizer and Customizer ajax. Front-end is unaffected
while `enable-custom-styles` is empty.

**Rollback:** restore `config.php.before` from the backup directory; no DB rollback needed.
**Status:** applied / review pending (2026-11-16).

### 12.23 Arabic map strings - TDX-2 (2026-11-16)

**Owner sign-off (2026-11-16):** RDX-1, RDX-2, RDX-3, CB-5, RDX-4 phases 1-6, TD-1 and TDX-1 are approved
("اعتمد ماهو منفذ") on the test copy; production rollout remains separate.

**Scope:** three `map_api_key` strings in `themes/citytours/languages/ar.po` / `ar.mo` and, with owner approval,
`wp-content/languages/themes/citytours-ar.po` / `.mo`. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_map_i18n_20261116`.

| Check | Result |
|---|---|
| `load_theme_textdomain()` semantics on WP 7.1 | fallback registration only; language pack wins |
| Live translation file | `wp-content/languages/themes/citytours-ar.mo` (**536 -> 539** entries; PO translated **538 -> 541**) |
| Theme MO rebuild | **27 -> 30** entries; old 27 preserved; UTF-8 valid |
| Language-pack MO rebuild | **536 -> 539**; full arrays + headers identical; 5 plural entries kept |
| Language-pack MO size | 45,348 -> **43,000** B (padding removed, no data loss) |
| CLI `__()` for the 3 strings | **TRANSLATED** |
| `View on map` / `Filters` regression | still translated |
| Authenticated Theme Options GET | **200** / **999,737** B |
| Rendered map field | Arabic title/subtitle/description; English label absent |
| Theme `ar.po` / `ar.mo` | 200,878 B / 2,445 B |
| Language-pack PO / MO | 222,389 B / 43,000 B |
| Saved option | 36,558 B / `037871F3...6118D` / 158 keys |
| Transients | 63 B / `D0BC7B0B...A69AA6` |
| Fixtures | orders 1403/1404, posts 33535/33536/33537, user 11317 unchanged |
| Test cleanup | `fix_ex_rate`/`visa_permalink` removed; transient `last_save` restored; QA session restored |

**Residual:** a language-pack update can overwrite the three strings again; the theme PO keeps them as fallback.
Two unrelated PO/MO drifts (`All countires`, `%s customer review`) were pre-existing and left untouched.

**Rollback:** restore the four `.before` files from the backup directory; no DB rollback needed.
**Status:** applied / review pending (2026-11-16).

### 12.24 Orphan CSS migration - CSS-1 (2026-11-16)

**Owner approval:** the owner reviewed the payload and answered **"نعم — رحّلها إلى custom_css"**. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_custom_css_20261116`.

**Scope:** data only - set `custom_css` to the orphan payload and remove `custom_css[citytours`; no theme or plugin
file changed.

| Check | Result |
|---|---|
| Payload | **871** B / 61 lines / `8DF70C43...10533`; site-specific (mobile footer, `.blog1` grid, Elementor loading overlay, page **28742** ordering) |
| `custom_css` before | 0 B |
| `custom_css` after | **871** B / `8DF70C43...10533` |
| `custom_css[citytours` | **removed** |
| Saved option | **36,523** B / `2AEAA3B8...1A027` / **157** keys |
| Transients | 63 B / `D0BC7B0B...A69AA6` |
| Front page | **200** / 183,145 B; payload in `ct_style_main-inline-css`; all 8 selectors present |
| Theme Options GET | **200** / 1,001,423 B; `name="citytours[custom_css]"`; Redux blob carries the exact 871 B; malformed key absent |
| Ace editor display | 869 B (two trailing newlines dropped by markup rendering only) |
| PHP 8.4 CLI | identical option hash; sanitizer identity; `!important` and page-28742 rules intact |
| Fixtures / rewrite / `mu-plugins` | orders 1403/1404, posts 33535/33536/33537, user 11317 unchanged; `1bd9de70...` / `eb3dcd41...`; empty |
| Cleanup | admin-GET strays removed; transient `last_save=1794308321`; QA session restored |

**Residual:** no active writer recreates the malformed key (the field posts `citytours[custom_css]`), but there is
no defensive filter for stray keys containing `[`; that would be a separate code change.

**Rollback:** restore `citytours.raw.before` from the backup directory, or clear `custom_css` and re-add the key.
**Status:** applied (2026-11-16).

### 12.25 PHP 8.4 HTTP validation + single hotel/tour `$posts` fix (2026-11-17)

**Scope:** finish the "real PHP 8.4 HTTP" item without the Apache/PHP switch (it still fails) by serving the site
with PHP 8.4.0's built-in server on `127.0.0.1:8090` (docroot `C:\wamp64\www`, `Host: localhost`,
`display_errors=1`, `error_reporting=E_ALL`, `opcache.enable=0`, test-only router that adds `X-CT-PHP-Version`).
This is the `cli-server` SAPI, not Apache; Apache keeps PHP 8.3.14 (`mod_fcgid`).

**Finding:** hotel 33535 and tour 33537 each printed one
`Warning: Undefined array key 0 in …/class-wp-query.php on line 3884`. Cause: `WP::register_globals()` binds
`$GLOBALS['posts'] = & $wp_query->posts`, and both single templates assigned their related-post result to `$posts`
at template scope, so the related query replaced the main query's posts array (`post_count` stayed 1) and
`rewind_posts()` read `$posts[0]` of an empty array. `get_post_meta(..., '_hotel_related'/'_tour_related')` without
`true` (nested `post__in`) made the related list empty, which is why the warning fired; that data shape was left
unchanged because fixing it would make the related sections render (separate functional change).

**Fix:** `$posts` → `$related_posts` in `single-hotel.php` and `single-tour.php` (two lines each). Template only.

| Check | Before | After |
|---|---|---|
| PHP 8.4.0 `/wordpress/` | 200 / 182,913 B | 200 / 182,913 B, no diagnostics |
| PHP 8.4.0 hotel 33535 | 200 / 98,563 B, 1 warning | **200 / 98,426 B, 0** |
| PHP 8.4.0 tour 33537 | 200 / 102,643 B, 1 warning | **200 / 102,506 B, 0** |
| PHP 8.4.0 login / `blog2` / `wp-login.php` / probe | 200 / 200 / 302 / 200 | unchanged; `php=8.4.0` on every response |
| `/__ct_render` loop probe | `posts_keys=[]`, `last_error=Undefined array key 0` | `posts_keys=[0]`, `last_error=none` |
| Apache 8.3.14 hotel / tour / home | (warning documented earlier) | **0** warnings; 98,379 / 102,459 / 182,866 B |
| `php -l` (8.3.14 + 8.4.0) | - | both files clean |
| State / fixtures | - | option 36,523 B / 157 keys / `2AEAA3B8…1A027`; transients `D0BC7B0B…A69AA6`; orders 1403/1404, posts 33535-33537, user 11317 unchanged |

**Corrected 2026-11-17 (see §12.26):** the `capital_P_dangit()` deprecation recorded here came from the test
harness, not the theme. `router84.php` probed `the_content` as a zero-return action, which nulls the value; the
corrected `add_filter()` probe yields **0** deprecations, and a DB probe shows no `NULL` `post_content`/
`post_excerpt` anywhere. No theme guard was added. The remaining limits stand: contact/FAQ/terms pages are not
reachable through their stored page IDs any more, the server was stopped and port 8090 released. Evidence:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_php84_http_20261117`.

**Rollback:** rename `$related_posts` back to `$posts`; no DB rollback needed.
**Status:** applied / review pending (2026-11-17).

### 12.26 Related-meta normalisation + `the_content` probe fix (2026-11-17)

**Scope:** close the two §12.25 follow-ups. No cache layer, no data change, no Redux change.

**A. Hidden deprecation = harness artifact.** The router probed `the_content` with `add_action()` and no return;
`WP_Hook` passes `null` when `accepted_args` is 0, so `capital_P_dangit()` got `null` (PHP 8.4 deprecation at
`formatting.php:5784`). A value tracer showed the content intact (`len=220/221`) up to priority 10.5 and `len=0`
at the probe closure; the chain dump listed the extra probe closures. Replacing the probe with
`add_filter('the_content', …, 10, 1)` returning the value gives **0** deprecations. DB probe: 0 `NULL`
`post_content`, 0 `NULL` `post_excerpt` (all post types), so no theme guard is needed.

**B. Related meta.** `_hotel_related`/`_tour_related` is either multi-row plain IDs (real content) or one serialised
array (fixtures 33535/33537 → `[[]]`); the raw value became `ID IN (0)` in `post__in`. Added
`ct_normalize_related_ids()` (`inc/functions/functions.php`, ~977), used it at `single-hotel.php:26` /
`single-tour.php:48`, and guarded the related query with `!empty($related_ht) ? get_posts($args) : array()`
(`single-hotel.php:292`, `single-tour.php:350`).

| Check | Result |
|---|---|
| Helper probe | flat rows kept; `[[]]` → `[]`; serialised IDs → flat; mixed/null/empty dropped; deep nesting → `[]`; negatives → absolute |
| Old nested query | `ID IN (0)` with 0 rows and 1 query; new path runs **0** queries |
| PHP 8.4.0 hotel / tour / home | 200 / 98,426 / 102,506 / 182,913 B, 0 warnings, 0 deprecations, `last_error=none` |
| PHP 8.4.0 fixtures | 98,426 / 102,506 B, 0 related cards, 0 diagnostics |
| Apache 8.3.14 hotel **186** / tour **595** | 130,528 / 127,180 B, **4** cards each, byte-identical to `before_*.html` |
| Apache 8.3.14 fixtures | 98,379 / 102,459 B, 0 related cards, 0 diagnostics |
| State / fixtures | option 36,523 B / 157 keys / `2AEAA3B8…1A027`; transients `D0BC7B0B…A69AA6`; fixtures unchanged |

**Rollback:** revert the two template reads/guards and delete the helper block. Nothing was written to the DB.
Evidence: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_related_fix_20261117`,
`…\ct_null_content_20261117`; details `verification.md` §19.18.
**Status:** applied / review pending (2026-11-17).

### 12.27 QA-04, map-coordinate guard and diagnostic `tour_id` query (2026-11-18)

**Scope:** the three remaining residual code/diagnostic items. Test copy only; no cache layer, no data/schema
change, no Redux/role change. Fixtures 1403/1404, posts 33535-33537 and user 11317 were not touched.

**A. QA-04 closed.** `ct_init_currency()` is called from `get_header`, `ct_price()`, the deposit helper and both
booking AJAX handlers. With an empty currency table the session symbol stayed empty, so every call re-sent
`Set-Cookie: selected_currency`. A PHP 8.4 `cli-server` harness reproduced **4** headers from 4 calls; a
request-scope `static $cookie_sent` in `inc/functions/currency.php` now sends **1**, with session values and cookie
attributes unchanged.

**B. Map positions guarded.** New `ct_normalize_map_position()` in `inc/functions/functions.php` returns `[]` for
blank values and `[lat, lng]` floats otherwise; it is used for the main and related positions in
`single-hotel.php` / `single-tour.php`. This removes the PHP 8 `Uninitialized string offset 0/1` warnings for
empty `_hotel_loc`/`_tour_loc` without changing rendered coordinates for valid values.

**C. Diagnostic query corrected.** The old log query against `wpstg0_ct_tour_schedule_meta.tour_id` came from the
temporary probe `C:\Users\mohan\AppData\Local\Temp\opencode\ct_inspect_content.php`, not theme/plugin code. It now
joins `ct_tour_schedules` on `schedule_id`. A read-only index check found every declared lookup index present, so
the old `dbDelta duplicate key` log lines are historical noise; no schema change was made.

| Check | Result |
|---|---|
| QA-04 harness: 4 `ct_init_currency()` calls with empty symbol | **4 → 1** `Set-Cookie: selected_currency` header |
| Real HTTP `?selected_currency=eur` / `1` / `zzz` | 1 header each; same value/attributes/session |
| Helper probe (8.3 + 8.4) | blank/whitespace/null → `[]`; valid pair → `[29.3795,34.8019]`; single value → `[12.3,0]`; non-numeric → `[0,0]`; negative pair preserved |
| PHP 8.4 `/__ct_render` hotel **33024** (empty loc) | 200 / 110,095 B, **0** warnings, `last_error=none` |
| PHP 8.4 hotel 186 / tour 595 / fixtures / home | 200, 0 warnings, 0 deprecations, `last_error=none` |
| Apache 8.3 hotel **186** / tour **595** | 200 / 130,528 / 127,180 B, **4** related cards; markup identical to the pre-change capture after normalising dates/nonces |
| Diagnostic script + index check | corrected `schedule_id` join; lint clean; **0** DB errors; no missing lookup indexes |
| `php -l` (8.3.14 + 8.4.0) | clean on `currency.php`, `functions.php`, both single templates |
| State / fixtures | option 36,523 B / 157 keys / `2AEAA3B8…1A027`; transients `D0BC7B0B…A69AA6`; `custom_css` 871 B; fixtures/rewrite unchanged; `redux_loaded=no` |

**Rollback:** restore the pre-2026-11-18 PHP files (remove `static $cookie_sent` and
`ct_normalize_map_position()`, restore the raw meta reads/`explode()` calls); no DB rollback.
Evidence: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_residual_fix_20261118`; details `verification.md` §19.19.
**Status:** applied / review pending (2026-11-18).

