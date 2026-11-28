<?php
/**
 * Flight inquiry: wp-admin list and detail screens (loaded only in wp-admin).
 *
 * The customer's submission is read-only here; staff change only the
 * workflow status and their own internal notes.
 *
 * @package citytours
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('manage_' . AGZ_FI_POST_TYPE . '_posts_columns', 'agz_fi_admin_columns');
add_action('manage_' . AGZ_FI_POST_TYPE . '_posts_custom_column', 'agz_fi_admin_column_content', 10, 2);
add_action('restrict_manage_posts', 'agz_fi_admin_status_filter');
add_action('pre_get_posts', 'agz_fi_admin_filter_query');
add_filter('post_row_actions', 'agz_fi_admin_row_actions', 10, 2);
add_action('add_meta_boxes_' . AGZ_FI_POST_TYPE, 'agz_fi_admin_meta_boxes');
add_action('save_post_' . AGZ_FI_POST_TYPE, 'agz_fi_admin_save');
add_action('admin_head', 'agz_fi_admin_styles');

function agz_fi_admin_columns($columns)
{
    return array(
        'cb'            => $columns['cb'],
        'title'         => 'الطلب',
        'agz_contact'   => 'التواصل',
        'agz_travel'    => 'الرحلة',
        'agz_passenger' => 'المسافرين',
        'agz_status'    => 'الحالة',
        'date'          => 'تاريخ الاستلام',
    );
}

function agz_fi_admin_column_content($column, $post_id)
{
    $item = agz_fi_get_inquiry($post_id);

    switch ($column) {
        case 'agz_contact':
            agz_fi_admin_contact_links($item);
            break;

        case 'agz_travel':
            $types = agz_fi_trip_types();
            echo esc_html($item['travel_date']);
            if (!empty($item['return_date'])) {
                echo ' ← ' . esc_html($item['return_date']);
            }
            echo '<br><small>' . esc_html($types[$item['trip_type']] ?? '');
            if ('multi_city' === $item['trip_type'] && $item['legs']) {
                echo esc_html(sprintf(' (%d رحلات)', count($item['legs'])));
            }
            echo '</small>';
            if ('1' === $item['flexible_dates']) {
                echo ' <span class="agz-fi-flexible">مواعيد مرنة</span>';
            }
            break;

        case 'agz_passenger':
            echo (int) $item['passengers'];
            if ($item['adults'] !== '') {
                echo '<br><small>' . esc_html(sprintf(
                    '%d بالغ · %d طفل · %d رضيع',
                    (int) $item['adults'],
                    (int) $item['children'],
                    (int) $item['infants']
                )) . '</small>';
            }
            break;

        case 'agz_status':
            agz_fi_admin_status_badge($item['status']);
            if ('0' === $item['mail_sent']) {
                echo '<br><small class="agz-fi-mail-failed">لم يُرسل البريد</small>';
            }
            break;
    }
}

function agz_fi_admin_contact_links(array $item)
{
    $wa = agz_fi_whatsapp_url($item['phone']);
    printf('<a href="tel:%1$s" dir="ltr">%2$s</a>', esc_attr($item['phone']), esc_html($item['phone']));
    if ($wa) {
        printf(' | <a href="%s" target="_blank" rel="noopener noreferrer">واتساب</a>', esc_url($wa));
    }
    if (!empty($item['email'])) {
        printf('<br><a href="mailto:%1$s" dir="ltr">%2$s</a>', esc_attr($item['email']), esc_html($item['email']));
    }
}

function agz_fi_admin_status_badge($status)
{
    $statuses = agz_fi_statuses();
    printf(
        '<span class="agz-fi-status agz-fi-status-%1$s">%2$s</span>',
        esc_attr($status),
        esc_html($statuses[$status] ?? $status)
    );
}

function agz_fi_admin_is_list_screen()
{
    global $typenow, $pagenow;

    return 'edit.php' === $pagenow && AGZ_FI_POST_TYPE === $typenow;
}

function agz_fi_admin_status_filter($post_type)
{
    if (AGZ_FI_POST_TYPE !== $post_type) {
        return;
    }

    $current = isset($_GET['agz_fi_status']) ? sanitize_key(wp_unslash($_GET['agz_fi_status'])) : '';
    echo '<label class="screen-reader-text" for="agz-fi-status-filter">تصفية حسب الحالة</label>';
    echo '<select name="agz_fi_status" id="agz-fi-status-filter">';
    echo '<option value="">كل الحالات</option>';
    foreach (agz_fi_statuses() as $slug => $label) {
        printf('<option value="%1$s"%2$s>%3$s</option>', esc_attr($slug), selected($current, $slug, false), esc_html($label));
    }
    echo '</select>';
}

function agz_fi_admin_filter_query($query)
{
    if (!$query->is_main_query() || !agz_fi_admin_is_list_screen()) {
        return;
    }

    $status = isset($_GET['agz_fi_status']) ? sanitize_key(wp_unslash($_GET['agz_fi_status'])) : '';
    if ($status && array_key_exists($status, agz_fi_statuses())) {
        $query->set('meta_key', AGZ_FI_META . 'status');
        $query->set('meta_value', $status);
    }
}

/**
 * Not a public post: drop "View" and "Quick Edit" (title-only inline edit is meaningless here).
 */
function agz_fi_admin_row_actions($actions, $post)
{
    if (AGZ_FI_POST_TYPE === $post->post_type) {
        unset($actions['view'], $actions['inline hide-if-no-js']);
    }

    return $actions;
}

function agz_fi_admin_meta_boxes()
{
    add_meta_box('agz_fi_details', 'تفاصيل الطلب', 'agz_fi_admin_details_box', AGZ_FI_POST_TYPE, 'normal', 'high');
    add_meta_box('agz_fi_workflow', 'متابعة الطلب', 'agz_fi_admin_workflow_box', AGZ_FI_POST_TYPE, 'side', 'high');
}

function agz_fi_admin_details_box($post)
{
    $item = agz_fi_get_inquiry($post->ID);

    echo '<table class="widefat striped agz-fi-details"><tbody>';
    foreach (agz_fi_display_rows($item) as $key => $row) {
        echo '<tr><th scope="row">' . esc_html($row['label']) . '</th><td>';
        if ('phone' === $key) {
            agz_fi_admin_contact_links(array('phone' => $row['value'], 'email' => ''));
        } elseif ('email' === $key && $row['value'] !== '') {
            printf('<a href="mailto:%1$s" dir="ltr">%2$s</a>', esc_attr($row['value']), esc_html($row['value']));
        } elseif ('notes' === $key) {
            echo nl2br(esc_html($row['value']));
        } elseif ('flexible_dates' === $key && '1' === $item['flexible_dates']) {
            echo '<span class="agz-fi-flexible">' . esc_html($row['value']) . '</span>';
        } else {
            echo esc_html($row['value']);
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';

    if ('0' === $item['mail_sent']) {
        echo '<p class="agz-fi-mail-failed">تنبيه: تعذر إرسال إشعار البريد الإلكتروني لهذا الطلب. تحقق من إعدادات البريد في الموقع.</p>';
    }
}

function agz_fi_admin_workflow_box($post)
{
    $item = agz_fi_get_inquiry($post->ID);
    wp_nonce_field('agz_fi_admin_save', 'agz_fi_admin_nonce');
    ?>
    <p>
        <label for="agz-fi-status"><strong>الحالة</strong></label><br>
        <select name="agz_fi_status" id="agz-fi-status" style="width:100%;">
            <?php foreach (agz_fi_statuses() as $slug => $label) : ?>
                <option value="<?php echo esc_attr($slug); ?>" <?php selected($item['status'], $slug); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
    </p>
    <p>
        <label for="agz-fi-admin-notes"><strong>ملاحظات داخلية</strong></label>
        <textarea name="agz_fi_admin_notes" id="agz-fi-admin-notes" rows="6" style="width:100%;"><?php echo esc_textarea($item['admin_notes']); ?></textarea>
    </p>
    <?php
}

function agz_fi_admin_save($post_id)
{
    // Front-end inserts carry no admin nonce and return below.
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!isset($_POST['agz_fi_admin_nonce'])
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['agz_fi_admin_nonce'])), 'agz_fi_admin_save')) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $status = isset($_POST['agz_fi_status']) ? sanitize_key(wp_unslash($_POST['agz_fi_status'])) : '';
    if (array_key_exists($status, agz_fi_statuses())) {
        update_post_meta($post_id, AGZ_FI_META . 'status', $status);
    }

    if (isset($_POST['agz_fi_admin_notes'])) {
        // update_post_meta() unslashes, so pass the raw (slashed) value through the sanitizer only.
        update_post_meta($post_id, AGZ_FI_META . 'admin_notes', sanitize_textarea_field($_POST['agz_fi_admin_notes']));
    }
}

function agz_fi_admin_styles()
{
    $screen = get_current_screen();
    if (!$screen || AGZ_FI_POST_TYPE !== $screen->post_type) {
        return;
    }
    ?>
    <style>
        .agz-fi-status { display:inline-block; padding:2px 8px; border-radius:10px; font-size:12px; background:#e5e5e5; }
        .agz-fi-status-new { background:#fde2e6; color:#b0213b; font-weight:600; }
        .agz-fi-status-contacted { background:#fff3cd; color:#7a5b00; }
        .agz-fi-status-booked { background:#d4edda; color:#1e6b33; }
        .agz-fi-status-closed { background:#e5e5e5; color:#555; }
        .agz-fi-mail-failed { color:#b32d2e; }
        .agz-fi-details th { width:30%; font-weight:600; }
        .agz-fi-flexible { display:inline-block; padding:1px 7px; border-radius:10px; font-size:11px; background:#e0f0ff; color:#0a4b78; }
        .column-agz_passenger { width:150px; }
    </style>
    <?php
}
