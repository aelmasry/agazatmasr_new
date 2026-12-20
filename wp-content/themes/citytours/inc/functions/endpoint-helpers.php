<?php
if (!defined('ABSPATH')) {
    exit;
}

/*
 * Shared helpers for the directly-loaded mail/review endpoints.
 *
 * These functions are intentionally small and dependency-free so they can be
 * used from both WordPress templates and assets/*.php endpoints after wp-load.
 */

if (!function_exists('ct_endpoint_client_ip')) {
    function ct_endpoint_client_ip()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? wp_unslash($_SERVER['REMOTE_ADDR']) : '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }
}

if (!function_exists('ct_endpoint_review_ip')) {
    function ct_endpoint_review_ip()
    {
        $ip = ct_endpoint_client_ip();

        if ('' === $ip) {
            return '';
        }

        // Store a canonical IPv4/IPv6 address (wp_ct_reviews.reviewer_ip is varchar(45)).
        $packed = inet_pton($ip);

        return (false === $packed) ? '' : inet_ntop($packed);
    }
}

if (!function_exists('ct_endpoint_rate_limit')) {
    function ct_endpoint_rate_limit($action, $limit = 5, $window = 600)
    {
        $ip = ct_endpoint_client_ip();
        if ('' === $ip) {
            return true;
        }

        $key = 'ct_rl_' . md5($action . '|' . $ip);
        $count = (int) get_transient($key);
        if ($count >= (int) $limit) {
            return false;
        }

        set_transient($key, $count + 1, (int) $window);
        return true;
    }
}

if (!function_exists('ct_endpoint_verify_nonce')) {
    function ct_endpoint_verify_nonce($action, $field)
    {
        if (!isset($_POST[$field])) {
            return false;
        }

        $nonce = sanitize_text_field(wp_unslash($_POST[$field]));
        return (bool) wp_verify_nonce($nonce, $action);
    }
}

if (!function_exists('ct_endpoint_honeypot_ok')) {
    function ct_endpoint_honeypot_ok($field = 'ct_hp')
    {
        return empty($_POST[$field]);
    }
}

if (!function_exists('ct_endpoint_header_value')) {
    function ct_endpoint_header_value($value)
    {
        $value = wp_strip_all_tags((string) $value);
        $value = preg_replace('/[\x00-\x1F\x7F]/', '', $value);
        $value = str_ireplace(array('%0a', '%0d'), '', $value);
        return trim($value);
    }
}

if (!function_exists('ct_endpoint_header_name')) {
    function ct_endpoint_header_name($value)
    {
        $value = ct_endpoint_header_value($value);
        return trim(str_replace(array('<', '>', '"', ',', ';', ':', '@'), '', $value));
    }
}

if (!function_exists('ct_endpoint_send_mail')) {
    function ct_endpoint_send_mail($to, $subject, $html, $reply_to_email = '', $reply_to_name = '')
    {
        $to = sanitize_email($to);
        if (!is_email($to)) {
            return false;
        }

        $from_email = sanitize_email(get_option('admin_email'));
        if (!is_email($from_email)) {
            $host = wp_parse_url(home_url(), PHP_URL_HOST);
            $from_email = 'wordpress@' . ($host ? $host : 'localhost');
        }

        $from_name = ct_endpoint_header_name(get_bloginfo('name'));
        if ('' === $from_name) {
            $from_name = 'Website';
        }

        $headers = array('Content-Type: text/html; charset=UTF-8');
        $headers[] = 'From: ' . $from_name . ' <' . $from_email . '>';

        if ($reply_to_email && is_email($reply_to_email)) {
            $reply_name = ct_endpoint_header_name($reply_to_name);
            $headers[] = 'Reply-To: ' . ($reply_name ? $reply_name . ' ' : '') . '<' . sanitize_email($reply_to_email) . '>';
        }

        return (bool) wp_mail($to, ct_endpoint_header_value($subject), $html, $headers);
    }
}

if (!function_exists('ct_endpoint_output_error')) {
    function ct_endpoint_output_error($message)
    {
        echo '<div class="error_message">' . esc_html($message) . '</div>';
    }
}

if (!function_exists('ct_endpoint_legacy_review')) {
    /**
     * Handle one of the legacy assets/review_*.php endpoints.
     *
     * @param string $type hotel|restaurant|tour|transfer
     */
    function ct_endpoint_legacy_review($type)
    {
        $configs = array(
            'hotel' => array(
                'subject' => 'Citytours Hotel Review',
                'entity_field' => 'hotel_name',
                'entity_label' => 'Hotel',
                'ratings' => array(
                    'room_type_review' => 'Room type',
                    'cleanliness_review' => 'Cleanliness',
                    'comfort_review' => 'Comfort',
                    'price_review' => 'Room price',
                    'quality_review' => 'Quality',
                ),
            ),
            'restaurant' => array(
                'subject' => 'Citytours Restaurant Review',
                'entity_field' => 'restaurant_name',
                'entity_label' => 'Restaurant',
                'ratings' => array(
                    'position_review' => 'Position',
                    'service_review' => 'Service',
                    'price_review' => 'Price',
                    'quality_review' => 'Quality food',
                ),
            ),
            'tour' => array(
                'subject' => 'Citytours Tour Review',
                'entity_field' => 'tour_name',
                'entity_label' => 'Tour',
                'ratings' => array(
                    'position_review' => 'Position',
                    'guide_review' => 'Tourist guide',
                    'price_review' => 'Tour price',
                    'quality_review' => 'Quality',
                ),
            ),
            'transfer' => array(
                'subject' => 'Citytours Transfer Review',
                'entity_field' => 'transfer_name',
                'entity_label' => 'Transfer',
                'ratings' => array(
                    'comfort_review' => 'Comfort',
                    'punctuality_review' => 'Punctuality',
                    'price_review' => 'Service price',
                    'kindness_review' => 'Kindness',
                ),
            ),
        );

        if (!isset($configs[$type])) {
            status_header(400);
            exit;
        }

        if (!isset($_SERVER['REQUEST_METHOD']) || 'POST' !== $_SERVER['REQUEST_METHOD']) {
            status_header(405);
            exit;
        }

        $config = $configs[$type];

        if (!ct_endpoint_verify_nonce('ct_legacy_review', 'ct_review_nonce')) {
            ct_endpoint_output_error('Sorry, your nonce did not verify.');
            return;
        }

        if (!ct_endpoint_honeypot_ok()) {
            ct_endpoint_output_error('Sorry, your submission could not be processed.');
            return;
        }

        if (!ct_endpoint_rate_limit('legacy_review_' . $type, 3, 600)) {
            ct_endpoint_output_error('Too many requests. Please try again later.');
            return;
        }

        $name = isset($_POST['name_review']) ? sanitize_text_field(wp_unslash($_POST['name_review'])) : '';
        $lastname = isset($_POST['lastname_review']) ? sanitize_text_field(wp_unslash($_POST['lastname_review'])) : '';
        $email = isset($_POST['email_review']) ? sanitize_email(wp_unslash($_POST['email_review'])) : '';
        $entity = isset($_POST[$config['entity_field']]) ? sanitize_text_field(wp_unslash($_POST[$config['entity_field']])) : '';
        $review_text = isset($_POST['review_text']) ? sanitize_textarea_field(wp_unslash($_POST['review_text'])) : '';

        if ('' === $name || '' === $lastname) {
            ct_endpoint_output_error('You must enter your name and last name.');
            return;
        }
        if (!is_email($email)) {
            ct_endpoint_output_error('Please enter a valid email address.');
            return;
        }
        if ('' === $review_text) {
            ct_endpoint_output_error('Please enter your review.');
            return;
        }
        if (strlen($review_text) > 5000) {
            ct_endpoint_output_error('Your review is too long.');
            return;
        }

        $rating_lines = array();
        foreach ($config['ratings'] as $field => $label) {
            $raw_rating = isset($_POST[$field]) ? sanitize_text_field(wp_unslash($_POST[$field])) : '';
            if ('' === $raw_rating || !is_numeric($raw_rating)) {
                ct_endpoint_output_error('Please rate ' . $label . '.');
                return;
            }

            $rating = (float) $raw_rating;
            if ($rating < 0 || $rating > 5) {
                ct_endpoint_output_error('Please enter a valid rating for ' . $label . '.');
                return;
            }

            $rating_lines[] = array($label, $rating);
        }

        if ('' === $entity) {
            $entity = $config['entity_label'];
        }

        $body = '<html><body>';
        $body .= '<p>You have been contacted by <strong>' . esc_html($name . ' ' . $lastname) . '</strong> with the following ' . esc_html($config['entity_label']) . ' review:</p>';
        $body .= '<p><strong>' . esc_html($entity) . '</strong></p>';
        $body .= '<table>';
        foreach ($rating_lines as $rating_line) {
            $body .= '<tr><th>' . esc_html($rating_line[0]) . '</th><td>' . esc_html($rating_line[1]) . '</td></tr>';
        }
        $body .= '</table>';
        $body .= '<p>' . nl2br(esc_html($review_text)) . '</p>';
        $body .= '<p>Contact: ' . esc_html($email) . '</p>';
        $body .= '</body></html>';

        $sent = ct_endpoint_send_mail(get_option('admin_email'), $config['subject'], $body, $email, $name . ' ' . $lastname);

        if ($sent) {
            echo '<div id="success_page" style="padding:20px 0">';
            echo '<strong>Email Sent.</strong><br>';
            echo 'Thank you <strong>' . esc_html($name) . '</strong>, your review has been submitted.';
            echo '</div>';
        } else {
            ct_endpoint_output_error('An error occurred while sending your review.');
        }
    }
}
