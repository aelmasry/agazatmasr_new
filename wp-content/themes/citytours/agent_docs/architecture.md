# CityTours Theme — Architecture

> Phase 1 deliverable, **revalidated after the theme and `ct-booking` plugin were activated**.
> Status at time of writing: theme active (`template` = `stylesheet` = `citytours`), `ct-booking` 1.2.1 active,
> WordPress 7.1, PHP target 8.3 (also validated on 8.4), WooCommerce **not** active, site locale `ar`,
> `wp_ct_*` tables exist but contain **0 rows**, and **no hotel/tour/visa/room content exists yet**.
> Scope: custom theme code + the theme↔plugin contract. Bundled vendor libraries are a separate project.
>
> **Update (2026-10-24):** demo content now exists (hotel 181, rooms 182-183, tour 184, pages 185-191),
> the schema is at `CT_DB_VERSION` / `CT_DB_SCHEMA_VERSION` 2.0 (P2-2, 2026-10-29), and intentional QA order
> rows 1-4 exist. Statements below about "0 rows" / "no content" describe the Phase-1 baseline only.
>
> **Update (2026-11-04):** all P0-P3 tasks are complete. The current bootstrap starts the session on `init`
> priority 1 (P2-5), loads admin tables and the booking engine conditionally (P3-2), attaches sanitised theme CSS/JS
> through `wp_add_inline_style()`/`wp_add_inline_script()` (P3-3), and uses the `citytours` text domain with the
> `header.php` BOM removed (P3-4). The final security scan and manual QA checklist are in `verification.md §7`
> and `qa-checklist.md`.

---

## 1. Environment (verified, not assumed)

| Item | Verified value | How |
|---|---|---|
| Active theme | `citytours` | `get_option('template'/'stylesheet')` |
| Active plugins | `classic-editor`, `ct-booking` (v1.2) | `get_option('active_plugins')` |
| WordPress | 7.1 | `wp-includes/version.php` |
| PHP (CLI available) | 7.4.33 … 8.4.0; deploy target **8.3+** | `C:\wamp64\bin\php` |
| Web server | Apache via WAMP, `http://localhost/wordpress` | HTTP 200 on `/`, `/hotel/`, `/login/`, `/contact-us/` |
| `WP_DEBUG` | `false` → runtime deprecations are **invisible** | `wp-config.php` |
| Locale | `ar` | `get_option('WPLANG')` |
| WooCommerce | **not active** (`class_exists('WooCommerce') === false`) | plugin list |
| Theme version | `CT_VERSION` 2.5.4, `CT_DB_VERSION` 2.0, `CT_DB_SCHEMA_VERSION` 2.0 (P2-2) | `functions.php:8-9` |
| DB | `wordpress`, 10 `wp_ct_*` tables, all **MyISAM / utf8mb3**, all **empty** | `SHOW CREATE TABLE` |
| CPT content | hotel=0, tour=0, visa=0, room_type=0, faq=0 | `wp_count_posts()` |
| Taxonomy terms | district=0, tour_type=0, state=0 | `wp_count_terms()` |
| Booking pages | `hotel_cart_page`, `hotel_checkout_page`, `hotel_thankyou_page`, `tour_*` all **unset** | `$ct_options` |
| Cron | `ct_hourly_cron` **is scheduled** | `wp_next_scheduled()` |

**Implication (Phase-1 baseline):** the theme rendered, but the booking flow could not be exercised end-to-end (no content, no cart/checkout page assignment). **Resolved by P0-12:** demo hotel/rooms/tour and all cart/checkout/thankyou page options now exist, so the P0-4 runtime probes ran on this install.

---

## 2. Structure

```
citytours/
├── functions.php                # bootstrap, constants, hooks, session, captcha, update/sql_mode hacks
├── utility-functions.php        # customPagination(), customLog()
├── simple-php-captcha.php       # captcha generator (session-backed, included directly)
├── header.php footer.php sidebar*.php searchform.php comments.php
├── front templates: index/page/single/archive/search/404/author/blog/contact/flight
├── archive-hotel.php archive-tour.php archive-visa.php
├── single-hotel.php single-tour.php single-visa.php single-post.php
├── taxonomy-district.php taxonomy-tour_type.php
├── inc/
│   ├── functions/   # core helpers, db schema, CPT(visa), metaboxes, templates, currency, widgets, wpml
│   ├── frontend/    # hotel+tour booking engine, AJAX, cart/order classes, sanitised option CSS
│   ├── admin/       # theme options pages, list tables, currencies panel, importer (vendor-ish)
│   ├── lib/         # payment gateway, multiple_sidebars, VENDOR bundles
│   ├── shortcode/   # shortcodes + search container
│   ├── widgets/     # custom widgets
│   ├── woocommerce/ # WC integration (guarded by class_exists)
│   ├── plugins/     # 5 placeholder zips for TGM
│   └── js_composer/ # VENDOR
├── templates/       # page templates + hotel/tour cart/checkout/thankyou/invoice
├── woocommerce/     # WC template overrides (inactive while WC absent)
├── assets/          # direct-load endpoints: contact, newsletter, review_*
└── css/ js/ img/ fonts/ languages/ ...
```

---

## 3. Theme ↔ `ct-booking` contract (new, critical)

`ct-booking` v1.2.1 is **required** (`Requires PHP: 8.3`). It registers *only* post types/taxonomies (no booking logic, no tables, no settings UI). Since 2026-11-05 it is a **local hardening fork** (CB tasks); CB-1/CB-1b changed rewrite flushing, CB-2 restricted the room-type menu capability check to admin, and CB-3 bumped the header/signature to 1.2.1; CB-4 final verification (2026-11-06) confirmed the same contract with no code change. The CPT/taxonomy contract below is unchanged.

### 3.1 Who registers what

| Type | Registered by | Slug | Notes |
|---|---|---|---|
| `hotel` | **plugin** (`init`, prio 2) | `hotel` or `$ct_options['hotel_permalink']` | `has_archive`, public |
| `room_type` | **plugin** | `room-type` | admin menu under Hotels |
| `tour` | **plugin** | `tour` / `$ct_options['tour_permalink']` | |
| `faq` | **plugin** | `faq` | |
| `visa` | **theme** (`init`, prio 0) | `visa` / `$ct_options['visa_permalink']` | theme-owned |
| `district` | **plugin** | `district` | hierarchical; also used as country→state→city tree by theme |
| `hotel_facility` | **plugin** | — | hotel + room_type |
| `tour_type` | **plugin** | `tour-type` | hierarchical |
| `tour_facility` | **plugin** | — | |
| `faq_cat` | **plugin** | `faq-cat` | |
| `visa-category` | **theme** | `visa-category` | |
| `state` | **theme** | `state` | attached to `post` (!) — used by `filterByCountryId` |

Both honor `$ct_options['disable_hotel']` / `disable_tour` (plugin), theme helpers `ct_is_hotel_enabled()` / `ct_is_tour_enabled()` mirror them.

### 3.2 Contract risks

1. Plugin is **not vendored** in the theme and not on wordpress.org; a deactivation removes hotel/tour/room CPTs and their taxonomies. P1-8 adds the runtime guards and admin warning; the theme still must not register the plugin's CPTs as a fallback.
2. The plugin's per-`init` `flush_rewrite_rules(false)` calls **inside each `register_*_post_type()`** were replaced in **CB-1** by one signature-based flush (`ct_booking_rewrite_signature`). The theme's `visa` registration was fixed the same way in **CB-1b** (`ct_theme_rewrite_signature`); neither side flushes on a normal request.
3. Theme's `state` taxonomy is attached to `post`, not `district` — the country→state→city filter data model is inconsistent with the theme's own AJAX (`get_districts_byparent` queries `district`; `filterByCountryId` queries `state`).
4. If the plugin updates, its registration args (`rewrite`, `show_in_menu`, taxonomies) may drift from what templates expect. Any theme change touching CPT/taxonomy assumptions must re-check the plugin file.

**Rule:** the plugin was a third-party boundary in P0-P3. Since 2026-11-05 it is a local hardening fork: edit it only under approved **CB** tasks, with backup/lint/verification/rollback. Guard against its absence and document the dependency. Upstream plugin upgrades remain a separate project.

---

## 4. Bootstrap / load order

`functions.php` (no `ABSPATH` guard) runs on every request:

```
define CT_VERSION 2.5.4, CT_DB_VERSION 2.0, CT_DB_SCHEMA_VERSION 2.0,
       CT_*_TABLE (+CT_AIRPORTS_TABLE), CT_INC_DIR, CT_MODE='dev'
       # session starts later: inc/functions/main.php → init (1) → ct_start_session()
Redux framework.php (vendor ⬛)     → only admin / admin-ajax / Customizer preview / demo /
                                     custom-styles; normal front end:
                                     $GLOBALS['ct_options'] = get_option('citytours') (158 saved keys)
inc/woocommerce/woocommerce.php    → WC hooks only if class_exists('WooCommerce')
Meta Box (vendor ⬛)
inc/admin/main.php                 → only when is_admin(); admin pages + list tables + currencies
inc/lib/multiple_sidebars.php      → CT_Sidebar_Generator
inc/functions/main.php             → see below
inc/shortcode/init.php
inc/js_composer/init.php           (vendor ⬛)
inc/frontend/main.php              → front end / admin-ajax / hotel+tour order screens
                                     booking engine + order mail + wishlist
inc/widgets/main.php
inc/shortcode/search-container/…, featured_districts.php, featured_tour_type.php
// inc/core/model.php              ← commented out; inc/core/ removed in P3-1 (2026-10-30)
utility-functions.php
# then, when WordPress fires the hooks:
#   after_setup_theme (0)  ct_setup_theme()       → load_theme_textdomain('citytours') + nav menus
#   after_setup_theme (1)  ct_load_redux_config() → config.php registers args/sections (vendor ⬛)
#   after_setup_theme (10) ReduxFramework::createRedux()
```

**P3-2 conditional loading:** `inc/admin/main.php` is loaded only for `is_admin()` requests (which includes
`admin-ajax.php`). `inc/frontend/main.php` is loaded on non-admin requests, on `admin-ajax.php`, and on the hotel
(`edit.php?post_type=hotel&page=orders`) or tour (`edit.php?post_type=tour&page=tour_orders`) order screen detected
by `ct_is_theme_order_admin_screen()`. Regular wp-admin screens therefore do not load the booking model, and
front-end requests do not load the admin list tables. The `ct_hourly_cron` callback lives in the always-loaded
`inc/functions/functions.php`, so `wp-cron.php` still works.

`inc/functions/main.php`:
```
TGM (vendor ⬛) → payment/main.php (CT_PayPal) → db.php → custom-post-types.php (visa only)
→ functions.php (core helpers + review/AJAX) → template-functions.php → metaboxes.php
→ taxonomy-meta.php (vendor ⬛) → widget.php → wpml.php → currency.php
+ template_include → ct_template_chooser (99)
+ init (1) → ct_start_session() (hardened cookie, WP-Cron/headers-sent guards)
+ init (1) → ct_taxonomy_meta_init() (admin: Tax_Meta_Class labels for tour/hotel taxonomies)
+ init → ct_schedule_hourly_cron; ct_hourly_cron → ct_order_remove_pending_order
+ get_header → ct_init_currency
+ switch_theme / after_switch_theme
+ AJAX: get_more_reviews, submit_review, get_districts_byparent, filterByCountryId,
        get_tour_type_cities, airports_search, get_visa_cities
+ rwmb_google_maps_url, post_type_link
```

`inc/frontend/main.php` (front end, `admin-ajax.php`, or hotel/tour order screen):
```
hotel/main.php  → functions, templates, ajax, class.order, class.cart
tour/main.php   → functions, templates, ajax
custom_style.php
+ ct_order_conf_mail_not_sent → ct_order_conf_send_mail
+ ct_order_deposit_payment_not_paid
+ AJAX add_to_wishlist (+nopriv)
+ ct_order_default_order_data(), ct_order_send_email(), ct_ajax_add_to_wishlist()
```

## 5. Database schema (actual, from `SHOW CREATE TABLE`)

All tables: **InnoDB / utf8mb4** with `$wpdb->get_charset_collate()` (here `utf8mb4_unicode_520_ci`) after **P2-2**; the P0-0 baseline was MyISAM/utf8mb3 (`schema_baseline.sql`). After P0-11 the schema has the columns listed below; test rows exist only in `wp_ct_order`/booking tables (`verification.md §5`). Snapshot: `schema_after_p011.sql` (P2-2: `changelog.md P2-2`, `verification.md §6m`).

| Table | Purpose | Notable columns / problems |
|---|---|---|
| `wp_ct_order` | booking order header | `booking_no bigint`, `pin_code int`, `total_price decimal(16,2)`, `status varchar(20)`, `deposit_paid`, `deposit_price`, `other mediumtext`, `post_type varchar(20)`, plus **P0-11:** `payment_method varchar(50)`, `location varchar(255)`, `location_desc mediumtext`, `paid tinyint(1)`, `operator_id bigint unsigned`. **P2-2:** `date_from`/`date_to` are `DEFAULT NULL` (zero dates removed) and lookups are indexed: `(booking_no,pin_code)`, `(status,created)`, `(post_id)`, `(post_type)`. |
| `wp_ct_hotel_bookings` | per-room booking lines | `rooms/adults/kids tinyint`, `room_price`, `tax`, `total_price`, `order_id`. |
| `wp_ct_tour_bookings` | per-tour booking lines | `tour_id`, `st_id`, `tour_date date DEFAULT NULL`, `adults`, `kids`, `total_price`, `order_id`, **`details mediumtext`** (adults/kids JSON, added in P0-11). |
| `wp_ct_add_services` | extra services catalogue | `price bigint` (truncates decimals), `per_person`, `inc_child`, `post_id`. |
| `wp_ct_add_service_bookings` | service booking lines | `qty`, `total_price`. |
| `wp_ct_hotel_vacancies` | room availability/rates | date range, `price_per_room`/`price_per_person` (decimal), `price_per_child`/`price_per_child2` (**text JSON age ranges**, `price_per_child` fixed from decimal in P0-11), `active tinyint(1) default 1`, `promotion tinyint(1) default 0`, `other`. |
| `wp_ct_tour_schedules` | tour schedule ranges | `tour_id`, `ts_id`, `from`, `to`. |
| `wp_ct_tour_schedule_meta` | weekly open/closed | `schedule_id`, `day`, `is_closed`, `open_time`, `close_time`. |
| `wp_ct_reviews` | reviews | `reviewer_ip varchar(45)` (**P2-2**, canonical IPv4/IPv6); `booking_no int`, `pin_code int`, `review_rating decimal(2,1)`, `status varchar(20)`; index `(post_id,status)`. |
| `wp_ct_currencies` | currency table | `exchange_rate decimal(16,8)`, `other text`. |
| `wp_airports` | airport autocomplete | `airport`, `city`, `country`, `code`, `normalise`. Created in P0-11; **empty until data is imported**. |

`db.php` defines these via `dbDelta` (`CT_DB_VERSION` **2.0**) and an ordered, idempotent migration (`ct_db_migrate_to_2_0()`, `CT_DB_SCHEMA_VERSION` **2.0**). Both callbacks run on **`admin_init`** and `after_switch_theme` only (no DDL on front-end requests); dbDelta creates InnoDB/utf8mb4 tables and now includes the columns the code expects.

**Historical fatal bug (fixed in P0-11):** `ct_order_default_order_data()` returned keys not present in `wp_ct_order`; a real insert returned `Unknown column 'payment_method' in 'field list'`, so every hotel/tour booking creation failed. `wp_ct_hotel_vacancies` also lacked `price_per_child2`, `active`, `promotion`, breaking search/pricing; `get_districts_byparent`/`filterByCountryId` ordered by the non-existent `wp_terms.term_order`; `ct_airports_search` read a missing table.

**Post-P0-11 (2026-10-23):** schema extended (see `plan.md P0-11`, `verification.md §5`), `term_order` replaced with `t.name`, airports table created + guarded query. Real handlers now save hotel and tour orders/lines with no DB errors.

**Post-P2-2 (2026-10-29):** all theme tables converted to InnoDB/utf8mb4, zero dates replaced with NULL (`ct_normalize_db_date()` at every write point), `reviewer_ip` widened to 45 chars (IPv6), lookup indexes added, and the schema split into an explicit ordered migration that runs from wp-admin only. See `changelog.md P2-2` and `verification.md §6m`.

---

## 6. Domain flows

### 6.1 Search
```
home_*_search_form.php / search-container shortcode
  → AJAX: ct_hotel_ajax_search | ct_get_hotel_list | ct_get_tour_list | ct_hotel_calc_price_per_room_ajax
  → archive-hotel.php / archive-tour.php  (reads $_REQUEST)
      → ct_hotel_get_search_result() / ct_tour_get_search_result()   [raw SQL]
          → templates/{hotel,tour}/loop-*.php
```
Dependent-dropdown AJAX: `get_districts_byparent(country_id)`, `filterByCountryId(id)`, `get_tour_type_cities(tour_type)`, `airports_search(term)`, `get_visa_cities(category)`.

### 6.2 Hotel booking
```
single-hotel.php
  → ct_hotel_calc_price_per_room_ajax (price preview)
  → POST ct_hotel_update_cart   [nonce: hotel_update_cart]
        └─ ct_hotel_recalc_cart()  ← server data only; ignores posted price/total
             └─ CT_Hotel_Cart::set($_SESSION['cart'][uid])
  → templates/hotel/cart.php     [recalc at render; no client price]
  → templates/hotel/checkout.php [nonce: checkout; recalc at render]
  → POST ct_hotel_submit_booking [recalc before insert]
        ├─ insert wp_ct_order (fixed P0-11)
        ├─ insert wp_ct_hotel_bookings
        ├─ insert wp_ct_add_service_bookings
        └─ payment: PayPal redirect | CC charge | WooCommerce
  → thankyou.php   (reads $_REQUEST['booking_no'], $_REQUEST['pin_code'])
```
**Pricing boundary (P0-4):** room rate × rooms, per-row adults/kids/ages, and add-on prices from `wp_ct_add_services` are the only inputs. Line and grand totals are rounded with `ct_round_price_amount()`; the deposit is derived with `ct_calc_deposit_price()`. Availability is checked against aggregate rooms per room type. Row keys are collision-safe, negative room/person counts return `WP_Error`, negative child ages clamp to `0`, and non-positive add-on quantities are skipped.
**Credit-card retry path** (hotel `ajax.php` retry, tour `ajax.php` retry) — **P0-3 secured:** retry requires `checkout` nonce and `booking_no` + `pin_code` (resolved via `CT_Hotel_Order`), verifies order `post_type`/status (`pending`/`new`) and unpaid (`deposit_paid != 1`), cross-checks `order_id` if supplied, uses DB values for charging, returns credentials from DB, and rejects forged/paid orders. Templates persist `booking_no`/`pin_code` on failure. *Known integration gap:* the rendered checkout form still posts `payment_method=visa_card`/`card_number`/..., not the `payment_info=cc`/`billing_*` fields the branch reads; latent while payments are disabled.

### 6.3 Tour booking
Same shape with `ct_tour_update_cart` / `ct_tour_submit_booking` (nonce `tour_update_cart` / `checkout`) and `wp_ct_tour_bookings`; `ct_tour_recalc_cart()` revalidates the date, normalizes adults/kids with `ct_sanitize_booking_people()`/`ct_sum_booking_people()`, and re-runs availability before pricing. The booking line stores scalar `total_adults`/`total_kids`; the WooCommerce bridge stores scalar product metadata but still reads legacy keyed maps. The `details` column was added in P0-11, so the booking-line insert now succeeds.

### 6.4 Cart & session
- `CT_Hotel_Cart` is a thin wrapper over `$_SESSION['cart']`, keyed by a **client-supplied `uid`** (`hotel_id + date_from + date_to`).
- Session started at file top, again on `plugins_loaded`, and in `simple-php-captcha.php`.

### 6.5 Currency
`ct_init_currency()` on `get_header`; `ct_price()` casts with `intval()` (decision: keep). External conversion call to dead host `free.currencyconverterapi.com`. Authoritative booking amounts are integers: recalc helpers round line/grand totals, then derive the deposit from the rounded total (P0-4), so display and charge agree despite `intval()`.

### 6.6 Admin
`inc/admin/` list tables for orders (hotel/tour), vacancies, reviews, currencies; raw SQL + `$_REQUEST` in several actions. Since P3-2 the admin bundle loads only in wp-admin, while the two order screens also load the front-end
bundle for `CT_Hotel_Order`/order helpers. `ct_hourly_cron → ct_order_remove_pending_order()` is scheduled from the
always-loaded functions file (WP-Cron is not an `is_admin()` request).

---

## 7. AJAX surface (verified action names)

| Action | Handler | File | Nonce | Auth |
|---|---|---|---|---|
| `ct_hotel_update_cart` | `ct_hotel_update_cart` | frontend/hotel/ajax.php | ✅ `hotel_update_cart` | nopriv |
| `ct_hotel_submit_booking` | `ct_hotel_submit_booking` | frontend/hotel/ajax.php | ✅ `checkout` (new order + retry; retry also requires `booking_no`/`pin_code`) | nopriv |
| `ct_hotel_ajax_search` | `ct_hotel_ajax_search` | frontend/hotel/functions.php | ✅ `ct_ajax` | nopriv |
| `ct_hotel_calc_price_per_room_ajax` | same | frontend/hotel/functions.php | ✅ `ct_ajax` | nopriv |
| `ct_get_hotel_list` / `ct_get_tour_list` | `ct_get_*_list` | frontend/*/functions.php | ✅ `ct_ajax` | nopriv |
| `ct_add_hotel_to_woo_cart` | `ct_add_hotel_to_woo_cart` | frontend/hotel/ajax.php | ✅ `hotel_update_cart` | nopriv |
| `ct_tour_update_cart` | `ct_tour_update_cart` | frontend/tour/ajax.php | ✅ `tour_update_cart` | nopriv |
| `ct_tour_submit_booking` | `ct_tour_submit_booking` | frontend/tour/ajax.php | ✅ `checkout` (new order + retry; retry also requires `booking_no`/`pin_code`) | nopriv |
| `ct_add_tour_to_woo_cart` | `ct_add_tour_to_woo_cart` | frontend/tour/ajax.php | ✅ `tour_update_cart` | nopriv |
| `get_districts_byparent` | `get_districts_byparent` | functions/functions.php | ✅ `ct_ajax` | nopriv |
| `filterByCountryId` | `filterByCountryId` | functions/functions.php | ✅ `ct_ajax` | nopriv |
| `get_tour_type_cities` | `get_tour_type_cities` | functions/functions.php | ✅ `ct_ajax` | nopriv |
| `airports_search` | `ct_airports_search` | functions/functions.php | ✅ `ct_ajax` | nopriv |
| `get_visa_cities` | `get_visa_cities` | functions/functions.php | ✅ `ct_ajax` | nopriv |
| `get_more_reviews` | `ct_ajax_get_more_reviews` | functions/functions.php | ✅ `ct_ajax` | nopriv |
| `submit_review` | `ct_ajax_submit_review` | functions/functions.php | ✅ `post-{id}` (kept) | nopriv |
| `add_to_wishlist` | `ct_ajax_add_to_wishlist` | frontend/main.php | ✅ `ct_ajax` + JSON error | login only |
| `hotel_order_postid_change`, `hotel_get_hotel_room_list`, `hotel_get_room_hotel_id` | admin | admin/hotel/main.php, frontend/hotel/ajax.php | ✅ `ct_ajax` | `edit_posts` |
| `get_review_rating_fields` | admin | admin/hotel/reviews-admin-panel.php | ✅ `ct_ajax` | `edit_posts` |
| `add_sidebar` / `remove_sidebar` | `CT_Sidebar_Generator` | lib/multiple_sidebars.php | ✅ `ct_ajax` | `manage_options` |
| WC: `ct_product_quickview` | — | woocommerce.php | ✅ `ct_ajax` | nopriv (inactive) |
| WC: `ct_ajax_mini_cart` | — | woocommerce.php | ✅ `ajax_mini_cart` (kept) | nopriv (inactive) |

**P0-2 nonce transport:** front-end `ct_theme_script` and the four theme admin handles localize `ct_ajax_nonce` and install a jQuery `ajaxSend` hook that adds `nonce` only when the request lacks one. Minified JS is therefore untouched; existing specific nonces are preserved.

Direct-load files: `assets/contact.php`, `assets/newsletter.php`, `assets/review_{hotel,restaurant,tour,transfer}.php`, `simple-php-captcha.php`.

---

## 8. Template map (essential)

| Template | Key dependencies |
|---|---|
| `header.php` / `footer.php` | `$ct_options`, `ct_logo_url`, `ct_get_header_*`, currency, cart, menus |
| `archive-hotel.php` | `ct_hotel_get_search_result{,_count}`, raw SQL (L168), `ct_get_hotel_list` |
| `archive-tour.php` | `ct_tour_get_search_result`, `$s` from `$_REQUEST` |
| `single-hotel.php` | room meta, availability, cart AJAX, `initMap()` |
| `single-tour.php` | schedules, availability, price JS |
| `templates/hotel/cart.php` | `CT_Hotel_Cart`, `ct_hotel_recalc_cart` (server recompute; no client price) |
| `templates/hotel/checkout.php` | `$_SESSION['cart']`, `ct_order_default_order_data`, payment |
| `templates/hotel/thankyou.php` | `CT_Hotel_Order($_REQUEST['booking_no'], $_REQUEST['pin_code'])` |
| `templates/tour/*` | tour equivalents |
| `templates/invoice.php` | `CT_Hotel_Order($_REQUEST[...])` |
| `page.php` | raw SQL L45/L51 for booking page title |
| `contact.php` | captcha include, `$_SESSION['captcha']`, `initMap()` |
| `woocommerce/**` | WC overrides (inactive until WC installed) |

---

## 9. Hooks / side effects (custom)

| Hook | Callback | Effect |
|---|---|---|
| `template_include` (99) | `ct_template_chooser` | routing; keeps `is_404()` templates and only returns existing search templates |
| `shutdown` (999) | `ct_restore_404_query` | restores `$wp_query`/`$post` after a custom 404 page template renders |
| `get_header` | `ct_init_currency` | session/cookie + possible dead API call |
| `switch_theme` / `after_switch_theme` | `ct_switch_theme`, `ct_create_extra_tables`, `ct_run_db_migrations` | pages + schema (dbDelta / ordered migration) |
| `admin_init` (10 / 20) | `ct_create_extra_tables`, `ct_run_db_migrations` | version-gated schema DDL; never on front-end requests |
| `site_transient_update_plugins` | `remove_update_notifications` | hides updates for akismet / sliderpro / js_composer only |
| `wp_footer` | `ct_inline_script` | custom JS attached with `wp_add_inline_script('ct_theme_script', ...)`; `</script` neutralised (P3-3) |
| `wp_enqueue_scripts` (99) | `ct_load_custom_styles` | option CSS sanitised and attached with `wp_add_inline_style('ct_style_main', ...)` (P3-3) |
| `custom_captcha_register_form` | `custom_captcha_register_form` | captcha UI (+ duplicate code in `contact.php`) |
| `registration_errors` | `custom_captcha_check` | captcha validation |
| `authenticate` (1) | `ct_authenticate` | redirect-only; else returns `null` (benign at prio 1) |
| `user_register` | **commented out** (`functions.php:92`) | `ct_user_register` is dead code |
| `ct_hourly_cron` | `ct_order_remove_pending_order` | cancels stale pending orders (scheduled ✅; callback in `inc/functions/functions.php`, registered in `inc/functions/main.php` so WP-Cron works) |
| `ct_order_conf_mail_not_sent` | `ct_order_conf_send_mail` | order e-mail + DB update |
| WooCommerce hooks | many `ct_*` | only when WC active |

---

## 10. Dead / duplicate / orphan

**Deleted 2026-10-30 (P3-1 safe group):** `inc/core/*` (ST_Model, ST_Metabox, STTemplate, ST_Admin_Notices),
`inc/admin/hotel/2vacancies-admin-panel.php`, `inc/frontend/custom_style_1.php`, `css/archive-hotel.php` (stale copy
of the root archive), `templates/loop-list_old.php`, `single-tour.php.bak`, `js/infobox - Copy.js` /
`js/infobox.min - Copy.js` (byte-identical), `autofill.zip`, `error_log`, `inc/functions/widget-tag-cloud.php`.
Lint (177 files) and both 14-URL sweeps unchanged; backup
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p31_safe_backup_20261030`. The commented `require` lines that pointed
at the deleted `inc/core`/`widget-tag-cloud` files remain per D11, now annotated with “removed in P3-1”.

**Deleted 2026-10-30 (P3-1 remnants, option 1):** `twitter/` (3 files, directory removed), `Ali/Helper.php`
(directory removed; its `include` was removed from `utility-functions.php` first), and the `ct_wp_title` /
`ct_wp_title_old` functions in `inc/functions/template-functions.php`. Lint is now **173** files / 0 failures on
8.3.14 and 8.4.0; sweeps unchanged; DB unchanged. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p31_remnants_backup_20261030`. **Security:** `twitter/index.php`
contained hardcoded Twitter credentials - revoke/rotate them.

**Still open:** `ct_user_register` (kept as-is per D8), `inc/plugins/*.zip` (TGM references), and
`utility-functions.php`'s uncalled `customPagination()` / `customLog()` (future cleanup, not approved).

**P3-5 artifact scan / P3-5a removal:** `assets/error_log` (1.48 MB legacy production log) and
`inc/admin/hotel/vacancies-admin-panel.php.bak` (stale executable backup, no references) were **removed on
2026-11-04** after per-path approval and now return **404**. Internal `agent_docs/` storage is owner-excluded from
production deployment and is not part of the production surface. See `verification.md §7`, §7.7-§7.10.

**P3-5c/P3-5d output and deserialization hardening (2026-11-05):** 13 ordinary heading outputs across 10
templates now use `echo esc_html( get_the_title() );` (including the two occurrences inside the commented-out
hero blocks, whose comments remain). The six legacy `unserialize()` calls in the admin order/review panels and
both single-hotel/tour review blocks now use `is_serialized()` + `@unserialize(..., array( 'allowed_classes' =>
false ))` plus an `is_array()` fallback; the two thank-you calls already had the class block. No DB, option,
capability or JS change.

**Not dead:** `ct_hotel_average_price` is called from `single-hotel.php`, `templates/hotel/loop-list.php` and
`templates/hotel/loop-grid.php`.

---

## 11. Trust boundaries

1. Browser → `admin-ajax.php`: **P0-2/P0-3 complete** — all theme AJAX handlers verify a nonce (`ct_ajax` or their existing specific action); admin handlers also check a capability. The CC-retry branch now requires the `checkout` nonce plus `booking_no`/`pin_code` and validates order state. *The rendered checkout form does not yet emit `payment_info=cc`; see the P0-3 integration gap in `plan.md`/`verification.md`.*
2. Browser → `assets/*.php`: **P0-5 complete** — each endpoint bootstraps WordPress through an absolute `dirname(__DIR__, 4)` `wp-load.php`, rejects non-POST requests, verifies its own nonce, applies the honeypot + rate limit, sanitizes input and sends through `wp_mail()`/`ct_endpoint_send_mail()`. Direct access without `ABSPATH` exits.
3. Client-supplied `uid` → session cart (key only); **P0-4 complete** — client-supplied `price`/`total`/`deposit` are ignored, and cart totals are recomputed from server data at update, render and submit. Negative counts are rejected or clamped, add-on quantities must be positive, and colliding row keys cannot overwrite an existing row.
4. Theme → MySQL: **P0-1/P0-8 complete** — request-driven SQL uses `prepare()`/typed values (`absint`, whitelists, `esc_like`); admin list-table sort/filter inputs are whitelisted and bulk actions require nonces. The final P3-5 scan found no SQL sink fed directly by a superglobal.
5. Theme → PayPal: **P0-6 complete** — `CURLOPT_SSL_VERIFYPEER`/`VERIFYHOST` are enabled and the gateway returns `WP_Error` instead of printing credentials; real sandbox retry QA remains open because `pay_paypal` is empty.
6. Theme → `$_SERVER` paths (captcha).
7. Plugin boundary: CPT registration + rewrite flush.

---

## 12. Verified defects (ordered by impact)

> This table is the initial audit record. The last column notes fixes where they were applied; consult
> `plan.md`, `changelog.md` and `verification.md` for the current status rather than treating every row as open.

| # | Location | Defect | Verified |
|---|---|---|---|
| 1 | `ct_order_default_order_data` + both `submit_booking` | insert includes non-existent columns → **all bookings fail** | runtime probe |
| 2 | `inc/frontend/tour/ajax.php:249` | writes `details` to `wp_ct_tour_bookings` (no such column) | schema dump |
| 3 | `inc/frontend/hotel/ajax.php:353` / `tour:300` | CC retry: no nonce/ownership, undefined vars | code — **fixed P0-3** |
| 4 | `inc/frontend/hotel/functions.php:18,25` | unescaped `$_POST` in SQL | code — **fixed P0-1** |
| 5 | `inc/frontend/tour/functions.php:455,485` | `$s`, `$adults` interpolated | code — **fixed P0-1** |
| 6 | `inc/functions/functions.php:1233,1269` | numeric-context `esc_sql` injection | code — **fixed P0-1** |
| 7 | `archive-hotel.php:168` | `$country` in quoted SQL | code — **fixed P0-1** |
| 8 | `templates/hotel/cart.php:45` | client-controlled price | code — **fixed P0-4; review edge cases closed 2026-10-24** |
| 9 | `woocommerce/emails/plain/email-order-details.php:59` | parse error | `php -l` — **fixed P0-1** |
| 10 | `functions.php:126,138` | hides 3 plugins' updates; global sql_mode | code |
| 11 | `inc/lib/payment/paypal.php` | SSL verify off + credential leak | code |
| 12 | `assets/contact.php:48` | `get_magic_quotes_gpc()` (PHP 8 fatal) | code |
| 13 | `Ali/Helper.php:104` etc. | `FILTER_SANITIZE_STRING` (removed 8.2) | code |
| 14 | `simple-php-captcha.php:118`, payment `main.php:198` | `unserialize()` | code |
| 15 | `inc/woocommerce/woocommerce.php:641` | `$$room_info` | code |
| 16 | `inc/functions/template-functions.php:646,1681` | empty include; `$wp_query` destroyed | code |
| 17 | plugin `ct-booking.php` | `flush_rewrite_rules()` on every `init` | code — **fixed CB-1 (2026-11-05)** |
| 18 | theme `inc/functions/custom-post-types.php` | `flush_rewrite_rules(false)` on every `init` for `visa` | code — **fixed CB-1b (2026-11-05)** |
| 19 | plugin `ct-booking.php` | `register_room_type_post_type()` checked `manage_options` on front-end requests before setting `show_in_menu` | code — **fixed CB-2 (2026-11-05)** |

**P0-4 review follow-up (2026-10-24):** row-key collisions (`1` vs `"01"`) no longer overwrite a cart row; negative rooms/adults/kids are rejected; negative add-on quantities are skipped; tour person maps cannot alias allowed keys; and tour WooCommerce metadata now uses scalar `total_adults`/`total_kids` with legacy-map normalization in the bridge and displays.
