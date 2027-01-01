<?php
/**
 * Plugin Name: PackWorkload Pro
 * Description: Persistent packing sessions, advanced balancing and workload visualization for PackWorkload.
 * Version: 0.6.0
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
        started tinyint(1) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (order_id),
        KEY batch (batch)
    ) " . $wpdb->get_charset_collate() . ";");
}
register_activation_hook(__FILE__, 'pwpro_install');
add_action('admin_init', static function() {
    if (current_user_can('manage_woocommerce') && get_option('pwpro_schema') !== '4') {
        pwpro_install();
        global $wpdb;
        $columns = $wpdb->get_col('SHOW COLUMNS FROM '.pwpro_table());
        if (in_array('started',$columns,true) && in_array('verified',$columns,true) && in_array('revision',$columns,true)) {
            // Historical pending assignments cannot prove that physical packing never began.
            $n=$wpdb->query("UPDATE ".pwpro_table()." SET started=1,revision=revision+1 WHERE started=0");
            if ($n!==false) update_option('pwpro_schema','4',false);
        }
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
    $plan=pwpro_plan($count,$metric);
    if (is_wp_error($plan)) return $plan;
    return pwpro_save_plan($plan);
}
function pwpro_change($id,$action,$station=0,$revision=-1,$line=-1,$quantity=null) {
    global $wpdb;
    $table = pwpro_table();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE order_id=%d AND state='pending'",$id));
    if (!$row || (int)$row->revision !== $revision) return new WP_Error('stale','Assignment changed. Reload and try again.');
    $snapshot = json_decode($row->snapshot,true);
    $verified = json_decode($row->verified ?? '[]',true) ?: [];
    if ($action==='start') {
        if (wp_json_encode(pwpro_snapshot(wc_get_order($id)))!==$row->snapshot) return new WP_Error('changed','Order changed. Review before packing.');
        return $wpdb->query($wpdb->prepare("UPDATE $table SET started=1,revision=revision+1 WHERE order_id=%d AND state='pending' AND started=0 AND revision=%d",$id,$revision));
    }
    if (in_array($action,['verify','complete'],true)) {
        if (wp_json_encode(pwpro_snapshot(wc_get_order($id))) !== $row->snapshot) return new WP_Error('changed','Order changed. Review before packing.');
        if ($action === 'verify') {
            if (!isset($snapshot['rows'][$line]) || !is_numeric($quantity) || !is_finite((float)$quantity) || (float)$quantity < 0 || (float)$quantity > (float)$snapshot['rows'][$line]['qty']) return new WP_Error('quantity','Invalid confirmed quantity.');
            $verified[$line]=(float)$quantity;
            return $wpdb->query($wpdb->prepare("UPDATE $table SET verified=%s,started=1,revision=revision+1 WHERE order_id=%d AND state='pending' AND revision=%d",wp_json_encode($verified),$id,$revision));
        }
        foreach ($snapshot['rows'] as $i=>$item) if ((float)($verified[$i]??0)!==(float)$item['qty']) return new WP_Error('incomplete','Confirm every item before completing this order.');
        return $wpdb->query($wpdb->prepare("UPDATE $table SET state='packed',revision=revision+1 WHERE order_id=%d AND state='pending' AND revision=%d",$id,$revision));
    }
    if (in_array($action,['move','release'],true) && ((int)$row->started || array_sum($verified)>0)) return new WP_Error('progress','Started assignments cannot be moved or released.');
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
        } elseif ($action==='redistribute_preview') {
            $count=max(1,min(20,(int)get_option('pwpro_station_count',4)));
            $metric=get_option('pwpro_metric','items');
            $redistribution=pwpro_redistribution($count,$metric);
            $result=is_wp_error($redistribution)?$redistribution:0;
            if (!is_wp_error($result)) {
                $redistribution_token=wp_generate_uuid4();
                if (!set_transient('pwpro_redistribute_'.get_current_user_id(),['token'=>$redistribution_token,'plan'=>$redistribution],15*MINUTE_IN_SECONDS)) {
                    $result=new WP_Error('storage','Could not store redistribution preview.');unset($redistribution);
                }
            }
        } elseif ($action==='redistribute_save') {
            $stored=get_transient('pwpro_redistribute_'.get_current_user_id());
            $result=(!is_array($stored)||!hash_equals($stored['token'],$p('plan_token')))?new WP_Error('plan','Redistribution expired. Generate again.'):pwpro_save_redistribution($stored['plan']);
            if (!is_wp_error($result)) delete_transient('pwpro_redistribute_'.get_current_user_id());
        } elseif ($action==='save_plan') {
            $token=$p('plan_token');$plan=get_transient('pwpro_plan_'.get_current_user_id());
            $result=(!is_array($plan)||!hash_equals($plan['token'],$token))?new WP_Error('plan','Allocation expired. Generate again.'):pwpro_save_plan($plan);
            if (!is_wp_error($result)) {delete_transient('pwpro_plan_'.get_current_user_id());update_option('pwpro_station_count',$plan['count'],false);update_option('pwpro_metric',$plan['metric'],false);}
        } elseif ($action==='claim') {
            $result=pwpro_claim($id);
        } elseif ($action==='create') {
            $count=filter_var($p('count'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>20]]);$metric=$p('metric')?:'items';$result=$count===false?new WP_Error('count','Enter 1–20 stations.'):pwpro_create($count,$metric);
            if (!is_wp_error($result)&&$result>0) {update_option('pwpro_station_count',$count,false);update_option('pwpro_metric',$metric,false);}
        } elseif (in_array($action,['pause','resume'],true)) {
            $revision=filter_var($p('revision'),FILTER_VALIDATE_INT);
            $reason=$p('reason');
            if ($revision===false || $revision<0 || ($action==='pause'&&!in_array($reason,['missing','damaged','wrong','barcode'],true))) $result=new WP_Error('issue','Invalid issue request.');
            elseif ($action==='pause') $result=$wpdb->query($wpdb->prepare("UPDATE $table SET state=%s,started=1,revision=revision+1 WHERE order_id=%d AND state='pending' AND revision=%d",'hold_'.$reason,$id,$revision));
            else {
                $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE order_id=%d",$id));
                if (!$row || wp_json_encode(pwpro_snapshot(wc_get_order($id)))!==$row->snapshot) $result=new WP_Error('changed','Order changed. Review before resuming.');
                else $result=$wpdb->query($wpdb->prepare("UPDATE $table SET state='pending',started=1,revision=revision+1 WHERE order_id=%d AND state IN ('hold_missing','hold_damaged','hold_wrong','hold_barcode') AND revision=%d",$id,$revision));
            }
        } elseif (in_array($action,['start','verify','complete','scan'],true)) {
            $line=$p('line')===''?-1:(int)$p('line');$quantity=$p('target_quantity')!==''?$p('target_quantity'):$p('quantity');$revision=$p('revision')===''?-1:(int)$p('revision');
            if ($action==='scan') {
                $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE order_id=%d",$id));
                $snap=$row?json_decode($row->snapshot,true):null;$matches=[];
                foreach (($snap['rows']??[]) as $i=>$item) if ($item['sku']!==''&&$item['sku']===$p('sku')) $matches[]=$i;
                if (count($matches)!==1) $result=new WP_Error('sku','Incorrect or ambiguous SKU.');
                else { $line=$matches[0];$v=json_decode($row->verified??'[]',true)?:[];$quantity=(float)($v[$line]??0)+1;$result=pwpro_change($id,'verify',0,$revision,$line,$quantity); }
            } else $result=pwpro_change($id,$action,0,$revision,$line,$quantity);
            if ($action==='complete'&&$result===1) $id=0;
        } else $result=new WP_Error('action','Invalid action.');
        if ($action==='preview' && !is_wp_error($result)) {
            $preview['token']=wp_generate_uuid4();
            if (!set_transient('pwpro_plan_'.get_current_user_id(),$preview,15*MINUTE_IN_SECONDS)) {
                $preview=new WP_Error('storage','Could not store allocation preview.');
                $result=$preview;
            }
        }
        $message=is_wp_error($result)?$result->get_error_message():($action==='preview'?'Allocation preview — not saved.':($result>0?'Progress saved.':'No change saved. Review current work.'));
    }
    $rows=$wpdb->get_results("SELECT * FROM $table WHERE state IN ('pending','hold_missing','hold_damaged','hold_wrong','hold_barcode') ORDER BY station,created,order_id");
    if ($wpdb->last_error) { echo '<div class="wrap"><p>Unable to load assignments.</p></div>';return; }
    $active=[];$loads=[];$blocked=0;
    foreach ($rows as $r) {
        $o=json_decode($r->snapshot,true);if (!is_array($o)||!isset($o['rows'],$o['items'])) continue;
        $v=json_decode($r->verified??'[]',true)?:[];$done=array_sum($v);
        $changed=$r->state!=='pending'||wp_json_encode(pwpro_snapshot(wc_get_order($r->order_id)))!==$r->snapshot;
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
    echo '<div class="wrap pw-workspace"><style>.pw-workspace{max-width:1400px;color:#202c3c}.pw-workspace *{box-sizing:border-box}.pw-workspace header{background:#17283e;color:white;padding:20px;border-radius:8px 8px 0 0}.pw-workspace header h1{color:white;margin:0}.pw-workspace nav{display:flex;gap:20px;flex-wrap:wrap;padding:8px 0;border-bottom:1px solid #c3c4c7}.pw-workspace nav a{font-weight:600;text-decoration:none}.pw-workspace nav a[aria-current]{border-bottom:3px solid #2455a4}.pw-panel{background:white;border:1px solid #c3c4c7;padding:16px;margin:14px 0}.pw-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:12px}.pw-metrics strong,.pw-remaining{display:block;font-size:30px;line-height:1.2}.pw-line{display:flex;align-items:center;gap:16px;flex-wrap:wrap;padding:16px 0;border-bottom:1px solid #e1e6ec}.pw-grow{flex:1;min-width:150px}.pw-workspace .button,.pw-workspace input{min-height:44px}.pw-workspace .button{display:inline-flex;align-items:center}.pw-workspace input[type=number]{width:90px}.pw-track{display:flex;background:#edf1f5;height:30px;flex:1;min-width:120px}.pw-track span{display:grid;place-items:center;overflow:hidden}.pw-station{border-bottom:1px solid #dcdcde;padding:4px 0 8px}.pw-station .pw-line{padding:8px 0}.pw-station details{margin:8px 0}.pw-product form{max-width:420px}.pw-product .pw-remaining{font-size:36px}.pw-order-block{display:grid;place-items:center;color:white;text-shadow:0 1px 3px #000;text-decoration:none;border-right:2px solid white;overflow:hidden;font-weight:600}.pw-order-block:hover{color:white;outline:2px solid #17283e;z-index:1}.pw-product{gap:20px}.pw-product .pw-grow strong{font-size:18px}.pw-photo{width:88px;flex:none}.pw-photo img{width:88px;height:88px;object-fit:contain}.pw-product form{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.pw-order-block{white-space:nowrap;text-overflow:clip}.pw-workspace progress{width:100%;height:18px;accent-color:#16846c}@media print{#adminmenumain,#wpadminbar,#wpfooter,.pw-workspace>h1,.pw-workspace>p,.pw-workspace>nav,.pw-workspace>details,.pw-no-print{display:none!important}#wpcontent{margin:0;padding:0}.pw-print{border:0}.pw-print tr{break-inside:avoid}}.pw-workspace details{margin:16px 0}.pw-workspace a:focus-visible,.pw-workspace button:focus-visible{outline:3px solid #2455a4;outline-offset:2px}</style><h1>PackWorkload</h1><p>Assign orders and manage packing.</p><nav>';
    foreach (['overview'=>'Allocation','packing'=>'Pack orders'] as $key=>$label) echo '<a '.($view===$key?'aria-current="page"':'').' href="'.esc_url(pwpro_url(['view'=>$key])).'">'.esc_html($label).'</a>';
    echo '</nav>';
    if ($message) echo '<p role="status" class="pw-panel">'.esc_html($message).'</p>';
    if ($view==='overview') {
        $plan=isset($preview)&&!is_wp_error($preview)?$preview:null;
        $count=$plan?$plan['count']:max(1,min(20,(int)get_option('pwpro_station_count',4)));
        $metric=$plan?$plan['metric']:get_option('pwpro_metric','items');
        echo '<section class="pw-panel pw-no-print"><h2>Distribute orders</h2><p>'.esc_html($incoming).($incoming===200?'+':'').' unassigned eligible orders</p>';
        if ($incoming) { $form('preview');echo '<label>Packers <input type="number" name="count" min="1" max="20" required value="'.esc_attr($count).'"></label> <label>Balance by <select name="metric">';
        foreach (['orders'=>'Order count','items'=>'Item quantity','lines'=>'Order lines'] as $key=>$label) echo '<option value="'.esc_attr($key).'"'.selected($metric,$key,false).'>'.esc_html($label).'</option>';
        echo '</select></label> <button class="button button-primary">Generate allocation</button></form>'; } else { echo '<p>All eligible orders are assigned. '.$link('Continue packing',['view'=>'packing'],true).'</p>'; } echo '</section>';
        if ($plan) {
            echo '<section class="pw-panel"><h2>Allocation preview</h2><p>New orders are balanced against existing unfinished work. Existing assignments stay in place.</p>';
            $max=max(1,...array_column($plan['bins'],'load'));
            foreach ($plan['bins'] as $i=>$bin) {
                echo '<section class="pw-plan-sheet"><h3>Packer '.esc_html($i+1).' · '.esc_html(count($bin['orders'])).' new orders · '.esc_html($bin['existing']).' existing + '.esc_html($bin['load']-$bin['existing']).' new = '.esc_html($bin['load']).' '.esc_html($metric).'</h3><div class="pw-track">';
                if ($bin['existing']>0) echo '<span style="background:#64748b;color:white;width:'.esc_attr(100*$bin['existing']/$max).'%">Existing</span>';
                foreach ($bin['orders'] as $o) { $weight=$metric==='orders'?1:$o[$metric];echo '<a style="background:#2271b1;color:white;text-align:center;overflow:hidden;width:'.esc_attr(100*$weight/$max).'%" href="#pw-preview-'.esc_attr($o['id']).'">#'.esc_html($o['number']).'</a>'; }
                if (!$bin['orders']) { echo '</div><p>No new orders assigned.</p></section>';continue; }
                echo '</div><details><summary>Packing list</summary><table class="widefat striped"><thead><tr><th>Order</th><th>Product</th><th>SKU</th><th>Qty</th></tr></thead><tbody>';
                foreach ($bin['orders'] as $o) foreach ($o['rows'] as $j=>$item) echo '<tr'.($j===0?' id="pw-preview-'.esc_attr($o['id']).'"':'').'><td>#'.esc_html($o['number']).'</td><td>'.esc_html($item['name'].' '.$item['variation']).'</td><td>'.esc_html($item['sku']).'</td><td>'.esc_html($item['qty']).'</td></tr>';
                echo '</tbody></table></details></section>';
            }
            if (array_sum(array_map(static function($b){return count($b['orders']);},$plan['bins']))) { $form('save_plan');echo '<input type="hidden" name="plan_token" value="'.esc_attr($plan['token']).'"><button class="button button-primary">Save allocation &amp; start packing</button></form>'; }
            echo '</section>';
        }
        echo '<section class="pw-panel pw-no-print"><h2>Redistribute existing work</h2><p>Only pending orders without verified quantities can move. Paused orders stay in place.</p>';
        $form('redistribute_preview');echo '<button class="button">Preview redistribution</button></form>';
        if (isset($redistribution)&&!is_wp_error($redistribution)) {
            foreach ($redistribution['before'] as $i=>$load) echo '<p>Station '.esc_html($i+1).': '.esc_html($load).' → '.esc_html($redistribution['after'][$i]).' '.esc_html($redistribution['metric']).'</p>';
            foreach ($redistribution['moves'] as $m) echo '<p>Order #'.esc_html($m['id']).': station '.esc_html($m['from']+1).' → '.esc_html($m['to']+1).'</p>';
            if ($redistribution['moves']) {$form('redistribute_save');echo '<input type="hidden" name="plan_token" value="'.esc_attr($redistribution_token).'"><button class="button button-primary">Confirm redistribution</button></form>';}
            else echo '<p>No improving safe moves found.</p>';
        }
        echo '</section>';
        echo '<div class="pw-metrics">';
        foreach (['Outstanding orders'=>count($active),'Unassigned'=>$incoming,'Needs attention'=>$blocked,'Packed (all time)'=>$packed] as $label=>$n) echo '<div class="pw-panel"><strong>'.esc_html($n).'</strong>'.esc_html($label).'</div>';
        echo '</div>';
        if ($blocked) echo '<div class="notice notice-warning inline"><p>'.$link('Review affected orders',['view'=>'exceptions']).'</p></div>';
        for ($i=1;$i<=$count;$i++) if (!isset($loads[$i])) $loads[$i]=[0,0,0,0];
        ksort($loads);
        echo '<section class="pw-panel"><h2>Station workload</h2><p>Each block is an order. Blue: remaining · Grey: verified · Amber: needs review.</p>';
        $max=1;foreach ($loads as $l) $max=max($max,$l[0]+$l[1]+$l[2]);
        foreach ($loads as $s=>$l) {
            echo '<section class="pw-station"><div class="pw-line"><strong>Station '.esc_html($s).'</strong><span class="pw-grow">'.esc_html($l[3]).' orders · '.esc_html($l[1]).' ready · '.esc_html($l[2]).' blocked units</span>';
            if ($l[3]) echo $link('Pack orders',['view'=>'packing','station'=>$s]).' '.$link('Print list',['view'=>'print','station'=>$s]);
            echo '</div>';
            if (!$l[3]) {echo '<p>No outstanding orders</p></section>';continue;}
            echo '<div class="pw-track" style="height:48px">';
            foreach ($active as $oid=>[$r,$o,$v,$changed]) {
                if ((int)$r->station!==$s) continue;
                $done=array_sum($v);$total=$o['items'];$pct=100*$done/max(1,$total);
                echo '<a class="pw-order-block" style="width:'.esc_attr(100*$total/$max).'%;background:'.($changed?'#ad661c':'linear-gradient(to right,#cbd5e1 '.$pct.'%,#2271b1 '.$pct.'%)').'" href="'.esc_url(pwpro_url(['view'=>'packing','order'=>$oid])).'" aria-label="'.esc_attr('Order #'.$o['number'].' — '.($total-$done).' remaining').'" title="'.esc_attr('Order #'.$o['number'].' — '.($total-$done).' remaining; '.implode(', ',array_map(static function($item){return $item['name'].' × '.$item['qty'];},$o['rows']))).'">'.($total/$max>=0.055?'#'.esc_html($o['number']):'').'</a>';
            }
            echo '</div><details><summary>Order details</summary><table class="widefat striped"><thead><tr><th>Order</th><th>Products</th><th>Remaining</th></tr></thead><tbody>';
            foreach ($active as $oid=>[$r,$o,$v,$changed]) {
                if ((int)$r->station!==$s) continue;
                echo '<tr><td>'.$link('#'.$o['number'],['view'=>'packing','order'=>$oid]).'</td><td>'.esc_html(implode(', ',array_column($o['rows'],'name'))).'</td><td>'.esc_html(max(0,$o['items']-array_sum($v))).($changed?' — blocked':'').'</td></tr>';
            }
            echo '</tbody></table></details></section>';
        }
        echo '</section>';
    } elseif ($view==='print') {
        echo '<section class="pw-panel pw-print"><h2>Station '.esc_html($station).' — packing list</h2><p>Outstanding assignments only. Check changed orders before packing.</p><button class="button pw-no-print" onclick="window.print()">Print list</button>';
        foreach ($active as $oid=>[$r,$o,$v,$changed]) {
            if ((int)$r->station!==$station) continue;
            echo '<h3>Order #'.esc_html($o['number']).($changed?' — BLOCKED':'').'</h3>';
            if ($changed) continue;
            echo '<table class="widefat striped"><thead><tr><th>Product</th><th>SKU</th><th>Remaining</th><th>Check</th></tr></thead><tbody>';
            foreach ($o['rows'] as $i=>$item) echo '<tr><td>'.esc_html($item['name'].' '.$item['variation']).'</td><td>'.esc_html($item['sku']).'</td><td>'.esc_html(max(0,$item['qty']-($v[$i]??0))).'</td><td>□</td></tr>';
            echo '</tbody></table>';
        }
        echo '</section>';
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
        echo '<section class="pw-panel" id="pw-workstation"><p>Station '.esc_html($station).' · '.$link('Change order',['view'=>'packing','station'=>$station]).'</p><h2>Order #'.esc_html($o['number']).'</h2><strong class="pw-remaining">'.esc_html(max(0,$o['items']-array_sum($v))).' remaining units</strong><progress max="'.esc_attr($o['items']).'" value="'.esc_attr(array_sum($v)).'"></progress>';
        if ($r->state!=='pending') {
            $reasons=['hold_missing'=>'Missing stock','hold_damaged'=>'Damaged product','hold_wrong'=>'Incorrect product','hold_barcode'=>'Barcode problem'];
            echo '<h3>Packing paused — '.esc_html($reasons[$r->state]??'Needs review').'</h3><p>Verified quantities are retained. Resolve the issue before resuming.</p>';
            $form('resume',$r);echo '<button class="button button-primary">Issue resolved — resume packing</button></form>';
        } elseif ($changed) echo '<p>Order changed. Packing is blocked until reviewed.</p>';
        elseif (!(int)$r->started) {
            $form('start',$r);echo '<p>Start packing before physically handling this order. This protects it from reassignment.</p><button class="button button-primary">Start packing</button></form>';
        } else {
            if (array_sum($v)<$o['items']) { $form('scan',$r);echo '<label>Product SKU <input name="sku" required autocomplete="off" autofocus></label> <button class="button">Verify one unit</button></form><h3>Remaining products</h3>'; }
            foreach ([false,true] as $finished) {
                if ($finished) echo '<details><summary>Verified products and corrections</summary>';
                foreach ($o['rows'] as $i=>$item) {
                    $q=(float)($v[$i]??0);$qty=(float)$item['qty'];if ($finished?$q<$qty:$q>=$qty) continue;
                    $product=$item['sku']!==''?wc_get_product(wc_get_product_id_by_sku($item['sku'])):false;
                    echo '<div class="pw-line pw-product"><div class="pw-photo">'.($product?$product->get_image('thumbnail'):wc_placeholder_img('thumbnail')).'</div><div class="pw-grow"><strong>'.esc_html($item['name']).'</strong><p>'.esc_html($item['variation'].' · '.$item['sku']).'</p><p>'.esc_html($q).' of '.esc_html($qty).' verified</p></div><div><strong class="pw-remaining">'.esc_html($qty-$q).'</strong>Remaining</div>';
                    $form('verify',$r);echo '<input type="hidden" name="line" value="'.esc_attr($i).'">';
                    if (!$finished) {
                        if ($qty-$q>1) echo '<button class="button" name="target_quantity" value="'.esc_attr($q+1).'">+1</button> ';
                        echo '<button class="button button-primary" name="target_quantity" value="'.esc_attr($qty).'">'.($qty-$q===1.0?'Confirm item':'Confirm remaining').'</button>';
                    }
                    if ($q>0) {
                        echo '<details><summary>Correct quantity</summary><label>Verified total <input type="number" name="quantity" min="0" max="'.esc_attr($qty).'" step="any" value="'.esc_attr($q).'"></label> <button class="button">Save correction</button> <button class="button" name="target_quantity" value="'.esc_attr(max(0,$q-1)).'">Undo 1</button></details>';
                    }
                    echo '</form></div>';
                }
                if ($finished) echo '</details>';
            }
            echo '<details><summary>Report packing issue</summary>';
            $form('pause',$r);echo '<label>Reason <select name="reason" required><option value="missing">Missing stock</option><option value="damaged">Damaged product</option><option value="wrong">Incorrect product</option><option value="barcode">Barcode problem</option></select></label> <button class="button">Pause order</button></form></details>';
            $all=true;foreach ($o['rows'] as $i=>$item) if ((float)($v[$i]??0)!==(float)$item['qty']) $all=false;
            if ($all) {echo '<h3>All items verified — ready to complete</h3>'; $form('complete',$r);echo '<button class="button button-primary">Complete order</button></form>';}
        }
        echo '<p id="pw-feedback" role="status" aria-live="polite"></p></section>';
        echo '<script>
        (()=>{let busy=false;
        document.addEventListener("submit",async e=>{
            const form=e.target;
            if(!form.closest("#pw-workstation"))return;
            if(busy){e.preventDefault();return;}
            const data=new FormData(form);
            if(!["scan","verify"].includes(data.get("workspace_action")))return;
            e.preventDefault();if(busy)return;
            if(e.submitter && e.submitter.name)data.set(e.submitter.name,e.submitter.value);
            busy=true;
            const panel=document.getElementById("pw-workstation");
            panel.setAttribute("aria-busy","true");
            panel.querySelectorAll("button").forEach(b=>b.disabled=true);
            try{
                const response=await fetch(location.href,{method:"POST",body:data,credentials:"same-origin"});
                if(!response.ok)throw Error("request");
                const doc=new DOMParser().parseFromString(await response.text(),"text/html");
                const next=doc.getElementById("pw-workstation");
                if(!next)throw Error("response");
                const message=doc.querySelector(".pw-workspace > [role=status]");
                panel.replaceWith(next);
                next.querySelector("#pw-feedback").textContent=message?message.textContent:"Review current progress.";
                next.querySelector("input[name=sku]")?.focus();
            }catch(err){
                panel.querySelector("#pw-feedback").textContent="Update uncertain. Refresh to check saved progress before retrying.";
                panel.querySelectorAll("input").forEach(b=>b.disabled=true);
            }finally{busy=false;panel.removeAttribute("aria-busy");}
        });
        })();
        </script>';
    } elseif ($view==='history') {
        echo '<section class="pw-panel"><h2>Completed assignments</h2><p>Most recent 100 by assignment creation time, not completion time.</p>';
        foreach ($wpdb->get_results("SELECT * FROM $table WHERE state='packed' ORDER BY created DESC,order_id DESC LIMIT 100") as $r) {$o=json_decode($r->snapshot,true);echo '<div class="pw-line">Order #'.esc_html($o['number']??$r->order_id).' · Station '.esc_html($r->station).' · Packed</div>';}echo '</section>';
    } else {
        echo '<section class="pw-panel"><h2>'.esc_html($view==='exceptions'?'Changed orders':($view==='packing'?'Identify the physical order':'Assigned orders')).'</h2>';
        if ($view==='packing') {echo '<p>Select the order matching your physical packing slip.</p>'.$link('All stations',['view'=>'packing']).' ';foreach ($loads as $s=>$l) echo $link('Station '.$s,['view'=>'packing','station'=>$s],$station===$s).' ';echo '<p><label>Find order <input id="pw-order-search" type="search" placeholder="Order number or product"></label></p>';}
        echo '<table class="widefat striped" id="pw-queue"><thead><tr><th>Order</th><th>Station</th><th>Products</th><th>Remaining</th><th>Status</th><th>Action</th></tr></thead><tbody>';
        $shown=0;
        foreach ($active as $oid=>[$r,$o,$v,$changed]) {
            if ($view==='exceptions'&&!$changed||$view==='packing'&&($changed||($station&&$station!=(int)$r->station))) continue;
            $shown++;$remaining=max(0,$o['items']-array_sum($v));$products=implode(', ',array_column($o['rows'],'name'));
            echo '<tr><td><strong>#'.esc_html($o['number']).'</strong></td><td>'.esc_html($r->station).'</td><td>'.esc_html($products).'</td><td>'.esc_html($remaining).' / '.esc_html($o['items']).'</td><td>'.esc_html($changed?'Needs review':($remaining<=0?'Ready to complete':'Ready')).'</td><td>'.$link($changed?'Review':($remaining<=0?'Complete':'Pack'),['view'=>'packing','station'=>$r->station,'order'=>$oid]).'</td></tr>';
        }
        echo '</tbody></table>';if (!$shown) echo '<p>No matching orders.</p>';echo '<script>document.getElementById("pw-order-search")?.addEventListener("input",function(){const q=this.value.toLowerCase().replace(/^#/,"");document.querySelectorAll("#pw-queue tbody tr").forEach(r=>r.hidden=!r.textContent.toLowerCase().includes(q));});</script></section>';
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
    return $wpdb->query($wpdb->prepare("INSERT INTO $table (order_id,batch,station,state,snapshot,created,started) VALUES (%d,%s,1,'pending',%s,%s,1) ON DUPLICATE KEY UPDATE order_id=order_id",$id,wp_generate_uuid4(),$json,current_time('mysql',true)));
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

function pwpro_remaining_weight($snapshot,$verified,$metric) {
    if ($metric==='orders') return 1;
    $load=0;
    foreach ($snapshot['rows'] as $i=>$item) {
        $remaining=max(0,(float)$item['qty']-max(0,(float)($verified[$i]??0)));
        $load += $metric==='lines' ? (int)($remaining>0) : $remaining;
    }
    return $load;
}
function pwpro_workload($count,$metric,$lock=false) {
    global $wpdb;
    $table=pwpro_table();
    $rows=$wpdb->get_results("SELECT order_id,station,state,snapshot,verified,revision,started FROM $table ORDER BY order_id".($lock?' FOR UPDATE':''));
    if ($wpdb->last_error || !is_array($rows)) return new WP_Error('database','Cannot read station workloads.');
    $loads=array_fill(0,$count,0);
    foreach ($rows as $row) {
        if ($row->state==='packed') continue;
        $i=(int)$row->station-1;
        if ($i<0 || $i>=$count) return new WP_Error('stations','An outstanding assignment uses a station outside the selected range.');
        $snapshot=json_decode($row->snapshot,true);
        $verified=json_decode($row->verified??'[]',true);
        if (!isset($snapshot['rows']) || !is_array($verified)) return new WP_Error('snapshot','Invalid saved packing data.');
        $loads[$i]+=pwpro_remaining_weight($snapshot,$verified,$metric);
    }
    return ['loads'=>$loads,'signature'=>hash('sha256',serialize($rows))];
}
function pwpro_balance_workload($orders,$loads,$metric) {
    $weight=static function($o) use ($metric) {return $metric==='orders'?1:$o[$metric];};
    usort($orders,static function($a,$b) use ($weight) {return ($weight($b)<=>$weight($a))?:($a['id']<=>$b['id']);});
    $bins=[];
    foreach ($loads as $load) $bins[]=['existing'=>$load,'load'=>$load,'orders'=>[]];
    foreach ($orders as $o) {
        $best=0;
        foreach ($bins as $i=>$bin) if ($bin['load']<$bins[$best]['load']) $best=$i;
        $bins[$best]['orders'][]=$o;
        $bins[$best]['load']+=$weight($o);
    }
    return $bins;
}
function pwpro_redistribute_loads($loads,$candidates) {
    $moves=[];
    while (true) {
        $best=null;$gain=0;$spread=max($loads)-min($loads);
        foreach ($candidates as $c) {
            if (isset($moves[$c['id']])) continue;
            $from=$c['from'];$w=$c['weight'];
            foreach ($loads as $to=>$load) {
                if ($to===$from) continue;
                $g=2*$w*($loads[$from]-$load-$w);
                if ($g<=$gain) continue;
                $next=$loads;$next[$from]-=$w;$next[$to]+=$w;
                if (max($next)-min($next)>$spread) continue;
                $gain=$g;$best=$c+['to'=>$to];
            }
        }
        if (!$best) break;
        $loads[$best['from']]-=$best['weight'];$loads[$best['to']]+=$best['weight'];
        $moves[$best['id']]=$best;
    }
    return ['after'=>$loads,'moves'=>array_values($moves)];
}
function pwpro_redistribution($count,$metric,$lock=false) {
    global $wpdb;
    if ($count<1 || $count>20 || !in_array($metric,['orders','items','lines'],true)) return new WP_Error('settings','Invalid redistribution settings.');
    $base=pwpro_workload($count,$metric,$lock);
    if (is_wp_error($base)) return $base;
    $table=pwpro_table();
    $rows=$wpdb->get_results("SELECT * FROM $table WHERE state='pending' AND started=0 ORDER BY order_id".($lock?' FOR UPDATE':''));
    if ($wpdb->last_error) return new WP_Error('database','Cannot read pending orders.');
    $candidates=[];
    foreach ($rows as $r) {
        $v=json_decode($r->verified??'[]',true);
        if (!is_array($v) || array_sum(array_map('abs',$v))>0) continue;
        if (wp_json_encode(pwpro_snapshot(wc_get_order($r->order_id)))!==$r->snapshot) continue;
        $w=pwpro_remaining_weight(json_decode($r->snapshot,true),$v,$metric);
        if ($w>0) $candidates[]=['id'=>(int)$r->order_id,'from'=>(int)$r->station-1,'weight'=>$w,'revision'=>(int)$r->revision];
    }
    return ['count'=>$count,'metric'=>$metric,'signature'=>$base['signature'],'before'=>$base['loads']]+pwpro_redistribute_loads($base['loads'],$candidates);
}
function pwpro_save_redistribution($plan) {
    global $wpdb;
    $table=pwpro_table();
    if ($wpdb->query('START TRANSACTION')===false) return new WP_Error('database','Cannot start redistribution.');
    $fresh=pwpro_redistribution($plan['count'],$plan['metric'],true);
    if (is_wp_error($fresh) || $fresh!==$plan) {
        $wpdb->query('ROLLBACK');return new WP_Error('stale','Redistribution changed. Generate a new preview.');
    }
    foreach ($plan['moves'] as $m) {
        $n=$wpdb->query($wpdb->prepare("UPDATE $table SET station=%d,revision=revision+1 WHERE order_id=%d AND station=%d AND revision=%d AND state='pending' AND started=0",$m['to']+1,$m['id'],$m['from']+1,$m['revision']));
        if ($n!==1) {$wpdb->query('ROLLBACK');return new WP_Error('conflict','Redistribution could not be saved.');}
    }
    if ($wpdb->query('COMMIT')===false) {$wpdb->query('ROLLBACK');return new WP_Error('database','Cannot commit redistribution.');}
    return count($plan['moves']);
}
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
    if (!$orders) return new WP_Error('empty','No unassigned orders. Continue packing existing assignments.');
    $workload=pwpro_workload($count,$metric);
    if (is_wp_error($workload)) return $workload;
    return ['count'=>$count,'metric'=>$metric,'signature'=>$workload['signature'],'bins'=>pwpro_balance_workload($orders,$workload['loads'],$metric)];
}
function pwpro_save_plan($plan) {
    global $wpdb;
    $table=pwpro_table();$batch=wp_generate_uuid4();$saved=0;
    if ($wpdb->query('START TRANSACTION')===false) return new WP_Error('database','Cannot start allocation.');
    $workload=pwpro_workload($plan['count'],$plan['metric'],true);
    if (is_wp_error($workload) || !isset($plan['signature']) || $workload['signature']!==$plan['signature']) {
        $wpdb->query('ROLLBACK');return new WP_Error('stale','Station workload changed. Generate a new allocation.');
    }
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
