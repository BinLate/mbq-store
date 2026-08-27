<?php
if (!defined('ABSPATH')) exit;

class MBQ_Telegram_Link {
    public static function bot_username() {
        $username = get_option('mbq_bot_username', 'MuaBanQuyen_bot');
        if (empty($username)) {
            $username = 'MuaBanQuyen_bot';
        }
        return ltrim(sanitize_text_field($username), '@');
    }

    public static function default_url() {
        return 'https://t.me/' . rawurlencode(self::bot_username());
    }

    /**
     * Resolve WooCommerce product ID on single product pages, including custom templates.
     */
    public static function resolve_wc_product_id($product_id = 0) {
        if (!class_exists('WooCommerce')) {
            return 0;
        }

        $product_id = intval($product_id);
        if ($product_id > 0 && wc_get_product($product_id)) {
            return $product_id;
        }

        if (function_exists('is_product') && is_product()) {
            $queried_id = get_queried_object_id();
            if ($queried_id && wc_get_product($queried_id)) {
                return intval($queried_id);
            }
        }

        if (function_exists('is_singular') && is_singular('product')) {
            $queried_id = get_queried_object_id();
            if ($queried_id && wc_get_product($queried_id)) {
                return intval($queried_id);
            }
        }

        global $product;
        if ($product && is_a($product, 'WC_Product')) {
            return intval($product->get_id());
        }

        $post_id = get_the_ID();
        if ($post_id && get_post_type($post_id) === 'product' && wc_get_product($post_id)) {
            return intval($post_id);
        }

        return 0;
    }

    /**
     * Resolve Telegram bot product ID from a WooCommerce product or variation.
     */
    public static function resolve_bot_product_id($wc_product_id) {
        $wc_product_id = intval($wc_product_id);
        if ($wc_product_id <= 0) {
            return 0;
        }

        $product = wc_get_product($wc_product_id);
        if (!$product) {
            return 0;
        }

        $bot_id = get_post_meta($product->get_id(), '_mbq_bot_product_id', true);
        if (!empty($bot_id)) {
            return intval($bot_id);
        }

        if ($product->is_type(array('variable', 'variable-subscription'))) {
            foreach ($product->get_children() as $variation_id) {
                $variation_bot_id = get_post_meta($variation_id, '_mbq_bot_product_id', true);
                if (!empty($variation_bot_id)) {
                    return intval($variation_bot_id);
                }
            }
        }

        return 0;
    }

    public static function product_url($bot_product_id, $locale = 'vi') {
        $bot_product_id = intval($bot_product_id);
        if ($bot_product_id <= 0) {
            return '';
        }

        return 'https://t.me/' . rawurlencode(self::bot_username())
            . '?start=product_' . $bot_product_id . '_' . sanitize_key($locale ?: 'vi');
    }

    public static function category_url($bot_category_id, $locale = 'vi') {
        $bot_category_id = intval($bot_category_id);
        if ($bot_category_id <= 0) {
            return '';
        }

        return 'https://t.me/' . rawurlencode(self::bot_username())
            . '?start=cat_' . $bot_category_id . '_' . sanitize_key($locale ?: 'vi');
    }

    public static function url_for_wc_product($wc_product_id, $locale = 'vi') {
        $bot_id = self::resolve_bot_product_id($wc_product_id);
        if ($bot_id <= 0) {
            return '';
        }
        return self::product_url($bot_id, $locale);
    }

    /**
     * Distinct bot product IDs mapped on a variable product's variations (and parent meta if set).
     *
     * @param WC_Product $product
     * @return int[]
     */
    public static function collect_variation_bot_product_ids($product) {
        if (!$product || !is_a($product, 'WC_Product')) {
            return array();
        }

        $ids = array();
        $parent_bot_id = intval(get_post_meta($product->get_id(), '_mbq_bot_product_id', true));
        if ($parent_bot_id > 0) {
            $ids[$parent_bot_id] = true;
        }

        if ($product->is_type(array('variable', 'variable-subscription'))) {
            foreach ($product->get_children() as $variation_id) {
                $variation_bot_id = intval(get_post_meta($variation_id, '_mbq_bot_product_id', true));
                if ($variation_bot_id > 0) {
                    $ids[$variation_bot_id] = true;
                }
            }
        }

        return array_map('intval', array_keys($ids));
    }

    /**
     * @param WC_Product|null $product
     */
    public static function is_multi_bot_variant_product($product) {
        if (!$product || !is_a($product, 'WC_Product')) {
            return false;
        }
        if (!$product->is_type(array('variable', 'variable-subscription'))) {
            return false;
        }
        return count(self::collect_variation_bot_product_ids($product)) >= 2;
    }

    /**
     * Resolve bot category ID for a WC product (cache on parent meta `_mbq_bot_category_id`).
     */
    public static function resolve_bot_category_id($wc_product_id) {
        $wc_product_id = intval($wc_product_id);
        if ($wc_product_id <= 0 || !class_exists('WooCommerce')) {
            return 0;
        }

        $product = wc_get_product($wc_product_id);
        if (!$product) {
            return 0;
        }

        $cache_product_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
        if ($cache_product_id <= 0) {
            $cache_product_id = $product->get_id();
        }

        $cached = intval(get_post_meta($cache_product_id, '_mbq_bot_category_id', true));
        if ($cached > 0) {
            return $cached;
        }

        $parent = ($cache_product_id === $product->get_id()) ? $product : wc_get_product($cache_product_id);
        if (!$parent) {
            $parent = $product;
        }

        $bot_ids = self::collect_variation_bot_product_ids($parent);
        if (empty($bot_ids)) {
            return 0;
        }

        if (!class_exists('MBQ_API_Client')) {
            return 0;
        }

        $client = new MBQ_API_Client();
        $category_votes = array();

        foreach ($bot_ids as $bot_id) {
            $response = $client->get_product($bot_id);
            if (!is_array($response) || !empty($response['error'])) {
                continue;
            }
            $category_id = isset($response['category_id']) ? intval($response['category_id']) : 0;
            if ($category_id <= 0) {
                continue;
            }
            if (!isset($category_votes[$category_id])) {
                $category_votes[$category_id] = 0;
            }
            $category_votes[$category_id]++;
        }

        if (empty($category_votes)) {
            return 0;
        }

        arsort($category_votes);
        $category_ids = array_keys($category_votes);
        $resolved = intval($category_ids[0]);

        if (count($category_ids) > 1) {
            error_log(
                'MBQ Store: variation bot products map to multiple categories for WC product '
                . $cache_product_id . '; using majority category_id=' . $resolved
            );
        }

        if ($resolved > 0) {
            update_post_meta($cache_product_id, '_mbq_bot_category_id', $resolved);
        }

        return $resolved;
    }

    /**
     * Clear cached bot category on a WC parent product.
     */
    public static function clear_bot_category_cache($wc_product_id) {
        $wc_product_id = intval($wc_product_id);
        if ($wc_product_id <= 0) {
            return;
        }

        $product = function_exists('wc_get_product') ? wc_get_product($wc_product_id) : null;
        $parent_id = $wc_product_id;
        if ($product && $product->is_type('variation')) {
            $parent_id = $product->get_parent_id() ?: $wc_product_id;
        }

        delete_post_meta($parent_id, '_mbq_bot_category_id');
    }

    /**
     * Resolve popup CTA URL + metadata for a WC product page.
     *
     * @return array{url:string,link_mode:string,bot_product_id:int,bot_category_id:int}
     */
    public static function resolve_popup_telegram_context($wc_product_id, $locale = 'vi') {
        $result = array(
            'url' => self::default_url(),
            'link_mode' => 'product',
            'bot_product_id' => 0,
            'bot_category_id' => 0,
        );

        $wc_product_id = intval($wc_product_id);
        if ($wc_product_id <= 0 || !class_exists('WooCommerce')) {
            return $result;
        }

        $product = wc_get_product($wc_product_id);
        if (!$product) {
            return $result;
        }

        $bot_product_id = self::resolve_bot_product_id($wc_product_id);
        $result['bot_product_id'] = $bot_product_id;

        if (self::is_multi_bot_variant_product($product)) {
            $category_id = self::resolve_bot_category_id($wc_product_id);
            if ($category_id > 0) {
                $cat_url = self::category_url($category_id, $locale);
                if ($cat_url !== '') {
                    $result['url'] = $cat_url;
                    $result['link_mode'] = 'category';
                    $result['bot_category_id'] = $category_id;
                    return $result;
                }
            }
        }

        if ($bot_product_id > 0) {
            $product_url = self::product_url($bot_product_id, $locale);
            if ($product_url !== '') {
                $result['url'] = $product_url;
            }
        }

        return $result;
    }

    public static function resolve_popup_telegram_url($wc_product_id, $locale = 'vi') {
        $context = self::resolve_popup_telegram_context($wc_product_id, $locale);
        return $context['url'];
    }

    /** Inner HTML for <ul class="popup-offers"> — matches original popup markup. */
    public static function default_popup_offers_html() {
        return '<li>🎉 Thưởng nạp ví <strong>10%</strong></li>'
            . '<li>🎫 Cào thẻ voucher sau khi mua hàng nhận mã giảm giá'
            . '<ul class="sub-offers">'
            . '<li>💸 Voucher <strong>5K, 10K, 20K</strong></li>'
            . '<li>🔥 Giảm giá <strong>10%, 20%</strong></li>'
            . '</ul></li>';
    }

    /**
     * Normalize admin HTML to inner <li> fragments for ul.popup-offers.
     */
    public static function normalize_popup_offers_html($content) {
        $content = trim((string) $content);
        if ($content === '') {
            return self::default_popup_offers_html();
        }

        // Undo previous mbq-* markup if still saved in DB.
        $content = preg_replace('/\bmbq-sub-offers\b/', 'sub-offers', $content);
        $content = preg_replace('/\bmbq-offers-list\b/', 'popup-offers', $content);
        $content = preg_replace('/<span class="mbq-offer-emoji"[^>]*>(.*?)<\/span>/is', '$1 ', $content);
        $content = preg_replace('/<\/?span class="mbq-offer-text"[^>]*>/i', '', $content);
        $content = preg_replace('/<\/?div class="mbq-offer-body"[^>]*>/i', '', $content);
        $content = preg_replace('/<span class="mbq-offer-chip"[^>]*>(.*?)<\/span>/is', '$1', $content);
        $content = preg_replace('/\sclass="mbq-offer-item(?:[^"]*)"/i', '', $content);

        // wp_editor often saves a wrapping <ul> — keep only its children.
        if (preg_match('/^<ul[^>]*>(.*)<\/ul>\s*$/is', $content, $matches)) {
            $content = trim($matches[1]);
        }

        // Legacy: bare <li> list without outer <ul>.
        if (stripos($content, '<li') !== false && stripos($content, '<ul') === false) {
            return $content;
        }

        return $content;
    }
}
