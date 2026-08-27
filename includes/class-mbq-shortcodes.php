<?php
if (!defined('ABSPATH')) exit;

class MBQ_Shortcodes {
    private $api;

    public function __construct() {
        $this->api = new MBQ_API_Client();
        
        add_shortcode('mbq_products', [$this, 'shortcode_products']);
        add_shortcode('mbq_product', [$this, 'shortcode_single_product']);
        add_shortcode('mbq_checkout', [$this, 'shortcode_checkout']);
        add_shortcode('mbq_delivery', [$this, 'shortcode_delivery']);
    }

    public function shortcode_products($atts) {
        return '<p>Tính năng xem toàn bộ sản phẩm bằng Shortcode đã bị gỡ bỏ trong v2. Vui lòng sử dụng giao diện cửa hàng (Shop) mặc định của WooCommerce.</p>';
    }
    
    public function shortcode_single_product($atts) {
        return '<p>Tính năng này đã bị gỡ bỏ trong v2. Vui lòng sử dụng trang sản phẩm mặc định của WooCommerce.</p>';
    }

    public function shortcode_checkout($atts) {
        return '<p>Tính năng này đã bị gỡ bỏ trong v2. Popup thanh toán sẽ tự động xuất hiện khi bấm "Mua ngay" trên trang sản phẩm WooCommerce.</p>';
    }

    public function shortcode_delivery($atts) {
        $order_id = isset($_GET['order_id']) ? sanitize_text_field($_GET['order_id']) : '';
        
        $my_account_url = wc_get_page_permalink('myaccount');
        if (!$my_account_url) {
            $my_account_url = home_url('/my-account/');
        }

        $delivery_tab_url = wc_get_endpoint_url('san-pham-da-mua', '', $my_account_url);
        
        if ($order_id) {
            $redirect_url = add_query_arg('view', $order_id, $delivery_tab_url);
        } else {
            $redirect_url = $delivery_tab_url;
        }

        if (!is_user_logged_in()) {
            return '<div class="woocommerce-info">Vui lòng đăng nhập để xem thông tin sản phẩm. <a href="' . esc_url(add_query_arg('redirect_to', urlencode($redirect_url), $my_account_url)) . '">Đăng nhập</a></div>';
        }
        
        // Output JS redirect because wp_redirect won't work in a shortcode if headers are sent
        return '<script>window.location.href = "' . esc_url($redirect_url) . '";</script><p>Đang chuyển hướng đến Tài khoản của bạn...</p>';
    }
}
