<?php
/**
 * Flight inquiry: field rules, statuses, validation and display rows.
 *
 * Pure business logic: no output, no database, no mail. The handler feeds it
 * the raw request and gets back clean data or per-field error messages; the
 * admin screen and the email both render agz_fi_display_rows().
 *
 * @package citytours
 */

if (!defined('ABSPATH')) {
    exit;
}

const AGZ_FI_MAX_PASSENGERS = 50;
const AGZ_FI_MAX_NOTES      = 1000;
const AGZ_FI_MIN_LEGS       = 2;
const AGZ_FI_MAX_LEGS       = 5;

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
        'multi_city' => 'وجهات متعددة',
    );
}

/**
 * Passenger categories with their airline age bands.
 *
 * @return array<string,array{label:string,age:string,min:int}>
 */
function agz_fi_passenger_types()
{
    return array(
        'adults'   => array('label' => 'البالغون', 'age' => '12 سنة فأكثر', 'min' => 1),
        'children' => array('label' => 'الأطفال', 'age' => 'من سنتين لأقل من 12 سنة', 'min' => 0),
        'infants'  => array('label' => 'الرضع', 'age' => 'من 0 إلى سنتين', 'min' => 0),
    );
}

/**
 * Meta keys saved for each inquiry (customer data only).
 *
 * "passengers" is the total; it predates the breakdown and keeps old records
 * and the admin list readable. "legs" is set for multi_city only.
 *
 * @return string[]
 */
function agz_fi_stored_fields()
{
    return array(
        'full_name', 'phone', 'email',
        'adults', 'children', 'infants', 'passengers',
        'trip_type', 'departure', 'destination', 'travel_date', 'return_date',
        'legs', 'flexible_dates', 'notes',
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
    $text = static function ($source, $key) {
        return isset($source[$key]) && is_scalar($source[$key]) ? trim(sanitize_text_field((string) $source[$key])) : '';
    };

    $trip_type = $text($raw, 'trip_type');
    if (!array_key_exists($trip_type, agz_fi_trip_types())) {
        $trip_type = 'one_way';
    }

    $data = array(
        'full_name'      => $text($raw, 'full_name'),
        'phone'          => agz_fi_normalize_phone($text($raw, 'phone')),
        'email'          => sanitize_email($text($raw, 'email')),
        'trip_type'      => $trip_type,
        'departure'      => $text($raw, 'departure'),
        'destination'    => $text($raw, 'destination'),
        'travel_date'    => $text($raw, 'travel_date'),
        'return_date'    => $text($raw, 'return_date'),
        'legs'           => array(),
        'flexible_dates' => empty($raw['flexible_dates']) ? '0' : '1',
        'notes'          => isset($raw['notes']) && is_scalar($raw['notes']) ? trim(sanitize_textarea_field((string) $raw['notes'])) : '',
    );
    foreach (array_keys(agz_fi_passenger_types()) as $key) {
        $data[$key] = absint($text($raw, $key));
    }

    $errors = array();

    $name_length = mb_strlen($data['full_name']);
    if ($name_length < 3 || $name_length > 100) {
        $errors['full_name'] = 'برجاء إدخال الاسم بالكامل.';
    }

    if (!preg_match('/^\+?\d{8,15}$/', $data['phone'])) {
        $errors['phone'] = 'برجاء إدخال رقم هاتف صحيح (أرقام فقط، مع كود الدولة إن وجد).';
    }

    // Email is optional; phone/WhatsApp is the primary contact channel.
    if ($text($raw, 'email') !== '' && !is_email($data['email'])) {
        $errors['email'] = 'برجاء إدخال بريد إلكتروني صحيح.';
    }

    $errors += agz_fi_validate_passengers($data);

    if ('multi_city' === $data['trip_type']) {
        $legs = agz_fi_validate_legs(isset($raw['legs']) && is_array($raw['legs']) ? $raw['legs'] : array(), $text);
        $errors += $legs['errors'];
        $data['legs'] = $legs['legs'];

        // Mirror the first leg into the classic fields so the admin list,
        // post title and any older consumers still have a route and a date.
        $first               = $data['legs'][0] ?? array('from' => '', 'to' => '', 'date' => '');
        $data['departure']   = $first['from'];
        $data['destination'] = $first['to'];
        $data['travel_date'] = $first['date'];
        $data['return_date'] = '';
    } else {
        $errors += agz_fi_validate_route($data['departure'], $data['destination'], 'departure', 'destination');

        $travel = agz_fi_parse_date($data['travel_date']);
        $error  = agz_fi_date_error($travel, 'برجاء اختيار تاريخ السفر.');
        if ($error) {
            $errors['travel_date'] = $error;
        }

        if ('round_trip' === $data['trip_type']) {
            $return = agz_fi_parse_date($data['return_date']);
            $error  = agz_fi_date_error($return, 'برجاء اختيار تاريخ العودة.');
            if ($error) {
                $errors['return_date'] = $error;
            } elseif ($travel && $return < $travel) {
                $errors['return_date'] = 'تاريخ العودة يجب أن يكون بعد تاريخ السفر.';
            }
        } else {
            $data['return_date'] = '';
        }
    }

    if (mb_strlen($data['notes']) > AGZ_FI_MAX_NOTES) {
        $errors['notes'] = sprintf('الملاحظات يجب ألا تتجاوز %d حرف.', AGZ_FI_MAX_NOTES);
    }

    return array('data' => $data, 'errors' => $errors);
}

/**
 * Counts per category, the overall cap, and one infant (on a lap) per adult.
 * Sets $data['passengers'] to the total.
 *
 * @param array $data Passed by reference.
 * @return array<string,string>
 */
function agz_fi_validate_passengers(array &$data)
{
    $errors = array();
    $total  = 0;

    foreach (agz_fi_passenger_types() as $key => $type) {
        if ($data[$key] < $type['min'] || $data[$key] > AGZ_FI_MAX_PASSENGERS) {
            $errors[$key] = 'adults' === $key
                ? 'يجب أن يكون هناك مسافر بالغ واحد على الأقل.'
                : 'برجاء إدخال عدد صحيح.';
        }
        $total += $data[$key];
    }
    $data['passengers'] = $total;

    if (!$errors && $total > AGZ_FI_MAX_PASSENGERS) {
        $errors['passengers'] = sprintf('إجمالي عدد المسافرين يجب ألا يتجاوز %d.', AGZ_FI_MAX_PASSENGERS);
    }
    if (empty($errors['infants']) && empty($errors['adults']) && $data['infants'] > $data['adults']) {
        $errors['infants'] = 'عدد الرضع لا يمكن أن يزيد عن عدد البالغين (رضيع واحد لكل بالغ).';
    }

    return $errors;
}

/**
 * Multi-destination legs: each needs its own origin, destination and date,
 * and dates must not go backwards.
 *
 * Error keys are legs_{i}_{from|to|date}, matching the form's data-field.
 *
 * @param array    $raw_legs Unslashed legs[] from the request.
 * @param callable $text     Scalar text sanitizer ($source, $key).
 * @return array{legs: array<int,array{from:string,to:string,date:string}>, errors: array<string,string>}
 */
function agz_fi_validate_legs(array $raw_legs, callable $text)
{
    $legs = array();
    foreach (array_slice(array_values($raw_legs), 0, AGZ_FI_MAX_LEGS) as $raw_leg) {
        $raw_leg = is_array($raw_leg) ? $raw_leg : array();
        $legs[]  = array(
            'from' => $text($raw_leg, 'from'),
            'to'   => $text($raw_leg, 'to'),
            'date' => $text($raw_leg, 'date'),
        );
    }
    while (count($legs) < AGZ_FI_MIN_LEGS) {
        $legs[] = array('from' => '', 'to' => '', 'date' => '');
    }

    $errors   = array();
    $previous = null;
    foreach ($legs as $i => $leg) {
        $prefix  = 'legs_' . $i . '_';
        $errors += agz_fi_validate_route($leg['from'], $leg['to'], $prefix . 'from', $prefix . 'to');

        $date  = agz_fi_parse_date($leg['date']);
        $error = agz_fi_date_error($date, 'برجاء اختيار تاريخ هذه الرحلة.');
        if ($error) {
            $errors[$prefix . 'date'] = $error;
        } elseif ($previous && $date < $previous) {
            $errors[$prefix . 'date'] = 'تاريخ هذه الرحلة يجب أن يكون بعد تاريخ الرحلة السابقة.';
        }
        if ($date) {
            $previous = $date;
        }
    }

    return array('legs' => $legs, 'errors' => $errors);
}

/**
 * @return array<string,string>
 */
function agz_fi_validate_route($from, $to, $from_key, $to_key)
{
    $errors = array();
    foreach (array($from_key => $from, $to_key => $to) as $key => $value) {
        $length = mb_strlen($value);
        if ($length < 2 || $length > 100) {
            $errors[$key] = 'هذا الحقل إلزامي.';
        }
    }
    if (!$errors && mb_strtolower($from) === mb_strtolower($to)) {
        $errors[$to_key] = 'الوجهة يجب أن تختلف عن مدينة السفر.';
    }

    return $errors;
}

/**
 * Shared date window: today .. +2 years. Returns '' when the date is fine.
 *
 * @param DateTimeImmutable|null $date
 */
function agz_fi_date_error($date, $missing_message)
{
    $today = new DateTimeImmutable('today', wp_timezone());

    if (!$date) {
        return $missing_message;
    }
    if ($date < $today) {
        return 'التاريخ لا يمكن أن يكون في الماضي.';
    }
    if ($date > $today->modify('+2 years')) {
        return 'التاريخ بعيد جدًا.';
    }

    return '';
}

/**
 * One-line route, e.g. "القاهرة ← بوكيت" or, for multi-destination,
 * "القاهرة ← بوكيت | ماليزيا ← القاهرة". Used for the post title and mail subject.
 *
 * @param array<string,mixed> $item
 */
function agz_fi_route_summary(array $item)
{
    if ('multi_city' === ($item['trip_type'] ?? '') && !empty($item['legs']) && is_array($item['legs'])) {
        $parts = array();
        foreach ($item['legs'] as $leg) {
            $parts[] = $leg['from'] . ' ← ' . $leg['to'];
        }

        return implode(' | ', $parts);
    }

    return $item['departure'] . ' ← ' . $item['destination'];
}

/**
 * "2 بالغ، 1 طفل، 1 رضيع (الإجمالي 4)". Records saved before the breakdown
 * existed only have the total.
 *
 * @param array<string,mixed> $item
 */
function agz_fi_passenger_summary(array $item)
{
    if ($item['adults'] === '' || $item['adults'] === null) {
        return (string) (int) $item['passengers'];
    }

    return sprintf(
        '%1$d بالغ، %2$d طفل، %3$d رضيع (الإجمالي %4$d)',
        (int) $item['adults'],
        (int) $item['children'],
        (int) $item['infants'],
        (int) $item['passengers']
    );
}

/**
 * Ordered, human-readable rows shared by the admin details box and the email.
 * Values are plain text (callers escape); phone/email/notes are keyed so the
 * caller can link or format them.
 *
 * @param array<string,mixed> $item Validated data or agz_fi_get_inquiry() output.
 * @return array<string,array{label:string,value:string}>
 */
function agz_fi_display_rows(array $item)
{
    $types = agz_fi_trip_types();
    $rows  = array(
        'full_name'  => array('label' => 'الاسم بالكامل', 'value' => (string) $item['full_name']),
        'phone'      => array('label' => 'الهاتف / واتساب', 'value' => (string) $item['phone']),
        'email'      => array('label' => 'البريد الإلكتروني', 'value' => (string) $item['email']),
        'passengers' => array('label' => 'المسافرون', 'value' => agz_fi_passenger_summary($item)),
        'trip_type'  => array('label' => 'نوع الرحلة', 'value' => $types[$item['trip_type']] ?? (string) $item['trip_type']),
    );

    if ('multi_city' === $item['trip_type'] && !empty($item['legs']) && is_array($item['legs'])) {
        foreach (array_values($item['legs']) as $i => $leg) {
            $rows['leg_' . $i] = array(
                'label' => sprintf('الرحلة %d', $i + 1),
                // LTR isolate (U+2066..U+2069) stops RTL text flipping "2026-12-18" to "18-12-2026".
                'value' => sprintf("%s ← %s — \u{2066}%s\u{2069}", $leg['from'], $leg['to'], $leg['date']),
            );
        }
    } else {
        $rows['departure']   = array('label' => 'السفر من', 'value' => (string) $item['departure']);
        $rows['destination'] = array('label' => 'الوجهة', 'value' => (string) $item['destination']);
        $rows['travel_date'] = array('label' => 'تاريخ السفر', 'value' => (string) $item['travel_date']);
        $rows['return_date'] = array('label' => 'تاريخ العودة', 'value' => (string) $item['return_date']);
    }

    // Old records have no flag at all; don't claim "fixed dates" for them.
    if ($item['flexible_dates'] !== '' && $item['flexible_dates'] !== null) {
        $rows['flexible_dates'] = array(
            'label' => 'مواعيد مرنة',
            'value' => '1' === (string) $item['flexible_dates']
                ? 'نعم — التواريخ مرنة ويمكن تقديمها أو تأخيرها'
                : 'لا — التواريخ ثابتة',
        );
    }

    $rows['notes'] = array('label' => 'ملاحظات', 'value' => (string) $item['notes']);

    return $rows;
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
