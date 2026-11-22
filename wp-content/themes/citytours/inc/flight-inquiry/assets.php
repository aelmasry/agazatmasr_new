<?php
/**
 * Flight inquiry: front-end assets, loaded only on the form's page template.
 *
 * The datepicker, its Arabic locale and date-range.js are already enqueued
 * site-wide by ct_enqueue_scripts(), so this adds just one small JS and CSS file.
 *
 * @package citytours
 */

if (!defined('ABSPATH')) {
    exit;
}

const AGZ_FI_TEMPLATE = 'flight-booking.php';

function agz_fi_enqueue_assets()
{
    if (!is_page_template(AGZ_FI_TEMPLATE)) {
        return;
    }

    $dir = get_template_directory();
    $uri = get_template_directory_uri();

    wp_enqueue_style(
        'agz-flight-inquiry',
        $uri . '/css/flight-inquiry.css',
        array('mq_custom'),
        (string) filemtime($dir . '/css/flight-inquiry.css')
    );

    $deps = array('jquery');
    foreach (array('ct_script_datepicker', 'ct_script_date_range') as $handle) {
        if (wp_script_is($handle, 'registered')) {
            $deps[] = $handle;
        }
    }

    wp_enqueue_script(
        'agz-flight-inquiry',
        $uri . '/js/flight-inquiry.js',
        $deps,
        (string) filemtime($dir . '/js/flight-inquiry.js'),
        true
    );

    wp_localize_script('agz-flight-inquiry', 'agzFlightInquiry', array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'i18n'    => array(
            'sending' => 'جارِ الإرسال...',
            'failed'  => 'تعذر الاتصال بالخادم. برجاء المحاولة مرة أخرى أو التواصل معنا هاتفيًا.',
        ),
    ));
}
// After ct_enqueue_scripts (priority 10) so the theme's handles are registered.
add_action('wp_enqueue_scripts', 'agz_fi_enqueue_assets', 20);
