# CityTours — Agent Handbook

> Entry point for anyone (human or agent) working on the `citytours` theme.
> Keep this file short: details live in the linked documents.

---

## 1. What this project is

- **Theme:** `citytours` 2.5.4 (legacy, **173** in-scope PHP files after the P3-1 deletions), PHP 8.3 minimum, WordPress 7.1, MySQL 5.5.5+.
- **Production model:** theme + **`ct-booking` 1.2.1** plugin, **direct booking** (booking request → order in
  `wp_ct_order` → confirmation e-mail). WooCommerce is **not** part of production; the theme's WC integration
  switch (`enable_woocommerce_integration`) stays **off** and WC support is optional/dev-only.
- **Site under test:** `http://localhost/wordpress/` (WAMP, Apache 2.4.62, PHP 8.3.14 / 8.4.0).
- **No git repository.** Changes are file-level; rollback notes live in `changelog.md`.

## 2. Document index

| File | Contents |
|---|---|
| `architecture.md` | Runtime flow, template hierarchy, admin panels, data model |
| `dependency_map.md` | File load graph, **§0.1 `ct-booking` contract**, impact matrix, vendor boundary |
| `plan.md` | Authoritative task list (P0 security → P1 compatibility → P2 modernisation → P3 cleanup → **CB `ct-booking` hardening** → **RDX bundled ReduxCore compatibility**) |
| `changelog.md` | Every applied change: file, reason, verification, rollback |
| `verification.md` | Evidence per task (lint, HTTP, probes, WP_DEBUG sweeps) and the final security scan (§7) |
| `rdx4-config-alignment.md` | RDX-4 `config.php` ↔ `$ct_options` alignment report: inventory, Cart-section field loss, no-op/missing fields, defaults, orphan keys, load-time queries; **phases 1-6 applied 2026-11-13/16 (WooCommerce IDs, four missing-read settings, `cs_pos` default, map textdomain, field-option query scoping); no-op fields retained by owner**. **TD-1 (2026-11-15)** additionally fixed the early `citytours` textdomain load order and taxonomy-meta init; **CSS-1 (2026-11-16)** migrated the reviewed orphan `custom_css` payload, closing the last RDX-4 item |
| `qa-checklist.md` | Manual front-end/admin acceptance checklist with local fixtures and known gaps |
| `schema_baseline.sql` / `schema_after_p011.sql` / `schema_after_p22.sql` | Theme table structure: P0-0 baseline, after P0-11, and after P2-2 (InnoDB/utf8mb4, NULL dates, new indexes) |

## 3. Ownership

| Area | Owner | Rule |
|---|---|---|
| Theme custom code (`inc/functions`, `inc/frontend`, `inc/admin`, root templates) | this project | may edit, one task at a time |
| `woocommerce/` template overrides | this project (optional) | **out of production scope**; do not treat WooCommerce as a production dependency |
| `agent_docs/**`, QA checklist, schema snapshots | this project | update after every approved task; internal storage only (owner excludes from production deployment) |
| `ct-booking` (`wp-content/plugins/ct-booking/**`) | local hardening fork (upstream 1.2) | **edit only under approved CB tasks**; backup, lint, verify and record rollback |
| Vendor bundles (`inc/lib/redux-framework`, `inc/lib/meta-box`, `inc/lib/tax-meta-class`, `inc/lib/class-tgm-plugin-activation.php`, `inc/admin/importer`, `inc/js_composer`) | upstream | **do not edit**; the 2026-11-08 Redux Theme Options fatal fix (P1-6a) and the 2026-11-11 owner-requested **ReduxCore compatibility pass** (plan §7b, RDX tasks) are the only recorded exceptions. Vendor **upgrades** remain out of scope |
| WordPress core / WooCommerce core | upstream | never edit |

## 4. `ct-booking` contract (the one hard dependency)

Registered on **`init` priority 2**, i.e. after the theme loads:

| Kind | Slugs | Condition |
|---|---|---|
| Post types | `hotel`, `room_type`, `tour`, `faq` | `faq` always; `hotel`/`room_type` if `disable_hotel` empty; `tour` if `disable_tour` empty |
| Taxonomies | `district`, `hotel_facility`, `tour_type`, `tour_facility`, `faq_cat` | same switches; `faq_cat` always |
| Not registered | `tour_district` | commented out upstream — not part of the contract |

Shared Redux options: `disable_hotel`, `disable_tour`, `hotel_permalink`, `tour_permalink`.

**Bundled installer note (2026-11-11):** TGM installs the plugin from `inc/plugins/ct-booking.zip`, which still
contained upstream **1.2** while the active fork is **1.2.1**. A delete/reinstall would have regressed the CB-1
rewrite flush and CB-3 PHP requirement. **CB-5 is complete (2026-11-11):** the zip now matches the live 1.2.1
plugin byte-for-byte (including Arabic translations) and TGM declares `1.2.1`.

**Booking engine is theme code, not plugin code:**
`ct_hotel_submit_booking` / `ct_tour_submit_booking` (`inc/frontend/{hotel,tour}/ajax.php`) → `CT_ORDER_TABLE`
(`wp_ct_order`) + `wp_ct_hotel_bookings` / `wp_ct_tour_bookings` → `ct_order_conf_send_mail()`
(`inc/frontend/main.php`) → cart / checkout / thank-you templates.

**Guards in place:** `ct_get_available_modules()` drops a module whose post type is missing after `wp_loaded`;
`ct_booking_missing_components()` + `ct_admin_notice()` warn administrators when the contract is broken
(P1-8). Do not "fix" a missing CPT by registering it in the theme.

**Final P0-P3 contract check (2026-11-04):** the table above matched the then-active `ct-booking` 1.2 plugin;
CB-3 later bumped the header to 1.2.1 and added `Requires PHP: 8.3` with no contract change. The theme still
registers only `visa`, `visa-category` and `state`. No theme file was changed to compensate for the plugin, and
the plugin directory was not edited by any P0-P3 task.

**CB-1/CB-1b rewrite hardening (2026-11-05):** both per-`init` `flush_rewrite_rules(false)` patterns are
replaced by signature-based flushes. The plugin uses `ct_booking_rewrite_signature` (`REWRITE_VERSION` +
`disable_hotel` / `disable_tour` / `hotel_permalink` / `tour_permalink`); the theme uses
`ct_theme_rewrite_signature` (`CT_VERSION` + `visa` / `visa-category` / `state` + `visa_permalink`). The
CPT/taxonomy contract is unchanged, and normal requests no longer regenerate `rewrite_rules`. **CB-2
(2026-11-05):** the room-type `show_in_menu` capability check now runs only when `is_admin()`; front-end
requests skip it and the admin submenu is unchanged. **CB-3 (2026-11-06):** the plugin header is now
`Version: 1.2.1` with `Requires PHP: 8.3`, and `REWRITE_VERSION` is synced to 1.2.1; no contract change.
**CB-4 (2026-11-06):** final verification only, no code change; the same contract and 353-rule set were
confirmed on PHP 8.3.14 + 8.4.0.

## 5. Runbook

```powershell
# lint (both supported versions)
C:\wamp64\bin\php\php8.3.14\php.exe -l inc\functions\functions.php
C:\wamp64\bin\php\php8.4.0\php.exe  -l inc\functions\functions.php   # xdebug DLL warning is harmless

# runtime sweep (14 front-end URLs, E_ALL, both PHP versions)
powershell -NoProfile -File C:\Users\mohan\AppData\Local\Temp\opencode\ct_p26_sweep.ps1 `
  -Php C:\wamp64\bin\php\php8.3.14\php.exe -Label 8.3.14
```

Reusable harnesses in `C:\Users\mohan\AppData\Local\Temp\opencode\`:
`ct_p16_prepend.php`, `ct_p16_render2.php` (URL renderer), `ct_p16_lint.ps1`, `ct_p26_sweep.ps1`,
`ct_p18_probe.php` (contract probe), `ct_p18_contract.php`, `ct_docs_check.ps1`,
`ct_p21_blog_probe.php` (`$wp_query` pollution), `ct_p21_rooms_probe.php` (room table), `ct_p21_async_probe.php`
(script strategy), `ct_p21a_fix_probe.php` (booking validation/mail/render), `ct_p21a_create_probe.php`
(full create + cleanup), `ct_p21a_card_probe.php` (card field mapping + retry response),
`ct_p21a_retry_probe.php` (retry branch with an intercepted gateway), `ct_p22_migrate_probe.php`
(dbDelta + ordered migration on the live DB), `ct_p22_upgrade_probe.php` (rehearsal on a copy of the
pre-migration dump), `ct_p22_fresh_probe.php` (fresh-install schema), `ct_p22_strict_probe.php` (strict-mode
tour booking), `ct_p22_verify.php` / `ct_p22_admin_sim.php` / `ct_p22_rerun_migration.php` /
`ct_p22_lookup_probe.php` / `ct_p22_ip_probe.php` (post-migration schema, admin routing, re-run, order lookup,
IP normalisation), `ct_p24_cron_probe.php` (single schedule/dedupe, site-time cutoff, prepared cleanup, missing
table), `ct_p25_probe.php` (session hook/cookie flags/guards, site-URL cookie path derivation + currency rate
resolution/cache/validation),
`ct_p25_missing_table.php` (currency helpers with the currencies table absent),
`ct_p25_captcha_http.php` (direct captcha PNG through the `init` session),
`ct_p26_probe.php` (29 assertions for `ct_show404()`/custom 404/default 404/query restore/null guards),
`ct_p26_sweep.ps1` (14-URL P2-6 sweep), `ct_p32_probe.php` (conditional-load matrix: front end, admin, admin-ajax,
cron, hotel/tour order screens, hostile query), `ct_p32_order_render_probe.php` (hotel order edit screen with the
real order model), `ct_p32_tour_order_render_probe.php` (tour order edit + add screen at `page=tour_orders`),
`ct_p33_style_probe.php` (CSS/JS sanitizers + inline breakout), `ct_p33_css_render_probe.php` (custom-style
enabled path), `ct_p33_js_render_probe.php` (map title breakout), `ct_p33_shortcode_probe.php` (`[hotels]`/`[tours]`
map), `ct_p33_banner_probe.php` (banner CSS), `ct_p33_sidebar_probe.php` (admin sidebar AJAX URL),
`ct_p34_static_probe.php` (domains/BOM/short tags), `ct_p34_escape_probe.php` (contact/widget escaping),
`ct_p35_security_scan.php` (final read-only static security scan, 120 theme files + artifact check),
`ct_p35_nonce_probe.php` (admin-ajax nonce/capability regression), `ct_p35b_cart_probe.php` (cart nonce
regression), `ct_p35c_probe.php` (title escaping + safe-unserialize static/payload/DB-shape checks),
`ct_p35c_admin_review_probe.php` (review add screen), `ct_p36_probe.php` (rating helper
null/non-numeric **12/12**), `ct_p35_fixtures.php` (local fixture IDs only;
read-only), `ct_p35_docs_check.ps1` (strict UTF-8/BOM/replacement-character check for all seven docs),
`ct_cb_probe.php` (CB-1 plugin static/runtime **23/23**; read-only),
`ct_cb1b_probe.php` (CB-1b theme static/runtime **19/19**; read-only),
`ct_cb2_probe.php` (CB-2 room-type guard **9/9**; read-only),
`ct_cb3_probe.php` (CB-3 header/version/signature **13/13**; read-only),
`ct_cb_rewrite_probe_mu_20261105.php.txt`, `ct_cb1b_probe_mu_20261105.php.txt`,
`ct_cb3_probe_mu_20261106.php.txt` and `ct_cb4_probe_mu_20261106.php.txt` (inactive copies of the
temporary mu-plugins used to count rewrite/signature updates per request; all live probes were removed), plus
the WooCommerce probes (`ct_wc_*.php`) kept for the optional branch.

Pre-P0-4 backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_backup_20261023_044856`.
Pre-P2-2 backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p22_backup_20261029_021808`
(`wp_ct_tables.sql`, `wp_airports.sql`, `options_before.txt`).
Pre-P2-6 backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p26_backup_20261031`
(five files + `manifest.json`; applied snapshot in `ct_p26_modified_20261031`).
Pre-P3-2 backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p32_backup_20261031`
(four files + `manifest.json`).
Pre-P3-3 backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p33_backup_20261102`
(13 pre-change files + `manifest.json` + `rollback_notes.md` for six later files; post-change snapshot in
`ct_p33_modified_20261102`).
Pre-P3-4 backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p34_backup_20261103`
(18 files + `manifest.json`; post-change snapshot in `ct_p34_modified_20261103`).
Pre-P3-5 docs backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p35_backup_20261104`
(6 docs + `manifest.json`; P3-5 adds `qa-checklist.md`; post-change snapshot in
`ct_p35_modified_20261104`).
P3-5a artifact backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_security_cleanup_backup_20261104`
(`assets/error_log` + `vacancies-admin-panel.php.bak` + `manifest.json`); docs backup:
`ct_p35a_backup_20261104`; post-change snapshot: `ct_p35a_modified_20261104`.
P3-5b backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p35b_backup_20261104` (two PHP files); docs backup:
`ct_p35b_docs_backup_20261104`; post-change snapshot: `ct_p35b_modified_20261104`.
P3-5c/P3-5d backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p35c_backup_20261104` (13 PHP files +
`manifest.json`); docs backup: `ct_p35cd_docs_backup_20261105`; post-change snapshot:
`ct_p35cd_modified_20261105`.
CB-1 plugin backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb_backup_20261105` (plugin files +
`SHA256SUMS.txt`); post-change snapshot: `ct_cb_modified_20261105`; docs backup:
`ct_cb_docs_backup_20261105`; docs snapshot: `ct_cb_docs_modified_20261105`.
CB-1b theme backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb1b_backup_20261105`
(`inc/functions/custom-post-types.php` + `manifest.txt`); post-change snapshot: `ct_cb1b_modified_20261105`;
docs backup: `ct_cb1b_docs_backup_20261105`; docs snapshot: `ct_cb1b_docs_modified_20261105`.
CB-2 plugin backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb2_backup_20261105` (7 plugin files +
`SHA256SUMS.txt`); post-change snapshot: `ct_cb2_modified_20261105`; docs backup:
`ct_cb2_docs_backup_20261105`; docs snapshot: `ct_cb2_docs_modified_20261105`.
CB-3 plugin backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb3_backup_20261106` (7 plugin files +
`SHA256SUMS.txt`); post-change snapshot: `ct_cb3_modified_20261106`; docs backup:
`ct_cb3_docs_backup_20261106`; docs snapshot: `ct_cb3_docs_modified_20261106`.
CB-4 final plugin snapshot: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_cb4_plugin_final_20261106`
(7 plugin files + `SHA256SUMS.txt`; no code change); docs backup: `ct_cb4_docs_backup_20261106`; docs
snapshot: `ct_cb4_docs_modified_20261106`. Evidence: `ct_cb4_final_evidence_20261106.log`,
`ct_cb4_flush_evidence_20261106.log`, `ct_cb4_http_20261106\`, `ct_cb4_sweep_83.txt`, `ct_cb4_sweep_84.txt`.
P3-6 backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p36_backup_20261106` (3 PHP files +
`manifest.json`); docs backup: `ct_p36_docs_backup_20261106`; post-change snapshot:
`ct_p36_modified_20261106`. Evidence: `ct_p36_baseline_20261106.log`, `ct_p36_probe_after_20261106.log`,
`ct_p36_lint_20261106.log`, `ct_p36_regression_probes_20261106.log`, `ct_p36_sweep_83.txt`,
`ct_p36_sweep_84.txt`, `ct_p36_http_20261106.txt`, `ct_p36_db_20261106.log`.
P3-7 backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_p37_backup_20261106` (3 PHP files +
`manifest.json`); docs backup: `ct_p37_docs_backup_20261106`; post-change snapshot:
`ct_p37_modified_20261106`. Evidence: `ct_p37_probe.php`, `ct_p37_verify_20261106.log`,
`ct_p37_regression_20261106.log`, `ct_p37_scan_20261106.txt`, `ct_p37_lint_20261106.log`,
`ct_p37_dbcheck.php`, `ct_p37_options_diff.php`, `ct_p37_transients.php`, `ct_p37_http_20261106.txt`,
`ct_p37_diff_20261106.txt`, `ct_p37_docs_check_20261106.log`, `ct_p37_final_20261106.log`.
QA-01/QA-01b backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa01_backup_20261107` (2 checkout
templates + `SHA256SUMS.txt`); post-change snapshot: `ct_qa01_modified_20261107`; docs snapshot:
`ct_qa01_docs_modified_20261107`; evidence: `ct_qa01_final_20261107.log`; no DB rollback.
Demo-content fixtures backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_content_backup_20261107`
(full pre-change DB dump, 1,035,677 bytes, SHA256 `A8CE06FF…20D30F`); docs backup:
`ct_qa_demo_docs_backup_20261107`; evidence: `ct_qa_demo_final_20261107.log`. Fixtures are local QA data
(pages 218/219, FAQ terms 39-41/posts 220-225, option mappings) and can be removed by restoring that dump.
Registration/wishlist follow-up backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_qa_registration_backup_20261108`
(`wp_options` + `wp_users` + `wp_usermeta`, 561,789 bytes); evidence: `ct_qa_registration_final_20261108.log`;
docs snapshot: `ct_qa_registration_docs_modified_20261108`; no code change, disposable user deleted and
`users_can_register` restored to `0`.
Registration enablement/password-wiring backup: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_reg_impl_backup_20261108`
(three PHP files + `SHA256SUMS.txt`, targeted options/users SQL, page-3/option snapshot); modified snapshot:
`ct_reg_impl_modified_20261108`; docs snapshot: `ct_reg_impl_docs_backup_20261108`; evidence:
`ct_qa_registration_enable_pwd_20261108.log`. Page 3 is now the published privacy policy; registration is enabled.

**Schema/migration runbook (P2-2):**
1. Back up the DB (all `wp_ct_*` + `wp_airports` + `wp_options`) and schedule the maintenance window.
2. Deploy the theme, then load any **wp-admin** page once (or run `ct_create_extra_tables()` +
   `ct_run_db_migrations()` from WP-CLI/an in-process probe on a copy). Schema DDL never runs on front-end
   requests.
3. Verify `ct_db_version` and `ct_db_schema_version` both equal `CT_DB_VERSION` / `CT_DB_SCHEMA_VERSION` (2.0)
   and that all theme tables are InnoDB/utf8mb4 with the new indexes (`verification.md §6m` has the checks).
4. Rollback: restore the dump, set `ct_db_version=1.2`, delete `ct_db_schema_version`, reverse the code hunks.

## 6. Working rules

1. One task at a time; append to `changelog.md` + `verification.md`, then **stop for review**.
2. Every code change needs explicit approval; deletions need per-file approval.
3. Prefer `$wpdb->prepare()`, `wp_unslash()` + sanitizers, `esc_*` on output, nonce + capability checks.
4. Do not delete anything still referenced — fix it instead (D11).
5. Never round-trip UTF-8 files through `Get-Content`/`Set-Content`; use the editor tools or .NET with
   UTF-8 **no BOM**.
6. Do not edit vendor bundles unless an owner-approved exception is recorded in §3 and `changelog.md` (the
   recorded exceptions are the 2026-11-08 P1-6a Redux fix and the owner-approved ReduxCore compatibility pass).
   Edit `ct-booking` only under an approved **CB** task with backup/lint/verification/rollback.

## 7. Current status (2026-11-18)

- **P0:** complete (0-0 … 0-10, 0-12).
- **P1:** 1-1 … 1-6 and **1-6a** done; **1-7 closed as optional/dev-only** (WC not used in production);
  **1-8 done**.
- **P2:** **2-1 done** (deprecated APIs / hook misuse); **2-1a fixes applied** (direct booking: validation,
  throttle/honeypot, mail placeholders + tour admin fallback, `wp_rand` references, referrer policy, card
  field mapping for the now-reachable `visa_card` branch); **2-2 done** (InnoDB/utf8mb4 for all theme tables,
  NULL dates + `ct_normalize_db_date()`, `reviewer_ip varchar(45)` with IPv6, lookup indexes, ordered
  idempotent migration on `admin_init`/`after_switch_theme`); **2-3 done** (`esc_sql` removed from live code,
  `ct_db_data_formats()` formats on insert/update/delete, `$wpdb` table properties, validated list-table
  ordering, prepared filters, mandatory bulk nonces, reviews bulk switch fall-through + vacancy date-filter
  injection fixed); **2-4 done** (single `ct_hourly_cron` schedule repaired on `init`, table guard, site-time
  cutoff + prepared cleanup, order `created`/`updated` writes in site time); **2-5 done** (session starts on
  `init` with `HttpOnly`/`SameSite=Lax`/WP path and no `@`, WP-Cron and headers-sent guards; currency rates come
  from filter/transient/`wp_ct_currencies.exchange_rate`, the dead remote API is opt-in, missing rates fall back
  to 1 instead of zeroing prices, `selected_currency` is validated); P0-9 flight iframe XSS residual + the
  `blog_header_conetent` typo are fixed (2026-10-29); **2-6 done** (custom `404_page` query saved/restored on
  `shutdown`, explicit 404 status, empty/invalid IDs fall back safely, 404 template chooser guard, header/breadcrumb
  null guards, `paginate_links()` null coalesced).
- **P3:** **P3-1 DONE (2026-10-30)** - 18 files removed (14-file safe group + `twitter/`, `Ali/Helper.php`,
  `ct_wp_title*`); the `Ali/Helper.php` include was removed from `utility-functions.php` first. Backups:
  `…\ct_p31_safe_backup_20261030` and `…\ct_p31_remnants_backup_20261030`. Lint is **173** files / 0 failures on
  8.3.14 + 8.4.0; sweeps unchanged; DB unchanged. The deleted `twitter/index.php` held hardcoded Twitter credentials -
  **revoke/rotate them**. **P3-2 DONE (2026-11-01)** - `inc/admin/main.php` loads only in wp-admin;
  `inc/frontend/main.php` loads on the front end, admin-ajax, and the hotel/tour order screens; the pending-order
  cron callback moved to always-loaded `inc/functions/functions.php`. Backup: `…\ct_p32_backup_20261031`.
  Lint **173** files / 0 failures on 8.3.14 + 8.4.0; P3-2 probes and P2-4/P2-3 regressions PASS; sweeps and DB
  unchanged. **P3-3 DONE (2026-11-02)** - added `ct_js_encode()`, CSS value whitelists and inline
  `</style`/`</script` neutralisation; theme-option CSS now uses `wp_add_inline_style('ct_style_main', ...)` on
  `wp_enqueue_scripts` 99 and custom JS uses `wp_add_inline_script('ct_theme_script', ...)`; map/date/price/
  translation/checkout/login/banner values were escaped. Lint **173 / 0**; probes 32/32, 8/8, 4/4, shortcode PASS,
  JS render PASS on four URLs; P3-2 order probes still pass; both sweeps **9 vendor/core issues per URL**, with only
  expected +397/+345 B JSON growth on map pages. Details `verification.md §6v`. **P3-4 DONE (2026-11-03)** - fixed
  theme-owned text domains (`ct`, `trav`, `robin`, `textdomain`/`text_domain`, `header-menu`/`footer-menu` and
  missing domains), removed the `header.php` BOM, confirmed 0 short tags, and added targeted escaping for archive
  terms, contact info, flight header content, single-hotel dates/cart/reviews, hotel-cart request values, the
  contact widget, order edit URLs and install-demos output. Lint **173 / 0**; static **7/7**, escape **8/8**;
  P3-2 regressions **8/8** + **12/12**; P3-3 probes still pass. Both sweeps remain 9 vendor/core issues per URL with
  a **+10 B** shift on most URLs from the newly translated Arabic fallback menu labels (`+20 B` on the single
  hotel page from `esc_url()`-encoded cart-action ampersands); DB unchanged. Details
  `verification.md §6w`. **P3-5 DONE (2026-11-04)** - finalized this handbook, `architecture.md`,
  `dependency_map.md`, `plan.md`, `changelog.md` and `verification.md`, added `qa-checklist.md`, and ran a
  read-only final security scan (120 theme files; 173 PHP files linted). No PHP changed in P3-5. Details
  `verification.md §7`; rollback `changelog.md` P3-5. **P3-5a DONE (2026-11-04)** - removed
  `assets/error_log` and `inc/admin/hotel/vacancies-admin-panel.php.bak` after per-path approval; both return
  **404**, lint remains **173 / 0**, DB unchanged. Details `changelog.md` P3-5a /
  `verification.md §7.7`. **P3-5b DONE (2026-11-04)** - the four cart AJAX handlers now reject a missing/invalid
  nonce with a JSON `success:0` response instead of `print` + `exit`; valid nonces still work. Lint remains
  **173 / 0**, cart probe **8/8**, DB unchanged. Details `changelog.md` P3-5b / `verification.md §7.8`.
  **P3-5c DONE (2026-11-05)** - escaped all 13 raw `the_title()` headings (10 files) with
  `esc_html( get_the_title() )`, including the two occurrences in commented-out hero blocks; comments remain.
  Static `RAW_THE_TITLE=0`; title-filter probe 4/4; lint **173 / 0**; HTTP smoke 7/7; DB unchanged.
  Details `changelog.md` P3-5c / `verification.md §7.9`. **P3-5d DONE (2026-11-05)** - the six legacy
  `unserialize()` calls now use `is_serialized()` + `@unserialize(..., allowed_classes => false)` with array
  fallbacks; the two thank-you calls already had the guard. Combined probe **19/19** on 8.3.14 + 8.4.0; admin
  order renders **8/8 + 12/12**, review add screen PASS; DB unchanged. Details `changelog.md` P3-5d /
  `verification.md §7.10`. **P3-6 DONE (2026-11-06)** - `ct_rating_smiles()` now normalizes numeric input,
  clamps 0-5 and escapes the icon class; the four rating-summary reads use `?? 0`. Probe **12/12** on both PHP
  versions, lint **173 / 0**, no `round()`/undefined-key warnings; DB unchanged. Details `changelog.md` P3-6 /
  `verification.md §7.11`. **P3-7 DONE (2026-11-06)** - closed the two review residuals: the review rating
  detail and order `other` data now use safe `unserialize(..., allowed_classes => false)`, and the
  product/product-category shop breadcrumbs escape URL, title attribute and label; probe **24/24** on both PHP
  versions, lint **173 / 0** + plugin **2 / 2**, HTTP product/category **200**, local booking/product data
  preserved (option rows 477; two-row transient churn). Details
  `changelog.md` P3-7 / `verification.md §10`. **CB-1 DONE (2026-11-05)** - the plugin's two per-`init` flushes
  are replaced by one signature-based flush; probe **23/23** on both PHP versions. **CB-1b DONE (2026-11-05)** -
  the theme's `visa`
  per-`init` flush is replaced by the same pattern (`ct_theme_rewrite_signature`); theme probe **19/19**, lint
  **173 / 0**, normal requests now `rewrite=0`. **CB-2 DONE (2026-11-05)** - the room-type `show_in_menu`
  capability check is now `is_admin()`-guarded; probe **9/9** on both PHP versions, front-end makes 0
  `manage_options` checks, and the admin Hotels menu placement is unchanged. **CB-3 DONE (2026-11-06)** - the
  plugin header is 1.2.1 with `Requires PHP: 8.3`, `REWRITE_VERSION` is synced, probe **13/13** on both PHP
  versions, and the version bump flushed once. Details `verification.md §8.1`-`§8.4`. **Owner sign-off
  (2026-11-06):** P3-4/P3-5/P3-5a/P3-5b/P3-5c/P3-5d, CB-1b, CB-2 and P3-7 were approved; P3-6, CB-3
  and CB-4 were approved earlier the same day. No code or DB change was made during sign-off. The manual
  QA pass is the next task.

- **CB:** CB-1, CB-1b, CB-2, CB-3 and **CB-4 DONE** (2026-11-05/06). CB-4 final verification (2026-11-06) made
  **no code change**: header 1.2.1 + `Requires PHP: 8.3`, `REWRITE_VERSION` 1.2.1, signature `9673db03…`, 353
  rules; plugin lint **2/2**, theme lint **173 / 0** on 8.3.14 + 8.4.0; probes **13/13**, **23/23**, **9/9**,
  **19/19**, i18n **134/134**; normal requests **0** flushes; HTTP smoke resolved 11 front-end URLs **200**
  (empty carts via **302**), unauth wp-admin **302**, 0 error patterns; DB unchanged (options 479, `wp_ct_order`
  4, products 5, terms 38); docs encoding
  pass. No plugin defect. The theme residual (`ct_rating_smiles()` null-to-`round()`) was closed in
  **P3-6** (2026-11-06, §7.11). Details `verification.md §8.5`; final snapshot
  `…\ct_cb4_plugin_final_20261106`. **Review: APPROVED (2026-11-06).**

**Review sign-off (2026-11-06):** the project owner approved **P3-6, CB-3 and CB-4**, then approved **P3-7**
together with the previously pending **P3-4/P3-5/P3-5a/P3-5b/P3-5c/P3-5d, CB-1b and CB-2**. This was a
documentation/status decision only; no PHP, plugin, schema, option, capability or database change was made
during sign-off. Manual QA and production rollout remain open.

**Remaining-task review (2026-11-06):** read-only re-review of P3-4/P3-5/P3-5a-d/CB-1b/CB-2 **PASSED**
with no blocking finding. Re-run evidence is in `verification.md §9` and
`.\ct_remaining_review_20261106.log`; lint/probe/DB results are unchanged. The two non-blocking residuals
(numeric-only `maybe_unserialize()` path and the WooCommerce-only shop title attribute) were **closed in P3-7**
(2026-11-06, `verification.md §10`). **Owner sign-off: APPROVED (2026-11-06).**

**Manual QA (2026-11-07):** local manual pass executed and recorded in `qa-checklist.md §12` /
`verification.md §11`; result **PARTIAL / HOLD**. Passed: public route smoke, real wp-admin login and screen
renders (closes the CB-2 real-session caveat), hotel cart/price-tamper/zero-count/checkout validation, tour
cart/zero-negative-count/checkout validation, both confirmation pages (valid and invalid PIN), and the legacy
contact/newsletter/review endpoint nonce/GET/honeypot checks. No order was created and the DB remains at 4 theme
orders / 2+2 booking rows / 0 reviews / 0 currencies. New defects: **QA-01** hotel checkout undefined
`hotel_terms_page` warning (`templates/hotel/checkout.php:231`), **QA-01b** tour checkout undefined
`tour_terms_page` warning (`templates/tour/checkout.php:235`), **QA-04** duplicate `selected_currency`
Set-Cookie headers with the empty currency table. **QA-02** (`faq` has 0 posts -> `/faqs` 404) and **QA-03**
(pages 176/178 are empty/default template, so contact/login/captcha do not render) are fixture/config gaps.
**QA-05** is 133 Redux/config-owned warnings on Theme Options. **QA-01/QA-01b were fixed in the owner-approved
follow-up (2026-11-07)** - see `verification.md §12` / `changelog.md`: guarded terms-page IDs, escaped configured
link, translated plain-text fallback, full lint 173/0 and populated hotel/tour checkout 0 warnings. No DB or
production setting was changed. QA-04 and the blocked order-creation/email, admin destructive checks, PHP 8.4
HTTP, cross-browser/accessibility, PayPal and production rollout remained open at that time; the Maps item was
resolved by the 2026-11-09 QA-06 fix.

**Demo-content follow-up (2026-11-07):** with owner authorisation, local fixtures were added without code change:
page 176 login template + `login_page=176`, page 178 contact template, new terms page 218 with both terms-page
options, new FAQ page 219, 3 `faq_cat` terms and 6 published FAQ posts. `/login/`, `/login/?action=register`,
`/contact-us/`, `/faqs/`, `/wishlist/` and `/terms-and-conditions/` render; `/faq/` reaches `/faqs/`; populated
hotel/tour checkout link to the configured terms page with 0 warnings. **QA-02/QA-03 are resolved.** New open
items: **QA-06 (low)** contact page loads Google Maps JS twice, producing a console error; **QA-07
(medium/config)** `users_can_register=0` but signup is still exposed and the direct register form silently
redirects to `/login/?registration=disabled`. No order, user, booking, schema or production setting was created;
DB remains 4 theme orders / 2+2 bookings / 0 reviews / 0 currencies. Evidence `verification.md §13` /
`qa-checklist.md §12.4a` / `ct_qa_demo_final_20261107.log`.

**Registration/wishlist follow-up (2026-11-08):** with approval, `users_can_register` was temporarily enabled and
a disposable subscriber was created through the real registration form (correct session captcha, nonce). Valid
registration and wrong-captcha rejection passed; hotel 181 and tour 184 wishlist add/remove passed with correct
user meta and Arabic empty state. Cleanup deleted the user, restored `users_can_register=0`, removed QA
rate-limit transients and left orders/bookings/reviews/currencies unchanged. **QA-08 (medium/code, open):** the
registration form's `pwd` field is ignored by core `register_new_user()`, so the chosen password cannot log in;
`wp_set_password()` was used only to continue testing. **QA-07 remained open at that time.** The owner had to
choose enable-registration vs hide-signup, and remove-vs-wire the password field. Evidence `verification.md §14` /
`qa-checklist.md §12.4b` / `ct_qa_registration_final_20261108.log`.

**Registration enablement + password wiring (2026-11-08):** the owner directed enabling registration, wiring the
password field, and adding missing content/options/pages. `users_can_register=1`; `custom_captcha_check()` now
validates a minimum 8-character password, and `ct_apply_registration_password()` applies the submitted `pwd` via
`wp_set_password()` after nonce validation. Registration redirects to `?registration=success`; the header/template
are guarded if the option is later disabled. Page **3** was published as the Arabic privacy policy and linked from
the registration form with the existing terms page **218**. Valid registration/login with the chosen password,
short-password rejection, wrong-captcha rejection and the disabled guard all passed; test user deleted and QA
rate-limit transients removed. Full in-scope lint **172/0** on PHP 8.3.14/8.4.0; final users **7**, posts **150**,
options **490**, orders **4**, hotel/tour bookings **2/2**. **QA-07/QA-08 are resolved.** Evidence
`verification.md §15` / `qa-checklist.md §12.4c` / `ct_qa_registration_enable_pwd_20261108.log`.

**Theme Options Redux fix (2026-11-08):** the owner reported a fatal on
`/wp-admin/admin.php?page=theme_options`. Fifteen Redux field constructors had been partially reordered to
`( $parent, $field, $value )` while the Redux caller still used `( $field, $value, $parent )`; `$this->parent`
became an array and `$this->field` a string, causing a fatal at `field_text.php:72` and 133 warnings. Restored
the original constructor order with `$parent = null` in the 15 field files and normalised the empty-currency
checkbox array value. PHP 8.3/8.4 lint **15/15** each; authenticated GET returned **200**, complete HTML, **0**
Fatal/Warning/Notice/Deprecated markers and **0** new `php_error.log` lines. Backup
`ct_redux_constructor_fix_20261108`; evidence `ct_theme_options_redux_fix_20261108.log`. **QA-05's local fatal
and warnings are resolved**; the Redux vendor upgrade remains out of scope. Review pending.

**QA-06 Google Maps loading/console fix (2026-11-09, APPLIED / VERIFIED LOCALLY):** with owner approval, the
theme now loads the Maps JavaScript API once, from the Redux `map_api_key` option, using `loading=async`,
`callback=ctGoogleMapsCallback` and `libraries=marker`. Five hardcoded API script tags were removed from
`archive-hotel.php`, `archive-tour.php`, `contact.php`, `single-hotel.php` and `single-tour.php`; `renderMap()`
call sites in the archives/contact/singles/shortcode/map-template files wait on `ctWithGoogleMaps()`, and the
info-box/map assets load after the API callback so their top-level `google.maps` references are safe.
`single-hotel.php` queues `initMap()` and uses `addEventListener('gmp-click', ...)`. The empty Redux key was
populated with the key that had been hardcoded in the templates; the stale `citytours-transients` cache was
deleted. Browser sweep over home, hotel/tour archives, both demo singles, contact, login, FAQ, wishlist, cart
and checkout: one API loader per page, maps render at 450px when opened, **0 JS exceptions** (the previous
`initMap is not a function`, `AdvancedMarkerElement` undefined, duplicate-load and `NoApiKeys` errors are gone),
**0** local asset failures and **0** PHP warnings. PHP lint **8/8** on 8.3.14/8.4.0; `php_error.log` was
unchanged by the browser sweep (two later read-only diagnostic `wpdb` lines are documented in
`verification.md` section 17).
The only remaining console message is Google's `google.maps.Marker` deprecation warning emitted by the vendor
`js/map.min.js`; it is non-fatal and needs a separate Map-ID/AdvancedMarker vendor change, so it is recorded
rather than edited. Backup `ct_maps_fix_20261109`; evidence `verification.md §17` / `changelog.md` QA-06.
**QA-06 is resolved; Google Maps key configuration is done.**

**Booking creation + admin order QA + QA-09 fix (2026-11-10, VERIFIED / CLEANED UP):** with disposable-data
approval, hotel order **43** (hotel 181 / room 182, 2027-01-10 -> 2027-01-12, 2 adults, **1000.00**) and tour
order **44** (tour 184, 2027-01-10, 2 adults, **600.00**) were created through the real handlers with
`bank_transfer`. Both persisted `status=new`, `deposit_paid=1`, `mail_sent=0`; no gateway or mail attempt occurred
and the thank-you pages were not opened. Authenticated hotel/tour lists, filters, edit forms, no-op saves, bulk
status changes and unauthenticated redirects were exercised; only the test rows were changed. Cleanup restored
orders **4**, hotel/tour bookings **2/2**, add-service **0**, with users **7**, posts **150**, terms **41**,
products **5**, reviews **0**, currencies **0**. **QA-09 was then fixed with owner approval:** both admin save
paths now reuse persisted order fields absent from the form (`location`, `location_desc`, `address2`, ...), the
hotel rebuild preserves `room_price`/`tax`, and the tour rebuild preserves `st_id`/non-NULL `details`. Real-form
no-op saves of disposable orders **45/46** kept the preserved values and row IDs; insert-path orders **47/48** also
saved correctly. All test rows were deleted, existing rows were unchanged, both files lint clean on PHP
8.3.14/8.4.0, `php_error.log` stayed at **2026-11-09 06:42:53**, and temporary admin sessions were destroyed.
Evidence `verification.md §18` / `changelog.md` QA-09 / `qa-checklist.md §12.8`; backups
`ct_qa_bookings_20261110_010815` and `ct_qa09_fix_20261110`. Destructive admin actions, confirmation-mail
delivery, PayPal and production rollout remain gated.

**Live-copy audit - agazatmasr (2026-11-10, AUDIT COMPLETE / TEST DATA PENDING CLEANUP):** with owner
authorisation, a test administrator (**11317** / `qa_admin_agazat`), published hotel **33535** + room **33536** +
vacancy **25796**, and published tour **33537** were created in the test DB `agazatmasr` (`wpstg0_`). Full backup:
`ct_agazat_qa_20261110\agazatmasr_before.sql`. Existing hotel orders **1401/1396/1395/1394/1393** and tour orders
**1402/1400/1399/1398/1397** were reviewed read-only; all detail/list screens returned **200** and matched the DB.
Real-handler booking tests created hotel order **1403** (booking **1060**, total **1000.00**) and tour order
**1404** (booking **468**, total **3200.00**), both `status=new`, `deposit_paid=1`, `mail_sent=0`, `bank_transfer`;
no gateway or thank-you/mail step was exercised. Admin list/detail pages returned **200**. Warm page times were
**0.74-1.44 s**; cold outliers were dashboard **9.18 s**, new-hotel form **8.83 s**, first cart request **45.9 s**
and hotel booking AJAX **5.70 s** (tour **0.85 s**), pending re-measurement. QA-04, the `_hotel_loc` warning,
`dbDelta` duplicate-key/cron logs, empty currencies, missing custom 404, Twitter/Maps production checks, old-MySQL,
real PHP 8.4 HTTP, cross-browser/a11y and P0-9 CSS sign-off remain open. Test orders/content/user await owner
cleanup approval; no production rollout. Evidence `verification.md §19` / `qa-checklist.md §12.9`.

**RDX compatibility + textdomain status (2026-11-16):** RDX-1, RDX-2, RDX-3, CB-5 and RDX-4 phases 1-6 are
implemented and review-pending; evidence `verification.md §19.3-§19.11` and §19.14. **TD-1 (2026-11-15)** moved the theme
textdomain/menu setup to `after_setup_theme` priority **0**, deferred `config.php` to priority **1** and
taxonomy-meta initialization to `init` priority **1**. Front/admin verifiers report **0** textdomain warnings;
the visible 851-byte notice is gone from front-end pages, and Theme Options/Tour Types render clean. No
option/schema/fixture change; evidence §19.12. **TDX-1 (2026-11-15)** declared
`ReduxFramework_extension_customizer::$controls`, removing the last Redux dynamic-property deprecation from
Customizer requests (Customizer **200**, HTML/log clean, evidence §19.13). **RDX-4 phase 6 (2026-11-16)**
scoped `get_pages()` and the currency option query to Theme Options, `customize.php` and Customizer ajax
(dashboard **116 → 115**, order 1403 **101 → 100**, new hotel **122 → 121**; Theme Options/Customizer unchanged;
evidence §19.14). **TDX-2 (2026-11-16)** added the three Arabic `map_api_key` strings to the theme
`languages/ar.po`/`ar.mo` and to the live language pack `wp-content/languages/themes/citytours-ar.po`/`.mo`;
CLI `__()` and an authenticated Theme Options GET (**200** / 999,737 B) show the Arabic field copy
(evidence §19.15). **CSS-1 (2026-11-16)** closed the last RDX-4 item: with explicit owner approval
("نعم — رحّلها إلى custom_css") the 871-byte orphan payload was migrated into `custom_css` and the malformed
`custom_css[citytours` key removed (evidence §19.16).

**Known open items:** **Revoke/rotate the Twitter credentials that were hardcoded in the now-deleted
`twitter/index.php`**; the vendor `google.maps.Marker` deprecation warning in `js/map.min.js` (non-fatal;
separate Map-ID/AdvancedMarker migration); verify the production Maps API key's HTTP-referrer restrictions and
billing/quota (the configured key is the same one that was hardcoded, not a new dedicated key); P0-9 residual CSS
whitelist (code addressed by P3-3) remains a verification item until the real-browser check is signed off;
P0-3 PayPal sandbox retry (payments disabled - the P2-1a card mapping is in
place, needs sandbox QA); a real custom `404_page` on production was not exercised (local
`404_page` is empty; page 2 was used temporarily and restored); multi-currency data is incomplete (`eur` enabled,
`wp_ct_currencies` empty) - prices now show 1:1 instead of `0.00`, but an admin must enter each non-default
currency's `exchange_rate`. The raw-title and unrestricted-`unserialize()` findings were closed in
P3-5c/P3-5d/P3-7. The CB-4 `ct_rating_smiles()` residual was closed in **P3-6** (2026-11-06); the PHP 8.2/8.4
sweep is clean after **TDX-1** declared the Customizer
`ReduxFramework_extension_customizer::$controls` property (2026-11-15, §19.13),
and the pre-existing WordPress `_load_textdomain_just_in_time` notice from the Redux config was fixed in **TD-1**
(2026-11-15, §19.12). A real wp-admin session (CB-2) was exercised on
2026-11-07; only the `Requires PHP` guard on PHP < 8.3 (CB-3) remains unexercised. PHP 8.4 HTTP was exercised on
2026-11-17 through PHP 8.4.0's built-in server (entry below, `verification.md` §19.17); Apache itself still runs
PHP 8.3.14.

**P3-5 security-scan findings:** `assets/error_log` (1.48 MB) and
`inc/admin/hotel/vacancies-admin-panel.php.bak` were **removed in P3-5a** after per-path approval and now return
**404**. The static scan found no `eval`/`system`/`exec` family calls, no direct `mail()`, no SQL/echo sink driven
directly by a superglobal, and no hardcoded PayPal/Twitter secrets. The only request-driven redirects are the two
login/logout helpers that forward query args to the configured login URL, not an open redirect. See
`verification.md §7` and §7.7-§7.10 for the full result set.
**P2-2 production rollout** still needs a production DB copy, backup + maintenance window, and the wp-admin
verification step above; the local MySQL is 9.1, so old-MySQL row-format/index limits are unverified (the
`wp_airports.city(191)` prefix is the precaution).

**P2-3 rollout** is code-only (no DB change). After deploy, smoke-check the five admin list tables (hotel orders,
tour orders, vacancies, reviews, currencies): filter/sort, one bulk action and one row delete each. The
in-process probes (`ct_p23_list_probe.php`, `ct_p23_bulk_probe.php`, `ct_p23_save_probe.php`,
`ct_p23_render_probe.php`) cover the same code paths but not the real admin UI/session.

**P2-4 rollout** is code-only. On the first request after deploy, `init` repairs the `ct_hourly_cron` schedule
(creates it if missing, removes duplicates). No manual step; verify with a cron viewer or
`wp_next_scheduled('ct_hourly_cron')` that exactly one event exists. On a non-UTC production site the cutoff now
follows the site timezone, matching the `created` writes; if other code still writes `created` with `date()` it must
be aligned. Real WP-Cron spawning and an actual non-UTC server were not exercised (see `verification.md §6o`).

**P2-5 rollout** is code-only (no schema change). The cookie path is tied to the site URL, not to this environment:
local subdirectory -> `/wordpress/`, production domain root -> `/` (`COOKIEPATH`, with a `home_url()` fallback). Expect
a one-time browser effect on this install where a pre-deploy in-progress cart can be lost once, because the new
`/wordpress/` cookie is more specific than the old `path=/` one. If the site runs multiple
currencies, fill `exchange_rate` for every enabled currency in **wp-admin → Currencies** (this site has `eur` enabled
with an empty table, so it now displays default-currency amounts at 1:1 until a row exists). Remote rate providers
stay off unless `ct_currency_remote_rates_enabled` is filtered to true. Confirm `Set-Cookie` carries
`HttpOnly; SameSite=Lax` and that WP-Cron requests create no session files; on HTTPS confirm the `Secure` flag.

**P2-6 rollout** is code-only (no schema/DB change). If a custom `404_page` is configured, request a nonexistent
URL and confirm HTTP 404 + the selected page content; request a normal page and confirm its query/header still
behave after the `shutdown` restore. With `404_page` empty, the theme `404.php` path is unchanged. A custom page
template selected through page meta was not exercised.

**P3-2 rollout** is code-only (no DB change). Smoke-check a normal front-end page, `admin-ajax.php` (one booking
or wishlist action), a regular wp-admin screen, the **hotel** (`page=orders`) and **tour** (`page=tour_orders`)
order list/edit screens, and `wp_next_scheduled('ct_hourly_cron')` / a manual `do_action('ct_hourly_cron')` under
WP-Cron. The order screens are
the only wp-admin pages that intentionally load the front-end booking model; a missing `CT_Hotel_Order` there, or
a missing booking handler on admin-ajax, means the conditional guard is wrong. The in-process probes
(`ct_p32_probe.php`, `ct_p32_order_render_probe.php`) cover the same matrix but not a logged-in HTTP admin session.

**Owner sign-off (2026-11-16):** all implemented work is approved on the test copy ("اعتمد ماهو منفذ"): RDX-1,
RDX-2, RDX-3, CB-5, RDX-4 phases 1-6, TD-1 and TDX-1. Production rollout and the other approval-gated items
remain out of scope.

**TDX-2 (2026-11-16):** the three `map_api_key` strings are translated into Arabic in Theme Options. WordPress
7.1 treats `load_theme_textdomain()` as a fallback only and loads `wp-content/languages/themes/citytours-ar.mo`
before `themes/citytours/languages/ar.mo`, so the translations were added to both the theme files (27 -> 30
entries) and, with owner approval, the language pack (536 -> 539 entries). CLI `__()` and an authenticated Theme
Options GET (**200** / 999,737 B) show the Arabic title, subtitle and description. Option **36,558** B /
`037871F3...6118D` / 158 keys, transients **63** B / `D0BC7B0B...A69AA6`, fixtures and rewrite signature
unchanged; stray `fix_ex_rate`/`visa_permalink` writes and the QA session were restored. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_map_i18n_20261116`. A future language-pack update can overwrite
the three strings; the theme PO keeps them as fallback.

**CSS-1 (2026-11-16):** the last RDX-4 item is closed. The owner reviewed the 871-byte payload stored under the
malformed `custom_css[citytours` key and approved migration ("نعم — رحّلها إلى custom_css"). `custom_css` now holds
the payload (871 B / `8DF70C43...10533`); the malformed key and the two admin-GET strays are gone. Data only - no
file changed. Saved option **36,523** B / `2AEAA3B8...1A027` / **157** keys, transients **63** B /
`D0BC7B0B...A69AA6`, front page **200** with the payload in `ct_style_main-inline-css`, Theme Options **200** /
1,001,423 B with `citytours[custom_css]`, fixtures/rewrite/`mu-plugins` unchanged. Backup:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_custom_css_20261116`; evidence `verification.md` §19.16.

**PHP 8.4 HTTP validation + single-page `$posts` fix (2026-11-17):** the Apache/PHP switch and
`Restart-Service wampapache64` still fail, so the site was served by PHP **8.4.0**'s built-in server
(`127.0.0.1:8090`, `Host: localhost`, `display_errors=1`, `E_ALL`, `opcache.enable=0`, test-only router adding
`X-CT-PHP-Version`). Home, login, hotel, tour, `blog2`, `wp-login.php` (302 to `/wordpress/login/`) and the
WP-load probe all behaved as on 8.3 and reported `php=8.4.0`. The one displayed diagnostic - `Undefined array key 0`
at `class-wp-query.php:3884` on hotel 33535 and tour 33537 - came from `WP::register_globals()` binding
`$GLOBALS['posts']` as a reference to `$wp_query->posts`: both single templates assigned the related-post result to
`$posts`, so the main query's posts array was replaced while `post_count` stayed 1. Renamed it to `$related_posts`
(template-only change, two lines per file); hotel **98,426** B and tour **102,506** B now have **0** warnings, the
`loop_end` probe reports `posts_keys=[0]` / `last_error=none`, and an Apache **8.3.14** check is warning-free too.
Option **36,523** B / 157 keys / `2AEAA3B8...1A027`, transients `D0BC7B0B...A69AA6`, fixtures 1403/1404, 33535-33537
and 11317 unchanged; server stopped and port 8090 released. Backup/pre-post evidence:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_php84_http_20261117`; details `verification.md` §19.17 /
`qa-checklist.md` §12.25. Follow-ups (closed 2026-11-17, next paragraph): the hidden PHP 8.4
`capital_P_dangit()` null-subject deprecation at four theme `the_content`/`the_excerpt` calls, and the nested
`_hotel_related`/`_tour_related` `post__in` shape that kept the related sections empty.

**Related-meta normalisation + `the_content` probe correction (2026-11-17, review pending):** both follow-ups are
closed. The "hidden" `capital_P_dangit()` deprecation was a **test-harness artifact** - `router84.php` probed
`the_content` as a zero-return action, so `WP_Hook` passed `null`; the corrected `add_filter()` probe (returning
the value, `accepted_args=1`) yields **0** deprecations, and a DB probe shows no `NULL` `post_content`/
`post_excerpt`, so no theme guard was added. For the related sections, `ct_normalize_related_ids()`
(`inc/functions/functions.php`, ~977) flattens both meta shapes (multi-row IDs or one serialised array), and
`single-hotel.php:26/292` + `single-tour.php:48/350` now skip the query when the list is empty. Old code sent `[[]]`
to `post__in` and ran `ID IN (0)`; the new path runs no query. Output is unchanged: Apache 8.3.14 hotel **186**
(130,528 B) and tour **595** (127,180 B) keep **4** related cards and match the pre-change HTML byte-for-byte; PHP
8.4.0 `/__ct_render` reports 0 warnings/deprecations and `last_error=none` (hotel 98,426 / tour 102,506 / home
182,913 B); fixtures render 0 related cards. Option **36,523** B / 157 keys / `2AEAA3B8...1A027`, transients
`D0BC7B0B...A69AA6`, `custom_css` and the fixtures are unchanged. Evidence:
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_related_fix_20261117`; details `verification.md` §19.18 /
`qa-checklist.md` §12.26.

**Residual fixes — QA-04, map positions and diagnostic `tour_id` query (2026-11-18, review pending):** the final
three residual items are closed on the test copy. `ct_init_currency()` now sends the `selected_currency` cookie
once per request (`static $cookie_sent` in `inc/functions/currency.php`), taking the QA-04 harness from **4** to
**1** header with unchanged session values; live HTTP also sends one header. New `ct_normalize_map_position()` in
`inc/functions/functions.php` normalises `_hotel_loc` / `_tour_loc` for the main, related and centre markers in
`single-hotel.php` / `single-tour.php`, removing the PHP 8 empty-offset warnings (hotel **33024** renders 200 /
110,095 B with 0 warnings under 8.4; Apache 8.3 hotel **186** / tour **595** keep 4 cards and identical markup
after date/nonce normalisation). The `tour_id` query in the old log came from the temporary probe
`ct_inspect_content.php`, not theme/plugin code; it now joins `ct_tour_schedules` on `schedule_id` with 0 DB errors,
and a read-only index check found every declared lookup index present (the old `dbDelta duplicate key` lines are
historical noise). `php -l` clean on 8.3.14/8.4.0; option **36,523** B / 157 keys / `2AEAA3B8...1A027`, transients
63 B / `D0BC7B0B...A69AA6`, `custom_css` 871 B, fixtures/rewrite unchanged; `redux_loaded=no`, port 8090 released.
Evidence: `C:\Users\mohan\AppData\Local\Temp\opencode\ct_residual_fix_20261118`; details `verification.md` §19.19 /
`qa-checklist.md` §12.27. No production rollout; approval-gated and out-of-scope items remain parked.

