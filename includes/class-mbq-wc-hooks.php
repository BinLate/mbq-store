<?php
if (!defined('ABSPATH')) exit;

/**
 * Buybox CTAs on WooCommerce product pages:
 * - Đặt hàng + Telegram: only when product/variation has _mbq_bot_product_id
 * - Facebook (.btn-late01): shown even without bot ID (if setting enabled)
 */
class MBQ_WC_Hooks {
    /**
     * Track which products have already had their buybox rating rendered in this request.
     *
     * @var array<int, bool>
     */
    private static $rendered_ratings = [];

    public static function init() {
        add_filter('woocommerce_out_of_stock_message', [__CLASS__, 'out_of_stock_message']);
        add_filter('woocommerce_get_availability_text', [__CLASS__, 'availability_text'], 20, 2);
        add_action('woocommerce_after_add_to_cart_button', [__CLASS__, 'add_buy_now_button'], 10);
        add_action('woocommerce_after_add_to_cart_form', [__CLASS__, 'render_non_bot_buybox_rating'], 20);
        add_action('woocommerce_single_product_summary', [__CLASS__, 'render_out_of_stock_buybox_rating'], 35);
        add_shortcode('muahangtrenfb', [__CLASS__, 'render_facebook_shortcode']);
    }

    /** Shared storefront copy; does not change availability or the stock CSS class. */
    public static function stock_out_of_stock_text() {
        $text = get_option('mbq_stock_out_of_stock_text', 'Sản phẩm tạm hết hàng.');
        return is_string($text) && trim($text) !== '' ? $text : 'Sản phẩm tạm hết hàng.';
    }

    public static function out_of_stock_message($message) {
        return function_exists('is_product') && is_product()
            ? self::stock_out_of_stock_text() : $message;
    }

    public static function availability_text($text, $product) {
        if (!$product || $product->is_in_stock()) {
            return $text;
        }
        $parent_id = $product->get_parent_id() ?: $product->get_id();
        $on_product = function_exists('is_product') && is_product()
            && (int) get_queried_object_id() === (int) $parent_id;
        // WooCommerce also builds variation availability through its AJAX endpoint.
        $variation_ajax = isset($_GET['wc-ajax'], $_POST['product_id'])
            && is_string($_GET['wc-ajax']) && $_GET['wc-ajax'] === 'get_variation'
            && is_scalar($_POST['product_id']) && absint($_POST['product_id']) === (int) $parent_id;
        return $on_product || $variation_ajax ? self::stock_out_of_stock_text() : $text;
    }

    /**
     * Render win10-cro buybox star rating after cart form for non-bot products (directly above viewing count).
     */
    public static function render_non_bot_buybox_rating() {
        global $product;
        if (!$product || !is_a($product, 'WC_Product')) {
            $queried_id = get_queried_object_id();
            if ($queried_id) {
                $product = wc_get_product($queried_id);
            }
        }
        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }

        // Variable products already have this rendered inside single_variation_wrap by the theme
        if ($product->is_type('variable') || $product->is_type('variable-subscription')) {
            return;
        }

        $bot_id = get_post_meta($product->get_id(), '_mbq_bot_product_id', true);
        if (!empty($bot_id)) {
            return;
        }

        self::render_buybox_rating_html($product);
    }

    /**
     * Render win10-cro buybox star rating when product is out-of-stock (when cart form is not rendered).
     */
    public static function render_out_of_stock_buybox_rating() {
        global $product;
        if (!$product || !is_a($product, 'WC_Product')) {
            $queried_id = get_queried_object_id();
            if ($queried_id) {
                $product = wc_get_product($queried_id);
            }
        }
        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }

        // If product is simple and in stock, woocommerce_after_add_to_cart_form handles it
        if ($product->is_in_stock() && !$product->is_type('variable') && !$product->is_type('variable-subscription')) {
            return;
        }

        // If already rendered, skip
        if (!empty(self::$rendered_ratings[$product->get_id()])) {
            return;
        }

        self::render_buybox_rating_html($product);
    }

    /**
     * Get rating data from WooCommerce or custom review plugins (e.g. BPR).
     *
     * @param int             $product_id Product ID.
     * @param WC_Product|null $product    Product instance.
     * @return array
     */
    public static function get_product_rating_data($product_id, $product = null) {
        if (!$product && $product_id) {
            $product = wc_get_product($product_id);
        }

        $rating_count = 0;
        $review_count = 0;
        $average      = 0.0;

        if ($product && is_a($product, 'WC_Product')) {
            $rating_count = (int) $product->get_rating_count();
            $review_count = (int) $product->get_review_count();
            $average      = (float) $product->get_average_rating();
        }

        // BPR's filtered summary is authoritative, including when it reports
        // zero reviews. Do not resurrect stale WooCommerce post-meta values
        // when every historical review for the product has been excluded.
        if ($product_id && class_exists('BPR_ReviewModel') && is_callable(['BPR_ReviewModel', 'get_summary'])) {
            $summary = BPR_ReviewModel::get_summary((int) $product_id);
            $count   = max(0, (int) ($summary['total'] ?? 0));
            $average = $count > 0 ? max(0.0, (float) ($summary['average'] ?? 0)) : 0.0;

            return [
                'count'      => $count,
                'average'    => $average,
                'has_rating' => ($count > 0 && $average > 0),
            ];
        }

        // 1. Fallback to WooCommerce post meta
        if ($average <= 0 && $product_id) {
            $meta_avg = get_post_meta($product_id, '_wc_average_rating', true);
            if ($meta_avg !== '') {
                $average = (float) $meta_avg;
            }
        }
        if ($review_count <= 0 && $product_id) {
            $meta_rc = get_post_meta($product_id, '_wc_review_count', true);
            if ($meta_rc !== '') {
                $review_count = (int) $meta_rc;
            }
        }

        // 2. Fallback to BPR (Binlate Product Reviews) post meta
        if ($average <= 0 && $product_id) {
            foreach (['_bpr_rating', '_bpr_average_rating', '_bpr_rating_average', '_bpr_avg_rating', 'bpr_rating_average'] as $k) {
                $bpr_avg = get_post_meta($product_id, $k, true);
                if (!empty($bpr_avg)) {
                    $average = (float) $bpr_avg;
                    break;
                }
            }
        }
        if ($review_count <= 0 && $product_id) {
            foreach (['_bpr_reviews_count', '_bpr_review_count', '_bpr_count', '_bpr_total_reviews', 'bpr_review_count'] as $k) {
                $bpr_cnt = get_post_meta($product_id, $k, true);
                if (!empty($bpr_cnt)) {
                    $review_count = (int) $bpr_cnt;
                    break;
                }
            }
        }

        // 3. Fallback to BPR database table if exists
        if (($average <= 0 || $review_count <= 0) && $product_id) {
            global $wpdb;
            $bpr_table = $wpdb->prefix . 'bpr_reviews';
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $bpr_table));
            if ($table_exists === $bpr_table) {
                $stats = $wpdb->get_row($wpdb->prepare(
                    "SELECT COUNT(*) as count, AVG(rating) as avg_rating FROM {$bpr_table} WHERE product_id = %d AND status = 'approved'",
                    $product_id
                ));
                if ($stats && $stats->count > 0) {
                    if ($review_count <= 0) $review_count = (int) $stats->count;
                    if ($average <= 0) $average = (float) $stats->avg_rating;
                }
            }
        }

        $count = $review_count > 0 ? $review_count : $rating_count;
        return [
            'count'      => $count,
            'average'    => $average,
            'has_rating' => ($count > 0 && $average > 0),
        ];
    }

    /**
     * Render win10-cro buybox star rating HTML.
     *
     * @param WC_Product|null $product Product.
     */
    public static function render_buybox_rating_html($product = null) {
        if (!$product || !is_a($product, 'WC_Product')) {
            global $product;
        }
        if (!$product || !is_a($product, 'WC_Product')) {
            $queried_id = get_queried_object_id();
            if ($queried_id) {
                $product = wc_get_product($queried_id);
            }
        }
        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }

        $pid = $product->get_id();
        if (!empty(self::$rendered_ratings[$pid])) {
            return;
        }

        $stats = self::get_product_rating_data($pid, $product);
        if (!$stats['has_rating']) {
            return;
        }

        self::$rendered_ratings[$pid] = true;

        $average        = $stats['average'];
        $count          = $stats['count'];
        $rating_val     = number_format($average, 2, '.', '');
        $rating_display = number_format($average, 1, '.', '');
        $percentage     = round(($average / 5) * 100, 1);

        echo '<div class="win10-cro-buybox-rating">';
        echo '<div class="win10-cro-buybox-rating__stars">';
        echo '<div class="star-rating" role="img" aria-label="' . esc_attr(sprintf(__('Được xếp hạng %s 5 sao', 'mbq-store'), $rating_val)) . '">';
        echo '<span style="width:' . esc_attr($percentage) . '%"><strong class="rating">' . esc_html($rating_val) . '</strong> trên 5 dựa trên <span class="rating">' . esc_html($count) . '</span> đánh giá</span>';
        echo '</div>';
        echo '</div>';
        echo '<span class="win10-cro-buybox-rating__average">' . esc_html($rating_display) . '</span>';
        echo '<a href="#w10-cro-reviews" class="win10-cro-buybox-rating__count">(' . esc_html($count) . ' ' . esc_html__('đánh giá', 'mbq-store') . ')</a>';
        echo '</div>';
    }



    public static function render_facebook_shortcode() {
        ob_start();
        self::echo_facebook_button(null, true);
        return ob_get_clean();
    }

    /**
     * Echo Facebook inbox CTA (same markup as former theme muahangtrenfacebook).
     *
     * @param WC_Product|null $product Product.
     * @param bool            $force_visible Skip display:none for shortcode.
     */
    public static function echo_facebook_button($product = null, $force_visible = false) {
        if (!MBQ_Settings::show_facebook_buy_button()) {
            return;
        }
        if (!$product || !is_a($product, 'WC_Product')) {
            global $product;
        }
        if (!$product || !is_a($product, 'WC_Product')) {
            $queried_id = get_queried_object_id();
            if ($queried_id) {
                $product = wc_get_product($queried_id);
            }
        }
        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }

        $style = $force_visible ? '' : ' style="display: none;"';
        printf(
            '<a class="btn-late01 mbq-buy-facebook-btn" rel="noopener noreferrer" href="%s" target="_blank"%s>► Đặt hàng qua inbox Facebook</a>',
            esc_url(MBQ_Facebook_Link::inbox_url($product)),
            $style
        );
    }

    /**
     * Products without bot ID: Facebook only (no Đặt hàng / Telegram / hide-cart).
     */
    private static function render_facebook_only_buybox($product, $is_variable) {
        if (!MBQ_Settings::show_facebook_buy_button()) {
            return;
        }

        $is_in_stock = $is_variable ? true : $product->is_in_stock();
        if (!$is_variable && !$is_in_stock) {
            return;
        }

        $fb_url = MBQ_Facebook_Link::inbox_url($product);
        $fb_base = esc_js(MBQ_Facebook_Link::base_url());
        $fb_display = $is_in_stock ? 'block' : 'none';

        echo '<a class="btn-late01 mbq-buy-facebook-btn" rel="noopener noreferrer"
                href="' . esc_url($fb_url) . '"
                target="_blank"
                style="display: ' . $fb_display . '; margin-top: 10px; margin-bottom: 10px;">
              ► Đặt hàng qua inbox Facebook
              </a>';

        if (!$is_variable) {
            return;
        }

        // Variable without any bot ID: hide FB only when selected variation is OOS.
        wc_enqueue_js("
            var \$form = jQuery('form.cart');
            var \$fbBtn = \$form.find('.mbq-buy-facebook-btn');
            var fbBase = '" . $fb_base . "';

            function mbqFacebookUrlForSku(sku) {
                sku = sku || '';
                var sep = fbBase.indexOf('?') >= 0 ? '&' : '?';
                return fbBase + sep + 'ref=' + encodeURIComponent(sku);
            }

            function mbqIsVariationOos(variation) {
                if (!variation) return false;
                if (variation.is_in_stock === false) return true;
                if (variation.is_purchasable === false && variation.is_in_stock !== true) return true;
                if (variation.availability_html && /out-of-stock|hết hàng/i.test(variation.availability_html)) {
                    return true;
                }
                return false;
            }

            jQuery('.variations_form').on('found_variation', function(event, variation) {
                var sku = (variation && variation.sku) ? variation.sku : '';
                if (mbqIsVariationOos(variation)) {
                    \$form.addClass('mbq-buybox-oos');
                    \$form.find('.woocommerce-variation-add-to-cart').addClass('mbq-buybox-oos');
                    \$fbBtn.hide();
                    return;
                }
                \$form.removeClass('mbq-buybox-oos');
                \$form.find('.woocommerce-variation-add-to-cart').removeClass('mbq-buybox-oos');
                \$fbBtn.attr('href', mbqFacebookUrlForSku(sku)).css('display', 'flex').show();
            });

            jQuery('.variations_form').on('reset_image reset_data hide_variation', function() {
                \$form.removeClass('mbq-buybox-oos');
                \$form.find('.woocommerce-variation-add-to-cart').removeClass('mbq-buybox-oos');
                \$fbBtn.attr('href', mbqFacebookUrlForSku('')).css('display', 'flex').show();
            });

            setTimeout(function() {
                var \$vform = jQuery('.variations_form');
                if (!\$vform.length) return;
                var selected_id = \$vform.find('input[name=\"variation_id\"]').val();
                if (!selected_id || parseInt(selected_id, 10) <= 0) return;
                var variationsData = \$vform.data('product_variations');
                if (!variationsData || !Array.isArray(variationsData)) return;
                var matched = variationsData.find(function(v) {
                    return String(v.variation_id) === String(selected_id);
                });
                if (matched) {
                    \$vform.trigger('found_variation', [matched]);
                }
            }, 50);
        ");
    }

    public static function add_buy_now_button() {
        global $product;

        if (!$product || !is_a($product, 'WC_Product')) {
            $queried_id = get_queried_object_id();
            if ($queried_id) {
                $product = wc_get_product($queried_id);
            }
        }

        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }

        $bot_id = get_post_meta($product->get_id(), '_mbq_bot_product_id', true);
        $is_variable = $product->is_type(array('variable', 'variable-subscription'));
        $is_bot_product = !empty($bot_id);

        if ($is_variable && !$is_bot_product) {
            foreach ($product->get_children() as $variation_id) {
                if (get_post_meta($variation_id, '_mbq_bot_product_id', true)) {
                    $is_bot_product = true;
                    break;
                }
            }
        }

        if (!$is_bot_product) {
            self::render_facebook_only_buybox($product, $is_variable);
            return;
        }

        $bot_username = MBQ_Telegram_Link::bot_username();
        $effective_bot_id = $bot_id;

        if (empty($effective_bot_id) && $is_variable) {
            foreach ($product->get_children() as $variation_id) {
                $var_bot_id = get_post_meta($variation_id, '_mbq_bot_product_id', true);
                if (!empty($var_bot_id)) {
                    $effective_bot_id = $var_bot_id;
                    break;
                }
            }
        }

        $tg_url = $effective_bot_id ? MBQ_Telegram_Link::product_url($effective_bot_id) : MBQ_Telegram_Link::default_url();
        $fb_url = MBQ_Facebook_Link::inbox_url($product);
        $fb_base = esc_js(MBQ_Facebook_Link::base_url());
        $show_tg_setting = MBQ_Settings::show_telegram_buy_button();
        $show_fb_setting = MBQ_Settings::show_facebook_buy_button();

        // Simple: respect stock. Variable: start visible; JS toggles OOS / per-variation bot ID.
        $is_in_stock = $is_variable ? true : $product->is_in_stock();
        $show_bot_ctas = $effective_bot_id && $is_in_stock;

        if ($show_bot_ctas) {
            echo '<style id="mbq-hide-cart">.single_add_to_cart_button { display: none !important; }</style>';
        }

        $product_price = $product->get_price();
        $tg_display = ($show_bot_ctas && $show_tg_setting) ? 'block' : 'none';
        $fb_display = ($is_in_stock && $show_fb_setting) ? 'block' : 'none';

        echo '<button type="button" class="mbq-buy-now-btn button alt"
                data-bot-product-id="' . esc_attr($effective_bot_id) . '"
                data-product-name="' . esc_attr($product->get_name()) . '"
                data-product-sku="' . esc_attr($product->get_sku()) . '"
                data-product-price="' . esc_attr($product_price) . '"
                style="display: ' . ($show_bot_ctas ? 'inline-block' : 'none') . ';">
              Đặt hàng
              </button>';

        if ($show_tg_setting) {
            echo '<a class="btn-late02 mbq-buy-telegram-btn" rel="noopener noreferrer"
                    href="' . esc_url($tg_url) . '"
                    target="_blank"
                    style="display: ' . $tg_display . '; margin-top: 10px; margin-bottom: 10px;">
                  ✈ Mua nhanh qua bot Telegram
                  </a>';
        }

        if ($show_fb_setting) {
            echo '<a class="btn-late01 mbq-buy-facebook-btn" rel="noopener noreferrer"
                    href="' . esc_url($fb_url) . '"
                    target="_blank"
                    style="display: ' . $fb_display . '; margin-top: 10px; margin-bottom: 10px;">
                  ► Đặt hàng qua inbox Facebook
                  </a>';
        }

        if (!$is_variable && !$is_in_stock) {
            echo '<script>document.addEventListener("DOMContentLoaded",function(){var f=document.querySelector("form.cart");if(f)f.classList.add("mbq-buybox-oos");});</script>';
        }

        wc_enqueue_js("
            var \$form = jQuery('form.cart');
            var \$buyBtn = \$form.find('.mbq-buy-now-btn');
            var \$tgBtn = \$form.find('.mbq-buy-telegram-btn');
            var \$fbBtn = \$form.find('.mbq-buy-facebook-btn');
            var \$addToCartBtn = \$form.find('.single_add_to_cart_button');
            var botUsername = '" . esc_js($bot_username) . "';
            var defaultTelegramUrl = '" . esc_js($tg_url ?: MBQ_Telegram_Link::default_url()) . "';
            var fbBase = '" . $fb_base . "';
            var showTgSetting = " . ($show_tg_setting ? 'true' : 'false') . ";
            var showFbSetting = " . ($show_fb_setting ? 'true' : 'false') . ";

            function mbqFacebookUrlForSku(sku) {
                sku = sku || '';
                var sep = fbBase.indexOf('?') >= 0 ? '&' : '?';
                return fbBase + sep + 'ref=' + encodeURIComponent(sku);
            }

            function mbqEnsureHideCart() {
                if (!jQuery('#mbq-hide-cart').length) {
                    var st = document.createElement('style');
                    st.id = 'mbq-hide-cart';
                    st.textContent = '.single_add_to_cart_button { display: none !important; }';
                    document.head.appendChild(st);
                }
            }

            function mbqShowBotButtons(botId, sku, price) {
                \$form.removeClass('mbq-buybox-oos');
                \$form.find('.woocommerce-variation-add-to-cart').removeClass('mbq-buybox-oos');
                \$buyBtn.attr('data-bot-product-id', botId)
                    .attr('data-product-sku', sku)
                    .attr('data-product-price', price)
                    .css('display', 'inline-block')
                    .show();
                if (showTgSetting) {
                    \$tgBtn.attr('href', 'https://t.me/' + botUsername + '?start=product_' + botId + '_vi')
                        .css('display', 'flex')
                        .show();
                } else {
                    \$tgBtn.hide();
                }
                if (showFbSetting) {
                    \$fbBtn.attr('href', mbqFacebookUrlForSku(sku))
                        .css('display', 'flex')
                        .show();
                } else {
                    \$fbBtn.hide();
                }
                \$addToCartBtn.hide();
                mbqEnsureHideCart();
            }

            function mbqHideAllPurchaseControls() {
                \$form.addClass('mbq-buybox-oos');
                \$form.find('.woocommerce-variation-add-to-cart').addClass('mbq-buybox-oos');
                \$buyBtn.hide().attr('data-bot-product-id', '').attr('data-product-sku', '').attr('data-product-price', '');
                \$tgBtn.hide().attr('href', defaultTelegramUrl);
                \$fbBtn.hide();
                \$addToCartBtn.hide();
                mbqEnsureHideCart();
            }

            /* Native ATC mode: no bot ID on variation - keep Facebook, hide Đặt hàng + Telegram. */
            function mbqShowNativeWithFacebook(sku) {
                \$form.removeClass('mbq-buybox-oos');
                \$form.find('.woocommerce-variation-add-to-cart').removeClass('mbq-buybox-oos');
                \$buyBtn.hide().attr('data-bot-product-id', '').attr('data-product-sku', '').attr('data-product-price', '');
                \$tgBtn.hide().attr('href', defaultTelegramUrl);
                if (showFbSetting) {
                    \$fbBtn.attr('href', mbqFacebookUrlForSku(sku || '')).css('display', 'flex').show();
                } else {
                    \$fbBtn.hide();
                }
                \$addToCartBtn.show();
                jQuery('#mbq-hide-cart').remove();
            }

            function mbqSyncPopupFromVariation(botId) {
                if (typeof window.mbqSetPopupTelegramLink === 'function') {
                    window.mbqSetPopupTelegramLink(botId);
                    return;
                }
                var popupBtn = document.querySelector('#telegramPopup .telegram-btn');
                if (!popupBtn) return;
                botId = parseInt(botId, 10);
                if (botId > 0) {
                    popupBtn.setAttribute('href', 'https://t.me/' + botUsername + '?start=product_' + botId + '_vi');
                } else {
                    popupBtn.setAttribute('href', defaultTelegramUrl);
                }
            }

            function mbqIsVariationOos(variation) {
                if (!variation) return false;
                if (variation.is_in_stock === false) return true;
                if (variation.is_purchasable === false && variation.is_in_stock !== true) return true;
                if (variation.availability_html && /out-of-stock|hết hàng/i.test(variation.availability_html)) {
                    return true;
                }
                return false;
            }

            jQuery('.variations_form').on('found_variation', function(event, variation) {
                var botId = variation && variation.mbq_bot_product_id ? variation.mbq_bot_product_id : '';
                var sku = (variation && variation.sku) ? variation.sku : '';
                var price = (variation && variation.display_price) ? variation.display_price : '';

                if (mbqIsVariationOos(variation)) {
                    mbqHideAllPurchaseControls();
                    mbqSyncPopupFromVariation(0);
                    return;
                }

                if (botId) {
                    mbqShowBotButtons(botId, sku, price);
                    mbqSyncPopupFromVariation(botId);
                    return;
                }

                mbqShowNativeWithFacebook(sku);
                mbqSyncPopupFromVariation(0);
            });

            jQuery('.variations_form').on('reset_image reset_data hide_variation', function() {
                mbqShowNativeWithFacebook('');
                mbqSyncPopupFromVariation(0);
            });

            setTimeout(function() {
                var \$vform = jQuery('.variations_form');
                if (!\$vform.length) return;
                var selected_id = \$vform.find('input[name=\"variation_id\"]').val();
                if (!selected_id || parseInt(selected_id, 10) <= 0) return;
                var variationsData = \$vform.data('product_variations');
                if (!variationsData || !Array.isArray(variationsData)) return;
                var matched = variationsData.find(function(v) {
                    return String(v.variation_id) === String(selected_id);
                });
                if (matched) {
                    \$vform.trigger('found_variation', [matched]);
                }
            }, 50);
        ");
    }
}

add_filter('woocommerce_available_variation', function($data, $product, $variation) {
    $bot_id = get_post_meta($variation->get_id(), '_mbq_bot_product_id', true);
    // Display only an explicitly mapped variation's own warehouse quantity.
    // The legacy checkout fallback remains available below.
    $data['mbq_stock_bot_product_id'] = $bot_id ? intval($bot_id) : 0;
    if (!$bot_id) {
        $bot_id = get_post_meta($product->get_id(), '_mbq_bot_product_id', true);
    }
    $data['mbq_bot_product_id'] = $bot_id ? intval($bot_id) : 0;
    return $data;
}, 10, 3);
