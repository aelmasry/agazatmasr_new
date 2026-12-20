<?php
// Run with php tests/hotel-pricing.php. No WordPress bootstrap or database writes.
if (PHP_SAPI !== 'cli') exit;
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException($message, 0, $level, $file, $line);
});
const ABSPATH = '/', CT_HOTEL_VACANCIES_TABLE = 'custom_vacancies',
    CT_HOTEL_BOOKINGS_TABLE = 'custom_bookings', CT_ORDER_TABLE = 'custom_orders', ARRAY_A = 'ARRAY_A';
$dir = dirname(__DIR__) . '/wp-content/themes/citytours/inc/frontend/hotel/';
require $dir . 'functions.php';
require $dir . 'class.cart.php';
require $dir . 'ajax.php';
function ct_hotel_org_id($id) { return $id; }
function ct_room_org_id($id) { return $id; }
function esc_sql($v) { return $v; }
function esc_html__($v) { return $v; }
function ct_price($v) { return "$v EGP"; }
function ct_strtotime($date) { return strtotime($date); }
function ct_get_temp_table_name() { return 'temp_results'; }
function ct_get_lang_count() { return 1; }
function ct_get_date_format($type) { return 'd/m/Y'; }
function ct_order_default_order_data($status) { return []; }
function ct_is_woocommerce_integration_enabled() { return false; }
function ct_get_user_currency() { return 'EGP'; }
function ct_is_payment_enabled() { return true; }
class OrderCaptured extends Exception {}
function get_post_type($id) { return 'hotel'; }
function WC() { return $GLOBALS['woo']; }
function wc_get_price_decimals() { return 2; }
function get_post_meta($id, $key) {
    if ($id == 50) {
        return ['_ct_post_id'=>4, '_ct_booking_date_from'=>'2035-01-01',
            '_ct_booking_date_to'=>'2035-01-04', '_ct_total_price'=>47980][$key];
    }
    if ($key === '_hotel_security_deposit') return 10;
    return ['_room_hotel_id'=>4, '_room_max_adults'=>2, '_room_max_kids'=>2, '_hotel_minimum_stay'=>0][$key];
}
function ct_get_add_services_by_postid($id) { return [(object)['id'=>9, 'title'=>'Transfer', 'price'=>50]]; }
function wp_verify_nonce() { return true; }
function wp_send_json($response) { throw new RuntimeException(json_encode($response)); }
function check($ok, $label) { if (!$ok) throw new Exception($label); }
function rate($price, $promo, $id, $fee = 0) {
    return (object)['id'=>$id, 'promotion'=>(string)$promo, 'price_per_room'=>(string)$price,
        'price_per_person'=>$id, 'price_per_child'=>json_encode([['from'=>1,'to'=>9,'price'=>$fee]]),
        'price_per_child2'=>null];
}
$wpdb = new class {
    public $rows = [], $queries = 0, $prefix = 'custom_', $posts = 'custom_posts', $postmeta = 'custom_postmeta', $search;
    function get_results($sql, $format = null) {
        if ($format === ARRAY_A) return [];
        $this->queries++;
        if (preg_match('/vacancies.room_type_id IN \\(([0-9,]+)\\)/', $sql, $ids)) {
            $result = [];
            foreach (explode(',', $ids[1]) as $id) {
                foreach ($this->rows[$id] ?? [] as $row) {
                    $row->room_type_id = $id;
                    $result[] = $row;
                }
            }
            return $result;
        }
        preg_match('/vacancies.room_type_id = .([0-9]+)./', $sql, $m);
        return $this->rows[$m[1]] ?? [];
    }
    function get_var($sql) { return 0; }
    function query($sql) { $this->search = $sql; }
    function insert($table, $order) {
        check($table === CT_ORDER_TABLE, 'order table');
        throw new OrderCaptured(json_encode($order));
    }
};
$from = '2035-01-01';
$to = '2035-01-04';
foreach ([false, true] as $reverse) {
    foreach ([[[rate(9900,0,1),rate(6480,1,2)],6480], [[rate(700,0,1),rate(900,0,2)],900],
              [[rate(7980,1,1),rate(6480,1,2)],7980]] as list($rows,$expected)) {
        check(ct_hotel_select_best_price_row($reverse ? array_reverse($rows) : $rows)->price_per_room == $expected, 'priority');
    }
    $ties = [rate(100,1,2,40),rate(100,1,1,10)];
    if ($reverse) $ties = array_reverse($ties);
    check(ct_hotel_select_best_price_row($ties,[5])->id == 2, 'applicable child charge');
    check(ct_hotel_select_best_price_row($ties)->id == 1, 'stable tie');
    foreach ($ties as $row) {
        $row->promotion = 0;
        $row->price_per_child2 = json_encode([['from'=>5,'to'=>8,'price'=>$row->id == 1 ? 50 : 0]]);
    }
    check(ct_hotel_select_best_price_row($ties,[5,6])->id == 1, 'both child charges on regular prices');
    check(ct_hotel_select_best_price_row($ties,[5])->id == 2, 'ignore inapplicable second child');
}
check(ct_hotel_select_best_price_row([rate(0,0,1)])->id == 1, 'zero row');
check(ct_hotel_select_best_price_row([]) === null, 'empty');
for ($mask=0; $mask<8; $mask++) {
    $wpdb->rows = [];
    foreach ([1,2,3] as $day) {
        $rates = [rate(7980,1,1),rate(6480,1,2)];
        if ($mask & (1 << ($day-1))) $rates = array_reverse($rates);
        foreach ($rates as $row) {
            $row->check_date = "2035-01-0$day";
            $wpdb->rows[7][] = $row;
        }
    }
    $wpdb->queries = 0;
    $cart = ct_hotel_initial_cart(4,$from,$to,[7=>2],[7=>2]);
    check($cart['total_price'] == 47880 && $wpdb->queries == 1, 'two rooms, three nights');
    check(ct_hotel_calc_price_per_room(4,7,$from,$to) == 23940, 'single room');
    check(ct_hotel_calc_stay_prices(4,[7],$from,$to)['prices'][7] == 23940, 'stay');
}
$uid = '4'.$from.$to;
CT_Hotel_Cart::set($uid, $cart);
$_SESSION['exchange_rate'] = 1;
$_POST = ['uid'=>$uid,'order_id'=>'','_wpnonce'=>1,'total_price'=>1];
try { ct_hotel_submit_booking(); throw new Exception('missing order'); } catch (OrderCaptured $captured) {
    $order = json_decode($captured->getMessage(), true);
    check($order['total_price'] == 47880 && $order['deposit_price'] == 4788, 'server-calculated order');
}
$_POST = ['_wpnonce'=>1,'hotel_id'=>4,'date_from'=>$from,'date_to'=>$to,'room_type_id'=>[7=>1],
    'rooms'=>[7=>[1=>1,2=>1]],'adults'=>[7=>[1=>2,2=>2]],'price'=>[7=>1],'add_service'=>[9=>1],'add_service_9'=>2];
try { ct_hotel_update_cart(); } catch (RuntimeException $response) {
    check(json_decode($response->getMessage(),true)['success'] == 1, 'update');
}
$cart = CT_Hotel_Cart::get($uid);
check($cart['total_price'] == 47980 && ct_hotel_validate_cart($cart), 'server totals with service');
$woo = (object)['cart'=>new class {
    function get_cart() { return [['product_id'=>50, 'quantity'=>1, 'data'=>$this]]; }
    function get_price() { return 4798; }
}];
$errors = new class {
    public $count = 0;
    function add($code,$message) { $this->count++; }
};
$cart['product_id'] = 50;
CT_Hotel_Cart::set($uid,$cart);
ct_validate_hotel_checkout([], $errors);
check(!$errors->count, 'current WooCommerce quote');
$wpdb->rows[7][0]->price_per_room = 9999;
check(!ct_hotel_validate_cart($cart), 'stale checkout');
ct_validate_hotel_checkout([], $errors);
check($errors->count == 1, 'reject stale WooCommerce quote');
$_POST = ['uid'=>$uid,'order_id'=>'','_wpnonce'=>1];
try { ct_hotel_submit_booking(); throw new Exception('checkout accepted'); } catch (RuntimeException $response) {
    check(json_decode($response->getMessage(),true)['success'] == 0, 'reject before insert');
}
$wpdb->rows[8] = [rate(100,1,2,40),rate(100,1,1,10),rate(0,0,3,20)];
foreach ($wpdb->rows[8] as $i=>$row) $row->check_date = $i == 2 ? '2035-01-02' : $from;
$detail = ct_hotel_calc_room_price(4,8,$from,'2035-01-03',1,1,1,[5]);
check($detail['total_price'] == 160 && $detail['prices'][$from]['ppp'] == 2, 'winning fields and zero base');
$tooltip = ct_hotel_price_details($detail['prices']);
check(strpos($tooltip, '40 EGP') !== false && strpos($tooltip, '2035-01-02') !== false
    && strpos($tooltip, '7980') === false && ct_hotel_price_details([]) === '', 'isolated nightly details');
$mixed = ct_hotel_calc_stay_prices(4,[7,8],$from,'2035-01-03');
check($mixed['prices'][7] == 17979 && $mixed['prices'][8] == 100, 'separate room types and nights');
check(!ct_hotel_initial_cart(4,$from,$to,[8=>1],[8=>1]), 'missing night');
$wpdb->rows[8][2]->price_per_room = null;
check(!is_numeric(ct_hotel_calc_price_per_room(4,8,$from,'2035-01-03')), 'missing price is not a free night');
ct_hotel_get_search_result(['date_from'=>$from,'date_to'=>$to]);
check(strpos($wpdb->search,'custom_vacancies') !== false && strpos($wpdb->search,'MIN(price)') !== false, 'search aggregation');
if (isset($argv[1]) && $argv[1] === '--sql') echo $wpdb->search;
else echo "Hotel pricing OK\n";
