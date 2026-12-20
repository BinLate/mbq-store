<?php
if (!defined('ABSPATH')) exit;

class MBQ_Facebook_Link {
    public static function default_base_url() {
        return 'https://m.me/muabanquyengiare';
    }

    public static function base_url() {
        $link = trim((string) get_option('mbq_facebook_link', ''));
        if ($link === '') {
            return self::default_base_url();
        }

        $parts = wp_parse_url($link);
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return self::default_base_url();
        }

        $base = $parts['scheme'] . '://' . $parts['host'];
        if (!empty($parts['path'])) {
            $base .= untrailingslashit($parts['path']);
        }

        return $base;
    }

    /**
     * Messenger inbox URL with SKU ref for product CTAs.
     *
     * @param WC_Product|null $product Product.
     * @return string
     */
    public static function inbox_url($product = null) {
        if (!$product instanceof WC_Product) {
            global $product;
        }

        $sku = ($product instanceof WC_Product) ? (string) $product->get_sku() : '';
        $base = self::base_url();
        $separator = (strpos($base, '?') !== false) ? '&' : '?';

        return $base . $separator . 'ref=' . rawurlencode($sku);
    }

    /**
     * Build inbox URL from a raw SKU (variation sync in JS).
     *
     * @param string $sku Product or variation SKU.
     * @return string
     */
    public static function inbox_url_for_sku($sku) {
        $base = self::base_url();
        $separator = (strpos($base, '?') !== false) ? '&' : '?';

        return $base . $separator . 'ref=' . rawurlencode((string) $sku);
    }
}
