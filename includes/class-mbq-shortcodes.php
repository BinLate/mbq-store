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
        // The dedicated receipt route is rendered before theme output by
        // MBQ_Guest_Delivery. A shortcode elsewhere must not imply login is
        // required or turn order IDs/email into proof of purchase.
        return '<div class="woocommerce-info">Vui lòng mở link nhận hàng bảo mật trong email sau khi đơn được giao. Không cần đăng nhập. Nếu link đã hết hạn, vui lòng liên hệ hỗ trợ.</div>';
    }
}
