<?php
if (!defined('ABSPATH')) exit;

class MBQ_REST_API {
    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    public static function register_routes() {
        register_rest_route('mbq/v1', '/sync-price', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'sync_price_callback'],
            'permission_callback' => [__CLASS__, 'check_api_key'],
        ]);

        register_rest_route('mbq/v1', '/popup-config', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'popup_config_callback'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('mbq/v1', '/nonce', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_nonce_callback'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function check_api_key(WP_REST_Request $request) {
        $api_key = get_option('mbq_api_key', '');
        if (empty($api_key)) {
            return new WP_Error('mbq_unauthorized', 'API Key chua duoc cau hinh tren website.', ['status' => 401]);
        }

        $header_key = $request->get_header('x-api-key');
        if (!hash_equals((string) $api_key, (string) $header_key)) {
            return new WP_Error('mbq_unauthorized', 'API Key khong hop le.', ['status' => 401]);
        }

        return true;
    }

    public static function sync_price_callback(WP_REST_Request $request) {
        $params = $request->get_json_params();
        $bot_product_id = isset($params['bot_product_id']) ? intval($params['bot_product_id']) : 0;
        $new_price = isset($params['price']) ? floatval($params['price']) : 0;

        if (!$bot_product_id || $new_price <= 0) {
            return new WP_Error('mbq_invalid_data', 'Du lieu khong hop le.', ['status' => 400]);
        }

        $posts = get_posts([
            'post_type'    => ['product', 'product_variation'],
            'post_status'  => 'any',
            'numberposts'  => 1,
            'meta_key'     => '_mbq_bot_product_id',
            'meta_value'   => $bot_product_id,
            'meta_compare' => '=',
        ]);

        if (empty($posts)) {
            return new WP_Error('mbq_not_found', 'Khong tim thay san pham hoac bien the tuong ung.', ['status' => 404]);
        }

        $product = wc_get_product($posts[0]->ID);
        if (!$product) {
            return new WP_Error('mbq_not_found', 'Khong the lay thong tin san pham tu database.', ['status' => 404]);
        }

        $current_sale_price = $product->get_sale_price();
        if (empty($current_sale_price)) {
            $product->set_regular_price($new_price);
            $product->set_price($new_price);
            $updated_type = 'regular_price';
        } else {
            $product->set_sale_price($new_price);
            $product->set_price($new_price);
            $updated_type = 'sale_price';
        }

        $product->save();

        if ($product->is_type('variation')) {
            $parent_id = $product->get_parent_id();
            if ($parent_id) {
                wc_delete_product_transients($parent_id);
            }
        }

        return rest_ensure_response([
            'success' => true,
            'message' => 'Cap nhat gia thanh cong.',
            'product_id' => $product->get_id(),
            'bot_product_id' => $bot_product_id,
            'updated_type' => $updated_type,
            'new_price' => $new_price,
        ]);
    }

    public static function popup_config_callback(WP_REST_Request $request) {
        nocache_headers();

        $product_url = '';
        $bot_product_id = 0;
        $bot_category_id = 0;
        $link_mode = 'product';
        $product_id = intval($request->get_param('product_id'));
        $wc_product_id = MBQ_Telegram_Link::resolve_wc_product_id($product_id);

        if ($wc_product_id) {
            $context = MBQ_Telegram_Link::resolve_popup_telegram_context($wc_product_id);
            $product_url = $context['url'];
            $bot_product_id = intval($context['bot_product_id']);
            $bot_category_id = intval($context['bot_category_id']);
            $link_mode = $context['link_mode'] === 'category' ? 'category' : 'product';
        }

        $content = get_option('mbq_popup_content', '');
        if ($content === '') {
            $content = MBQ_Telegram_Link::default_popup_offers_html();
        } else {
            $content = MBQ_Telegram_Link::normalize_popup_offers_html($content);
        }

        return rest_ensure_response([
            'enabled' => get_option('mbq_popup_enabled', 'yes'),
            'delay' => intval(get_option('mbq_popup_delay', '5')) * 1000,
            'icon' => get_option('mbq_popup_icon', '🎁'),
            'title' => get_option('mbq_popup_title', 'Mua hàng qua Telegram Bot'),
            'desc' => get_option('mbq_popup_desc', 'Nhận nhiều khuyến mãi hấp dẫn khi mua hàng qua bot Telegram.'),
            'content' => wp_kses_post($content),
            'btn_text' => get_option('mbq_popup_btn_text', 'Mở Telegram Bot'),
            'default_url' => MBQ_Telegram_Link::default_url(),
            'product_url' => $product_url,
            'bot_product_id' => $bot_product_id,
            'bot_category_id' => $bot_category_id,
            'link_mode' => $link_mode,
            'bot_username' => MBQ_Telegram_Link::bot_username(),
            'wc_product_id' => $wc_product_id,
        ]);
    }

    public static function get_nonce_callback(WP_REST_Request $request) {
        nocache_headers();
        return rest_ensure_response([
            'nonce' => wp_create_nonce('mbq_store_action')
        ]);
    }
}
