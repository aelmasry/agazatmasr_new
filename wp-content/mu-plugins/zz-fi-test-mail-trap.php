<?php
// TEMPORARY test trap (flight inquiry E2E): blocks real mail, logs it. Delete after testing.
add_filter('pre_wp_mail', function ($null, $atts) {
    file_put_contents(sys_get_temp_dir() . '/fi-mail-trap.log', json_encode(array('to' => $atts['to'], 'subject' => $atts['subject'], 'headers' => $atts['headers']), JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
    return true;
}, 10, 2);
