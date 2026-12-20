<?php
if (!defined('ABSPATH')) exit;

function ct_hotel_initial_cart($hotel_id, $from, $to, $quantities, $available)
{
    if (!is_array($quantities) || !is_array($available)) return false;
    $cart = array('hotel_id'=>$hotel_id, 'date_from'=>$from, 'date_to'=>$to, 'room'=>array());
    foreach ($quantities as $id => $count) {
        if (empty($count)) continue;
        if (!is_int($id) || !isset($available[$id]) || !filter_var($count, FILTER_VALIDATE_INT)
            || $count < 1 || $count > $available[$id]) return false;
        $adults = (int) get_post_meta($id, '_room_max_adults', true);
        $unit = array('rooms'=>1, 'adults'=>$adults, 'kids'=>0, 'kidsAge'=>array());
        $cart['room'][$id] = array_fill(1, (int) $count, $unit);
    }
    return ct_hotel_price_cart($cart);
}

// One entry per physical room. Only occupancy and service quantities are inputs.
function ct_hotel_price_cart($cart)
{
    if (empty($cart['room']) || !is_array($cart['room']) || empty($cart['hotel_id'])
        || !is_string($cart['date_from'] ?? null) || !is_string($cart['date_to'] ?? null)) return false;
    $cart['total_price'] = $cart['total_adults'] = $cart['total_kids'] = 0;
    foreach ($cart['room'] as $id => $units) {
        if (!is_int($id) || $id < 1 || !is_array($units) || !$units) return false;
        $cache = array();
        foreach ($units as $index => $unit) {
            if (!is_int($index) || ($unit['rooms'] ?? 0) != 1 || empty($unit['adults'])) return false;
            $ages = $unit['kidsAge'] ?? array();
            $kids = $unit['kids'] ?? 0;
            if (!is_array($ages) || count($ages) != $kids || $unit['adults'] < 1) return false;
            foreach ($ages as $age) {
                if (!filter_var($age, FILTER_VALIDATE_INT) || $age < 1) return false;
            }
            $quote = ct_hotel_calc_room_price($cart['hotel_id'], $id, $cart['date_from'], $cart['date_to'],
                1, $unit['adults'], $kids, array_values($ages), $cache, count($units));
            if (!is_array($quote)) return false;
            $cart['room'][$id][$index]['total'] = $quote['total_price'];
            $cart['room'][$id][$index]['prices'] = $quote['prices'];
            $cart['total_adults'] += $unit['adults'];
            $cart['total_kids'] += $kids;
            $cart['total_price'] += $quote['total_price'];
            // Preserve AJAX rounding; the initial cart sums unrounded room totals.
            if (!empty($cart['round_rooms'])) $cart['total_price'] = round($cart['total_price']);
        }
    }
    if (!empty($cart['add_service'])) {
        $services = array_column(ct_get_add_services_by_postid((int) $cart['hotel_id']), null, 'id');
        foreach ($cart['add_service'] as $id => $item) {
            $qty = filter_var($item['qty'] ?? null, FILTER_VALIDATE_INT);
            if ($qty < 1 || !isset($services[$id])) return false;
            $service = $services[$id];
            $cart['add_service'][$id] = array('title'=>$service->title, 'price'=>$service->price,
                'qty'=>$qty, 'total'=>$service->price * $qty);
            $cart['total_price'] += $service->price * $qty;
        }
    }
    return $cart;
}

function ct_hotel_validate_cart($cart)
{
    $fresh = ct_hotel_price_cart($cart);
    if (!$fresh || !isset($cart['total_price'], $cart['total_adults'], $cart['total_kids'])
        || $fresh['total_price'] != $cart['total_price']
        || $fresh['total_adults'] != $cart['total_adults']
        || $fresh['total_kids'] != $cart['total_kids']
        || $fresh['room'] != $cart['room']
        || ($fresh['add_service'] ?? array()) != ($cart['add_service'] ?? array())) return false;
    return $fresh;
}

function ct_validate_hotel_checkout($data, $errors)
{
    foreach (WC()->cart->get_cart() as $item) {
        $product = $item['product_id'];
        $hotel = get_post_meta($product, '_ct_post_id', true);
        if (!$hotel || get_post_type($hotel) !== 'hotel') continue;
        $uid = $hotel . get_post_meta($product, '_ct_booking_date_from', true)
            . get_post_meta($product, '_ct_booking_date_to', true);
        $cart = ct_hotel_validate_cart(CT_Hotel_Cart::get($uid));
        $rate = (float) get_post_meta($hotel, '_hotel_security_deposit', true);
        if (!$cart || ($cart['product_id'] ?? null) != $product || $item['quantity'] != 1
            || $cart['total_price'] != get_post_meta($product, '_ct_total_price', true)
            || round($cart['total_price'] * $rate / 100, wc_get_price_decimals())
                != round((float) $item['data']->get_price(), wc_get_price_decimals())) {
            $errors->add('hotel_price', esc_html__('Price or availability changed. Please refresh your cart.', 'citytours'));
        }
    }
}

function ct_hotel_price_details($prices)
{
    $lines = array();
    foreach ($prices as $date => $price) {
        $lines[] = $date . ' — سعر الغرفة: ' . ct_price($price['ppr']);
        foreach ($price['child_rates'] as $i => $json) {
            $ranges = json_decode((string) $json, true);
            if (!is_array($ranges)) continue;
            foreach ($ranges as $range) {
                if (isset($range['from'], $range['to'], $range['price'])) {
                    $lines[] = sprintf('الطفل %d (%d-%d): %s', $i+1, $range['from'], $range['to'], ct_price($range['price']));
                }
            }
        }
        if ($price['ppc']) $lines[] = 'رسوم الأطفال: ' . ct_price($price['ppc']);
        $lines[] = 'إجمالي الليلة: ' . ct_price($price['total']);
    }
    return implode('<br>', $lines);
}
