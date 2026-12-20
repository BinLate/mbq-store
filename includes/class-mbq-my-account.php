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

    /**
     * Shown when the account's email has not been verified yet.
     */
    private static function render_unverified_notice() {
        $user = wp_get_current_user();
        $nonce = wp_create_nonce('mbq_store_action');
        ?>
        <div class="mbq-verify-gate" style="max-width:640px;margin:0 auto;padding:24px;text-align:center;">
            <div style="font-size:44px;line-height:1;margin-bottom:12px;">📧</div>
            <h3 style="margin:0 0 10px;">Xác minh email để xem sản phẩm đã mua</h3>
            <p style="margin:0 0 6px;color:#4b5563;">
                Bên mình đã gửi link xác minh tới <strong><?php echo esc_html($user->user_email); ?></strong>.
            </p>
            <p style="margin:0 0 18px;color:#6b7280;font-size:14px;">
                Vui lòng kiểm tra hộp thư (kể cả thư rác) và bấm vào link trong email để mở khoá mục này.
            </p>
            <button type="button" id="mbq-resend-verify" class="button alt"
                    data-nonce="<?php echo esc_attr($nonce); ?>">Gửi lại email xác minh</button>
            <p id="mbq-resend-verify-msg" role="status" style="margin-top:12px;font-size:14px;"></p>
            <p style="margin-top:20px;font-size:14px;color:#6b7280;">
                Cần hỗ trợ? Liên hệ
                <a href="https://t.me/BinLate207" target="_blank" rel="noopener noreferrer">Telegram @BinLate207</a>
                hoặc Zalo <a href="https://zalo.me/0834564901" target="_blank" rel="noopener noreferrer">0834564901</a>.
            </p>
        </div>
        <script>
        (function () {
            var btn = document.getElementById('mbq-resend-verify');
            var msg = document.getElementById('mbq-resend-verify-msg');
            if (!btn || !msg) return;
            btn.addEventListener('click', function () {
                btn.disabled = true;
                msg.textContent = 'Đang gửi...';
                var body = new URLSearchParams({
                    action: 'mbq_resend_verify',
                    nonce: btn.getAttribute('data-nonce')
                });
                fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString()
                }).then(function (r) { return r.json(); }).then(function (res) {
                    msg.textContent = (res && res.data && res.data.message) ? res.data.message : 'Không gửi được email.';
                    if (!res || !res.success) { btn.disabled = false; }
                }).catch(function () {
                    msg.textContent = 'Không gửi được email. Vui lòng thử lại.';
                    btn.disabled = false;
                });
            });
        })();
        </script>
        <?php
    }

    public static function render_endpoint() {
        if (!is_user_logged_in()) {
            echo '<p>Vui lòng đăng nhập để xem thông tin sản phẩm.</p>';
            return;
        }

        MBQ_Email_Verify::render_status_notice();

        // Purchase history is keyed by email on the backend, so an unverified
        // address must not be treated as proof of ownership (account takeover
        // via a known-but-unowned email).
        if (!MBQ_Email_Verify::is_verified(get_current_user_id())) {
            self::render_unverified_notice();
            return;
        }

        $order_id = isset($_GET['view']) ? sanitize_text_field(wp_unslash($_GET['view'])) : '';
        $emails = self::get_user_emails();

        $api = new MBQ_API_Client();

        if ($order_id) {
            // Malformed IDs are rejected before any authenticated backend request.
            $order_id = MBQ_API_Client::validate_order_id($order_id);
            if ($order_id === '') {
                echo '<div class="woocommerce-error">Mã đơn hàng không hợp lệ.</div>';
                echo '<p><a href="' . esc_url(wc_get_endpoint_url('san-pham-da-mua')) . '" class="button">Quay lại danh sách</a></p>';
                return;
            }
            $delivery = $api->get_delivery_secure($order_id, $emails);
            if (!$delivery || isset($delivery['error'])) {
                echo '<div class="woocommerce-error">Không tìm thấy thông tin đơn hàng, hoặc bạn không có quyền truy cập.</div>';
                echo '<p><a href="' . esc_url(wc_get_endpoint_url('san-pham-da-mua')) . '" class="button">Quay lại danh sách</a></p>';
                return;
            }
            include MBQ_STORE_DIR . 'templates/my-purchase-detail.php';
        } else {
            $response = $api->get_customer_orders($emails);
            $orders_error = '';
            $orders = [];
            if (!is_array($response) || isset($response['error']) || !isset($response['orders']) || !is_array($response['orders'])) {
                $orders_error = 'Không thể tải danh sách đơn hàng lúc này. Vui lòng thử lại.';
            } else {
                $orders = $response['orders'];
            }
            include MBQ_STORE_DIR . 'templates/my-purchases.php';
        }
    }
}
