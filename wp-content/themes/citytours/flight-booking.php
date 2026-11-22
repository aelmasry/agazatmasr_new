<?php
/**
 * Template Name: Flight Inquiry Form
 *
 * Flight booking inquiry: passenger + trip details, saved in wp-admin
 * (طلبات الطيران) and mailed to the company. Logic lives in inc/flight-inquiry/.
 *
 * @package citytours
 */

if (!defined('ABSPATH')) {
    exit;
}

// The form embeds a nonce and a signed timestamp; a cached copy would go stale
// and every submission would fail. Opt this one page out of the page cache.
if (!defined('DONOTCACHEPAGE')) {
    define('DONOTCACHEPAGE', true);
}
nocache_headers();

get_header();

global $ct_options;

$fi_status   = isset($_GET['flight_inquiry']) ? sanitize_key(wp_unslash($_GET['flight_inquiry'])) : '';
$fi_today    = wp_date('Y-m-d');
$fi_max_date = wp_date('Y-m-d', strtotime('+2 years'));
$fi_page_id  = get_queried_object_id();
$fi_content  = '';

while (have_posts()) :
    the_post();
    $fi_content     = apply_filters('the_content', get_the_content());
    $header_img_src = ct_get_header_image_src(get_the_ID());

    if (!empty($header_img_src)) :
        ?>
        <section class="parallax-window" data-parallax="scroll" data-image-src="<?php echo esc_url($header_img_src); ?>" data-natural-width="1400" data-natural-height="<?php echo (int) ct_get_header_image_height(get_the_ID()); ?>">
            <div class="parallax-content-1">
                <div>
                    <h1 class="page-title"><?php echo wp_kses_post(ct_get_header_content(get_the_ID())); ?></h1>
                </div>
            </div>
        </section>
        <div id="position">
    <?php else : ?>
        <div id="position" class="blank-parallax">
    <?php
    endif;
endwhile;
?>
        <div class="container"><?php ct_breadcrumbs(); ?></div>
    </div><!-- End Position -->

<div class="container margin_60">
    <div class="row">
        <div class="col-md-8 col-sm-8" id="flight-inquiry">

            <?php if (trim(wp_strip_all_tags($fi_content)) !== '') : ?>
                <div class="agz-fi-intro"><?php echo $fi_content; // Already filtered by the_content. ?></div>
            <?php endif; ?>

            <div class="agz-fi-feedback" role="status" aria-live="polite" tabindex="-1">
                <?php if ('sent' === $fi_status) : ?>
                    <div class="alert alert-success"><?php echo esc_html(agz_fi_success_message()); ?></div>
                <?php elseif ('error' === $fi_status) : ?>
                    <div class="alert alert-danger">تعذر إرسال الطلب. برجاء التأكد من البيانات والمحاولة مرة أخرى.</div>
                <?php endif; ?>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="agz-flight-inquiry-form" class="agz-fi-form">
                <input type="hidden" name="action" value="<?php echo esc_attr(AGZ_FI_ACTION); ?>">
                <input type="hidden" name="agz_fi_page" value="<?php echo (int) $fi_page_id; ?>">
                <input type="hidden" name="agz_fi_ts" value="<?php echo esc_attr(agz_fi_time_token()); ?>">
                <?php wp_nonce_field(AGZ_FI_ACTION, AGZ_FI_NONCE, false); ?>

                <!-- Honeypot: hidden from people and screen readers, filled by bots. -->
                <div class="agz-fi-hp" aria-hidden="true">
                    <label for="agz-fi-website">Website</label>
                    <input type="text" name="agz_fi_website" id="agz-fi-website" tabindex="-1" autocomplete="off">
                </div>

                <div class="form_title">
                    <h3><strong>1</strong>بيانات المسافر</h3>
                    <p>سنتواصل معك على الهاتف أو واتساب لتأكيد الحجز</p>
                </div>
                <div class="step">
                    <div class="row">
                        <div class="col-md-6 col-sm-6">
                            <div class="form-group" data-field="full_name">
                                <label for="agz-fi-full-name">الاسم بالكامل <span class="agz-fi-req" aria-hidden="true">*</span></label>
                                <input type="text" class="form-control" id="agz-fi-full-name" name="full_name" required minlength="3" maxlength="100" autocomplete="name" placeholder="كما هو مدون في جواز السفر">
                            </div>
                        </div>
                        <div class="col-md-6 col-sm-6">
                            <div class="form-group" data-field="phone">
                                <label for="agz-fi-phone">رقم الهاتف / واتساب <span class="agz-fi-req" aria-hidden="true">*</span></label>
                                <input type="tel" class="form-control text-right" dir="ltr" id="agz-fi-phone" name="phone" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="01xxxxxxxxx">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 col-sm-6">
                            <div class="form-group" data-field="email">
                                <label for="agz-fi-email">البريد الإلكتروني <small>(اختياري)</small></label>
                                <input type="email" class="form-control text-right" dir="ltr" id="agz-fi-email" name="email" maxlength="100" autocomplete="email" placeholder="name@example.com">
                            </div>
                        </div>
                        <div class="col-md-6 col-sm-6">
                            <div class="form-group" data-field="passengers">
                                <label for="agz-fi-passengers">عدد المسافرين <span class="agz-fi-req" aria-hidden="true">*</span></label>
                                <input type="number" class="form-control" id="agz-fi-passengers" name="passengers" required min="1" max="<?php echo (int) AGZ_FI_MAX_PASSENGERS; ?>" step="1" value="1" inputmode="numeric">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form_title">
                    <h3><strong>2</strong>تفاصيل الرحلة</h3>
                    <p>حدد وجهتك ومواعيد السفر</p>
                </div>
                <div class="step">
                    <fieldset class="form-group agz-fi-trip-type" data-field="trip_type">
                        <legend class="agz-fi-legend">نوع الرحلة</legend>
                        <?php foreach (agz_fi_trip_types() as $fi_value => $fi_label) : ?>
                            <label class="agz-fi-choice">
                                <input type="radio" name="trip_type" value="<?php echo esc_attr($fi_value); ?>" <?php checked('round_trip', $fi_value); ?>>
                                <?php echo esc_html($fi_label); ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <div class="row">
                        <div class="col-md-6 col-sm-6">
                            <div class="form-group" data-field="departure">
                                <label for="agz-fi-departure">السفر من <span class="agz-fi-req" aria-hidden="true">*</span></label>
                                <input type="text" class="form-control" id="agz-fi-departure" name="departure" required minlength="2" maxlength="100" placeholder="مثال: القاهرة">
                            </div>
                        </div>
                        <div class="col-md-6 col-sm-6">
                            <div class="form-group" data-field="destination">
                                <label for="agz-fi-destination">الوجهة <span class="agz-fi-req" aria-hidden="true">*</span></label>
                                <input type="text" class="form-control" id="agz-fi-destination" name="destination" required minlength="2" maxlength="100" placeholder="مثال: جدة">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 col-sm-6">
                            <div class="form-group" data-field="travel_date">
                                <label for="agz-fi-travel-date">تاريخ السفر <span class="agz-fi-req" aria-hidden="true">*</span></label>
                                <input type="date" class="form-control" id="agz-fi-travel-date" name="travel_date" required min="<?php echo esc_attr($fi_today); ?>" max="<?php echo esc_attr($fi_max_date); ?>" autocomplete="off" placeholder="YYYY-MM-DD">
                            </div>
                        </div>
                        <div class="col-md-6 col-sm-6 agz-fi-return">
                            <div class="form-group" data-field="return_date">
                                <label for="agz-fi-return-date">تاريخ العودة <span class="agz-fi-req" aria-hidden="true">*</span></label>
                                <input type="date" class="form-control" id="agz-fi-return-date" name="return_date" min="<?php echo esc_attr($fi_today); ?>" max="<?php echo esc_attr($fi_max_date); ?>" autocomplete="off" placeholder="YYYY-MM-DD">
                            </div>
                        </div>
                    </div>
                    <div class="form-group" data-field="notes">
                        <label for="agz-fi-notes">ملاحظات <small>(اختياري)</small></label>
                        <textarea class="form-control" id="agz-fi-notes" name="notes" rows="4" maxlength="<?php echo (int) AGZ_FI_MAX_NOTES; ?>" placeholder="درجة السفر المفضلة، شركة طيران معينة، مرونة في المواعيد، أعمار الأطفال..."></textarea>
                    </div>
                </div>

                <button type="submit" class="btn_1 green medium agz-fi-submit">إرسال الطلب</button>
            </form>
        </div><!-- End col-md-8 -->

        <aside class="col-md-4 col-sm-4">
            <div class="box_style_1">
                <span class="tape"></span>
                <h4>كيف نساعدك؟</h4>
                <p>أرسل تفاصيل رحلتك وسيقوم فريق الحجوزات بالبحث عن أفضل الأسعار والمواعيد المتاحة والتواصل معك في أقرب وقت.</p>
            </div>
            <?php include __DIR__ . '/contact_info.php'; ?>
        </aside>
    </div><!-- End row -->
</div><!-- End container -->
<?php
get_footer();
