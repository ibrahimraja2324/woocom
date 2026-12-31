<?php
/**
 * Plugin Name: PackSplit for WooCommerce
 * Description: Generate balanced, printable packing assignments without modifying orders.
 * Version: 0.1.0
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;
add_action('before_woocommerce_init', static function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
function packsplit_balance(array $orders, int $count, string $metric): array {
    if ($count < 1 || $count > 20 || !in_array($metric, ['orders','items','lines'], true)) throw new InvalidArgumentException('Invalid settings');
    $weight = static function($o) use ($metric) { return $metric === 'orders' ? 1 : $o[$metric]; };
    usort($orders, static function($a,$b) use ($weight) { return ($weight($b) <=> $weight($a)) ?: ($a['id'] <=> $b['id']); });
    $bins = array_fill(0,$count,['load'=>0,'orders'=>[]]);
    foreach ($orders as $o) {
        $best=0;
        for ($i=1;$i<$count;$i++) if ($bins[$i]['load'] < $bins[$best]['load']) $best=$i;
        $bins[$best]['orders'][]=$o;
        $bins[$best]['load'] += $weight($o);
    }
    return $bins;
}
add_action('admin_menu', static function() {
    add_submenu_page('woocommerce','PackSplit','PackSplit','manage_woocommerce','packsplit','packsplit_page');
});
add_action('admin_notices', static function() {
    if (!function_exists('wc_get_orders') && current_user_can('activate_plugins')) echo '<div class="notice notice-warning"><p>PackSplit requires WooCommerce.</p></div>';
});
function packsplit_page() {
    if (!current_user_can('manage_woocommerce')) wp_die('Access denied');
    if (!function_exists('wc_get_orders')) { echo '<p>WooCommerce is required.</p>'; return; }
    echo '<div class="wrap"><h1>PackSplit</h1><p>Generate a read-only packing snapshot of up to 200 processing orders. Do not generate overlapping batches. Check order changes and refunds before packing.</p>';
    $submitted = isset($_POST['packsplit_generate']);
    $count = 4; $metric = 'items'; $valid = true;
    if ($submitted) {
        check_admin_referer('packsplit_generate');
        $raw = $_POST['packers'] ?? null; $choice = $_POST['metric'] ?? null;
        $parsed = is_string($raw) ? filter_var(wp_unslash($raw), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>20]]) : false;
        $valid = $parsed !== false && is_string($choice) && in_array($choice,['items','orders','lines'],true);
        if ($valid) { $count = $parsed; $metric = $choice; }
    }
    echo '<form method="post" class="packsplit-controls">';
    wp_nonce_field('packsplit_generate');
    echo '<label>Packers <input name="packers" type="number" min="1" max="20" value="'.esc_attr($count).'" required></label> <label>Balance by <select name="metric"><option value="items"'.selected($metric,'items',false).'>Item quantity</option><option value="orders"'.selected($metric,'orders',false).'>Order count</option><option value="lines"'.selected($metric,'lines',false).'>Order lines</option></select></label> <button class="button button-primary" name="packsplit_generate" value="1">Generate</button></form>';
    if (!$submitted) { echo '</div>'; return; }
    if (!$valid) { echo '<p>Invalid settings.</p></div>'; return; }
    $result=wc_get_orders(['type'=>'shop_order','status'=>['wc-processing'],'limit'=>200,'paginate'=>true,'orderby'=>'ID','order'=>'ASC']);
    $orders=[]; $excluded=0;
    foreach ($result->orders as $order) {
        $rows=[]; $units=0;
        foreach ($order->get_items('line_item') as $item) {
            $qty=max(0,(float)$item->get_quantity()-abs((float)$order->get_qty_refunded_for_item($item->get_id())));
            if ($qty<=0) continue;
            $product=$item->get_product();
            if ($product && $product->is_virtual()) continue;
            $rows[]=['name'=>$item->get_name(),'sku'=>$product ? $product->get_sku() : '', 'qty'=>$qty,'variation'=>($product && $product->is_type('variation')) ? wp_strip_all_tags(wc_get_formatted_variation($product,true)) : ''];
            $units+=$qty;
        }
        if (!$rows) { $excluded++; continue; }
        $orders[]=['id'=>$order->get_id(),'number'=>$order->get_order_number(),'items'=>$units,'lines'=>count($rows),'rows'=>$rows];
    }
    $bins=packsplit_balance($orders,$count,$metric);
    echo '<p>'.esc_html(count($orders)).' eligible orders; '.esc_html($excluded).' excluded; '.esc_html(max(0,$result->total-count($result->orders))).' outside this snapshot. Balanced by '.esc_html($metric).'.</p>';
    echo '<style>@media print{#adminmenumain,#wpadminbar,#wpfooter,.packsplit-controls,.notice{display:none!important}#wpcontent,#wpbody-content{margin:0!important;padding:0!important}.packsplit-sheet{break-before:page}.packsplit-sheet:first-of-type{break-before:auto}.packsplit-order{break-inside:avoid}}</style>';
    echo '<p class="packsplit-controls">Use your browser Print command to print all assignments.</p>';
    foreach ($bins as $i=>$bin) {
        echo '<section class="packsplit-sheet"><h2>Packer '.esc_html($i+1).' — '.esc_html(count($bin['orders'])).' orders / '.esc_html(array_sum(array_column($bin['orders'],'items'))).' items</h2>';
        foreach ($bin['orders'] as $o) {
            echo '<div class="packsplit-order"><h3>Order #'.esc_html($o['number']).'</h3><table class="widefat striped"><thead><tr><th>Product</th><th>SKU</th><th>Quantity</th><th>Packed</th></tr></thead><tbody>';
            foreach ($o['rows'] as $row) echo '<tr><td>'.esc_html($row['name'].' '.$row['variation']).'</td><td>'.esc_html($row['sku'] ?: 'Missing SKU').'</td><td>'.esc_html($row['qty']).'</td><td>□</td></tr>';
            echo '</tbody></table></div>';
        }
        echo '</section>';
    }
    echo '</div>';
}
