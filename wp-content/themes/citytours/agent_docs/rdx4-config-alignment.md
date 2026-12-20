# RDX-4 — `config.php` / theme alignment audit + phases 1-6

**Date:** 2026-11-16  
**Status:** READ-ONLY REPORT + PHASES 1-6 APPLIED / **OWNER-APPROVED (2026-11-16)**; optional copy/data items open  
**Scope:** `inc/lib/redux-framework/config.php` and the theme/plugin code that reads `$ct_options`. The original audit was read-only. Phases 1-5, applied on 2026-11-13/14, changed only `config.php` (four explicit WooCommerce section IDs, four missing-read settings, one help-copy line, the `cs_pos` default and the `map_api_key` textdomain); phase 6 (2026-11-16) scoped the page/currency option queries to screens that render the fields; no theme/plugin/option/schema/role/capability change was made. **TD-1 (separate task, 2026-11-15)** changed `functions.php` and `inc/functions/taxonomy-meta.php` for the textdomain/taxonomy-meta load order; it is not part of RDX-4 (`verification.md` §19.12).

## 1. Method

- Bootstrapped WordPress and Redux with PHP 8.3.14; `Redux::loadRedux( 'citytours' )` was called explicitly because RDX-2 skips Redux on normal CLI/front-end requests.
- Inventoried the live `citytours` option, every registered Redux section/field, and the defaults returned by `Redux::getDefaults()`; see `config_inventory.json`, `config_inventory_wc.json` and `redux_raw_sections.json`.
- Statically scanned 3,543 theme/plugin files for literal `$ct_options[...]` reads; see `ct_options_usage.json`.
- WooCommerce is inactive and `enable_woocommerce_integration` is off. To audit the WooCommerce-conditional sections, a CLI-only `class WooCommerce {}` stub was declared; no plugin was activated and no site state was changed.
- Verified selected saved values through WordPress (`selected_values.json`) and checked the rendered home page for the orphan `custom_css[citytours` payload.
- Re-ran the state verifier after the audit; see §7.

**Phase 1 applied (2026-11-13):** the WooCommerce Cart subsection now has an explicit `'id' => 'cart'`. The
post-fix WooCommerce-stub inventory is **32** sections / **169** field containers / **157** option fields,
with **0** duplicate IDs; the Cart section has **4** fields. The base inventory remains **27 / 148 / 136**.
The saved option, transients and fixtures are unchanged; see §3.1, §7 and `verification.md` §19.7.

**Phase 2 applied (2026-11-13):** the `Woocommerce Integration`, `Shop` and `Single Product` subsections now
have explicit IDs (`woocommerceintegration`, `shop`, `singleproduct`) matching the previously derived values.
The WooCommerce-stub section tree is byte-identical before/after (SHA-256 `2D0FB519...16AEE`): **32** sections,
**169** field containers, **157** option fields, **0** empty/duplicate IDs. Base inventory remains
**27 / 148 / 136**; saved option, transients and fixtures are unchanged. See §3.1, §7 and `verification.md`
§19.8.

**Phase 3 applied (2026-11-13):** registered the four settings the theme already read: `header_content`
(Header Style editor), `fix_ex_rate` (Currency Settings switch, default false), `visa_permalink` (Permalinks
text, default empty) and `product_header_content` (Single Product editor, WooCommerce-only). Permalinks help
copy now mentions Visa. Inventory is **32 / 173 / 161** with the stub and **27 / 151 / 139** without it; **0**
duplicate field IDs. Saved option, transients and fixtures are unchanged. See §3.2, §7 and `verification.md`
§19.9.

**Phase 4 applied (2026-11-14):** changed the `cs_pos` default from invalid `before` to `right_space`, which is
the live saved value and one of the field's allowed options. `ct_get_price_format()` still falls back to `left`
when the option is empty. Saved option, transients and fixtures are unchanged; price output is identical. See
§3.4, §7 and `verification.md` §19.10.

**Phase 5 applied (2026-11-14):** changed the `map_api_key` title, subtitle and description from the `trav`
textdomain to `citytours`, matching the theme's textdomain. Saved option, transients, fixtures and front-end
output are unchanged. See §3.4, §7 and `verification.md` §19.11. The owner also decided that **all no-op/unused
fields will be retained**; they will not be deleted or hidden.

**Phase 6 applied (2026-11-16):** added `ct_options_fields_needed()` and used it so `$options_pages` and the two
currency option lists are built only for the Theme Options screen (`admin.php?page=theme_options`), the Customizer
(`customize.php`) and Customizer ajax. Both currency fields now share one `$ct_currency_options` array instead of
calling the currency-table query twice. The page selectors keep the `Select a page:` placeholder and all 34
options; `def_currency` still reads the live currency table. A temporary query-audit A/B measured dashboard
**116 → 115**, order **1403** **101 → 100**, new hotel form **122 → 121**, Theme Options **93 → 93** and
Customizer **119 → 119**; the three scoped screens drop the page query and the `ct_currencies` `SELECT *` and
gain one core privacy-page `get_post(809)` lookup, for a net **1 query** saved per request. Saved option,
transients, fixtures and normalized HTML are unchanged. See §3.6, §7 and `verification.md` §19.14.

## 2. Runtime inventory (pre-fix)

| Measure | WooCommerce inactive | WooCommerce stub (CLI only) |
|---|---:|---:|
| Registered sections | **27** | **32** |
| Field containers | **148** | **165** |
| Option fields | **136** | **153** |
| UI-only fields (`info`, `section`, `import_export`, `options_object`) | 12 | 12 |
| Duplicate section IDs | 0 | 0 |
| Duplicate field IDs | 0 | 0 |
| Saved `citytours` keys | 158 | 158 |
| Option fields with a saved key | 136 | 152 |
| Config option fields with no saved key | 0 | 1 |

The WooCommerce stub adds five section containers and 17 option fields. Four additional Cart fields are **registered in the config source but silently dropped** (§3.1), so the expected stub count is **169 field containers / 157 option fields** once that section gets a non-empty ID.

The one config option field with no saved key is `shop_header_content`. It is WooCommerce-conditional; with WooCommerce inactive the field is not registered and the saved key is absent. The current raw option nevertheless contains 158 keys because it has four Cart keys, two orphan keys (`custom_css[citytours`, `last_tab`) and all 152 registered WooCommerce-active option fields. *(CSS-1 on 2026-11-16 removed `custom_css[citytours`, so the post-migration option has **157** keys; the audit figures above are the pre-CSS-1 inventory.)*

## 3. Findings

### 3.1 High — the WooCommerce Cart section loses all four fields

`config.php:1715` registers the Cart subsection without an explicit `id`. The English title `Cart` is translated to Arabic (`سلة التسوق`); `Redux::setSection()` derives the section ID with `sanitize_html_class( $section['title'] )`, which returns an empty string for that title. The section is stored under `''`, and `Redux::processFieldsArray()` (`ReduxCore/inc/class.redux_api.php:312-321`) refuses to register fields when the section ID is empty.

Verified result with the WooCommerce stub:

```text
cart_show_cross_sells   registered=no
cart_cross_sells_columns registered=no
cart_cross_sells_count  registered=no
cart_show_mini_cart     registered=no
empty_section_title=سلة التسوق
```

This is not a CLI-only artifact: at audit time `functions.php` included `config.php` before `load_theme_textdomain()`, so WordPress's just-in-time textdomain loading supplied the Arabic title through the same early path that logged `_load_textdomain_just_in_time`. **Fixed in TD-1 (2026-11-15):** the `citytours` textdomain now loads on `after_setup_theme` priority **0** and `config.php` on priority **1**, so the title is translated without the early call. See `verification.md` §19.12.

The four fields are read by the theme:

- `cart_show_cross_sells`: `woocommerce/cart/cart-totals.php:20`, `woocommerce/cart/cross-sells.php:21`
- `cart_cross_sells_columns`, `cart_cross_sells_count`: `woocommerce/cart/cross-sells.php:25-26`
- `cart_show_mini_cart`: `header.php:202`

Current impact is latent because WooCommerce is inactive and the theme integration option is off. If WooCommerce is activated, the Cart settings disappear from Theme Options while the four saved keys remain (`cart_show_cross_sells=false`, `cart_show_mini_cart=false`, `cart_cross_sells_columns=3`, `cart_cross_sells_count=3`). The cross-sell and mini-cart toggles cannot be enabled from the UI.

**Smallest fix (needs approval):** add `'id' => 'cart'` to the section. This changes registration only, not option keys, field IDs, defaults or saved values. The same explicit-ID treatment is advisable for the other title-derived WooCommerce sections (`shop`, `singleproduct`, `woocommerceintegration`) to avoid the same failure if their English titles are translated. No other section currently loses fields.

**Phase 1 applied (2026-11-13):** `'id' => 'cart'` is now present. The WooCommerce-stub inventory reports **32** sections / **169** fields / **157** option fields / **0** duplicates; the `cart` section has **4** fields and all four `cart_*` fields register with `section_id=cart`. The base inventory remains unchanged. See `verification.md` §19.7.

**Phase 2 applied (2026-11-13):** explicit IDs were also added for `woocommerceintegration`, `shop` and `singleproduct`, using the exact values Redux previously derived from the English titles. The WooCommerce-stub section tree is byte-identical before/after; **0** empty or duplicate section IDs remain. See `verification.md` §19.8.

### 3.2 Config reads with no config field (resolved in phase 3)

| Read | Where | Current state | Assessment |
|---|---|---|---|
| `visa_permalink` | `inc/functions/custom-post-types.php:44,99` | **Phase 3 added** `permalink-settings` text field (default empty); saved key still absent | Real gap closed: the visa CPT always registers, and the custom permalink branch can now be configured. |
| `product_header_content` | `inc/functions/template-functions.php:501` | **Phase 3 added** Single Product editor field (WooCommerce-only); saved key still absent | WooCommerce single-product header content now has UI alongside the image/height fields. WooCommerce is inactive today. |
| `header_content` | `inc/functions/template-functions.php:536` | **Phase 3 added** Header Style editor field (default empty); saved key still absent | Generic fallback is now configurable. |
| `fix_ex_rate` | `inc/admin/currencies-admin-panel.php:258` | **Phase 3 added** Currency Settings switch (default `false`); saved key still absent | The manual exchange-rate editor can now be enabled without changing the default hidden behavior. |
| `cc_off_charge`, `vld_credit_card` | hotel/tour order panels (`orders-admin-panel.php:829/942`) | No fields, no saved keys; always false | Security-positive: these gates would expose raw stored card data if enabled. Do **not** add fields; remove the dead display code in a later cleanup. |

The four phase-3 settings remain unset, so existing behavior is unchanged until an administrator saves them.
All four `ct-booking` reads are present in config: `disable_hotel`, `disable_tour`, `hotel_permalink`, `tour_permalink`. The active `ct-booking` plugin does not read any other `$ct_options` key.

### 3.3 Registered fields with no reader

These fields are registered in Theme Options (some only conditionally) but have no reader in the theme or active plugins (including theme JS). They are stored values with no effect.

| Field(s) | Config location | Live value | Evidence |
|---|---|---|---|
| `email` | `config.php:153` | `info@touricoegypt.com` | `contact.php`/endpoint mail uses `get_option('admin_email')`; hotel/tour inquiry mail uses `inquiry_email`; neither reads `$ct_options['email']`. |
| `credit_card` | `config.php:1504` | `''` (false) | Payment flow reads `pay_paypal`; no `$ct_options['credit_card']` read. Visible only when PayPal is enabled. |
| `def_flight_layout` | `config.php:747` | `left` | `flight.php` uses the generic page layout; no read. |
| `flight_header_img` | `config.php:768` | Saved image (Aviation-Homepage-2.jpg) | `flight.php` uses the generic page header helper; no read. |
| `flight_header_img_height` | `config.php:777` | Saved dimensions array | Same. |
| `flight_header_content` | `config.php:787` | `''` | Same. |
| `header_top_bar_login` | `config.php:478` | `1` | `header.php` hardcodes the login/logout block; no read. |
| `header_top_bar_wishlist` | `config.php:487` | `0` | `header.php:148,227` hardcodes wishlist links; setting is ignored. |
| `header_top_bar_enable_custom` | `config.php:505` | `1` | No read. |
| `header_top_bar_custom` | `config.php:529` | `''` | No read. |
| `hotel_district_filter` | `config.php:1083` | `1` | Hotel archive always renders the district filter; no read. |
| `shop_view_mode` | `config.php:1624` | `grid` | WooCommerce-conditional; no reader in the WooCommerce templates. |
| `tripadvisor` | `config.php:1811` | `''` | Footer loops only the eight social keys at `footer.php:68`; not included. |
| `mixcloud` | `config.php:1817` | `''` | Same. |

The other eight social fields (`facebook`, `twitter`, `google`, `instagram`, `pinterest`, `vimeo`, `youtube-play`, `linkedin`) are dynamically used by `footer.php:68-74` and are not dead. `shop_view_mode` is not registered while WooCommerce is inactive; the other 13 are registered in the current config (`credit_card` is hidden unless PayPal is enabled).

**Owner decision (2026-11-14):** retain all no-op/unused fields. Nothing will be deleted, hidden or migrated as
part of this work. The fields remain documented here; only actual code/default/copy defects are being fixed.

### 3.4 Invalid or stale defaults / copy

| Item | Finding | Impact |
|---|---|---|
| `cs_pos` default | Fixed in phase 4: the default is now `right_space` (previously invalid `before`), matching the live saved value; options are `left`, `right`, `left_space`, `right_space`. | A defaults reset now writes a valid setting. `ct_get_price_format()` still falls back to `left` when the option is empty; that fallback was not changed. |
| `def_currency` default | `config.php:843` defaults to `usd`; `ct_get_default_available_currencies()` also defaults to `usd`/`eur`. | The current currency table has only code `1`; the live saved value is `1`. A defaults reset would point at a currency with no table row, so the symbol lookup returns false. Do not change without a migration/activation plan for the currency table. |
| `copyright` default | `Citytours 2015`; live value is Arabic 2024; the importer seed uses 2016. | Cosmetic only; low priority. |
| `map_api_key` copy | Fixed in phase 5: `config.php` now uses the `citytours` textdomain for the title, subtitle and description (previously `trav`). | The strings can now receive the theme's Arabic translations. |
| Demo importer seed | `inc/admin/importer/data/theme_options.php` contains legacy demo PayPal sandbox credentials and `credit_card=1`. | Not the live option, but the seed should be scrubbed before sharing or publishing the theme. This is demo data, not an RDX-4 config fix. |

### 3.5 Orphan option keys

| Key | Size / value | Finding |
|---|---|---|
| `custom_css[citytours` | 871 bytes of CSS | **Resolved by CSS-1 (2026-11-16):** malformed key; `ct_get_custom_css()` reads `$ct_options['custom_css']`, which was empty, so the CSS was not applied. The owner reviewed the payload (mobile footer stacking, `.blog1` grid, Elementor loading overlay, page **28742** ordering) and approved migration. The payload now lives in `custom_css` and the malformed key is gone; the front page emits it in `ct_style_main-inline-css`. Evidence: `verification.md` §19.16. |
| `last_tab` | empty | Redux UI state, harmless. |
| Four `cart_*` keys | saved values | Valid keys that are config-defined but not registered because of §3.1. |

The orphan key is also the reason a no-op Theme Options save drops it (RDX-3). That is upstream Redux save behaviour, not a new regression.

### 3.6 Config load-time query overhead

`config.php:8` calls `get_pages()` for the page dropdown, and the currency fields call `ct_get_all_available_currencies()` (`config.php:842,851`). RDX-2 removed both from normal front-end requests, but `config.php` still runs on every admin and `admin-ajax.php` request, including pages that never render Theme Options. The file also includes `wp-admin/includes/plugin.php` and loads email template files at include time.

**Phase 6 resolved the page/currency part of this:** `ct_options_fields_needed()` gates `$options_pages` and the shared `$ct_currency_options` array so `get_pages()` and the currency-table query run only on Theme Options, `customize.php` and Customizer ajax. Every other admin request now skips both, saving **1 net query** plus the full published-page result set (the removed page query also used to prime the core privacy-page lookup). The `wp-admin/includes/plugin.php` include and the email template includes are unchanged.

The alternative considered was bootstrapping `$ct_options` from `get_option('citytours')` and loading `framework.php` + `config.php` only for Theme Options, Customizer and handlers that need Redux; it stays a separate option if the remaining admin includes prove costly. No caching layer is proposed.

## 4. Plugin alignment

- `ct-booking` (active): all four reads are config-defined. No missing key.
- No other active plugin reads `$ct_options`.
- The `agazat-code`, Elementor, WPBakery, Smart Slider 3 and Social Media Orders plugins do not add `$ct_options` consumers in the scanned code.
- WooCommerce integration is off; all WooCommerce-specific findings are latent until the integration and plugin are enabled.

## 5. Recommendations and approval gates

| Priority | Change | Approval |
|---|---|---|
| P1 | **APPLIED (phases 1-2):** add `'id' => 'cart'` to the WooCommerce Cart subsection, plus explicit IDs for `woocommerceintegration`, `shop` and `singleproduct`. The four Cart fields now register and all title-derived WooCommerce IDs are stable. | Applied 2026-11-13; **approved 2026-11-16**. |
| P1 | **APPLIED (phase 3):** add `visa_permalink`, `product_header_content`, `header_content` and `fix_ex_rate`; all four settings now register and keep their existing fallback until saved. | Applied 2026-11-13; **approved 2026-11-16**. |
| P2 | **Owner decision (2026-11-14): retain all 13 currently registered no-op fields.** No deletion, hiding or option cleanup will be done. They remain registered and documented. | Decided; no code change. |
| P3 | **APPLIED (phases 4-5):** corrected the invalid `cs_pos` default to `right_space` and fixed the `map_api_key` textdomain. Remaining: stale `copyright`; leave `def_currency` alone until the currency-table reset path is designed. | Applied 2026-11-14; other copy/default changes optional. |
| P3 | Scrub the demo importer seed's PayPal sandbox credentials. | Security cleanup; separate approval. |
| P4 | **APPLIED (phase 6):** scoped `get_pages()`/currency options to Theme Options, `customize.php` and Customizer ajax via `ct_options_fields_needed()`; measured dashboard **116 → 115**, order 1403 **101 → 100**, new hotel **122 → 121**, Theme Options **93 → 93**, Customizer **119 → 119** (net **1** query saved plus the page result set). | Applied 2026-11-16; **approved 2026-11-16**. |
| Data | **APPLIED (CSS-1, 2026-11-16):** the owner-reviewed 871 B payload was migrated from `custom_css[citytours` to `custom_css`; the malformed key was removed. Backup: `ct_custom_css_20261116`. | Applied 2026-11-16 with explicit owner approval. |

The smallest safe first change, applied in phases 1-2, was the Cart section ID. It is a registration-only fix,
leaves all option keys and saved values untouched, and unlocks four settings that the theme already reads.
Phase 3 adds the four missing-read settings; they are inert until an administrator saves them.

## 6. No-change statement

The original audit was read-only. **Phases 1-6 (2026-11-13/16)** then changed only
`inc/lib/redux-framework/config.php`: four explicit WooCommerce section IDs (phases 1-2), four missing-read
settings plus one help-copy line (phase 3), the `cs_pos` default (phase 4), the `map_api_key` textdomain
(phase 5) and the field-option query scoping (phase 6); no theme template, plugin, option, schema, role or
capability was changed, and WooCommerce/any plugin
was not activated. The owner also decided to retain all no-op fields. **CSS-1 (2026-11-16)** was a data-only
follow-up (migrated the orphan `custom_css` payload); it did not touch `config.php` or any theme/plugin file. The
audit itself added only the
scripts/evidence under `C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_20261113\`; phase 1 evidence is under
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix1_20261113\`; phase 2 evidence is under
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix2_20261113\`; phase 3 evidence is under
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix3_20261113\`; phase 4 evidence is under
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix4_20261114\`; phase 5 evidence is under
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix5_20261114\`; phase 6 evidence is under
`C:\Users\mohan\AppData\Local\Temp\opencode\ct_admin_scope_20261115\`; documentation updates are under
`agent_docs/`.

## 7. State verification

`verify_state.php` confirms:

- `citytours`: **36,523** bytes, SHA-256 `2AEAA3B8C3B78D4AAA486396766BB8FD5E5AC4A2200532C5639A3636F4B1A027`, **157** keys
  after CSS-1 (was 36,558 B / `037871F3E211B1CC234E08EF73DC11C52E32328F8C405779C01571D0C2E6118D` / 158 keys;
  `custom_css` now holds the 871 B / `8DF70C436E5499D87A1FFD8DCFAECAE3C553A48D58DB3DA4F79CE4DDDF410533` payload
  and `custom_css[citytours` is gone).
- `citytours-transients`: **63** bytes, SHA-256 `D0BC7B0BCE3F39FC19C97539696C33A8B70BD93AE184FAF1E733ACA866A69AA6`.
- Orders **1403** (hotel **33535**) and **1404** (tour **33537**) unchanged; posts **33535/33536/33537** and user **11317** unchanged.
- `config.php` SHA-256 `D04A89FF635B35613D04E86058A20F3C8CE2153A457948AEF3BFBB481260FF38` after the phase 6 change (82,754 bytes, 1934 lines); it was `71833FC4BE0255C1D7D81814BB625BBF89C440584948F709226D53FFE5351AFD` after phases 1-5, and the pre-fix hash was `476E419DE1EC0F99E3265A3B00FF6A44DB927E19FCB6DE79111C9395CD758606`. `functions.php` SHA-256 `330C28EEB5B04F55811356B2234E85E168C0B82A7424500E09FAE0BDB316B3C1` after TD-1, unchanged by RDX-4.
- Current inventories after phases 3-5: base **27** sections / **151** fields / **139** option fields; WooCommerce stub **32 / 173 / 161**; **0** duplicate section/field IDs; `product_header_content` is present only in the stub. The phase-2 WooCommerce-stub section tree remains byte-identical to its pre-phase-2 state (SHA-256 `2D0FB519...16AEE`); phases 3-5 do not alter existing section IDs or field counts.
- Phase 3 registered `header_content` (`header-settings`, editor), `fix_ex_rate` (`currency-settings`, switch, default `false`), `visa_permalink` (`permalink-settings`, text, default empty) and `product_header_content` (`singleproduct`, editor, WooCommerce-only). No saved key was added.
- Phase 4 set `cs_pos` default to `right_space`, which is the live saved value and one of the allowed options; the empty-option fallback in `ct_get_price_format()` remains `left`. No saved key or output changed.
- Phase 5 changed the three `map_api_key` strings from `trav` to `citytours`; the field still registers as `text` and no saved key or output changed.
- Phase 6 gated `$options_pages` and the shared `$ct_currency_options` behind `ct_options_fields_needed()`; Theme Options still renders **14** page dropdowns with **34** options including page **809**, `def_currency` still lists the currency row, and the five-screen query A/B saved **1** net query on the three scoped screens. No saved key or output changed.
- **Owner decision:** all no-op/unused fields are retained; none will be deleted or hidden.
- **Owner sign-off (2026-11-16):** phases 1-6 are approved ("اعتمد ماهو منفذ") on the test copy; production rollout is still separate.
- **TDX-2 (2026-11-16, separate task):** the three `map_api_key` Arabic strings are now translated in the theme `languages/ar.po`/`ar.mo` (27 -> 30) and in the live language pack `wp-content/languages/themes/citytours-ar.po`/`.mo` (536 -> 539). No `config.php` change; see `verification.md` §19.15.
- **CSS-1 (2026-11-16, data-only):** the owner-approved orphan payload was migrated into `custom_css`; the malformed `custom_css[citytours` key and the two admin-GET strays were removed. No file change; front page **200** emits the payload in `ct_style_main-inline-css`; see `verification.md` §19.16.
- `mu-plugins` is empty; no audit plugin remains.
- Rewrite signature is present and stable; no audit fixture was written.

## 8. Artifacts

`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_20261113\`

- `config_inventory.json` / `config_inventory_wc.json` — section/field inventories (base and WooCommerce stub).
- `redux_raw_sections.json` — raw registered sections, including the empty Cart section.
- `alignment_report.json` — cross-reference summary, used-not-config, config-not-used, raw-not-config, config-not-raw and focus rows.
- `ct_options_usage.json` — literal `$ct_options` usage scan.
- `selected_values.json` — selected live saved values.
- `currency_state.json` — currency table/default state.
- `state_verify.json` — option/fixture/hash verification.
- `verify_state.php`, `dump_config.php`, `raw_sections.php`, `scan_ct_options.php`, `compare.php`, `dump_selected.php`, `cart_field_check.php`, `custom_css_check.php` — read-only audit scripts.

`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix1_20261113\`

- `config.php.before` — pre-fix file, SHA-256 `476E419D...758606`.
- `config_inventory_before.json` / `config_inventory_wc_before.json` — pre-fix inventories.
- `verify_fix1.php` / `rdx4_fix1_verify.json` / `rdx4_fix1_verify_wc.json` — post-fix registration and saved-option verification.
- `session_check.php` — read-only auth/session inspection used while checking HTTP availability.

`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix2_20261113\`

- `config.php.before` — phase 2 pre-fix file, SHA-256 `1D0F8F25...9F0A3`.
- `sections_before.json` / `sections_after.json` — WooCommerce-stub section trees; byte-identical, SHA-256 `2D0FB519...16AEE`.
- `dump_sections.php` — read-only section-tree dumper.

`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix3_20261113\`

- `config.php.before` — phase 3 pre-fix file, SHA-256 `A5C5DAAB...FF7E6D`.
- `verify_fix3.php` — read-only registration/state verifier.
- `verify_fix3.json` / `verify_fix3_wc.json` — base and WooCommerce-stub verification output.

`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix4_20261114\`

- `config.php.before` — phase 4 pre-fix file, SHA-256 `81CB98CD...6540C`.
- `verify_fix4.php` — read-only `cs_pos`/format/state verifier.
- `verify_fix4.json` — phase 4 verification output.

`C:\Users\mohan\AppData\Local\Temp\opencode\ct_rdx4_fix5_20261114\`

- `config.php.before` — phase 5 pre-fix file, SHA-256 `FC59FF92...47C8`.
- `verify_fix5.php` — read-only textdomain/registration/state verifier.
- `verify_fix5.json` — phase 5 verification output.

`C:\Users\mohan\AppData\Local\Temp\opencode\ct_admin_scope_20261115\`

- `config.php.before` / `config.php.after` — phase 6 before/after files, SHA-256 `71833FC4...1AFD` / `D04A89FF...FF38`.
- `measure.ps1` — 5-screen authenticated A/B runner.
- `diff_audit.php` / `cmp_html.php` / `cmp_ctx.php` / `check_dropdowns.php` — query-log diff, normalized HTML comparison and Theme Options dropdown checks.
- `query_audit_base2.log` / `query_audit.log` — baseline/after per-query logs; screen HTML captures `base2_*.html` / `after2_*.html`.
- `cleanup_autodrafts.php` — deleted the four test auto-drafts (33547-33550).
