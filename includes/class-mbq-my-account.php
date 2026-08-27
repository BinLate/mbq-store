<?php
if (!defined('ABSPATH')) exit;

class MBQ_My_Account {
    public static function init() {
        // Register custom endpoint
        add_action('init', [__CLASS__, 'add_endpoints']);
        add_filter('query_vars', [__CLASS__, 'add_query_vars']);

        // Add to My Account menu
        add_filter('woocommerce_account_menu_items', [__CLASS__, 'add_menu_item']);

        // Bypass WooCommerce logout confirmation page
        add_filter('woocommerce_get_endpoint_url', [__CLASS__, 'customize_logout_url'], 10, 4);

        // Render endpoint content
        add_action('woocommerce_account_san-pham-da-mua_endpoint', [__CLASS__, 'render_endpoint']);
    }

    public static function add_endpoints() {
        add_rewrite_endpoint('san-pham-da-mua', EP_ROOT | EP_PAGES);
    }

    public static function add_query_vars($vars) {
        $vars[] = 'san-pham-da-mua';
        return $vars;
    }

    public static function add_menu_item($items) {
        $new_items = [];
        
        // 1. Dashboard
        if (isset($items['dashboard'])) {
            $new_items['dashboard'] = $items['dashboard'];
        } else {
            $new_items['dashboard'] = __('Dashboard', 'woocommerce');
        }

        // 2. Custom Endpoint: Purchased Products
        $new_items['san-pham-da-mua'] = '🎁 Sản phẩm đã mua';

        // 3. Account Details
        if (isset($items['edit-account'])) {
            $new_items['edit-account'] = $items['edit-account'];
        } else {
            $new_items['edit-account'] = __('Account details', 'woocommerce');
        }

        // 4. Logout
        if (isset($items['customer-logout'])) {
            $new_items['customer-logout'] = $items['customer-logout'];
        } else {
            $new_items['customer-logout'] = __('Logout', 'woocommerce');
        }

        return $new_items;
    }

    public static function customize_logout_url($url, $endpoint, $value, $permalink) {
        if ($endpoint === 'customer-logout') {
            // Generate standard WordPress logout URL with a valid nonce, redirecting back to My Account
            return wp_logout_url(wc_get_page_permalink('myaccount'));
        }
        return $url;
    }

    public static function get_user_emails() {
        if (!is_user_logged_in()) return [];
        $user = wp_get_current_user();
        return [$user->user_email];
    }

    public static function render_endpoint() {
        if (!is_user_logged_in()) {
            echo '<p>Vui lòng đăng nhập để xem thông tin sản phẩm.</p>';
            return;
        }

        $order_id = isset($_GET['view']) ? sanitize_text_field($_GET['view']) : '';
        $emails = self::get_user_emails();

        $api = new MBQ_API_Client();

        if ($order_id) {
            $delivery = $api->get_delivery_secure($order_id, $emails);
            if (!$delivery || isset($delivery['error'])) {
                echo '<div class="woocommerce-error">Không tìm thấy thông tin đơn hàng, hoặc bạn không có quyền truy cập.</div>';
                echo '<p><a href="' . esc_url(wc_get_endpoint_url('san-pham-da-mua')) . '" class="button">Quay lại danh sách</a></p>';
                return;
            }
            include MBQ_STORE_DIR . 'templates/my-purchase-detail.php';
        } else {
            $response = $api->get_customer_orders($emails);
            $orders = isset($response['orders']) ? $response['orders'] : [];
            include MBQ_STORE_DIR . 'templates/my-purchases.php';
        }
    }
}
