<?php
/**
 * Plugin Name: PackWorkload Pro
 * Description: Persistent packing sessions, advanced balancing and workload visualization for PackWorkload.
 * Version: 0.5.0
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
        verified longtext NULL,
        revision bigint(20) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (order_id),
        KEY batch (batch)
    ) " . $wpdb->get_charset_collate() . ";");
}
register_activation_hook(__FILE__, 'pwpro_install');
add_action('admin_init', static function() {
    if (current_user_can('manage_woocommerce') && get_option('pwpro_schema') !== '3') {
        pwpro_install();
        global $wpdb;
        $columns = $wpdb->get_col('SHOW COLUMNS FROM '.pwpro_table());
        if (in_array('verified',$columns,true) && in_array('revision',$columns,true)) update_option('pwpro_schema','3',false);
    }
});
add_action('admin_menu', static function() {
    remove_submenu_page('woocommerce', 'packsplit');
    add_submenu_page('woocommerce', 'PackWorkload', 'PackWorkload', 'manage_woocommerce', 'pwpro-sessions', 'pwpro_router');
}, 99);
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
function pwpro_change($id,$action,$station=0,$revision=-1,$line=-1,$quantity=null) {
    global $wpdb;
    $table = pwpro_table();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE order_id=%d AND state='pending'",$id));
    if (!$row || (int)$row->revision !== $revision) return new WP_Error('stale','Assignment changed. Reload and try again.');
    $snapshot = json_decode($row->snapshot,true);
    $verified = json_decode($row->verified ?? '[]',true) ?: [];
    if (in_array($action,['verify','complete'],true)) {
        if (wp_json_encode(pwpro_snapshot(wc_get_order($id))) !== $row->snapshot) return new WP_Error('changed','Order changed. Review before packing.');
        if ($action === 'verify') {
            if (!isset($snapshot['rows'][$line]) || !is_numeric($quantity) || !is_finite((float)$quantity) || (float)$quantity < 0 || (float)$quantity > (float)$snapshot['rows'][$line]['qty']) return new WP_Error('quantity','Invalid confirmed quantity.');
            $verified[$line]=(float)$quantity;
            return $wpdb->query($wpdb->prepare("UPDATE $table SET verified=%s,revision=revision+1 WHERE order_id=%d AND state='pending' AND revision=%d",wp_json_encode($verified),$id,$revision));
        }
        foreach ($snapshot['rows'] as $i=>$item) if ((float)($verified[$i]??0)!==(float)$item['qty']) return new WP_Error('incomplete','Confirm every item before completing this order.');
        return $wpdb->query($wpdb->prepare("UPDATE $table SET state='packed',revision=revision+1 WHERE order_id=%d AND state='pending' AND revision=%d",$id,$revision));
    }
    if ($action === 'move' && $station>=1 && $station<=20) return $wpdb->query($wpdb->prepare("UPDATE $table SET station=%d,revision=revision+1 WHERE order_id=%d AND state='pending' AND revision=%d",$station,$id,$revision));
    if ($action === 'release') {
        if (array_sum($verified)>0) return new WP_Error('progress','Reset confirmed quantities before releasing this assignment.');
        return $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE order_id=%d AND state='pending' AND revision=%d",$id,$revision));
    }
    return new WP_Error('action','Invalid action.');
}
function pwpro_page() {
    global $wpdb;
    if (!current_user_can('manage_woocommerce')) wp_die('Access denied');
    if (!function_exists('packsplit_balance') || !function_exists('wc_get_orders')) { echo '<div class="wrap"><p>PackWorkload and WooCommerce are required.</p></div>'; return; }
    $table = pwpro_table();
    echo '<div class="wrap"><h1>Saved packing lists</h1><p>Review and print previously allocated orders. Packing does not change WooCommerce order status.</p>';
    if (isset($_POST['pwpro_action'])) {
        check_admin_referer('pwpro_change');
        $action = is_string($_POST['pwpro_action']) ? sanitize_key(wp_unslash($_POST['pwpro_action'])) : '';
        $int = static function($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? absint($_POST[$key]) : 0; };
        $metric = isset($_POST['metric']) && is_string($_POST['metric']) ? sanitize_key(wp_unslash($_POST['metric'])) : '';
        $result = $action==='create' ? pwpro_create($int('count'),$metric) : pwpro_change($int('order_id'),$action,$int('station'),isset($_POST['revision']) && is_string($_POST['revision']) ? (int)$_POST['revision'] : -1,isset($_POST['line']) && is_string($_POST['line']) ? (int)$_POST['line'] : -1,isset($_POST['quantity']) && is_string($_POST['quantity']) ? wp_unslash($_POST['quantity']) : null);
        echo '<p role="status">'.esc_html(is_wp_error($result) ? $result->get_error_message() : ($result===false ? 'Database operation failed.' : 'Rows changed: '.$result)).'</p>';
    }
    $count = isset($_POST['count']) && is_string($_POST['count']) ? max(1,min(20,absint($_POST['count']))) : 4;
    $metric = isset($_POST['metric']) && is_string($_POST['metric']) ? sanitize_key(wp_unslash($_POST['metric'])) : 'items';
    $batch = isset($_GET['batch']) && is_string($_GET['batch']) ? sanitize_text_field(wp_unslash($_GET['batch'])) : '';
    $batches = $wpdb->get_results("SELECT batch, MIN(created) AS created, COUNT(*) AS total FROM $table GROUP BY batch ORDER BY created DESC,batch DESC LIMIT 100");
    if (!$batch && $batches) $batch = $batches[0]->batch;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE batch=%s ORDER BY station,order_id",$batch));
    $stations = []; $pending=0; $packed=0; $units=0;
    foreach ($rows as $row) {
        $o = json_decode($row->snapshot,true);
        if (!is_array($o)) continue;
        $stations[$row->station][] = [$row,$o];
        $units += $o['items'];
        if ($row->state==='packed') $packed++; else $pending++;
    }
    $total=$pending+$packed;
    echo '<style>
    .pw-board{--ink:#17243a;--line:#dce3ed;color:var(--ink);max-width:1500px}
    .pw-board *{box-sizing:border-box}.pw-hero{background:#17243a;color:white;padding:22px 26px;border-radius:8px 8px 0 0;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}
    .pw-hero h2{color:white;font-size:25px;margin:0}.pw-hero p{color:#cbd5e1;margin:6px 0 0}.pw-kpis{display:grid;grid-template-columns:repeat(4,1fr);background:white;border:1px solid var(--line)}
    .pw-kpis div{padding:18px;border-right:1px solid var(--line)}.pw-kpis strong{display:block;font-size:30px;line-height:1.2}.pw-kpis small{color:#526174;text-transform:uppercase;letter-spacing:.08em}
    .pw-tools{display:flex;align-items:end;flex-wrap:wrap;gap:12px;padding:16px;background:white;border:1px solid var(--line);margin:12px 0}.pw-tools label{display:grid;gap:5px;font-weight:600}
    .pw-map{background:white;padding:18px;border:1px solid var(--line);margin-bottom:14px}.pw-map h2{margin:0 0 14px}.pw-lane{display:grid;grid-template-columns:100px minmax(0,1fr) 100px;gap:12px;align-items:center;margin:9px 0}.pw-track{display:flex;height:28px;background:#edf1f6;gap:2px}.pw-tile{min-width:0;overflow:hidden;text-align:center;line-height:28px;background:#254fc4;color:white;text-decoration:none;font-size:11px}.pw-tile.done{background:#087d79}.pw-tile:focus,.pw-tile:hover{color:white;outline:2px solid #17243a}
    .pw-station{background:white;border:1px solid var(--line);border-top:4px solid #254fc4;margin:14px 0;padding:16px}.pw-station:nth-of-type(even){border-top-color:#087d79}.pw-station h2{margin:0}.pw-station-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px}.pw-progress{width:180px;max-width:100%;accent-color:#087d79}
    .pw-board table{width:100%;border-collapse:collapse}.pw-board th{text-align:left;background:#f1f4f8;font-size:11px;text-transform:uppercase;letter-spacing:.05em}.pw-board td,.pw-board th{padding:10px;border-bottom:1px solid var(--line);vertical-align:top}.pw-board td ul{margin:0}.pw-board td form{display:flex;flex-wrap:wrap;gap:5px;align-items:center}.pw-board input[type=number]{width:65px}.pw-state{font-weight:600}.pw-done{color:#087d79}.pw-warn{color:#9a3412}.pw-scroll{overflow-x:auto}.pw-board a:focus-visible,.pw-board button:focus-visible{outline:3px solid #254fc4;outline-offset:2px}
    @media(max-width:700px){.pw-kpis{grid-template-columns:repeat(2,1fr)}.pw-lane{grid-template-columns:65px minmax(0,1fr) 65px}.pw-board td,.pw-board th{padding:7px}}
    @media print{#adminmenumain,#wpadminbar,#wpfooter,.pw-tools,.pw-actions,.pw-hero button,.pw-map{display:none!important}#wpcontent{margin:0!important}.pw-station{break-before:page;border:0}.pw-station:first-of-type{break-before:auto}.pw-board td,.pw-board th{color:black!important}.pw-board tr{break-inside:avoid}}
    </style><div class="pw-board"><header class="pw-hero"><div><h2>PackWorkload / Operations</h2><p>Saved batches · Station workload · Packing progress</p></div><button class="button" onclick="window.print()">Print saved sheets</button></header>';
    echo '<div class="pw-kpis"><div><small>Outstanding</small><strong>'.esc_html($pending).'</strong></div><div><small>Packed</small><strong>'.esc_html($packed).'</strong></div><div><small>Assigned units</small><strong>'.esc_html($units).'</strong></div><div><small>Completion</small><strong>'.esc_html($total ? round(100*$packed/$total) : 0).'%</strong></div></div>';
    echo '<form method="post" class="pw-tools">';
    wp_nonce_field('pwpro_change');
    echo '<label>Stations<input type="number" name="count" min="1" max="20" value="'.esc_attr($count).'" required></label><label>Balance by<select name="metric">';
    foreach (['orders'=>'Orders','items'=>'Items','lines'=>'Order lines'] as $key=>$label) echo '<option value="'.esc_attr($key).'"'.selected($metric,$key,false).'>'.esc_html($label).'</option>';
    echo '</select></label><button class="button button-primary" name="pwpro_action" value="create">Create saved batch</button></form>';
    echo '<form method="get" class="pw-tools"><input type="hidden" name="page" value="pwpro-sessions"><label>Saved batch<select name="batch">';
    foreach ($batches as $b) echo '<option value="'.esc_attr($b->batch).'"'.selected($batch,$b->batch,false).'>'.esc_html($b->created.' UTC · '.$b->total.' orders · '.substr($b->batch,0,8)).'</option>';
    echo '</select></label><button class="button">View batch</button></form>';
    $max=1;
    foreach ($stations as $entries) $max=max($max,array_sum(array_map(static function($e){return $e[1]['items'];},$entries)));
    echo '<section class="pw-map"><h2>Station workload</h2><p>Tile width = assigned units on a common scale. Blue: outstanding. Teal: packed.</p>';
    foreach ($stations as $station=>$entries) {
        $load=array_sum(array_map(static function($e){return $e[1]['items'];},$entries));
        echo '<div class="pw-lane"><strong>Station '.esc_html($station).'</strong><div class="pw-track">';
        foreach ($entries as $e) { [$row,$o]=$e; echo '<a class="pw-tile '.($row->state==='packed'?'done':'').'" style="flex:0 0 '.esc_attr(100*$o['items']/$max).'%" href="#pw-order-'.esc_attr($row->order_id).'" aria-label="'.esc_attr('Order '.$o['number'].', '.$o['items'].' units, '.$row->state).'">#'.esc_html($o['number']).'</a>'; }
        echo '</div><span>'.esc_html($load).' units</span></div>';
    }
    echo '</section>';
    foreach ($stations as $station=>$entries) {
        $done=count(array_filter($entries,static function($e){return $e[0]->state==='packed';}));
        echo '<section class="pw-station"><div class="pw-station-head"><h2>Station '.esc_html($station).'</h2><div><progress class="pw-progress" aria-label="Station completion" max="'.esc_attr(count($entries)).'" value="'.esc_attr($done).'"></progress> '.esc_html($done.'/'.count($entries)).' packed</div></div><div class="pw-scroll"><table><thead><tr><th>Order</th><th>Products / SKU</th><th>Status</th><th class="pw-actions">Actions</th></tr></thead><tbody>';
        foreach ($entries as $e) {
            [$row,$o]=$e;
            $changed=$row->state==='pending' && wp_json_encode(pwpro_snapshot(wc_get_order($row->order_id)))!==$row->snapshot;
            echo '<tr id="pw-order-'.esc_attr($row->order_id).'"><td><strong>#'.esc_html($o['number']).'</strong><br>'.esc_html($o['items']).' units</td><td><ul>';
            $verified=json_decode($row->verified ?? '[]',true) ?: [];
            $all=true;
            foreach ($o['rows'] as $i=>$item) {
                $q=(float)($verified[$i]??0);
                if ($q !== (float)$item['qty']) $all=false;
                echo '<li><strong>'.esc_html($item['qty']).' ×</strong> '.esc_html($item['name'].' '.$item['variation']).'<br><small>'.esc_html($item['sku'] ?: 'Missing SKU').'</small> · '.esc_html($q.'/'.$item['qty']).' confirmed';
                if ($row->state==='pending' && !$changed) {
                    echo '<form method="post" class="pw-actions">'; wp_nonce_field('pwpro_change');
                    echo '<input type="hidden" name="order_id" value="'.esc_attr($row->order_id).'"><input type="hidden" name="revision" value="'.esc_attr($row->revision).'"><input type="hidden" name="line" value="'.esc_attr($i).'"><input aria-label="Confirmed quantity" type="number" min="0" max="'.esc_attr($item['qty']).'" step="any" name="quantity" value="'.esc_attr($q).'" required><button class="button" name="pwpro_action" value="verify">Save quantity</button></form>';
                }
                echo '</li>';
            }
            echo '</ul></td><td class="pw-state '.($changed?'pw-warn':($row->state==='packed'?'pw-done':'')).'">'.esc_html($changed?'Changed — review':($row->state==='packed'?'Packed':'Outstanding')).'</td><td class="pw-actions">';
            if ($row->state==='pending') {
                echo '<form method="post">'; wp_nonce_field('pwpro_change');
                echo '<input type="hidden" name="order_id" value="'.esc_attr($row->order_id).'">';
                echo '<input type="hidden" name="revision" value="'.esc_attr($row->revision).'">';
                if (!$changed && $all) echo '<button class="button button-primary" name="pwpro_action" value="complete">Mark packed</button>';
                echo '<input aria-label="Destination station" type="number" name="station" min="1" max="20" value="'.esc_attr($station).'"><button class="button" name="pwpro_action" value="move">Move</button><button class="button" name="pwpro_action" value="release">Release</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></section>';
    }
    if (!$rows) echo '<p>No saved assignments in this batch. Create a batch to begin.</p>';
    echo '</div></div>';
}

function pwpro_url($args=[]) {
    return add_query_arg(array_merge(['page'=>'pwpro-sessions'],$args),admin_url('admin.php'));
}
function pwpro_legacy_router() {
    if (!current_user_can('manage_woocommerce')) wp_die('Access denied');
    if (!function_exists('wc_get_orders') || !function_exists('packsplit_balance')) { echo '<div class="wrap"><h1>PackWorkload</h1><p>Activate WooCommerce and PackWorkload Free to continue.</p></div>'; return; }
    if (isset($_GET['view']) && $_GET['view']==='board') { pwpro_page(); return; }
    global $wpdb;
    $table=pwpro_table();
    $message='';
    $station=isset($_GET['station']) && is_string($_GET['station']) ? absint($_GET['station']) : 0;
    if (isset($_POST['guided_action'])) {
        check_admin_referer('pwpro_guided');
        $action=is_string($_POST['guided_action']) ? sanitize_key(wp_unslash($_POST['guided_action'])) : '';
        $num=static function($k,$default=0){return isset($_POST[$k]) && is_string($_POST[$k]) ? (int)$_POST[$k] : $default;};
        if ($action==='create') {
            $count=$num('count');
            $result=pwpro_create($count,'items');
            if (!is_wp_error($result) && $result>0) update_option('pwpro_station_count',$count,false);
        } else {
            $result=pwpro_change($num('order_id'),$action,0,$num('revision',-1),$num('line',-1),isset($_POST['quantity']) && is_string($_POST['quantity']) ? wp_unslash($_POST['quantity']) : null);
        }
        if ($action==='preview'&&!is_wp_error($preview)) { $preview['token']=wp_generate_uuid4();set_transient('pwpro_plan_'.get_current_user_id(),$preview,15*MINUTE_IN_SECONDS); }
        $message=$action==='preview'&&!is_wp_error($result)?'Allocation preview — not saved.':(is_wp_error($result)?$result->get_error_message():($result===false?'Database operation failed.':($result===0?'No change. Refresh and review current work.':'Progress saved.'));
    }
    $pending=$wpdb->get_results("SELECT station,COUNT(*) AS total FROM $table WHERE state='pending' GROUP BY station ORDER BY station");
    echo '<div class="wrap"><style>.pw-guide{max-width:850px;margin:24px auto;color:#17243a}.pw-guide header{background:#17243a;color:white;padding:24px;border-radius:12px 12px 0 0}.pw-guide header h1{color:white;margin:0;font-size:26px}.pw-guide main{background:white;padding:28px;border:1px solid #dce3ed;border-radius:0 0 12px 12px}.pw-guide h2{font-size:24px;line-height:1.3}.pw-guide .pw-choice{display:block;padding:16px;margin:10px 0;border:1px solid #dce3ed;border-radius:8px;text-decoration:none;font-size:16px}.pw-guide .button-primary{padding:8px 20px;height:auto;font-size:15px}.pw-guide progress{width:100%;height:14px;accent-color:#087d79}.pw-guide .pw-item{border-top:1px solid #dce3ed;padding:18px 0}.pw-guide input[type=number]{width:90px;font-size:18px}.pw-guide footer{padding:16px 0;display:flex;gap:20px;flex-wrap:wrap}</style><div class="pw-guide"><header><h1>PackWorkload Pro</h1><p>Guided fulfilment</p></header><main>';
    if ($message) echo '<p role="status">'.esc_html($message).'</p>';
    if ($pending===null || $wpdb->last_error) {
        echo '<h2>Unable to load saved work</h2><p>Check the plugin database before continuing.</p>';
    } elseif ($pending) {
        if (!$station && count($pending)===1) $station=(int)$pending[0]->station;
        if (!$station) {
            echo '<h2>Resume packing</h2><p>Choose the station you are working at.</p>';
            foreach ($pending as $p) echo '<a class="pw-choice" href="'.esc_url(pwpro_url(['station'=>$p->station])).'">Station '.esc_html($p->station).' — '.esc_html($p->total).' outstanding orders</a>';
        } else {
            $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE state='pending' AND station=%d ORDER BY created,order_id",$station));
            $row=null;$blocked=0;
            foreach ($rows as $candidate) {
                if (wp_json_encode(pwpro_snapshot(wc_get_order($candidate->order_id)))!==$candidate->snapshot) { $blocked++; continue; }
                $row=$candidate;break;
            }
            if (!$row) {
                echo '<h2>'.($blocked?'Orders need review':'Station caught up').'</h2><p>'.($blocked?'Changed orders require supervisor review before packing.':'No outstanding work at this station.').'</p>';
            } else {
                $o=json_decode($row->snapshot,true);$verified=json_decode($row->verified??'[]',true)?:[];$sum=array_sum($verified);
                echo '<p>Station '.esc_html($station).' · '.esc_html(count($rows)).' outstanding</p><h2>Pack order #'.esc_html($o['number']).'</h2><progress max="'.esc_attr($o['items']).'" value="'.esc_attr($sum).'"></progress><p>'.esc_html($sum).' / '.esc_html($o['items']).' units confirmed</p>';
                $all=true;
                foreach ($o['rows'] as $i=>$item) {
                    $q=(float)($verified[$i]??0);if ($q!==(float)$item['qty']) $all=false;
                    echo '<div class="pw-item"><strong>'.esc_html($item['name'].' '.$item['variation']).'</strong><p>'.esc_html($item['sku']?:'Missing SKU').' · '.esc_html($q.'/'.$item['qty']).' confirmed</p><form method="post" action="'.esc_url(pwpro_url(['station'=>$station])).'">';
                    wp_nonce_field('pwpro_guided');
                    echo '<input type="hidden" name="order_id" value="'.esc_attr($row->order_id).'"><input type="hidden" name="revision" value="'.esc_attr($row->revision).'"><input type="hidden" name="line" value="'.esc_attr($i).'"><label>Confirmed quantity <input name="quantity" type="number" min="0" max="'.esc_attr($item['qty']).'" step="any" required value="'.esc_attr($q).'"></label> <button class="button" name="guided_action" value="verify">Confirm quantity</button></form></div>';
                }
                if ($all) {
                    echo '<form method="post" action="'.esc_url(pwpro_url(['station'=>$station])).'">';wp_nonce_field('pwpro_guided');
                    echo '<input type="hidden" name="order_id" value="'.esc_attr($row->order_id).'"><input type="hidden" name="revision" value="'.esc_attr($row->revision).'"><button class="button button-primary" name="guided_action" value="complete">Complete order and continue</button></form>';
                }
                if ($blocked) echo '<p>'.esc_html($blocked).' changed orders skipped. Review in operations dashboard.</p>';
            }
        }
    } else {
        $eligible=0;$page=1;
        do {
            $result=wc_get_orders(['status'=>['wc-processing'],'type'=>'shop_order','limit'=>100,'page'=>$page++,'paginate'=>true]);
            foreach ($result->orders as $order) {
                if (!$wpdb->get_var($wpdb->prepare("SELECT order_id FROM $table WHERE order_id=%d",$order->get_id())) && pwpro_snapshot($order)) $eligible++;
                if ($eligible>=200) break;
            }
        } while ($eligible<200 && $page<=$result->max_num_pages);
        if (!$eligible) echo '<h2>All caught up</h2><p>No unassigned eligible orders found. New processing orders will appear here automatically.</p>';
        else {
            echo '<h2>'.esc_html($eligible).($eligible===200?'+':'').' orders ready to pack</h2><p>How many stations are packing today? We will balance by item quantity.</p><form method="post">';wp_nonce_field('pwpro_guided');
            echo '<label>Stations <input type="number" name="count" min="1" max="20" required value="'.esc_attr(max(1,min(20,(int)get_option('pwpro_station_count',1)))).'"></label> <button class="button button-primary" name="guided_action" value="create">Allocate and start packing</button></form>';
        }
    }
    echo '</main><footer><a href="'.esc_url(pwpro_url()).'">Guided home / change station</a><a href="'.esc_url(pwpro_url(['view'=>'board'])).'">Supervisor operations &amp; history</a><a href="'.esc_url(admin_url('admin.php?page=packsplit')).'">Read-only allocation</a></footer></div></div>';
}

function pwpro_router() {
    if (!current_user_can('manage_woocommerce')) wp_die('Access denied');
    if (!function_exists('wc_get_orders') || !function_exists('packsplit_balance')) { echo '<div class="wrap"><p>WooCommerce and PackWorkload are required.</p></div>'; return; }
    global $wpdb;
    $table=pwpro_table();
    $get=static function($k){return isset($_GET[$k])&&is_string($_GET[$k])?sanitize_text_field(wp_unslash($_GET[$k])):'';};
    $view=$get('view')?:'overview';
    if ($view==='split') $view='overview';
    if ($view==='preview') { echo '<p><a href="'.esc_url(pwpro_url()).'">Return to PackWorkload</a></p>'; packsplit_page(); return; }
    if ($view==='board') { echo '<p><a href="'.esc_url(pwpro_url()).'">Return to workspace</a></p>'; pwpro_page(); return; }
    $station=absint($get('station'));$id=absint($get('order'));$message='';
    if (isset($_POST['workspace_action'])) {
        check_admin_referer('pwpro_workspace');
        $p=static function($k){return isset($_POST[$k])&&is_string($_POST[$k])?wp_unslash($_POST[$k]):'';};
        $action=$p('workspace_action');
        if ($action==='preview') {
            $count=filter_var($p('count'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>20]]);$metric=$p('metric');
            $preview=($count!==false&&in_array($metric,['orders','items','lines'],true))?pwpro_plan($count,$metric):new WP_Error('settings','Invalid allocation settings.');
            $result=is_wp_error($preview)?$preview:0;
        } elseif ($action==='save_plan') {
            $token=$p('plan_token');$plan=get_transient('pwpro_plan_'.get_current_user_id());
            $result=(!is_array($plan)||!hash_equals($plan['token'],$token))?new WP_Error('plan','Allocation expired. Generate again.'):pwpro_save_plan($plan);
            if (!is_wp_error($result)) {delete_transient('pwpro_plan_'.get_current_user_id());update_option('pwpro_station_count',$plan['count'],false);update_option('pwpro_metric',$plan['metric'],false);}
        } elseif ($action==='claim') {
            $result=pwpro_claim($id);
        } elseif ($action==='create') {
            $count=filter_var($p('count'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>20]]);$metric=$p('metric')?:'items';$result=$count===false?new WP_Error('count','Enter 1–20 stations.'):pwpro_create($count,$metric);
            if (!is_wp_error($result)&&$result>0) {update_option('pwpro_station_count',$count,false);update_option('pwpro_metric',$metric,false);}
        } elseif (in_array($action,['verify','complete','scan'],true)) {
            $line=(int)$p('line');$quantity=$p('quantity');$revision=$p('revision')===''?-1:(int)$p('revision');
            if ($action==='scan') {
                $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE order_id=%d",$id));
                $snap=$row?json_decode($row->snapshot,true):null;$matches=[];
                foreach (($snap['rows']??[]) as $i=>$item) if ($item['sku']!==''&&$item['sku']===$p('sku')) $matches[]=$i;
                if (count($matches)!==1) $result=new WP_Error('sku','Incorrect or ambiguous SKU.');
                else { $line=$matches[0];$v=json_decode($row->verified??'[]',true)?:[];$quantity=(float)($v[$line]??0)+1;$result=pwpro_change($id,'verify',0,$revision,$line,$quantity); }
            } else $result=pwpro_change($id,$action,0,$revision,$line,$quantity);
            if ($action==='complete'&&$result===1) $id=0;
        } else $result=new WP_Error('action','Invalid action.');
        $message=is_wp_error($result)?$result->get_error_message():($result===1||$result>1?'Progress saved.':'No change saved. Review current work.'));
    }
    $rows=$wpdb->get_results("SELECT * FROM $table WHERE state='pending' ORDER BY station,created,order_id");
    if ($wpdb->last_error) { echo '<div class="wrap"><p>Unable to load assignments.</p></div>';return; }
    $active=[];$loads=[];$blocked=0;
    foreach ($rows as $r) {
        $o=json_decode($r->snapshot,true);if (!is_array($o)||!isset($o['rows'],$o['items'])) continue;
        $v=json_decode($r->verified??'[]',true)?:[];$done=array_sum($v);
        $changed=wp_json_encode(pwpro_snapshot(wc_get_order($r->order_id)))!==$r->snapshot;
        $active[$r->order_id]=[$r,$o,$v,$changed];
        $s=(int)$r->station;if (!isset($loads[$s])) $loads[$s]=[0,0,0,0];
        $loads[$s][0]+=$done;$loads[$s][$changed?2:1]+=max(0,$o['items']-$done);$loads[$s][3]++;
        if ($changed) $blocked++;
    }
    $incoming=0;
    if ($view==='overview') {
        $page=1;do {
            $q=wc_get_orders(['status'=>['wc-processing'],'type'=>'shop_order','limit'=>100,'page'=>$page++,'paginate'=>true]);
            foreach ($q->orders as $order) {
                if (!$wpdb->get_var($wpdb->prepare("SELECT order_id FROM $table WHERE order_id=%d",$order->get_id()))&&pwpro_snapshot($order)) $incoming++;
                if ($incoming>=200) break;
            }
        } while ($incoming<200&&$page<=$q->max_num_pages);
    }
    $packed=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table WHERE state='packed'");
    $link=static function($label,$args=[],$primary=false){return '<a class="button '.($primary?'button-primary':'').'" href="'.esc_url(pwpro_url($args)).'">'.esc_html($label).'</a>';};
    $form=static function($action,$r=null){echo '<form method="post">';wp_nonce_field('pwpro_workspace');echo '<input type="hidden" name="workspace_action" value="'.esc_attr($action).'">';if ($r) echo '<input type="hidden" name="revision" value="'.esc_attr($r->revision).'">';};
    echo '<div class="wrap pw-workspace"><style>.pw-workspace{max-width:1400px;color:#202c3c}.pw-workspace *{box-sizing:border-box}.pw-workspace header{background:#17283e;color:white;padding:20px;border-radius:8px 8px 0 0}.pw-workspace header h1{color:white;margin:0}.pw-workspace nav{display:flex;gap:20px;flex-wrap:wrap;padding:8px 0;border-bottom:1px solid #c3c4c7}.pw-workspace nav a{font-weight:600;text-decoration:none}.pw-workspace nav a[aria-current]{border-bottom:3px solid #2455a4}.pw-panel{background:white;border:1px solid #c3c4c7;padding:16px;margin:14px 0}.pw-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:12px}.pw-metrics strong,.pw-remaining{display:block;font-size:30px;line-height:1.2}.pw-line{display:flex;align-items:center;gap:16px;flex-wrap:wrap;padding:16px 0;border-bottom:1px solid #e1e6ec}.pw-grow{flex:1;min-width:150px}.pw-workspace .button,.pw-workspace input{min-height:44px}.pw-workspace .button{display:inline-flex;align-items:center}.pw-workspace input[type=number]{width:90px}.pw-track{display:flex;background:#edf1f5;height:30px;flex:1;min-width:120px}.pw-track span{display:grid;place-items:center;overflow:hidden}.pw-workspace progress{width:100%;accent-color:#16846c}.pw-workspace details{margin:16px 0}.pw-workspace a:focus-visible,.pw-workspace button:focus-visible{outline:3px solid #2455a4;outline-offset:2px}</style><h1>PackWorkload</h1><p>Assign orders and manage packing.</p><nav>';
    foreach (['overview'=>'Allocation','packing'=>'Pack orders'] as $key=>$label) echo '<a '.($view===$key?'aria-current="page"':'').' href="'.esc_url(pwpro_url(['view'=>$key])).'">'.esc_html($label).'</a>';
    echo '</nav>';
    if ($message) echo '<p role="status" class="pw-panel">'.esc_html($message).'</p>';
    if ($view==='overview') {
        $plan=isset($preview)&&!is_wp_error($preview)?$preview:null;
        $count=$plan?$plan['count']:max(1,min(20,(int)get_option('pwpro_station_count',4)));
        $metric=$plan?$plan['metric']:get_option('pwpro_metric','items');
        echo '<section class="pw-panel pw-no-print"><h2>Distribute orders</h2><p>'.esc_html($incoming).($incoming===200?'+':'').' unassigned eligible orders</p>';
        $form('preview');echo '<label>Packers <input type="number" name="count" min="1" max="20" required value="'.esc_attr($count).'"></label> <label>Balance by <select name="metric">';
        foreach (['orders'=>'Order count','items'=>'Item quantity','lines'=>'Order lines'] as $key=>$label) echo '<option value="'.esc_attr($key).'"'.selected($metric,$key,false).'>'.esc_html($label).'</option>';
        echo '</select></label> <button class="button button-primary">Generate allocation</button></form></section>';
        if ($plan) {
            echo '<section class="pw-panel"><h2>Allocation preview</h2><p>Only unassigned orders are included. Save this allocation before using its packing lists.</p>';
            $max=max(1,...array_column($plan['bins'],'load'));
            foreach ($plan['bins'] as $i=>$bin) {
                echo '<section class="pw-plan-sheet"><h3>Packer '.esc_html($i+1).' · '.esc_html(count($bin['orders'])).' orders · '.esc_html($bin['load']).' '.esc_html($metric).'</h3><div class="pw-track">';
                foreach ($bin['orders'] as $o) { $weight=$metric==='orders'?1:$o[$metric];echo '<a style="background:#2271b1;color:white;text-align:center;overflow:hidden;width:'.esc_attr(100*$weight/$max).'%" href="#pw-preview-'.esc_attr($o['id']).'">#'.esc_html($o['number']).'</a>'; }
                echo '</div><details open><summary>Packing list</summary><table class="widefat striped"><thead><tr><th>Order</th><th>Product</th><th>SKU</th><th>Qty</th></tr></thead><tbody>';
                foreach ($bin['orders'] as $o) foreach ($o['rows'] as $j=>$item) echo '<tr'.($j===0?' id="pw-preview-'.esc_attr($o['id']).'"':'').'><td>#'.esc_html($o['number']).'</td><td>'.esc_html($item['name'].' '.$item['variation']).'</td><td>'.esc_html($item['sku']).'</td><td>'.esc_html($item['qty']).'</td></tr>';
                echo '</tbody></table></details></section>';
            }
            if (array_sum(array_map(static function($b){return count($b['orders']);},$plan['bins']))) { $form('save_plan');echo '<input type="hidden" name="plan_token" value="'.esc_attr($plan['token']).'"><button class="button button-primary">Save allocation &amp; start packing</button></form>'; }
            echo '</section>';
        }
        echo '<div class="pw-metrics">';
        foreach (['Outstanding orders'=>count($active),'Unassigned'=>$incoming,'Needs attention'=>$blocked,'Packed (all time)'=>$packed] as $label=>$n) echo '<div class="pw-panel"><strong>'.esc_html($n).'</strong>'.esc_html($label).'</div>';
        echo '</div>';
        if ($blocked) echo '<div class="notice notice-warning inline"><p>'.$link('Review affected orders',['view'=>'exceptions']).'</p></div>';
        for ($i=1;$i<=$count;$i++) if (!isset($loads[$i])) $loads[$i]=[0,0,0,0];
        ksort($loads);
        echo '<section class="pw-panel"><h2>Station workload</h2><p>Grey: verified · Blue: ready · Amber: changed order</p>';
        $max=1;foreach ($loads as $l) $max=max($max,$l[0]+$l[1]+$l[2]);
        foreach ($loads as $s=>$l) {echo '<div class="pw-line"><strong>Station '.esc_html($s).'</strong><div class="pw-track">';foreach (['#cbd5e1','#315da8','#ad661c'] as $i=>$color) if ($l[$i]>0) echo '<span style="width:'.esc_attr(100*$l[$i]/$max).'%;background:'.$color.';color:'.($i?'white':'#202c3c').'">'.esc_html($l[$i]).'</span>';echo '</div><span>'.esc_html($l[1]).' ready · '.esc_html($l[2]).' blocked</span>'.$link('Open station',['view'=>'packing','station'=>$s]).'</div>';}
        if (!$loads) echo '<p>No outstanding assignments.</p>';echo '</section>';
    } elseif ($view==='packing'&&$id&&!isset($active[$id])) {
        $existing=$wpdb->get_row($wpdb->prepare("SELECT state FROM $table WHERE order_id=%d",$id));
        $order=wc_get_order($id);$snapshot=pwpro_snapshot($order);
        echo '<section class="pw-panel"><h2>Order #'.esc_html($order?$order->get_order_number():$id).'</h2>';
        if ($existing) echo '<p>'.esc_html($existing->state==='packed'?'Already packed.':'Assignment unavailable.').'</p>';
        elseif (!$snapshot) echo '<p>This order has no eligible packing work.</p>';
        else { $form('claim');echo '<p>'.esc_html($snapshot['items']).' units to pack. Direct packing uses station 1.</p><button class="button button-primary">Start packing</button></form>'; }
        echo '</section>';
    } elseif ($view==='packing'&&$id&&isset($active[$id])) {
        [$r,$o,$v,$changed]=$active[$id];$station=(int)$r->station;
        echo '<section class="pw-panel"><p>Station '.esc_html($station).' · '.$link('Change order',['view'=>'packing','station'=>$station]).'</p><h2>Order #'.esc_html($o['number']).'</h2><strong class="pw-remaining">'.esc_html(max(0,$o['items']-array_sum($v))).' units remaining</strong><progress max="'.esc_attr($o['items']).'" value="'.esc_attr(array_sum($v)).'"></progress>';
        if ($changed) echo '<p>Order changed. Packing is blocked until reviewed.</p>';
        else {
            $form('scan',$r);echo '<label>Product SKU <input name="sku" required autocomplete="off"></label> <button class="button">Verify one unit</button></form><h3>Remaining products</h3>';
            foreach ([false,true] as $finished) {
                if ($finished) echo '<details><summary>Verified products and corrections</summary>';
                foreach ($o['rows'] as $i=>$item) {
                    $q=(float)($v[$i]??0);$qty=(float)$item['qty'];if ($finished?$q<$qty:$q>=$qty) continue;
                    echo '<div class="pw-line"><div class="pw-grow"><strong>'.esc_html($item['name']).'</strong><p>'.esc_html($item['variation'].' · '.$item['sku']).'</p></div><strong class="pw-remaining">'.esc_html($qty-$q).'</strong>';
                    $form('verify',$r);echo '<input type="hidden" name="line" value="'.esc_attr($i).'"><label>Confirmed total <input type="number" name="quantity" min="0" max="'.esc_attr($qty).'" step="any" required value="'.esc_attr($finished?$q:$qty).'"></label> <button class="button">'.($finished?'Correct':'Confirm').'</button></form></div>';
                }
                if ($finished) echo '</details>';
            }
            $all=true;foreach ($o['rows'] as $i=>$item) if ((float)($v[$i]??0)!==(float)$item['qty']) $all=false;
            if ($all) {$form('complete',$r);echo '<button class="button button-primary">Complete order</button></form>';}
        }
        echo '</section>';
    } elseif ($view==='history') {
        echo '<section class="pw-panel"><h2>Completed assignments</h2><p>Most recent 100 by assignment creation time, not completion time.</p>';
        foreach ($wpdb->get_results("SELECT * FROM $table WHERE state='packed' ORDER BY created DESC,order_id DESC LIMIT 100") as $r) {$o=json_decode($r->snapshot,true);echo '<div class="pw-line">Order #'.esc_html($o['number']??$r->order_id).' · Station '.esc_html($r->station).' · Packed</div>';}echo '</section>';
    } else {
        echo '<section class="pw-panel"><h2>'.esc_html($view==='exceptions'?'Changed orders':($view==='packing'?'Identify the physical order':'Assigned orders')).'</h2>';
        if ($view==='packing') {echo '<p>Select the order matching your physical packing slip.</p>';foreach ($loads as $s=>$l) echo $link('Station '.$s,['view'=>'packing','station'=>$s]).' ';}
        $shown=0;
        foreach ($active as $oid=>[$r,$o,$v,$changed]) {
            if ($view==='exceptions'&&!$changed||$view==='packing'&&($changed||($station&&$station!=(int)$r->station))) continue;
            $shown++;echo '<div class="pw-line"><div class="pw-grow"><strong>Order #'.esc_html($o['number']).'</strong><p>Station '.esc_html($r->station).' · '.esc_html($o['items']-array_sum($v)).' remaining · '.($changed?'Needs review':($o['items']-array_sum($v)<=0?'Ready to complete':'Ready')).'</p></div>'.$link($changed?'Review':'Open order',['view'=>'packing','station'=>$r->station,'order'=>$oid]).'</div>';
        }
        if (!$shown) echo '<p>No matching orders.</p>';echo '</section>';
    }
    echo '<p><a href="'.esc_url(pwpro_orders_url()).'">WooCommerce Orders</a></p><details><summary>Packing records and print lists</summary><p>'.$link('Saved packing lists',['view'=>'board']).' '.$link('Packed orders',['view'=>'history']).' '.$link('Standalone read-only snapshot',['view'=>'preview']).'</p></details></div>';
}

function pwpro_orders_url() {
    return class_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
        ? admin_url('admin.php?page=wc-orders') : admin_url('edit.php?post_type=shop_order');
}
function pwpro_claim($id) {
    global $wpdb;
    if (!current_user_can('manage_woocommerce')) return new WP_Error('permission','Access denied.');
    $snapshot=pwpro_snapshot(wc_get_order($id));
    if (!$snapshot) return new WP_Error('eligible','This order has no eligible packing work.');
    $json=wp_json_encode($snapshot);
    if ($json===false) return new WP_Error('encoding','Could not save order.');
    $table=pwpro_table();
    return $wpdb->query($wpdb->prepare("INSERT INTO $table (order_id,batch,station,state,snapshot,created) VALUES (%d,%s,1,'pending',%s,%s) ON DUPLICATE KEY UPDATE order_id=order_id",$id,wp_generate_uuid4(),$json,current_time('mysql',true)));
}
function pwpro_order_columns($columns) {
    if (current_user_can('manage_woocommerce')) $columns['pwpro_packing']='Packing';
    return $columns;
}
add_filter('manage_edit-shop_order_columns','pwpro_order_columns');
add_filter('manage_woocommerce_page_wc-orders_columns','pwpro_order_columns');
function pwpro_order_column($column,$order) {
    if ($column!=='pwpro_packing'||!current_user_can('manage_woocommerce')) return;
    if (!is_object($order)) $order=wc_get_order($order);
    if (!$order) return;
    global $wpdb;
    $id=$order->get_id();$table=pwpro_table();
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE order_id=%d",$id));
    if ($wpdb->last_error) {echo 'Unavailable';return;}
    $snapshot=pwpro_snapshot($order);
    if ($row && $row->state==='packed') {echo 'Packed';return;}
    if ($row) {
        $changed=wp_json_encode($snapshot)!==$row->snapshot;
        $verified=json_decode($row->verified??'[]',true)?:[];
        $label=$changed?'Needs attention':(array_sum($verified)>0?'Packing':'Assigned');
        echo esc_html($label).' · Station '.esc_html($row->station).'<br>';
        $action=$changed?'Review':'Open packing';
    } elseif ($snapshot) {echo 'Not assigned<br>';$action='Pack order';}
    else {echo '&mdash;';return;}
    echo '<a href="'.esc_url(pwpro_url(['view'=>'packing','order'=>$id])).'">'.esc_html($action).'</a>';
}
add_action('manage_shop_order_posts_custom_column','pwpro_order_column',10,2);
add_action('manage_woocommerce_page_wc-orders_custom_column','pwpro_order_column',10,2);

function pwpro_plan($count,$metric) {
    global $wpdb;
    $table=pwpro_table();$orders=[];$page=1;
    do {
        $q=wc_get_orders(['status'=>['wc-processing'],'type'=>'shop_order','limit'=>100,'page'=>$page++,'paginate'=>true,'orderby'=>'ID','order'=>'ASC']);
        foreach ($q->orders as $order) {
            $exists=$wpdb->get_var($wpdb->prepare("SELECT order_id FROM $table WHERE order_id=%d",$order->get_id()));
            if ($wpdb->last_error) return new WP_Error('database','Cannot load assignments.');
            if (!$exists && ($snapshot=pwpro_snapshot($order))) $orders[]=$snapshot;
            if (count($orders)>=200) break;
        }
    } while (count($orders)<200 && $page<=$q->max_num_pages);
    return ['count'=>$count,'metric'=>$metric,'bins'=>packsplit_balance($orders,$count,$metric)];
}
function pwpro_save_plan($plan) {
    global $wpdb;
    $table=pwpro_table();$batch=wp_generate_uuid4();$saved=0;
    if ($wpdb->query('START TRANSACTION')===false) return new WP_Error('database','Cannot start allocation.');
    foreach ($plan['bins'] as $i=>$bin) foreach ($bin['orders'] as $o) {
        $json=wp_json_encode($o);
        if ($json===false || wp_json_encode(pwpro_snapshot(wc_get_order($o['id'])))!==$json) {
            $wpdb->query('ROLLBACK');return new WP_Error('changed','An order changed. Generate a new allocation.');
        }
        $n=$wpdb->query($wpdb->prepare("INSERT INTO $table (order_id,batch,station,state,snapshot,created) VALUES (%d,%s,%d,'pending',%s,%s) ON DUPLICATE KEY UPDATE order_id=order_id",$o['id'],$batch,$i+1,$json,current_time('mysql',true)));
        if ($n!==1) {$wpdb->query('ROLLBACK');return new WP_Error('conflict','Allocation changed or could not be saved. Generate again.');}
        $saved++;
    }
    if ($wpdb->query('COMMIT')===false) {$wpdb->query('ROLLBACK');return new WP_Error('database','Cannot commit allocation.');}
    return $saved;
}
