jQuery(document).ready(function($) {
    var $modal = $('#mbq-checkout-modal');
    var $doc = $(document);
    var isWin10CroPage = !!document.querySelector('.win10-cro-product-page');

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

    // Mở popup
    $(document).on('click', '.mbq-buy-now-btn', function(e) {
        e.preventDefault();
        var botId = $(this).attr('data-bot-product-id');
        var productName = $(this).attr('data-product-name') || $('.product_title').text();
        
        var $scope = $(this).closest('.woocommerce-variation-add-to-cart, form.cart');
        var qty = $scope.find('input[name="quantity"], input.qty').first().val() || 1;

        var price = $(this).attr('data-product-price') || 0; // Tương đối, có thể không chính xác 100% nếu là variation đổi giá liên tục

        if (!botId) {
            alert("Lỗi: Không tìm thấy ID sản phẩm.");
            return;
        }

        // Lưu thông tin vào form (ẩn) hoặc biến
        window.mbqCurrentOrder = {
            bot_product_id: botId,
            quantity: qty,
            sku: $(this).attr('data-product-sku') || ''
        };

        $('#mbq-modal-product-name').text(productName);
        $('#mbq-modal-quantity').text(qty);
        
        var total = parseFloat(price) * parseInt(qty);
        if (!isNaN(total)) {
            $('#mbq-modal-total-price').text(new Intl.NumberFormat('vi-VN').format(total) + 'đ');
        } else {
            $('#mbq-modal-total-price').text('Đang cập nhật');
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

        $modal.show().addClass('mbq-modal-active');
    });

    // Đóng popup
    function closeModal() {
        var $modal = $('#mbq-checkout-modal');
        $modal.removeClass('mbq-modal-active');
        $('#mbq-close-confirm').hide();
        var wasLoggedIn = window.mbqUserLoggedInDuringSession;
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

        var target = $(this).attr('data-tab');
        $('.mbq-tab-content').hide().removeClass('active');
        $('#' + target).show().addClass('active');
        $('#mbq-auth-error').hide();
    });

    // Toggle password visibility
    $(document).on('click', '.mbq-toggle-password', function() {
        var targetId = $(this).attr('data-target');
        var $input = $('#' + targetId);
        if ($input.length) {
            var type = $input.attr('type') === 'password' ? 'text' : 'password';
            $input.attr('type', type);
            
            if (type === 'text') {
                $(this).find('.mbq-icon-eye').hide();
                $(this).find('.mbq-icon-eye-off').show();
            } else {
                $(this).find('.mbq-icon-eye').show();
                $(this).find('.mbq-icon-eye-off').hide();
            }
        }
    });
});
