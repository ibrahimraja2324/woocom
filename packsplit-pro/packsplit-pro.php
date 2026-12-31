<?php
/**
 * Plugin Name: PackWorkload Pro
 * Description: Persistent packing sessions, advanced balancing and workload visualization for PackWorkload.
 * Version: 0.2.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Requires Plugins: packworkload
 */
if (!defined('ABSPATH')) exit;
add_filter('packsplit_metrics', static function(array $metrics): array {
    return $metrics + ['items' => 'Item quantity', 'lines' => 'Order lines'];
});
add_filter('packsplit_order_weight', static function($weight, $order, $metric) {
    return in_array($metric, ['items', 'lines'], true) ? $order[$metric] : $weight;
}, 10, 3);
add_action('packsplit_render_allocation', static function($bins, $orders, $count, $metric) {
    $loads = array_column($bins, 'load');
    $maxLoad = max($loads);
    $minLoad = min($loads);
    $spread = $maxLoad - $minLoad;
    $metricLabel = $metric === 'items' ? 'items' : ($metric === 'lines' ? 'lines' : 'orders');

    echo '<section class="ps-overview packsplit-controls ps-floor" aria-label="Workload distribution">';
    echo '<div class="ps-floor-stats"><div><strong>' . esc_html(count($orders)) . '</strong> Orders</div><div><strong>' . esc_html(array_sum(array_column($orders, 'items'))) . '</strong> Units</div><div><strong>' . esc_html($count) . '</strong> Stations</div></div>';
    echo '<div class="ps-overview-head"><h2 class="ps-overview-title">Allocation map</h2><span class="ps-spread">Range: ' . esc_html($minLoad) . '–' . esc_html($maxLoad) . ' ' . esc_html($metricLabel) . ' · Spread ' . esc_html($spread) . '</span></div>';
    echo '<div class="ps-common-scale" aria-label="Station loads on a common scale">';
    foreach ($bins as $i => $bin) {
        $color = $i % 2 === 0 ? 'blue' : 'teal';
        $pct = $maxLoad > 0 ? 100 * $bin['load'] / $maxLoad : 0;
        echo '<a class="ps-scale-row ps-station--' . esc_attr($color) . '" href="#packsplit-packer-' . esc_attr($i + 1) . '"><span>P' . esc_html($i + 1) . '</span><span class="ps-scale-track"><span style="width:' . esc_attr($pct) . '%"></span></span><strong>' . esc_html($bin['load']) . '</strong></a>';
    }
    echo '</div><div class="ps-floor-map">';
    foreach ($bins as $i => $bin) {
        $color = $i % 2 === 0 ? 'blue' : 'teal';
        echo '<div class="ps-station ps-station--' . esc_attr($color) . '">';
        echo '<a class="ps-station-title" href="#packsplit-packer-' . esc_attr($i + 1) . '">Station ' . esc_html($i + 1) . '<strong>' . esc_html($bin['load']) . ' ' . esc_html($metricLabel) . '</strong></a>';
        echo '<div class="ps-parcels">';
        foreach ($bin['orders'] as $o) {
            $weight = $metric === 'orders' ? 1 : $o[$metric];
            echo '<a class="ps-parcel" style="flex-grow:' . esc_attr($weight) . '" href="#packsplit-order-' . esc_attr($o['id']) . '"><span>#' . esc_html($o['number']) . '</span><strong>' . esc_html($weight) . '</strong><small>' . esc_html($metricLabel) . '</small></a>';
        }
        if (!$bin['orders']) echo '<span class="ps-idle">No assigned orders</span>';
        echo '</div></div>';
    }
    echo '</div><p class="ps-map-note">Compare station loads on the shared scale above. Parcel widths are relative within each station and constrained for readability. Select a parcel to view its packing details.</p></section>';


}, 10, 4);


function pwpro_table() { global $wpdb; return $wpdb->prefix . 'pwpro_assignments'; }
function pwpro_install() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = pwpro_table();
    dbDelta("CREATE TABLE $table (
        order_id bigint(20) unsigned NOT NULL,
        batch varchar(36) NOT NULL,
        station int(11) unsigned NOT NULL,
        state varchar(12) NOT NULL,
        snapshot longtext NOT NULL,
        created datetime NOT NULL,
        PRIMARY KEY  (order_id),
        KEY batch (batch)
    ) " . $wpdb->get_charset_collate() . ";");
}
register_activation_hook(__FILE__, 'pwpro_install');
add_action('admin_menu', static function() {
    add_submenu_page('woocommerce', 'Packing Sessions', 'Packing Sessions', 'manage_woocommerce', 'pwpro-sessions', 'pwpro_page');
});
function pwpro_snapshot($order) {
    if (!$order || !$order->has_status('processing')) return null;
    $rows = []; $units = 0;
    foreach ($order->get_items('line_item') as $item) {
        $qty = max(0, (float)$item->get_quantity() - abs((float)$order->get_qty_refunded_for_item($item->get_id())));
        $product = $item->get_product();
        if (!$qty || ($product && $product->is_virtual())) continue;
        $rows[] = ['name'=>$item->get_name(), 'sku'=>$product ? $product->get_sku() : '', 'qty'=>$qty, 'variation'=>$product && $product->is_type('variation') ? wp_strip_all_tags(wc_get_formatted_variation($product,true)) : ''];
        $units += $qty;
    }
    return $rows ? ['id'=>$order->get_id(),'number'=>$order->get_order_number(),'items'=>$units,'lines'=>count($rows),'rows'=>$rows] : null;
}
function pwpro_create($count, $metric) {
    global $wpdb;
    if ($count < 1 || $count > 20 || !in_array($metric,['orders','items','lines'],true)) return new WP_Error('settings','Invalid settings.');
    $table = pwpro_table(); $orders = [];
    $page = 1;
    do {
        $result = wc_get_orders(['status'=>['wc-processing'],'type'=>'shop_order','limit'=>200,'page'=>$page++,'paginate'=>true,'orderby'=>'ID','order'=>'ASC']);
        foreach ($result->orders as $order) {
            if ($wpdb->get_var($wpdb->prepare("SELECT order_id FROM $table WHERE order_id=%d",$order->get_id()))) continue;
            $snapshot = pwpro_snapshot($order);
            if ($snapshot) $orders[] = $snapshot;
            if (count($orders)>=200) break;
        }
    } while (count($orders)<200 && $page <= $result->max_num_pages);
    if (!$orders) return 0;
    $batch = wp_generate_uuid4(); $saved = 0;
    foreach (packsplit_balance($orders,$count,$metric) as $i=>$bin) {
        foreach ($bin['orders'] as $o) {
            $json = wp_json_encode($o);
            if ($json === false) return new WP_Error('encoding','Could not encode order. Previously saved assignments remain available.');
            $n = $wpdb->query($wpdb->prepare("INSERT INTO $table (order_id,batch,station,state,snapshot,created) VALUES (%d,%s,%d,'pending',%s,%s) ON DUPLICATE KEY UPDATE order_id=order_id",$o['id'],$batch,$i+1,$json,current_time('mysql',true)));
            if ($n === false) return new WP_Error('database','Save failed. Previously saved assignments remain available.');
            $saved += $n;
        }
    }
    return $saved;
}
function pwpro_change($id,$action,$station=0) {
    global $wpdb;
    $table = pwpro_table();
    if ($action === 'complete') {
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE order_id=%d AND state='pending'",$id));
        if (!$row || wp_json_encode(pwpro_snapshot(wc_get_order($id))) !== $row->snapshot) return new WP_Error('changed','Order changed or is no longer pending. Review before packing.');
        return $wpdb->query($wpdb->prepare("UPDATE $table SET state='packed' WHERE order_id=%d AND state='pending' AND station=%d",$id,$row->station));
    }
    if ($action === 'move' && $station>=1 && $station<=20) return $wpdb->query($wpdb->prepare("UPDATE $table SET station=%d WHERE order_id=%d AND state='pending'",$station,$id));
    if ($action === 'release') return $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE order_id=%d AND state='pending'",$id));
    return new WP_Error('action','Invalid action.');
}
function pwpro_page() {
    global $wpdb;
    if (!current_user_can('manage_woocommerce')) wp_die('Access denied');
    if (!function_exists('packsplit_balance') || !function_exists('wc_get_orders')) { echo '<div class="wrap"><p>PackWorkload and WooCommerce are required.</p></div>'; return; }
    $table = pwpro_table();
    echo '<div class="wrap"><h1>Packing Sessions</h1><p>Saved assignments are separate from WooCommerce order status. Use this page for managed packing, not the free snapshot screen.</p>';
    if (isset($_POST['pwpro_action'])) {
        check_admin_referer('pwpro_change');
        $action = is_string($_POST['pwpro_action']) ? sanitize_key(wp_unslash($_POST['pwpro_action'])) : '';
        $int = static function($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? absint($_POST[$key]) : 0; };
        $metric = isset($_POST['metric']) && is_string($_POST['metric']) ? sanitize_key(wp_unslash($_POST['metric'])) : '';
        $result = $action==='create' ? pwpro_create($int('count'),$metric) : pwpro_change($int('order_id'),$action,$int('station'));
        echo '<p role="status">'.esc_html(is_wp_error($result) ? $result->get_error_message() : ($result===false ? 'Database operation failed.' : 'Rows changed: '.$result)).'</p>';
    }
    echo '<form method="post">';
    wp_nonce_field('pwpro_change');
    echo '<label>Stations <input type="number" name="count" min="1" max="20" value="4" required></label> <select name="metric"><option value="orders">Orders</option><option value="items">Items</option><option value="lines">Lines</option></select> <button class="button button-primary" name="pwpro_action" value="create">Create saved batch</button></form>';
    $rows = $wpdb->get_results("SELECT * FROM $table WHERE state='pending' ORDER BY created,batch,station,order_id LIMIT 200");
    $pending = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE state='pending'");
    $packed = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE state='packed'");
    echo '<h2>'.esc_html($pending).' outstanding / '.esc_html($packed).' packed</h2><p>Showing up to 200 outstanding assignments.</p>';
    foreach ($rows as $row) {
        $o = json_decode($row->snapshot,true);
        $changed = wp_json_encode(pwpro_snapshot(wc_get_order($row->order_id))) !== $row->snapshot;
        echo '<section style="background:white;padding:12px;margin:10px 0"><h3>Station '.esc_html($row->station).' — Order #'.esc_html($o['number']).'</h3><p>Batch '.esc_html($row->batch).'</p>';
        if ($changed) echo '<p><strong>Order changed. Do not pack from this snapshot. Review and release if appropriate.</strong></p>';
        echo '<ul>';
        foreach ($o['rows'] as $item) echo '<li>'.esc_html($item['qty'].' × '.$item['name'].' '.$item['variation'].' — '.$item['sku']).'</li>';
        echo '</ul><form method="post">';
        wp_nonce_field('pwpro_change');
        echo '<input type="hidden" name="order_id" value="'.esc_attr($row->order_id).'">';
        if (!$changed) echo '<button class="button button-primary" name="pwpro_action" value="complete">Mark packed</button> ';
        echo '<label>Station <input type="number" name="station" min="1" max="20" value="'.esc_attr($row->station).'"></label> <button class="button" name="pwpro_action" value="move">Reassign</button> <button class="button" name="pwpro_action" value="release">Release unfinished assignment</button></form></section>';
    }
    echo '</div>';
}
