<?php
/**
 * Plugin Name: PackWorkload Pro
 * Description: Advanced balancing and workload visualization for PackWorkload.
 * Version: 0.1.0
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
