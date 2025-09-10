=== Swish Checker for WooCommerce ===
Contributors: erikskogh
Tags: swish, wooCommerce, payments, csv, reconciliation
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Upload or paste a Swish payment CSV export, auto-match WooCommerce orders by order number + amount, preview matches, and mark them as Processing.

== Description ==

Swish Checker for WooCommerce lets you reconcile manual **Swish Privatpersoner** payments.  
Since personal Swish has no API or webhook, the plugin provides the next best thing: **CSV-based reconciliation**.

* Upload, select from Media Library, or paste a CSV of Swish payments
* Auto-detect or manually map **Date / Amount / Order number**
* Preview matches (Dry run mode)
* Apply updates to mark orders as Processing
* Saves payment metadata (`_swish_payment_date`, `_swish_payment_amount`)
* Supports Swedish and international number/date formats
* Secure: admin-only (`manage_woocommerce`) + nonce protection

== Installation ==

1. Upload the plugin folder `swish-checker/` to `/wp-content/plugins/`
2. Activate “Swish Checker for WooCommerce” under **Plugins**
3. Find it under **WooCommerce → Swish checker**

== Screenshots ==

1. Admin page with CSV upload/paste
2. Column mapping with auto-detection
3. Preview of parsed CSV rows
4. Results table after applying

== Frequently Asked Questions ==

= Does this connect to my bank automatically? =
No. Swish Privatpersoner does not expose such an API. You must export a CSV file from your bank.

= What orders will be updated? =
Orders that are **pending** or **cancelled**, and where the CSV amount is greater or equal to the order total.

= Can I match custom order numbers? =
Yes. If you use the *WooCommerce Custom Order Numbers* plugin, the checker matches `_alg_wc_custom_order_number`.

== Changelog ==

= 1.0.1 =
* Robust amount parser (handles `1.234,56`, `1,234.56`)
* Swedish month names normalized in date parsing
* Per-row results table and detailed skip reasons
* Strips UTF-8 BOM from CSV headers
* Safer admin CSS/JS enqueuing
* Adds order notes on matched updates

= 1.0.0 =
* Initial release: CSV upload/select/paste, delimiter & format handling, column auto-detect + manual mapping, dry-run preview, and apply updates.

== License ==

GPL-2.0+
