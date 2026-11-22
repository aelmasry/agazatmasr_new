<?php
/**
 * Flight inquiry: submission endpoint.
 *
 * One callback serves both transports:
 * - admin-ajax.php (the form's JS) -> JSON response,
 * - admin-post.php (no-JS fallback) -> redirect back to the form page.
 *
 * Flow: method + nonce -> spam guards -> rate limit -> validate -> save -> mail.
 * The inquiry is saved before mailing, so a mail failure never loses a lead.
 *
 * @package citytours
 */

if (!defined('ABSPATH')) {
    exit;
}

const AGZ_FI_ACTION        = 'agz_flight_inquiry';
const AGZ_FI_NONCE         = 'agz_fi_nonce';
const AGZ_FI_MIN_FILL_SECS = 3;   // Faster than this is a bot.
const AGZ_FI_RATE_LIMIT    = 5;   // Submissions per IP ...
const AGZ_FI_RATE_WINDOW   = 600; // ... per 10 minutes.

function agz_fi_handle_submission()
{
    if (!isset($_SERVER['REQUEST_METHOD']) || 'POST' !== $_SERVER['REQUEST_METHOD']) {
        agz_fi_respond(false, 'طلب غير صالح.', array(), 405);
    }

    $nonce = isset($_POST[AGZ_FI_NONCE]) ? sanitize_text_field(wp_unslash($_POST[AGZ_FI_NONCE])) : '';
    if (!wp_verify_nonce($nonce, AGZ_FI_ACTION)) {
        agz_fi_respond(false, 'انتهت صلاحية الصفحة. برجاء تحديث الصفحة والمحاولة مرة أخرى.', array(), 403);
    }

    // Bots get a fake success so they learn nothing.
    if (agz_fi_is_bot($_POST)) {
        agz_fi_respond(true, agz_fi_success_message());
    }

    if (!agz_fi_rate_limit_allows()) {
        agz_fi_respond(false, 'تم استلام عدة طلبات من جهازك. برجاء المحاولة بعد قليل أو التواصل معنا هاتفيًا.', array(), 429);
    }

    $result = agz_fi_validate(wp_unslash($_POST));
    if ($result['errors']) {
        agz_fi_respond(false, 'برجاء مراجعة الحقول المطلوبة.', $result['errors'], 422);
    }

    $post_id = agz_fi_create_inquiry($result['data']);
    if (is_wp_error($post_id) || !$post_id) {
        agz_fi_respond(false, 'حدث خطأ غير متوقع. برجاء المحاولة مرة أخرى أو التواصل معنا هاتفيًا.', array(), 500);
    }
    agz_fi_rate_limit_record();

    $sent = agz_fi_send_notification($post_id, $result['data']);
    update_post_meta($post_id, AGZ_FI_META . 'mail_sent', $sent ? '1' : '0');

    agz_fi_respond(true, agz_fi_success_message());
}

function agz_fi_success_message()
{
    return 'تم استلام طلبك بنجاح، وسيتواصل معك فريقنا قريبًا لتأكيد تفاصيل الرحلة.';
}

/**
 * Honeypot + signed time trap.
 *
 * @param array $post Raw $_POST.
 */
function agz_fi_is_bot(array $post)
{
    if (!empty($post['agz_fi_website'])) {
        return true;
    }

    $stamp = isset($post['agz_fi_ts']) ? sanitize_text_field(wp_unslash($post['agz_fi_ts'])) : '';
    $parts = explode('|', $stamp, 2);
    if (count($parts) !== 2 || !ctype_digit($parts[0]) || !hash_equals(agz_fi_sign_time($parts[0]), $parts[1])) {
        return true;
    }

    return (time() - (int) $parts[0]) < AGZ_FI_MIN_FILL_SECS;
}

/**
 * Signed render timestamp for the time trap (stops forged "old" timestamps).
 */
function agz_fi_time_token()
{
    $now = (string) time();

    return $now . '|' . agz_fi_sign_time($now);
}

function agz_fi_sign_time($time)
{
    return hash_hmac('sha256', AGZ_FI_ACTION . '|' . $time, wp_salt('nonce'));
}

/**
 * Per-IP counter of saved inquiries, stored as a transient (no session, no table).
 * Only saved inquiries count, so a visitor fixing validation errors is never blocked.
 *
 * @return string Transient key, or '' when the client IP is unknown.
 */
function agz_fi_rate_limit_key()
{
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    // Behind a reverse proxy/CDN, hook this filter to return the real client IP.
    $ip = (string) apply_filters('agz_flight_inquiry_client_ip', $ip);

    return $ip === '' ? '' : 'agz_fi_rl_' . hash_hmac('sha256', $ip, wp_salt('nonce'));
}

function agz_fi_rate_limit_allows()
{
    $key = agz_fi_rate_limit_key();

    return $key === '' || (int) get_transient($key) < AGZ_FI_RATE_LIMIT;
}

function agz_fi_rate_limit_record()
{
    $key = agz_fi_rate_limit_key();
    if ($key === '') {
        return;
    }

    // Sliding window: each saved inquiry extends the expiry.
    set_transient($key, (int) get_transient($key) + 1, AGZ_FI_RATE_WINDOW);
}

/**
 * Send the result and stop.
 *
 * @param bool                  $success
 * @param string                $message
 * @param array<string,string>  $errors Field => message.
 * @param int                   $status HTTP status for JSON responses.
 */
function agz_fi_respond($success, $message, array $errors = array(), $status = 200)
{
    if (wp_doing_ajax()) {
        wp_send_json(
            array(
                'success' => (bool) $success,
                'data'    => array('message' => $message, 'errors' => (object) $errors),
            ),
            $status
        );
    }

    // No-JS fallback: Post/Redirect/Get back to the form page.
    $page_id = isset($_POST['agz_fi_page']) ? absint($_POST['agz_fi_page']) : 0;
    $target  = ($page_id && 'page' === get_post_type($page_id) && 'publish' === get_post_status($page_id))
        ? get_permalink($page_id)
        : home_url('/');

    $target = add_query_arg('flight_inquiry', $success ? 'sent' : 'error', $target) . '#flight-inquiry';

    wp_safe_redirect($target, 303);
    exit;
}
