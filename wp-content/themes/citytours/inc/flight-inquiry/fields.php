<?php
/**
 * Flight inquiry: field rules, statuses and validation.
 *
 * Pure business logic: no output, no database, no mail. The handler feeds it
 * the raw request and gets back clean data or per-field error messages.
 *
 * @package citytours
 */

if (!defined('ABSPATH')) {
    exit;
}

const AGZ_FI_MAX_PASSENGERS = 50;
const AGZ_FI_MAX_NOTES      = 1000;

/**
 * Admin workflow statuses (stored in post meta, not as post_status).
 *
 * @return array<string,string> slug => label
 */
function agz_fi_statuses()
{
    return array(
        'new'       => 'جديد',
        'contacted' => 'تم التواصل',
        'booked'    => 'تم الحجز',
        'closed'    => 'مغلق',
    );
}

/**
 * @return array<string,string> slug => label
 */
function agz_fi_trip_types()
{
    return array(
        'one_way'    => 'ذهاب فقط',
        'round_trip' => 'ذهاب وعودة',
    );
}

/**
 * Field labels, shared by the admin screen and the notification email.
 *
 * @return array<string,string>
 */
function agz_fi_field_labels()
{
    return array(
        'full_name'   => 'الاسم بالكامل',
        'phone'       => 'الهاتف / واتساب',
        'email'       => 'البريد الإلكتروني',
        'passengers'  => 'عدد المسافرين',
        'trip_type'   => 'نوع الرحلة',
        'departure'   => 'السفر من',
        'destination' => 'الوجهة',
        'travel_date' => 'تاريخ السفر',
        'return_date' => 'تاريخ العودة',
        'notes'       => 'ملاحظات',
    );
}

/**
 * Sanitize and validate a submission.
 *
 * @param array $raw Unslashed request data.
 * @return array{data: array<string,mixed>, errors: array<string,string>}
 */
function agz_fi_validate(array $raw)
{
    $text = static function ($key) use ($raw) {
        return isset($raw[$key]) && is_scalar($raw[$key]) ? trim(sanitize_text_field((string) $raw[$key])) : '';
    };

    $data = array(
        'full_name'   => $text('full_name'),
        'phone'       => agz_fi_normalize_phone($text('phone')),
        'email'       => sanitize_email($text('email')),
        'passengers'  => absint($text('passengers')),
        'trip_type'   => $text('trip_type'),
        'departure'   => $text('departure'),
        'destination' => $text('destination'),
        'travel_date' => $text('travel_date'),
        'return_date' => $text('return_date'),
        'notes'       => isset($raw['notes']) && is_scalar($raw['notes']) ? trim(sanitize_textarea_field((string) $raw['notes'])) : '',
    );

    $errors = array();

    $name_length = mb_strlen($data['full_name']);
    if ($name_length < 3 || $name_length > 100) {
        $errors['full_name'] = 'برجاء إدخال الاسم بالكامل.';
    }

    if (!preg_match('/^\+?\d{8,15}$/', $data['phone'])) {
        $errors['phone'] = 'برجاء إدخال رقم هاتف صحيح (أرقام فقط، مع كود الدولة إن وجد).';
    }

    // Email is optional; phone/WhatsApp is the primary contact channel.
    $raw_email = $text('email');
    if ($raw_email !== '' && !is_email($data['email'])) {
        $errors['email'] = 'برجاء إدخال بريد إلكتروني صحيح.';
    }

    if ($data['passengers'] < 1 || $data['passengers'] > AGZ_FI_MAX_PASSENGERS) {
        $errors['passengers'] = sprintf('عدد المسافرين يجب أن يكون بين 1 و %d.', AGZ_FI_MAX_PASSENGERS);
    }

    if (!array_key_exists($data['trip_type'], agz_fi_trip_types())) {
        $data['trip_type'] = 'one_way';
    }

    foreach (array('departure', 'destination') as $key) {
        $length = mb_strlen($data[$key]);
        if ($length < 2 || $length > 100) {
            $errors[$key] = 'هذا الحقل إلزامي.';
        }
    }
    if (empty($errors['departure']) && empty($errors['destination'])
        && mb_strtolower($data['departure']) === mb_strtolower($data['destination'])) {
        $errors['destination'] = 'الوجهة يجب أن تختلف عن مدينة السفر.';
    }

    $today  = new DateTimeImmutable('today', wp_timezone());
    $travel = agz_fi_parse_date($data['travel_date']);
    if (!$travel) {
        $errors['travel_date'] = 'برجاء اختيار تاريخ السفر.';
    } elseif ($travel < $today) {
        $errors['travel_date'] = 'تاريخ السفر لا يمكن أن يكون في الماضي.';
    } elseif ($travel > $today->modify('+2 years')) {
        $errors['travel_date'] = 'تاريخ السفر بعيد جدًا.';
    }

    if ('round_trip' === $data['trip_type']) {
        $return = agz_fi_parse_date($data['return_date']);
        if (!$return) {
            $errors['return_date'] = 'برجاء اختيار تاريخ العودة.';
        } elseif ($travel && $return < $travel) {
            $errors['return_date'] = 'تاريخ العودة يجب أن يكون بعد تاريخ السفر.';
        }
    } else {
        $data['return_date'] = '';
    }

    if (mb_strlen($data['notes']) > AGZ_FI_MAX_NOTES) {
        $errors['notes'] = sprintf('الملاحظات يجب ألا تتجاوز %d حرف.', AGZ_FI_MAX_NOTES);
    }

    return array('data' => $data, 'errors' => $errors);
}

/**
 * Keep digits and a leading "+"; drop spaces, dashes, dots and brackets.
 * Arabic-Indic digits (٠-٩) are converted so mobile keyboards just work.
 */
function agz_fi_normalize_phone($phone)
{
    $phone = strtr($phone, array(
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ));
    $plus  = strpos(ltrim($phone), '+') === 0 ? '+' : '';

    return $plus . preg_replace('/\D+/', '', $phone);
}

/**
 * Strict Y-m-d parse in the site timezone.
 *
 * @return DateTimeImmutable|null
 */
function agz_fi_parse_date($value)
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, wp_timezone());

    return ($date && $date->format('Y-m-d') === $value) ? $date : null;
}
