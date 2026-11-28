<?php
/**
 * Flight inquiry: company notification email.
 *
 * From uses the site's own domain (SPF/DMARC friendly); the customer goes in
 * Reply-To, so "Reply" in the mail client answers them directly. The old
 * contact form put the visitor's address in From, which receiving servers
 * reject as spoofing.
 *
 * @package citytours
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Where notifications go: Theme Options "E-Mail of inquiry", then
 * "E-Mail of admin", then the WordPress admin email.
 */
function agz_fi_recipient()
{
    global $ct_options;

    $candidates = array(
        $ct_options['inquiry_email'] ?? '',
        $ct_options['email'] ?? '',
        get_option('admin_email'),
    );

    $to = '';
    foreach ($candidates as $candidate) {
        if (is_email($candidate)) {
            $to = $candidate;
            break;
        }
    }

    return apply_filters('agz_flight_inquiry_recipient', $to);
}

/**
 * wa.me link. Local Egyptian mobiles (01xxxxxxxxx) get the 20 country code.
 */
function agz_fi_whatsapp_url($phone)
{
    $digits = preg_replace('/\D+/', '', (string) $phone);
    if (preg_match('/^01\d{9}$/', $digits)) {
        $digits = '2' . $digits;
    }

    return $digits === '' ? '' : 'https://wa.me/' . $digits;
}

/**
 * A display name safe for an address header (no quotes, brackets, commas or line breaks).
 */
function agz_fi_header_name($name)
{
    $name = preg_replace('/[\r\n"<>,;:\\\\]+/', ' ', (string) $name);

    return trim(preg_replace('/\s+/u', ' ', $name));
}

/**
 * Send the notification. Returns false on failure; the inquiry is already
 * saved by then, so a mail problem never loses a lead.
 *
 * @param int                 $post_id
 * @param array<string,mixed> $data Validated inquiry data.
 * @return bool
 */
function agz_fi_send_notification($post_id, array $data)
{
    $to = agz_fi_recipient();
    if ($to === '') {
        return false;
    }

    $site_name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $host      = wp_parse_url(home_url(), PHP_URL_HOST);
    $host      = preg_replace('/^www\./i', '', (string) $host);
    $from      = apply_filters('agz_flight_inquiry_from_email', 'noreply@' . $host);

    $headers = array(
        'Content-Type: text/html; charset=UTF-8',
        sprintf('From: %s <%s>', agz_fi_header_name($site_name), $from),
    );
    if (!empty($data['email']) && is_email($data['email'])) {
        $headers[] = sprintf('Reply-To: %s <%s>', agz_fi_header_name($data['full_name']), $data['email']);
    }

    $subject = sprintf('طلب طيران جديد: %s — %s', agz_fi_route_summary($data), $data['full_name']);
    if ('1' === $data['flexible_dates']) {
        $subject .= ' (مواعيد مرنة)';
    }

    return wp_mail($to, $subject, agz_fi_email_body($post_id, $data), $headers);
}

/**
 * RTL HTML body with inline styles (mail clients ignore <style> blocks).
 */
function agz_fi_email_body($post_id, array $data)
{
    $rows = '';
    foreach (agz_fi_display_rows($data) as $key => $row) {
        $label = $row['label'];
        $value = $row['value'];
        if ($value === '') {
            continue;
        }

        if ('phone' === $key) {
            $cell = sprintf(
                '<a href="tel:%1$s" style="color:#e04f67;" dir="ltr">%2$s</a> &nbsp;|&nbsp; <a href="%3$s" style="color:#25a244;">واتساب</a>',
                esc_attr($value),
                esc_html($value),
                esc_url(agz_fi_whatsapp_url($value))
            );
        } elseif ('email' === $key) {
            $cell = sprintf('<a href="mailto:%1$s" style="color:#e04f67;" dir="ltr">%2$s</a>', esc_attr($value), esc_html($value));
        } elseif ('notes' === $key) {
            $cell = nl2br(esc_html($value));
        } elseif ('flexible_dates' === $key && '1' === $data['flexible_dates']) {
            $cell = '<strong style="color:#0a4b78;">' . esc_html($value) . '</strong>';
        } else {
            $cell = esc_html($value);
        }

        $rows .= sprintf(
            '<tr><th style="text-align:right;padding:10px 12px;background:#f7f7f7;border-bottom:1px solid #eee;width:35%%;font-weight:bold;">%s</th>'
            . '<td style="text-align:right;padding:10px 12px;border-bottom:1px solid #eee;">%s</td></tr>',
            esc_html($label),
            $cell
        );
    }

    $admin_url = admin_url('post.php?post=' . (int) $post_id . '&action=edit');

    return '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"></head>'
        . '<body style="margin:0;padding:20px;background:#f2f2f2;font-family:Tahoma,Arial,sans-serif;font-size:14px;color:#333;direction:rtl;">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;margin:0 auto;background:#fff;border-radius:6px;overflow:hidden;">'
        . '<tr><td style="background:#e04f67;color:#fff;padding:16px 20px;font-size:18px;font-weight:bold;text-align:right;">طلب حجز طيران جديد</td></tr>'
        . '<tr><td style="padding:0;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0">' . $rows . '</table></td></tr>'
        . '<tr><td style="padding:18px 20px;text-align:right;">'
        . '<a href="' . esc_url($admin_url) . '" style="display:inline-block;background:#333;color:#fff;text-decoration:none;padding:10px 18px;border-radius:4px;">عرض الطلب في لوحة التحكم</a>'
        . '</td></tr>'
        . '<tr><td style="padding:12px 20px;font-size:12px;color:#999;text-align:right;border-top:1px solid #eee;">'
        . esc_html(sprintf('رقم الطلب #%d — %s', $post_id, wp_date('Y-m-d H:i')))
        . '</td></tr>'
        . '</table></body></html>';
}
