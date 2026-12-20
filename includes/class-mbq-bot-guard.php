<?php
if (!defined('ABSPATH')) exit;

/**
 * Ép mọi sản phẩm có _mbq_bot_product_id đi qua popup Telegram Bot.
 *
 * Buybox chỉ ẩn nút "Thêm vào giỏ hàng" bằng CSS. Form vẫn còn và vẫn submit
 * được qua phím Enter ở ô số lượng, qua link ?add-to-cart=<id>, hoặc qua giỏ
 * hàng còn sót từ trước khi sản phẩm được gắn bot ID. Lớp này chặn ở server
 * nên mọi đường đó đều bị đóng, và đưa khách trở lại trang sản phẩm với popup
 * mở sẵn.
 */
class MBQ_Bot_Guard {

    public static function init() {
        add_filter('woocommerce_add_to_cart_validation', [__CLASS__, 'block_add_to_cart'], 10, 5);
        add_action('template_redirect', [__CLASS__, 'guard_cart_pages'], 5);
        add_filter('body_class', [__CLASS__, 'body_class']);
        add_action('wp_footer', [__CLASS__, 'footer_styles'], 99);
        // Do not allow a stale bot cart or an old order-pay link to bypass the
        // add-to-cart and cart-page guards.
        add_action('woocommerce_check_cart_items', [__CLASS__, 'block_checkout_with_bot_items']);
        add_action('woocommerce_before_pay_action', [__CLASS__, 'block_order_pay_with_bot_items']);
    }

    /**
     * Whether this specific order line is a bot-only purchase.
     *
     * Check the purchased variation and its parent, but never a sibling
     * variation: a regular variation remains purchasable on mixed products.
     */
    private static function is_bot_purchase_line($product_id, $variation_id = 0) {
        $product_id   = (int) $product_id;
        $variation_id = (int) $variation_id;

        // WooCommerce can pass the variation as product_id (for example in
        // add-to-cart AJAX), so normalize it to the parent first.
        if ($variation_id <= 0 && function_exists('wc_get_product')) {
            $maybe = wc_get_product($product_id);
            if ($maybe && method_exists($maybe, 'get_parent_id') && $maybe->get_parent_id() > 0) {
                $variation_id = $product_id;
                $product_id   = (int) $maybe->get_parent_id();
            }
        }

        if ($variation_id > 0) {
            $own = get_post_meta($variation_id, '_mbq_bot_product_id', true);
            if ($own !== '' && (int) $own > 0) {
                return true;
            }

            $parent = get_post_meta($product_id, '_mbq_bot_product_id', true);
            return $parent !== '' && (int) $parent > 0;
        }

        $own = get_post_meta($product_id, '_mbq_bot_product_id', true);
        return $own !== '' && (int) $own > 0;
    }

    /** Block checkout while a bot-only product remains in the cart. */
    public static function block_checkout_with_bot_items() {
        if (!function_exists('WC') || !WC()->cart) {
            return;
        }

        foreach (WC()->cart->get_cart() as $item) {
            $variation_id = !empty($item['variation_id']) ? (int) $item['variation_id'] : 0;
            if (self::is_bot_purchase_line($item['product_id'], $variation_id)) {
                wc_add_notice(
                    'Sản phẩm này chỉ đặt hàng qua Telegram. Vui lòng bấm nút Đặt hàng trên trang sản phẩm.',
                    'error'
                );
                return;
            }
        }
    }

    /** Block payment for existing orders that contain a bot-only product. */
    public static function block_order_pay_with_bot_items($order) {
        if (!is_a($order, 'WC_Order')) {
            return;
        }

        foreach ($order->get_items() as $item) {
            if (self::is_bot_purchase_line($item->get_product_id(), $item->get_variation_id())) {
                wc_add_notice(
                    'Đơn này có sản phẩm chỉ đặt hàng qua Telegram nên không thể thanh toán tại đây.',
                    'error'
                );
                return;
            }
        }
    }

    /**
     * Bot product ID của sản phẩm hoặc biến thể, 0 nếu không bán qua bot.
     *
     * Sản phẩm biến thể thường không có bot ID riêng — ID nằm trên từng biến
     * thể con. Nếu bất kỳ biến thể nào là của bot thì cả sản phẩm bị coi là
     * bán qua bot, để link ?add-to-cart=<id cha> cũng không lọt.
     */
    public static function bot_product_id($product_id, $variation_id = 0) {
        if ($variation_id) {
            $bot_id = get_post_meta($variation_id, '_mbq_bot_product_id', true);
            if ($bot_id !== '' && (int) $bot_id > 0) {
                return (int) $bot_id;
            }
        }

        if (!$product_id) {
            return 0;
        }

        $bot_id = get_post_meta($product_id, '_mbq_bot_product_id', true);
        if ($bot_id !== '' && (int) $bot_id > 0) {
            return (int) $bot_id;
        }

        if (!$variation_id && function_exists('wc_get_product')) {
            $product = wc_get_product($product_id);
            if ($product && $product->is_type('variable')) {
                foreach ($product->get_children() as $child_id) {
                    $child_bot_id = get_post_meta($child_id, '_mbq_bot_product_id', true);
                    if ($child_bot_id !== '' && (int) $child_bot_id > 0) {
                        return (int) $child_bot_id;
                    }
                }
            }
        }

        return 0;
    }

    /**
     * Trang sản phẩm có popup, kèm cờ để popup tự mở.
     */
    public static function product_popup_url($product_id) {
        $url = get_permalink($product_id);
        if (!$url) {
            return '';
        }
        return add_query_arg('mbq_open', '1', $url);
    }

    /**
     * Thông báo hướng dẫn khách sang bot.
     */
    public static function notice_html($product_name, $bot_product_id) {
        $name = $product_name ? '“' . esc_html($product_name) . '”' : 'Sản phẩm này';

        if ($bot_product_id > 0) {
            $url = MBQ_Telegram_Link::product_url($bot_product_id);
            return sprintf(
                '%s chỉ được đặt qua Telegram Bot. <a href="%s" target="_blank" rel="noopener noreferrer">Mở bot để đặt hàng</a>.',
                $name,
                esc_url($url)
            );
        }

        return sprintf('%s chỉ được đặt qua Telegram Bot.', $name);
    }

    /**
     * Chặn mọi request thêm giỏ: nút, phím Enter, ?add-to-cart=, AJAX.
     */
    public static function block_add_to_cart($passed, $product_id, $quantity, $variation_id = 0, $variations = array()) {
        if (!$passed) {
            return $passed;
        }

        $bot_id = self::bot_product_id($product_id, $variation_id);
        if (!$bot_id) {
            return $passed;
        }

        $product = wc_get_product($variation_id ? $variation_id : $product_id);
        $name = $product ? $product->get_name() : '';

        wc_add_notice(self::notice_html($name, $bot_id), 'error');

        return false;
    }

    /**
     * Xoá mọi dòng sản phẩm bot khỏi giỏ hiện tại và báo cho khách.
     *
     * Tách khỏi guard_cart_pages() để phần quyết định kiểm thử được mà không
     * cần thoát tiến trình bằng exit.
     *
     * @return array Danh sách dòng đã xoá, rỗng nếu giỏ không có sản phẩm bot.
     */
    public static function purge_bot_items() {
        $removed = array();

        foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
            $product_id   = isset($cart_item['product_id']) ? (int) $cart_item['product_id'] : 0;
            $variation_id = isset($cart_item['variation_id']) ? (int) $cart_item['variation_id'] : 0;

            $bot_id = self::bot_product_id($product_id, $variation_id);
            if (!$bot_id) {
                continue;
            }

            $product = isset($cart_item['data']) && is_object($cart_item['data']) ? $cart_item['data'] : null;
            $removed[] = array(
                'name'       => $product ? $product->get_name() : '',
                'bot_id'     => $bot_id,
                'product_id' => $product_id,
            );

            WC()->cart->remove_cart_item($cart_item_key);
        }

        if (empty($removed)) {
            return $removed;
        }

        $first   = $removed[0];
        $message = self::notice_html($first['name'], $first['bot_id']);
        if (count($removed) > 1) {
            $message = 'Các sản phẩm Telegram Bot đã được xoá khỏi giỏ hàng. ' . $message;
        }
        wc_add_notice($message, 'error');

        return $removed;
    }

    /**
     * Dọn sản phẩm bot khỏi giỏ sót rồi đưa khách về trang sản phẩm.
     *
     * Giỏ hàng có thể còn sản phẩm bot từ trước khi gắn bot ID. Chỉ xoá đúng
     * những dòng đó, giữ lại sản phẩm thường nếu có.
     */
    public static function guard_cart_pages() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        if (!function_exists('WC') || !WC()->cart) {
            return;
        }
        if (!is_cart() && !is_checkout()) {
            return;
        }

        $removed = self::purge_bot_items();
        if (empty($removed)) {
            return;
        }

        // Giỏ trống sau khi dọn: đưa khách về trang sản phẩm kèm cờ mở popup,
        // thay vì để họ đứng ở trang thanh toán trống.
        if (WC()->cart->is_empty()) {
            $target = self::product_popup_url($removed[0]['product_id']);
            if ($target) {
                wp_safe_redirect($target);
                exit;
            }
        }
    }

    /**
     * Đánh dấu body để CSS ẩn lối tắt vào giỏ hàng.
     */
    public static function body_class($classes) {
        if (!function_exists('is_product') || !is_product()) {
            return $classes;
        }

        $product_id = get_queried_object_id();
        if (!$product_id) {
            return $classes;
        }

        if (self::bot_product_id($product_id) > 0) {
            $classes[] = 'mbq-bot-product';
        }

        return $classes;
    }

    /**
     * Ẩn icon giỏ ở header trên trang sản phẩm bot.
     *
     * Thanh sticky của theme Win10 bấm vào nút "Đặt hàng" của plugin nên vẫn
     * giữ — nó mở popup, không vào giỏ.
     */
    public static function footer_styles() {
        if (!function_exists('is_product') || !is_product()) {
            return;
        }
        ?>
<style>
    body.mbq-bot-product .header-cart-link,
    body.mbq-bot-product .cart-item { display: none !important; }
</style>
        <?php
    }
}
