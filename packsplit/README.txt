=== PackWorkload – Order Allocation for WooCommerce ===
Contributors: ibrahimraja
Tags: woocommerce, packing lists, order allocation, warehouse
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically distribute WooCommerce orders between packers and generate individual printable packing lists.

== Description ==

PackWorkload generates balanced packing assignments for 1–20 packing stations directly inside WooCommerce.

== Installation ==

1. Back up your WordPress site and test on staging first.
2. In WordPress, open Plugins > Add New > Upload Plugin.
3. Upload the PackWorkload ZIP and activate it. WooCommerce must be active to use PackWorkload.
4. Open WooCommerce > PackWorkload using an account with manage_woocommerce permission.

== Usage ==
Choose the number of packers and balance by order count. Generate assignments and review the packing sheets. Print the sheets and distribute one assignment to each packer. Disable browser print headers and footers if desired.

== Limitations ==
This release reads processing orders, up to 200 per generation. It does not reserve orders, save assignments, track completion, change order statuses or update inventory. Separate generations may contain the same orders: coordinate print runs manually and check for changes or refunds before packing. Printed sheets are snapshots, not live records. Allocation is heuristic, not guaranteed optimal. Missing identifiers require manual checking. No customer names, addresses or prices are included in the packing sheets.

== Compatibility ==
Development integration environment: PHP 8.3, WooCommerce 11.4.2. Both HPOS and legacy order storage were exercised during development. Test your own configuration before production use. PHP 7.4 is the declared code minimum, not a verified compatibility claim. Use a currently supported PHP version.

== Privacy ==
No mandatory external service or licence server. PackWorkload reads WooCommerce data locally and does not persist packing assignments.

== Support ==
Include plugin, WordPress, WooCommerce and PHP versions and reproducible steps when reporting a problem. Do not include customer personal data or credentials. No guaranteed response time or bespoke development is included. Applicable consumer rights are unaffected.

PackWorkload is licensed under GPL-2.0-or-later.
