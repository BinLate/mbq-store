<?php
if (!defined('ABSPATH')) exit;

class MBQ_Email {

    public static function init() {
        // Static helpers only; AJAX registered in MBQ_Ajax.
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
                . '<div style="text-align: center; margin: 18px 0;">'
                . '<a href="{linknhanhang}" style="background: #3498db; color: #ffffff; padding: 12px 25px; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 16px; display: inline-block;">👉 XEM SẢN PHẨM TRONG TÀI KHOẢN</a>'
                . '</div>'
                . '<div style="background: #f8f9fa; color: #2c3e50; padding: 10px; border-radius: 4px; font-size: 13px;">'
                . '💡 <strong>Lưu ý:</strong> Bạn có thể xem lại thông tin sản phẩm và License Key bất cứ lúc nào tại trang <strong>Tài Khoản → Sản phẩm đã mua</strong>.'
                . '</div>'
                . '<div style="margin-top: 14px; padding: 14px 16px; background: #fff5f5; border-left: 4px solid #e03131; border-radius: 0 8px 8px 0; font-size: 14px; line-height: 1.55; color: #212529;">'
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

    public static function delivery_url_for_order($order_id) {
        $my_account_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : false;
        if (!$my_account_url) {
            $my_account_url = home_url('/my-account/');
        }
        $delivery_tab_url = function_exists('wc_get_endpoint_url')
            ? wc_get_endpoint_url('san-pham-da-mua', '', $my_account_url)
            : trailingslashit($my_account_url) . 'san-pham-da-mua/';
        return add_query_arg('view', $order_id, $delivery_tab_url);
    }

    public static function map_for_created($email, $name, $order_data) {
        $payment = isset($order_data['payment']) && is_array($order_data['payment']) ? $order_data['payment'] : [];
        $amount = isset($order_data['amount']) ? (float) $order_data['amount'] : 0;
        return [
            '{madonhang}'   => (string) ($order_data['order_id'] ?? ''),
            '{tenkhach}'    => $name ?: 'Quý khách',
            '{email}'       => (string) $email,
            '{sotien}'      => number_format($amount, 0, ',', '.'),
            '{linknhanhang}' => '',
            '{nganhang}'    => (string) ($payment['bank_name'] ?? ''),
            '{sotaikhoan}'  => (string) ($payment['account_number'] ?? ''),
            '{chutaikhoan}' => (string) ($payment['account_name'] ?? ''),
            '{noidungck}'   => (string) ($payment['memo'] ?? ''),
            '{qr_url}'      => (string) ($payment['qr_url'] ?? ''),
            '{phuthethan}'  => (string) ($order_data['reservation_minutes'] ?? 5),
        ];
    }

    public static function map_for_delivered($email, $name, $order_id, $delivery_url) {
        return [
            '{madonhang}'    => (string) $order_id,
            '{tenkhach}'     => $name ?: 'Quý khách',
            '{email}'        => (string) $email,
            '{sotien}'       => '',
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
            return self::map_for_delivered('admin@example.com', 'Quý khách Test', 'MBQTESTORDER01', $delivery);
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

    public static function send_order_delivered($email, $name, $order_id, $delivery_token, $force = false) {
        if (get_option('mbq_enable_order_delivered_email', 'yes') !== 'yes') return false;
        if (empty($email)) return false;

        // Dedupe automatic sends only; manual resends pass $force = true.
        $transient_key = '_mbq_delivery_email_sent_' . md5($order_id);
        if (!$force && get_transient($transient_key)) {
            return true;
        }

        $delivery_url = self::delivery_url_for_order($order_id);
        $map = self::map_for_delivered($email, $name, $order_id, $delivery_url);
        $subject = self::replace_placeholders(self::get_subject('delivered'), $map);
        $custom_body = get_option(self::option_keys('delivered')['body'], '');

        if (is_string($custom_body) && trim($custom_body) !== '') {
            $body = self::replace_placeholders($custom_body, $map);
        } else {
            // PHP template (includes contact block) when no custom option saved.
            ob_start();
            include MBQ_STORE_DIR . 'templates/email-order-delivered.php';
            $body = ob_get_clean();
        }

        $headers = array('Content-Type: text/html; charset=UTF-8');
        $sent = wp_mail($email, $subject, $body, $headers);

        if ($sent && !$force) {
            set_transient($transient_key, true, 24 * HOUR_IN_SECONDS);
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
        $subject = '[TEST] ' . self::replace_placeholders(self::get_subject($type), $map);
        $body = self::replace_placeholders(self::get_body($type), $map);
        $headers = array('Content-Type: text/html; charset=UTF-8');
        $sent = wp_mail($to_email, $subject, $body, $headers);
        if (!$sent) {
            return new WP_Error('send_failed', 'Không gửi được email test. Kiểm tra cấu hình mail của WordPress.');
        }
        return true;
    }
}
