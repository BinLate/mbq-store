<?php
if (!defined('ABSPATH')) exit;

class MBQ_Email {

    const DELIVERY_CONTEXT_TTL = 172800; // 48 hours.
    const DELIVERY_POLL_INTERVAL = 300; // 5 minutes.
    const DELIVERY_CRON_HOOK = 'mbq_poll_order_delivery_email';
    const DELIVERY_RECOVERY_HOOK = 'mbq_recover_delivery_email_jobs';
    const DELIVERY_RECEIPT_PREFIX = '_mbq_delivery_email_sent_';
    const DELIVERY_PENDING_PREFIX = 'mbq_delivery_email_pending_';

    public static function init() {
        add_action(self::DELIVERY_CRON_HOOK, [__CLASS__, 'poll_delivery_notification']);
        add_action(self::DELIVERY_RECOVERY_HOOK, [__CLASS__, 'recover_delivery_notifications']);
        self::ensure_delivery_recovery_schedule();
    }

    private static function ensure_delivery_recovery_schedule() {
        if (!wp_next_scheduled(self::DELIVERY_RECOVERY_HOOK)) {
            wp_schedule_event(time() + self::DELIVERY_POLL_INTERVAL, 'hourly', self::DELIVERY_RECOVERY_HOOK);
        }
    }

    private static function delivery_context_option($order_id) {
        return 'mbq_delivery_email_ctx_' . md5((string) $order_id);
    }

    private static function delivery_lease_option($order_id) {
        return 'mbq_delivery_email_lease_' . md5((string) $order_id);
    }

    private static function delivery_pending_option($order_id) {
        return self::DELIVERY_PENDING_PREFIX . md5((string) $order_id);
    }

    private static function delivery_receipt_option($order_id) {
        return self::DELIVERY_RECEIPT_PREFIX . md5((string) $order_id);
    }

    /** Derive a purpose-specific encryption key from WordPress's auth salt. */
    private static function delivery_context_key() {
        if (!function_exists('wp_salt') || !function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
            return '';
        }
        $salt = (string) wp_salt('auth');
        if ($salt === '') {
            return '';
        }
        return hash_hmac('sha256', 'mbq-delivery-email-context-v1', $salt, true);
    }

    private static function encrypt_delivery_context(array $context, $order_id) {
        $key = self::delivery_context_key();
        if ($key === '' || !function_exists('random_bytes')) {
            return '';
        }
        try {
            $iv = random_bytes(12);
        } catch (Throwable $e) {
            return '';
        }
        $tag = '';
        $aad = 'mbq-delivery-email-v1:' . (string) $order_id;
        $plain = wp_json_encode($context);
        if (!is_string($plain)) {
            return '';
        }
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
        return is_string($cipher) && strlen($tag) === 16 ? base64_encode($iv . $tag . $cipher) : '';
    }

    private static function decrypt_delivery_context($encoded, $order_id) {
        $key = self::delivery_context_key();
        $raw = is_string($encoded) ? base64_decode($encoded, true) : false;
        if ($key === '' || !is_string($raw) || strlen($raw) < 29) {
            return null;
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt(
            $cipher,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            'mbq-delivery-email-v1:' . (string) $order_id
        );
        if (!is_string($plain)) {
            return null;
        }
        $context = json_decode($plain, true);
        return is_array($context) ? $context : null;
    }

    /** Accept only bounded, whole-number VND values from an order snapshot. */
    private static function order_amount($value) {
        if (is_int($value)) {
            $amount = $value;
        } elseif (is_string($value) && preg_match('/^(0|[1-9][0-9]{0,12})$/D', $value)) {
            $amount = (int) $value;
        } else {
            return null;
        }
        return $amount >= 0 && $amount <= 9999999999999 ? $amount : null;
    }

    /** Keep only order-time fields that are safe and useful in a receipt. */
    private static function normalize_order_summary($data) {
        if (!is_array($data)) {
            return [];
        }

        $summary = [];
        $name = isset($data['product_name']) && is_string($data['product_name'])
            ? trim(sanitize_text_field($data['product_name'])) : '';
        if ($name !== '' && strlen($name) <= 500) {
            $summary['product_name'] = $name;
        }
        if (isset($data['quantity']) && (is_int($data['quantity']) || (is_string($data['quantity']) && preg_match('/^[1-9][0-9]{0,2}$/D', $data['quantity'])))) {
            $quantity = (int) $data['quantity'];
            if ($quantity >= 1 && $quantity <= 100) {
                $summary['quantity'] = $quantity;
            }
        }

        $amount = array_key_exists('amount', $data) ? self::order_amount($data['amount']) : null;
        if ($amount !== null) {
            $summary['amount'] = $amount;
        }

        $base = array_key_exists('base_amount', $data) ? self::order_amount($data['base_amount']) : null;
        $discount_value = array_key_exists('promotion_discount_amount', $data)
            ? $data['promotion_discount_amount']
            : (!empty($data['pricing_available']) && array_key_exists('discount_amount', $data) ? $data['discount_amount'] : null);
        $discount = $discount_value !== null || array_key_exists('promotion_discount_amount', $data)
            ? self::order_amount($discount_value) : null;
        $has_code_field = array_key_exists('promotion_code', $data);
        $code_value = $has_code_field ? $data['promotion_code'] : null;
        $code = is_string($code_value) ? trim(sanitize_text_field($code_value)) : '';
        $valid_code = $has_code_field && ($code_value === null || (is_string($code_value)
            && strlen($code) <= 64 && !preg_match('/[\x00-\x1F\x7F]/', $code)));

        if ($base !== null && $discount !== null && $amount !== null
            && $base - $discount === $amount && $valid_code) {
            $summary['base_amount'] = $base;
            $summary['discount_amount'] = $discount;
            $summary['promotion_code'] = $code;
            $summary['pricing_available'] = true;
        }

        return $summary;
    }

    /**
     * Read the encrypted checkout snapshot only for its matching customer and
     * while its original delivery context is still valid.
     */
    private static function queued_order_summary($order_id, $email) {
        $context = self::decrypt_delivery_context(get_transient(self::delivery_context_option($order_id)), $order_id);
        if (!is_array($context) || empty($context['email']) || empty($context['expires_at'])
            || (int) $context['expires_at'] <= time()
            || strtolower((string) $context['email']) !== strtolower((string) $email)
            || !isset($context['order_summary']) || !is_array($context['order_summary'])) {
            return [];
        }
        return self::normalize_order_summary($context['order_summary']);
    }

    /** Merge the authenticated status response with matching order-time data. */
    private static function delivery_order_summary($email, $status_data, $order_id) {
        $status = self::normalize_order_summary($status_data);
        $queued = self::queued_order_summary($order_id, $email);
        $status_amount = isset($status['amount']) ? $status['amount'] : null;
        $queued_amount = isset($queued['amount']) ? $queued['amount'] : null;

        if ($queued && $queued_amount !== null && $status_amount !== null && $queued_amount === $status_amount) {
            // The status response is the current authenticated authority for
            // product name, quantity and payable amount; use queued data only
            // to supply the creation-time coupon breakdown.
            $summary = $queued;
            foreach (['product_name', 'quantity', 'amount'] as $field) {
                if (array_key_exists($field, $status)) {
                    $summary[$field] = $status[$field];
                }
            }
            return $summary;
        }

        if ($queued && $queued_amount !== null && $status_amount !== null && $queued_amount !== $status_amount) {
            unset($status['base_amount'], $status['discount_amount'], $status['promotion_code'], $status['pricing_available']);
        }

        // If the backend cannot confirm the same payable amount, discard the
        // stored price breakdown. Do not show stale or mismatched prices.
        return $status;
    }

    private static function money_label($amount) {
        return $amount === null ? 'Chưa có dữ liệu' : number_format($amount, 0, ',', '.') . 'đ';
    }

    /** Build a compact inline-styled summary suitable for HTML email clients. */
    private static function order_summary_html(array $summary) {
        $product = isset($summary['product_name']) ? esc_html($summary['product_name']) : 'Chưa có dữ liệu';
        $quantity = isset($summary['quantity']) ? (string) (int) $summary['quantity'] : 'Chưa có dữ liệu';
        $base = isset($summary['base_amount']) ? self::money_label($summary['base_amount']) : 'Chưa có dữ liệu';
        $code = !empty($summary['pricing_available'])
            ? (isset($summary['promotion_code']) && $summary['promotion_code'] !== '' ? esc_html($summary['promotion_code']) : 'Không áp dụng')
            : 'Chưa có dữ liệu';
        $discount = isset($summary['discount_amount']) ? self::money_label($summary['discount_amount']) : 'Chưa có dữ liệu';
        $amount = isset($summary['amount']) ? self::money_label($summary['amount']) : 'Chưa có dữ liệu';
        $rows = [
            ['Số lượng', esc_html($quantity)],
            ['Giá trước mã giảm giá', esc_html($base)],
            ['Mã giảm giá', $code],
            ['Đã giảm', esc_html($discount)],
            ['Thành tiền', esc_html($amount)],
        ];
        $html = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%; border-collapse:collapse; margin:16px 0; font-family:Arial,sans-serif; color:#333;">'
            . '<tr><td colspan="2" style="padding:10px 12px; background:#f4f8fa; font-size:16px; font-weight:bold;">Chi tiết đơn hàng</td></tr>'
            . '<tr><td colspan="2" style="padding:10px 12px; border-bottom:1px solid #e8edf0; font-size:14px; line-height:1.45;">'
            . '<span style="display:block; margin-bottom:4px; color:#667784; font-size:12px;">Sản phẩm</span>'
            . '<strong style="display:block; text-align:left; overflow-wrap:anywhere; word-break:break-word;">' . $product . '</strong></td></tr>';
        foreach ($rows as $index => $row) {
            $emphasis = $row[0] === 'Thành tiền';
            $style = 'padding:8px 12px; border-bottom:1px solid #e8edf0; font-size:14px; line-height:1.45;'
                . ($emphasis ? ' font-weight:bold; color:#174f76;' : '');
            $html .= '<tr><td style="' . $style . ' width:58%;">' . esc_html($row[0]) . '</td>'
                . '<td style="' . $style . ' text-align:right; word-break:break-word;">' . $row[1] . '</td></tr>';
        }
        return $html . '</table>';
    }

    /** Put the built-in purchase summary before the delivery CTA in custom mail. */
    private static function ensure_delivery_summary($body, $custom_body, $summary_html) {
        if (!is_string($body) || $body === '' || $summary_html === '') {
            return $body;
        }
        if (strpos((string) $custom_body, '{chitietdonhang}') !== false
            || (strpos((string) $custom_body, '{tensanpham}') !== false
                && strpos((string) $custom_body, '{soluong}') !== false
                && strpos((string) $custom_body, '{giagoc}') !== false
                && strpos((string) $custom_body, '{magiamgia}') !== false
                && strpos((string) $custom_body, '{sotiengiam}') !== false
                && strpos((string) $custom_body, '{thanhtien}') !== false)) {
            return $body;
        }

        if (preg_match('/<a\b[^>]*href=["\'][^"\']*(?:#order_id=|\?view=)[^"\']*["\'][^>]*>/i', $body, $match, PREG_OFFSET_CAPTURE)) {
            $cta_offset = $match[0][1];
            $cta_container = strrpos(substr($body, 0, $cta_offset), '<div');
            if ($cta_container !== false) {
                return substr($body, 0, $cta_container) . $summary_html . substr($body, $cta_container);
            }
            return substr($body, 0, $cta_offset) . $summary_html . substr($body, $cta_offset);
        }
        foreach (['</body>', '</html>'] as $closing_tag) {
            $closing_offset = stripos($body, $closing_tag);
            if ($closing_offset !== false) {
                return substr($body, 0, $closing_offset) . $summary_html . substr($body, $closing_offset);
            }
        }
        return $body . $summary_html;
    }

    /**
     * Store only an encrypted, expiring status-check context. Cron arguments
     * contain the opaque order ID only, never email or order access tokens.
     */
    public static function queue_delivery_notification($email, $order_data) {
        if (!is_array($order_data)) {
            return false;
        }
        $order_id = MBQ_API_Client::validate_order_id(isset($order_data['order_id']) ? $order_data['order_id'] : '');
        $email = sanitize_email((string) $email);
        $access_token = isset($order_data['access_token']) ? (string) $order_data['access_token'] : '';
        if ($order_id === '' || !is_email($email) || $access_token === '' || strlen($access_token) > 512 || preg_match('/[\x00-\x1F\x7F]/', $access_token)) {
            return false;
        }
        $context = [
            'email' => $email,
            'access_token' => $access_token,
            'expires_at' => time() + self::DELIVERY_CONTEXT_TTL,
            'order_summary' => self::normalize_order_summary($order_data),
        ];
        $encrypted = self::encrypt_delivery_context($context, $order_id);
        if ($encrypted === '') {
            return false;
        }
        // The transient TTL lets WordPress expire secrets even if a scheduled
        // poll is delayed or the site has no traffic when the context expires.
        $context_key = self::delivery_context_option($order_id);
        if (!set_transient($context_key, $encrypted, self::DELIVERY_CONTEXT_TTL)
            || get_transient($context_key) !== $encrypted) {
            delete_transient($context_key);
            error_log('[MBQ] Could not persist encrypted delivery-email context.');
            return false;
        }
        $pending_option = self::delivery_pending_option($order_id);
        update_option($pending_option, $order_id, false);
        if ((string) get_option($pending_option, '') !== $order_id) {
            delete_transient(self::delivery_context_option($order_id));
            error_log('[MBQ] Could not persist delivery-email recovery marker.');
            return false;
        }
        $scheduled = self::schedule_delivery_poll($order_id, 60);
        self::ensure_delivery_recovery_schedule();
        $recoverable = $scheduled || (bool) wp_next_scheduled(self::DELIVERY_RECOVERY_HOOK);
        if (!$recoverable) {
            error_log('[MBQ] Delivery-email queue persisted but no recovery schedule is available.');
        }
        return $recoverable;
    }

    private static function release_delivery_lease($order_id, $lease_value) {
        global $wpdb;
        $name = self::delivery_lease_option($order_id);
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            $name,
            (string) $lease_value
        ));
    }

    /** Atomic cross-request lease shared with browser-triggered email sends. */
    private static function acquire_delivery_lease($order_id, &$lease_value) {
        global $wpdb;
        $name = self::delivery_lease_option($order_id);
        $now = time();
        try {
            $lease_nonce = bin2hex(random_bytes(8));
        } catch (Throwable $e) {
            return false;
        }
        $lease_value = (string) ($now + 120) . '.' . $lease_nonce;
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            $name,
            $lease_value
        ));
        if ($inserted === 1) {
            wp_cache_delete($name, 'options');
            return true;
        }
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value NOT LIKE 'sent:v1:%' AND CAST(option_value AS UNSIGNED) < %d",
            $lease_value,
            $name,
            $now
        ));
        if ($updated === 1) {
            wp_cache_delete($name, 'options');
            return true;
        }
        return false;
    }

    /** Background poll; retries transient failures until the context expires. */
    public static function poll_delivery_notification($order_id) {
        $order_id = MBQ_API_Client::validate_order_id($order_id);
        if ($order_id === '') {
            return;
        }
        $option = self::delivery_context_option($order_id);
        $context = self::decrypt_delivery_context(get_transient($option), $order_id);
        if (!$context || empty($context['email']) || empty($context['access_token']) || empty($context['expires_at'])) {
            self::clear_delivery_context($order_id);
            // Auth-salt rotation or unsupported crypto fails closed. The
            // existing rate-limited resend flow remains the recovery path.
            error_log('[MBQ] Delivery email context unavailable; queued context discarded.');
            return;
        }
        if ((int) $context['expires_at'] <= time()) {
            self::clear_delivery_context($order_id);
            return;
        }

        $api = new MBQ_API_Client();
        $response = $api->get_order_status($order_id, $context['email'], $context['access_token']);
        if (!$response || isset($response['error'])) {
            self::schedule_delivery_retry($order_id);
            return;
        }
        $status = isset($response['status']) ? (string) $response['status'] : '';
        if ($status === 'DELIVERED' && !empty($response['delivery_token'])) {
            if (self::send_order_delivered($context['email'], '', $order_id, $response['delivery_token'], false, $response)) {
                self::clear_delivery_context($order_id);
                return;
            }
            self::schedule_delivery_retry($order_id);
            return;
        }
        if (in_array($status, ['CANCELLED', 'CANCELED', 'EXPIRED', 'FAILED'], true)) {
            self::clear_delivery_context($order_id);
            return;
        }
        self::schedule_delivery_retry($order_id);
    }

    private static function schedule_delivery_retry($order_id) {
        if (!self::schedule_delivery_poll($order_id, self::DELIVERY_POLL_INTERVAL)) {
            self::ensure_delivery_recovery_schedule();
            error_log('[MBQ] Delivery-email retry schedule failed; recovery sweep will retry.');
        }
    }

    private static function schedule_delivery_poll($order_id, $delay) {
        $args = [$order_id];
        if (wp_next_scheduled(self::DELIVERY_CRON_HOOK, $args)) {
            return true;
        }
        $scheduled = wp_schedule_single_event(time() + (int) $delay, self::DELIVERY_CRON_HOOK, $args);
        return $scheduled !== false && (bool) wp_next_scheduled(self::DELIVERY_CRON_HOOK, $args);
    }

    /** Recover missed single events from durable non-secret order markers. */
    public static function recover_delivery_notifications() {
        global $wpdb;
        $cursor_option = 'mbq_delivery_email_recovery_cursor';
        $cursor = (string) get_option($cursor_option, '');
        $like = method_exists($wpdb, 'esc_like')
            ? $wpdb->esc_like(self::DELIVERY_PENDING_PREFIX) . '%'
            : addcslashes(self::DELIVERY_PENDING_PREFIX, '_%\\') . '%';
        $query = "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s";
        $params = [$like];
        if ($cursor !== '') {
            $query .= ' AND option_name > %s';
            $params[] = $cursor;
        }
        $query .= ' ORDER BY option_name ASC LIMIT 100';
        $rows = $wpdb->get_results($wpdb->prepare($query, ...$params), ARRAY_A);
        if ($cursor !== '' && empty($rows)) {
            update_option($cursor_option, '', false);
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name ASC LIMIT 100",
                $like
            ), ARRAY_A);
        }
        if (!is_array($rows)) {
            return;
        }
        foreach ($rows as $row) {
            $order_id = MBQ_API_Client::validate_order_id(isset($row['option_value']) ? $row['option_value'] : '');
            if ($order_id === '') {
                delete_option((string) ($row['option_name'] ?? ''));
                continue;
            }
            if (get_transient(self::delivery_context_option($order_id)) === false) {
                delete_option(self::delivery_pending_option($order_id));
                continue;
            }
            self::schedule_delivery_poll($order_id, 60);
        }
        if (!empty($rows)) {
            update_option($cursor_option, (string) end($rows)['option_name'], false);
        }

    }

    private static function delivery_receipt_exists($order_id) {
        global $wpdb;
        $receipt = self::delivery_receipt_option($order_id);
        // Legacy transient receipt supports in-flight upgrades; clear local
        // caches so another PHP worker's successful send is observed.
        wp_cache_delete($receipt, 'transient');
        wp_cache_delete('_transient_' . $receipt, 'options');
        $stored = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            $receipt
        ));
        if (is_string($stored) && strpos($stored, 'sent:v1:') === 0) {
            return true;
        }
        if ($stored !== null && $stored !== false && is_numeric($stored)) {
            if ((int) $stored <= time() - DAY_IN_SECONDS) {
                delete_option($receipt);
                return false;
            }
            update_option($receipt, 'sent:v1:' . (int) $stored, false);
            return true;
        }
        if (get_transient($receipt)) {
            // Upgrade a still-live legacy receipt so it cannot become
            // resendable when the old 24-hour transient expires.
            add_option($receipt, 'sent:v1:' . time(), '', false);
            return true;
        }
        return $stored !== null && $stored !== false;
    }

    private static function persist_delivery_receipt($order_id) {
        $receipt = self::delivery_receipt_option($order_id);
        add_option($receipt, 'sent:v1:' . time(), '', false);
        if (!self::delivery_receipt_exists($order_id)) {
            return false;
        }
        set_transient($receipt, true, self::DELIVERY_CONTEXT_TTL);
        return true;
    }

    /** Mark the atomic lease as a durable sent receipt when receipt insert fails. */
    private static function persist_uncertain_sent_lease($order_id, $lease_value) {
        global $wpdb;
        $name = self::delivery_lease_option($order_id);
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            'sent:v1:uncertain',
            $name,
            (string) $lease_value
        ));
        if ($updated === 1) {
            wp_cache_delete($name, 'options');
            return true;
        }
        return false;
    }

    private static function clear_delivery_context($order_id) {
        delete_transient(self::delivery_context_option($order_id));
        delete_option(self::delivery_pending_option($order_id));
    }

    public static function option_keys($type) {
        $type = ($type === 'delivered') ? 'delivered' : 'created';
        return [
            'subject' => 'mbq_email_order_' . $type . '_subject',
            'body'    => 'mbq_email_order_' . $type . '_body',
        ];
    }

    public static function default_subject($type) {
        if ($type === 'delivered') {
            return '[MuaBanQuyen] Đơn hàng {madonhang} — Thanh toán thành công!';
        }
        return '[MuaBanQuyen] Đơn hàng {madonhang} — Chờ thanh toán';
    }

    public static function default_body($type) {
        if ($type === 'delivered') {
            $site = esc_url(home_url('/'));
            return '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #333;">'
                . '<h2 style="color: #2ecc71;">Thanh toán thành công!</h2>'
                . '<p>Xin chào {tenkhach},</p>'
                . '<p>Cảm ơn bạn đã thanh toán. Đơn hàng <strong>#{madonhang}</strong> của bạn đã được giao.</p>'
                . '{chitietdonhang}'
                . '<div style="text-align: center; margin: 18px 0;">'
                . '<a href="{linknhanhang}" style="background: #3498db; color: #ffffff; padding: 12px 25px; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 16px; display: inline-block;">👉 XEM SẢN PHẨM ĐÃ MUA</a>'
                . '</div>'
                . '<div style="background: #f8f9fa; color: #2c3e50; padding: 10px; border-radius: 4px; font-size: 13px;">'
                . 'Mở liên kết ở trên để xem sản phẩm đã mua.'
                . '</div>'
                . '<div style="margin-top: 14px; padding: 14px 16px; background: #fff5f5; border-radius: 8px; font-size: 14px; line-height: 1.55; color: #212529;">'
                . '<p style="margin: 0 0 8px; font-weight: 700; color: #c92a2a;">Thông tin liên hệ chính thức</p>'
                . '<p style="margin: 0 0 8px;">Bên mình chỉ có một website duy nhất là <a href="' . $site . '" style="color: #1864ab; font-weight: 700; text-decoration: underline;">MuaBanQuyen.Com</a>,</p>'
                . '<p style="margin: 0 0 8px;">Bot telegram mua hàng tự động giao hàng 24/7: <a href="https://t.me/MuaBanQuyen_bot" style="color: #1864ab; font-weight: 700; text-decoration: underline;">https://t.me/MuaBanQuyen_bot</a></p>'
                . '<p style="margin: 0;">Fanpage: <a href="https://www.facebook.com/muabanquyengiare" style="color: #1864ab; font-weight: 700; text-decoration: underline;">Mua Bản Quyền</a>, '
                . 'Zalo <a href="https://zalo.me/0834564901" style="color: #1864ab; font-weight: 700; text-decoration: underline;">0834564901</a>, '
                . 'Telegram <a href="http://t.me/BinLate207" style="color: #1864ab; font-weight: 700; text-decoration: underline;">@BinLate207</a></p>'
                . '</div>'
                . '<hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">'
                . '<p style="font-size: 12px; color: #777;">Trân trọng,<br>MuaBanQuyen Team</p>'
                . '</div>';
        }

        return '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #333;">'
            . '<h2 style="color: #2c3e50;">Đơn hàng của bạn đã được tạo</h2>'
            . '<p>Xin chào {tenkhach},</p>'
            . '<p>Cảm ơn bạn đã đặt hàng tại MuaBanQuyen. Đơn hàng <strong>#{madonhang}</strong> của bạn đang chờ thanh toán.</p>'
            . '<div style="background: #f9f9f9; padding: 15px; border-radius: 8px; margin: 20px 0;">'
            . '<h3 style="margin-top: 0; color: #e74c3c;">Vui lòng chuyển khoản</h3>'
            . '<ul style="list-style: none; padding-left: 0;">'
            . '<li>Ngân hàng: <strong>{nganhang}</strong></li>'
            . '<li>Số tài khoản: <strong>{sotaikhoan}</strong></li>'
            . '<li>Chủ tài khoản: <strong>{chutaikhoan}</strong></li>'
            . '<li>Số tiền: <strong>{sotien} VNĐ</strong></li>'
            . '<li>Nội dung chuyển khoản: <strong style="color: red; font-size: 16px;">{noidungck}</strong></li>'
            . '</ul>'
            . '<div style="text-align: center; margin-top: 15px;">'
            . '<p>Hoặc quét mã QR dưới đây bằng app Ngân hàng:</p>'
            . '<img src="{qr_url}" alt="Mã QR Thanh Toán" style="max-width: 200px; border: 1px solid #ddd; padding: 10px; border-radius: 8px;">'
            . '</div></div>'
            . '<p><strong>Lưu ý:</strong> Đơn hàng sẽ hết hạn sau {phuthethan} phút. Vui lòng thanh toán sớm để hệ thống giao hàng tự động.</p>'
            . '<p>Sau khi thanh toán thành công, bạn sẽ nhận được email thông báo chứa link nhận key sản phẩm.</p>'
            . '<hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">'
            . '<p style="font-size: 12px; color: #777;">Trân trọng,<br>MuaBanQuyen Team</p>'
            . '</div>';
    }

    public static function get_subject($type) {
        $keys = self::option_keys($type);
        $saved = get_option($keys['subject'], '');
        if (is_string($saved) && trim($saved) !== '') {
            return $saved;
        }
        return self::default_subject($type);
    }

    public static function get_body($type) {
        $keys = self::option_keys($type);
        $saved = get_option($keys['body'], '');
        if (is_string($saved) && trim($saved) !== '') {
            return $saved;
        }
        return self::default_body($type);
    }

    public static function replace_placeholders($text, array $map) {
        if ($text === '' || $text === null) {
            return '';
        }
        return strtr($text, $map);
    }

    public static function delivery_url_for_order($order_id, $delivery_token = '') {
        $order_id = MBQ_API_Client::validate_order_id($order_id);
        if ($order_id === '') {
            return '';
        }

        // A guest receipt URL carries the short-lived delivery bearer only in
        // the fragment, so it is not sent to the web server in the request.
        if ($delivery_token !== '' && $delivery_token !== null) {
            if (!is_string($delivery_token) || !preg_match('/^[A-Za-z0-9_-]{32,256}$/D', $delivery_token)) {
                return '';
            }
            return home_url('/nhan-hang/') . '#order_id=' . rawurlencode($order_id)
                . '&token=' . rawurlencode($delivery_token);
        }

        // Preserve the account-only destination for manual/account flows that
        // do not have a valid delivery token.
        $my_account_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : false;
        if (!$my_account_url) {
            $my_account_url = home_url('/my-account/');
        }
        $delivery_tab_url = function_exists('wc_get_endpoint_url')
            ? wc_get_endpoint_url('san-pham-da-mua', '', $my_account_url)
            : trailingslashit($my_account_url) . 'san-pham-da-mua/';
        return add_query_arg('view', $order_id, $delivery_tab_url);
    }

    /** Update the built-in legacy CTA and note in saved templates at render time. */
    private static function update_legacy_guest_delivery_copy($body, $delivery_url) {
        if (!is_string($body) || $body === '' || !is_string($delivery_url) || $delivery_url === '') {
            return $body;
        }

        $is_guest_link = strpos($delivery_url, '#order_id=') !== false;
        $delivery_href_marker = $is_guest_link ? '#order_id=' : '?view=';
        $body = preg_replace_callback(
            '/(<a\b(?=[^>]*href=["\'][^"\']*' . preg_quote($delivery_href_marker, '/') . ')[^>]*>)(.*?)(<\/a>)/is',
            static function ($matches) use ($is_guest_link) {
                $label_text = html_entity_decode(trim(preg_replace('/\s+/u', ' ', strip_tags($matches[2]))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $legacy_labels = [
                    '👉 XEM SẢN PHẨM TRONG TÀI KHOẢN',
                    'XEM SẢN PHẨM TRONG TÀI KHOẢN',
                ];
                if (!in_array($label_text, $legacy_labels, true)) {
                    return $matches[0];
                }
                $label = $is_guest_link ? '👉 XEM SẢN PHẨM ĐÃ MUA' : '👉 XEM SẢN PHẨM TRONG TÀI KHOẢN';
                return $matches[1] . $label . $matches[3];
            },
            $body
        );

        // Match the legacy copy by its text, not styling, so custom template
        // content remains untouched. Saved options are never rewritten.
        $legacy_note = '/(<div style="background: #f8f9fa; color: #2c3e50; padding: 10px; border-radius: 4px; font-size: 13px;">)(.*?)(<\/div>)/is';
        $note = $is_guest_link
            ? 'Mở liên kết an toàn ở trên để xem sản phẩm đã mua. Liên kết có hiệu lực tối đa 24 giờ kể từ khi giao hàng và không cần đăng nhập.'
            : 'Đăng nhập tài khoản đã mua để xem lại sản phẩm và License Key trong mục Sản phẩm đã mua.';
        return preg_replace_callback(
            $legacy_note,
            static function ($matches) use ($note) {
                $legacy_text = html_entity_decode(trim(preg_replace('/\s+/u', ' ', strip_tags($matches[2]))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $expected = '💡 Lưu ý: Bạn có thể xem lại thông tin sản phẩm và License Key bất cứ lúc nào tại trang Tài Khoản → Sản phẩm đã mua.';
                return $legacy_text === $expected ? $matches[1] . $note . $matches[3] : $matches[0];
            },
            $body,
            1
        );
    }

    public static function map_for_created($email, $name, $order_data) {
        $payment = isset($order_data['payment']) && is_array($order_data['payment']) ? $order_data['payment'] : [];
        $amount = isset($order_data['amount']) ? (float) $order_data['amount'] : 0;
        $summary = self::normalize_order_summary($order_data);
        $delivered_map = self::map_for_delivered($email, $name, isset($order_data['order_id']) ? $order_data['order_id'] : '', '', $summary);
        return [
            '{madonhang}'   => (string) ($order_data['order_id'] ?? ''),
            '{tenkhach}'    => $name ?: 'Quý khách',
            '{email}'       => (string) $email,
            '{sotien}'      => number_format($amount, 0, ',', '.'),
            '{tensanpham}' => $delivered_map['{tensanpham}'],
            '{soluong}' => $delivered_map['{soluong}'],
            '{giagoc}' => $delivered_map['{giagoc}'],
            '{magiamgia}' => $delivered_map['{magiamgia}'],
            '{sotiengiam}' => $delivered_map['{sotiengiam}'],
            '{thanhtien}' => $delivered_map['{thanhtien}'],
            '{chitietdonhang}' => $delivered_map['{chitietdonhang}'],
            '{linknhanhang}' => '',
            '{nganhang}'    => (string) ($payment['bank_name'] ?? ''),
            '{sotaikhoan}'  => (string) ($payment['account_number'] ?? ''),
            '{chutaikhoan}' => (string) ($payment['account_name'] ?? ''),
            '{noidungck}'   => (string) ($payment['memo'] ?? ''),
            '{qr_url}'      => (string) ($payment['qr_url'] ?? ''),
            '{phuthethan}'  => (string) ($order_data['reservation_minutes'] ?? 5),
        ];
    }

    public static function map_for_delivered($email, $name, $order_id, $delivery_url, $order_data = []) {
        $summary = self::normalize_order_summary($order_data);
        $product = isset($summary['product_name']) ? esc_html($summary['product_name']) : 'Chưa có dữ liệu';
        $quantity = isset($summary['quantity']) ? (string) (int) $summary['quantity'] : 'Chưa có dữ liệu';
        $base = isset($summary['base_amount']) ? self::money_label($summary['base_amount']) : 'Chưa có dữ liệu';
        $coupon = !empty($summary['pricing_available'])
            ? (isset($summary['promotion_code']) && $summary['promotion_code'] !== '' ? esc_html($summary['promotion_code']) : 'Không áp dụng')
            : 'Chưa có dữ liệu';
        $discount = isset($summary['discount_amount']) ? self::money_label($summary['discount_amount']) : 'Chưa có dữ liệu';
        $amount = isset($summary['amount']) ? self::money_label($summary['amount']) : 'Chưa có dữ liệu';
        $money = isset($summary['amount']) ? number_format($summary['amount'], 0, ',', '.') : 'Chưa có dữ liệu';
        return [
            '{madonhang}'    => (string) $order_id,
            '{tenkhach}'     => $name ?: 'Quý khách',
            '{email}'        => (string) $email,
            '{sotien}'       => $money,
            '{tensanpham}'   => $product,
            '{soluong}'      => esc_html($quantity),
            '{giagoc}'       => esc_html($base),
            '{magiamgia}'    => $coupon,
            '{sotiengiam}'   => esc_html($discount),
            '{thanhtien}'    => esc_html($amount),
            '{chitietdonhang}' => self::order_summary_html($summary),
            '{linknhanhang}' => (string) $delivery_url,
            '{nganhang}'     => '',
            '{sotaikhoan}'   => '',
            '{chutaikhoan}'  => '',
            '{noidungck}'    => '',
            '{qr_url}'       => '',
            '{phuthethan}'   => '',
        ];
    }

    public static function sample_map($type) {
        $delivery = self::delivery_url_for_order('MBQTESTORDER01');
        if ($type === 'delivered') {
            return self::map_for_delivered('admin@example.com', 'Quý khách Test', 'MBQTESTORDER01', $delivery, [
                'product_name' => 'Gemini Pro - 6 Months',
                'quantity' => 1,
                'base_amount' => 500000,
                'promotion_code' => 'SALE10',
                'promotion_discount_amount' => 50000,
                'amount' => 450000,
            ]);
        }
        return self::map_for_created('admin@example.com', 'Quý khách Test', [
            'order_id' => 'MBQTESTORDER01',
            'amount' => 99000,
            'reservation_minutes' => 5,
            'payment' => [
                'bank_name' => 'TIMO',
                'account_number' => '0834564901',
                'account_name' => 'HA MINH KHA',
                'memo' => 'MBQTESTORDER01',
                'qr_url' => 'https://img.vietqr.io/image/TIMO-0834564901-compact2.png?amount=99000&addInfo=MBQTESTORDER01',
            ],
        ]);
    }

    public static function sanitize_subject($subject) {
        return sanitize_text_field(wp_unslash($subject));
    }

    public static function sanitize_body($body) {
        $body = wp_unslash($body);
        $allowed = wp_kses_allowed_html('post');
        $allowed['img']['src'] = true;
        $allowed['img']['alt'] = true;
        $allowed['img']['style'] = true;
        $allowed['img']['width'] = true;
        $allowed['img']['height'] = true;
        foreach (['div', 'p', 'span', 'a', 'h2', 'h3', 'ul', 'li', 'strong', 'em', 'br', 'hr', 'table', 'tr', 'td', 'th'] as $tag) {
            if (!isset($allowed[$tag])) {
                $allowed[$tag] = [];
            }
            $allowed[$tag]['style'] = true;
            if ($tag === 'a') {
                $allowed[$tag]['href'] = true;
                $allowed[$tag]['target'] = true;
                $allowed[$tag]['rel'] = true;
            }
        }
        return wp_kses($body, $allowed);
    }

    public static function save_template($type, $subject, $body) {
        $type = ($type === 'delivered') ? 'delivered' : 'created';
        $keys = self::option_keys($type);
        update_option($keys['subject'], self::sanitize_subject($subject), false);
        update_option($keys['body'], self::sanitize_body($body), false);
        return true;
    }

    public static function send_welcome_email($user_id) {
        $user = get_userdata($user_id);
        if (!$user) return false;

        $subject = '[MuaBanQuyen] Tài khoản đã được tạo thành công';

        ob_start();
        include MBQ_STORE_DIR . 'templates/email-welcome.php';
        $body = ob_get_clean();

        $headers = array('Content-Type: text/html; charset=UTF-8');
        return wp_mail($user->user_email, $subject, $body, $headers);
    }

    public static function send_order_created($email, $name, $order_data) {
        if (get_option('mbq_enable_order_created_email', 'yes') !== 'yes') return false;
        if (empty($email)) return false;

        $map = self::map_for_created($email, $name, $order_data);
        $subject = self::replace_placeholders(self::get_subject('created'), $map);
        $custom_body = get_option(self::option_keys('created')['body'], '');

        if (is_string($custom_body) && trim($custom_body) !== '') {
            $body = self::replace_placeholders($custom_body, $map);
        } else {
            // Prefer placeholder default; fall back to PHP template for legacy parity.
            $body = self::replace_placeholders(self::default_body('created'), $map);
        }

        $headers = array('Content-Type: text/html; charset=UTF-8');
        return wp_mail($email, $subject, $body, $headers);
    }

    public static function send_order_delivered($email, $name, $order_id, $delivery_token, $force = false, $order_data = []) {
        if (get_option('mbq_enable_order_delivered_email', 'yes') !== 'yes') return false;
        if (empty($email)) return false;

        $order_id = MBQ_API_Client::validate_order_id($order_id);
        if ($order_id === '') return false;

        $delivery_url = self::delivery_url_for_order($order_id, $delivery_token);
        if ($delivery_url === '') return false;

        // Dedupe automatic sends only; manual resends pass $force = true.
        // Browser polling and the background worker can reach DELIVERED at
        // the same time. Claim the same atomic lease before checking receipts.
        $lease_value = '';
        if (!$force && !self::acquire_delivery_lease($order_id, $lease_value)) {
            return false;
        }
        if (!$force && self::delivery_receipt_exists($order_id)) {
            self::release_delivery_lease($order_id, $lease_value);
            return true;
        }

        $summary = self::delivery_order_summary($email, $order_data, $order_id);
        $map = self::map_for_delivered($email, $name, $order_id, $delivery_url, $summary);
        // A bearer receipt URL belongs only in the message body, never in the
        // subject where mail previews and notifications may expose it.
        $subject_map = $map;
        $subject_map['{linknhanhang}'] = '';
        $subject_map['{chitietdonhang}'] = '';
        $subject = self::replace_placeholders(self::get_subject('delivered'), $subject_map);
        $custom_body = get_option(self::option_keys('delivered')['body'], '');

        if (is_string($custom_body) && trim($custom_body) !== '') {
            $body = self::replace_placeholders($custom_body, $map);
            $body = self::ensure_delivery_summary($body, $custom_body, $map['{chitietdonhang}']);
        } else {
            // PHP template (includes contact block) when no custom option saved.
            $order_summary_html = $map['{chitietdonhang}'];
            ob_start();
            include MBQ_STORE_DIR . 'templates/email-order-delivered.php';
            $body = ob_get_clean();
        }
        $body = self::update_legacy_guest_delivery_copy($body, $delivery_url);

        $headers = array('Content-Type: text/html; charset=UTF-8');
        $sent = wp_mail($email, $subject, $body, $headers);

        $keep_lease = false;
        if ($sent && !$force && !self::persist_delivery_receipt($order_id)) {
            // wp_mail() accepted the message, so never retry it as an
            // automatic send just because the separate receipt insert failed.
            // Convert the already-acquired atomic lease into a durable sent
            // marker. Manual resend still bypasses this marker by design.
            $keep_lease = true;
            $sent_marker_persisted = self::persist_uncertain_sent_lease($order_id, $lease_value);
            error_log('[MBQ] Delivery email sent but dedupe receipt could not be persisted.');
            if (!$sent_marker_persisted) {
                error_log('[MBQ] Could not persist the fallback sent lease marker.');
            }
        }

        if (!$force && !$keep_lease) {
            self::release_delivery_lease($order_id, $lease_value);
        }

        return $sent;
    }

    /**
     * Test send to an address; never sets delivery-email-sent transient for real orders.
     */
    public static function send_test($type, $to_email) {
        $type = ($type === 'delivered') ? 'delivered' : 'created';
        if (empty($to_email) || !is_email($to_email)) {
            return new WP_Error('invalid_email', 'Email nhận test không hợp lệ.');
        }

        $map = self::sample_map($type);
        $subject_map = $map;
        if ($type === 'delivered') {
            $subject_map['{linknhanhang}'] = '';
            $subject_map['{chitietdonhang}'] = '';
        }
        $subject = '[TEST] ' . self::replace_placeholders(self::get_subject($type), $subject_map);
        $custom_body = get_option(self::option_keys($type)['body'], '');
        $body = self::replace_placeholders(self::get_body($type), $map);
        if ($type === 'delivered' && is_string($custom_body) && trim($custom_body) !== '') {
            $body = self::ensure_delivery_summary($body, $custom_body, $map['{chitietdonhang}']);
        }
        $headers = array('Content-Type: text/html; charset=UTF-8');
        $sent = wp_mail($to_email, $subject, $body, $headers);
        if (!$sent) {
            return new WP_Error('send_failed', 'Không gửi được email test. Kiểm tra cấu hình mail của WordPress.');
        }
        return true;
    }
}
