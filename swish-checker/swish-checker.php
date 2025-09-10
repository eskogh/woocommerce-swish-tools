<?php
/**
 * Plugin Name: Swish Checker for WooCommerce
 * Description: Upload/paste a bank transaction CSV export and auto-match pending WooCommerce orders by order number + amount. Lets you map CSV columns (auto-detected), preview, and apply updates.
 * Version:     1.0.1
 * Author:      Erik Skogh
 * License:     GPL-2.0+
 */

if (!defined('ABSPATH')) exit;

class WC_Swish_Checker {
    const MENU_SLUG = 'swish_check';
    const NONCE     = 'swish_check_nonce';
    const CAP       = 'manage_woocommerce'; // shop_manager/admin

    public function __construct() {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
    }

    public function menu() {
        add_submenu_page(
            'woocommerce',
            __('Swish payment checker', 'swish-checker'),
            __('Swish checker', 'swish-checker'),
            self::CAP,
            self::MENU_SLUG,
            [$this, 'page']
        );
    }

    public function enqueue($hook) {
        if ($hook !== 'woocommerce_page_' . self::MENU_SLUG) return;
        wp_enqueue_media();

        // Register/enqueue our tiny admin script + styles, then inline the contents
        wp_register_script('swish-checker-admin', '', ['jquery'], '1.0', true);
        wp_enqueue_script('swish-checker-admin');
        wp_add_inline_script('swish-checker-admin', $this->media_js());

        wp_register_style('swish-checker-admin', false, [], '1.0');
        wp_enqueue_style('swish-checker-admin');
        wp_add_inline_style('swish-checker-admin',
            '.swish-checker-table td, .swish-checker-table th {padding:6px;border-bottom:1px solid #eee;}
             .swish-badge{display:inline-block;padding:2px 6px;border-radius:3px;background:#eef;border:1px solid #ccd;}
             .swish-result-table td, .swish-result-table th {padding:6px;border-bottom:1px solid #eee;}'
        );
    }

    private function media_js() {
        return <<<JS
jQuery(function($){
  let frame;
  $('#swish-select-media').on('click', function(e){
    e.preventDefault();
    if (frame) { frame.open(); return; }
    frame = wp.media({
      title: 'Select CSV',
      button: { text: 'Use this CSV' },
      library: { type: ['text/plain','text/csv','application/vnd.ms-excel'] },
      multiple: false
    });
    frame.on('select', function(){
      const att = frame.state().get('selection').first().toJSON();
      $('#swish_attachment_id').val(att.id);
      $('#swish_attachment_title').text(att.filename || att.title);
    });
    frame.open();
  });
});
JS;
    }

    public function page() {
        if (!current_user_can(self::CAP)) {
            wp_die(__('Sorry, you are not allowed to access this page.', 'swish-checker'));
        }

        $action   = isset($_POST['swish_action']) ? sanitize_text_field($_POST['swish_action']) : '';
        $has_post = !empty($action) && check_admin_referer(self::NONCE);

        $raw_csv   = '';
        $delimiter = isset($_POST['delimiter']) ? (string) $_POST['delimiter'] : '';
        $dry_run   = isset($_POST['dry_run']) ? (bool)$_POST['dry_run'] : true;

        $mapping = [
            'date'   => isset($_POST['map_date'])   ? sanitize_text_field($_POST['map_date'])   : '',
            'amount' => isset($_POST['map_amount']) ? sanitize_text_field($_POST['map_amount']) : '',
            'order'  => isset($_POST['map_order'])  ? sanitize_text_field($_POST['map_order'])  : '',
        ];

        $parsed = [];
        $headers = [];
        $guessed = ['date'=>'','amount'=>'','order'=>''];
        $result_table = []; // for per-row outcome table
        $summary = null;    // for counts

        if ($has_post && in_array($action, ['parse','apply'], true)) {
            // 1) File upload
            if (!empty($_FILES['swish_csv']['tmp_name'])) {
                $raw = file_get_contents($_FILES['swish_csv']['tmp_name']);
                if ($raw !== false) $raw_csv = $raw;
            }

            // 2) Media library attachment ID (prefer local path, skip external URL fallback for safety)
            if (empty($raw_csv) && !empty($_POST['attachment_id'])) {
                $att_id = absint($_POST['attachment_id']);
                if ($att_id) {
                    $path = get_attached_file($att_id);
                    if ($path && file_exists($path)) {
                        $raw = file_get_contents($path);
                        if ($raw !== false) $raw_csv = $raw;
                    } else {
                        echo '<div class="notice notice-warning"><p>'.esc_html__('Could not read attachment from disk. Please re-upload or paste your CSV.', 'swish-checker').'</p></div>';
                    }
                }
            }

            // 3) Pasted CSV
            if (empty($raw_csv) && !empty($_POST['csv_paste'])) {
                $raw_csv = wp_unslash($_POST['csv_paste']);
            }

            // Normalize newlines & strip UTF-8 BOM
            $raw_csv = str_replace(["\r\n","\r"], "\n", (string)$raw_csv);
            $raw_csv = preg_replace('/^\xEF\xBB\xBF/', '', $raw_csv);

            if (empty($raw_csv)) {
                echo '<div class="notice notice-error"><p>'.esc_html__('No CSV content provided.', 'swish-checker').'</p></div>';
            } else {
                if (!$delimiter) $delimiter = $this->guess_delimiter($raw_csv);
                [$headers, $parsed] = $this->parse_csv($raw_csv, $delimiter);

                if (empty($headers) && !empty($parsed[0])) {
                    // fabricate headers col_1..N
                    $cols = count($parsed[0]);
                    for ($i=0; $i<$cols; $i++) $headers[$i] = 'col_'.($i+1);
                }

                // Auto-detect if not mapped yet
                $guessed = $this->auto_detect_columns($headers, $parsed);
                $mapping['date']   = $mapping['date']   ?: $guessed['date'];
                $mapping['amount'] = $mapping['amount'] ?: $guessed['amount'];
                $mapping['order']  = $mapping['order']  ?: $guessed['order'];

                if ($action === 'apply') {
                    $res = $this->process_rows($parsed, $headers, $mapping, $dry_run);
                    $summary = $res['summary'];
                    $result_table = $res['rows'];
                    $this->render_results_notice($summary, $dry_run);
                }
            }
        }

        $this->render_form($delimiter, $mapping, $headers, $parsed, $guessed, $dry_run);

        // Preview table if parsed
        if (!empty($parsed)) {
            $this->render_preview($headers, $parsed, $mapping);
        }
        // Results table if we applied
        if ($summary && !empty($result_table)) {
            $this->render_results_table($result_table);
        }
    }

    private function render_form($delimiter, $mapping, $headers, $parsed, $guessed, $dry_run) {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Swish payment checker', 'swish-checker'); ?></h1>
            <p><?php esc_html_e('Upload/select/paste your Swish CSV, map the columns (auto-detected if possible), preview matches, then apply to mark matching orders as Processing.', 'swish-checker'); ?></p>
            <?php
            // Optional currency heads-up if not SEK
            if (function_exists('get_woocommerce_currency')) {
                $cur = get_woocommerce_currency();
                if ($cur && strtoupper($cur) !== 'SEK') {
                    echo '<div class="notice notice-warning"><p>'.sprintf(esc_html__('Store currency is %s, not SEK. Make sure your CSV amounts are in the same currency.', 'swish-checker'), esc_html($cur)).'</p></div>';
                }
            }
            ?>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field(self::NONCE); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Upload CSV file', 'swish-checker'); ?></th>
                        <td>
                            <input type="file" name="swish_csv" accept=".csv,text/csv,text/plain" />
                            <p class="description"><?php esc_html_e('Or pick from Media Library:', 'swish-checker'); ?></p>
                            <input type="hidden" id="swish_attachment_id" name="attachment_id" value=""/>
                            <button id="swish-select-media" class="button"><?php esc_html_e('Select from Media Library', 'swish-checker'); ?></button>
                            <span id="swish_attachment_title" class="swish-badge" style="margin-left:8px;"></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Paste CSV', 'swish-checker'); ?></th>
                        <td>
                            <textarea name="csv_paste" rows="6" style="width:100%;" placeholder="date;name;message;amount&#10;2025-08-20;Anna Andersson;Order #12345;599,00"></textarea>
                            <p class="description"><?php esc_html_e('Use either file upload, media selection, or paste. If all three are provided, file upload wins, then media, then paste.', 'swish-checker'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Delimiter', 'swish-checker'); ?></th>
                        <td>
                            <select name="delimiter">
                                <?php
                                $delims = [','=>__('Comma ( , )','swish-checker'), ';'=>__('Semicolon ( ; )','swish-checker'), "\t"=>__('Tab ( \\t )','swish-checker')];
                                foreach ($delims as $k=>$label) {
                                    printf('<option value="%s"%s>%s</option>',
                                        esc_attr($k),
                                        selected($delimiter, $k, false),
                                        esc_html($label)
                                    );
                                }
                                ?>
                            </select>
                            <span class="description" style="margin-left:8px;"><?php esc_html_e('Auto-guessed if left blank.', 'swish-checker'); ?></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Column mapping', 'swish-checker'); ?></th>
                        <td>
                            <?php
                            $opts = [''=>__('— Select column —','swish-checker')];
                            foreach ($headers as $idx=>$h) {
                                $label = $h !== '' ? $h : 'col_'.($idx+1);
                                $opts[(string)$idx] = $label;
                            }
                            $this->mapping_dropdown('map_date',   $opts, $mapping['date'],   __('Date','swish-checker'), $guessed['date']);
                            $this->mapping_dropdown('map_amount', $opts, $mapping['amount'], __('Amount','swish-checker'), $guessed['amount']);
                            $this->mapping_dropdown('map_order',  $opts, $mapping['order'],  __('Order number / message','swish-checker'), $guessed['order']);
                            ?>
                            <p class="description">
                                <?php esc_html_e('Auto-detection checks common Swedish/English headers (datum, belopp, summa, meddelande, order) and inspects sample values.', 'swish-checker'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Dry run', 'swish-checker'); ?></th>
                        <td>
                            <label><input type="checkbox" name="dry_run" value="1" <?php checked($dry_run, true); ?> /> <?php esc_html_e('Preview only (do not update orders).', 'swish-checker'); ?></label>
                        </td>
                    </tr>
                </table>

                <p class="submit">
                    <button class="button" name="swish_action" value="parse"><?php esc_html_e('Parse / Preview', 'swish-checker'); ?></button>
                    <button class="button button-primary" name="swish_action" value="apply"><?php esc_html_e('Apply (update matching orders)', 'swish-checker'); ?></button>
                </p>
            </form>
        </div>
        <?php
    }

    private function mapping_dropdown($name, $options, $selected, $label, $guessed='') {
        printf('<div style="margin:6px 0;"><label style="min-width:160px;display:inline-block;"><strong>%s</strong></label> ', esc_html($label));
        printf('<select name="%s">', esc_attr($name));
        foreach ($options as $val=>$text) {
            printf('<option value="%s"%s>%s</option>',
                esc_attr($val),
                selected((string)$selected, (string)$val, false),
                esc_html($text)
            );
        }
        echo '</select>';
        if ($guessed !== '' && $selected === '') {
            $gtext = isset($options[$guessed]) ? $options[$guessed] : $guessed;
            echo ' <span class="description">'.esc_html__('(guessed)','swish-checker').': <code>'.esc_html($gtext).'</code></span>';
        }
        echo '</div>';
    }

    private function render_preview($headers, $rows, $mapping) {
        echo '<h2>'.esc_html__('Preview (first 25 rows)', 'swish-checker').'</h2>';
        echo '<table class="widefat striped swish-checker-table"><thead><tr>';
        foreach ($headers as $h) {
            echo '<th>'.esc_html($h ?: 'col').'</th>';
        }
        echo '<th>'.esc_html__('Parsed Date','swish-checker').'</th>';
        echo '<th>'.esc_html__('Parsed Amount','swish-checker').'</th>';
        echo '<th>'.esc_html__('Parsed Order #','swish-checker').'</th>';
        echo '</tr></thead><tbody>';
        $max = min(25, count($rows));
        for ($i=0; $i<$max; $i++) {
            $r = $rows[$i];
            echo '<tr>';
            foreach ($r as $cell) echo '<td>'.esc_html($cell).'</td>';
            [$date,$amt,$ord] = $this->extract_mapped($r, $mapping);
            echo '<td>'.esc_html($date ?: '').'</td>';
            echo '<td>'.esc_html($amt !== null ? wc_price($amt) : '').'</td>';
            echo '<td>'.esc_html($ord ?: '').'</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    private function render_results_notice($summary, $dry_run) {
        $rows    = intval($summary['rows']);
        $matched = intval($summary['matched']);
        $updated = intval($summary['updated']);
        $skipped = intval($summary['skipped']);

        $msg = $dry_run
            ? sprintf(__('Dry run: %d rows parsed, %d matched, %d would update, %d skipped.', 'swish-checker'), $rows, $matched, $updated, $skipped)
            : sprintf(__('Applied: %d rows parsed, %d matched, %d updated, %d skipped.', 'swish-checker'), $rows, $matched, $updated, $skipped);

        $reasons = $summary['skip_reasons'];
        $detail  = array();
        foreach ($reasons as $k=>$v) {
            if ($v > 0) $detail[] = sprintf('%s: %d', $this->reason_label($k), $v);
        }
        $detail_str = $detail ? ' ' . sprintf(__('(Skipped breakdown: %s)', 'swish-checker'), implode(', ', array_map('esc_html', $detail))) : '';

        $class = $dry_run ? 'notice-info' : 'notice-success';
        echo '<div class="notice '.$class.'"><p>'.esc_html($msg).$detail_str.'</p></div>';
    }

    private function render_results_table($rows) {
        echo '<h2>'.esc_html__('Results', 'swish-checker').'</h2>';
        echo '<table class="widefat striped swish-result-table"><thead><tr>';
        echo '<th>'.esc_html__('Parsed Date','swish-checker').'</th>';
        echo '<th>'.esc_html__('Parsed Amount','swish-checker').'</th>';
        echo '<th>'.esc_html__('Parsed Order #','swish-checker').'</th>';
        echo '<th>'.esc_html__('Order ID','swish-checker').'</th>';
        echo '<th>'.esc_html__('Action','swish-checker').'</th>';
        echo '<th>'.esc_html__('Reason','swish-checker').'</th>';
        echo '</tr></thead><tbody>';
        foreach ($rows as $r) {
            echo '<tr>';
            echo '<td>'.esc_html($r['date']).'</td>';
            echo '<td>'.esc_html($r['amount_fmt']).'</td>';
            echo '<td>'.esc_html($r['order_csv']).'</td>';
            echo '<td>'.esc_html($r['order_id'] ?: '').'</td>';
            echo '<td>'.esc_html($r['action']).'</td>';
            echo '<td>'.esc_html($r['reason']).'</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    private function reason_label($code) {
        $map = [
            'no_order_number' => __('no order number', 'swish-checker'),
            'amount_parse_fail' => __('amount parse failed', 'swish-checker'),
            'order_not_found' => __('order not found', 'swish-checker'),
            'status_not_allowed' => __('status not allowed', 'swish-checker'),
            'amount_rule_failed' => __('amount rule failed', 'swish-checker'),
        ];
        return isset($map[$code]) ? $map[$code] : $code;
    }

    /* ---------- Core logic ---------- */

    private function guess_delimiter($raw) {
        $sample = substr($raw, 0, 5000);
        $candidates = [','=>0, ';'=>0, "\t"=>0];
        // count per-line consistency
        $lines = array_slice(explode("\n", $sample), 0, 20);
        foreach ($lines as $line) {
            $candidates[','] += substr_count($line, ',');
            $candidates[';'] += substr_count($line, ';');
            $candidates["\t"] += substr_count($line, "\t");
        }
        arsort($candidates);
        return key($candidates);
    }

    private function parse_csv($raw, $delimiter) {
        $lines = explode("\n", trim($raw));
        $rows = [];
        foreach ($lines as $line) {
            if ($line === '') continue;
            $rows[] = str_getcsv($line, $delimiter);
        }
        if (empty($rows)) return [[],[]];

        // Detect header row by keywords
        $first = $rows[0];
        $has_header = false;
        $joined = strtolower(implode(' ', $first));
        $kw = ['date','datum','amount','belopp','sum','summa','message','meddelande','order','ordernummer','reference','ref'];
        foreach ($kw as $k) {
            if (strpos($joined, $k) !== false) { $has_header = true; break; }
        }

        if ($has_header) {
            $headers = array_map(function($h){
                // strip BOM on header cell just in case
                $h = preg_replace('/^\xEF\xBB\xBF/', '', $h);
                return trim($h);
            }, $first);
            array_shift($rows);
        } else {
            $headers = [];
        }
        return [$headers, $rows];
    }

    private function auto_detect_columns($headers, $rows) {
        $n = min(50, count($rows));
        $cols = !empty($headers) ? count($headers) : (isset($rows[0]) ? count($rows[0]) : 0);
        $score = [
            'date' => array_fill(0, $cols, 0),
            'amount' => array_fill(0, $cols, 0),
            'order' => array_fill(0, $cols, 0),
        ];

        $header_map = [];
        foreach ($headers as $i=>$h) {
            $hl = strtolower(trim($h));
            $header_map[$i] = $hl;
        }

        for ($i=0; $i<$n; $i++) {
            $row = $rows[$i];
            for ($c=0; $c<count($row); $c++) {
                $v = trim($row[$c]);

                // Date: parseable by strtotime, looks like date
                $is_date = $this->looks_like_date($v);
                if ($is_date) $score['date'][$c]++;

                // Amount: robust parse; numeric > 0
                $amt = $this->parse_amount($v);
                if ($amt !== null && $amt > 0) $score['amount'][$c]++;

                // Order: contains digits; more digits, higher score
                $digits = preg_replace('/\D+/', '', $v);
                if (strlen($digits) >= 4) $score['order'][$c] += min(5, (int)floor(strlen($digits)/2));
            }
        }

        // Header keyword boosts
        foreach ($header_map as $i=>$hl) {
            if (preg_match('/\b(date|datum)\b/', $hl)) $score['date'][$i] += 5;
            if (preg_match('/\b(amount|belopp|sum|summa)\b/', $hl)) $score['amount'][$i] += 5;
            if (preg_match('/\b(order|ordernummer|message|meddelande|ref|reference)\b/', $hl)) $score['order'][$i] += 5;
        }

        $pick = function($arr){ $idx = array_keys($arr, max($arr)); return (string)($idx ? $idx[0] : ''); };

        return [
            'date'   => $cols ? $pick($score['date'])   : '',
            'amount' => $cols ? $pick($score['amount']) : '',
            'order'  => $cols ? $pick($score['order'])  : '',
        ];
    }

    private function looks_like_date($v) {
        if ($v === '') return false;
        $ts = strtotime($this->normalize_swedish_months($v));
        return $ts !== false;
    }

    private function normalize_swedish_months($s) {
        $map = [
            'januari'=>'january','februari'=>'february','mars'=>'march','april'=>'april','maj'=>'may','juni'=>'june','juli'=>'july',
            'augusti'=>'august','september'=>'september','oktober'=>'october','november'=>'november','december'=>'december'
        ];
        $l = strtolower($s);
        return strtr($l, $map);
    }

    private function parse_amount($v) {
        if ($v === '') return null;
        $s = trim($v);
        // Remove currency names/symbols and non-breaking spaces, normalize spaces
        $s = str_replace(['kr','KR','SEK','sek', "\xC2\xA0"], '', $s);
        $s = preg_replace('/\s+/', '', $s);

        // Determine last separator as decimal
        $lastComma = strrpos($s, ',');
        $lastDot   = strrpos($s, '.');

        if ($lastComma === false && $lastDot === false) {
            // pure integer
            $s = preg_replace('/[^\d\-]/', '', $s);
            return ($s === '' || $s === '-' ? null : (float)$s);
        }

        $decPos  = max($lastComma !== false ? $lastComma : -1, $lastDot !== false ? $lastDot : -1);
        $digits  = preg_replace('/[^\d\-]/', '', $s);
        if ($digits === '' || $digits === '-') return null;

        // Count how many numeric chars are after last separator in original string
        $after = substr($s, $decPos + 1);
        $decimals = strlen(preg_replace('/\D+/', '', $after));
        if ($decPos === -1 || $decimals === 0) {
            return (float)$digits;
        }

        // Insert dot before last $decimals digits
        $intPart  = substr($digits, 0, -$decimals);
        $fracPart = substr($digits, -$decimals);
        if ($intPart === '' || $intPart === '-') $intPart .= '0';
        return (float)($intPart . '.' . $fracPart);
    }

    private function extract_mapped($row, $mapping) {
        $get = function($key) use ($mapping, $row) {
            if ($mapping[$key] === '' || !isset($row[(int)$mapping[$key]])) return '';
            return trim((string)$row[(int)$mapping[$key]]);
        };

        $date_raw = $get('date');
        $amt_raw  = $get('amount');
        $ord_raw  = $get('order');

        $date = '';
        if ($date_raw !== '') {
            $ts = strtotime($this->normalize_swedish_months($date_raw));
            if ($ts !== false) $date = date('Y-m-d', $ts);
        }

        $amt = $amt_raw !== '' ? $this->parse_amount($amt_raw) : null;
        $ord = $ord_raw !== '' ? preg_replace('/\D+/', '', $ord_raw) : '';

        return [$date, $amt, $ord];
    }

    private function process_rows($rows, $headers, $mapping, $dry_run) {
        $summary = [
            'rows' => count($rows),
            'matched' => 0,
            'updated' => 0,
            'skipped' => 0,
            'skip_reasons' => [
                'no_order_number' => 0,
                'amount_parse_fail' => 0,
                'order_not_found' => 0,
                'status_not_allowed' => 0,
                'amount_rule_failed' => 0,
            ],
        ];

        $results = [];

        foreach ($rows as $row) {
            [$date, $amt, $ord] = $this->extract_mapped($row, $mapping);

            $reason = '';
            $order  = null;
            $action = 'skipped';

            if ($ord === '') {
                $summary['skipped']++;
                $summary['skip_reasons']['no_order_number']++;
                $results[] = $this->result_row($date, $amt, $ord, 0, $action, 'no order number');
                continue;
            }
            if ($amt === null) {
                $summary['skipped']++;
                $summary['skip_reasons']['amount_parse_fail']++;
                $results[] = $this->result_row($date, $amt, $ord, 0, $action, 'amount parse failed');
                continue;
            }

            $order = $this->find_order($ord);
            if (!$order) {
                $summary['skipped']++;
                $summary['skip_reasons']['order_not_found']++;
                $results[] = $this->result_row($date, $amt, $ord, 0, $action, 'order not found');
                continue;
            }

            $summary['matched']++;

            $total  = (float)$order->get_total();
            $status = $order->get_status();
            $eligible = in_array($status, ['pending','cancelled'], true);
            $eligible = apply_filters('swish_checker_is_eligible', $eligible, $order, $date, $amt, $row);

            if (!$eligible) {
                $summary['skipped']++;
                $summary['skip_reasons']['status_not_allowed']++;
                $results[] = $this->result_row($date, $amt, $ord, $order->get_id(), $action, 'status not allowed');
                continue;
            }

            // Amount rule (>= by default)
            $ok_amount = ($amt + 0.0001 >= $total);
            $ok_amount = apply_filters('swish_checker_amount_rule', $ok_amount, $amt, $total, $order, $row);

            if (!$ok_amount) {
                $summary['skipped']++;
                $summary['skip_reasons']['amount_rule_failed']++;
                $results[] = $this->result_row($date, $amt, $ord, $order->get_id(), $action, 'amount rule failed');
                continue;
            }

            // Update: set to processing + meta + order note
            if (!$dry_run) {
                $order->update_status('processing', __('Matched by Swish CSV', 'swish-checker'));
                if ($date) $order->update_meta_data('_swish_payment_date', $date);
                $order->update_meta_data('_swish_payment_amount', $amt);
                $order->add_order_note(sprintf(
                    __('Swish Checker: CSV matched (amount %1$s%2$s).', 'swish-checker'),
                    wc_price($amt),
                    $date ? ' ' . sprintf(__('on %s', 'swish-checker'), esc_html($date)) : ''
                ));
                $order->save();
            }

            $summary['updated']++;
            $action = $dry_run ? 'would update' : 'updated';
            $results[] = $this->result_row($date, $amt, $ord, $order->get_id(), $action, '');
        }

        return ['summary'=>$summary, 'rows'=>$results];
    }

    private function result_row($date, $amt, $ord_csv, $order_id, $action, $reason) {
        return [
            'date' => $date ?: '',
            'amount_fmt' => ($amt !== null ? wc_price($amt) : ''),
            'order_csv' => $ord_csv ?: '',
            'order_id' => $order_id,
            'action' => $action,
            'reason' => $reason,
        ];
    }

    private function find_order($order_number) {
        // 1) Try as native order ID
        $oid = absint($order_number);
        if ($oid) {
            $o = wc_get_order($oid);
            if ($o) return $o;
        }
        // 2) Try Alg Custom Order Numbers
        global $wpdb;
        $post_id = $wpdb->get_var(
            $wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
                '_alg_wc_custom_order_number', $order_number
            )
        );
        if ($post_id) {
            $o = wc_get_order($post_id);
            if ($o) return $o;
        }
        return null;
    }
}

new WC_Swish_Checker();
