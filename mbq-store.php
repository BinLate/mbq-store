<?php
/**
 * Plugin Name: MuaBanQuyen Store
 * Plugin URI:  https://muabanquyen.com
 * Description: Tích hợp thanh toán QR Telegram Bot với WooCommerce.
 * Version:     3.1.0
 * Author:      BinLate
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

define('MBQ_STORE_VERSION', '3.1.0');
define('MBQ_STORE_DIR', plugin_dir_path(__FILE__));
define('MBQ_STORE_URL', plugin_dir_url(__FILE__));

function mbq_store_asset_version($relative_path) {
    $file = MBQ_STORE_DIR . ltrim($relative_path, '/');
    return file_exists($file) ? (string) filemtime($file) : MBQ_STORE_VERSION;
}

// Includes
require_once MBQ_STORE_DIR . 'includes/class-mbq-telegram-link.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-facebook-link.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-settings.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-api-client.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-email.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-product-field.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-wc-hooks.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-rate-limit.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-ajax.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-shortcodes.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-rest-api.php';
require_once MBQ_STORE_DIR . 'includes/class-mbq-my-account.php';

// Init Settings
new MBQ_Settings();

// Init REST API
MBQ_REST_API::init();

// Add settings link to plugins page
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function($links) {
    $settings_link = '<a href="admin.php?page=mbq-store">Settings</a>';
    array_unshift($links, $settings_link);
    return $links;
});

// Init Product Fields & Hooks (Only if WooCommerce is active)
add_action('plugins_loaded', function() {
    if (class_exists('WooCommerce')) {
        MBQ_Product_Field::init();
        MBQ_WC_Hooks::init();
        MBQ_My_Account::init();
    }
});

// Init AJAX & Shortcodes
MBQ_Ajax::init();
new MBQ_Shortcodes();

// Ensure the [mbq_delivery] landing page exists (redirect target after checkout).
// Runs at most once thanks to the mbq_delivery_page_created flag.
function mbq_store_ensure_delivery_page() {
    if (get_option('mbq_delivery_page_created', '') === 'yes') {
        return;
    }
    if (!get_page_by_path('nhan-hang')) {
        wp_insert_post([
            'post_title'   => 'Nhận hàng',
            'post_content' => '<!-- wp:shortcode -->[row][col span="12" span__sm="12"][mbq_delivery][/col][/row]<!-- /wp:shortcode -->',
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_name'    => 'nhan-hang'
        ]);
    }
    update_option('mbq_delivery_page_created', 'yes');
}

register_activation_hook(__FILE__, 'mbq_store_activate');
function mbq_store_activate() {
    mbq_store_ensure_delivery_page();
    // Custom endpoints ("san-pham-da-mua") require a one-off rewrite flush,
    // which cannot run inside the activation hook itself.
    update_option('mbq_flush_rewrite_rules', 'yes');
}

// One-off permalink flush + delivery-page safety net on admin loads.
add_action('admin_init', function() {
    if (get_option('mbq_flush_rewrite_rules') === 'yes') {
        flush_rewrite_rules();
        delete_option('mbq_flush_rewrite_rules');
    }
    mbq_store_ensure_delivery_page();
});

// Enqueue Scripts & Styles
add_action('wp_enqueue_scripts', 'mbq_store_enqueue_scripts');
function mbq_store_enqueue_scripts() {
    $is_custom_endpoint = (function_exists('is_wc_endpoint_active') && is_wc_endpoint_active('san-pham-da-mua')) || (get_query_var('san-pham-da-mua', false) !== false);
    // Chỉ load CSS/JS nếu đang ở trang Single Product, Checkout/Delivery hoặc My Account
    if (is_product() || is_page('nhan-hang') || is_account_page() || $is_custom_endpoint || (is_object(get_post()) && has_shortcode(get_post()->post_content, 'mbq_delivery'))) {
        wp_enqueue_style('mbq-store-css', MBQ_STORE_URL . 'assets/css/mbq-store.css', [], mbq_store_asset_version('assets/css/mbq-store.css'));
        
        // jQuery is required
        wp_enqueue_script('jquery');
        
        wp_enqueue_script('mbq-popup-js', MBQ_STORE_URL . 'assets/js/mbq-popup.js', ['jquery'], mbq_store_asset_version('assets/js/mbq-popup.js'), true);
        wp_enqueue_script('mbq-countdown-js', MBQ_STORE_URL . 'assets/js/mbq-countdown.js', [], mbq_store_asset_version('assets/js/mbq-countdown.js'), true);
        
        $turnstile_key = get_option('mbq_turnstile_site_key', '');
        $dependencies = ['jquery', 'mbq-popup-js', 'mbq-countdown-js'];
        if (!empty($turnstile_key)) {
            wp_enqueue_script('cloudflare-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', [], null, true);
            wp_enqueue_script('mbq-turnstile-js', MBQ_STORE_URL . 'assets/js/mbq-turnstile.js', ['jquery', 'cloudflare-turnstile'], mbq_store_asset_version('assets/js/mbq-turnstile.js'), true);
            $dependencies[] = 'mbq-turnstile-js';
        }
        
        wp_enqueue_script('mbq-checkout-js', MBQ_STORE_URL . 'assets/js/mbq-checkout.js', $dependencies, mbq_store_asset_version('assets/js/mbq-checkout.js'), true);
        
        $my_account_url = wc_get_page_permalink('myaccount');
        if (!$my_account_url) {
            $my_account_url = home_url('/my-account/');
        }
        $delivery_url = wc_get_endpoint_url('san-pham-da-mua', '', $my_account_url);

        wp_localize_script('mbq-checkout-js', 'mbq_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'rest_url' => esc_url_raw(rest_url('mbq/v1/nonce')),
            'nonce'    => wp_create_nonce('mbq_store_action'),
            'is_logged_in' => is_user_logged_in(),
            'fb_link' => get_option('mbq_facebook_link', 'https://m.me/muabanquyen.software'),
            'bot_username' => get_option('mbq_bot_username', 'TestMBQ_bot'),
            'delivery_url' => $delivery_url,
            'turnstile_site_key' => $turnstile_key
        ]);
        
        if (is_account_page() || $is_custom_endpoint) {
            wp_enqueue_script('mbq-delivery-js', MBQ_STORE_URL . 'assets/js/mbq-delivery.js', ['jquery'], mbq_store_asset_version('assets/js/mbq-delivery.js'), true);
        }
    }
}

// Add Popup to footer on Product pages
add_action('wp_footer', function() {
    if (is_product() && class_exists('WooCommerce')) {
        $product_obj = wc_get_product(get_the_ID());
        if ($product_obj) {
            // Check if this product or its variations have a bot id
            $has_bot_id = false;
            if (get_post_meta($product_obj->get_id(), '_mbq_bot_product_id', true)) {
                $has_bot_id = true;
            } elseif ($product_obj->is_type('variable')) {
                $variations = $product_obj->get_available_variations();
                foreach ($variations as $var) {
                    if (get_post_meta($var['variation_id'], '_mbq_bot_product_id', true)) {
                        $has_bot_id = true;
                        break;
                    }
                }
            }
            
            if ($has_bot_id) {
                include MBQ_STORE_DIR . 'templates/popup-checkout.php';
            }
        }
    }
});

// Add Telegram promo popup to footer on all frontend pages if enabled
add_action('wp_footer', function() {
    if (!is_admin()) {
        include MBQ_STORE_DIR . 'templates/telegram-popup.php';
    }
});
