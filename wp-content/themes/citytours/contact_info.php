<?php
$agz_contact_phone = !empty($ct_options['phone_no']) ? $ct_options['phone_no'] : '01225993443';
$agz_contact_time  = !empty($ct_options['work_time']) ? $ct_options['work_time'] : 'السبت الى الخميس: 9.00am - 5.00pm';
?>
<div class="box_style_2">
    <i class="icon_set_1_icon-57"></i>
    <h4>للحجـز <span>اتصـل الان ؟</span></h4>
    <a href="tel:<?php echo esc_attr(preg_replace('/[^\d+]/', '', $agz_contact_phone)); ?>" class="phone"><?php echo esc_html($agz_contact_phone); ?></a>
    <small><?php echo esc_html($agz_contact_time); ?></small>
</div>
