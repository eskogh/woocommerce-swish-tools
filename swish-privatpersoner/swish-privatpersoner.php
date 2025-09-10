<?php
/**
 * Plugin Name:  Swish Privatpersoner (WooCommerce Gateway)
 * Description:  WooCommerce gateway for Swish (Privatpersoner). Configurable Swish number, min/max totals, instructions, optional fee/discount. Generates QR for Thank You & emails. Includes [swish_qr], [swish_number], [swish_instruction] shortcodes and matching Gutenberg blocks. Includes a settings page for QR format/size/border/bg and custom Thank You/Email HTML.
 * Version:      1.5.2
 * Author:       Erik Skogh
 * License:      GPL-2.0-or-later
 * Requires PHP: 7.4
 * Text Domain:  swish-privatpersoner
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'SWISH_PRIVATPERSONER_OPT', 'swish_privatpersoner_qr_opts' ); // settings array

/**
 * Optional: load textdomain for future translations.
 */
add_action('plugins_loaded', function () {
    load_plugin_textdomain('swish-privatpersoner', false, dirname(plugin_basename(__FILE__)) . '/languages');
});

/**
 * Default options for QR rendering + custom texts.
 */
function swishp_defaults() {
    return array(
        'format'        => 'png',   // png|jpg|svg
        'size'          => 300,     // px (min 300 for raster)
        'border_px'     => 1,       // integer px
        'transparent'   => 'yes',   // yes|no (ignored for jpg)
        'thankyou_html' => '<p><big>Så här gör du:</big><br>1. Öppna Swish-appen och tryck på Scanna.<br>2. Rikta kameran mot QR-koden.<br>3. Tryck Swisha och signera med BankID.</p>',
        'email_html'    => '<p>Betala med Swish via QR-koden nedan. Kom ihåg att slutföra betalningen och invänta bekräftelse.</p>',
    );
}

/**
 * Get merged options.
 */
function swishp_get_opts() {
    $opts = get_option( SWISH_PRIVATPERSONER_OPT, array() );
    return wp_parse_args( is_array($opts) ? $opts : array(), swishp_defaults() );
}

/** =========================================================================
 *  Admin Settings Page (under WooCommerce menu)
 *  ====================================================================== */
add_action('admin_menu', function(){
    add_submenu_page(
        'woocommerce',
        __('Swish QR Settings','swish-privatpersoner'),
        __('Swish QR Settings','swish-privatpersoner'),
        'manage_woocommerce',
        'swish-privatpersoner-settings',
        'swishp_render_settings_page'
    );
});

add_action('admin_init', function(){
    register_setting( 'swishp_opts_group', SWISH_PRIVATPERSONER_OPT, array(
        'type'              => 'array',
        'sanitize_callback' => 'swishp_sanitize_opts',
    ) );

    add_settings_section( 'swishp_main', __('QR Rendering','swish-privatpersoner'), function(){
        echo '<p>' . esc_html__('Choose output format, size, border and background. Size >= 300px for PNG/JPG. SVG ignores raster-only constraints.', 'swish-privatpersoner') . '</p>';
    }, 'swish-privatpersoner-settings' );

    add_settings_field( 'format', __('Format','swish-privatpersoner'), 'swishp_field_format', 'swish-privatpersoner-settings', 'swishp_main' );
    add_settings_field( 'size', __('Size (px)','swish-privatpersoner'), 'swishp_field_size', 'swish-privatpersoner-settings', 'swishp_main' );
    add_settings_field( 'border_px', __('Border size (px)','swish-privatpersoner'), 'swishp_field_border', 'swish-privatpersoner-settings', 'swishp_main' );
    add_settings_field( 'transparent', __('Transparent background','swish-privatpersoner'), 'swishp_field_transparent', 'swish-privatpersoner-settings', 'swishp_main' );

    add_settings_section( 'swishp_texts', __('Custom Texts','swish-privatpersoner'), function(){
        echo '<p>' . esc_html__('Override the Thank You and Email HTML texts below. Leave empty to use the gateway Instructions field.', 'swish-privatpersoner') . '</p>';
    }, 'swish-privatpersoner-settings' );

    add_settings_field( 'thankyou_html', __('Thank You HTML','swish-privatpersoner'), 'swishp_field_thankyou', 'swish-privatpersoner-settings', 'swishp_texts' );
    add_settings_field( 'email_html', __('Email HTML','swish-privatpersoner'), 'swishp_field_email', 'swish-privatpersoner-settings', 'swishp_texts' );
});

function swishp_sanitize_opts( $input ) {
    $d = swishp_defaults();
    $out = array();

    $format = isset($input['format']) ? strtolower( (string) $input['format'] ) : $d['format'];
    if ( ! in_array($format, array('png','jpg','svg'), true) ) $format = 'png';
    $out['format'] = $format;

    $size = isset($input['size']) ? intval($input['size']) : $d['size'];
    if ( $format !== 'svg' ) $size = max(300, $size); // min 300 for raster
    else $size = max(1, $size); // SVG can be any positive; used as nominal viewBox size
    $out['size'] = $size;

    $border = isset($input['border_px']) ? intval($input['border_px']) : $d['border_px'];
    $out['border_px'] = max(0, $border);

    $transparent = isset($input['transparent']) && strtolower($input['transparent']) === 'no' ? 'no' : 'yes';
    // JPG cannot be transparent; keep 'yes' but it will be ignored in output.
    $out['transparent'] = $transparent;

    $thank = isset($input['thankyou_html']) ? wp_kses_post( $input['thankyou_html'] ) : $d['thankyou_html'];
    $email = isset($input['email_html']) ? wp_kses_post( $input['email_html'] ) : $d['email_html'];
    $out['thankyou_html'] = $thank;
    $out['email_html']    = $email;

    return $out;
}

function swishp_render_settings_page() {
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Swish QR Settings', 'swish-privatpersoner'); ?></h1>
        <form method="post" action="options.php">
            <?php settings_fields('swishp_opts_group'); ?>
            <?php do_settings_sections('swish-privatpersoner-settings'); ?>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

function swishp_field_format() {
    $o = swishp_get_opts();
    ?>
    <select name="<?php echo esc_attr(SWISH_PRIVATPERSONER_OPT); ?>[format]">
        <option value="png" <?php selected($o['format'],'png'); ?>>PNG</option>
        <option value="jpg" <?php selected($o['format'],'jpg'); ?>>JPG</option>
        <option value="svg" <?php selected($o['format'],'svg'); ?>>SVG</option>
    </select>
    <p class="description"><?php esc_html_e('SVG ignores the raster-only constraints (size >= 300 not required).', 'swish-privatpersoner'); ?></p>
    <?php
}
function swishp_field_size() {
    $o = swishp_get_opts();
    ?>
    <input type="number" min="1" step="1"
        name="<?php echo esc_attr(SWISH_PRIVATPERSONER_OPT); ?>[size]"
        value="<?php echo esc_attr( intval($o['size']) ); ?>">
    <p class="description"><?php esc_html_e('Minimum 300px for PNG/JPG. For SVG, any positive value is accepted (used as nominal size).', 'swish-privatpersoner'); ?></p>
    <?php
}
function swishp_field_border() {
    $o = swishp_get_opts();
    ?>
    <input type="number" min="0" step="1"
        name="<?php echo esc_attr(SWISH_PRIVATPERSONER_OPT); ?>[border_px]"
        value="<?php echo esc_attr( intval($o['border_px']) ); ?>">
    <p class="description"><?php esc_html_e('Border shown around the QR in Thank You and Email (CSS).', 'swish-privatpersoner'); ?></p>
    <?php
}
function swishp_field_transparent() {
    $o = swishp_get_opts();
    ?>
    <label>
        <input type="checkbox"
            name="<?php echo esc_attr(SWISH_PRIVATPERSONER_OPT); ?>[transparent]"
            value="yes" <?php checked($o['transparent'], 'yes'); ?>>
        <?php esc_html_e('Transparent background (ignored for JPG).', 'swish-privatpersoner'); ?>
    </label>
    <?php
}
function swishp_field_thankyou() {
    $o = swishp_get_opts();
    ?>
    <textarea name="<?php echo esc_attr(SWISH_PRIVATPERSONER_OPT); ?>[thankyou_html]" rows="6" class="large-text code"><?php echo esc_textarea( $o['thankyou_html'] ); ?></textarea>
    <?php
}
function swishp_field_email() {
    $o = swishp_get_opts();
    ?>
    <textarea name="<?php echo esc_attr(SWISH_PRIVATPERSONER_OPT); ?>[email_html]" rows="6" class="large-text code"><?php echo esc_textarea( $o['email_html'] ); ?></textarea>
    <?php
}

/** =========================================================================
 *  Payment Gateway
 *  ====================================================================== */
add_action('plugins_loaded', function () {

    if ( ! class_exists('WC_Payment_Gateway') ) {
        add_action('admin_notices', function () {
            echo '<div class="error"><p><strong>Swish Privatpersoner</strong> requires WooCommerce to be installed and active.</p></div>';
        });
        return;
    }

    class WC_Gateway_Swish_Privatpersoner extends WC_Payment_Gateway {

        public function __construct() {
            $this->id                 = 'swish_privatpersoner';
            $this->method_title       = __('Swish Privatpersoner', 'swish-privatpersoner');
            $this->method_description = __('Pay with Swish using a QR code. Orders remain Pending until you verify the transfer.', 'swish-privatpersoner');
            $this->has_fields         = false;
            $this->supports           = array('products');

            $this->init_form_fields();
            $this->init_settings();

            $this->title         = $this->get_option('title');
            $this->description   = $this->get_option('description');
            $this->swish_number  = trim($this->get_option('swish_number'));
            $this->min_amount    = (float) $this->get_option('min_amount', 0);
            $this->max_amount    = (float) $this->get_option('max_amount', 15000);
            $this->instruction   = (string) $this->get_option('instruction');
            $this->adj_mode      = (string) $this->get_option('adjustment_mode', 'none');
            $this->adj_value     = (float)  $this->get_option('adjustment_value', 0);
            $this->adj_label     = (string) $this->get_option('adjustment_label', __('Swish adjustment', 'swish-privatpersoner'));

            add_action("woocommerce_update_options_payment_gateways_{$this->id}", array($this, 'process_admin_options'));

            // Keep legacy global if other snippets use it
            if ( ! empty($this->swish_number) ) $GLOBALS['swish'] = $this->swish_number;

            // Thank You + Emails
            add_action('woocommerce_thankyou', array($this, 'thankyou_instructions'), 6);
            add_action('woocommerce_email_before_order_table', array($this, 'email_instructions'), 20, 4);
        }

        public function init_form_fields() {
            $this->form_fields = array(
                'enabled' => array(
                    'title'   => __('Enable/Disable', 'swish-privatpersoner'),
                    'type'    => 'checkbox',
                    'label'   => __('Enable Swish Privatpersoner', 'swish-privatpersoner'),
                    'default' => 'no'
                ),
                'title' => array(
                    'title'       => __('Title', 'swish-privatpersoner'),
                    'type'        => 'text',
                    'description' => __('Shown at checkout.', 'swish-privatpersoner'),
                    'default'     => __('Swish Privatpersoner', 'swish-privatpersoner'),
                    'desc_tip'    => true
                ),
                'description' => array(
                    'title'       => __('Description', 'swish-privatpersoner'),
                    'type'        => 'textarea',
                    'description' => __('Shown under the method on checkout.', 'swish-privatpersoner'),
                    'default'     => __('Pay easily with Swish. A QR code will be shown on the next page.', 'swish-privatpersoner')
                ),
                'swish_number' => array(
                    'title'       => __('Swish number', 'swish-privatpersoner'),
                    'type'        => 'text',
                    'description' => __('Digits only or +46… format.', 'swish-privatpersoner'),
                    'default'     => '',
                    'desc_tip'    => true
                ),
                'min_amount' => array(
                    'title'       => __('Minimum order total (SEK)', 'swish-privatpersoner'),
                    'type'        => 'number',
                    'description' => __('Gateway only available from this amount.', 'swish-privatpersoner'),
                    'default'     => '0',
                    'custom_attributes' => array('min'=>'0', 'step'=>'0.01')
                ),
                'max_amount' => array(
                    'title'       => __('Maximum order total (SEK)', 'swish-privatpersoner'),
                    'type'        => 'number',
                    'description' => __('Gateway only available up to this amount.', 'swish-privatpersoner'),
                    'default'     => '15000',
                    'custom_attributes' => array('min'=>'0', 'step'=>'0.01')
                ),
                'instruction' => array(
                    'title'       => __('Instructions (HTML allowed)', 'swish-privatpersoner'),
                    'type'        => 'textarea',
                    'description' => __('Shown by [swish_instruction] & block, and used in emails/thank-you if custom texts below are empty.', 'swish-privatpersoner'),
                    'default'     =>
                        __('<p><big>Så här gör du:</big><br>1. Öppna Swish-appen och tryck på Scanna.<br>2. Rikta kameran mot QR-koden.<br>3. Tryck Swisha och signera med BankID.</p>', 'swish-privatpersoner')
                ),
                'adjustment_mode' => array(
                    'title'       => __('Fee / Discount mode', 'swish-privatpersoner'),
                    'type'        => 'select',
                    'description' => __('Apply a fee (positive value) or a discount (negative value) when Swish is selected.', 'swish-privatpersoner'),
                    'default'     => 'none',
                    'options'     => array(
                        'none'    => __('None', 'swish-privatpersoner'),
                        'percent' => __('Percent (%)', 'swish-privatpersoner'),
                        'fixed'   => __('Fixed (SEK)', 'swish-privatpersoner'),
                    ),
                ),
                'adjustment_value' => array(
                    'title'       => __('Fee/Discount value', 'swish-privatpersoner'),
                    'type'        => 'number',
                    'description' => __('Use positive for fee, negative for discount.', 'swish-privatpersoner'),
                    'default'     => '0',
                    'custom_attributes' => array('step'=>'0.01')
                ),
                'adjustment_label' => array(
                    'title'       => __('Fee/Discount label', 'swish-privatpersoner'),
                    'type'        => 'text',
                    'default'     => __('Swish adjustment', 'swish-privatpersoner'),
                ),
            );
        }

        /** Validate fields */
        public function validate_swish_number_field( $key, $value ) {
            $value = trim($value);
            if ( $value === '' ) {
                WC_Admin_Settings::add_error(__('Swish number is required.', 'swish-privatpersoner'));
                return $this->get_option('swish_number');
            }
            if ( ! preg_match('/^\+?[0-9]{7,20}$/', $value) ) {
                WC_Admin_Settings::add_error(__('Invalid Swish number. Use digits only, optionally starting with +.', 'swish-privatpersoner'));
                return $this->get_option('swish_number');
            }
            return $value;
        }
        public function validate_min_amount_field( $key, $value ) {
            $min = max(0, (float) $value);
            return (string) $min;
        }
        public function validate_max_amount_field( $key, $value ) {
            $max = max(0, (float) $value);
            $min = (float) ( $_POST['woocommerce_swish_privatpersoner_min_amount'] ?? 0 );
            if ( $max < $min ) {
                WC_Admin_Settings::add_error(__('Max amount must be >= Min amount.', 'swish-privatpersoner'));
                return $this->get_option('max_amount', 15000);
            }
            return (string) $max;
        }

        /**
         * Only available within thresholds.
         */
        public function is_available() {
            if ( ! parent::is_available() ) return false;
            if ( is_admin() && ! wp_doing_ajax() ) return true;

            if ( ! preg_match('/^\+?[0-9]{7,20}$/', $this->swish_number) ) return false;

            if ( WC()->cart ) {
                $total = (float) WC()->cart->get_cart_contents_total()
                       + (float) WC()->cart->get_shipping_total()
                       + (float) WC()->cart->get_fee_total()
                       + (float) WC()->cart->get_taxes_total();

                if ( $total < $this->min_amount ) return false;
                if ( $this->max_amount > 0 && $total > $this->max_amount ) return false;
            }
            return true;
        }

        /** Create order, set Pending, pre-generate QR */
        public function process_payment( $order_id ) {
            $order = wc_get_order( $order_id );

            if ( ! preg_match('/^\+?[0-9]{7,20}$/', $this->swish_number) ) {
                wc_add_notice(__('Payment error: Swish number is misconfigured.', 'swish-privatpersoner'), 'error');
                return array('result' => 'failure');
            }

            // Pre-generate QR (base64 + file URL) for better UX
            $opts = swishp_get_opts();
            swish_qr_get_base64( $order_id, $opts['size'], $this->swish_number, $opts['format'], $opts['transparent'] === 'yes' );
            swish_qr_get_url( $order_id, $opts['size'], $this->swish_number, $opts['format'], $opts['transparent'] === 'yes' );

            $order->update_status('pending', __('Awaiting Swish payment.', 'swish-privatpersoner'));
            if ( WC()->cart ) WC()->cart->empty_cart();

            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url($order),
            );
        }

        /** Thank-you content */
        public function thankyou_instructions( $order_id ) {
            if ( ! $order_id ) return;
            $order = wc_get_order( $order_id );
            if ( ! $order || $order->get_payment_method() !== $this->id ) return;

            $opts    = swishp_get_opts();
            $swish   = $this->swish_number;
            $qr_b64  = swish_qr_get_base64( $order_id, $opts['size'], $swish, $opts['format'], $opts['transparent'] === 'yes' );
            $total_f = $order->get_formatted_order_total();
            $order_no= $order->get_order_number();

            $border  = max(0, intval($opts['border_px']));
            $style   = 'max-width:' . intval($opts['size']) . 'px;height:auto;'
                     . 'border:' . $border . 'px solid #eee';

            $html_txt = trim( (string) $opts['thankyou_html'] );
            if ( $html_txt === '' ) $html_txt = $this->instruction;

            echo '<div class="swish-thankyou" style="margin:20px 0;display:flex;gap:30px;align-items:flex-start;flex-wrap:wrap;">';
            if ( $qr_b64 ) {
                $mime = swishp_mime_from_format( $opts['format'] );
                echo '<div><img alt="Swish QR" style="'. esc_attr($style) .'" src="data:'. esc_attr($mime) .';base64,' . esc_attr($qr_b64) . '"></div>';
            }
            echo '<div>';
            echo '<h2>' . esc_html__('Swishbetalning', 'swish-privatpersoner') . '</h2>';
            echo wp_kses_post( $html_txt );
            echo '<p><strong>' . sprintf(esc_html__('Belopp: %s', 'swish-privatpersoner'), wp_kses_post($total_f)) . '</strong><br>';
            echo '<strong>' . sprintf(esc_html__('Swish-nummer: %s', 'swish-privatpersoner'), esc_html($swish)) . '</strong><br>';
            echo '<strong>' . sprintf(esc_html__('Ordernummer: %s', 'swish-privatpersoner'), esc_html($order_no)) . '</strong></p>';
            echo '</div></div>';
        }

        /** Email content (pending/on-hold) */
        public function email_instructions( $order, $sent_to_admin, $plain_text, $email ) {
            if ( $sent_to_admin ) return;
            if ( ! $order instanceof WC_Order ) return;
            if ( $order->get_payment_method() !== $this->id ) return;

            $allowed_ids = array( 'customer_pending_order', 'customer_on_hold_order' );
            if ( isset($email->id) && ! in_array($email->id, $allowed_ids, true) ) return;

            $opts    = swishp_get_opts();
            $swish   = $this->swish_number;
            $qr_b64  = swish_qr_get_base64( $order->get_id(), min(260,$opts['size']), $swish, $opts['format'], $opts['transparent'] === 'yes' );
            $qr_url  = swish_qr_get_url( $order->get_id(), min(260,$opts['size']), $swish, $opts['format'], $opts['transparent'] === 'yes' );
            $total_f = $order->get_formatted_order_total();
            $order_no= $order->get_order_number();

            $html_txt = trim( (string) $opts['email_html'] );
            if ( $html_txt === '' ) $html_txt = $this->instruction;

            if ( $plain_text ) {
                echo "\n" . __('Swishbetalning', 'swish-privatpersoner') . "\n";
                echo wp_strip_all_tags( $html_txt ) . "\n";
                echo sprintf(__('Belopp: %s', 'swish-privatpersoner'), wp_strip_all_tags($total_f)) . "\n";
                echo sprintf(__('Swish-nummer: %s', 'swish-privatpersoner'), $swish) . "\n";
                echo sprintf(__('Ordernummer: %s', 'swish-privatpersoner'), $order_no) . "\n";
                if ( $qr_url ) echo sprintf( __("QR-länk: %s", 'swish-privatpersoner'), $qr_url ) . "\n\n";
            } else {
                $border  = max(0, intval($opts['border_px']));
                $style   = 'max-width:' . intval(min(260,$opts['size'])) . 'px;height:auto;'
                         . 'border:' . $border . 'px solid #eee';

                echo '<h2>' . esc_html__('Swishbetalning', 'swish-privatpersoner') . '</h2>';
                echo wp_kses_post( $html_txt );
                if ( $qr_b64 ) {
                    $mime = swishp_mime_from_format( $opts['format'] );
                    echo '<div style="margin:10px 0;"><img alt="Swish QR" style="'. esc_attr($style) .'" src="data:'. esc_attr($mime) .';base64,' . esc_attr($qr_b64) . '"></div>';
                } elseif ( $qr_url ) {
                    echo '<div style="margin:10px 0;"><img alt="Swish QR" style="'. esc_attr($style) .'" src="' . esc_url($qr_url) . '"></div>';
                }
                echo '<p><strong>' . sprintf(esc_html__('Belopp: %s', 'swish-privatpersoner'), wp_kses_post($total_f)) . '</strong><br>';
                echo '<strong>' . sprintf(esc_html__('Swish-nummer: %s', 'swish-privatpersoner'), esc_html($swish)) . '</strong><br>';
                echo '<strong>' . sprintf(esc_html__('Ordernummer: %s', 'swish-privatpersoner'), esc_html($order_no)) . '</strong></p>';
            }
        }
    }

    add_filter('woocommerce_payment_gateways', function ($methods) {
        $methods[] = 'WC_Gateway_Swish_Privatpersoner';
        return $methods;
    });
});

/** =========================================================================
 *  QR helpers & storage
 *  ====================================================================== */

/**
 * Infer correct MIME from format.
 */
function swishp_mime_from_format( $format ) {
    switch ( strtolower($format) ) {
        case 'jpg': return 'image/jpeg';
        case 'svg': return 'image/svg+xml';
        default:    return 'image/png';
    }
}

/**
 * Generate raw QR bytes from Swish QR API with chosen format & size.
 * Privacy: sends amount, payee number, and order number to the endpoint.
 * Failure backoff via transient to avoid hammering.
 *
 * @return string|false raw bytes
 */
function swish_qr_generate_binary( $order_id, $size = 300, $swish_number = null, $format = 'png', $transparent = true ) {
    $order = wc_get_order( $order_id );
    if ( ! $order ) return false;

    $opts = swishp_get_opts();
    $format = in_array( strtolower($format), array('png','jpg','svg'), true ) ? strtolower($format) : $opts['format'];

    if ( $swish_number === null ) {
        $settings     = get_option('woocommerce_swish_privatpersoner_settings', array());
        $swish_number = isset($settings['swish_number']) ? trim($settings['swish_number']) : '';
    }
    if ( ! preg_match('/^\+?[0-9]{7,20}$/', $swish_number) ) return false;

    $amount = (float) $order->get_total();
    $size   = max( ($format === 'svg') ? 1 : 300, intval($size) ); // raster min 300

    // Avoid hammering the endpoint on failures (5 min backoff per order/size/format)
    $fail_key = 'swish_qr_fail_' . md5( $order_id . '|' . $size . '|' . $format );
    if ( get_transient( $fail_key ) ) return false;

    $api_url  = 'https://mpc.getswish.net/qrg-swish/api/v1/prefilled';
    $payload = array(
        'format'  => $format, // png|jpg|svg (fallback handled by API if unsupported)
        'size'    => $size,
        'message' => array('value' => (string) $order->get_order_number(), 'editable' => false),
        'amount'  => array('value' => $amount, 'editable' => false),
        'payee'   => array('value' => $swish_number, 'editable' => false),
    );

    // If the API supports background transparency, it may be implicit for SVG/PNG.
    // For JPG, transparency doesn't apply.
    // (We include the key only when not JPG; harmless if ignored.)
    if ( $format !== 'jpg' ) {
        $payload['transparent'] = $transparent ? true : false;
    }

    $args = array(
        'method'  => 'POST',
        'headers' => array( 'Content-Type' => 'application/json' ),
        'timeout' => 10,
        'body'    => wp_json_encode($payload, JSON_UNESCAPED_UNICODE),
    );

    $response = wp_remote_post( $api_url, $args );
    if ( is_wp_error( $response ) ) {
        set_transient( $fail_key, 1, 5 * MINUTE_IN_SECONDS );
        return false;
    }
    $code = wp_remote_retrieve_response_code( $response );
    if ( $code < 200 || $code >= 300 ) {
        set_transient( $fail_key, 1, 5 * MINUTE_IN_SECONDS );
        return false;
    }

    $body = wp_remote_retrieve_body( $response );
    if ( ! $body ) {
        set_transient( $fail_key, 1, 5 * MINUTE_IN_SECONDS );
        return false;
    }
    return $body;
}

/**
 * Get base64-encoded QR image for inline <img> (data URI).
 * Stores per order, per size, per format, per transparency flag.
 */
function swish_qr_get_base64( $order_id, $size = 300, $swish_number = null, $format = 'png', $transparent = true ) {
    $order = wc_get_order( $order_id );
    if ( ! $order ) return false;

    $meta_key = '_swish_qr_code_' . strtolower($format) . '_' . ($transparent ? 't' : 'o') . '_' . intval($size);
    $cached   = $order->get_meta( $meta_key );
    if ( $cached ) return $cached;

    $binary = swish_qr_generate_binary( $order_id, $size, $swish_number, $format, $transparent );
    if ( ! $binary ) return false;

    $b64 = base64_encode( $binary );
    $order->update_meta_data( $meta_key, $b64 );
    $order->save();

    return $b64;
}

/**
 * Get a public URL to the QR image file (saved to uploads).
 */
function swish_qr_get_url( $order_id, $size = 300, $swish_number = null, $format = 'png', $transparent = true ) {
    $order = wc_get_order( $order_id );
    if ( ! $order ) return false;

    $format = strtolower($format);
    $ext = ($format === 'jpg') ? 'jpg' : ($format === 'svg' ? 'svg' : 'png');

    $meta_key = '_swish_qr_url_' . $ext . '_' . ($transparent ? 't' : 'o') . '_' . intval($size);
    $cached   = $order->get_meta( $meta_key );
    if ( $cached ) return esc_url_raw($cached);

    $binary = swish_qr_generate_binary( $order_id, $size, $swish_number, $format, $transparent );
    if ( ! $binary ) return false;

    $upload = wp_upload_dir();
    if ( ! empty($upload['error']) ) return false;

    $dir = trailingslashit( $upload['basedir'] ) . 'swish-qr';
    if ( ! wp_mkdir_p( $dir ) ) return false;

    $fname = sprintf( 'order-%d-%d.%s', $order_id, intval($size), $ext );
    $path  = trailingslashit( $dir ) . $fname;

    // Prefer WP_Filesystem if available; fallback to file_put_contents
    require_once ABSPATH . 'wp-admin/includes/file.php';
    global $wp_filesystem;
    WP_Filesystem();
    $ok = false;
    if ( $wp_filesystem ) {
        $ok = $wp_filesystem->put_contents( $path, $binary, FS_CHMOD_FILE );
    } else {
        $ok = @file_put_contents( $path, $binary );
    }
    if ( ! $ok ) return false;

    $url = trailingslashit( $upload['baseurl'] ) . 'swish-qr/' . $fname;
    $order->update_meta_data( $meta_key, esc_url_raw($url) );
    $order->save();

    return $url;
}

/** Back-compat function */
function swish_qr_code( $order_id, $swish_number = null ) {
    $opts = swishp_get_opts();
    return swish_qr_get_base64( $order_id, 300, $swish_number, $opts['format'], $opts['transparent'] === 'yes' ) ?: false;
}

/** Keep global in sync for external snippets */
add_action('init', function () {
    $settings = get_option('woocommerce_swish_privatpersoner_settings', array());
    if ( ! empty($settings['swish_number']) ) {
        $GLOBALS['swish'] = trim($settings['swish_number']);
    }
});

/** =========================================================================
 *  Shortcodes
 *  ====================================================================== */
add_shortcode('swish_qr', function( $atts ) {
    $opts = swishp_get_opts();
    $atts = shortcode_atts(array(
        'order_id' => '',
        'size'     => (string) $opts['size'],
        'mode'     => 'inline', // inline|file
        'class'    => '',
        'alt'      => 'Swish QR',
        'force'    => 'no',
        'format'   => $opts['format'],
    ), $atts, 'swish_qr');

    $order_id = absint($atts['order_id']);
    if ( ! $order_id ) {
        $order_id = absint( get_query_var('order-received') );
        if ( ! $order_id && isset($_GET['order_id']) ) $order_id = absint($_GET['order_id']);
        if ( ! $order_id && isset($_GET['key']) ) {
            $order_id = wc_get_order_id_by_order_key( sanitize_text_field( wp_unslash($_GET['key']) ) );
        }
    }
    if ( ! $order_id ) return '';

    $order = wc_get_order( $order_id );
    if ( ! $order ) return '';

    $force = strtolower($atts['force']) === 'yes';
    if ( ! $force && $order->get_payment_method() !== 'swish_privatpersoner' ) return '';

    $format = strtolower($atts['format']);
    if ( ! in_array($format, array('png','jpg','svg'), true ) ) $format = $opts['format'];

    $size = intval($atts['size']);
    $size = max( ($format === 'svg') ? 1 : 300, $size );

    $settings = get_option('woocommerce_swish_privatpersoner_settings', array());
    $swish_number = isset($settings['swish_number']) ? trim($settings['swish_number']) : '';

    $class = sanitize_html_class( $atts['class'] );
    $alt   = esc_attr( $atts['alt'] );
    $border= max(0, intval($opts['border_px']));
    $style = 'max-width:' . intval($size) . 'px;height:auto;border:' . $border . 'px solid #eee';

    if ( strtolower($atts['mode']) === 'file' ) {
        $url = swish_qr_get_url( $order_id, $size, $swish_number, $format, $opts['transparent'] === 'yes' );
        if ( ! $url ) return '';
        return sprintf('<img src="%s" alt="%s" class="%s" width="%d" height="%d" style="%s" />',
            esc_url( $url ), $alt, esc_attr( $class ), $size, $size, esc_attr($style)
        );
    } else {
        $b64 = swish_qr_get_base64( $order_id, $size, $swish_number, $format, $opts['transparent'] === 'yes' );
        if ( ! $b64 ) return '';
        $mime = swishp_mime_from_format( $format );
        return sprintf('<img src="data:%s;base64,%s" alt="%s" class="%s" width="%d" height="%d" style="%s" />',
            esc_attr( $mime ), esc_attr( $b64 ), $alt, esc_attr( $class ), $size, $size, esc_attr($style)
        );
    }
});

add_shortcode('swish_number', function() {
    $settings = get_option('woocommerce_swish_privatpersoner_settings', array());
    $num = isset($settings['swish_number']) ? $settings['swish_number'] : '';
    return esc_html( $num );
});

add_shortcode('swish_instruction', function() {
    $settings = get_option('woocommerce_swish_privatpersoner_settings', array());
    $html = isset($settings['instruction']) ? $settings['instruction'] : '';
    return wp_kses_post( $html );
});

/** Shortcodes usable in Woo emails (kept global intentionally) */
add_filter('woocommerce_mail_content', function( $content ){
    return do_shortcode( $content );
}, 9, 1);

/** =========================================================================
 *  Hide COD shipping when Swish selected
 *  ====================================================================== */
add_filter('woocommerce_package_rates', function( $rates, $package ) {
    $chosen = ( WC()->session ) ? WC()->session->get('chosen_payment_method') : '';
    if ( $chosen !== 'swish_privatpersoner' ) return $rates;

    foreach ( $rates as $rate_id => $rate ) {
        $label     = method_exists($rate,'get_label')     ? $rate->get_label()     : ( $rate->label     ?? '' );
        $method_id = method_exists($rate,'get_method_id') ? $rate->get_method_id() : ( $rate->method_id ?? '' );
        $id        = method_exists($rate,'get_id')        ? $rate->get_id()        : ( $rate->id        ?? '' );

        if (
            stripos($label, 'cod') !== false ||
            stripos($label, 'cash on delivery') !== false ||
            stripos($id, 'cod') !== false ||
            stripos($method_id, 'cod') !== false
        ) {
            unset($rates[$rate_id]);
        }
    }
    return $rates;
}, 10, 2);

/** Trigger shipping update when payment method changes */
add_action('wp_enqueue_scripts', function(){
    if ( is_checkout() && ! is_order_received_page() ) {
        $inline = "jQuery(function($){
            $(document.body).on('change','input[name=\"payment_method\"]',function(){
                $(document.body).trigger('update_checkout');
            });
        });";
        if ( wp_script_is('wc-checkout', 'registered') || wp_script_is('wc-checkout', 'enqueued') ) {
            wp_add_inline_script('wc-checkout', $inline);
        } else {
            wp_register_script('swish-privatpersoner-inline', '', array('jquery'), '1.0', true);
            wp_enqueue_script('swish-privatpersoner-inline');
            wp_add_inline_script('swish-privatpersoner-inline', $inline);
        }
    }
}, 20);

/** =========================================================================
 *  Fee/Discount when Swish is chosen
 *  ====================================================================== */
add_action('woocommerce_cart_calculate_fees', function( $cart ){
    if ( is_admin() && ! wp_doing_ajax() ) return;
    if ( ! $cart || ! WC()->session ) return;
    $chosen = WC()->session->get('chosen_payment_method');
    if ( $chosen !== 'swish_privatpersoner' ) return;

    $settings = get_option('woocommerce_swish_privatpersoner_settings', array());
    $mode  = $settings['adjustment_mode']  ?? 'none';
    $value = (float) ($settings['adjustment_value'] ?? 0);
    if ( $mode === 'none' || abs($value) < 0.00001 ) return;

    $label = $settings['adjustment_label'] ?? __('Swish adjustment', 'swish-privatpersoner');

    if ( $mode === 'percent' ) {
        $base   = (float) $cart->get_cart_contents_total();
        $amount = $base * ($value / 100.0);
    } else { // fixed
        $amount = $value;
    }

    if ( abs($amount) > 0.00001 ) {
        $cart->add_fee( $label, $amount, false );
    }
}, 20, 1);

/** =========================================================================
 *  Gutenberg blocks: Swish Number & Swish Instruction (dynamic)
 *  ====================================================================== */
add_action('init', function(){
    wp_register_script(
        'swish-privatpersoner-blocks',
        false,
        array('wp-blocks','wp-element','wp-i18n','wp-editor','wp-server-side-render'),
        '1.0',
        true
    );
    $js = <<<JS
( function(wp){
    const { registerBlockType } = wp.blocks;
    const { __ } = wp.i18n;
    const ServerSideRender = wp.serverSideRender;

    registerBlockType('swish-privatpersoner/number', {
        title: __('Swish Number','swish-privatpersoner'),
        icon: 'phone',
        category: 'widgets',
        edit: () => wp.element.createElement(ServerSideRender, { block: 'swish-privatpersoner/number' }),
        save: () => null
    });

    registerBlockType('swish-privatpersoner/instruction', {
        title: __('Swish Instruction','swish-privatpersoner'),
        icon: 'editor-paragraph',
        category: 'widgets',
        edit: () => wp.element.createElement(ServerSideRender, { block: 'swish-privatpersoner/instruction' }),
        save: () => null
    });
} )(window.wp);
JS;
    wp_add_inline_script('swish-privatpersoner-blocks', $js);

    register_block_type('swish-privatpersoner/number', array(
        'editor_script'  => 'swish-privatpersoner-blocks',
        'render_callback'=> function( $atts, $content ){
            $settings = get_option('woocommerce_swish_privatpersoner_settings', array());
            $num = isset($settings['swish_number']) ? $settings['swish_number'] : '';
            return $num ? '<span class="swish-number">'. esc_html($num) .'</span>' : '';
        },
    ));

    register_block_type('swish-privatpersoner/instruction', array(
        'editor_script'  => 'swish-privatpersoner-blocks',
        'render_callback'=> function( $atts, $content ){
            $settings = get_option('woocommerce_swish_privatpersoner_settings', array());
            $html = isset($settings['instruction']) ? $settings['instruction'] : '';
            return $html ? '<div class="swish-instruction">'. wp_kses_post( $html ) .'</div>' : '';
        },
    ));
});
