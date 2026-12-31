<?php
// Run only in the isolated PackSplit test store via wp eval-file.
if (get_option('blogname') !== 'PackSplit Test Store') WP_CLI::error('Wrong test store');
function ps_assert($ok,$label) { if (!$ok) WP_CLI::error($label); WP_CLI::log('PASS: '.$label); }
$user=get_user_by('login','packsplitadmin');
ps_assert($user && user_can($user,'manage_woocommerce'),'Administrator capability');
wp_set_current_user($user->ID);
function ps_render($count,$metric) {
    $_POST=['packsplit_generate'=>'1','packers'=>(string)$count,'metric'=>$metric,'_wpnonce'=>wp_create_nonce('packsplit_generate')];
    $_REQUEST=$_POST;
    ob_start(); packsplit_page(); return ob_get_clean();
}
function ps_snapshot() {
    global $wpdb;
    $tables=$wpdb->get_col('SHOW TABLES');
    $out=[];
    foreach ($tables as $table) {
        if (preg_match('/(?:posts|postmeta|wc_orders|wc_orders_meta|wc_order_addresses|wc_order_operational_data|woocommerce_order_items|woocommerce_order_itemmeta|wc_product_meta_lookup)$/',$table)) {
            $out[$table]=$wpdb->get_results('SELECT * FROM `'.str_replace('`','``',$table).'`',ARRAY_A);
        }
    }
    return hash('sha256',serialize($out));
}
$before=ps_snapshot();
$pro = is_plugin_active('packsplit-pro/packsplit-pro.php');
ps_assert(array_keys(packsplit_metrics()) === ($pro ? ['orders','items','lines'] : ['orders']), 'Edition metrics');
foreach (array_keys(packsplit_metrics()) as $metric) {
    $html=ps_render(2,$metric);
    ps_assert((strpos($html,'Allocation map')!==false)===$pro,'Edition map');
    ps_assert(strpos($html,'5 eligible orders; 1 excluded; 0 outside')!==false,$metric.' eligible orders');
    preg_match_all('/<h3>Order #(\d+)<\/h3>/',$html,$matches);
    $ids=$matches[1]; sort($ids);
    ps_assert($ids===['15','16','17','18','19'],$metric.' unique assignments');
    ps_assert(strpos($html,'value="2" required')!==false && strpos($html,'value="'.$metric.'" selected=')!==false,$metric.' form retention');
    ps_assert(strpos($html,'<td>7</td>')!==false,$metric.' refund quantity');
    ps_assert(strpos($html,'<h3>Order #20</h3>')===false,$metric.' fully refunded order excluded');
}
ps_assert(strpos(ps_render(0,'orders'),'Invalid settings.')!==false,'Invalid count rejected');
ps_assert(strpos(ps_render(2,'invalid'),'Invalid settings.')!==false,'Invalid metric rejected');
ps_assert($before===ps_snapshot(),'Order and inventory tables unchanged');
wp_set_current_user(0);
ps_assert(!current_user_can('manage_woocommerce'),'Anonymous lacks capability');
WP_CLI::success('Integration smoke tests passed; including fully refunded fixture exclusion.');
