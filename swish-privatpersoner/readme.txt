=== Swish Privatpersoner (WooCommerce Gateway) ===
Contributors: erikskogh
Tags: woocommerce, payments, swish, qr
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.5.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt

A WooCommerce payment gateway for Swish Privatpersoner that generates a Swish QR for each order. Orders remain Pending until you manually confirm payment.

== Description ==
- Swish QR via official Swish QR API (prefilled amount/payee/order number)
- Admin: Swish number, min/max thresholds, instructions (HTML)
- Optional fee/discount (percent or fixed amount)
- Shortcodes: [swish_qr], [swish_number], [swish_instruction]
- Blocks: Swish Number, Swish Instruction
- Hides Cash on Delivery shipping when Swish selected

**Note:** This plugin does not verify with your bank. You must manually confirm the transfer and mark the order as paid.

== Installation ==
1. Upload the `swish-privatpersoner` folder to `/wp-content/plugins/`.
2. Activate the plugin.
3. Configure under WooCommerce → Settings → Payments.
4. QR rendering options under WooCommerce → Swish QR Settings.

== Frequently Asked Questions ==

= Can it automatically confirm payments? =
No. You must verify payment manually.

= Which currency? =
It uses your store currency. Typically **SEK** for Swish.

= Can I add a discount for Swish? =
Yes. Use a negative fee/discount value.

== Privacy ==
Generating a QR posts **amount**, **payee number**, and **order number** to Swish’s official QR API. If you prefer not to store public files, use inline (base64) output.

== Changelog ==

= 1.5.2 =
* Admin settings page for QR format/size/border/bg and custom Thank You/Email HTML
* Internal refactors

= 1.5.1 =
* Safer availability calculation
* Inline checkout JS hardening
* Uninstall cleaner
* Privacy docs clarified

= 1.5.0 =
* Initial public release
