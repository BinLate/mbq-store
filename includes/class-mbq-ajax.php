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
        
        add_action('wp_ajax_mbq_check_order', [__CLASS__, 'check_order']);
        add_action('wp_ajax_nopriv_mbq_check_order', [__CLASS__, 'check_order']);
        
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
     */
    private static function rate_gate($bucket, $max, $window, $message = '') {
        if (!MBQ_Rate_Limit::hit($bucket, $max, $window)) {
            wp_send_json_error(['message' => MBQ_Rate_Limit::blocked_message($message)]);
        }
    }

    public static function handle_login() {
        self::check_nonce();

        if (self::bot_check()) {
            wp_send_json_error(['message' => 'Yêu cầu không hợp lệ. Vui lòng tải lại trang và thử lại.']);
        }
        self::rate_gate('login', 5, 15 * MINUTE_IN_SECONDS);

        
        $username = isset($_POST['username']) ? wp_unslash($_POST['username']) : '';
        $password = isset($_POST['password']) ? wp_unslash($_POST['password']) : '';
        
        if (empty($username) || empty($password)) {
            wp_send_json_error(['message' => 'Vui lòng nhập tên đăng nhập và mật khẩu']);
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
        $email          = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        $name           = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';
        $zalo_phone     = isset($_POST['zalo_phone']) ? sanitize_text_field(wp_unslash($_POST['zalo_phone'])) : '';
        $telegram_username = isset($_POST['telegram_username']) ? sanitize_text_field(wp_unslash($_POST['telegram_username'])) : '';
        $turnstile_token = isset($_POST['turnstile_token']) ? sanitize_text_field($_POST['turnstile_token']) : '';

        if (!$bot_product_id || !$email) {
            wp_send_json_error(['message' => 'Dữ liệu không hợp lệ']);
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

        if (empty($zalo_phone)) {
            wp_send_json_error(['message' => 'Vui lòng nhập số điện thoại Zalo để liên hệ giao hàng']);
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
            'channel' => 'web'
        ]);

        if (!$response) {
            $facebook_link = get_option('mbq_facebook_link', 'https://m.me/muabanquyengiare');
            global $wpdb;
            $product_id = $wpdb->get_var($wpdb->prepare("SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_mbq_bot_product_id' AND meta_value = %s LIMIT 1", $bot_product_id));
            $sku = '';
            if ($product_id) {
                $wc_prod = wc_get_product($product_id);
                if ($wc_prod) {
                    $sku = $wc_prod->get_sku();
                }
            }
            if ($sku) {
                if (strpos($facebook_link, 'ref=') === false) {
                    if (strpos($facebook_link, '?') !== false) {
                        $facebook_link .= '&ref=' . urlencode($sku);
                    } else {
                        $facebook_link .= '?ref=' . urlencode($sku);
                    }
                }
            }
            $error_html = 'Hiện tại không thể đặt hàng trên website, quý khách vui lòng:<br><a class="btn-late01" rel="noopener noreferrer" href="' . esc_url($facebook_link) . '" target="_blank">► Đặt hàng qua inbox Facebook</a>';
            wp_send_json_error(['message' => $error_html]);
        }

        if (isset($response['error'])) {
            $err_data = ['message' => isset($response['detail']) ? $response['detail'] : 'Lỗi tạo đơn hàng'];
            if (isset($response['turnstile_required']) && $response['turnstile_required']) {
                $err_data['turnstile_required'] = true;
            }
            wp_send_json_error($err_data);
        }

        MBQ_Email::send_order_created($email, $name, $response);

        wp_send_json_success($response);
    }

    public static function check_order() {
        self::check_nonce();
        
        $order_id = isset($_POST['order_id']) ? sanitize_text_field($_POST['order_id']) : '';
        if (!$order_id) wp_send_json_error(['message' => 'Thiếu Order ID']);

        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        $api = new MBQ_API_Client();
        $response = $api->get_order_status($order_id, $email ?: null);
        
        if (!$response || isset($response['error'])) {
            wp_send_json_error(['message' => 'Không thể lấy trạng thái đơn hàng']);
        }

        $data = $response;
        
        if ($data['status'] === 'DELIVERED') {
            // Defense-in-depth: never echo back a delivery token when the
            // requester did not supply an email address (the backend also
            // validates the email binding).
            if (!$email) {
                unset($data['delivery_token']);
            } elseif (!empty($data['delivery_token'])) {
                MBQ_Email::send_order_delivered($email, '', $data['order_id'], $data['delivery_token']);
            }
        }

        wp_send_json_success($data);
    }

    public static function cancel_order() {
         self::check_nonce();
         
         $order_id = isset($_POST['order_id']) ? sanitize_text_field($_POST['order_id']) : '';
         $email    = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
         if (!$order_id) wp_send_json_error(['message' => 'Thiếu Order ID']);

         $api = new MBQ_API_Client();
         $response = $api->cancel_order($order_id, $email);
         
         if (!$response || isset($response['error'])) {
             wp_send_json_error(['message' => isset($response['detail']) ? $response['detail'] : 'Không thể hủy đơn hàng']);
         }

         wp_send_json_success($response);
    }
    
    public static function resend_delivery() {
        self::check_nonce();
        
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        if (!$email) wp_send_json_error(['message' => 'Vui lòng nhập email']);
        
        // Rate limit 3 times per hour
        $transient_key = 'mbq_resend_' . md5($email);
        $attempts = (int) get_transient($transient_key);
        if ($attempts >= 3) {
            wp_send_json_error(['message' => 'Bạn đã gửi lại quá nhiều lần. Vui lòng thử lại sau 1 giờ.']);
        }
        
        // Option A (WP-side): reuse the customer-orders endpoint to locate the
        // latest DELIVERED order belonging to this email, then re-send the
        // delivery link email directly from WordPress.
        $api = new MBQ_API_Client();
        $response = $api->get_customer_orders([$email]);
        $orders = (isset($response['orders']) && is_array($response['orders'])) ? $response['orders'] : [];

        $latest_order_id = '';
        $latest_time = 0;
        foreach ($orders as $order) {
            if (!isset($order['status']) || $order['status'] !== 'DELIVERED') {
                continue;
            }
            $time = isset($order['created_at']) ? strtotime((string) $order['created_at']) : 0;
            if ($time >= $latest_time) {
                $latest_time   = $time;
                $latest_order_id = isset($order['order_id']) ? (string) $order['order_id'] : '';
            }
        }

        if ('' === $latest_order_id) {
            wp_send_json_error(['message' => 'Không tìm thấy đơn hàng đã thanh toán nào với email này.']);
        }

        // Force re-send (bypasses the 24h dedupe transient used for automatic sends).
        $sent = MBQ_Email::send_order_delivered($email, '', $latest_order_id, '', true);
        if (!$sent) {
            wp_send_json_error(['message' => 'Không gửi được email. Vui lòng thử lại sau ít phút.']);
        }

        set_transient($transient_key, $attempts + 1, HOUR_IN_SECONDS);

        wp_send_json_success([
            'message'  => sprintf('Đã gửi lại link nhận hàng của đơn #%s tới %s.', $latest_order_id, $email),
            'order_id' => $latest_order_id,
        ]);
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
