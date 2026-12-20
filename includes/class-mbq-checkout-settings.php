<?php
if (!defined('ABSPATH')) exit;

/** Configure shared Cloudflare Turnstile without exposing its secret. */
class MBQ_Checkout_Settings {
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_post_mbq_save_turnstile', [__CLASS__, 'save']);
        add_action('admin_notices', [__CLASS__, 'notice']);
    }

    public static function menu() {
        add_submenu_page('mbq-store', 'Guest Checkout & reCAPTCHA', 'Guest Checkout', 'manage_woocommerce', 'mbq-guest-checkout', [__CLASS__, 'page']);
    }

    public static function notice() {
        if (!current_user_can('manage_woocommerce') || MBQ_Turnstile::configured()) return;
        echo '<div class="notice notice-error"><p>Đăng nhập, đăng ký và Guest Checkout chưa sẵn sàng: thiếu khóa Cloudflare Turnstile. <a href="' . esc_url(admin_url('admin.php?page=mbq-guest-checkout')) . '">Cấu hình xác minh bảo mật</a>.</p></div>';
    }

    public static function save() {
        if (!current_user_can('manage_woocommerce')) wp_die('Không có quyền truy cập.', '', ['response' => 403]);
        check_admin_referer('mbq_save_turnstile');
        $updates = [];
        foreach (['mbq_turnstile_site_key', 'mbq_turnstile_secret_key'] as $key) {
            if (isset($_POST[$key]) && !is_string($_POST[$key])) wp_die('Khóa không hợp lệ.', '', ['response' => 400]);
            $value = isset($_POST[$key]) && is_string($_POST[$key]) ? trim(wp_unslash($_POST[$key])) : '';
            // Validate all fields before writing either option; blank retains.
            if ($value !== '' && preg_match('/^[A-Za-z0-9_-]{10,200}$/D', $value)) $updates[$key] = $value;
            elseif ($value !== '') wp_die('Khóa không hợp lệ. Vui lòng kiểm tra cấu hình Cloudflare Turnstile.', '', ['response' => 400]);
        }
        foreach ($updates as $key => $value) update_option($key, $value, false);
        wp_safe_redirect(admin_url('admin.php?page=mbq-guest-checkout&saved=1'));
        exit;
    }

    public static function page() {
        if (!current_user_can('manage_woocommerce')) return;
        echo '<div class="wrap"><h1>Đăng nhập & Guest Checkout · Cloudflare Turnstile</h1>';
        if (isset($_GET['saved'])) echo '<div class="notice notice-success"><p>Đã lưu cấu hình.</p></div>';
        echo '<p>Cloudflare Turnstile được dùng chung cho đăng nhập, tạo tài khoản và Guest Checkout. Khách không cần có tài khoản để mua hàng.</p>';
        echo '<p>Trạng thái: <strong>' . (MBQ_Turnstile::configured() ? 'Đã có Site Key và Secret Key. Xác minh vẫn được thực hiện ở máy chủ.' : 'Thiếu khóa — đăng nhập popup, đăng ký và Guest Checkout sẽ từ chối tiếp tục.') . '</strong></p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('mbq_save_turnstile');
        echo '<input type="hidden" name="action" value="mbq_save_turnstile"><table class="form-table"><tr><th><label for="mbq-turnstile-site">Cloudflare Turnstile Site Key</label></th><td><input class="regular-text" id="mbq-turnstile-site" name="mbq_turnstile_site_key" type="text" autocomplete="off" value="' . esc_attr(MBQ_Turnstile::site_key()) . '"></td></tr>';
        echo '<tr><th><label for="mbq-turnstile-secret">Cloudflare Turnstile Secret Key</label></th><td><input class="regular-text" id="mbq-turnstile-secret" name="mbq_turnstile_secret_key" type="password" autocomplete="new-password" value=""><p class="description">Để trống để giữ khóa đã lưu. Secret Key không được hiển thị lại. Có thể dùng MBQ_TURNSTILE_SITE_KEY và MBQ_TURNSTILE_SECRET_KEY trong cấu hình máy chủ.</p></td></tr></table>';
        submit_button('Lưu cấu hình');
        echo '</form></div>';
    }
}
