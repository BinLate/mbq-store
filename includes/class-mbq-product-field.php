<?php
if (!defined('ABSPATH')) exit;

class MBQ_Product_Field {
    public static function init() {
        // Simple Product
        add_action('woocommerce_product_options_general_product_data', [__CLASS__, 'add_simple_field']);
        add_action('woocommerce_process_product_meta', [__CLASS__, 'save_simple_field']);
        
        // Variable Product
        add_action('woocommerce_product_after_variable_attributes', [__CLASS__, 'add_variation_field'], 10, 3);
        add_action('woocommerce_save_product_variation', [__CLASS__, 'save_variation_field'], 10, 2);
    }

    public static function add_simple_field() {
        echo '<div class="options_group">';
        woocommerce_wp_text_input([
            'id'          => '_mbq_bot_product_id',
            'label'       => 'ID Sản Phẩm Telegram',
            'description' => 'Nhập ID (số nguyên) của sản phẩm tương ứng trong Bot Telegram. Nếu nhập, SP sẽ mua qua Bot.',
            'desc_tip'    => true,
            'type'        => 'number',
        ]);
        echo '</div>';
    }

    public static function save_simple_field($post_id) {
        if (isset($_POST['_mbq_bot_product_id'])) {
            update_post_meta($post_id, '_mbq_bot_product_id', sanitize_text_field($_POST['_mbq_bot_product_id']));
            if (class_exists('MBQ_Telegram_Link')) {
                MBQ_Telegram_Link::clear_bot_category_cache($post_id);
            }
        }
    }

    public static function add_variation_field($loop, $variation_data, $variation) {
        echo '<div class="options_group form-row form-row-full">';
        woocommerce_wp_text_input([
            'id'          => "_mbq_bot_product_id[{$loop}]",
            'label'       => 'ID Sản Phẩm Telegram',
            'description' => 'Nhập ID (số nguyên) cho biến thể này.',
            'desc_tip'    => true,
            'type'        => 'number',
            'wrapper_class' => 'form-row form-row-full',
            'value'       => get_post_meta($variation->ID, '_mbq_bot_product_id', true),
        ]);
        echo '</div>';
    }

    public static function save_variation_field($variation_id, $i) {
        if (isset($_POST['_mbq_bot_product_id'][$i])) {
            update_post_meta($variation_id, '_mbq_bot_product_id', sanitize_text_field($_POST['_mbq_bot_product_id'][$i]));
            if (class_exists('MBQ_Telegram_Link')) {
                MBQ_Telegram_Link::clear_bot_category_cache($variation_id);
            }
        }
    }
}
