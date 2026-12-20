jQuery(document).ready(function($) {
    var $modal = $('#mbq-checkout-modal');
    var $doc = $(document);
    var isWin10CroPage = !!document.querySelector('.win10-cro-product-page');

    /* ---------------------------------------------------------------------
     * Native submit button must not stay a valid click target for bot products.
     *
     * `#mbq-hide-cart` only hides it with CSS, and the Win10 CRO sticky bar
     * clicks whatever `querySelector('.mbq-buy-now-btn, .single_add_to_cart_button')`
     * returns first — which is this native button. Setting `disabled` (rather
     * than swapping type="submit" for type="button") is the least invasive
     * option that also survives a theme update:
     *   - it is a property of the element the theme looks at, not of a
     *     listener or of DOM order, so it works whatever the theme does;
     *   - WooCommerce/Flatsome hide the button anyway for these products, so
     *     the disabled styling is invisible;
     *   - .click() on a disabled button is a no-op in current engines.
     * The attribute is removed again as soon as the product is not a bot
     * product (native variation, reset, OOS), so non-bot add-to-cart keeps
     * working exactly as before.
     * ------------------------------------------------------------------- */
    function mbqIsBotBuyButtonActive() {
        return $('.mbq-buy-now-btn[data-bot-product-id]').filter(function () {
            return this.offsetParent !== null && $(this).attr('data-bot-product-id');
        }).length > 0;
    }

    function mbqSyncNativeSubmitState() {
        var botActive = mbqIsBotBuyButtonActive();
        $('.single_add_to_cart_button').each(function () {
            if (botActive) {
                if (!this.disabled) {
                    this.disabled = true;
                    this.setAttribute('data-mbq-disabled', '1');
                }
            } else if (this.getAttribute('data-mbq-disabled') === '1') {
                // Only undo what we did; never re-enable a button WooCommerce
                // disabled on its own (e.g. "chọn phân loại" placeholder).
                this.disabled = false;
                this.removeAttribute('data-mbq-disabled');
            }
        });
    }

    function isMobileLayout() {
        return window.matchMedia('(max-width: 768px)').matches;
    }

    function sanitizeQty(val, max) {
        var qty = parseInt(val, 10);
        if (isNaN(qty) || qty < 1) qty = 1;
        if (max && qty > max) qty = max;
        return qty;
    }

    function bindFallbackQtyHandlers($wrap) {
        var $fb = $wrap.find('.mbq-fallback-qty');
        if (!$fb.length || $fb.data('mbqBound')) return;
        $fb.data('mbqBound', true);

        $fb.on('click', '.mbq-qty-minus', function() {
            var $input = $fb.find('.mbq-custom-qty');
            var max = parseInt($input.attr('max'), 10) || 999;
            var next = sanitizeQty(($input.val() || 1) - 1, max);
            $input.val(next).trigger('change');
        });

        $fb.on('click', '.mbq-qty-plus', function() {
            var $input = $fb.find('.mbq-custom-qty');
            var max = parseInt($input.attr('max'), 10) || 999;
            var next = sanitizeQty((parseInt($input.val(), 10) || 1) + 1, max);
            $input.val(next).trigger('change');
        });

        $fb.on('change input', '.mbq-custom-qty', function() {
            var $input = $(this);
            var $native = $wrap.find('input[name="quantity"], input.qty').first();
            var max = parseInt($input.attr('max'), 10) || parseInt($native.attr('max'), 10) || 999;
            var qty = sanitizeQty($input.val(), max);
            $input.val(qty);
            if ($native.length) {
                $native.val(qty).trigger('change');
            }
        });
    }

    function ensureMobileBuyboxLayout() {
        if (!isMobileLayout() || !isWin10CroPage) return;

        function forceImportant($elements, styles) {
            $elements.each(function() {
                var el = this;
                Object.keys(styles).forEach(function(key) {
                    el.style.setProperty(key, styles[key], 'important');
                });
            });
        }

        function removeForcedStyles($elements, properties) {
            $elements.each(function() {
                var el = this;
                properties.forEach(function(key) {
                    el.style.removeProperty(key);
                });
            });
        }

        $('.win10-cro-product-page .woocommerce-variation-add-to-cart, .win10-cro-product-page form.cart:not(.variations_form)').each(function() {
            var $wrap = $(this);
            var $qty = $wrap.find('.ux-quantity, .quantity').first();
            var $nativeInput = $wrap.find('input[name="quantity"], input.qty').first();
            var $buyNow = $wrap.find('.mbq-buy-now-btn').first();
            var $tgBtn = $wrap.find('.mbq-buy-telegram-btn').first();
            var $fbBtn = $wrap.find('.btn-late01').first();

            var isBotActive = $buyNow.length > 0 && $buyNow.css('display') !== 'none' && $buyNow.attr('data-bot-product-id');

            if (!isBotActive) {
                // Khôi phục lại giao diện mặc định của theme
                removeForcedStyles($wrap, ['display', 'flex-direction', 'flex-wrap', 'align-items', 'gap', 'width']);
                if ($qty.length) {
                    removeForcedStyles($qty, ['display', 'visibility', 'opacity', 'overflow', 'order', 'margin']);
                    removeForcedStyles($qty.find('.ux-quantity__button, .button.minus, .button.plus'), ['display', 'visibility', 'opacity', 'width', 'height']);
                    removeForcedStyles($qty.find('input.qty, input[name="quantity"]'), ['display', 'visibility', 'opacity', 'width', 'height']);
                }
                if ($buyNow.length) {
                    removeForcedStyles($buyNow, ['order', 'flex', 'width', 'margin', 'height', 'min-height']);
                }
                if ($tgBtn.length) {
                    removeForcedStyles($tgBtn, ['order', 'flex', 'width', 'margin', 'height', 'min-height']);
                }
                if ($fbBtn.length) {
                    removeForcedStyles($fbBtn, ['order', 'flex', 'width', 'margin', 'height', 'min-height']);
                }
                $wrap.find('.mbq-fallback-qty').remove();
                return;
            }

            forceImportant($wrap, {
                display: 'flex',
                'flex-direction': 'row',
                'flex-wrap': 'wrap',
                'align-items': 'center',
                gap: '12px',
                width: '100%'
            });

            if ($qty.length) {
                forceImportant($qty, {
                    display: 'inline-flex',
                    visibility: 'visible',
                    opacity: '1',
                    overflow: 'visible',
                    order: '1',
                    margin: '0'
                });
                forceImportant($qty.find('.ux-quantity__button, .button.minus, .button.plus'), {
                    display: 'flex',
                    visibility: 'visible',
                    opacity: '1',
                    width: '44px',
                    height: '44px'
                });
                forceImportant($qty.find('input.qty, input[name="quantity"]'), {
                    display: 'block',
                    visibility: 'visible',
                    opacity: '1',
                    width: '64px',
                    height: '44px'
                });
            }

            if ($buyNow.length) {
                forceImportant($buyNow, {
                    order: '2',
                    flex: '1 1 0',
                    width: 'auto',
                    margin: '0',
                    height: '48px',
                    'min-height': '48px'
                });
            }
            if ($tgBtn.length) {
                forceImportant($tgBtn, {
                    order: '3',
                    flex: '1 1 100%',
                    width: '100%',
                    margin: '0',
                    height: '48px',
                    'min-height': '48px'
                });
            }
            if ($fbBtn.length) {
                forceImportant($fbBtn, {
                    order: '4',
                    flex: '1 1 100%',
                    width: '100%',
                    margin: '0',
                    height: '48px',
                    'min-height': '48px'
                });
            }

            var hasVisibleNativeMinusPlus = $qty.find('.ux-quantity__button, .button.minus, .button.plus').length > 0;
            if (!hasVisibleNativeMinusPlus && $nativeInput.length && !$wrap.find('.mbq-fallback-qty').length) {
                var maxVal = parseInt($nativeInput.attr('max'), 10) || 999;
                var initVal = sanitizeQty($nativeInput.val(), maxVal);
                var fallbackHtml =
                    '<div class="mbq-fallback-qty" style="display:flex;align-items:center;gap:8px;">' +
                        '<button type="button" class="mbq-qty-minus" style="width:44px;height:44px;">-</button>' +
                        '<input type="number" class="mbq-custom-qty" min="1" max="' + maxVal + '" value="' + initVal + '" inputmode="numeric" style="width:64px;height:44px;text-align:center;">' +
                        '<button type="button" class="mbq-qty-plus" style="width:44px;height:44px;">+</button>' +
                    '</div>';
                if ($buyNow.length) {
                    $buyNow.before(fallbackHtml);
                } else {
                    $wrap.prepend(fallbackHtml);
                }
                bindFallbackQtyHandlers($wrap);
            }

            // Physical order fallback in case theme overrides flex order
            var $qtyNode = $wrap.find('.ux-quantity, .quantity, .mbq-fallback-qty').first();
            if ($qtyNode.length && $buyNow.length) {
                $buyNow.before($qtyNode);
            }
            if ($buyNow.length && $tgBtn.length) {
                $tgBtn.insertAfter($buyNow);
            }
            if ($tgBtn.length && $fbBtn.length) {
                $fbBtn.insertAfter($tgBtn);
            } else if ($buyNow.length && $fbBtn.length) {
                $fbBtn.insertAfter($buyNow);
            }
        });
    }

    ensureMobileBuyboxLayout();
    setTimeout(ensureMobileBuyboxLayout, 250);
    setTimeout(ensureMobileBuyboxLayout, 1000);
    $(window).on('resize orientationchange', ensureMobileBuyboxLayout);
    $doc.on('found_variation reset_data wc_variation_form', '.variations_form', function() {
        setTimeout(ensureMobileBuyboxLayout, 50);
    });

    // Variation selection changes which buy CTA is usable, so the native
    // submit button's usable/disabled state has to follow it.
    //
    // Event order on a variation change: WooCommerce's own handler is bound
    // first (wc-add-to-cart-variation.js), then class-mbq-wc-hooks.php's
    // inline wc_enqueue_js runs before this file (wp_enqueue_scripts default
    // priority vs. the theme's priority 160), and this handler last — so the
    // buy button's data-bot-product-id is already current when we read it.
    // The deferred pass only covers handlers that update the DOM in a
    // microtask of their own.
    $doc.on('found_variation reset_data wc_variation_form hide_variation', '.variations_form', function() {
        mbqSyncNativeSubmitState();
        setTimeout(mbqSyncNativeSubmitState, 0);
    });
    mbqSyncNativeSubmitState();
    setTimeout(mbqSyncNativeSubmitState, 250);
    setTimeout(mbqSyncNativeSubmitState, 1000);

    // Cache the latest variation payload for WooCommerce's AJAX mode, where
    // `product_variations` is intentionally absent from the page.
    $doc.on('found_variation', '.variations_form', function(event, variation) {
        if (variation && variation.variation_id) {
            $(this).data('mbqLatestFoundVariation', variation);
        }
    });

    // Đọc biến thể đang chọn NGAY LÚC BẤM — nguồn chân lý là input.variation_id của form
    // (giống nút mua mặc định của WooCommerce), không phụ thuộc handler found_variation đã chạy hay chưa.
    function mbqResolveCurrentVariation($btn) {
        var $form = $btn.closest('form.variations_form');
        if (!$form.length) return null;
        var variationId = parseInt($form.find('input[name="variation_id"]').val(), 10) || 0;
        if (variationId <= 0) return null;
        var variations = $form.data('product_variations');
        if (typeof variations === 'string') {
            try { variations = JSON.parse(variations); } catch (err) { variations = null; }
        }
        if (variations && variations.length) {
            for (var i = 0; i < variations.length; i++) {
                if (parseInt(variations[i].variation_id, 10) === variationId) return variations[i];
            }
        }
        var latest = $form.data('mbqLatestFoundVariation');
        return latest && parseInt(latest.variation_id, 10) === variationId ? latest : null;
    }

    function mbqSelectedAttributes($form) {
        var attributes = {};
        $form.find('select[name^="attribute_"]').each(function () {
            attributes[this.name] = String(this.value || '');
        });
        return JSON.stringify(attributes);
    }

    function mbqStockSelectionSnapshot($btn, $form, variation, botId, qty, price) {
        return {
            variationId: variation ? String(variation.variation_id || 0) : '0',
            botId: String(botId),
            attributes: $form.length ? mbqSelectedAttributes($form) : '',
            epoch: $form.length ? ($form.data('mbqSelectionEpoch') || 0) : 0,
            quantity: String(qty),
            price: String(price)
        };
    }

    function mbqStockSelectionStillMatches($btn, $form, expected) {
        var $scope = $btn.closest('.woocommerce-variation-add-to-cart, form.cart');
        var currentQty = String($scope.find('input[name="quantity"], input.qty').first().val() || 1);
        if (!$form.length) {
            return expected.variationId === '0'
                && String($btn.attr('data-bot-product-id') || '') === expected.botId
                && currentQty === expected.quantity
                && String($btn.attr('data-product-price') || 0) === expected.price;
        }
        var current = mbqResolveCurrentVariation($btn);
        var currentBotId = current && current.mbq_bot_product_id ? String(current.mbq_bot_product_id) : '';
        var currentPrice = current && typeof current.display_price !== 'undefined' ? String(current.display_price) : '';
        return !!current
            && String(current.variation_id || 0) === expected.variationId
            && currentBotId === expected.botId
            && mbqSelectedAttributes($form) === expected.attributes
            && ($form.data('mbqSelectionEpoch') || 0) === expected.epoch
            && currentQty === expected.quantity
            && currentPrice === expected.price;
    }

    function mbqSetStockButtonBusy($button, busy) {
        if (!$button || !$button.length) return;
        if (!$button.data('mbqBtnLabel')) {
            $button.data('mbqBtnLabel', $button.text().trim());
        }
        if (busy) {
            if (!$button.data('mbqBusySize')) {
                var rect = $button[0].getBoundingClientRect();
                // A hidden sticky bar reports zero geometry. Freezing those
                // values would leave it unusable when it appears mid-check.
                if (rect.width > 0 && rect.height > 0) {
                    $button.data('mbqBusySize', {
                        width: $button[0].style.width,
                        height: $button[0].style.height,
                        minHeight: $button[0].style.minHeight,
                        measuredWidth: rect.width,
                        measuredHeight: rect.height
                    });
                }
            }
            var size = $button.data('mbqBusySize');
            if (size) {
                $button[0].style.width = size.measuredWidth + 'px';
                $button[0].style.height = size.measuredHeight + 'px';
            }
            $button.addClass('mbq-stock-checking')
                .attr({'aria-busy': 'true', 'aria-disabled': 'true'})
                .text('Đang kiểm tra...');
        } else {
            $button.removeClass('mbq-stock-checking')
                .removeAttr('aria-busy aria-disabled')
                .text($button.data('mbqBtnLabel'));
            var busySize = $button.data('mbqBusySize');
            if (busySize) {
                $button[0].style.width = busySize.width;
                $button[0].style.height = busySize.height;
                $button[0].style.minHeight = busySize.minHeight;
                $button.removeData('mbqBusySize');
            }
        }
    }

    function mbqSetStickyStockBusy(busy) {
        var $sticky = $('.w10-cro-sticky-bar__cart, [data-w10-cro-trigger="cart"]');
        $sticky.each(function () { mbqSetStockButtonBusy($(this), busy); });
    }

    function mbqRestoreStockCheck($btn, pending) {
        if (pending) pending.busy = false;
        $btn.removeData('mbqStockPending').data('mbqStockXHR', null);
        mbqSetStockButtonBusy($btn, false);
        mbqSetStickyStockBusy(false);
    }

    // A variation change invalidates every check made against the previous
    // selection, including A → B → A. Never launch checkout from a stale reply.
    function mbqInvalidateStockCheckForForm($form) {
        $form.data('mbqSelectionEpoch', ($form.data('mbqSelectionEpoch') || 0) + 1);
        $form.removeData('mbqLatestFoundVariation');
        var $btn = $form.find('.mbq-buy-now-btn').first();
        var pending = $btn.data('mbqStockPending');
        if (pending) {
            $btn.data('mbqStockSeq', pending.seq + 1);
            mbqRestoreStockCheck($btn, pending);
            if (pending.xhr && typeof pending.xhr.abort === 'function') {
                try { pending.xhr.abort(); } catch (err) { /* ignore */ }
            }
        }
    }

    $doc.on('change', '.variations_form select[name^="attribute_"]', function () {
        mbqInvalidateStockCheckForForm($(this).closest('.variations_form'));
    });
    $doc.on('woocommerce_variation_has_changed reset_data hide_variation', '.variations_form', function () {
        mbqInvalidateStockCheckForForm($(this));
    });

    /**
     * Fill the modal summary (product name / quantity / total price).
     * Shared by the checkout form and the out-of-stock notice so both always
     * reflect the currently selected variation — a stale total here would show
     * the previous variation's price.
     */
    function mbqFillSummary(productName, qty, price) {
        $('#mbq-modal-product-name').text(productName || '');
        var $quantity = $('#mbq-modal-quantity');
        var $sourceQuantity = window.mbqCurrentQuantityInput || $();
        var max = parseInt($sourceQuantity.attr('max'), 10);
        var current = parseInt(qty, 10);
        if (!current || current < 1) current = 1;
        if (max > 0) current = Math.min(current, max);
        if (max > 0) $quantity.attr('max', max);
        else $quantity.removeAttr('max');
        $quantity.text(current);
        $quantity.attr('aria-label', 'Số lượng sản phẩm' + (productName ? ': ' + productName : ''));
        $('.mbq-quantity-minus').attr('aria-label', 'Giảm số lượng' + (productName ? ': ' + productName : ''));
        $('.mbq-quantity-plus').attr('aria-label', 'Tăng số lượng' + (productName ? ': ' + productName : ''));
        $('.mbq-quantity-minus').prop('disabled', current <= 1);
        $('.mbq-quantity-plus').prop('disabled', max > 0 && current >= max);
        if (window.mbqCurrentOrder && window.mbqCurrentOrder.product_name === productName) {
            window.mbqCurrentOrder.quantity = current;
        }
        var total = parseFloat(price) * current;
        $('#mbq-modal-total-price').data('unitPrice', parseFloat(price));
        if (!isNaN(total)) {
            $('#mbq-modal-total-price').text(new Intl.NumberFormat('vi-VN').format(total) + 'đ');
        } else {
            $('#mbq-modal-total-price').text('Đang cập nhật');
        }
    }

    window.mbqQuantityLocked = false;
    window.mbqSetQuantityLocked = function (locked) {
        window.mbqQuantityLocked = !!locked;
        $('.mbq-quantity-minus, .mbq-quantity-plus')
            .prop('disabled', window.mbqQuantityLocked || false)
            .attr('aria-disabled', window.mbqQuantityLocked ? 'true' : 'false');
        if (!window.mbqQuantityLocked) {
            var $quantity = $('#mbq-modal-quantity');
            var current = parseInt($quantity.text(), 10) || 1;
            var max = parseInt($quantity.attr('max'), 10);
            $('.mbq-quantity-minus').prop('disabled', current <= 1);
            $('.mbq-quantity-plus').prop('disabled', max > 0 && current >= max);
        }
    };

    function mbqUpdateModalQuantity(rawValue) {
        if (window.mbqQuantityLocked) return;
        var $quantity = $('#mbq-modal-quantity');
        var max = parseInt($quantity.attr('max'), 10);
        var quantity = parseInt(rawValue, 10);
        if (!quantity || quantity < 1) quantity = 1;
        if (max > 0) quantity = Math.min(quantity, max);
        $quantity.text(quantity);
        if (window.mbqCurrentOrder) window.mbqCurrentOrder.quantity = quantity;
        var $source = window.mbqCurrentQuantityInput || $();
        if ($source.length && parseInt($source.val(), 10) !== quantity) $source.val(quantity).trigger('change');
        var unitPrice = parseFloat($('#mbq-modal-total-price').data('unitPrice'));
        if (!isNaN(unitPrice)) {
            $('#mbq-modal-total-price').text(new Intl.NumberFormat('vi-VN').format(unitPrice * quantity) + 'đ');
        }
        $('.mbq-quantity-minus').prop('disabled', window.mbqQuantityLocked || quantity <= 1);
        $('.mbq-quantity-plus').prop('disabled', window.mbqQuantityLocked || (max > 0 && quantity >= max));
    }

    $(document).off('.mbqModalQuantity')
        .on('click.mbqModalQuantity', '.mbq-quantity-minus, .mbq-quantity-plus', function () {
            if (window.mbqQuantityLocked) return;
            var $quantity = $('#mbq-modal-quantity');
            mbqUpdateModalQuantity((parseInt($quantity.text(), 10) || 1) + ($(this).hasClass('mbq-quantity-plus') ? 1 : -1));
        });

    /**
     * Hiển thị thông báo hết hàng bên trong modal (thay cho form đăng nhập).
     * Dùng đúng khung modal để khách thấy quen thuộc và đóng được bằng ESC/nút X.
     */
    function mbqShowOutOfStock(messageHtml, productName, qty, price) {
        var $modal = $('#mbq-checkout-modal');

        // Bước 1 (đăng nhập/đăng ký) và bước 2 (QR) đều bị ẩn.
        $('#mbq-step-1').hide();
        $('#mbq-step-2').hide();
        $('#mbq-close-confirm').hide();

        var $oos = $('#mbq-oos-notice');
        var $layout = $modal.find('.mbq-checkout-layout').first();
        if (!$oos.length) {
            $oos = $('<div id="mbq-oos-notice" class="mbq-oos-notice"></div>');
            if ($layout.length) $layout.append($oos);
            else $modal.find('.mbq-modal-body').first().after($oos);
            if (!$oos.length || !$oos.parent().length) {
                ($layout.length ? $layout : $modal.find('.mbq-modal-content')).append($oos);
            }
        }

        $oos
            .html(messageHtml || '')
            .css({ display: 'block', textAlign: 'left' })
            .show();

        // Keep the summary in sync with the variation the customer just picked.
        mbqFillSummary(productName, qty, price);

        $modal.show().addClass('mbq-modal-active');
        $('body').addClass('mbq-modal-open');
        if (window.mbqTurnstile && typeof window.mbqTurnstile.renderAll === 'function') {
            window.mbqTurnstile.renderAll($('#mbq-step-1')[0]);
        }

        // Đưa focus vào nút đóng để bàn phím/trình đọc màn hình nắm được thông báo.
        setTimeout(function () {
            $modal.find('.mbq-close').first().trigger('focus');
        }, 350);
    }

    /** Ẩn khối thông báo hết hàng (khi mở lại modal cho đơn hàng bình thường). */
    function mbqHideOutOfStock() {
        var $oos = $('#mbq-oos-notice');
        if ($oos.length) {
            $oos.hide().empty();
        }
    }

    /**
     * Mở modal đặt hàng (form đăng nhập / đăng ký).
     */
    function mbqDisplayedStock($btn) {
        var text = $btn.closest('.product, .product-page, .w10-cro-page__product').find('.mbq-stock-display').first().text();
        var match = text.match(/(\d+)\s+sản phẩm/i);
        return match ? parseInt(match[1], 10) : null;
    }

    function mbqOpenCheckoutModal($btn, variation, botId, productName, qty, price, availableStock) {
        mbqHideOutOfStock();

        // Đồng bộ nút Telegram nổi theo biến thể vừa đọc được.
        if (variation && typeof window.mbqSetPopupTelegramLink === 'function') {
            window.mbqSetPopupTelegramLink(variation.mbq_bot_product_id || 0);
        }

        // Lưu thông tin vào form (ẩn) hoặc biến
        window.mbqCurrentOrder = {
            bot_product_id: botId,
            quantity: qty,
            sku: (variation && variation.sku) ? variation.sku : ($btn.attr('data-product-sku') || ''),
            product_name: productName
        };
        window.mbqCurrentQuantityInput = $btn.closest('.woocommerce-variation-add-to-cart, form.cart')
            .find('input[name="quantity"], input.qty').first();

        $('#mbq-modal-product-name').text(productName);
        mbqFillSummary(productName, qty, price);
        if (parseInt(availableStock, 10) > 0) {
            var stockMax = parseInt(availableStock, 10);
            $('#mbq-modal-quantity').attr('max', stockMax);
            mbqUpdateModalQuantity(parseInt($('#mbq-modal-quantity').text(), 10) || 1);
        }

        // Reset về step 1
        $('#mbq-step-2').hide();
        $('#mbq-step-1').show();
        $('#mbq-close-confirm').hide();
        $('#mbq-post-login-contact').hide().empty();
        $('#mbq-auth-error').hide().empty();
        $('#mbq-login-error').hide().empty();

        // Anti-bot human-time anchor: stamp exactly when the modal opens.
        window.mbqModalOpenedAt = Date.now();
        $('#mbq_form_ts').val(String(window.mbqModalOpenedAt));

        // Accessibility: remember the trigger so focus can be restored on close,
        // lock background scroll, and move focus into the dialog.
        window.mbqFocusBeforeModal = document.activeElement;
        $('body').addClass('mbq-modal-open');
        var $modal = $('#mbq-checkout-modal');
        $modal.show().addClass('mbq-modal-active');
        if (window.mbqTurnstile && typeof window.mbqTurnstile.renderAll === 'function') {
            window.mbqTurnstile.renderAll($('#mbq-step-1')[0]);
        }

        // Move focus into the dialog once the open transition has settled.
        // The modal fades in over 0.3s; focusing earlier races the paint and
        // can land on a still-hidden element.
        setTimeout(function () {
            var $first = mbqFocusableIn($modal).first();
            if ($first.length) {
                $first.trigger('focus');
            }
        }, 350);
    }

    // Mở popup
    $(document).on('click', '.mbq-buy-now-btn', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var $vform = $btn.closest('form.variations_form');
        var variation = mbqResolveCurrentVariation($btn);
        var botId = '';

        if ($vform.length) {
            if (!variation) {
                alert('Vui lòng chọn phân loại sản phẩm trước khi đặt hàng.');
                return;
            }
            botId = variation.mbq_bot_product_id ? String(variation.mbq_bot_product_id) : '';
        } else {
            botId = $btn.attr('data-bot-product-id') || '';
        }
        var productName = $btn.attr('data-product-name') || $('.product_title').text();
        var selectedLabels = [];
        $vform.find('select[name^="attribute_"]').each(function () {
            if (this.value) {
                var option = this.options[this.selectedIndex];
                if (option && option.text.trim()) selectedLabels.push(option.text.trim());
            }
        });
        if (selectedLabels.length) {
            productName += ' — ' + selectedLabels.join(' / ');
        } else if ($vform.length && variation && variation.variation_description) {
            // Text-only extraction via a detached node: innerHTML on an
            // element outside the document does not execute scripts, so an
            // admin-entered description stays inert.
            var tmp = document.createElement('div');
            tmp.innerHTML = variation.variation_description;
            var desc = (tmp.textContent || '').trim();
            if (desc) {
                // Tên biến thể cụ thể giúp khách biết chính xác món nào hết hàng.
                productName = productName + ' — ' + desc;
            }
        }
        // Variation descriptions are free text and can be long; keep the modal
        // header and the notice readable.
        if (productName.length > 200) {
            productName = productName.slice(0, 199).trim() + '…';
        }
        
        var $scope = $btn.closest('.woocommerce-variation-add-to-cart, form.cart');
        var qty = $scope.find('input[name="quantity"], input.qty').first().val() || 1;

        var price = (variation && typeof variation.display_price !== 'undefined')
            ? variation.display_price
            : ($btn.attr('data-product-price') || 0);

        if (!botId) {
            alert("Lỗi: Không tìm thấy ID sản phẩm.");
            return;
        }

        // Check stock before asking the customer to sign in. Duplicate clicks
        // for the same selection share the in-flight check.
        var snapshot = mbqStockSelectionSnapshot($btn, $vform, variation, botId, qty, price);
        var pending = $btn.data('mbqStockPending');
        if (pending && pending.snapshot.variationId === snapshot.variationId
            && pending.snapshot.botId === snapshot.botId
            && pending.snapshot.attributes === snapshot.attributes
            && pending.snapshot.epoch === snapshot.epoch
            && pending.snapshot.quantity === snapshot.quantity
            && pending.snapshot.price === snapshot.price) {
            return;
        }
        if (pending) {
            $btn.data('mbqStockSeq', pending.seq + 1);
            mbqRestoreStockCheck($btn, pending);
            if (pending.xhr && typeof pending.xhr.abort === 'function') {
                try { pending.xhr.abort(); } catch (err) { /* ignore */ }
            }
        }

        var seq = ($btn.data('mbqStockSeq') || 0) + 1;
        $btn.data('mbqStockSeq', seq);
        var request = {seq: seq, snapshot: snapshot, xhr: null, busy: true};
        $btn.data('mbqStockPending', request);
        mbqSetStockButtonBusy($btn, true);
        mbqSetStickyStockBusy(true);

        var xhr = $.ajax({
            url: (typeof mbq_ajax !== 'undefined' && mbq_ajax.ajax_url) ? mbq_ajax.ajax_url : window.ajaxurl,
            type: 'POST',
            // A best-effort check must never hold checkout hostage; on timeout
            // the fail path below falls open to the normal flow. Keep this
            // slightly above the server's own 15s backend timeout so WordPress
            // gets to return its clean fail-open answer instead of the browser
            // aborting first. Measured backend p50 ~1.5s, tail beyond 10s.
            timeout: 16000,
            data: {
                action: 'mbq_check_stock',
                nonce: (typeof mbq_ajax !== 'undefined' && mbq_ajax.nonce) ? mbq_ajax.nonce : '',
                bot_product_id: botId,
                product_name: productName,
                quantity: qty
            }
        }).done(function(response) {
            if ($btn.data('mbqStockSeq') !== seq) return; // superseded by a newer click
            mbqRestoreStockCheck($btn, request);
            if (!mbqStockSelectionStillMatches($btn, $vform, snapshot)) return;
            if (response && response.success && response.data && response.data.in_stock === false) {
                mbqShowOutOfStock(response.data.message_html, productName, qty, price);
                return;
            }
            if (!response || !response.success || !response.data || response.data.checkable === false) {
                mbqAnnounceStockCheckUnavailable($btn);
            }
            var availableStock = response.data && response.data.available_stock;
            if (!(parseInt(availableStock, 10) > 0)) availableStock = mbqDisplayedStock($btn);
            mbqOpenCheckoutModal($btn, variation, botId, productName, qty, price, availableStock);
        }).fail(function(xhr, status) {
            if ($btn.data('mbqStockSeq') !== seq) return; // superseded (includes our own abort)
            mbqRestoreStockCheck($btn, request);
            if (status === 'abort' || !mbqStockSelectionStillMatches($btn, $vform, snapshot)) return;
            // Không kiểm tra được tồn kho (mạng/backend lỗi, timeout) → cho khách
            // tiếp tục luồng mua hiện có; bước tạo đơn vẫn xác minh lại.
            mbqAnnounceStockCheckUnavailable($btn);
            mbqOpenCheckoutModal($btn, variation, botId, productName, qty, price, mbqDisplayedStock($btn));
        });
        request.xhr = xhr;
        $btn.data('mbqStockXHR', xhr);
    });

    function mbqAnnounceStockCheckUnavailable($btn) {
        var $notice = $btn.siblings('.mbq-stock-check-unavailable');
        if (!$notice.length) {
            $notice = $('<span class="mbq-stock-check-unavailable" role="status"></span>').insertAfter($btn);
        }
        $notice.text('Chưa xác minh được tồn kho. Hệ thống sẽ kiểm tra lại khi xử lý đơn hàng.');
        window.clearTimeout($notice.data('mbqNoticeTimer'));
        $notice.data('mbqNoticeTimer', window.setTimeout(function () { $notice.remove(); }, 10000));
    }

    /**
     * Focusable elements inside the modal, in DOM order.
     *
     * Deliberately does NOT test `visibility`: the modal fades in with a 0.3s
     * visibility transition, so an early call (focus lands ~50ms after open)
     * would see every child as "hidden" and skip them all. Display-based hiding
     * and explicit aria-hidden are enough to keep non-interactive nodes out.
     */
    function mbqFocusableIn($modal) {
        return $modal
            .find('button, [href], input:not([type="hidden"]), select, textarea, iframe:not([tabindex="-1"]), [tabindex]:not([tabindex="-1"])')
            .filter(function () {
                if (this.disabled || this.getAttribute('aria-hidden') === 'true') {
                    return false;
                }
                var el = this;
                while (el && el !== document) {
                    if (window.getComputedStyle(el).display === 'none') {
                        return false;
                    }
                    el = el.parentElement;
                }
                return true;
            });
    }

    /**
     * Keyboard support for the checkout dialog:
     *  - Escape follows the same close path as the X button (honours the
     *    "order in progress" confirmation),
     *  - Tab is trapped inside the dialog while it is open.
     */
    $(document).on('keydown', function (e) {
        var $modal = $('#mbq-checkout-modal');
        if (!$modal.hasClass('mbq-modal-active')) return;

        if (e.key === 'Escape' || e.keyCode === 27) {
            e.preventDefault();
            handleModalCloseAttempt();
            return;
        }

        if (e.key !== 'Tab' && e.keyCode !== 9) return;

        var $focusable = mbqFocusableIn($modal);
        if (!$focusable.length) return;

        var first = $focusable[0];
        var last  = $focusable[$focusable.length - 1];
        var active = document.activeElement;

        if (e.shiftKey) {
            if (active === first || !$modal[0].contains(active)) {
                e.preventDefault();
                last.focus();
            }
        } else {
            if (active === last || !$modal[0].contains(active)) {
                e.preventDefault();
                first.focus();
            }
        }
    });

    // Đóng popup
    function closeModal() {
        var $modal = $('#mbq-checkout-modal');
        $modal.removeClass('mbq-modal-active');
        $('#mbq-close-confirm').hide();
        $('body').removeClass('mbq-modal-open');

        // Clear the out-of-stock notice so the next open shows the normal form.
        mbqHideOutOfStock();
        // Restore the checkout steps in case the notice replaced them.
        $('#mbq-step-1').show();

        // Return focus to the element that opened the dialog.
        var trigger = window.mbqFocusBeforeModal;
        window.mbqFocusBeforeModal = null;
        if (trigger && typeof trigger.focus === 'function' && document.contains(trigger)) {
            try { trigger.focus(); } catch (err) {}
        }

        var wasLoggedIn = window.mbqUserLoggedInDuringSession;
        if (window.mbqTurnstile && typeof window.mbqTurnstile.resetAll === 'function') {
            window.mbqTurnstile.resetAll();
        }
        setTimeout(function() {
            if (!$modal.hasClass('mbq-modal-active')) {
                $modal.hide();
                if (wasLoggedIn) {
                    window.location.reload();
                }
            }
        }, 300);
        if (typeof window.mbqResetCheckout === 'function') {
            window.mbqResetCheckout();
        }
        if (wasLoggedIn) {
            window.location.reload();
        }
    }
    window.mbqCloseModalWithoutConfirm = closeModal;

    function handleModalCloseAttempt() {
        var $step2 = $('#mbq-step-2');
        var $cancelBtn = $('#mbq-cancel-order-btn');
        if ($step2.is(':visible') && $cancelBtn.is(':visible')) {
            $('#mbq-close-confirm').show();
        } else {
            closeModal();
        }
    }

    $(document).on('click', '.mbq-close', function(e) {
        e.preventDefault();
        handleModalCloseAttempt();
    });

    $(window).on('click', function(e) {
        var $modal = $('#mbq-checkout-modal');
        if ($(e.target).is($modal)) {
            if ($('#mbq-close-confirm').is(':visible')) {
                return;
            }
            handleModalCloseAttempt();
        }
    });

    $(document).on('click', '#mbq-confirm-close-keep', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $('#mbq-close-confirm').hide();
    });

    $(document).on('click', '#mbq-confirm-close-ok', function(e) {
        e.preventDefault();
        e.stopPropagation();
        closeModal();
    });

    // Chuyển Tab
    $(document).on('click', '.mbq-tab-link', function() {
        $('.mbq-tab-link').removeClass('active');
        $(this).addClass('active');
        $('.mbq-tab-link').attr('aria-pressed', 'false');
        $(this).attr('aria-pressed', 'true');

        var target = $(this).attr('data-tab');
        var $outgoingWidget = $('.mbq-tab-content.active .mbq-turnstile-widget').first();
        if ($outgoingWidget.length && window.mbqTurnstile) window.mbqTurnstile.reset($outgoingWidget[0]);
        $('.mbq-tab-content').hide().removeClass('active');
        $('#' + target).show().addClass('active');
        $('#mbq-auth-error').hide();
        if (window.mbqTurnstile && typeof window.mbqTurnstile.renderAll === 'function') {
            window.mbqTurnstile.renderAll(document.getElementById(target));
        }
    });

    // Toggle password visibility
    $(document).on('click', '.mbq-toggle-password', function() {
        var $toggle = $(this);
        var targetId = $(this).attr('data-target');
        var $input = $('#' + targetId);
        if ($input.length) {
            var type = $input.attr('type') === 'password' ? 'text' : 'password';
            $input.attr('type', type);
            $toggle.attr('aria-pressed', type === 'text' ? 'true' : 'false');
            $toggle.attr('aria-label', type === 'text' ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
            
            if (type === 'text') {
                $toggle.find('.mbq-icon-eye').hide();
                $toggle.find('.mbq-icon-eye-off').show();
            } else {
                $toggle.find('.mbq-icon-eye').show();
                $toggle.find('.mbq-icon-eye-off').hide();
            }
        }
    });

    // Auto-sync Buybox rating across Simple & Variable products (in-stock, out-of-stock, BPR / Schema data)
    function mbqSyncBuyboxRating() {
        // Collect target containers (either form.cart or out-of-stock hero/summary containers)
        var $targets = $('form.cart');
        if (!$targets.length) {
            $targets = $('.w10-cro-hero__cta, .product-main .summary, .single-product .summary, .entry-summary');
        }
        if (!$targets.length) return;

        $targets.each(function() {
            var $el = $(this);
			var $ratingAnchor = $el.find('[data-mbq-rating-anchor]').first();
			var ratingTarget = $ratingAnchor.length ? '#bpr-reviews' : '#w10-cro-reviews';
            var $ctaWrap = $el.is('form') ? $el.closest('.w10-cro-hero__cta, .summary, .product, .product-main') : $el;
			if ($ratingAnchor.length) $ctaWrap = $el;
            if (!$ctaWrap.length) $ctaWrap = $el.parent();
            var $viewing = $ctaWrap.find('.w10-cro-buybox__viewing').first();

            var $buyNow = $ctaWrap.find('.mbq-buy-now-btn').first();
            var hasBotId = $buyNow.length > 0 && !!$buyNow.attr('data-bot-product-id');

            // If already present in form or parent wrap, ensure correct positioning and clean duplicates
            var $existing = $ctaWrap.find('.win10-cro-buybox-rating');
            if ($existing.length) {
                if ($existing.length > 1) {
                    $existing.not(':first').remove();
                    $existing = $ctaWrap.find('.win10-cro-buybox-rating').first();
                }
                // For non-bot / out-of-stock products: strictly place right above .w10-cro-buybox__viewing (below all buttons)
				if ($ratingAnchor.length) {
					$existing.find('.win10-cro-buybox-rating__count').attr('href', ratingTarget);
					$ratingAnchor.append($existing);
					return;
				}
                if (!hasBotId && $existing.length) {
                    if ($viewing.length) {
                        if (!$existing.next().is($viewing)) {
                            $viewing.before($existing);
                        }
                    } else if ($el.is('form')) {
                        if (!$existing.is(':last-child')) {
                            $el.append($existing);
                        }
                    }
                }
                return;
            }

            var avg = 0;
            var count = 0;

            // 1. Try BPR review section summary
            var $bpr = $('#bpr-reviews, .bpr-wrap, #w10-cro-reviews').first();
            if ($ratingAnchor.length) {
                var ratingProductId = String($ratingAnchor.attr('data-rating-product-id') || '');
                $bpr = $('.bpr-wrap[data-product]').filter(function () {
                    return ratingProductId !== '' && String($(this).attr('data-product')) === ratingProductId;
                }).first();
            }
            if ($bpr.length) {
                var $score = $bpr.find('.bpr-score-big').first();
                var $cnt = $bpr.find('.bpr-summary__count, .bpr-bar-count').first();
                if ($score.length) {
                    avg = parseFloat($score.text().replace(',', '.').trim()) || 0;
                }
                if ($cnt.length) {
                    var match = $cnt.text().match(/(\d+)/);
                    if (match) {
                        count = parseInt(match[1], 10) || 0;
                    }
                }
            }

            // 2. Fallback: Check JSON-LD schema
            if (!$ratingAnchor.length && (avg <= 0 || count <= 0)) {
                $('script[type="application/ld+json"]').each(function() {
                    try {
                        var json = JSON.parse($(this).text());
                        var items = Array.isArray(json) ? json : (json['@graph'] || [json]);
                        for (var i = 0; i < items.length; i++) {
                            var it = items[i];
                            if (it && it.aggregateRating && it.aggregateRating.ratingValue) {
                                avg = parseFloat(String(it.aggregateRating.ratingValue).replace(',', '.')) || 0;
                                count = parseInt(it.aggregateRating.ratingCount || it.aggregateRating.reviewCount, 10) || 0;
                                if (avg > 0 && count > 0) break;
                            }
                        }
                    } catch (e) {}
                });
            }

            if (avg > 0 && count > 0) {
                var ratingVal = avg.toFixed(2);
                var ratingDisplay = avg.toFixed(1);
                var percentage = Math.round((avg / 5) * 1000) / 10;

                var ratingHtml = '<div class="win10-cro-buybox-rating">' +
                    '<div class="win10-cro-buybox-rating__stars">' +
                    '<div class="star-rating" role="img" aria-label="Được xếp hạng ' + ratingVal + ' 5 sao">' +
                    '<span style="width:' + percentage + '%"><strong class="rating">' + ratingVal + '</strong> trên 5 dựa trên <span class="rating">' + count + '</span> đánh giá</span>' +
                    '</div>' +
                    '</div>' +
                    '<span class="win10-cro-buybox-rating__average">' + ratingDisplay + '</span>' +
                    '<a href="' + ratingTarget + '" class="win10-cro-buybox-rating__count">(' + count + ' đánh giá)</a>' +
                    '</div>';

                if ($ratingAnchor.length) {
                    $ratingAnchor.append(ratingHtml);
                } else if (!hasBotId) {
                    // Non-bot / out-of-stock product: place directly above .w10-cro-buybox__viewing
                    if ($viewing.length) {
                        $viewing.before(ratingHtml);
                    } else if ($el.is('form')) {
                        $el.append(ratingHtml);
                    } else {
                        $ctaWrap.append(ratingHtml);
                    }
                } else {
                    // Bot product: place at the top
                    var $qty = $el.find('.ux-quantity, .quantity').first();
                    if ($qty.length) {
                        $qty.before(ratingHtml);
                    } else if ($el.is('form')) {
                        $el.prepend(ratingHtml);
                    } else {
                        $ctaWrap.prepend(ratingHtml);
                    }
                }
            }
        });
    }

    /**
     * Tự mở popup khi khách bị MBQ_Bot_Guard đưa về đây từ giỏ hàng mặc định
     * (?mbq_open=1). Nhờ vậy khách bấm link ?add-to-cart= vẫn rơi vào đúng
     * luồng Telegram thay vì quay lại giỏ hàng.
     */
    function mbqAutoOpenFromQuery() {
        if (!/[?&]mbq_open=1(&|$)/.test(window.location.search)) return;

        var $btn = $('.mbq-buy-now-btn[data-bot-product-id]').filter(function () {
            return $(this).css('display') !== 'none' && $(this).attr('data-bot-product-id');
        }).first();

        if (!$btn.length) return;

        // Biến thể chưa chọn thì chưa biết bot ID: cuộn tới buybox để khách
        // chọn phân loại, popup sẽ mở khi họ bấm Đặt hàng.
        var $vform = $btn.closest('form.variations_form');
        if ($vform.length) {
            var variation = mbqResolveCurrentVariation($btn);
            if (!variation || !variation.mbq_bot_product_id) {
                var form = $vform.get(0);
                if (form && typeof form.scrollIntoView === 'function') {
                    form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return;
            }
        }

        $btn.trigger('click');

        // Bỏ tham số khỏi URL để F5 không mở lại popup.
        if (window.history && window.history.replaceState) {
            var clean = window.location.search.replace(/([?&])mbq_open=1&?/, '$1').replace(/[?&]$/, '');
            window.history.replaceState({}, '', window.location.pathname + clean + window.location.hash);
        }
    }

    // Buybox có thể được chèn sau DOMContentLoaded, nên chờ một nhịp.
    setTimeout(mbqAutoOpenFromQuery, 500);

    mbqSyncBuyboxRating();
    setTimeout(mbqSyncBuyboxRating, 100);
    setTimeout(mbqSyncBuyboxRating, 300);
    setTimeout(mbqSyncBuyboxRating, 800);

    /* ---------------------------------------------------------------------
     * Win10 CRO sticky bar — route bot products to the popup, not the cart.
     *
     * The theme binds a bubble-phase listener directly on the sticky button
     * and then clicks `querySelector('.w10-cro-product-page .mbq-buy-now-btn,
     * .w10-cro-product-page .single_add_to_cart_button,
     * .single_add_to_cart_button')`. querySelector returns the FIRST match in
     * DOM order: WooCommerce's own submit button (our buy button is rendered by
     * woocommerce_after_add_to_cart_button, i.e. after it). The native button
     * is only CSS-hidden, and .click() on a display:none submit button still
     * submits the form — so the customer landed in the WooCommerce cart.
     *
     * Event phases: a click on the sticky button is dispatched through
     *   capture: window -> document -> ... -> button's parent
     *   target : listeners registered directly on the button (theme's runs here)
     *   bubble : button's parent -> ... -> document -> window
     * A capture listener on document therefore runs BEFORE any listener bound
     * to the button itself, so it can stop the theme handler deterministically
     * regardless of script order or jQuery ready timing.
     *
     * Belt and braces (independent of listener ordering):
     *   - the plugin marks every native submit button disabled while the
     *     product is a bot product (see mbqSyncNativeSubmitState below), so
     *     even the theme's own btn.click() cannot submit an add-to-cart;
     *   - the capture handler yields when the plugin modal is not on the page
     *     (non-bot product), so the theme keeps its normal add-to-cart flow.
     * ------------------------------------------------------------------- */
    function mbqIsStickyCartTrigger(target) {
        if (!target || target.nodeType !== 1 || !target.closest) return false;
        return !!target.closest('[data-w10-cro-trigger="cart"], .w10-cro-sticky-bar__cart');
    }

    // True only when the plugin popup exists on this page (bot product) and a
    // usable Đặt hàng button is present. The popup template is only printed
    // for products with a bot id, so this never hijacks a non-bot product.
    function mbqRoutableBuyButton() {
        if (!document.getElementById('mbq-checkout-modal')) return $();
        return $('.mbq-buy-now-btn[data-bot-product-id]').filter(function () {
            return this.offsetParent !== null && $(this).attr('data-bot-product-id');
        });
    }

    /**
     * Trả về true khi phải chặn và hướng dẫn khách, false khi biến thể đang
     * chọn đặt được qua bot.
     *
     * Sản phẩm biến thể có thể là sản phẩm bot ở cấp sản phẩm, nhưng biến thể
     * khách vừa chọn thì không. Mở popup lúc đó sẽ dừng ở "Không tìm thấy ID
     * sản phẩm", nên thay vào đó nhắc khách chọn biến thể khác và cuộn tới ô
     * chọn. Không bao giờ thêm bừa vào giỏ để thay thế.
     */
    function mbqStickyBarNeedsVariation($btn) {
        var $form = $btn.closest('form.variations_form');
        if (!$form.length) return false;

        var variation = mbqResolveCurrentVariation($btn);

        if (variation && variation.mbq_bot_product_id) {
            // Biến thể hợp lệ: để luồng bình thường mở popup.
            return false;
        }

        if (!variation) {
            alert('Vui lòng chọn phân loại sản phẩm trước khi đặt hàng.');
        } else {
            alert('Phân loại này chưa hỗ trợ đặt hàng qua bot. Vui lòng chọn phân loại khác.');
        }

        var form = $form.get(0);
        if (form && typeof form.scrollIntoView === 'function') {
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return true;
    }

    document.addEventListener('click', function (e) {
        if (!mbqIsStickyCartTrigger(e.target)) return;
        var $btn = mbqRoutableBuyButton();
        if (!$btn.length) return; // non-bot product: theme flow unchanged

        // Runs before the theme's own listener because this is the capture
        // phase; stopPropagation keeps it from ever reaching the button target
        // or any bubble-phase ancestor.
        e.preventDefault();
        e.stopPropagation();

        var $target = $btn.first();
        if (mbqStickyBarNeedsVariation($target)) return;
        $target.trigger('click');
    }, true);
});

