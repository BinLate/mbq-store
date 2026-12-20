<?php
if (!defined('ABSPATH')) exit;

class MBQ_Ajax {
    public static function init() {
        // Auth
        add_action('wp_ajax_nopriv_mbq_login', [__CLASS__, 'handle_login']);
        add_action('wp_ajax_nopriv_mbq_register', [__CLASS__, 'handle_register']);
        
        // Orders
        add_action('wp_ajax_mbq_create_order', [__CLASS__, 'create_order']);
        add_action('wp_ajax_nopriv_mbq_create_order', [__CLASS__, 'create_order']);
        add_action('wp_ajax_mbq_quote_promotion', [__CLASS__, 'quote_promotion']);
        add_action('wp_ajax_nopriv_mbq_quote_promotion', [__CLASS__, 'quote_promotion']);
        
        add_action('wp_ajax_mbq_check_order', [__CLASS__, 'check_order']);
        add_action('wp_ajax_nopriv_mbq_check_order', [__CLASS__, 'check_order']);
        
        // Stock pre-check before opening the checkout popup
        add_action('wp_ajax_mbq_check_stock', [__CLASS__, 'check_stock']);
        add_action('wp_ajax_nopriv_mbq_check_stock', [__CLASS__, 'check_stock']);
        
        add_action('wp_ajax_mbq_cancel_order', [__CLASS__, 'cancel_order']);
        add_action('wp_ajax_nopriv_mbq_cancel_order', [__CLASS__, 'cancel_order']);
        add_action('wp_ajax_mbq_resend_delivery', [__CLASS__, 'resend_delivery']);
        add_action('wp_ajax_nopriv_mbq_resend_delivery', [__CLASS__, 'resend_delivery']);
        
        // Nonce generator
        add_action('wp_ajax_mbq_get_nonce', [__CLASS__, 'get_nonce']);
        add_action('wp_ajax_nopriv_mbq_get_nonce', [__CLASS__, 'get_nonce']);

        // Admin email templates
        add_action('wp_ajax_mbq_save_email_template', [__CLASS__, 'save_email_template']);
        add_action('wp_ajax_mbq_test_store_email', [__CLASS__, 'test_store_email']);
    }

    public static function get_nonce() {
        wp_send_json_success([
            'nonce' => wp_create_nonce('mbq_store_action')
        ]);
    }

    private static function check_nonce() {
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'mbq_store_action')) {
            wp_send_json_error([
                'message' => 'Lỗi bảo mật (Invalid Nonce). Vui lòng tải lại trang.',
                'nonce_error' => true
            ]);
        }
    }

    /**
     * Honeypot + human-time-trap heuristics shared by public endpoints.
     */
    private static function bot_check() {
        $form_ts  = isset($_POST['form_ts']) ? sanitize_text_field(wp_unslash($_POST['form_ts'])) : '';
        $honeypot = isset($_POST['website']) ? wp_unslash($_POST['website']) : '';
        return MBQ_Rate_Limit::looks_like_bot($form_ts, $honeypot);
    }

    /**
     * Rate-limit guard; terminates with a JSON error when the bucket is full.
     *
     * @param string $bucket  Logical action name.
     * @param int    $max     Allowed hits per window.
     * @param int    $window  Window length in seconds.
     * @param string $message Custom block message.
     * @param string $shard   Optional extra dimension (e.g. hashed email).
     */
    private static function rate_gate($bucket, $max, $window, $message = '', $shard = '') {
        if (!MBQ_Rate_Limit::hit($bucket, $max, $window, $shard)) {
            wp_send_json_error(['message' => MBQ_Rate_Limit::blocked_message($message)]);
        }
    }

    public static function handle_login() {
        self::check_nonce();

        // Wordfence owns login throttling through the native authentication hooks.
        $username = isset($_POST['username']) ? wp_unslash($_POST['username']) : '';
        $password = isset($_POST['password']) ? wp_unslash($_POST['password']) : '';
        
        if (empty($username) || empty($password)) {
            wp_send_json_error(['message' => 'Vui lòng nhập tên đăng nhập và mật khẩu']);
        }

        $turnstile_token = isset($_POST['turnstile_token']) && is_string($_POST['turnstile_token'])
            ? sanitize_text_field(wp_unslash($_POST['turnstile_token'])) : '';
        if (!MBQ_Turnstile::verify($turnstile_token, 'mbq_login')) {
            wp_send_json_error(['message' => 'Xác minh chống spam chưa hoàn tất hoặc đã hết hạn. Vui lòng thử lại.']);
        }

        $user = wp_authenticate($username, $password);
        if (is_wp_error($user)) {
            wp_send_json_error(['message' => self::login_error_message_vi($user)]);
        }

        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID);

        $zalo_phone = get_user_meta($user->ID, 'billing_phone', true);
        if (empty($zalo_phone)) {
            $zalo_phone = get_user_meta($user->ID, 'mbq_zalo_phone', true);
        }
        $telegram_username = get_user_meta($user->ID, 'mbq_telegram_username', true);

        wp_send_json_success([
            'email'             => $user->user_email,
            'name'              => $user->display_name,
            'zalo_phone'        => $zalo_phone,
            'telegram_username' => $telegram_username
        ]);
    }

    /**
     * Map WordPress auth errors to clear Vietnamese copy for the checkout popup.
     */
    private static function login_error_message_vi($wp_error) {
        $code = $wp_error->get_error_code();
        $map = [
            'invalid_username'    => 'Tên đăng nhập hoặc mật khẩu không đúng.',
            'invalid_email'       => 'Tên đăng nhập hoặc mật khẩu không đúng.',
            'incorrect_password'  => 'Tên đăng nhập hoặc mật khẩu không đúng.',
            'invalidcombo'        => 'Tên đăng nhập hoặc mật khẩu không đúng.',
            'empty_username'      => 'Vui lòng nhập tên đăng nhập và mật khẩu',
            'empty_password'      => 'Vui lòng nhập tên đăng nhập và mật khẩu',
            'authentication_failed' => 'Tên đăng nhập hoặc mật khẩu không đúng.',
        ];
        if (isset($map[$code])) {
            return $map[$code];
        }
        $raw = wp_strip_all_tags($wp_error->get_error_message());
        // Common English WP phrases → VI
        if (stripos($raw, 'incorrect') !== false || stripos($raw, 'not registered') !== false || stripos($raw, 'unknown') !== false) {
            return 'Tên đăng nhập hoặc mật khẩu không đúng.';
        }
        if ($raw !== '') {
            return $raw;
        }
        return 'Tên đăng nhập hoặc mật khẩu không đúng.';
    }

    public static function handle_register() {
        self::check_nonce();

        if (self::bot_check()) {
            wp_send_json_error(['message' => 'Yêu cầu không hợp lệ. Vui lòng tải lại trang và thử lại.']);
        }
        self::rate_gate('register', 3, HOUR_IN_SECONDS);

        // Respect the site membership setting unless the admin opted out of it.
        $register_mode = get_option('mbq_allow_popup_register', 'respect_wp');
        if ('always' !== $register_mode && !get_option('users_can_register')) {
            wp_send_json_error(['message' => 'Website hiện không cho phép đăng ký tài khoản mới. Vui lòng liên hệ hỗ trợ.']);
        }

        
        $username = isset($_POST['username']) ? sanitize_user(wp_unslash($_POST['username'])) : '';
        $email    = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $password = isset($_POST['password']) ? wp_unslash($_POST['password']) : '';
        $zalo_phone = isset($_POST['zalo_phone']) ? sanitize_text_field(wp_unslash($_POST['zalo_phone'])) : '';
        $telegram_username = isset($_POST['telegram_username']) ? sanitize_text_field(wp_unslash($_POST['telegram_username'])) : '';
        
        if (empty($username) || empty($email) || empty($password)) {
            wp_send_json_error(['message' => 'Vui lòng nhập đầy đủ thông tin']);
        }

        if (empty($zalo_phone)) {
            wp_send_json_error(['message' => 'Số điện thoại Zalo là bắt buộc để liên hệ giao hàng']);
        }

        if (!preg_match('/^0\d{8,10}$/', preg_replace('/[\s.\-]/', '', $zalo_phone))) {
            wp_send_json_error(['message' => 'Số điện thoại Zalo không hợp lệ (VD: 0912345678).']);
        }

        if (strlen($password) < 8) {
            wp_send_json_error(['message' => 'Mật khẩu phải có ít nhất 8 ký tự.']);
        }

        if (username_exists($username)) {
            wp_send_json_error(['message' => 'Tên đăng nhập đã tồn tại']);
        }

        if (email_exists($email)) {
            wp_send_json_error(['message' => 'Email đã được sử dụng']);
        }

        $turnstile_token = isset($_POST['turnstile_token']) && is_string($_POST['turnstile_token'])
            ? sanitize_text_field(wp_unslash($_POST['turnstile_token'])) : '';
        if (!MBQ_Turnstile::verify($turnstile_token, 'mbq_register')) {
            wp_send_json_error(['message' => 'Xác minh chống spam chưa hoàn tất hoặc đã hết hạn. Vui lòng thử lại.']);
        }

        // Shared anti-abuse gate: IP / per-email / global volume caps and
        // email hygiene (reserved test domains, unrouteable domains).
        if (class_exists('MBQ_Anti_Abuse')) {
            $gate = MBQ_Anti_Abuse::check_registration($email, $username);
            if (is_wp_error($gate)) {
                wp_send_json_error(['message' => $gate->get_error_message()]);
            }

        }

        $user_id = wp_create_user($username, $password, $email);
        
        if (is_wp_error($user_id)) {
            wp_send_json_error(['message' => $user_id->get_error_message()]);
        }

        update_user_meta($user_id, 'billing_phone', $zalo_phone);
        update_user_meta($user_id, 'mbq_zalo_phone', $zalo_phone);
        if (!empty($telegram_username)) {
            update_user_meta($user_id, 'mbq_telegram_username', $telegram_username);
        }

        MBQ_Email::send_welcome_email($user_id);

        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id);

        $user = get_userdata($user_id);
        wp_send_json_success([
            'email'             => $user->user_email,
            'name'              => $user->display_name,
            'zalo_phone'        => $zalo_phone,
            'telegram_username' => $telegram_username
        ]);
    }

    public static function quote_promotion() {
        self::check_nonce();
        self::rate_gate('quote_promotion', 20, HOUR_IN_SECONDS);
        $product_id = isset($_POST['bot_product_id']) ? absint($_POST['bot_product_id']) : 0;
        $quantity = isset($_POST['quantity']) ? min(10, max(1, absint($_POST['quantity']))) : 1;
        $email = isset($_POST['email']) && is_string($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $code = isset($_POST['promotion_code']) && is_string($_POST['promotion_code'])
            ? strtoupper(preg_replace('/\s+/', '', sanitize_text_field(wp_unslash($_POST['promotion_code'])))) : '';
        if (!$product_id || !is_email($email) || $code === '' || strlen($code) > 32) {
            wp_send_json_error(['message' => 'Vui lòng kiểm tra email và mã giảm giá.']);
        }
        if (class_exists('MBQ_Anti_Abuse') && MBQ_Anti_Abuse::enabled()) {
            $reason = MBQ_Anti_Abuse::email_rejection_reason($email);
            if ($reason !== null) {
                wp_send_json_error(['message' => MBQ_Anti_Abuse::rejection_message($reason)]);
            }
        }

        $api = new MBQ_API_Client();
        $quote = $api->quote_promotion_code([
            'product_id' => $product_id,
            'quantity' => $quantity,
            'customer_email' => strtolower(trim($email)),
            'promotion_code' => $code,
            'locale' => 'vi',
        ]);
        if (!$quote || isset($quote['error'])) {
            wp_send_json_error([
                'message' => isset($quote['detail']) ? $quote['detail'] : 'Không thể kiểm tra mã giảm giá.',
                'error_code' => isset($quote['error_code']) ? (string) $quote['error_code'] : '',
            ]);
        }
        wp_send_json_success([
            'code' => sanitize_text_field($quote['code'] ?? $code),
            'base_amount' => absint($quote['base_amount'] ?? 0),
            'discount_amount' => absint($quote['discount_amount'] ?? 0),
            'amount' => absint($quote['amount'] ?? 0),
        ]);
    }

    public static function create_order() {
        self::check_nonce();

        if (self::bot_check()) {
            wp_send_json_error(['message' => 'Yêu cầu không hợp lệ. Vui lòng tải lại trang và thử lại.']);
        }
        self::rate_gate('create_order', 12, HOUR_IN_SECONDS);

        
        $bot_product_id = isset($_POST['bot_product_id']) ? intval($_POST['bot_product_id']) : 0;
        $quantity       = isset($_POST['quantity']) ? intval($_POST['quantity']) : 1;
        if ($quantity < 1) {
            $quantity = 1;
        }
        if ($quantity > 10) {
            $quantity = 10;
        }
        $email          = isset($_POST['email']) && is_string($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $name           = isset($_POST['name']) && is_string($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $product_name   = isset($_POST['product_name']) && is_string($_POST['product_name']) ? sanitize_text_field(wp_unslash($_POST['product_name'])) : '';
        $zalo_phone     = isset($_POST['zalo_phone']) && is_string($_POST['zalo_phone']) ? sanitize_text_field(wp_unslash($_POST['zalo_phone'])) : '';
        $telegram_username = isset($_POST['telegram_username']) && is_string($_POST['telegram_username']) ? sanitize_text_field(wp_unslash($_POST['telegram_username'])) : '';
        $turnstile_token = isset($_POST['turnstile_token']) && is_string($_POST['turnstile_token']) ? sanitize_text_field(wp_unslash($_POST['turnstile_token'])) : '';
        $promotion_code = isset($_POST['promotion_code']) && is_string($_POST['promotion_code'])
            ? strtoupper(preg_replace('/\s+/', '', sanitize_text_field(wp_unslash($_POST['promotion_code'])))) : '';
        $expected_amount = null;

        // Guests must independently confirm the delivery email, acknowledge
        // its importance and pass Google's server-verified reCAPTCHA before
        // we contact the order backend or create any delivery-email jobs.
        if (!is_user_logged_in()) {
            $guest = MBQ_Guest_Checkout::validate([
                'email' => isset($_POST['email']) ? $_POST['email'] : '',
                'email_confirm' => isset($_POST['email_confirm']) ? $_POST['email_confirm'] : '',
                'email_acknowledged' => isset($_POST['email_acknowledged']) ? $_POST['email_acknowledged'] : '',
                'zalo_phone' => isset($_POST['zalo_phone']) ? $_POST['zalo_phone'] : '',
                'telegram_username' => isset($_POST['telegram_username']) ? $_POST['telegram_username'] : '',
                'turnstile_token' => isset($_POST['mbq_guest_turnstile_token']) ? $_POST['mbq_guest_turnstile_token'] : '',
            ]);
            if (is_wp_error($guest)) {
                wp_send_json_error(['message' => $guest->get_error_message()]);
            }
            $email = $guest['email'];
            $zalo_phone = $guest['zalo_phone'];
            $telegram_username = $guest['telegram_username'];
        }

        if (!$bot_product_id || !$email) {
            wp_send_json_error(['message' => 'Dữ liệu không hợp lệ']);
        }

        // Popup orders go to the external backend, but the order-created
        // mail and backend load still cost resources — apply the same email
        // hygiene rule as the WooCommerce checkout.
        if (class_exists('MBQ_Anti_Abuse') && MBQ_Anti_Abuse::enabled()) {
            $reason = MBQ_Anti_Abuse::email_rejection_reason($email);
            if ($reason !== null) {
                MBQ_Anti_Abuse::log('popup_order', $reason, $email);
                wp_send_json_error(['message' => MBQ_Anti_Abuse::rejection_message($reason)]);
            }
            if (!MBQ_Rate_Limit::hit('popup_order:email', 5, 30 * MINUTE_IN_SECONDS, md5(strtolower($email)))) {
                MBQ_Anti_Abuse::log('popup_order', 'rate_limited', $email);
                wp_send_json_error(['message' => MBQ_Rate_Limit::blocked_message('Bạn đã đặt quá nhiều đơn trong thời gian ngắn. Vui lòng thử lại sau ít phút.')]);
            }
        }

        if (is_user_logged_in()) {
            $current_user = wp_get_current_user();
            if (empty($zalo_phone)) {
                $zalo_phone = get_user_meta($current_user->ID, 'billing_phone', true);
                if (empty($zalo_phone)) {
                    $zalo_phone = get_user_meta($current_user->ID, 'mbq_zalo_phone', true);
                }
            }
            if (empty($telegram_username)) {
                $telegram_username = get_user_meta($current_user->ID, 'mbq_telegram_username', true);
            }
            
            // Cập nhật lại user meta nếu có thay đổi từ form checkout
            if (!empty($zalo_phone)) {
                update_user_meta($current_user->ID, 'billing_phone', $zalo_phone);
                update_user_meta($current_user->ID, 'mbq_zalo_phone', $zalo_phone);
            }
            if (!empty($telegram_username)) {
                update_user_meta($current_user->ID, 'mbq_telegram_username', $telegram_username);
            }
        }

        if ($promotion_code !== '') {
            $expected_raw = isset($_POST['expected_amount']) && is_scalar($_POST['expected_amount'])
                ? trim((string) wp_unslash($_POST['expected_amount'])) : '';
            $expected_amount = filter_var($expected_raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($expected_amount === false || $expected_amount === null || strlen($promotion_code) > 32) {
                wp_send_json_error(['message' => 'Vui lòng áp dụng lại mã giảm giá trước khi đặt hàng.']);
            }
        }

        // Tạo user synthetic cho backend, ta dùng ID = 0 hoặc email để backend tự handle 
        // Phía backend API, customer_email là thông tin định danh 
        
        $api = new MBQ_API_Client();
        $response = $api->create_order([
            'product_id' => $bot_product_id,
            'quantity'   => $quantity,
            'customer_email' => $email,
            'customer_name'  => $name,
            'zalo_phone'     => $zalo_phone,
            'telegram_username' => $telegram_username,
            'turnstile_token' => $turnstile_token,
            'promotion_code' => $promotion_code,
            'expected_amount' => $expected_amount,
            'channel' => 'web'
        ]);

        if (!$response) {
            // Empty/invalid backend response (2xx without a usable body) —
            // generic fallback; the popup appends the support contacts itself.
            wp_send_json_error(['message' => 'Hiện tại không thể đặt hàng trên website, quý khách vui lòng:']);
        }

        if (isset($response['error'])) {
            $err_data = ['message' => isset($response['detail']) ? $response['detail'] : 'Lỗi tạo đơn hàng'];
            if (!empty($response['error_code'])) {
                $err_data['error_code'] = (string) $response['error_code'];
            }
            if (isset($response['turnstile_required']) && $response['turnstile_required']) {
                $err_data['turnstile_required'] = true;
            }
            // Out of stock arrives either as the structured code (new backend)
            // or as the legacy "cannot order" message (backend not yet upgraded).
            $is_oos = (!empty($response['error_code']) && $response['error_code'] === 'OUT_OF_STOCK')
                || (is_string($err_data['message']) && strpos($err_data['message'], 'Hiện tại không thể đặt hàng trên website') !== false);
            if (!$is_oos && ($response['error_code'] ?? '') === 'INSUFFICIENT_STOCK' && class_exists('MBQ_Stock_Display')) {
                MBQ_Stock_Display::invalidate($bot_product_id);
            }
            if ($is_oos) {
                if (class_exists('MBQ_Stock_Display')) {
                    MBQ_Stock_Display::invalidate($bot_product_id);
                }
                $err_data['error_code']   = 'OUT_OF_STOCK';
                // Same editable notice as the pre-check, plus the Facebook
                // fallback so a customer stuck at the last step has a way out.
                $err_data['message_html'] = self::out_of_stock_message_html($product_name)
                    . self::facebook_fallback_html($bot_product_id);
            }
            wp_send_json_error($err_data);
        }

        // The bot owns reservation/decrement. Only discard the advisory snapshot.
        if (class_exists('MBQ_Stock_Display')) {
            MBQ_Stock_Display::invalidate($bot_product_id);
        }
        MBQ_Email::send_order_created($email, $name, $response);
        // Keep a short-lived encrypted server-side context so delivery mail
        // can still be sent if the customer closes the checkout tab.
        MBQ_Email::queue_delivery_notification($email, $response);

        wp_send_json_success($response);
    }

    /**
     * Out-of-stock notice shown in the checkout popup.
     *
     * Prefers the template edited on the bot's message-templates page so the
     * wording stays in one place; falls back to a local default when the
     * backend is unreachable.
     */
    private static function out_of_stock_message_html($product_name) {
        $product_name = trim((string) $product_name);
        $template     = null;

        $api = new MBQ_API_Client();
        if (method_exists($api, 'get_message_template')) {
            $template = $api->get_message_template('web_out_of_stock', 'vi');
        }

        if (is_string($template) && trim($template) !== '') {
            if ($product_name !== '') {
                $text = str_replace('{product_name}', $product_name, $template);
            } else {
                // No name (old cached JS, simple product without title): drop
                // the placeholder line instead of leaving a blank gap.
                $text = str_replace("{product_name}\n\n", '', $template);
                $text = str_replace('{product_name}', '', $text);
            }
        } else {
            $text = "📦 SẢN PHẨM TẠM HẾT HÀNG\n\n"
                . ($product_name !== '' ? $product_name . "\n\n" : '')
                . "Rất tiếc, sản phẩm quý khách chọn hiện đang tạm hết hàng và chưa thể đặt mua tự động trên website.\n\n"
                . "Quý khách vui lòng chọn sản phẩm khác hoặc liên hệ Admin để được hỗ trợ đặt mua thủ công.\n\n"
                . "📞 Kênh hỗ trợ:\n"
                . "• Telegram: https://t.me/BinLate207\n"
                . "• Zalo: https://zalo.me/0834564901\n\n"
                . "💙 Cảm ơn quý khách đã tin tưởng và ủng hộ Mua Bản Quyền!";
        }

        return self::render_oos_card($text, $product_name);
    }

    /**
     * Turn the (admin-editable) out-of-stock text into a designed card:
     * header, product chip, body paragraphs, support buttons and footer.
     *
     * The template stays the single source of wording — we only re-layout it.
     * Anything we cannot classify falls back to the body, so an unusual edit
     * still renders instead of breaking.
     */
    private static function render_oos_card($text, $product_name) {
        $lines = preg_split('/\r\n|\r|\n/', (string) $text);
        $title = $product = $footer = '';
        $body    = array();
        $support = array();

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (stripos($line, 'Cảm ơn') !== false) {
                $footer = $line;
                continue;
            }
            if (preg_match('#https?://#i', $line)) {
                $support[] = $line;
                continue;
            }
            if (stripos($line, 'Kênh hỗ trợ') !== false) {
                continue; // section heading — rendered as a label instead
            }
            if ($title === '') {
                $title = $line;
                continue;
            }
            if ($product === '' && $product_name !== '' && $line === $product_name) {
                $product = $line;
                continue;
            }
            $body[] = $line;
        }

        // Nothing usable parsed — render the raw (linkified) text as-is.
        if ($title === '' && !$body && !$support) {
            return self::linkify_message($text);
        }

        // The badge already carries the box icon, so drop a leading emoji.
        $title_text = preg_replace('/^[^\p{L}]+/u', '', $title);
        if ($title_text === '') {
            $title_text = $title;
        }

        $out = '<div class="mbq-oos-card">';

        if ($title_text !== '') {
            $out .= '<div class="mbq-oos-card__head">'
                . '<span class="mbq-oos-card__badge" aria-hidden="true">📦</span>'
                . '<span class="mbq-oos-card__title">' . esc_html($title_text) . '</span>'
                . '</div>';
        }

        if ($product !== '') {
            $out .= '<div class="mbq-oos-card__product">' . esc_html($product) . '</div>';
        }

        if ($body) {
            $out .= '<div class="mbq-oos-card__body">';
            foreach ($body as $para) {
                $out .= '<p>' . self::linkify_message($para) . '</p>';
            }
            $out .= '</div>';
        }

        if ($support) {
            $out .= '<div class="mbq-oos-card__support">'
                . '<span class="mbq-oos-card__support-label">Kênh hỗ trợ</span>';
            foreach ($support as $item) {
                $out .= self::oos_support_button($item);
            }
            $out .= '</div>';
        }

        if ($footer !== '') {
            $out .= '<div class="mbq-oos-card__foot">' . esc_html($footer) . '</div>';
        }

        $out .= '</div>';

        return $out;
    }

    /**
     * Build one support button from a template line like
     * "• Telegram: https://t.me/BinLate207".
     */
    private static function oos_support_button($line) {
        if (!preg_match('#^(.*?)(https?://\S+)#i', $line, $m)) {
            return '';
        }
        $label = trim(preg_replace('/^[•\-\*\s]+/u', '', $m[1]));
        $label = rtrim($label, ":： \t");
        $url   = rtrim($m[2], '.,;:!?');
        if ($label === '') {
            $label = (string) wp_parse_url($url, PHP_URL_HOST);
        }

        $key  = strtolower($label);
        $icon = '🔗';
        if (strpos($key, 'telegram') !== false) {
            $icon = '✈️';
        } elseif (strpos($key, 'zalo') !== false) {
            $icon = '💬';
        } elseif (strpos($key, 'facebook') !== false || strpos($key, 'messenger') !== false) {
            $icon = '📘';
        }

        return '<a class="mbq-oos-card__btn" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">'
            . '<span class="mbq-oos-card__btn-ico" aria-hidden="true">' . $icon . '</span>'
            . '<span class="mbq-oos-card__btn-label">' . esc_html($label) . '</span>'
            . '<span class="mbq-oos-card__btn-arrow" aria-hidden="true">→</span>'
            . '</a>';
    }

    /**
     * Facebook inbox fallback button appended below order-failure notices.
     * Carries the product SKU as a referral code when one exists.
     */
    private static function facebook_fallback_html($bot_product_id) {
        $facebook_link = get_option('mbq_facebook_link', 'https://m.me/muabanquyengiare');
        global $wpdb;
        $product_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_mbq_bot_product_id' AND meta_value = %s LIMIT 1",
            (string) $bot_product_id
        ));
        if ($product_id) {
            $wc_prod = wc_get_product($product_id);
            $sku     = $wc_prod ? $wc_prod->get_sku() : '';
            if ($sku && strpos($facebook_link, 'ref=') === false) {
                $facebook_link .= (strpos($facebook_link, '?') !== false ? '&ref=' : '?ref=') . urlencode($sku);
            }
        }

        return '<div class="mbq-fallback-buttons" style="margin-top:12px;">'
            . '<a class="btn-late01" rel="noopener noreferrer" href="' . esc_url($facebook_link) . '" target="_blank">► Đặt hàng qua inbox Facebook</a>'
            . '</div>';
    }

    /**
     * Escape a plain-text message and turn bare URLs into clickable links.
     */
    private static function linkify_message($text) {
        $escaped = esc_html((string) $text);
        $escaped = preg_replace_callback(
            '#https?://[^\s<]+#i',
            function ($matches) {
                $url     = $matches[0];
                $trailer = '';
                // Sentence punctuation (and unmatched closing brackets) right
                // after a URL belongs to the sentence, not to the link.
                while ($url !== '') {
                    if (substr($url, -6) === '&quot;') {
                        $trailer = '&quot;' . $trailer;
                        $url     = substr($url, 0, -6);
                        continue;
                    }
                    if (substr($url, -6) === '&#039;') {
                        $trailer = '&#039;' . $trailer;
                        $url     = substr($url, 0, -6);
                        continue;
                    }
                    if (substr($url, -5) === '&#39;') {
                        $trailer = '&#39;' . $trailer;
                        $url     = substr($url, 0, -5);
                        continue;
                    }
                    $last = substr($url, -1);
                    if (strpos('.,;:!?', $last) !== false) {
                        $trailer = $last . $trailer;
                        $url     = substr($url, 0, -1);
                        continue;
                    }
                    if (($last === ')' && substr_count($url, ')') > substr_count($url, '('))
                        || ($last === ']' && substr_count($url, ']') > substr_count($url, '['))) {
                        $trailer = $last . $trailer;
                        $url     = substr($url, 0, -1);
                        continue;
                    }
                    break;
                }
                // A trailing ';' can belong to an escaped entity rather than to
                // the sentence (esc_html turns '&' into '&amp;'). Put it back so
                // the href stays a valid entity instead of a broken "&amp".
                if ($trailer !== '' && $trailer[0] === ';') {
                    foreach (['&amp', '&lt', '&gt', '&quot', '&#039', '&#39', '&apos', '&nbsp'] as $stem) {
                        if (substr($url, -strlen($stem)) === $stem) {
                            $url    .= ';';
                            $trailer = substr($trailer, 1);
                            break;
                        }
                    }
                }
                if ($url === '') {
                    return $matches[0];
                }
                return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>' . $trailer;
            },
            $escaped
        );
        return nl2br($escaped);
    }

    /**
     * Pre-flight stock check so the popup can show an out-of-stock notice
     * instead of the login form when the item cannot be ordered.
     *
     * Fails open: if stock cannot be determined the storefront proceeds with
     * the normal flow rather than blocking a customer on a backend hiccup.
     */
    public static function check_stock() {
        self::check_nonce();
        self::rate_gate('check_stock', 120, HOUR_IN_SECONDS);

        $bot_product_id = isset($_POST['bot_product_id']) ? intval($_POST['bot_product_id']) : 0;
        $product_name   = isset($_POST['product_name']) ? sanitize_text_field(wp_unslash($_POST['product_name'])) : '';
        $quantity       = isset($_POST['quantity']) ? max(1, intval($_POST['quantity'])) : 1;

        if ($bot_product_id <= 0) {
            wp_send_json_success(['checkable' => false, 'in_stock' => true]);
        }

        // Only bot IDs actually mapped to a published product/variation may be
        // looked up. Without this the public endpoint would work as a stock
        // oracle for arbitrary backend product IDs.
        global $wpdb;
        $mapped = $wpdb->get_var($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
             WHERE pm.meta_key = '_mbq_bot_product_id' AND pm.meta_value = %s
               AND p.post_status = 'publish'
             LIMIT 1",
            (string) $bot_product_id
        ));
        if (!$mapped) {
            wp_send_json_success(['checkable' => false, 'in_stock' => true]);
        }

        $api   = new MBQ_API_Client();
        $stock = $api->get_product_stock($bot_product_id);

        if ($stock === null) {
            // Unknown stock (backend down / product unknown) — do not block.
            wp_send_json_success(['checkable' => false, 'in_stock' => true]);
        }

        if ($stock >= $quantity) {
            wp_send_json_success([
                'checkable' => true,
                'in_stock' => true,
                'available_stock' => (int) $stock,
            ]);
        }

        wp_send_json_success([
            'checkable'    => true,
            'in_stock'     => false,
            'available_stock' => max(0, (int) $stock),
            'message_html' => self::out_of_stock_message_html($product_name),
        ]);
    }

    public static function check_order() {
        self::check_nonce();
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0', true);
        header('Referrer-Policy: no-referrer', true);
        self::rate_gate('check_order', 60, HOUR_IN_SECONDS);
        
        $order_id = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
        if (!$order_id) wp_send_json_error(['message' => 'Thiếu Order ID']);

        // Reject malformed IDs before they reach the authenticated backend request.
        $order_id = MBQ_API_Client::validate_order_id($order_id);
        if ($order_id === '') {
            wp_send_json_error(['message' => 'Mã đơn hàng không hợp lệ.']);
        }

        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        $access_token = isset($_POST['access_token']) ? sanitize_text_field(wp_unslash($_POST['access_token'])) : '';
        $api = new MBQ_API_Client();
        $response = $api->get_order_status($order_id, $email ?: null, $access_token ?: null);
        
        if (!$response || isset($response['error'])) {
            wp_send_json_error(['message' => 'Không thể lấy trạng thái đơn hàng']);
        }

        $data = $response;
        
        if (isset($data['status']) && $data['status'] === 'DELIVERED') {
            // Defense-in-depth: never echo back a delivery token when the
            // requester did not supply an email address (the backend also
            // validates the email binding).
            if (!$email) {
                unset($data['delivery_token']);
            } elseif (!empty($data['delivery_token'])) {
                MBQ_Email::send_order_delivered($email, '', isset($data['order_id']) ? $data['order_id'] : $order_id, $data['delivery_token'], false, $data);
            }
        }

        // Forward only the fields the polling UI needs — never the whole backend
        // response (license keys and other customer data must not leak here).
        $allowed = ['status', 'order_id', 'product_name', 'amount', 'created_at', 'updated_at'];
        $payload = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            }
        }

        // The backend reveals a delivery token only after email + access-token
        // proof. Return a bounded receipt link, never product credentials here.
        if (($data['status'] ?? '') === 'DELIVERED' && $email && $access_token
            && isset($data['delivery_token']) && is_string($data['delivery_token'])
            && preg_match('/^[A-Za-z0-9_-]{32,256}$/D', $data['delivery_token'])) {
            $payload['delivery_url'] = MBQ_Email::delivery_url_for_order($order_id, $data['delivery_token']);
        }

        wp_send_json_success($payload);
    }

    public static function cancel_order() {
         self::check_nonce();
         self::rate_gate('cancel_order', 10, HOUR_IN_SECONDS);
         
         $order_id = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
         $email    = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
         if (!$order_id) wp_send_json_error(['message' => 'Thiếu Order ID']);

         $order_id = MBQ_API_Client::validate_order_id($order_id);
         if ($order_id === '') {
             wp_send_json_error(['message' => 'Mã đơn hàng không hợp lệ.']);
         }

         $api = new MBQ_API_Client();
         $access_token = isset($_POST['access_token']) ? sanitize_text_field(wp_unslash($_POST['access_token'])) : '';
         $response = $api->cancel_order($order_id, $email, $access_token ?: null);
         
         if (!$response || isset($response['error'])) {
             wp_send_json_error(['message' => isset($response['detail']) ? $response['detail'] : 'Không thể hủy đơn hàng']);
         }

         wp_send_json_success($response);
    }
    
    public static function resend_delivery() {
        self::check_nonce();
        
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        if (!$email) wp_send_json_error(['message' => 'Vui lòng nhập email']);

        // Email alone is not a delivery capability. Do not send an unusable
        // account-only link or expose whether orders exist for the address.
        self::rate_gate('resend_email', 3, HOUR_IN_SECONDS, 'Bạn đã gửi lại quá nhiều lần. Vui lòng thử lại sau 1 giờ.', md5($email));
        self::rate_gate('resend_ip', 10, HOUR_IN_SECONDS);
        wp_send_json_success(['message' => 'Vui lòng mở link nhận hàng trong email giao hàng ban đầu. Nếu link bị thiếu hoặc đã hết hạn, hãy liên hệ hỗ trợ và cung cấp mã đơn hàng để được kiểm tra.']);
    }

    private static function check_admin_email_nonce() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Không có quyền.'], 403);
        }
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'mbq_admin_email')) {
            wp_send_json_error(['message' => 'Lỗi bảo mật (Invalid Nonce). Vui lòng tải lại trang.']);
        }
    }

    public static function save_email_template() {
        self::check_admin_email_nonce();
        $type = isset($_POST['email_type']) ? sanitize_key(wp_unslash($_POST['email_type'])) : '';
        if ($type !== 'created' && $type !== 'delivered') {
            wp_send_json_error(['message' => 'Loại email không hợp lệ.']);
        }
        $subject = isset($_POST['subject']) ? $_POST['subject'] : '';
        $body = isset($_POST['body']) ? $_POST['body'] : '';
        MBQ_Email::save_template($type, $subject, $body);
        wp_send_json_success([
            'message' => 'Đã lưu mẫu email.',
            'subject' => MBQ_Email::get_subject($type),
            'body'    => MBQ_Email::get_body($type),
        ]);
    }

    public static function test_store_email() {
        self::check_admin_email_nonce();
        $type = isset($_POST['email_type']) ? sanitize_key(wp_unslash($_POST['email_type'])) : '';
        if ($type !== 'created' && $type !== 'delivered') {
            wp_send_json_error(['message' => 'Loại email không hợp lệ.']);
        }
        $user = wp_get_current_user();
        $to = $user && $user->user_email ? $user->user_email : '';
        $result = MBQ_Email::send_test($type, $to);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }
        wp_send_json_success([
            'message' => sprintf('Đã gửi email test tới %s', $to),
        ]);
    }
}
