<?php
if (!defined('ABSPATH')) exit;

/** Private receipt shell: bearer credentials never enter the page request URL. */
class MBQ_Guest_Delivery {
    public static function init() {
        add_action('template_redirect', [__CLASS__, 'page'], 0);
        add_action('wp_ajax_nopriv_mbq_guest_delivery', [__CLASS__, 'fetch']);
        add_action('wp_ajax_mbq_guest_delivery', [__CLASS__, 'fetch']);
    }

    public static function headers() {
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0, must-revalidate', true);
        header('Referrer-Policy: no-referrer', true);
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        header('X-Content-Type-Options: nosniff', true);
    }

    public static function page() {
        if (!is_page('nhan-hang')) return;
        self::headers();
        // Standalone shell intentionally omits theme/analytics/third-party scripts.
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self' data:; base-uri 'none'; frame-ancestors 'none'; form-action 'self'", true);
        include MBQ_STORE_DIR . 'templates/guest-delivery.php';
        exit;
    }

    public static function fetch() {
        self::headers();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_send_json_error(['message' => 'Yêu cầu không hợp lệ.'], 405);
        }
        if (!MBQ_Rate_Limit::hit('guest_delivery', 30, MINUTE_IN_SECONDS)) {
            wp_send_json_error(['message' => 'Bạn đang kiểm tra quá nhanh. Vui lòng thử lại sau một phút.'], 429);
        }
        $id = isset($_POST['order_id']) && is_string($_POST['order_id'])
            ? MBQ_API_Client::validate_order_id(wp_unslash($_POST['order_id'])) : '';
        $token = isset($_POST['token']) && is_string($_POST['token']) ? wp_unslash($_POST['token']) : '';
        if ($id === '' || !preg_match('/^[A-Za-z0-9_-]{32,256}$/D', $token)) {
            wp_send_json_error(['message' => 'Link nhận hàng không hợp lệ hoặc đã hết hạn. Vui lòng mở lại link trong email hoặc liên hệ hỗ trợ.'], 403);
        }
        $api = new MBQ_API_Client();
        $data = $api->get_delivery($id, $token);
        if (!is_array($data) || !empty($data['error']) || ($data['order_id'] ?? '') !== $id || !isset($data['keys']) || !is_array($data['keys'])) {
            wp_send_json_error(['message' => 'Không thể mở sản phẩm. Link có thể không hợp lệ, đã hết hạn hoặc đơn chưa được giao. Vui lòng liên hệ hỗ trợ nếu đã thanh toán.'], 403);
        }
        $keys = array_values(array_filter($data['keys'], function ($key) { return is_string($key) && trim($key) !== ''; }));
        if (!$keys) {
            wp_send_json_error(['message' => 'Thông tin sản phẩm chưa sẵn sàng. Vui lòng liên hệ hỗ trợ và cung cấp mã đơn hàng.'], 409);
        }
        wp_send_json_success([
            'order_id' => $id,
            'product_name' => is_string($data['product_name'] ?? null) ? $data['product_name'] : 'Sản phẩm đã mua',
            'keys' => $keys,
            'delivered_at' => is_string($data['delivered_at'] ?? null) ? $data['delivered_at'] : '',
        ]);
    }
}
