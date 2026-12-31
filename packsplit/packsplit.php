<?php
/**
 * Plugin Name: PackSplit for WooCommerce
 * Description: Generate balanced, printable packing assignments without modifying orders.
 * Version: 0.1.0
 * Requires PHP: 7.4
 * Author: Ibrahim Raja
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: packsplit
 */
if (!defined('ABSPATH')) exit;

add_action('before_woocommerce_init', static function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

function packsplit_balance(array $orders, int $count, string $metric): array {
    if ($count < 1 || $count > 20 || !in_array($metric, ['orders', 'items', 'lines'], true)) {
        throw new InvalidArgumentException('Invalid settings');
    }
    $weight = static function($o) use ($metric) {
        return $metric === 'orders' ? 1 : $o[$metric];
    };
    usort($orders, static function($a, $b) use ($weight) {
        return ($weight($b) <=> $weight($a)) ?: ($a['id'] <=> $b['id']);
    });
    $bins = array_fill(0, $count, ['load' => 0, 'orders' => []]);
    foreach ($orders as $o) {
        $best = 0;
        for ($i = 1; $i < $count; $i++) {
            if ($bins[$i]['load'] < $bins[$best]['load']) {
                $best = $i;
            }
        }
        $bins[$best]['orders'][] = $o;
        $bins[$best]['load'] += $weight($o);
    }
    return $bins;
}

add_action('admin_menu', static function() {
    add_submenu_page('woocommerce', 'PackSplit', 'PackSplit', 'manage_woocommerce', 'packsplit', 'packsplit_page');
});

add_action('admin_notices', static function() {
    if (!function_exists('wc_get_orders') && current_user_can('activate_plugins')) {
        echo '<div class="notice notice-warning"><p>PackSplit requires WooCommerce.</p></div>';
    }
});

function packsplit_render_styles(): void {
    ?>
<style id="packsplit-ui-styles">
/* Scoped strictly under .packsplit-app to prevent WordPress / plugin bleed */
.packsplit-app {
    --ps-bg: #f6f6f3;
    --ps-surface: #ffffff;
    --ps-ink: #141413;
    --ps-ink-muted: #5a5a55;
    --ps-line: #d6d6d0;
    --ps-line-strong: #141413;
    --ps-accent: #1d4ed8;
    --ps-accent-hover: #1e40af;
    --ps-warn: #b45309;
    --ps-warn-bg: #fef3c7;
    --ps-danger: #b91c1c;
    --ps-danger-bg: #fee2e2;
    --ps-mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
    --ps-sans: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;

    max-width: 1180px;
    margin: 20px 20px 48px 0;
    font-family: var(--ps-sans);
    color: var(--ps-ink);
    -webkit-font-smoothing: antialiased;
}
.packsplit-app *,
.packsplit-app *::before,
.packsplit-app *::after {
    box-sizing: border-box;
}

/* Header */
.packsplit-app .ps-header {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px 24px;
    padding-bottom: 14px;
    border-bottom: 2px solid var(--ps-line-strong);
    margin-bottom: 16px;
}
.packsplit-app .ps-title-row {
    display: flex;
    align-items: baseline;
    gap: 12px;
}
.packsplit-app .ps-header h1 {
    margin: 0;
    padding: 0;
    font-size: 24px;
    font-weight: 700;
    letter-spacing: -0.025em;
    line-height: 1.1;
    color: var(--ps-ink);
}
.packsplit-app .ps-badge {
    display: inline-block;
    font-family: var(--ps-mono);
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--ps-ink-muted);
    border: 1px solid var(--ps-line);
    padding: 2px 6px;
    background: var(--ps-surface);
}
.packsplit-app .ps-lead {
    margin: 6px 0 0;
    font-size: 13px;
    line-height: 1.45;
    color: var(--ps-ink-muted);
    max-width: 72ch;
}

/* Command Bar / Form */
.packsplit-app .packsplit-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: stretch;
    gap: 0;
    background: var(--ps-surface);
    border: 1px solid var(--ps-line-strong);
    margin: 0 0 20px;
}
.packsplit-app .ps-field {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    border-right: 1px solid var(--ps-line);
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--ps-ink-muted);
}
.packsplit-app .ps-field input,
.packsplit-app .ps-field select {
    margin: 0;
    padding: 5px 8px;
    height: 32px;
    font-family: var(--ps-mono);
    font-size: 13px;
    font-weight: 600;
    color: var(--ps-ink);
    background: var(--ps-bg);
    border: 1px solid var(--ps-line);
    border-radius: 2px;
    box-shadow: none;
    min-height: 32px;
}
.packsplit-app .ps-field input[type="number"] {
    width: 68px;
    text-align: center;
    font-variant-numeric: tabular-nums;
}
.packsplit-app .ps-field select {
    font-family: var(--ps-sans);
    padding-right: 26px;
}
.packsplit-app .ps-field input:focus,
.packsplit-app .ps-field select:focus {
    outline: 2px solid var(--ps-accent);
    outline-offset: -1px;
    border-color: var(--ps-accent);
}
.packsplit-app .ps-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    margin-left: auto;
}
.packsplit-app .ps-btn-primary,
.packsplit-app .ps-btn-secondary {
    height: 34px;
    padding: 0 16px;
    font-family: var(--ps-sans);
    font-size: 13px;
    font-weight: 600;
    line-height: 1;
    border-radius: 2px;
    cursor: pointer;
    box-shadow: none;
    transition: background-color 120ms ease, border-color 120ms ease;
}
.packsplit-app .ps-btn-primary {
    background: var(--ps-accent);
    border: 1px solid var(--ps-accent);
    color: #ffffff;
}
.packsplit-app .ps-btn-primary:hover,
.packsplit-app .ps-btn-primary:focus {
    background: var(--ps-accent-hover);
    border-color: var(--ps-accent-hover);
    color: #ffffff;
}
.packsplit-app .ps-btn-primary:focus-visible,
.packsplit-app .ps-btn-secondary:focus-visible,
.packsplit-app .ps-jump-link:focus-visible {
    outline: 2px solid var(--ps-ink);
    outline-offset: 2px;
}
.packsplit-app .ps-btn-secondary {
    background: var(--ps-surface);
    border: 1px solid var(--ps-line-strong);
    color: var(--ps-ink);
}
.packsplit-app .ps-btn-secondary:hover {
    background: var(--ps-bg);
}

/* Status / Empty / Error Panels */
.packsplit-app .ps-state {
    background: var(--ps-surface);
    border: 1px solid var(--ps-line);
    border-left: 3px solid var(--ps-line-strong);
    padding: 20px 22px;
    margin-bottom: 20px;
}
.packsplit-app .ps-state--error {
    border-color: #f5c2c7;
    border-left-color: var(--ps-danger);
    background: #fff5f5;
}
.packsplit-app .ps-state--warn {
    border-left-color: var(--ps-warn);
}
.packsplit-app .ps-state-title {
    margin: 0 0 6px;
    font-size: 14px;
    font-weight: 700;
    color: var(--ps-ink);
}
.packsplit-app .ps-state--error .ps-state-title {
    color: var(--ps-danger);
}
.packsplit-app .ps-state p {
    margin: 0;
    font-size: 13px;
    color: var(--ps-ink-muted);
    max-width: 68ch;
}
.packsplit-app .ps-workflow-steps {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-top: 16px;
    padding-top: 14px;
    border-top: 1px solid var(--ps-line);
}
.packsplit-app .ps-step-num {
    font-family: var(--ps-mono);
    font-size: 11px;
    font-weight: 700;
    color: var(--ps-accent);
    display: block;
    margin-bottom: 2px;
}
.packsplit-app .ps-step-label {
    font-size: 12px;
    font-weight: 600;
    color: var(--ps-ink);
}

/* Telemetry Overview */
.packsplit-app .ps-summary-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 10px 20px;
    padding: 12px 16px;
    background: var(--ps-surface);
    border: 1px solid var(--ps-line);
    margin-bottom: 12px;
}
.packsplit-app .ps-summary-text {
    margin: 0;
    font-family: var(--ps-mono);
    font-size: 12px;
    color: var(--ps-ink);
    font-variant-numeric: tabular-nums;
}
.packsplit-app .ps-summary-flags {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    font-family: var(--ps-mono);
    font-size: 11px;
}
.packsplit-app .ps-flag {
    padding: 2px 6px;
    border: 1px solid var(--ps-line);
    color: var(--ps-ink-muted);
    background: var(--ps-bg);
}
.packsplit-app .ps-flag--warn {
    border-color: #f59e0b;
    color: var(--ps-warn);
    background: var(--ps-warn-bg);
}

/* Workload Distribution Matrix */
.packsplit-app .ps-overview {
    background: var(--ps-surface);
    border: 1px solid var(--ps-line);
    padding: 16px;
    margin-bottom: 24px;
}
.packsplit-app .ps-overview-head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 12px;
}
.packsplit-app .ps-overview-title {
    margin: 0;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--ps-ink-muted);
}
.packsplit-app .ps-spread {
    font-family: var(--ps-mono);
    font-size: 11px;
    color: var(--ps-ink-muted);
    font-variant-numeric: tabular-nums;
}
.packsplit-app .ps-spread--uneven {
    color: var(--ps-warn);
    font-weight: 600;
}
.packsplit-app .ps-load-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
    gap: 8px 16px;
}
.packsplit-app .ps-jump-link {
    display: block;
    text-decoration: none;
    color: inherit;
    padding: 6px 8px;
    border: 1px solid transparent;
    border-bottom: 1px solid var(--ps-line);
}
.packsplit-app .ps-jump-link:hover {
    background: var(--ps-bg);
    border-color: var(--ps-line);
}
.packsplit-app .ps-load-row {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    font-size: 12px;
    margin-bottom: 4px;
}
.packsplit-app .ps-load-name {
    font-weight: 700;
    color: var(--ps-ink);
}
.packsplit-app .ps-load-val {
    font-family: var(--ps-mono);
    font-size: 11px;
    color: var(--ps-ink-muted);
    font-variant-numeric: tabular-nums;
}
.packsplit-app .ps-bar-track {
    width: 100%;
    height: 6px;
    background: var(--ps-bg);
    overflow: hidden;
}
.packsplit-app .ps-bar-fill {
    height: 100%;
    background: var(--ps-accent);
}
.packsplit-app .ps-bar-fill--high {
    background: var(--ps-warn);
}

/* Packer Assignment Sheets */
.packsplit-app .packsplit-sheet {
    background: var(--ps-surface);
    border: 1px solid var(--ps-line);
    border-top: 3px solid var(--ps-line-strong);
    padding: 20px 24px 24px;
    margin-bottom: 24px;
}
.packsplit-app .ps-sheet-head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--ps-line);
    margin-bottom: 16px;
}
.packsplit-app .packsplit-sheet h2 {
    margin: 0;
    padding: 0;
    font-size: 18px;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--ps-ink);
    font-variant-numeric: tabular-nums;
}
.packsplit-app .ps-sheet-meta {
    font-family: var(--ps-mono);
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--ps-ink-muted);
}

/* Individual Orders */
.packsplit-app .packsplit-order {
    margin-bottom: 20px;
}
.packsplit-app .packsplit-order:last-child {
    margin-bottom: 0;
}
.packsplit-app .ps-order-head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px;
    padding: 8px 0 6px;
    border-bottom: 1px solid var(--ps-line-strong);
}
.packsplit-app .packsplit-order h3 {
    margin: 0;
    padding: 0;
    font-family: var(--ps-mono);
    font-size: 14px;
    font-weight: 700;
    color: var(--ps-ink);
    font-variant-numeric: tabular-nums;
}
.packsplit-app .ps-order-meta {
    font-family: var(--ps-mono);
    font-size: 11px;
    color: var(--ps-ink-muted);
    font-variant-numeric: tabular-nums;
}
.packsplit-app .ps-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    margin: 0;
    border: 0;
    background: transparent;
}
.packsplit-app .ps-table th {
    padding: 6px 8px;
    font-family: var(--ps-sans);
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--ps-ink-muted);
    text-align: left;
    border-bottom: 1px solid var(--ps-line);
    background: transparent;
}
.packsplit-app .ps-table td {
    padding: 8px;
    font-size: 13px;
    line-height: 1.4;
    color: var(--ps-ink);
    vertical-align: middle;
    border-bottom: 1px solid #ecece7;
    word-wrap: break-word;
    overflow-wrap: anywhere;
}
.packsplit-app .ps-table tbody tr:last-child td {
    border-bottom: 1px solid var(--ps-line);
}
.packsplit-app .ps-table th:nth-child(1),
.packsplit-app .ps-table td:nth-child(1) {
    width: 52%;
    padding-left: 0;
}
.packsplit-app .ps-table th:nth-child(2),
.packsplit-app .ps-table td:nth-child(2) {
    width: 24%;
    font-family: var(--ps-mono);
    font-size: 12px;
    color: var(--ps-ink-muted);
}
.packsplit-app .ps-table th:nth-child(3),
.packsplit-app .ps-table td:nth-child(3) {
    width: 12%;
    text-align: right;
    font-family: var(--ps-mono);
    font-size: 14px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.packsplit-app .ps-table th:nth-child(4),
.packsplit-app .ps-table td:nth-child(4) {
    width: 12%;
    text-align: center;
    padding-right: 0;
    font-size: 18px;
    line-height: 1;
}
.packsplit-app .ps-table tr.ps-row-missing-sku td:nth-child(2) {
    color: var(--ps-warn);
    font-weight: 600;
}
.packsplit-app .ps-empty-bin {
    margin: 0;
    padding: 12px 0;
    font-size: 13px;
    color: var(--ps-ink-muted);
    font-style: italic;
}

/* Responsive */
@media (max-width: 782px) {
    .packsplit-app {
        margin: 12px 12px 32px 0;
    }
    .packsplit-app .ps-field {
        flex: 1 1 48%;
        border-bottom: 1px solid var(--ps-line);
    }
    .packsplit-app .ps-actions {
        width: 100%;
        justify-content: flex-start;
        margin-left: 0;
    }
    .packsplit-app .ps-workflow-steps {
        grid-template-columns: 1fr;
        gap: 10px;
    }
    .packsplit-app .packsplit-sheet {
        padding: 14px;
    }
    .packsplit-app .ps-table th:nth-child(1),
    .packsplit-app .ps-table td:nth-child(1) { width: 46%; }
    .packsplit-app .ps-table th:nth-child(2),
    .packsplit-app .ps-table td:nth-child(2) { width: 26%; }
    .packsplit-app .ps-table th:nth-child(3),
    .packsplit-app .ps-table td:nth-child(3) { width: 14%; }
    .packsplit-app .ps-table th:nth-child(4),
    .packsplit-app .ps-table td:nth-child(4) { width: 14%; }
}

/* Print Experience — Industrial B&W Work Order (A4 & US Letter) */
@page {
    margin: 12mm 12mm 14mm;
}
@media print {
    #adminmenumain,
    #wpadminbar,
    #wpfooter,
    .packsplit-app .packsplit-controls,
    #wpbody-content > .notice,
    .packsplit-app .ps-header,
    .packsplit-app .ps-overview,
    .packsplit-app .ps-summary-bar,
    .packsplit-app .ps-state {
        display: none !important;
    }
    #wpcontent,
    #wpbody-content {
        margin: 0 !important;
        padding: 0 !important;
    }
    body,
    .packsplit-app {
        background: #ffffff !important;
        color: #000000 !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
        font-size: 10pt;
    }
    .packsplit-app .packsplit-sheet {
        border: 0 !important;
        border-top: 2pt solid #000000 !important;
        padding: 6pt 0 0 !important;
        margin: 0 !important;
        background: #ffffff !important;
        break-before: auto;
        page-break-before: auto;
    }
    .packsplit-app .packsplit-sheet + .packsplit-sheet {
        break-before: page;
        page-break-before: always;
    }
    .packsplit-app .ps-sheet-head {
        border-bottom: 1pt solid #000000 !important;
        padding-bottom: 5pt !important;
        margin-bottom: 10pt !important;
    }
    .packsplit-app .packsplit-sheet h2 {
        font-size: 14pt !important;
        color: #000000 !important;
    }
    .packsplit-app .ps-sheet-meta {
        color: #000000 !important;
        font-size: 8pt !important;
    }
    .packsplit-app .packsplit-order {
        break-inside: avoid;
        page-break-inside: avoid;
        margin-bottom: 12pt !important;
    }
    .packsplit-app .ps-order-head {
        border-bottom: 1pt solid #000000 !important;
        padding: 4pt 0 3pt !important;
    }
    .packsplit-app .packsplit-order h3 {
        font-size: 11pt !important;
        color: #000000 !important;
    }
    .packsplit-app .ps-order-meta {
        color: #000000 !important;
        font-size: 8pt !important;
    }
    .packsplit-app .ps-table th {
        color: #000000 !important;
        border-bottom: 0.75pt solid #000000 !important;
        padding: 4pt 4pt !important;
        font-size: 7.5pt !important;
    }
    .packsplit-app .ps-table td {
        color: #000000 !important;
        border-bottom: 0.5pt solid #999999 !important;
        padding: 4.5pt 4pt !important;
        font-size: 9pt !important;
    }
    .packsplit-app .ps-table td:nth-child(3) {
        font-size: 11pt !important;
        font-weight: 700 !important;
    }
    .packsplit-app .ps-table td:nth-child(4) {
        font-size: 14pt !important;
    }
    .packsplit-app .ps-table tr.ps-row-missing-sku td:nth-child(2) {
        color: #000000 !important;
        font-weight: 700 !important;
    }
}

/* Screen refinement: distinct operational hierarchy, without affecting paper output. */
@media screen {
    .packsplit-app .ps-header { background:#17243a; color:white; padding:24px; border:0; margin-bottom:16px; }
    .packsplit-app .ps-header h1 { color:white; font-size:32px; }
    .packsplit-app .ps-header .ps-lead { color:#d1d9e6; font-size:13px; max-width:90ch; }
    .packsplit-app .ps-header .ps-badge { background:transparent; color:#d1d9e6; border-color:#64748b; }
    .packsplit-app .ps-overview.packsplit-controls { display:block; padding:20px; border:1px solid var(--ps-line); }
    .packsplit-app .ps-load-grid { grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:16px; }
    .packsplit-app .ps-overview-title { font-size:14px; color:var(--ps-ink); }
    .packsplit-app .ps-load-name { font-size:15px; }
    .packsplit-app .ps-load-val { font-size:13px; }
    .packsplit-app .ps-bar-track { height:10px; background:#e4e8ef; }
    .packsplit-app .ps-summary-text { font-size:13px; }
    .packsplit-app .ps-print-action { display:flex; justify-content:flex-end; border:0; background:transparent; padding:0; margin:0 0 12px; }
    .packsplit-app .ps-print-action button { background:#17243a; color:white; padding:0 20px; }
    .packsplit-app .packsplit-sheet { border-top:4px solid #17243a; }
    .packsplit-app .packsplit-sheet h2 { font-size:21px; }
    .packsplit-app .ps-table th:nth-child(n) { font-size:11px; font-weight:600; }
    .packsplit-app .ps-table td { font-size:14px; }
    .packsplit-app .ps-table td:nth-child(3) { font-size:18px; }
    .packsplit-app .ps-order-meta,.packsplit-app .ps-sheet-meta { font-size:12px; }
    .packsplit-app .ps-order-head { background:#f0f3f7; padding:10px 8px; border-bottom:1px solid #d6dce5; }
    .packsplit-app .ps-field select { height:auto; min-height:34px; line-height:1.5; }
}

@media screen {
.packsplit-app .ps-floor-stats {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1px;background:#435168;margin:-20px -20px 20px;color:#d1d9e6;}
.packsplit-app .ps-floor-stats div {background:#17243a;padding:18px;display:flex;flex-direction:column;gap:6px;font-size:12px;text-transform:uppercase;letter-spacing:.08em;}
.packsplit-app .ps-floor-stats strong {font-size:32px;line-height:1;color:white;font-variant-numeric:tabular-nums;}
.packsplit-app .ps-floor-map {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:12px;}
.packsplit-app .ps-station {--station:#254fc4;--parcel:#e8eefc;min-width:0;}
.packsplit-app .ps-station--teal {--station:#087d79;--parcel:#e2f2ef;}
.packsplit-app .ps-station-title {display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;background:var(--station);color:white;padding:10px;text-decoration:none;font-size:13px;}
.packsplit-app .ps-parcels {display:flex;flex-wrap:wrap;gap:4px;padding-top:4px;}
.packsplit-app .ps-parcel {flex-basis:0;min-width:68px;max-width:100%;overflow-wrap:anywhere;background:var(--parcel);border-top:3px solid var(--station);color:#17243a;text-decoration:none;display:flex;flex-direction:column;align-items:center;gap:5px;padding:10px 5px;}
.packsplit-app .ps-parcel strong {font-size:24px;line-height:1.2;}
.packsplit-app .ps-parcel small,.packsplit-app .ps-parcel span {font-size:11px;}
.packsplit-app .ps-parcel:hover {outline:2px solid var(--station);}
.packsplit-app .ps-map-note {font-size:12px;color:#5a5a55;margin-bottom:0;}
.packsplit-app .ps-idle {padding:12px;color:#5a5a55;}
.packsplit-app .packsplit-order:target {outline:2px solid #254fc4;outline-offset:4px;}
.packsplit-app .ps-parcel:focus-visible,.packsplit-app .ps-station-title:focus-visible {outline:3px solid #141413;outline-offset:2px;}
}
@media screen {
.packsplit-app .ps-header {margin-bottom:0;padding:18px 22px;}
.packsplit-app form.packsplit-controls {margin:0;border:1px solid #d6d6d0;border-top:0;}
.packsplit-app .ps-summary-bar {margin:0 0 16px;border-top:0;align-items:center;padding:8px 14px;}
.packsplit-app .ps-summary-flags {align-items:center;}
.packsplit-app .ps-print-button {background:#17243a;color:white;}
.packsplit-app .ps-floor-stats div {padding:12px 18px;}
.packsplit-app .ps-common-scale {display:grid;gap:5px;margin:0 0 16px;padding:10px 12px;background:#f3f5f8;}
.packsplit-app .ps-scale-row {--station:#254fc4;display:grid;grid-template-columns:32px minmax(0,1fr) 64px;align-items:center;gap:8px;color:#17243a;text-decoration:none;font-variant-numeric:tabular-nums;font-size:12px;}
.packsplit-app .ps-station--teal {--station:#087d79;}
.packsplit-app .ps-scale-track {height:8px;background:#dce2eb;display:block;}
.packsplit-app .ps-scale-track span {display:block;height:100%;background:var(--station);}
.packsplit-app .ps-scale-row strong {text-align:right;}
.packsplit-app .packsplit-sheet {--station:#254fc4;border-top-color:var(--station);padding:16px 20px;}
.packsplit-app .packsplit-sheet.ps-station--teal {--station:#087d79;}
.packsplit-app .packsplit-sheet h2 {color:var(--station);}
.packsplit-app .ps-sheet-head {margin-bottom:10px;padding-bottom:8px;}
.packsplit-app .packsplit-order {margin-bottom:12px;}
.packsplit-app .ps-order-head {padding:6px 8px;}
.packsplit-app .ps-table th {padding-top:4px;padding-bottom:4px;}
.packsplit-app .ps-table td {padding-top:5px;padding-bottom:5px;}
.packsplit-app .ps-scale-row:focus-visible {outline:2px solid #17243a;}
}
</style>
    <?php
}

function packsplit_page() {
    if (!current_user_can('manage_woocommerce')) wp_die('Access denied');
    if (!function_exists('wc_get_orders')) {
        echo '<div class="wrap packsplit-app"><div class="ps-state ps-state--warn"><p class="ps-state-title">WooCommerce is required.</p></div></div>';
        return;
    }

    if (isset($_POST['packsplit_generate'])) check_admin_referer('packsplit_generate');
    packsplit_render_styles();

    echo '<div class="wrap packsplit-app">';
    echo '<header class="ps-header">';
    echo '<div>';
    echo '<div class="ps-title-row"><h1>PackSplit</h1><span class="ps-badge">Read-Only · Max 200</span></div>';
    echo '<p class="ps-lead">Generate a read-only packing snapshot of up to 200 processing orders. Do not generate overlapping batches. Check order changes and refunds before packing.</p>';
    echo '</div>';
    echo '</header>';

    $submitted = isset($_POST['packsplit_generate']);
    $count = 4;
    $metric = 'items';
    $valid = true;

    if ($submitted) {
        $raw = isset($_POST['packers']) && is_string($_POST['packers']) ? sanitize_text_field(wp_unslash($_POST['packers'])) : null;
        $choice = isset($_POST['metric']) && is_string($_POST['metric']) ? sanitize_text_field(wp_unslash($_POST['metric'])) : null;
        $parsed = is_string($raw) ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]) : false;
        $valid = $parsed !== false && is_string($choice) && in_array($choice, ['items', 'orders', 'lines'], true);
        if ($valid) {
            $count = $parsed;
            $metric = $choice;
        }
    }

    echo '<form method="post" class="packsplit-controls">';
    wp_nonce_field('packsplit_generate');
    echo '<label class="ps-field">Packers <input name="packers" type="number" min="1" max="20" value="' . esc_attr($count) . '" required></label>';
    echo '<label class="ps-field">Balance by <select name="metric">'
        . '<option value="items"' . selected($metric, 'items', false) . '>Item quantity</option>'
        . '<option value="orders"' . selected($metric, 'orders', false) . '>Order count</option>'
        . '<option value="lines"' . selected($metric, 'lines', false) . '>Order lines</option>'
        . '</select></label>';
    echo '<div class="ps-actions">';
    echo '<button class="ps-btn-primary" name="packsplit_generate" value="1">Generate</button>';
    echo '</div>';
    echo '</form>';

    if (!$submitted) {
        echo '<section class="ps-state">';
        echo '<p class="ps-state-title">Ready to generate packing assignments</p>';
        echo '<p>Choose how many packers are on shift and the balancing metric above, then generate a fresh snapshot from currently processing orders. No orders or inventory records are modified.</p>';
        echo '<div class="ps-workflow-steps">';
        echo '<div><span class="ps-step-num">01</span><span class="ps-step-label">Set packer count (1–20)</span></div>';
        echo '<div><span class="ps-step-num">02</span><span class="ps-step-label">Choose balance metric</span></div>';
        echo '<div><span class="ps-step-num">03</span><span class="ps-step-label">Generate &amp; print B&amp;W sheets</span></div>';
        echo '</div>';
        echo '</section>';
        echo '</div>';
        return;
    }

    if (!$valid) {
        echo '<section class="ps-state ps-state--error" role="alert">';
        echo '<p class="ps-state-title">Invalid settings.</p>';
        echo '<p>Enter a whole number of packers between 1 and 20 and select Item quantity, Order count, or Order lines.</p>';
        echo '</section>';
        echo '</div>';
        return;
    }

    $result = wc_get_orders([
        'type'     => 'shop_order',
        'status'   => ['wc-processing'],
        'limit'    => 200,
        'paginate' => true,
        'orderby'  => 'ID',
        'order'    => 'ASC',
    ]);

    $orders = [];
    $excluded = 0;
    foreach ($result->orders as $order) {
        $rows = [];
        $units = 0;
        foreach ($order->get_items('line_item') as $item) {
            $qty = max(0, (float)$item->get_quantity() - abs((float)$order->get_qty_refunded_for_item($item->get_id())));
            if ($qty <= 0) continue;
            $product = $item->get_product();
            if ($product && $product->is_virtual()) continue;
            $rows[] = [
                'name'      => $item->get_name(),
                'sku'       => $product ? $product->get_sku() : '',
                'qty'       => $qty,
                'variation' => ($product && $product->is_type('variation')) ? wp_strip_all_tags(wc_get_formatted_variation($product, true)) : '',
            ];
            $units += $qty;
        }
        if (!$rows) {
            $excluded++;
            continue;
        }
        $orders[] = [
            'id'     => $order->get_id(),
            'number' => $order->get_order_number(),
            'items'  => $units,
            'lines'  => count($rows),
            'rows'   => $rows,
        ];
    }

    $outside = max(0, $result->total - count($result->orders));
    $bins = packsplit_balance($orders, $count, $metric);

    echo '<div class="ps-summary-bar">';
    echo '<p class="ps-summary-text">'
        . esc_html(count($orders)) . ' eligible orders; '
        . esc_html($excluded) . ' excluded; '
        . esc_html($outside) . ' outside this snapshot. Balanced by '
        . esc_html($metric) . '.</p>';
    echo '<div class="ps-summary-flags">';
    if ($excluded > 0) {
        echo '<span class="ps-flag ps-flag--warn">' . esc_html($excluded) . ' excluded (no eligible physical items)</span>';
    }
    if ($outside > 0) {
        echo '<span class="ps-flag ps-flag--warn">' . esc_html($outside) . ' beyond 200-order cap</span>';
    }
    if ($orders) echo '<button type="button" class="ps-btn-secondary ps-print-button" onclick="window.print()">Print Sheets</button>';
    echo '</div>';
    echo '</div>';

    if (count($orders) === 0) {
        echo '<section class="ps-state ps-state--warn">';
        echo '<p class="ps-state-title">No eligible processing orders found</p>';
        echo '<p>There are currently no physical, unrefunded processing orders in this snapshot to assign.</p>';
        echo '</section>';
        echo '</div>';
        return;
    }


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

    foreach ($bins as $i => $bin) {
        $orderCount = count($bin['orders']);
        $itemSum = array_sum(array_column($bin['orders'], 'items'));
        echo '<section class="packsplit-sheet ps-station--' . ($i % 2 === 0 ? 'blue' : 'teal') . '" id="packsplit-packer-' . esc_attr($i + 1) . '">';
        echo '<div class="ps-sheet-head">';
        echo '<h2>Packer ' . esc_html($i + 1) . ' — ' . esc_html($orderCount) . ' orders / ' . esc_html($itemSum) . ' items</h2>';
        echo '<span class="ps-sheet-meta">Load: ' . esc_html($bin['load']) . ' ' . esc_html($metricLabel) . '</span>';
        echo '</div>';

        if ($orderCount === 0) {
            echo '<p class="ps-empty-bin">No orders assigned to this packer in the current batch.</p>';
        } else {
            foreach ($bin['orders'] as $o) {
                echo '<div class="packsplit-order" id="packsplit-order-' . esc_attr($o['id']) . '">';
                echo '<div class="ps-order-head">';
                echo '<h3>Order #' . esc_html($o['number']) . '</h3>';
                echo '<span class="ps-order-meta">' . esc_html($o['lines']) . ' ' . esc_html($o['lines'] === 1 ? 'line' : 'lines') . ' · ' . esc_html($o['items']) . ' units</span>';
                echo '</div>';
                echo '<table class="ps-table"><thead><tr><th>Product</th><th>SKU</th><th>Quantity</th><th>Packed</th></tr></thead><tbody>';
                foreach ($o['rows'] as $row) {
                    $hasSku = $row['sku'] !== '';
                    $skuText = $hasSku ? $row['sku'] : 'Missing SKU';
                    $rowClass = $hasSku ? '' : 'ps-row-missing-sku';
                    echo '<tr class="' . esc_attr($rowClass) . '">'
                        . '<td>' . esc_html($row['name'] . ($row['variation'] !== '' ? ' ' . $row['variation'] : '')) . '</td>'
                        . '<td>' . esc_html($skuText) . '</td>'
                        . '<td>' . esc_html($row['qty']) . '</td>'
                        . '<td>□</td>'
                        . '</tr>';
                }
                echo '</tbody></table>';
                echo '</div>';
            }
        }
        echo '</section>';
    }

    echo '</div>';
}

