<?php
if (!defined('ABSPATH')) exit;

/**
 * Buybox CTAs on WooCommerce product pages:
 * - Đặt hàng + Telegram: only when product/variation has _mbq_bot_product_id
 * - Facebook (.btn-late01): shown even without bot ID (if setting enabled)
 */
class MBQ_WC_Hooks {
    public static function init() {
        add_action('woocommerce_after_add_to_cart_button', [__CLASS__, 'add_buy_now_button'], 10);
        add_shortcode('muahangtrenfb', [__CLASS__, 'render_facebook_shortcode']);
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
                    jQuery('head').append('<style id=\"mbq-hide-cart\">.single_add_to_cart_button { display: none !important; }</style>');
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

            // Native ATC mode: no bot ID on variation - keep Facebook, hide Đặt hàng + Telegram.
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
    if (!$bot_id) {
        $bot_id = get_post_meta($product->get_id(), '_mbq_bot_product_id', true);
    }
    $data['mbq_bot_product_id'] = $bot_id ? intval($bot_id) : 0;
    return $data;
}, 10, 3);
