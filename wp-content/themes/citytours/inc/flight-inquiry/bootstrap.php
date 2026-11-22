<?php
/**
 * Flight inquiry module.
 *
 * Front end: page template flight-booking.php ("Flight Inquiry Form").
 * Storage:   private post type agz_flight_inquiry (wp-admin > طلبات الطيران).
 * Endpoint:  action "agz_flight_inquiry" on admin-ajax.php (JS) and
 *            admin-post.php (no-JS fallback).
 *
 * @package citytours
 */

if (!defined('ABSPATH')) {
    exit;
}

$agz_fi_dir = __DIR__;

require_once $agz_fi_dir . '/fields.php';
require_once $agz_fi_dir . '/post-type.php';
require_once $agz_fi_dir . '/mailer.php';
require_once $agz_fi_dir . '/handler.php';
require_once $agz_fi_dir . '/assets.php';

if (is_admin()) {
    require_once $agz_fi_dir . '/admin.php';
}

unset($agz_fi_dir);

add_action('init', 'agz_fi_register_post_type');

foreach (array('wp_ajax_', 'wp_ajax_nopriv_', 'admin_post_', 'admin_post_nopriv_') as $agz_fi_hook) {
    add_action($agz_fi_hook . AGZ_FI_ACTION, 'agz_fi_handle_submission');
}
unset($agz_fi_hook);
