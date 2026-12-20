# CityTours Theme — Dependency Map

> Phase 1 deliverable, **revalidated with the theme and `ct-booking` 1.2.1 active**.
> Maps **custom** code plus the theme↔plugin contract. Vendor bundles are boundaries (⬛ = do not edit).
> Every task in `plan.md` states which rows of the **Impact Matrix** (§6) must be re-reviewed.
>
> **Final status (P3-5c/P3-5d, 2026-11-05):** P0-P3 are complete. The load graph below includes the P3-2 conditional
> guards; §5 records the P3-3 asset, P3-4 i18n, P3-5c title and P3-5d deserialization contracts; §8 records the
> P3-5 artifact findings.

---

## 0. Runtime dependency: `ct-booking` (required, local hardening fork)

The theme **does not register** `hotel`, `room_type`, `tour`, `faq`, `district`, `hotel_facility`, `tour_type`, `tour_facility`, `faq_cat` — the plugin `ct-booking/ct-booking.php` does. The theme only registers `visa`, `visa-category`, `state`.

| Dependency | Where the theme relies on it | Failure mode if plugin is off |
|---|---|---|
| CPT/taxonomy existence | archives, single templates, metaboxes, search SQL, cart/order | CPTs vanish; archives 404; `hotel`/`tour` content disappears from UI |
| `$ct_options['disable_hotel'/'disable_tour']` | plugin + `ct_is_hotel_enabled()`/`ct_is_tour_enabled()` | neither side registers the CPT |
| permalink slugs (`hotel_permalink`, `tour_permalink`) | `ct_template_chooser`, `ct_update_rooms_url`, rewrites | wrong routing |
| rewrite flush | plugin **CB-1 fixed**; theme `visa` **CB-1b fixed** | no per-request `rewrite_rules` regeneration |

### 0.1 Exact contract (`ct-booking` 1.2.1)

Everything below is registered by `CT_Booking::addContentTypes()` on `init` priority 2, i.e. **after** the
theme is loaded:

| Kind | Slugs | Registered when |
|---|---|---|
| Post types | `hotel`, `room_type`, `tour`, `faq` | `faq` always; `hotel` + `room_type` when `disable_hotel` is empty; `tour` when `disable_tour` is empty |
| Taxonomies | `district`, `hotel_facility` (hotel + room_type), `tour_type`, `tour_facility`, `faq_cat` | same switches; `faq_cat` always |
| Not registered | `tour_district` | commented out in the plugin; the theme mentions it only in comments, so it is **not** part of the contract |

Options shared by both sides (Redux `$ct_options`): `disable_hotel`, `disable_tour`, `hotel_permalink`,
`tour_permalink`. Rewrite slugs default to `hotel` / `tour`; `room_type` is fixed to `room-type`.

**CB-1 rewrite signature (2026-11-05):** the plugin no longer flushes on every `init`. It stores
`ct_booking_rewrite_signature` (md5 of `REWRITE_VERSION` + `disable_hotel`/`disable_tour` +
`hotel_permalink`/`tour_permalink`) and flushes only when it changes. The option is plugin-owned and is not
part of the theme contract.

**CB-1b theme rewrite signature (2026-11-05):** the theme stores `ct_theme_rewrite_signature` (md5 of
`CT_VERSION` + `visa`/`visa-category`/`state` + `visa_permalink`) and flushes only when it changes. This
option is theme-owned; it is separate from the plugin option so either side can update independently. Both
signature checks run on `init` priority 99 and their `flush_rewrite_rules(false)` requests are deduplicated by
WordPress on the first request after a change.

**CB-3 plugin metadata (2026-11-06):** the plugin header is `Version: 1.2.1` with `Requires PHP: 8.3`;
`REWRITE_VERSION` is synced to 1.2.1, so the plugin signature is now `9673db03…`. No CPT/taxonomy contract or
theme dependency change.
**CB-4 final verification (2026-11-06):** read-only; the 4 CPTs, 5 plugin taxonomies, theme `visa` additions,
**353** rewrite rules and `9673db03…` signature were re-confirmed on PHP 8.3.14 + 8.4.0. No dependency changed.

**Guard (P1-8, 2026-10-28):** `ct_get_available_modules()` drops a module whose post type is missing once
`wp_loaded` has run, so the front end hides hotel/tour UI instead of linking to archives that cannot exist.
`ct_booking_missing_components()` reports missing post types/taxonomies, and `ct_admin_notice()` shows an
error notice to `manage_options` users. Covered by a CLI probe that unregisters the types in memory.

**Plugin rewrite defect (fixed in CB-1, 2026-11-05):** `register_hotel_post_type()` and
`register_tour_post_type()` used to call `flush_rewrite_rules(false)` on **every** `init`. They no longer flush;
`maybe_flush_rewrite_rules()` (init priority 99) flushes once per signature, covering activation, plugin version
changes and `hotel_permalink`/`tour_permalink`/disable-flag changes.

**Theme rewrite defect (fixed in CB-1b, 2026-11-05):** `register_visa_post_type()` used to call
`flush_rewrite_rules(false)` on every `init`. It no longer flushes; `ct_maybe_flush_rewrite_rules()` (init
priority 99) flushes once per signature, covering theme activation/update and `visa_permalink` changes. The
theme file now has exactly one `flush_rewrite_rules` call, inside that helper.

**CB-2 capability guard (2026-11-05):** `register_room_type_post_type()` calls
`current_user_can('manage_options')` only when `is_admin()`, so front-end requests skip the check. The room-type
`show_in_menu` submenu under Hotels is unchanged for administrators. No contract change.

**Editing rule:** `ct-booking` is a local hardening fork; edit only under approved CB tasks. Upstream plugin
upgrades are a separate project.

---

## 1. File load graph (actual)

```
functions.php
 ├─ inc/lib/redux-framework/ReduxCore/framework.php        ⬛ vendor
 ├─ inc/lib/redux-framework/config.php                     ⬛ vendor config (defines $ct_options)
 ├─ inc/woocommerce/woocommerce.php
 ├─ inc/lib/meta-box/meta-box.php                          ⬛ vendor
 ├─ inc/admin/main.php                                     (only when is_admin())
 │   ├─ inc/admin/admin_pages/admin.php
 │   │   ├─ inc/admin/importer/importer.php                 ⬛ vendor-ish
 │   │   ├─ inc/admin/admin_pages/welcome.php
 │   │   └─ inc/admin/admin_pages/install-demos.php
 │   ├─ inc/admin/hotel/main.php
 │   │   ├─ inc/admin/hotel/vacancies-admin-panel.php
 │   │   ├─ inc/admin/hotel/orders-admin-panel.php
 │   │   └─ inc/admin/hotel/reviews-admin-panel.php
 │   ├─ inc/admin/tour/main.php
 │   │   ├─ inc/admin/tour/bookings-admin-panel.php
 │   │   └─ inc/admin/tour/orders-admin-panel.php
 │   └─ inc/admin/currencies-admin-panel.php
 ├─ inc/lib/multiple_sidebars.php
 ├─ inc/functions/main.php
 │   ├─ inc/lib/class-tgm-plugin-activation.php            ⬛ vendor
 │   ├─ inc/lib/payment/main.php
 │   │   └─ inc/lib/payment/paypal.php
 │   ├─ inc/functions/db.php
 │   ├─ inc/functions/custom-post-types.php
 │   ├─ inc/functions/functions.php
 │   ├─ inc/functions/template-functions.php
 │   ├─ inc/functions/metaboxes.php
 │   ├─ inc/functions/taxonomy-meta.php
 │   │   └─ inc/lib/tax-meta-class/Tax-meta-class.php      ⬛ vendor
 │   ├─ inc/functions/widget.php
 │   ├─ inc/functions/wpml.php
 │   └─ inc/functions/currency.php
 ├─ inc/shortcode/init.php
 │   ├─ inc/shortcode/shortcodes.php
 │   ├─ inc/shortcode/featured_districts.php
 │   └─ inc/shortcode/featured_tour_type.php
 ├─ inc/js_composer/init.php                               ⬛ vendor
 ├─ inc/frontend/main.php                                   (front end / admin-ajax / order screens)
 │   ├─ inc/frontend/hotel/main.php
 │   │   ├─ inc/frontend/hotel/functions.php
 │   │   ├─ inc/frontend/hotel/templates.php
 │   │   ├─ inc/frontend/hotel/ajax.php
 │   │   ├─ inc/frontend/hotel/class.order.php
 │   │   └─ inc/frontend/hotel/class.cart.php
 │   ├─ inc/frontend/tour/main.php
 │   │   ├─ inc/frontend/tour/functions.php
 │   │   ├─ inc/frontend/tour/templates.php
 │   │   └─ inc/frontend/tour/ajax.php
 │   └─ inc/frontend/custom_style.php
 ├─ inc/widgets/main.php
 │   ├─ inc/widgets/blog_search.php (+ blog_search_form.php)
 │   ├─ inc/widgets/taxonomy-selector.php
 │   └─ inc/widgets/tour_list.php
 ├─ inc/shortcode/search-container/search_container.php
 ├─ inc/shortcode/featured_districts.php
 ├─ inc/shortcode/featured_tour_type.php
 ├─ (commented) inc/core/model.php                          ← ORPHAN
 └─ utility-functions.php
```

**P3-2 loading guard:** `inc/admin/main.php` is included only when `is_admin()` (which includes `admin-ajax.php`).
`inc/frontend/main.php` is included when `! is_admin()`, on `admin-ajax.php`, or on the matching order screen
(`edit.php?post_type=hotel&page=orders` or `edit.php?post_type=tour&page=tour_orders`) via
`ct_is_theme_order_admin_screen()`. The admin order screens need `CT_Hotel_Order` +
`ct_order_default_order_data()`/`ct_order_insert_formats()`; regular wp-admin screens do not define them. `ct_order_remove_pending_order()` lives in `inc/functions/functions.php` and is registered on
`ct_hourly_cron` from `inc/functions/main.php`, because WP-Cron is not an `is_admin()` request.

Root templates loaded on demand:
`header.php`, `footer.php`, `index.php`, `page.php`, `single.php`, `single-hotel.php`, `single-tour.php`, `single-visa.php`, `single-post.php`, `archive.php`, `archive-hotel.php`, `archive-tour.php`, `archive-visa.php`, `search.php`, `404.php`, `author.php`, `blog.php`, `contact.php`, `flight.php`, `taxonomy-district.php`, `taxonomy-tour_type.php`, `comments.php`, `searchform.php`, `sidebar-shop.php`.

Direct-load (bypass WP routing): `simple-php-captcha.php` (included by `contact.php`), `assets/contact.php`, `assets/newsletter.php`, `assets/review_{hotel,restaurant,tour,transfer}.php`.

**Deleted in P3-1 (2026-10-30):** `inc/core/*`, `inc/functions/widget-tag-cloud.php`, `inc/frontend/custom_style_1.php`,
`inc/admin/hotel/2vacancies-admin-panel.php`, `css/archive-hotel.php`, `templates/loop-list_old.php`,
`single-tour.php.bak`, `js/infobox - Copy.js`, `js/infobox.min - Copy.js`, `autofill.zip`, `error_log`,
`twitter/*`, `Ali/Helper.php`; the `ct_wp_title` / `ct_wp_title_old` functions were removed too.
Remaining unreferenced: none from the P3-1 list; `utility-functions.php` (`customPagination`/`customLog`) is a
future cleanup candidate (not approved).

---

## 2. Symbol ownership (custom files)

### Core / bootstrap
| File | Owns |
|---|---|
| `functions.php` | constants `CT_VERSION` 2.5.4 / `CT_DB_VERSION` **2.0** / `CT_DB_SCHEMA_VERSION` **2.0** / `CT_*_TABLE`, `ct_start_session()` + `init` priority 1 registration (P2-5), cookie-path helpers, `remove_update_notifications()`, `custom_login_redirect()`, `enqueue_hotel_js()`, `_action_fw_flash_message_backend_prepare()`, `add_noindex_to_all_pagination_pages()`, `add_lazy_loading_to_post_thumbnail()`, `ct_add_defer_attribute()`, `custom_captcha_register_form()`, `custom_captcha_check()` |
| `utility-functions.php` | `customPagination()`, `customLog()` |

> **CPT ownership:** hotel/room_type/tour/faq + district/hotel_facility/tour_type/tour_facility/faq_cat come from **`ct-booking` plugin**. Theme's `custom-post-types.php` owns **visa / visa-category / state** only.

### Helpers (`inc/functions/`)
| File | Owns |
|---|---|
| `functions.php` | date helpers (`ct_get_date_format`, `ct_site_date_format`, `ct_sanitize_date`, `ct_strtotime`, `ct_get_phptime`, `ct_get_day_interval`, **`ct_normalize_db_date`**); feature flags (`ct_is_hotel_enabled`, `ct_is_tour_enabled`); installer (`ct_one_click_install_main_pages`); services (`ct_get_add_services_by_postid`, `ct_get_add_service`, `ct_get_service_list`); cart helpers (`ct_set_cart`, `ct_get_cart`, `ct_get_cart_room_field`, `ct_get_cart_field`); countries/user (`ct_get_all_countries`, `ct_get_current_user_info`); mail (`ct_send_ical_event`, `ct_send_mail`); routing (`ct_template_chooser`); reviews (`ct_get_review_count`, `ct_rating_smiles`, `ct_get_reviews`, `ct_get_review_html`, `ct_ajax_get_more_reviews`, `ct_ajax_submit_review`); misc (`ct_get_available_modules`, `ct_after_switch_theme`, `ct_switch_theme`, `ct_get_temp_table_name`, `ct_google_map_url`, `ct_update_rooms_url`, **`ct_is_theme_order_admin_screen`**, **`ct_order_remove_pending_order`**); **AJAX: `get_districts_byparent`, `filterByCountryId`, `get_tour_type_cities`, `ct_airports_search`, `get_visa_cities`** |
| `template-functions.php` | URL helpers (`ct_logo_url`, `ct_logo_sticky_url`, `ct_favicon_url`, `ct_login_url`, `ct_redirect_url`, `ct_signup_url`, `ct_start_page_url`, `ct_wishlist_page_url`); header helpers (`ct_get_header_image_src/height/content`, `ct_get_header_logo_height/width`, `ct_get_extra_body_class`, `ct_get_sidebar_position`, `ct_get_current_page_url`); **`ct_get_template`**, `ct_redirect_home`, `ct_redirect_hotels`, `ct_init`, `ct_body_class`, **`ct_inline_script`**, `ct_get_custom_css`, **`ct_enqueue_scripts`**, `ct_admin_scripts`, `ct_remove_redux_menu`, `ct_register_required_plugins`, `ct_register_sidebar`, `ct_breadcrumbs`, `ct_enqueue_comment_reply`, `ct_comment`, `ct_get_avatar`, `ct_get_default_avatar`, **`ct_show404`**, `ct_restore_404_query`, `ct_user_register`, `ct_login_failed`, `ct_lost_password`, **`ct_authenticate`**, `ct_open_comments_for_myposttype`, `ct_theme_slug_fonts_url`; **`ct_js_encode`**, `ct_sanitize_css_color/length/font_family/keyword/position/size/font_weight/url`, `ct_sanitize_inline_css`, `ct_sanitize_inline_js` (P3-3) |
| `currency.php` | `ct_currency_converter`, `ct_get_all_available_currencies`, `ct_get_default_available_currencies`, `ct_get_currency_symbol`, `ct_get_user_currency`, `ct_get_site_currency_symbol`, `ct_init_currency`, `ct_is_multi_currency`, `ct_get_price_format`, **`ct_price`**, `ct_get_def_currency`; global `$ct_currencies` |
| `custom-post-types.php` | `register_new_post_types`, `register_visa_post_type`, `register_visa_category_taxonomy`, `ct_visa_register_meta_boxes`, `visa_register_sidebar`, `register_countries_taxonomy` (**`state` on `post`**), `ct_get_visa_category`, `ct_get_city_visa` |
| `db.php` | `CT_*_TABLE` constants, `ct_create_extra_tables()` (dbDelta, `CT_DB_VERSION`-gated), schema helpers (`ct_db_table_exists`, `ct_db_table_meta`, `ct_db_column_info`, `ct_db_index_exists`, `ct_db_target_charset`, `ct_db_target_collation`, `ct_db_managed_tables`), **`ct_db_migrate_to_2_0()`**, **`ct_run_db_migrations()`** (`CT_DB_SCHEMA_VERSION`-gated, transient lock) |
| `metaboxes.php` | `ct_admin_enqueue_scripts`, `ct_post_register_meta_boxes`, `ct_theme_register_meta_boxes`, `ct_metabox_admin_enqueue_scripts`, `ct_tour_register_meta_boxes`, `ct_hotel_register_meta_boxes`, `ct_plugin_register_meta_boxes`, `ct_tour_schedule_meta_box`, `ct_add_services_meta_box`, `ct_add_services_meta_box_html`, **`ct_save_add_service_data`**, `ct_tour_schedule_meta_box_html`, **`ct_save_schedule_data`**, `ct_hotel_rooms_meta_box_html`, `ct_hotel_rooms_meta_box`, `ct_get_tour_type`, `ct_get_city_tour_type` |
| `widget.php` | `CTSettingsWidget`, `CTContactInfo`, `ct_register_widgets` |
| `wpml.php` | `ct_get_default_language_post_id`, `ct_get_current_language_post_id`, `ct_{hotel,room,tour,post}_{org,clang}_id`, `ct_get_default_language`, `ct_get_permalink_clang`, `ct_get_lang_count`, `ct_get_lang_code_for_page` |

### Frontend booking engine
| File | Owns |
|---|---|
| `inc/frontend/main.php` | `ct_order_default_order_data`, **`ct_order_insert_formats`**, `ct_order_deposit_payment_not_paid`, `ct_order_conf_send_mail`, **`ct_order_send_email`**, `ct_ajax_add_to_wishlist`, `ct_confirmation_referrer_policy` |
| `inc/frontend/hotel/functions.php` | `ct_hotel_ajax_search`, `ct_get_hotel_{cart,checkout,thankyou}_page`, `ct_hotel_get_available_rooms`, **`ct_hotel_calc_room_price`**, **`ct_hotel_recalc_cart`**, `ct_hotel_generate_conf_mail`, `ct_hotel_get_search_result_count`, `ct_hotel_get_search_result`, `ct_hotel_get_hotels_from_id`, `ct_hotel_get_special_hotels`, `ct_hotel_calc_price_per_room`, `ct_hotel_calc_price_per_room_ajax`, `ct_get_hotel_list`, `ct_hotel_average_price`, `calculateAverage` |
| `inc/frontend/hotel/ajax.php` | `ct_hotel_update_cart`, **`ct_hotel_submit_booking`**, `ct_ajax_hotel_get_hotel_room_list`, `ct_add_hotel_to_woo_cart`, `ct_create_hotel_product` |
| `inc/frontend/hotel/class.cart.php` | `CT_Hotel_Cart` (`get/set/_unset`, session-backed) |
| `inc/frontend/hotel/class.order.php` | `CT_Hotel_Order` (CRUD over `CT_ORDER_TABLE`) |
| `inc/frontend/hotel/templates.php` | hotel template helpers |
| `inc/frontend/tour/functions.php` | `ct_tour_get_schedules`, `ct_get_tour_{cart,checkout,thankyou}_page`, `ct_tour_check_availability`, **`ct_tour_calc_tour_price`**, **`ct_tour_recalc_cart`**, `ct_sanitize_booking_people`, `ct_sum_booking_people`, `ct_tour_generate_conf_mail`, `ct_tour_get_search_result{,_count}`, `ct_tour_get_tours_from_id`, `ct_tour_get_hot_tours`, `ct_tour_get_special_tours`, `ct_get_tour_list` |
| `inc/frontend/tour/ajax.php` | `ct_tour_update_cart`, **`ct_tour_submit_booking`**, `ct_add_tour_to_woo_cart`, `ct_create_tour_product` |
| `inc/frontend/tour/templates.php` | `ct_tour_get_schedule_html` |
| `inc/frontend/custom_style.php` | `ct_load_custom_styles` (sanitises option CSS and attaches it with `wp_add_inline_style('ct_style_main', ...)`; P3-3) |

### Admin
| File | Owns |
|---|---|
| `inc/admin/admin_pages/admin.php` | `CT_Admin_Page` (theme options UI, install pages, demo import hooks) |
| `inc/admin/hotel/main.php` | `ct_ajax_hotel_order_postid_change`, `ct_hotel_table_filtering`, `ct_admin_filter_room_type`, `ct_hotel_set_columns`, `ct_room_type_custom_columns`, `ct_room_type_set_columns`, `ct_room_type_table_sorting`, `ct_room_type_hotel_column_orderby`, **`ct_hotel_get_room_list`**, `ct_ajax_hotel_get_room_hotel_id` |
| `inc/admin/hotel/orders-admin-panel.php` | `CT_Hotel_Order_List_Table`, `ct_hotel_order_*` (menu/render/list/manage/delete/save/enqueue) |
| `inc/admin/hotel/vacancies-admin-panel.php` | `CT_Hotel_Vacancy_List_Table`, `ct_hotel_vacancy_*` |
| `inc/admin/hotel/reviews-admin-panel.php` | `CT_Review_List_Table`, `ct_review_*`, **`ct_review_calculate_rating`**, `ct_ajax_get_review_rating_fields`, `ct_get_review_rating_fields` |
| `inc/admin/tour/main.php` | tour admin bootstrap |
| `inc/admin/tour/orders-admin-panel.php` | `CT_Tour_Order_List_Table`, `ct_tour_order_*` |
| `inc/admin/tour/bookings-admin-panel.php` | tour bookings table |
| `inc/admin/currencies-admin-panel.php` | `CT_Currency_List_Table`, `ct_currency_admin_*`, `manage_currency_validateForm1` |
| `inc/admin/main.php` | `ct_admin_notice` (admin-only bundle; loaded when `is_admin()`) |

### Integration / presentation
| File | Owns |
|---|---|
| `inc/woocommerce/woocommerce.php` | all `ct_woo*` / `ct_woocommerce*` functions, `WC_Product_Hotel`, `WC_Product_Tour`, booking↔order bridge (`ct_add_new_booking_order`, `ct_clear_cart_info`) |
| `inc/shortcode/init.php` | `CTShortcodeModule` |
| `inc/shortcode/shortcodes.php` | `CTShortcodes` + all `[shortcode]` handlers incl. `[hotel_cart]`, `[hotel_checkout]`, `[tour_cart]`… |
| `inc/shortcode/search-container/search_container.php` | `search_container_shortcode` |
| `inc/shortcode/featured_districts.php` | `featured_districts_shortcode`, district term meta box + save |
| `inc/shortcode/featured_tour_type.php` | `featured_tour_type_shortcode`, tour_type term meta box + save |
| `inc/widgets/*` | `BlogSearchWidget`, `Taxonomy_Selection_Widget`, `TourListWidget` |
| `inc/lib/payment/main.php` | `ct_is_payment_enabled`, **`ct_process_payment`**, `ct_credit_card_paypal_process_payment`, `ct_parse_paypal_response`, card validators, `ct_credit_card_type_from_number`, `ct_normalize_card_post` (checkout `card_*` → `billing_*`), `ct_extend_http_request_timeout` |
| `inc/lib/payment/paypal.php` | `CT_PayPal` (`PPHttpPost`), `ct_is_paypal_enabled`, `ct_pp_is_payment_enabled` |
| `inc/lib/multiple_sidebars.php` | `CT_Sidebar_Generator` |
| ~~`Ali/Helper.php`~~ | deleted in P3-1 (2026-10-30); its include was removed from `utility-functions.php` |
| `simple-php-captcha.php` | `simple_php_captcha`, `hex2rgb` |
| `assets/*.php` | `isEmail` (duplicated 5×) + endpoint logic |

---

## 3. Template → symbol dependencies

| Template | Depends on |
|---|---|
| `header.php` | `$ct_options`, `ct_logo_url`, `ct_get_header_*`, `wp_nav_menu`, `ct_login_url`, cart/currency session |
| `footer.php` | `$ct_options`, `ct_breadcrumbs`? , widgets, `wp_footer` |
| `archive-hotel.php` | `ct_hotel_get_search_result{,_count}`, `ct_get_hotel_list`, `$wpdb` (raw SQL L168), district taxonomy, `$ct_options` |
| `archive-tour.php` | `ct_tour_get_search_result{,_count}`, `ct_get_tour_list`, tour_type taxonomy |
| `archive-visa.php` | `get_countries()` (local), `ct_get_visa_category`, `ct_get_city_visa` |
| `single-hotel.php` | hotel meta, `ct_hotel_get_available_rooms`, `ct_hotel_calc_room_price` / `ct_hotel_calc_price_per_room` (preview, `rooms = 1`), `CT_Hotel_Cart`, room meta box data, tax-meta-class ⬛, `initMap()` |
| `single-tour.php` | tour meta, `ct_tour_get_schedules`, `ct_tour_check_availability`, `ct_tour_calc_tour_price`, schedule HTML, `update_tour_price()`/`DisableDays()` inline JS |
| `templates/hotel/cart.php` | `CT_Hotel_Cart`, `ct_hotel_recalc_cart` (server recompute at render), `ct_price`, `$ct_options` — no client price is read |
| `templates/hotel/checkout.php` | `CT_Hotel_Cart`, `ct_order_default_order_data`, `ct_process_payment`, gateway options |
| `templates/hotel/thankyou.php` | `CT_Hotel_Order($_REQUEST[...])`, `ct_price` |
| `templates/tour/*` | tour equivalents (`ct_tour_calc_tour_price`, `CT_Hotel_Cart` shared) |
| `templates/cart.php` | `CT_Hotel_Cart`, mixed hotel/tour cart |
| `templates/invoice.php` | `CT_Hotel_Order($_REQUEST[...])` |
| `templates/wishlist.php` | `get_user_meta(...,'wishlist')` via `ct_ajax_add_to_wishlist` |
| `templates/template-login.php` | `ct_login_url`, `ct_signup_url`, captcha |
| `templates/template-home*.php` | search form partials, `$ct_options`, shortcodes |
| `page.php` | `$wpdb` booking-title lookup (L39-47); prepared under P0-1 |
| `contact.php` | `simple-php-captcha.php`, `$_SESSION['captcha']`, `initMap()` |
| `blog.php`, `index.php`, `search.php`, `archive.php`, `author.php`, `single-post.php` | `templates/loop-blog.php`, `content-blog.php`, `customPagination()` |
| `woocommerce/emails/plain/email-order-details.php` | `$order` (WC); order lookup prepared + parse error fixed under P0-1 |

---

## 4. Hook map (custom)

| Hook | Callback | Defined in |
|---|---|---|
| `template_include` (99) | `ct_template_chooser` | `inc/functions/main.php` |
| `template_redirect`/`init` | `ct_init`, `ct_show404` (via filter), `ct_redirect_*` | `template-functions.php`, `functions.php` |
| `get_header` | `ct_init_currency` | `inc/functions/main.php` |
| `switch_theme` / `after_switch_theme` | `ct_switch_theme`, `ct_after_switch_theme` (→ `ct_schedule_hourly_cron`) | `inc/functions/main.php` |
| `init` (1) | `ct_start_session` — session bootstrap: `session_status()`/WP-Cron/`headers_sent()` guards, hardened cookie `Path`/`HttpOnly`/`SameSite=Lax`/`Secure` on HTTPS (P2-5) | `functions.php` |
| `init` (2) | `_action_fw_flash_message_backend_prepare` — legacy flash-message shim, now delegates to `ct_start_session()` (P2-5) | `functions.php` |
| `init` | `ct_schedule_hourly_cron` — one `ct_hourly_cron` event; creates it when missing, removes duplicates (P2-4) | `inc/functions/main.php` (callback in `inc/functions/functions.php`) |
| `wp_ajax_*` / `wp_ajax_nopriv_*` | see architecture §7 (nonce/capability state post-P0-2) | `inc/functions/main.php`, `inc/frontend/main.php`, `inc/admin/main.php`, `functions.php` |
| `ct_hourly_cron` | `ct_order_remove_pending_order` | `inc/functions/functions.php` (registered in `inc/functions/main.php`; works in WP-Cron) |
| `ct_order_conf_mail_not_sent` | `ct_order_conf_send_mail` | `inc/frontend/main.php` |
| `ct_order_deposit_payment_not_paid` | `ct_order_deposit_payment_not_paid` | `inc/frontend/main.php` |
| `admin_notices` | `ct_admin_notice` | `inc/admin/main.php` |
| `pre_site_transient_update_*`, `site_transient_update_*`, `wp_get_update_data` | `remove_update_notifications` | `functions.php` — scoped to `akismet`, `sliderpro`, `js_composer` only |
| `wp_footer` / `wp_enqueue_scripts` | `ct_inline_script` (wp_add_inline_script, P3-3), `ct_enqueue_scripts`, `ct_load_custom_styles` (priority 99, wp_add_inline_style, P3-3) | `template-functions.php`, `custom_style.php` |
| `body_class` | `ct_body_class` | `template-functions.php` |
| `rwmb_google_maps_url` | `ct_google_map_url` | `inc/functions/main.php` |
| `post_type_link` | `ct_update_rooms_url` | `inc/functions/main.php` |
| `authenticate` (prio 1) | `ct_authenticate` | `template-functions.php` — returns `null` when no redirect (benign at prio 1) |
| `user_register` | **`ct_user_register` — hook is commented out** (`functions.php:89`) → function never runs | `template-functions.php:1706` |
| `login_redirect` | `custom_login_redirect` | `functions.php` |
| `register_form` / `registration_errors` | captcha functions | `functions.php` |
| `wp_ajax_get_review_rating_fields` | `ct_ajax_get_review_rating_fields` | `inc/admin/main.php` |
| `admin_init` (10) / `after_switch_theme` | `ct_create_extra_tables` (dbDelta, `CT_DB_VERSION` gate) | `inc/functions/db.php` |
| `admin_init` (20) / `after_switch_theme` (20) | `ct_run_db_migrations` (ordered ALTERs, `CT_DB_SCHEMA_VERSION` gate + transient lock) | `inc/functions/db.php` |
| WooCommerce hooks (`woocommerce_*`, `add_to_cart`, `checkout_order_processed`) | `ct_*` | `inc/woocommerce/woocommerce.php` |

---

## 5. Data-flow chains (who reads what)

### 5.1 Price → cart → order (highest-risk chain)
```
single-hotel.php / single-tour.php  (server-side price preview)
  └─ JS posts: uid, hotel/tour id, dates, rooms/adults/kids, add-on qty
       └─ ct_{hotel,tour}_update_cart  [nonce hotel_update_cart / tour_update_cart]
            └─ ct_{hotel,tour}_recalc_cart()  ← ignores posted price/total/deposit
                 └─ CT_Hotel_Cart::set($uid, $cart_data)  → $_SESSION['cart'][$uid]
                      └─ cart/checkout templates call recalc again at render
                           └─ submit handlers call recalc again before insert
                                └─ inc/lib/payment/main.php ct_process_payment()
                                     └─ CT_PayPal::PPHttpPost()
                                └─ ct_order_send_email() → ct_order_send_email()
```
The authoritative total is built from room/tour metadata and `wp_ct_add_services` only; `ct_round_price_amount()` rounds line/grand totals and `ct_calc_deposit_price()` derives the deposit from the rounded total.
**Second entry point (payment retry) — P0-3 (secured), extended in P2-1a:** `ct_*_submit_booking` retry requires
the card branch (`$is_cc`: explicit `payment_info=cc`, or `payment_method=visa_card` while
`ct_is_payment_enabled()`), `checkout` nonce, and `booking_no` + `pin_code` (loaded via `CT_Hotel_Order`),
validates `post_type`/status/deposit, cross-checks `order_id` if present, and never trusts posted amounts/order
id alone. Templates store credentials on failed CC responses.

**P2-1a booking contract (2026-10-29):**
- Both submit handlers run `ct_endpoint_honeypot_ok()` (`ct_hp`) and `ct_endpoint_rate_limit(..., 10, 600)`.
- `payment_info` is derived server-side (`$is_cc`); a new order is only charged when a deposit price exists,
  otherwise it follows the old "no immediate charge" success path.
- The checkout form posts `card_number`/`expire_month`/`expire_year`/`ccv`; `ct_normalize_card_post()` maps
  them to `billing_credircard`/`billing_expdatemonth`/`billing_expdateyear`/`billing_ccvnumber` and
  `ct_credit_card_type_from_number()` derives `billing_cardtype` (Visa/MasterCard/Amex/Discover) — both in
  `inc/lib/payment/main.php`, called from the `if ($is_cc)` block before the validators and again in the
  retry branch before the gateway call.
- Required fields: `first_name`, `last_name`, `email`, `phone`, `address1`, `city`, `zip`, `payment_method`
  + `is_email()` — same list as the jQuery rules in both checkout templates.
- `booking_no` = `wp_rand(100000,999999)` . latest order id; `pin_code` = `wp_rand(100000,999999)`.
  Confirmation lookups (`templates/*/thankyou.php`) are throttled at 20 / 10 min / IP and the pages send
  `Referrer-Policy: no-referrer` (`inc/frontend/main.php`, `template_redirect`).

**P2-2 schema contract (2026-10-29):**
- Engine/charset: all 11 theme tables (`wp_ct_*` + `wp_airports`) are InnoDB, utf8mb4 with
  `$wpdb->get_charset_collate()` (here `utf8mb4_unicode_520_ci`). Converted TEXT columns are `mediumtext`.
- Dates: `wp_ct_order.date_from/date_to`, `wp_ct_tour_bookings.tour_date`, `wp_ct_hotel_vacancies.date_from/to`
  are `DEFAULT NULL`; `0000-00-00` is no longer valid. **Every date written to these tables must go through
  `ct_normalize_db_date()`** (empty/invalid -> `null`). Tour orders store `date_to = NULL`; hotel orders store both
  dates. Readers must use `empty()`/`! empty()` or an explicit NULL check - never `'0000-00-00'` string
  comparisons - before `strtotime()`/`DateTime` (`ct_ajax_submit_review`, thank-you/invoice templates,
  `ct_order_remove_pending_order`, admin tables).
- `wp_ct_reviews.reviewer_ip` is `varchar(45)`; `ct_endpoint_review_ip()` stores canonical IPv4/IPv6
  (`inet_pton`/`inet_ntop`) and returns `''` for invalid input.
- Indexes: order lookups by booking pair use `booking_lookup (booking_no,pin_code)`; admin/status queries use
  `status_created (status,created)`; joins use `order_id` on the three booking tables; review queries use
  `post_status (post_id,status)`; airport search uses `wp_airports.city(191)`.
- Migration: `ct_create_extra_tables()` (dbDelta, `CT_DB_VERSION`) and `ct_run_db_migrations()`
  (`CT_DB_SCHEMA_VERSION`, ordered/idempotent, 10-min transient lock) run on `admin_init` and
  `after_switch_theme` **only** - never on front-end requests. After deploying schema changes, load any
  wp-admin page once and confirm `ct_db_schema_version` equals `CT_DB_SCHEMA_VERSION`; a failed run retries on
  the next admin request after the lock expires.
- Any new INSERT/UPDATE of order/vacancy/schedule dates must be mirrored in the admin panels and handlers listed
  in `changelog.md` P2-2; any new date read must handle `null`.
- Vacancy rows written by `ct_hotel_vacancy_save_action()` keep the existing open-ended default:
  an empty `date_to` becomes `9999-12-31`, not `null` (the column accepts both).

**P2-3 `$wpdb` contract (2026-10-29):**
- Use `ct_db_data_formats( $data, $int_fields, $float_fields )` for new `$wpdb->insert/update/delete` calls; order
  data uses `ct_order_insert_formats()`. Never rely on `$wpdb` guessing formats, and never use `esc_sql()` as an
  escaping substitute - use `$wpdb->prepare()`/formats and cast IDs with `absint()`.
- Use the `$wpdb` table properties (`$wpdb->posts`, `$wpdb->users`, `$wpdb->terms`, `$wpdb->term_taxonomy`, ...)
  instead of `$wpdb->prefix . '...'`; the theme table constants remain the prefix-based definitions in
  `functions.php`.
- Admin list tables: bulk selection is read from `$_REQUEST` (forms submit POST), and a valid
  `bulk-{$plural}` nonce is mandatory for every bulk action. A bulk action that changes rows ends with
  `wp_safe_redirect()` + `exit`; row delete links carry their own nonce and use `check_admin_referer()`.
- Sort input must be a string column accepted by `sanitize_sql_orderby()` plus `ASC`/`DESC` only; pagination uses
  `absint()`. Filters are prepared fragments, not concatenated strings. `SHOW TABLES LIKE` is only allowed in the
  guarded `ct_db_table_exists()` helper; `SQL_CALC_FOUND_ROWS` is not used in included code.

**P2-5 session/currency contract (2026-10-29):**
- The PHP session starts **only** through `ct_start_session()` on `init` priority 1 (`functions.php`); never call
  `session_start()` at file scope or before `init`. The function returns false (no session) on WP-Cron requests,
  when sessions are disabled, or when headers were already sent. Do not add a second starter; use the function.
- The session cookie path follows the site URL: `ct_get_site_cookie_path()` returns `COOKIEPATH` (WordPress derives
  it from the `home` option) and falls back to the `home_url()` path. A subdirectory install gets `/wordpress/`, a
  domain-root install gets `/`; never hard-code the subdirectory. The domain is `COOKIE_DOMAIN` when set (host-only
  otherwise). Both cookie helpers are shared with the `selected_currency` cookie. Flags: `HttpOnly`, `SameSite=Lax`,
  and `Secure` only on HTTPS. Code that needs `$_SESSION` must still treat it as optional (the cart is lost if a
  session cannot start; `ct_start_session()` never suppresses errors).
- Currency rates resolve through `ct_get_currency_exchange_rate( $from, $to )` in this order:
  `ct_currency_exchange_rate` filter → `ct_currency_rates` transient → `wp_ct_currencies.exchange_rate`
  (default-currency base only) → opt-in remote (`ct_currency_remote_rates_enabled`, off by default; provider
  filter `ct_currency_remote_provider`). No rate returns `1.0` - never `0`.
- Multi-currency sites must keep an `exchange_rate` row per enabled currency in **wp-admin → Currencies** (the
  `site_currencies` option is only an enable flag list). Call `ct_flush_currency_rates_cache()` after any direct
  write to `wp_ct_currencies`; the admin save/delete handlers already do.
- `selected_currency` from `$_GET`/`$_COOKIE`/user meta must pass `sanitize_key()` and exist in
  `ct_get_enabled_currencies()`; invalid values fall back to `ct_get_def_currency()`. Any new currency input must
  follow the same validation.

**P2-4 cron contract (2026-10-29):**
- `ct_hourly_cron` is owned by the theme and must exist exactly once. `ct_schedule_hourly_cron()` runs on `init`
  (and from `after_switch_theme`), creates the event when missing and removes duplicates, keeping the earliest run.
  Never call `wp_schedule_event( 'ct_hourly_cron' )` directly without that guard.
- Order timestamps are **site time**: every `created`/`updated` write uses `current_time( 'mysql' )`, and the cron
  cutoff uses `wp_date( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS )`. Do not mix `date()` (server timezone)
  into order date writes.
- Cron jobs must guard `ct_db_table_exists()` before touching theme tables: schema DDL runs on `admin_init` /
  `after_switch_theme`, so a cron run can precede table creation.

**P0-4 review contract (2026-10-24):**
- Hotel row keys are normalized collision-safe: `1` and `"01"` both survive; the later row gets the next free integer key.
- Signed counts: negative rooms/adults/kids return `WP_Error`; negative child ages clamp to `0`; service qty `< 1` is skipped, `> 999` is rejected.
- Tour person maps use `ct_sanitize_booking_people()`/`ct_sum_booking_people()`: numeric keys are preserved, negative keys cannot alias allowed keys, and negative counts clamp to `0`.
- Tour WooCommerce `_ct_booking_info` stores scalar `adults`/`kids`; the bridge and displays normalize legacy keyed maps with `ct_sum_booking_people()`.
- `templates/hotel/cart.php` summary room count sums every row, not just the first.

Any change to price fields must be mirrored in: both `ajax.php`, `ct_hotel_recalc_cart()` / `ct_tour_recalc_cart()`, `ct_round_price_amount()` / `ct_calc_deposit_price()`, both `cart.php`/`checkout.php`, `class.order.php`, `class.cart.php`, `ct_price()`, `ct_hotel_calc_room_price()`, `ct_tour_calc_tour_price()`, admin order list tables, both confirmation e-mails, `templates/invoice.php`, and the WooCommerce bridge (`ct_add_new_booking_order`).

### 5.2 Order e-mail
```
ct_order_send_email(booking_no,pin)
  ├─ new CT_Hotel_Order(booking_no,pin) → get_order_info()
  ├─ get_post_type(post_id) → hotel|tour
  └─ ct_{hotel,tour}_generate_conf_mail($order,$type)
       └─ inc/functions/template-functions.php? (mail templates) + ct_send_mail()
```
Affected by: order schema, `CT_Hotel_Order`, `ct_price`, currency, templates in `templates/…/thankyou.php`.

### 5.3 Currency
```
ct_init_currency() (get_header)
  ├─ session/cookie selected currency (validated against site_currencies)
  ├─ ct_get_user_currency() → $ct_currencies (currency.php)
  └─ ct_currency_converter( 1, default, user )
       └─ ct_get_currency_exchange_rate()
            ├─ ct_currency_exchange_rate filter
            ├─ ct_currency_rates transient
            ├─ wp_ct_currencies.exchange_rate (admin)
            └─ opt-in remote (ct_currency_remote_rates_enabled, default off)
ct_price($amount,…) ← called by nearly every template/admin list
```

### 5.4 Search
```
home_*_search_form.php / sidebar widgets
  └─ AJAX → get_frontend_{hotel,tour}_functions()
       └─ archive-hotel.php / archive-tour.php → ct_{hotel,tour}_get_search_result()
            └─ templates/{hotel,tour}/loop-*.php
```
`get_districts_byparent` / `filterByCountryId` / `get_tour_type_cities` / `ct_airports_search` / `get_visa_cities` feed the dependent dropdowns in both search forms and the shortcode search container.

**P0-1 contract (post-change):** `ct_hotel_get_search_result()` / `ct_hotel_get_search_result_count()` / `ct_tour_get_search_result()` / `ct_tour_get_search_result_count()` no longer use `extract($args)`. Callers may still pass the same keys, but values are normalised inside:
- `s` / `term` / `order` → `sanitize_text_field`, `order_by`/`by` → `sanitize_key`, dates → `sanitize_text_field` + `ct_strtotime` validation (invalid dates become empty);
- `district`, `star_filter`, `rating_filter`, `price_filter`, `facility_filter`, `tour_type`, `tour_city` → arrays of `absint` (non-numeric entries are dropped);
- `rooms`/`adults`/`kids`/`last_no`/`per_page` → `absint` (`rooms` clamped to ≥ 1).
Any new caller must provide integer term IDs, not slugs, for the filters. Dropdown handlers (`get_districts_byparent`, `filterByCountryId`, `get_tour_type_cities`, `get_visa_cities`) accept only integer parent IDs. `page.php`, `archive-hotel.php`, `single-hotel.php`, `templates/hotel/cart.php`, `CT_Hotel_Order`, the WC bridge and the WooCommerce e-mail overrides now bind every request/order value.

**P0-2 contract (post-change):** every theme `admin-ajax.php` request made through jQuery automatically carries `nonce` for action **`ct_ajax`**.
- Front end: `ct_theme_script` localizes `ct_ajax_nonce` and registers a `jQuery(document).ajaxSend` hook that appends `nonce` only if the request has none. This covers `functions(.min).js`, `footer(.min).js`, inline archive/search/checkout templates, review widgets and `assets/validate.js`. New front-end AJAX calls must keep using jQuery (`$.ajax`/`$.post`) or send `nonce: ct_ajax_nonce` manually.
- Admin: the same helper is attached to `ct_admin_hotel_admin_js`, `ct_admin_vacancy_script`, `ct_admin_hotel_script`, `ct_admin_tour_script`; inline `get_review_rating_fields` and `sack` sidebar calls send the nonce explicitly.
- Handlers: read/public endpoints call `check_ajax_referer('ct_ajax', 'nonce')`; `add_to_wishlist` uses `wp_verify_nonce(..., 'ct_ajax')` + JSON error; admin handlers additionally require `edit_posts` (hotel/room/review) or `manage_options` (sidebars). Existing endpoint-specific nonces (`hotel_update_cart`, `tour_update_cart`, `checkout`, `ajax_mini_cart`, `post-{id}`) are unchanged and must **not** be replaced with `ct_ajax`.
- Any new AJAX action must either add `check_ajax_referer('ct_ajax', 'nonce')` (plus a capability for admin-only code) or use its own dedicated nonce, and must be exercised through the central hook or pass `nonce` explicitly.
- Excluded from P0-2: `inc/admin/importer/importer.php` (`ct_import_*` / `ct_reset_*`) is the vendor importer bundle. It remains unprotected and is flagged in `verification.md §6`.

**P3-3 asset contract (2026-11-02):** theme-option CSS/JS must go through `ct_sanitize_inline_css()` /
`ct_sanitize_inline_js()` and `wp_add_inline_style('ct_style_main', …)` / `wp_add_inline_script('ct_theme_script', …)`.
Do not print raw option CSS/JS in templates or re-add a global `<style>`/`<script>` block for theme options.

**P3-4 i18n/escaping contract (2026-11-03):** all theme-owned translation calls use the `citytours` domain; the
`ct-booking` plugin's own strings stay in `ct-booking`. Do not introduce `ct`, `trav`, `robin` or other legacy
domains. `header.php` must remain a BOM-free `<?php` file (no output before `<!DOCTYPE html>`). New template output
uses `esc_html()`/`esc_attr()`/`esc_url()`/`wp_kses_post()` as appropriate; ordinary headings use
`esc_html( get_the_title() )` (P3-5c). The P3-5d serialized DB/meta paths use `is_serialized()` +
`@unserialize(..., array( 'allowed_classes' => false ))` with an array fallback; do not add a new bare
`unserialize()`.

---

## 6. Impact Matrix — **mandatory re-review after each change**

| If you change… | You must also review / update |
|---|---|
| `functions.php` | every template (it is global), `header.php`, `footer.php`, session-dependent AJAX, captcha flows, `inc/functions/main.php` hook registrations, update/sql_mode behaviour |
| **`ct-booking` plugin (external)** | CPT/taxonomy assumptions in `archive-*.php`, `single-*.php`, `inc/functions/metaboxes.php`, search SQL, `ct_template_chooser`, `ct_update_rooms_url`, all `post_type` checks |
| `inc/functions/template-functions.php` | all root templates (`header.php`, `footer.php`, archives, singles), `inc/frontend/*` (use `ct_get_template`), shortcode output, admin scripts |
| `inc/functions/functions.php` | search forms, sidebar widgets, `archive-hotel.php`, `archive-tour.php`, `archive-visa.php`, shortcode search container, review AJAX |
| `inc/functions/currency.php` | every price display, cart/checkout/thankyou/invoice, admin order tables, e-mails, `inc/woocommerce/woocommerce.php` |
| `inc/functions/db.php` / schema | `class.order.php`, `class.cart.php`, admin list tables, `ct_tour_submit_booking`, `ct_order_default_order_data`, importer/demo content, uninstall + **P2-2 schema contract (dates NULL, InnoDB/utf8mb4, migration runbook) in §5.1** |
| `custom-post-types.php` / metaboxes | `single-hotel.php`, `single-tour.php`, `single-visa.php`, archives, admin columns, importer |
| `inc/frontend/hotel/functions.php` | `archive-hotel.php`, `single-hotel.php`, `templates/hotel/*`, hotel e-mail templates, `ct_hotel_average_price` consumers |
| `inc/frontend/hotel/ajax.php` | `templates/hotel/cart.php`, `checkout.php`, `thankyou.php`, `templates/cart.php`, JS in `js/` and inline `single-hotel.php`, WC bridge |
| `inc/frontend/tour/*` | `archive-tour.php`, `single-tour.php`, `templates/tour/*`, `templates/cart.php`, tour e-mail, WC bridge |
| `CT_Hotel_Cart` / `CT_Hotel_Order` | both hotel+tour AJAX, both cart/checkout/thankyou, `templates/cart.php`, `invoice.php`, `inc/woocommerce/woocommerce.php`, admin order panels |
| `inc/lib/payment/*` | both `checkout.php`, `thankyou.php`, order status writes, IPN/return handlers, admin order status display |
| `inc/woocommerce/woocommerce.php` | `woocommerce/` template overrides, `templates/*/cart.php`, product meta boxes, order status flow |
| `header.php` / `footer.php` | every template, `custom_style.php`, `ct_inline_script`, menus, currency/cart |
| any `assets/*.php` | `contact.php`, `templates/*` review forms, newsletter widget, captcha |
| `simple-php-captcha.php` | `contact.php`, `functions.php` (registration captcha), `templates/template-login.php`, `$_SESSION['captcha']` consumers |
| `inc/admin/*` | admin menu slugs, order data writes, e-mail triggers, `CT_*_List_Table` columns, capabilities |

---

## 7. Cross-cutting globals

| Global | Producers | Consumers |
|---|---|---|
| `$ct_options` | Redux `config.php` on admin/Customizer/custom-styles; `functions.php` `get_option()` fallback on normal front-end | header, footer, custom_style, search forms, maps, currency, metabox defaults, shortcodes, widgets |
| `$ct_currencies` | `currency.php` | `ct_price`, admin currencies panel |
| `$_SESSION['cart']` | `CT_Hotel_Cart`, `ct_set_cart` | cart/checkout templates, WC bridge |
| `$_SESSION['_CAPTCHA']`, `$_SESSION['captcha']` | `simple-php-captcha.php`, `functions.php` | `contact.php`, registration, review endpoints |
| `$wpdb` | WP | all raw SQL sites (see plan P0-1) |
| `$post`, `$wp_query` | WP | `ct_show404` replaces the query for a custom 404 page and `ct_restore_404_query` restores the originals on `shutdown` |

---

## 8. Duplicate / orphan registry

**Deleted 2026-10-30 (P3-1 safe group, user-approved):** `inc/core/*` (4 files; directory removed),
`inc/admin/hotel/2vacancies-admin-panel.php`, `inc/frontend/custom_style_1.php`, `css/archive-hotel.php`,
`templates/loop-list_old.php`, `single-tour.php.bak`, `js/infobox - Copy.js`, `js/infobox.min - Copy.js`,
`autofill.zip`, `error_log`, `inc/functions/widget-tag-cloud.php`. Backup/manifest:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p31_safe_backup_20261030`. Pre-delete grep found no live references;
lint (177 files) and both 14-URL sweeps are unchanged. The commented `require` lines that pointed at the deleted
`inc/core`/`widget-tag-cloud` files remain per D11.

**Still registered (not deleted):**

| Path | Evidence | Action |
|---|---|---|
| `ct_user_register` | **defined but never hooked** - `add_action('user_register', 'ct_user_register')` is commented; decision **D8: leave as-is** | not a deletion candidate |
| `inc/plugins/*.zip` | 142–922 byte placeholder zips | keep (TGM references) — verify first |

**P3-5a removed artifacts (2026-11-04):**

| Path | Evidence | Status |
|---|---|---|
| `assets/error_log` (1.48 MB) | legacy production log; HTTP 200 before removal | **removed; now 404** |
| `inc/admin/hotel/vacancies-admin-panel.php.bak` | stale executable backup; no references | **removed; now 404** |

**Deleted 2026-10-30 (P3-1 remnants, option 1):** `twitter/index.php`, `twitter/lib/tmhOAuth.php`,
`twitter/lib/tmhUtilities.php` (directory removed), `Ali/Helper.php` (its `include` in `utility-functions.php`
removed first; directory removed), and the `ct_wp_title` / `ct_wp_title_old` functions in
`inc/functions/template-functions.php`. Backup/manifest:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_p31_remnants_backup_20261030`. Lint is now **173** files, 0 failures
on 8.3.14/8.4.0; sweeps unchanged; DB unchanged. **Security:** `twitter/index.php` held hardcoded Twitter
credentials - revoke/rotate them. `utility-functions.php` still defines the uncalled `customPagination()` /
`customLog()` (future cleanup, not approved).

**Audit correction (2026-10-30):** the deleted "duplicates" (`2vacancies`, `custom_style_1`, `loop-list_old`,
`css/archive-hotel.php`) were stale copies, not byte-identical; only the two `js` copies were byte-identical. The
deletion rationale is "never included/referenced".

---

## 9. Vendor boundary (never edit, recorded exceptions only)

**External plugin (never edit unless under an approved CB task):** `wp-content/plugins/ct-booking/**`
(active **1.2.1** local hardening fork of upstream 1.2). Required dependency, not vendored in the theme.
The theme still bundles upstream **1.2** in `inc/plugins/ct-booking.zip`; **CB-5 (2026-11-11)** synced it to the
live **1.2.1** build and bumped the TGM requirement, so a reinstall no longer regresses CB-1/CB-3.

**Vendored in-theme (never edit):** `inc/lib/redux-framework/**`, `inc/lib/meta-box/**`, `inc/lib/tax-meta-class/**`, `inc/lib/class-tgm-plugin-activation.php`, `inc/admin/importer/**`, `inc/js_composer/**`, `rev-slider-files/**`, `rs-plugin/**`, `layerslider/**`.
Upgrade project for these is **separate** (approved direction). The **only** edit exceptions are P1-6a
(Theme Options fatal, 2026-11-08) and the owner-requested **RDX compatibility pass** on
`ReduxCore/**` + `redux-framework/config.php` (plan §7b, 2026-11-11); upgrades stay out of scope.

Calls into them that we *do* own and may need to change:
- Redux: `$ct_options` reads, `config.php` (vendor), `ct_remove_redux_menu`.

**Known vendor defects (P1-6, 2026-10-27; re-baselined 2026-11-11) - PHP 8.2/8.4 items fixed under RDX-1/RDX-3:**
- **Fixed (RDX-1/RDX-3):** the **34** implicit-nullable constructor deprecations, the **10** framework/extension
  dynamic properties, every field-class `$parent/$field/$value`, the **20** validation-class
  `$parent/$field/$value/$current/$error/$warning` properties, and
  `ReduxFramework::$no_output/$no_panel_section/$wp_data`; `field_checkbox.php` no longer emits
  `Array to string conversion`. Final lint is **104/104** on PHP 8.3.14 and 8.4.0; save/defaults/import-export
  log deltas contain **0** Redux warnings/notices/deprecations/uncaught (verification 19.3/19.4).
- **Fixed (RDX-4 phases 1-6, 2026-11-13/16):** the WooCommerce Cart section had no explicit `id`; its localized
  title sanitized to `''`, so `Redux::processFieldsArray()` dropped all four Cart fields. `config.php` now sets
  `'id' => 'cart'`; the four fields register with `section_id=cart`. Phase 2 also added explicit IDs for
  `woocommerceintegration`, `shop` and `singleproduct`, matching the previously derived values; the
  WooCommerce-stub section tree is byte-identical. Phase 3 registered the four settings the theme already read:
  `header_content`, `fix_ex_rate`, `visa_permalink` and `product_header_content`; no option key was written.
  Phase 4 corrected the invalid `cs_pos` default to `right_space`, matching the live value. Phase 5 fixed the
  `map_api_key` textdomain (`trav` -> `citytours`). Phase 6 scoped `get_pages()` and the currency option query to
  Theme Options, `customize.php` and Customizer ajax via `ct_options_fields_needed()`, saving **1** net query on
  every other admin request. The owner decided to retain all no-op fields; phases 1-6 were **approved
  2026-11-16**. **CSS-1 (2026-11-16)** closed the last item: the owner-reviewed 871 B payload was migrated from
  `custom_css[citytours` to `custom_css`. Full report:
  `agent_docs/rdx4-config-alignment.md`; evidence `verification.md` 19.7-19.11, 19.14 and 19.16.
- **Fixed (TDX-2, 2026-11-16):** the three `map_api_key` Theme Options strings now have Arabic translations in the
  theme `languages/ar.po`/`ar.mo` (27 -> 30 entries) and in the live language pack
  `wp-content/languages/themes/citytours-ar.po`/`.mo` (536 -> 539 entries). WordPress 7.1 loads the language pack
  before the theme MO, so both were updated; an authenticated Theme Options render shows the Arabic title,
  subtitle and description (verification 19.15).
- **Fixed (TD-1, 2026-11-15):** `config.php`'s include-time `__()` calls no longer trigger
  `_load_textdomain_just_in_time`. `functions.php` loads the `citytours` textdomain and registers the nav menus
  in `ct_setup_theme()` on `after_setup_theme` priority **0**, then includes `config.php` on priority **1**;
  Redux `createRedux` stays on priority **10**. `inc/functions/taxonomy-meta.php` now registers its labels from
  `ct_taxonomy_meta_init()` on `init` priority **1** instead of at file scope. Front/admin verifiers report **0**
  textdomain warnings and the visible 851-byte notice is gone from every front-end page (verification 19.12).
- `config.php` also calls `get_pages()` and registers ~50 sections on every request. **RDX-2 (2026-11-12)** now
  keeps that work behind admin/Customizer/custom-styles and bootstraps `$GLOBALS['ct_options']` from
  `get_option()` on the normal front-end path. **RDX-4 phase 6 (2026-11-16)** now builds `$options_pages` and the
  currency option list only on Theme Options, `customize.php` and Customizer ajax, so other admin requests no
  longer run `get_pages()` or the currency-table query (net **-1** query; the page query used to prime the core
  privacy-page lookup). Section registration and the `wp-admin/includes/plugin.php` include are unchanged.
- **Fixed (TDX-1, 2026-11-15):** the Customizer extension used to create
  `ReduxFramework_extension_customizer::$controls` dynamically at
  `inc/extensions/customizer/extension_customizer.php:561`. The class now declares `private $controls = array();`,
  so authenticated `wp-admin/customize.php` no longer emits
  `Creation of dynamic property ...::$controls is deprecated` in the HTML or in `php_error.log` (verification
  19.13). Redux **3.5.7.10** is unchanged.
- Meta Box: `rwmb_*` filters, `ct_*_register_meta_boxes`, `ct_save_*_data` handlers.
- Tax Meta: the two `require_once ... Tax-meta-class.php` in `single-hotel.php` and `single-tour.php`.
- TGM: `ct_register_required_plugins`.
- VC: `inc/js_composer/init.php` + shortcode registration.

---

## 10. WooCommerce boundary (optional / dev-only) — P1-7, 2026-10-27 (revised after WC activation)

WooCommerce **is installed but inactive in the local test copy** (re-checked 2026-11-11; it is **not a production
dependency**). The storefront was launched and 5 demo products were created on 2026-10-27; the theme integration
switch (`enable_woocommerce_integration`) remains **off**, so the hotel/tour booking flow is still the theme's own.
Because WooCommerce is inactive, its 20 Theme Options fields are not rendered and a normal Redux save drops their
stored keys (RDX-3, verification 19.4).
WooCommerce templates under `woocommerce/**` are outside the P0-P3 edit scope.

| Surface | Where | Guard / status |
|---|---|---|
| Load of `inc/woocommerce/woocommerce.php` | `functions.php:36` | unconditional, but every `woocommerce_*` hook registration is inside `if ( class_exists( 'WooCommerce' ) )` |
| Integration switch | `ct_is_woocommerce_integration_enabled()` | option `enable_woocommerce_integration` **and** `class_exists('WooCommerce')`; used by 14 call sites; **false** on this site |
| Cart AJAX bridge | `ct_add_hotel_to_woo_cart` (`inc/frontend/hotel/ajax.php`), `ct_add_tour_to_woo_cart` (`inc/frontend/tour/ajax.php`) | **fixed in P1-7**: nonce check + `ct_is_woocommerce_integration_enabled()` + `empty( WC()->cart )` guard before any `WC()` call (previously a 500 fatal when WC was absent) |
| Cart nonce failure | same two handlers + `ct_hotel_update_cart` / `ct_tour_update_cart` | **P3-5b**: missing/non-string/invalid `_wpnonce` returns JSON `success:0`; valid nonce path unchanged; no `print`/`exit` (ABSPATH guard unchanged) |
| Product creation | `ct_create_hotel_product()` / `ct_create_tour_product()` | only called from the two guarded handlers; writes `product` posts + `_ct_*` meta |
| Booking → order bridge | `ct_add_new_booking_order()`, `ct_change_order_status_as_completed()`, `ct_clear_cart_info()` | hooked only when the integration switch is on (`ct_compatible_with_woocommerce()`) — currently **not hooked** |
| Product data panels | `ct_hotel_options_product_tab_content()` | reads `_ct_booking_info` / `_ct_add_service`; normalised in P1-7; not hooked while the switch is off; prints both Hotel and Tour panels |
| Cart item data | `ct_woocommerce_extra_booking_info()` (`woocommerce_get_item_data`) | reads `_ct_booking_info`; normalised in P1-7 |
| E-mails | `woocommerce/emails/email-order-details.php`, `woocommerce/emails/plain/email-order-details.php` | query `wp_ct_order` by `other = order_number`; missing row skipped; renders clean against HPOS order #214 |
| Templates | `woocommerce/**` (53 PHP files) | only loaded by WC's template loader; **43 older** than 11.2.1 (e.g. `cart/cart.php` 3.3.0 vs 11.2.0, `emails/email-order-details.php` 3.3.1 vs 11.2.0). The live cart/checkout pages are **block** pages, so `cart/*` + `checkout/*` overrides are unused |
| Currency | `ct_return_woocommerce_currency()` filter `ct_def_currency` | hooked only when the integration is on |
| Store settings | `woocommerce_coming_soon=no`, `woocommerce_cod_settings` enabled, `woocommerce_default_country=US:CA`, currency USD | coming-soon **was** on and hid the storefront from guests; COD was the only gateway added |

**WC defects deliberately left in place (need a decision):**
- `add_action( 'plugins_loaded', 'ct_register_simple_hotel_tour_product_type' )` at
  `inc/woocommerce/woocommerce.php:78` is registered from `init`/`admin_init` - `plugins_loaded` has already
  fired, so it never runs (`has_action(...) === false`, verified with WC active). `WC_Product_Hotel` /
  `WC_Product_Tour` are therefore never declared, and there is no `woocommerce_product_class` filter.
  `WC_Product_Factory` maps `simple_hotel` to `WC_Product_Simple_hotel`, so a declared class would not be
  picked up without the filter. There is also **no** `woocommerce_simple_hotel_add_to_cart` /
  `woocommerce_simple_tour_add_to_cart` action (WC renders the single add-to-cart form through
  `do_action( 'woocommerce_' . $product->get_type() . '_add_to_cart' )`).
  **Consequence proven live:** `WC_Product_Query::get_default_query_vars()` sets
  `'type' => array_keys( wc_get_product_types() )` (`includes/class-wc-product-query.php:31`), and the theme
  only adds its types to `product_type_selector` when the integration switch is on — so products with
  `simple_hotel`/`simple_tour` are invisible in `wc_get_products()`, the shop, REST and blocks
  (5 published, `wc_get_products()` returned 3). The demo products were re-typed `simple`.
- HPOS (`custom_order_tables`) compatibility is not declared although HPOS is **on** for this install.
  Order, thank-you and e-mail templates were rendered against an HPOS order with 0 issues.
- `new WC_Order( $order_id )` (3 sites) and `$item['product_id']` array access are kept: `WC_Order_Item`
  still implements `ArrayAccess` upstream; both are style deprecations only.

