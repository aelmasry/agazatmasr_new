<?php
/**
 * Flight inquiry storage: a private, admin-only custom post type.
 *
 * Inquiries hold customer PII (name, phone, email), so the post type is not
 * public/queryable and every capability maps to editor level
 * (edit_others_posts) instead of the default post caps, which would expose
 * the list to authors and contributors. Nobody can create one from wp-admin.
 *
 * @package citytours
 */

if (!defined('ABSPATH')) {
    exit;
}

const AGZ_FI_POST_TYPE = 'agz_flight_inquiry';
const AGZ_FI_META      = '_agz_fi_'; // Meta key prefix; leading "_" hides it from the Custom Fields box.

function agz_fi_register_post_type()
{
    $manage = 'edit_others_posts';
    $delete = 'delete_others_posts';

    register_post_type(AGZ_FI_POST_TYPE, array(
        'labels' => array(
            'name'               => 'طلبات الطيران',
            'singular_name'      => 'طلب طيران',
            'menu_name'          => 'طلبات الطيران',
            'all_items'          => 'كل الطلبات',
            'edit_item'          => 'تفاصيل الطلب',
            'view_item'          => 'عرض الطلب',
            'search_items'       => 'بحث في الطلبات',
            'not_found'          => 'لا توجد طلبات',
            'not_found_in_trash' => 'لا توجد طلبات في سلة المهملات',
        ),
        'public'              => false,
        'publicly_queryable'  => false,
        'exclude_from_search' => true,
        'show_in_nav_menus'   => false,
        'show_in_rest'        => false,
        'show_ui'             => true,
        'show_in_menu'        => true,
        'menu_position'       => 26,
        'menu_icon'           => 'dashicons-airplane',
        'supports'            => array('title'),
        'rewrite'             => false,
        'query_var'           => false,
        'can_export'          => true,
        'map_meta_cap'        => false,
        'capabilities'        => array(
            'create_posts'           => 'do_not_allow',
            'edit_post'              => $manage,
            'read_post'              => $manage,
            'delete_post'            => $delete,
            'edit_posts'             => $manage,
            'edit_others_posts'      => $manage,
            'edit_published_posts'   => $manage,
            'edit_private_posts'     => $manage,
            'publish_posts'          => $manage,
            'read_private_posts'     => $manage,
            'delete_posts'           => $delete,
            'delete_others_posts'    => $delete,
            'delete_published_posts' => $delete,
            'delete_private_posts'   => $delete,
        ),
    ));
}

/**
 * Read one inquiry's stored fields.
 *
 * @return array<string,mixed>
 */
function agz_fi_get_inquiry($post_id)
{
    $fields = array_merge(agz_fi_stored_fields(), array('status', 'admin_notes', 'mail_sent'));

    $data = array();
    foreach ($fields as $field) {
        $data[$field] = get_post_meta($post_id, AGZ_FI_META . $field, true);
    }

    if (!array_key_exists($data['status'], agz_fi_statuses())) {
        $data['status'] = 'new';
    }

    // Only multi-destination inquiries store legs; keep the shape predictable.
    $legs         = is_array($data['legs']) ? $data['legs'] : array();
    $data['legs'] = array();
    foreach ($legs as $leg) {
        if (is_array($leg)) {
            $data['legs'][] = array(
                'from' => (string) ($leg['from'] ?? ''),
                'to'   => (string) ($leg['to'] ?? ''),
                'date' => (string) ($leg['date'] ?? ''),
            );
        }
    }

    return $data;
}

/**
 * Persist a validated inquiry.
 *
 * @param array<string,mixed> $data Output of agz_fi_validate().
 * @return int|WP_Error Post ID.
 */
function agz_fi_create_inquiry(array $data)
{
    $title = sprintf('%s — %s', $data['full_name'], agz_fi_route_summary($data));

    $meta = array();
    foreach (agz_fi_stored_fields() as $field) {
        // Skip empty legs so one-way/round-trip records carry no stray meta.
        if ('legs' === $field && empty($data['legs'])) {
            continue;
        }
        $meta[AGZ_FI_META . $field] = $data[$field];
    }
    $meta[AGZ_FI_META . 'status'] = 'new';

    // wp_insert_post() unslashes the title and meta_input values; slash them
    // so a "\" typed by the customer is stored as-is.
    return wp_insert_post(array(
        'post_type'   => AGZ_FI_POST_TYPE,
        'post_status' => 'publish', // Not public: the post type itself is non-queryable.
        'post_title'  => wp_slash($title),
        'post_author' => 0,
        'meta_input'  => wp_slash($meta),
    ), true);
}
