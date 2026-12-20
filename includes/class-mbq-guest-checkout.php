<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Shared validation for guest checkouts that create an order. */
class MBQ_Guest_Checkout {
    private static $validated_classic = null;
    const EMAIL_MISMATCH = 'Hai địa chỉ email không khớp. Vui lòng kiểm tra lại để bảo đảm bạn nhận được sản phẩm.';
    const ACK_REQUIRED = 'Vui lòng xác nhận đã nhập chính xác email nhận sản phẩm trước khi tiếp tục.';

    public static function init() {
        add_filter('woocommerce_checkout_fields', [__CLASS__, 'classic_fields'], 1000);
        add_filter('woocommerce_checkout_registration_required', [__CLASS__, 'allow_guest_checkout'], 1000);
        add_filter('woocommerce_process_checkout_email_field', [__CLASS__, 'sanitize_classic_email_field'], 1000);
        add_filter('woocommerce_checkout_posted_data', [__CLASS__, 'normalize_classic_posted_data'], 1000);
        add_action('woocommerce_after_checkout_validation', [__CLASS__, 'validate_classic_checkout'], 100, 2);
        add_action('woocommerce_checkout_create_order', [__CLASS__, 'store_classic_order_data'], 100, 2);
        add_action('woocommerce_review_order_before_submit', [__CLASS__, 'render_verification'], 20);
        add_action('rest_pre_dispatch', [__CLASS__, 'block_guest_store_api_checkout'], 10, 3);

        // recaptcha-woo can be enabled later. Its Classic checkout widget and
        // payment-method-skippable validator must not duplicate this module.
        add_action('wp', [__CLASS__, 'remove_legacy_guest_recaptcha'], 20);
    }

    /** recaptcha-woo is redundant on guest checkout because this module verifies every route. */
    public static function remove_legacy_guest_recaptcha() {
        if (is_user_logged_in() || is_admin()) {
            return;
        }
        if (function_exists('is_checkout') && is_checkout()) {
            foreach (['woocommerce_review_order_before_payment', 'woocommerce_review_order_after_payment', 'woocommerce_before_checkout_billing_form', 'woocommerce_after_checkout_billing_form', 'woocommerce_review_order_before_submit'] as $hook) {
                remove_action($hook, 'rcfwc_field_checkout', 10);
            }
            remove_action('woocommerce_checkout_process', 'rcfwc_checkout_check');
        }
    }

    /** Turnstile public key shared with popup login and registration. */
    public static function site_key() {
        return class_exists('MBQ_Turnstile') ? MBQ_Turnstile::site_key() : '';
    }

    /** Both Turnstile credentials are required; never allow a fail-open. */
    public static function configured() {
        return class_exists('MBQ_Turnstile') && MBQ_Turnstile::configured();
    }

    /** Render the email acknowledgment and guest Turnstile mount point. */
    public static function render_verification() {
        if (is_user_logged_in()) {
            return;
        }

        printf(
            '<p class="mbq-guest-email-ack"><label><input type="checkbox" name="mbq_email_acknowledged" value="1" required> <span>%s</span></label></p>',
            esc_html('Tôi xác nhận đã kiểm tra kỹ và nhập chính xác địa chỉ email. Tôi hiểu rằng sản phẩm và thông tin tài khoản sau khi mua sẽ được gửi đến email này.')
        );
        echo '<div class="mbq-turnstile-field"><div class="mbq-turnstile-widget" data-sitekey="' . esc_attr(self::site_key()) . '" data-action="mbq_guest_checkout" aria-label="Xác minh chống spam"></div></div>';
    }

    /**
     * Validate email, confirmation, acknowledgment, optional contacts and Turnstile.
     * Returns normalized safe fields or a WP_Error; never returns the captcha token.
     *
     * @param array $data Request or checkout fields.
     * @param bool  $verify_captcha Whether to call Cloudflare siteverify.
     * @return array|WP_Error
     */
    public static function validate($data, $verify_captcha = true) {
        if (!is_array($data) || (isset($data['email']) && !is_string($data['email']))
            || (isset($data['email_confirm']) && !is_string($data['email_confirm']))) {
            return new WP_Error('mbq_guest_email_invalid', 'Vui lòng nhập địa chỉ email hợp lệ để nhận sản phẩm.');
        }
        $email = isset($data['email']) ? trim(wp_unslash($data['email'])) : '';
        $confirm = isset($data['email_confirm']) ? trim(wp_unslash($data['email_confirm'])) : '';
        $email = strtolower(trim($email));
        $confirm = strtolower(trim($confirm));

        if ($email === '' || !is_email($email) || sanitize_email($email) !== $email) {
            return new WP_Error('mbq_guest_email_invalid', 'Vui lòng nhập địa chỉ email hợp lệ để nhận sản phẩm.');
        }
        if ($confirm === '' || !is_email($confirm) || sanitize_email($confirm) !== $confirm || !hash_equals($email, $confirm)) {
            return new WP_Error('mbq_guest_email_mismatch', self::EMAIL_MISMATCH);
        }

        $ack = isset($data['email_acknowledged']) ? $data['email_acknowledged'] : '';
        if (!in_array($ack, [true, 1, '1', 'yes', 'on'], true)) {
            return new WP_Error('mbq_guest_email_ack_required', self::ACK_REQUIRED);
        }

        if ((isset($data['zalo_phone']) && !is_string($data['zalo_phone']))
            || (isset($data['telegram_username']) && !is_string($data['telegram_username']))) {
            return new WP_Error('mbq_guest_contact_invalid', 'Thông tin liên hệ không hợp lệ.');
        }
        $phone = isset($data['zalo_phone']) ? trim(wp_unslash($data['zalo_phone'])) : '';
        if ($phone !== '') {
            $phone_digits = preg_replace('/\D/', '', $phone);
            if (strlen($phone) > 64 || !preg_match('/^\+?[0-9().\s-]+$/', $phone) || strlen($phone_digits) < 7 || strlen($phone_digits) > 15) {
                return new WP_Error('mbq_guest_phone_invalid', 'Số điện thoại liên hệ không hợp lệ.');
            }
        }

        $telegram = isset($data['telegram_username']) ? trim(wp_unslash($data['telegram_username'])) : '';
        if (strlen($telegram) > 160 || preg_match('/[\x00-\x1F\x7F<>]/', $telegram)) {
            return new WP_Error('mbq_guest_telegram_invalid', 'Thông tin Telegram không hợp lệ.');
        }

        if ($verify_captcha) {
            $token = isset($data['turnstile_token']) && is_string($data['turnstile_token'])
                ? sanitize_text_field(wp_unslash($data['turnstile_token']))
                : '';
            if (!MBQ_Turnstile::verify($token, 'mbq_guest_checkout')) {
                return new WP_Error('mbq_guest_turnstile_invalid', 'Không xác minh được chống spam. Vui lòng xác minh lại rồi thử lại.');
            }
        }

        return [
            'email' => $email,
            'email_confirm' => $confirm,
            'email_acknowledged' => true,
            'zalo_phone' => $phone,
            'telegram_username' => $telegram,
        ];
    }

    /** Set checkout fields for guests only; phone/Telegram remain optional. */
    public static function classic_fields($fields) {
        if (is_user_logged_in() || !isset($fields['billing'])) {
            return $fields;
        }

        if (!WC()->cart || !WC()->cart->needs_shipping()) {
            unset($fields['billing']['billing_last_name']);
        }

        $email_field = isset($fields['billing']['billing_email']) ? $fields['billing']['billing_email'] : [];
        $email_field['required'] = true;
        $email_field['type'] = 'email';
        $email_field['custom_attributes']['required'] = 'required';
        $email_field['priority'] = 20;
        $email_field['label'] = 'Email nhận sản phẩm';
        $email_field['placeholder'] = 'name@example.com';
        $email_field['description'] = 'Vui lòng nhập chính xác địa chỉ email. Thông tin sản phẩm và tài khoản sau khi mua sẽ được gửi đến email này.';
        $fields['billing']['billing_email'] = $email_field;

        $fields['billing']['billing_email_confirm'] = [
            'type' => 'email',
            'label' => 'Nhập lại địa chỉ email',
            'placeholder' => 'Nhập lại email nhận sản phẩm',
            'required' => true,
            'class' => ['form-row-wide'],
            'priority' => 30,
            'autocomplete' => 'off',
            'custom_attributes' => ['required' => 'required'],
        ];
        $fields['billing']['billing_phone'] = [
            'type' => 'tel',
            'label' => 'Số điện thoại liên hệ (không bắt buộc)',
            'placeholder' => 'Số điện thoại (không bắt buộc)',
            'required' => false,
            'validate' => [],
            'class' => ['form-row-wide'],
            'priority' => 40,
        ];
        $fields['billing']['billing_mbq_telegram'] = [
            'type' => 'text',
            'label' => 'Telegram (không bắt buộc)',
            'placeholder' => '@Username Telegram',
            'required' => false,
            'class' => ['form-row-wide'],
            'priority' => 50,
        ];

        // Digital goods do not need shipping recipient details.
        if (WC()->cart && !WC()->cart->needs_shipping()) {
            unset($fields['shipping']);
        }
        return $fields;
    }

    /** A guest may check out without creating an account. */
    public static function allow_guest_checkout($required) {
        return is_user_logged_in() ? $required : false;
    }

    /** Invalid non-scalar values become an ordinary required-field error. */
    public static function sanitize_classic_email_field($value) {
        return is_string($value) ? $value : '';
    }

    /** Normalize the validated email before WooCommerce creates its order. */
    public static function normalize_classic_posted_data($data) {
        if (is_user_logged_in() || !is_array($data) || !isset($data['billing_email']) || !is_string($data['billing_email'])) {
            return $data;
        }
        $email = strtolower(trim($data['billing_email']));
        if (is_email($email) && sanitize_email($email) === $email) {
            $data['billing_email'] = $email;
        }
        if (isset($data['billing_email_confirm']) && is_string($data['billing_email_confirm'])) {
            $data['billing_email_confirm'] = strtolower(trim($data['billing_email_confirm']));
        }
        return $data;
    }

    /** Add server validation before WooCommerce creates or charges an order. */
    public static function validate_classic_checkout($data, $errors) {
        self::$validated_classic = null;
        if (is_user_logged_in()) {
            return;
        }

        $validation = self::validate([
            'email' => isset($_POST['billing_email']) ? $_POST['billing_email'] : '',
            'email_confirm' => isset($_POST['billing_email_confirm']) ? $_POST['billing_email_confirm'] : '',
            'email_acknowledged' => isset($_POST['mbq_email_acknowledged']) ? $_POST['mbq_email_acknowledged'] : '',
            'zalo_phone' => isset($_POST['billing_phone']) ? $_POST['billing_phone'] : '',
            'telegram_username' => isset($_POST['billing_mbq_telegram']) ? $_POST['billing_mbq_telegram'] : '',
            'turnstile_token' => isset($_POST['mbq_guest_turnstile_token']) ? $_POST['mbq_guest_turnstile_token'] : '',
        ], $errors->has_errors() ? false : true);

        if (is_wp_error($validation)) {
            $errors->add($validation->get_error_code(), $validation->get_error_message());
            return;
        }

        if (!$errors->has_errors()) self::$validated_classic = $validation;
    }

    /** Persist optional contact data using the WooCommerce order CRUD API. */
    public static function store_classic_order_data($order, $data) {
        if (is_user_logged_in() || !is_array(self::$validated_classic)) {
            return;
        }
        $validated = self::$validated_classic;
        $order->set_billing_email($validated['email']);
        $phone = $validated['zalo_phone'];
        $telegram = $validated['telegram_username'];
        if ($phone !== '') {
            $order->set_billing_phone($phone);
        }
        if ($telegram !== '') {
            $order->update_meta_data('_mbq_telegram_username', $telegram);
        }
        $order->update_meta_data('_mbq_email_acknowledged', 'yes');
    }

    /** The configured checkout page is Classic; reject unintegrated guest Store API submits. */
    public static function block_guest_store_api_checkout($result, $server, $request) {
        if (is_user_logged_in() || !is_object($request) || !method_exists($request, 'get_route')
            || !method_exists($request, 'get_method') || strtoupper($request->get_method()) !== 'POST') {
            return $result;
        }
        $route = $request->get_route();
        // WordPress REST routing is case-insensitive, including batch subrequests.
        if (!is_string($route) || !preg_match('#^/wc/store/v[0-9]+/checkout(?:/[0-9]+)?/?$#i', $route)) {
            return $result;
        }

        // A concrete response also works in WordPress batch dispatch, where
        // rest_post_dispatch filters expect WP_REST_Response rather than WP_Error.
        return new WP_REST_Response([
            'code' => 'mbq_guest_store_api_unsupported',
            'message' => 'Vui lòng sử dụng trang thanh toán chính thức để xác nhận email và reCAPTCHA.',
            'data' => ['status' => 400],
        ], 400);
    }
}
