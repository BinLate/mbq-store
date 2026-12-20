jQuery(document).ready(function($) {
    var pollingInterval;
    var countdownInterval;
    var delayedCloseTimeout;
    var delayedCloseVersion = 0;
    var currentOrderId;
    // Backend requires this to reveal a delivery token or accept a cancel.
    var currentOrderAccessToken = '';
    var paidPollingStartedAt = null;
    var paidPollingMaxDuration = 15 * 60 * 1000;
    var checkoutGeneration = 0;
    var mbqPromotionQuote = null;
    var mbqPromotionRequestSerial = 0;
    window.mbqUserLoggedInDuringSession = false;

    function promotionOrderKey(order) {
        return order ? [order.bot_product_id, order.quantity].join(':') : '';
    }
    function clearPromotionQuote(message, restoreTotal) {
        mbqPromotionRequestSerial += 1;
        var currentOrder = window.mbqCurrentOrder || null;
        if (restoreTotal !== false && mbqPromotionQuote && mbqPromotionQuote.baseAmount !== undefined
            && mbqPromotionQuote.order === currentOrder
            && mbqPromotionQuote.orderKey === promotionOrderKey(currentOrder)) {
            $('#mbq-modal-total-price').text(new Intl.NumberFormat('vi-VN').format(mbqPromotionQuote.baseAmount) + 'đ');
        }
        mbqPromotionQuote = null;
        $('#mbq-promo-remove').prop('hidden', true);
        $('#mbq-promo-status').removeClass('is-success is-error').text(message || '');
    }
    function setPromotionEmail(value) {
        var email = $.trim(String(value || ''));
        var previous = $.trim($('#mbq-promo-email').val() || '').toLowerCase();
        if (previous !== email.toLowerCase()) clearPromotionQuote();
        $('#mbq-promo-email').val(email);
    }
    function activePromotionEmail() {
        if ($('#mbq-tab-guest').is(':visible')) return $('#mbq_checkout_email').val() || '';
        if ($('#mbq-tab-login').is(':visible')) return $('#mbq_login_username').val() || '';
        if ($('#mbq-tab-register').is(':visible')) return $('#mbq_reg_email').val() || '';
        return $('#mbq-promo-email').val() || '';
    }
    function promotionRequestIsCurrent(serial, order, code, email, orderKey) {
        var current = window.mbqCurrentOrder || {};
        return serial === mbqPromotionRequestSerial && current === order
            && promotionOrderKey(current) === orderKey
            && $.trim($('#mbq-promo-code').val() || '').replace(/\s+/g, '').toUpperCase() === code
            && $.trim($('#mbq-promo-email').val() || '').toLowerCase() === email;
    }
    $('#mbq_checkout_email, #mbq_login_username, #mbq_reg_email').on('input', function() { setPromotionEmail(this.value); });
    $('#mbq-promo-code').on('input', function() { clearPromotionQuote(); });
    $('#mbq-promo-apply').on('click', function() {
        setPromotionEmail(activePromotionEmail());
        var order = window.mbqCurrentOrder || {};
        var orderKey = promotionOrderKey(order);
        var code = $.trim($('#mbq-promo-code').val() || '').replace(/\s+/g, '').toUpperCase();
        var email = $.trim($('#mbq-promo-email').val() || '').toLowerCase();
        var $button = $(this);
        if (!order.bot_product_id || !email || !code) {
            clearPromotionQuote('Nhập email nhận hàng ở biểu mẫu và mã giảm giá trước khi áp dụng.');
            $('#mbq-promo-status').addClass('is-error');
            return;
        }
        clearPromotionQuote('Đang kiểm tra mã giảm giá…');
        var serial = mbqPromotionRequestSerial;
        $button.prop('disabled', true);
        getFreshNonce(function(nonce) {
            if (!promotionRequestIsCurrent(serial, order, code, email, orderKey)) { $button.prop('disabled', false); return; }
            $.ajax({url: mbq_ajax.ajax_url, type: 'POST', data: {
                action: 'mbq_quote_promotion', nonce: nonce,
                bot_product_id: order.bot_product_id, quantity: order.quantity || 1,
                email: email, promotion_code: code
            }}).done(function(response) {
                if (!promotionRequestIsCurrent(serial, order, code, email, orderKey)) return;
                if (response && response.success && response.data) {
                    var quote = response.data;
                    mbqPromotionQuote = {code: quote.code, email: email, orderKey: orderKey, order: order, baseAmount: quote.base_amount, amount: quote.amount};
                    $('#mbq-modal-total-price').text(new Intl.NumberFormat('vi-VN').format(quote.amount) + 'đ');
                    $('#mbq-promo-remove').prop('hidden', false);
                    $('#mbq-promo-status').removeClass('is-error').addClass('is-success').text(
                        'Đã áp dụng: giảm ' + new Intl.NumberFormat('vi-VN').format(quote.discount_amount) + 'đ. Tạm tính ' + new Intl.NumberFormat('vi-VN').format(quote.amount) + 'đ.'
                    );
                } else {
                    clearPromotionQuote(response && response.data ? response.data.message : 'Không thể kiểm tra mã giảm giá.');
                    $('#mbq-promo-status').addClass('is-error');
                }
            }).fail(function(xhr) {
                if (!promotionRequestIsCurrent(serial, order, code, email, orderKey)) return;
                var data = xhr.responseJSON && xhr.responseJSON.data;
                clearPromotionQuote(data && data.message ? data.message : 'Không thể kiểm tra mã giảm giá. Vui lòng thử lại.');
                $('#mbq-promo-status').addClass('is-error');
            }).always(function() { $button.prop('disabled', false); });
        });
    });
    $('#mbq-promo-remove').on('click', function() {
        $('#mbq-promo-code').val('');
        clearPromotionQuote('Đã gỡ mã giảm giá.');
    });
    document.addEventListener('click', function(event) {
        if (event.target.closest('.mbq-quantity-minus, .mbq-quantity-plus, .mbq-tab-link')) clearPromotionQuote();
    }, true);

    function guestDeliveryUrl(responseUrl) {
        if (typeof responseUrl !== 'string' || !responseUrl) return '';
        try {
            var url = new URL(responseUrl, window.location.origin);
            if (url.origin !== window.location.origin || !/^\/nhan-hang\/?$/.test(url.pathname)) return '';
            if (!/^#order_id=[A-Za-z0-9_-]{1,64}&token=[A-Za-z0-9_-]{32,256}$/.test(url.hash)) return '';
            return url.href;
        } catch (error) {
            return '';
        }
    }

    function clearDelayedCloseTimeout() {
        delayedCloseVersion += 1;
        if (delayedCloseTimeout) {
            clearTimeout(delayedCloseTimeout);
            delayedCloseTimeout = null;
        }
    }

    function beginCheckoutGeneration() {
        checkoutGeneration += 1;
        clearDelayedCloseTimeout();
        return checkoutGeneration;
    }

    function isCurrentCheckout(generation) {
        return generation === checkoutGeneration;
    }

    function getFreshNonce(callback, generation) {
        if (typeof mbq_ajax !== 'undefined' && mbq_ajax.ajax_url) {
            $.ajax({
                url: mbq_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'mbq_get_nonce'
                },
                success: function(response) {
                    if (generation !== undefined && !isCurrentCheckout(generation)) return;
                    if (response && response.success && response.data && response.data.nonce) {
                        mbq_ajax.nonce = response.data.nonce;
                    }
                    callback(mbq_ajax.nonce);
                },
                error: function() {
                    if (generation !== undefined && !isCurrentCheckout(generation)) return;
                    callback(mbq_ajax.nonce);
                }
            });
        } else if (typeof mbq_ajax !== 'undefined' && mbq_ajax.rest_url) {
            $.ajax({
                url: mbq_ajax.rest_url,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    if (generation !== undefined && !isCurrentCheckout(generation)) return;
                    if (response && response.nonce) {
                        mbq_ajax.nonce = response.nonce;
                    }
                    callback(mbq_ajax.nonce);
                },
                error: function() {
                    if (generation !== undefined && !isCurrentCheckout(generation)) return;
                    callback(mbq_ajax.nonce);
                }
            });
        } else {
            callback(typeof mbq_ajax !== 'undefined' ? mbq_ajax.nonce : '');
        }
    }

    function normalizeUtcIso(value) {
        if (typeof value !== 'string') {
            return '';
        }
        var text = value.trim();
        if (!text) {
            return '';
        }
        if (/[zZ]$|[+-]\d{2}:?\d{2}$/.test(text)) {
            return text;
        }
        return text + 'Z';
    }

    function getCountdownSeconds(orderData) {
        var minutes = parseInt(orderData && orderData.reservation_minutes, 10);
        if (!isNaN(minutes) && minutes > 0) {
            return minutes * 60;
        }

        var expiresAtStr = normalizeUtcIso(orderData && orderData.expires_at);
        if (expiresAtStr) {
            var expiresAt = new Date(expiresAtStr);
            if (!isNaN(expiresAt.getTime())) {
                return Math.max(0, Math.floor((expiresAt.getTime() - Date.now()) / 1000));
            }
        }

        return 5 * 60;
    }

    function clearAuthErrors() {
        $('#mbq-auth-error').hide().empty();
        $('#mbq-login-error').hide().empty();
    }

    function showError(msg, target) {
        clearAuthErrors();
        var sel = target || '#mbq-auth-error';
        $(sel).html(msg).show();
        try {
            var el = $(sel).get(0);
            if (el && typeof el.scrollIntoView === 'function') {
                el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        } catch (e) { /* ignore */ }
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /**
     * Khối thông báo hết hàng dùng chung (đồng bộ với mẫu "web_out_of_stock"
     * trên trang Mẫu thông báo của bot). Nhận tên sản phẩm/biến thể để khách
     * biết chính xác món nào đang hết.
     *
     * Dùng đúng cấu trúc .mbq-oos-card như bản PHP render, để giao diện thống
     * nhất dù thông báo đến từ server hay từ fallback local này.
     */
    function outOfStockBlock(productName) {
        var name = escapeHtml(productName || '');
        var btn = function (href, icon, label) {
            return '<a class="mbq-oos-card__btn" href="' + href + '" target="_blank" rel="noopener noreferrer">' +
                '<span class="mbq-oos-card__btn-ico" aria-hidden="true">' + icon + '</span>' +
                '<span class="mbq-oos-card__btn-label">' + label + '</span>' +
                '<span class="mbq-oos-card__btn-arrow" aria-hidden="true">→</span>' +
                '</a>';
        };
        return '<div class="mbq-oos-card">' +
            '<div class="mbq-oos-card__head">' +
                '<span class="mbq-oos-card__badge" aria-hidden="true">📦</span>' +
                '<span class="mbq-oos-card__title">SẢN PHẨM TẠM HẾT HÀNG</span>' +
            '</div>' +
            (name ? '<div class="mbq-oos-card__product">' + name + '</div>' : '') +
            '<div class="mbq-oos-card__body">' +
                '<p>Rất tiếc, sản phẩm quý khách chọn hiện đang tạm hết hàng và chưa thể đặt mua tự động trên website.</p>' +
                '<p>Quý khách vui lòng chọn sản phẩm khác hoặc liên hệ Admin để được hỗ trợ đặt mua thủ công.</p>' +
            '</div>' +
            '<div class="mbq-oos-card__support">' +
                '<span class="mbq-oos-card__support-label">Kênh hỗ trợ</span>' +
                btn('https://t.me/BinLate207', '✈️', 'Telegram — @BinLate207') +
                btn('https://zalo.me/0834564901', '💬', 'Zalo — 0834564901') +
            '</div>' +
            '<div class="mbq-oos-card__foot">💙 Cảm ơn quý khách đã tin tưởng và ủng hộ Mua Bản Quyền!</div>' +
            '</div>';
    }

    /**
     * After login without saved Zalo: show contact panel instead of create_order error on login form.
     */
    function showPostLoginContactPanel(opts) {
        var email = opts.email || '';
        var name = opts.name || '';
        var zalo = opts.zalo || '';
        var telegram = opts.telegram || '';
        setPromotionEmail(email);

        $('.mbq-tabs').hide();
        $('#mbq-tab-login, #mbq-tab-register').hide();
        clearAuthErrors();

        var html = ''
            + '<div class="mbq-logged-in-info">'
            +   '<p>Bạn đang đăng nhập với tài khoản: <strong>' + escapeHtml(name) + '</strong></p>'
            +   '<p>Email nhận hàng: <strong>' + escapeHtml(email) + '</strong></p>'
            +   '<p class="mbq-contact-heading">Thông tin liên lạc:</p>'
            +   '<div class="mbq-form-group">'
            +     '<label>Số điện thoại Zalo *</label>'
            +     '<input type="text" id="mbq_logged_zalo_phone" class="mbq-input" value="' + escapeHtml(zalo) + '" placeholder="SĐT Zalo để nhận hàng/liên hệ" required>'
            +   '</div>'
            +   '<div class="mbq-form-group">'
            +     '<label for="mbq_logged_telegram_username">Telegram Username (không bắt buộc)</label>'
            +     '<input type="text" id="mbq_logged_telegram_username" class="mbq-input" value="' + escapeHtml(telegram) + '" placeholder="@Username Telegram">'
            +   '</div>'
            +   '<input type="hidden" id="mbq_guest_email" value="' + escapeHtml(email) + '">'
            +   '<input type="hidden" id="mbq_guest_name" value="' + escapeHtml(name) + '">'
            +   '<div class="mbq-form-actions">'
            +     '<button type="button" class="mbq-btn-primary mbq-submit-auth" data-action="guest">Tiếp tục thanh toán</button>'
            +   '</div>'
            + '</div>';

        $('#mbq-post-login-contact').html(html).show();
        $('#mbq_logged_zalo_phone').trigger('focus');
    }

    function processAuth(action, $btn) {
        if ($btn.prop('disabled')) return;
        if (action === 'guest-checkout') {
            processGuestCheckout($btn);
            return;
        }
        var authGeneration = beginCheckoutGeneration();
        var originalText = $btn.text();

        var email = '';
        var name = '';

        clearAuthErrors();

        if (action === 'guest') {
            // Không cần gọi AJAX auth, đi thẳng qua tạo đơn
            email = $('#mbq_guest_email').val();
            setPromotionEmail(email);
            name = $('#mbq_guest_name').val();
            var zaloPhone = $('#mbq_logged_zalo_phone').val() || '';
            var telegramUsername = $('#mbq_logged_telegram_username').val() || '';

            if (!email) {
                showError('Vui lòng nhập Email để nhận hàng');
                return;
            }
            if (!$.trim(zaloPhone)) {
                showError('Vui lòng nhập Số điện thoại Zalo để liên hệ');
                return;
            }
            proceedToCreateOrder(email, name, $btn, originalText, null, zaloPhone, telegramUsername, authGeneration);
            return;
        }

        if (action === 'register') {
            var password = $('#mbq_reg_password').val();
            var confirmPassword = $('#mbq_reg_password_confirm').val();
            if (password !== confirmPassword) {
                showError('Mật khẩu xác nhận không khớp. Vui lòng kiểm tra lại.');
                return;
            }
            if ((password || '').length < 8) {
                showError('Mật khẩu phải có ít nhất 8 ký tự.');
                return;
            }
            var zaloPhoneReg = $.trim(($('#mbq_reg_zalo_phone').val() || '').replace(/[\s.\-]/g, ''));
            if (!zaloPhoneReg) {
                showError('Vui lòng nhập Số điện thoại Zalo để liên hệ');
                return;
            }
            if (!/^0\d{8,10}$/.test(zaloPhoneReg)) {
                showError('Số điện thoại Zalo không hợp lệ (VD: 0912345678).');
                return;
            }
        }

        var protectedRequired = action === 'login'
            ? !!mbq_ajax.turnstile_login_required
            : (action === 'register' && !!mbq_ajax.turnstile_register_required);
        var protectedWidget = action === 'login' ? '#mbq-login-turnstile' : '#mbq-register-turnstile';
        if (protectedRequired) {
            var protectedToken = window.mbqTurnstile ? window.mbqTurnstile.getToken(protectedWidget) : '';
            if (!protectedToken) {
                if (window.mbqTurnstile) {
                    var protectedForm = document.getElementById(action === 'login' ? 'mbq-tab-login' : 'mbq-tab-register');
                    window.mbqTurnstile.renderAll(protectedForm || document);
                }
                showError('Vui lòng hoàn thành xác minh Cloudflare trước khi tiếp tục.', action === 'login' ? '#mbq-login-error' : '#mbq-auth-error');
                return;
            }
        }

        $btn.prop('disabled', true).text('Đang xử lý...');

        getFreshNonce(function(nonce) {
            if (!isCurrentCheckout(authGeneration)) return;
            var data = {
                nonce: nonce,
                website: $('#mbq_honeypot').val() || '',
                form_ts: $('#mbq_form_ts').val() || ''
            };

            if (action === 'login') {
                data.action = 'mbq_login';
                data.username = $('#mbq_login_username').val();
                data.password = $('#mbq_login_password').val();
                if (protectedRequired && window.mbqTurnstile) data.turnstile_token = window.mbqTurnstile.getToken(protectedWidget) || '';
            } else if (action === 'register') {
                data.action = 'mbq_register';
                data.username = $('#mbq_reg_username').val();
                data.email = $('#mbq_reg_email').val();
                data.password = $('#mbq_reg_password').val();
                data.zalo_phone = $('#mbq_reg_zalo_phone').val() || '';
                data.telegram_username = $('#mbq_reg_telegram_username').val() || '';
                if (protectedRequired && window.mbqTurnstile) {
                    data.turnstile_token = window.mbqTurnstile.getToken(protectedWidget) || '';
                }
            }

            // Gửi AJAX Auth
            var submittedAuthToken = protectedRequired ? (data.turnstile_token || '') : '';
            $.ajax({
                url: mbq_ajax.ajax_url,
                type: 'POST',
                data: data,
                success: function(response) {
                    if (!isCurrentCheckout(authGeneration)) return;
                    if (response.success) {
                        window.mbqUserLoggedInDuringSession = true;
                        $('.mbq-tabs').hide();
                        $('.mbq-tab-content').hide().removeClass('active');
                        var zaloVal = (action === 'register')
                            ? ($('#mbq_reg_zalo_phone').val() || '')
                            : (response.data.zalo_phone || '');
                        var teleVal = (action === 'register')
                            ? ($('#mbq_reg_telegram_username').val() || '')
                            : (response.data.telegram_username || '');

                        if (action === 'login' && !$.trim(zaloVal)) {
                            showPostLoginContactPanel({
                                email: response.data.email,
                                name: response.data.name,
                                zalo: zaloVal,
                                telegram: teleVal
                            });
                            $btn.prop('disabled', false).text(originalText);
                            return;
                        }

                        proceedToCreateOrder(response.data.email, response.data.name, $btn, originalText, null, zaloVal, teleVal, authGeneration);
                    } else {
                        var errTarget = (action === 'login') ? '#mbq-login-error' : '#mbq-auth-error';
                        showError((response.data && response.data.message) ? response.data.message : 'Đăng nhập thất bại', errTarget);
                        $btn.prop('disabled', false).text(originalText);
                        // Turnstile tokens are single-use — get a fresh one
                        // for the next attempt.
                        if (protectedRequired && window.mbqTurnstile) {
                            window.mbqTurnstile.reset(protectedWidget);
                        }
                    }
                },
                error: function() {
                    if (!isCurrentCheckout(authGeneration)) return;
                    var errTarget = (action === 'login') ? '#mbq-login-error' : '#mbq-auth-error';
                    showError('Lỗi kết nối máy chủ', errTarget);
                    $btn.prop('disabled', false).text(originalText);
                },
                complete: function() {
                    // Siteverify consumes a token on success and failure.
                    if (!isCurrentCheckout(authGeneration)) return;
                    if (protectedRequired && window.mbqTurnstile) window.mbqTurnstile.reset(protectedWidget, submittedAuthToken);
                }
            });
        }, authGeneration);
    }

    // Handle Authentication & Create Order using event delegation for dynamic WooCommerce templates
    $(document).on('submit', '#mbq-tab-login, #mbq-tab-register', function(e) {
        e.preventDefault();
        var $btn = $(this).find('.mbq-submit-auth');
        var action = $btn.attr('data-action');
        processAuth(action, $btn);
    });

    $(document).on('submit', '#mbq-tab-guest', function(e) {
        e.preventDefault();
        processAuth('guest-checkout', $(this).find('.mbq-submit-auth'));
    });

    $(document).on('click', '.mbq-submit-auth', function(e) {
        var action = $(this).attr('data-action');
        if (action === 'guest') {
            e.preventDefault();
            processAuth(action, $(this));
        }
    });

    var turnstileToken = '';

    function processGuestCheckout($btn) {
        if ($btn.prop('disabled')) return;

        var email = $.trim($('#mbq_checkout_email').val() || '');
        setPromotionEmail(email);
        var confirmEmail = $.trim($('#mbq_checkout_email_confirm').val() || '');
        var phone = $.trim($('#mbq_checkout_phone').val() || '');
        var telegram = $.trim($('#mbq_checkout_telegram').val() || '');
        clearAuthErrors();

        if (!email || !$('#mbq_checkout_email')[0].checkValidity()) {
            showError('Vui lòng nhập địa chỉ email hợp lệ để nhận sản phẩm.');
            $('#mbq_checkout_email').trigger('focus');
            return;
        }
        if (!confirmEmail || !$('#mbq_checkout_email_confirm')[0].checkValidity() || email.toLowerCase() !== confirmEmail.toLowerCase()) {
            showError('Hai địa chỉ email không khớp. Vui lòng kiểm tra lại để bảo đảm bạn nhận được sản phẩm.');
            $('#mbq_checkout_email_confirm').trigger('focus');
            return;
        }
        var phoneDigits = phone.replace(/\D/g, '');
        if (phone && (phone.length > 64 || !/^\+?[0-9().\-\s]+$/.test(phone) || phoneDigits.length < 7 || phoneDigits.length > 15)) {
            showError('Số điện thoại liên hệ chưa đúng định dạng. Vui lòng kiểm tra lại hoặc để trống.');
            $('#mbq_checkout_phone').trigger('focus');
            return;
        }
        if (telegram.length > 160 || /[\x00-\x1F\x7F<>]/.test(telegram)) {
            showError('Thông tin Telegram không hợp lệ. Vui lòng kiểm tra lại hoặc để trống.');
            $('#mbq_checkout_telegram').trigger('focus');
            return;
        }
        if (!$('#mbq_checkout_email_ack').prop('checked')) {
            showError('Vui lòng xác nhận đã nhập chính xác email nhận sản phẩm trước khi tiếp tục.');
            $('#mbq_checkout_email_ack').trigger('focus');
            return;
        }

        var guestWidget = '#mbq-guest-turnstile';
        var guestToken = window.mbqTurnstile ? window.mbqTurnstile.getToken(guestWidget) : '';
        if (!guestToken) {
            if (window.mbqTurnstile) window.mbqTurnstile.renderAll(document.getElementById('mbq-tab-guest'));
            showError('Vui lòng hoàn thành xác minh Cloudflare trước khi tiếp tục.');
            return;
        }

        if (!window.mbqCurrentOrder) {
            showError('Không tìm thấy thông tin sản phẩm. Vui lòng đóng và mở lại cửa sổ đặt hàng.');
            return;
        }

        var guestData = { email_confirm: confirmEmail, email_acknowledged: '1', turnstile_token: guestToken };
        var generation = beginCheckoutGeneration();
        var originalText = $btn.text();
        $btn.prop('disabled', true).text('Đang xử lý...');
        proceedToCreateOrder(email, '', $btn, originalText, turnstileToken, phone, telegram, generation, guestData);
    }

    function renderTurnstileWidget(email, name, $btn, originalText, zaloPhone, telegramUsername, generation, guestData) {
        if (!isCurrentCheckout(generation)) return;
        var siteKey = mbq_ajax.turnstile_site_key;
        if (!siteKey) {
            showError('Hệ thống yêu cầu xác thực bảo mật nhưng Turnstile Site Key chưa được cấu hình.');
            return;
        }

        initTurnstileHelper(siteKey, email, name, $btn, originalText, zaloPhone, telegramUsername, generation, guestData);
    }

    function initTurnstileHelper(siteKey, email, name, $btn, originalText, zaloPhone, telegramUsername, generation, guestData) {
        if (!isCurrentCheckout(generation)) return;
        showError('Vui lòng hoàn thành xác minh bên dưới để tạo đơn.');
        window.mbqTurnstile.render('#mbq-turnstile-container', siteKey, function(token) {
            if (!isCurrentCheckout(generation)) return;
            turnstileToken = token;
            $('#mbq-auth-error').hide();
            if (guestData) {
                window.mbqTurnstile.reset('#mbq-guest-turnstile');
                showError('Xác minh đã được dùng. Vui lòng hoàn thành lại bước Cloudflare rồi tiếp tục thanh toán.');
                $btn.prop('disabled', false).text(originalText);
                return;
            }
            $btn.prop('disabled', true).text('Đang xác thực...');
            proceedToCreateOrder(email, name, $btn, originalText, token, zaloPhone, telegramUsername, generation);
        }, function(errorMsg) {
            if (!isCurrentCheckout(generation)) return;
            showError(errorMsg);
            $btn.prop('disabled', false).text(originalText);
        }, 'mbq_order_create', function() {
            turnstileToken = '';
            if (guestData && isCurrentCheckout(generation)) {
                showError('Xác minh đã hết hạn. Vui lòng thực hiện lại.');
                $btn.prop('disabled', false).text(originalText);
            }
        });
    }

    function getFbLink(sku) {
        var baseLink = mbq_ajax.fb_link || 'https://m.me/muabanquyengiare';
        if (sku) {
            if (baseLink.indexOf('ref=') === -1) {
                if (baseLink.indexOf('?') !== -1) {
                    baseLink += '&ref=' + encodeURIComponent(sku);
                } else {
                    baseLink += '?ref=' + encodeURIComponent(sku);
                }
            }
        }
        return baseLink;
    }

    function proceedToCreateOrder(email, name, $btn, originalText, token, zaloPhone, telegramUsername, generation, guestData) {
        if (!isCurrentCheckout(generation)) return;
        setPromotionEmail(email);
        $btn.text('Đang tạo đơn hàng...');
        
        window.mbqCurrentEmail = email; // Store for polling
        var orderData = window.mbqCurrentOrder;
        if (!orderData) return;
        var typedPromotionCode = $.trim($('#mbq-promo-code').val() || '').replace(/\s+/g, '').toUpperCase();
        var promotionQuote = mbqPromotionQuote;
        var submittedOrderKey = promotionOrderKey(orderData);
        if (typedPromotionCode && !promotionQuote) {
            $('#mbq-promo-status').addClass('is-error').text('Email nhận hàng đã thay đổi. Vui lòng áp dụng lại mã giảm giá.');
            showError('Vui lòng áp dụng lại mã giảm giá trước khi tiếp tục.');
            if (window.mbqUserLoggedInDuringSession && !guestData) {
                showPostLoginContactPanel({ email: email, name: name, zalo: zaloPhone, telegram: telegramUsername });
            }
            $btn.prop('disabled', false).text(originalText);
            return;
        }
        if (promotionQuote && (
            promotionQuote.email !== String(email || '').trim().toLowerCase()
            || promotionQuote.order !== orderData
            || promotionQuote.orderKey !== promotionOrderKey(orderData)
            || promotionQuote.code !== typedPromotionCode
        )) {
            clearPromotionQuote();
            $('#mbq-promo-status').addClass('is-error').text('Thông tin đơn hàng hoặc email đã đổi. Vui lòng áp dụng lại mã.');
            showError('Vui lòng kiểm tra lại mã giảm giá trước khi tiếp tục.');
            if (window.mbqUserLoggedInDuringSession && !guestData) {
                showPostLoginContactPanel({ email: email, name: name, zalo: zaloPhone, telegram: telegramUsername });
            }
            $btn.prop('disabled', false).text(originalText);
            return;
        }
        var promotionCode = promotionQuote ? promotionQuote.code : '';
        var expectedPromotionAmount = promotionQuote ? promotionQuote.amount : null;
        if (typeof window.mbqSetQuantityLocked === 'function') window.mbqSetQuantityLocked(true);

        getFreshNonce(function(nonce) {
            if (!isCurrentCheckout(generation)) return;
            var currentPromotionCode = $.trim($('#mbq-promo-code').val() || '').replace(/\s+/g, '').toUpperCase();
            if (mbqPromotionQuote !== promotionQuote || currentPromotionCode !== typedPromotionCode
                || (promotionCode && (!promotionQuote
                    || promotionQuote.order !== orderData
                    || promotionQuote.orderKey !== submittedOrderKey
                    || promotionOrderKey(window.mbqCurrentOrder) !== submittedOrderKey
                    || promotionQuote.email !== $.trim($('#mbq-promo-email').val() || '').toLowerCase()))) {
                clearPromotionQuote();
                $('#mbq-promo-status').addClass('is-error').text('Thông tin mã giảm giá vừa thay đổi. Vui lòng áp dụng lại mã.');
                showError('Vui lòng kiểm tra lại mã giảm giá trước khi tiếp tục.');
                if (typeof window.mbqSetQuantityLocked === 'function') window.mbqSetQuantityLocked(false);
                if (window.mbqUserLoggedInDuringSession && !guestData) {
                    showPostLoginContactPanel({ email: email, name: name, zalo: zaloPhone, telegram: telegramUsername });
                }
                $btn.prop('disabled', false).text(originalText);
                return;
            }
            var postData = {
                action: 'mbq_create_order',
                nonce: nonce,
                bot_product_id: orderData.bot_product_id,
                quantity: orderData.quantity,
                product_name: orderData.product_name || '',
                email: email,
                name: name
            };

            if (zaloPhone) {
                postData.zalo_phone = zaloPhone;
            }
            if (telegramUsername) {
                postData.telegram_username = telegramUsername;
            }

            if (guestData) {
                postData.email_confirm = guestData.email_confirm;
                postData.email_acknowledged = guestData.email_acknowledged;
                postData.mbq_guest_turnstile_token = guestData.turnstile_token;
            }

            if (promotionCode) {
                postData.promotion_code = promotionCode;
                postData.expected_amount = expectedPromotionAmount;
            }

            if (token) {
                postData.turnstile_token = token;
            } else if (turnstileToken) {
                postData.turnstile_token = turnstileToken;
            }

            var submittedTurnstileToken = postData.turnstile_token || '';
            var submittedGuestToken = postData.mbq_guest_turnstile_token || '';

            $.ajax({
                url: mbq_ajax.ajax_url,
                type: 'POST',
                data: postData,
                success: function(response) {
                    if (!isCurrentCheckout(generation)) return;
                    if (response.success) {
                        if (window.mbqTurnstile) {
                            window.mbqTurnstile.remove('#mbq-turnstile-container');
                        } else {
                            $('#mbq-turnstile-container').hide().empty();
                        }
                        turnstileToken = '';
                        if (guestData) {
                            $('#mbq-tab-guest').hide();
                            if (window.mbqTurnstile) window.mbqTurnstile.reset('#mbq-guest-turnstile');
                        }
                        
                        var data = response.data;
                        if (data.quantity) {
                            $('#mbq-modal-quantity').text(data.quantity);
                        }
                        if (typeof data.amount !== 'undefined') {
                            var serverAmount = new Intl.NumberFormat('vi-VN').format(data.amount);
                            $('#mbq-modal-total-price')
                                .text(serverAmount + 'đ')
                                .attr('aria-label', 'Tổng tiền do máy chủ xác nhận: ' + serverAmount + ' đồng');
                        }
                        currentOrderId = data.order_id;
                        currentOrderAccessToken = data.access_token || '';
                        paidPollingStartedAt = null;
                        clearDelayedCloseTimeout();
                        
                        $('#mbq-step-1').hide();
                        $('#mbq-step-2').show();
                        
                        if (data.auto_cancelled_order_id) {
                            var cancelNotice = $('<div style="background-color:#fff3cd; color:#856404; padding:10px; margin-bottom:15px; border-radius:5px; border:1px solid #ffeeba; font-size: 14px;">Đơn hàng chưa thanh toán trước đó (' + data.auto_cancelled_order_id + ') đã tự động hủy để đặt đơn mới này.</div>');
                            $('#mbq-step-2').prepend(cancelNotice);
                            setTimeout(function() { cancelNotice.fadeOut(function() { $(this).remove(); }); }, 6000);
                        }
                        
                        // Reset status text and show cancel button
                        $('#mbq_polling_status').html('&nbsp;&nbsp;Đang chờ quét mã thanh toán...').css('color', '#856404');
                        $('#mbq-cancel-order-btn').show().prop('disabled', false).text('Hủy đơn hàng');
                        
                        $('#mbq_qr_img').attr('src', data.payment.qr_url);
                        $('#mbq_bank_name').text(data.payment.bank_name);
                        $('#mbq_account_no').text(data.payment.account_number);
                        $('#mbq_account_name').text(data.payment.account_name);
                        $('#mbq_amount').text(new Intl.NumberFormat('vi-VN').format(data.amount));
                        if (data.promotion_discount_amount > 0) {
                            $('#mbq_promo_discount').text(new Intl.NumberFormat('vi-VN').format(data.promotion_discount_amount));
                            $('#mbq_promo_discount_row').prop('hidden', false);
                        } else {
                            $('#mbq_promo_discount_row').prop('hidden', true);
                        }
                        $('#mbq_memo').text(data.payment.memo);
                        
                        // Tính thời gian countdown từ expires_at của server
                        var secondsLeft = getCountdownSeconds(data);
                        var display = document.querySelector('#mbq_timer');
                        var orderGeneration = generation;
                        var createdOrderId = currentOrderId;
                        countdownInterval = mbqStartCountdown(secondsLeft, display, function() {
                            if (!isCurrentCheckout(orderGeneration) || createdOrderId !== currentOrderId) return;
                            $('#mbq_polling_status').text('Đơn hàng đã hết hạn. Popup sẽ tự động đóng sau 3 giây...').css('color', 'red');
                            if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                            $('#mbq-cancel-order-btn').hide();
                            clearDelayedCloseTimeout();
                            var expiryCloseVersion = delayedCloseVersion;
                            var expiryCloseTimeout = setTimeout(function() {
                                if (delayedCloseTimeout === expiryCloseTimeout) delayedCloseTimeout = null;
                                if (expiryCloseVersion !== delayedCloseVersion) return;
                                if (!isCurrentCheckout(orderGeneration) || createdOrderId !== currentOrderId) return;
                                if (typeof window.mbqCloseModalWithoutConfirm === 'function') {
                                    window.mbqCloseModalWithoutConfirm();
                                } else {
                                    jQuery('.mbq-close').first().trigger('click');
                                }
                            }, 3000);
                            delayedCloseTimeout = expiryCloseTimeout;
                        });
                        
                        // Start polling with backoff (PERF-05)
                        window.mbqPollAttempt = 0;
                        scheduleOrderStatusPoll();
                    } else {
                        if (typeof window.mbqSetQuantityLocked === 'function') window.mbqSetQuantityLocked(false);
                        if (response.data.turnstile_required) {
                            if (guestData) {
                                if (window.mbqTurnstile) window.mbqTurnstile.reset('#mbq-guest-turnstile');
                                turnstileToken = '';
                            }
                            renderTurnstileWidget(email, name, $btn, originalText, zaloPhone, telegramUsername, generation, guestData);
                            $btn.prop('disabled', false).text(originalText);
                            return;
                        }
                        if (guestData) {
                            if (window.mbqTurnstile) {
                                window.mbqTurnstile.reset('#mbq-guest-turnstile');
                                window.mbqTurnstile.reset('#mbq-turnstile-container');
                            }
                            turnstileToken = '';
                        }
                        var errorMsg = response.data.message || 'Lỗi không xác định khi tạo đơn';
                        if (response.data.error_code === 'PRICE_CHANGED') {
                            clearPromotionQuote();
                            $('#mbq-promo-status').addClass('is-error').text(
                                'Giá đơn hàng đã thay đổi. Vui lòng áp dụng lại mã để xác nhận số tiền mới.'
                            );
                            showError(escapeHtml(errorMsg));
                            $btn.prop('disabled', false).text(originalText);
                            return;
                        }
                        var lowerMsg = errorMsg.toLowerCase();
                        var isOutOfStock = response.data.error_code === 'OUT_OF_STOCK'
                            || lowerMsg.indexOf('out of stock') !== -1
                            || lowerMsg.indexOf('hết hàng') !== -1;
                        if (isOutOfStock) {
                            // Prefer the server-rendered notice (same editable
                            // template as the pre-check); local block is the fallback.
                            showError(response.data.message_html || outOfStockBlock(orderData.product_name || ''));
                        } else if (response.data.message_html) {
                            // Server supplied ready-made guidance (e.g. backend
                            // unreachable): render it verbatim instead of guessing.
                            showError(response.data.message_html);
                        } else if (lowerMsg.indexOf('server error') !== -1 || lowerMsg.indexOf('lỗi kết nối') !== -1 || lowerMsg.indexOf('invalid api key') !== -1 || lowerMsg.indexOf('không thể đặt hàng') !== -1 || lowerMsg.indexOf('số lượng lớn') !== -1) {
                            var fbLink = getFbLink(orderData.sku || '');
                            showError(
                                '<div style="text-align: left; margin-bottom: 10px; line-height: 1.4; color: #721c24;">' +
                                escapeHtml(errorMsg) +
                                '</div>' +
                                '<div style="text-align: left; margin-bottom: 10px; line-height: 1.6; color: #333; font-size: 14px;">' +
                                '📞 Liên hệ admin để được hỗ trợ nhận key / acc:<br>' +
                                '• Telegram: <a href="https://t.me/BinLate207" target="_blank" rel="noopener noreferrer">@BinLate207</a><br>' +
                                '• Zalo: <a href="https://zalo.me/0834564901" target="_blank" rel="noopener noreferrer">0834564901</a>' +
                                '</div>' +
                                '<div class="mbq-fallback-buttons">' +
                                '  <a class="btn-late01" rel="noopener noreferrer" href="' + fbLink + '" target="_blank">► Đặt hàng qua inbox Facebook</a>' +
                                '</div>'
                            );
                        } else if (lowerMsg.indexOf('tạm khóa') !== -1) {
                            var fbLink = getFbLink(orderData.sku || '');
                            showError(
                                '<div style="text-align: left; margin-bottom: 10px; line-height: 1.4; color: #721c24;">' +
                                escapeHtml(errorMsg) +
                                '</div>' +
                                '<div style="text-align: left; margin-bottom: 10px; line-height: 1.6; color: #333; font-size: 14px;">' +
                                '📞 Liên hệ admin để được hỗ trợ:<br>' +
                                '• Telegram: <a href="https://t.me/BinLate207" target="_blank" rel="noopener noreferrer">@BinLate207</a><br>' +
                                '• Zalo: <a href="https://zalo.me/0834564901" target="_blank" rel="noopener noreferrer">0834564901</a>' +
                                '</div>' +
                                '<div class="mbq-fallback-buttons">' +
                                '  <a class="btn-late01" rel="noopener noreferrer" href="' + fbLink + '" target="_blank">► Đặt hàng qua inbox Facebook</a>' +
                                '</div>'
                            );
                        } else {
                            showError(escapeHtml(errorMsg));
                        }
                        $btn.prop('disabled', false).text(originalText);
                    }
                },
                error: function() {
                    if (!isCurrentCheckout(generation)) return;
                    if (typeof window.mbqSetQuantityLocked === 'function') window.mbqSetQuantityLocked(false);
                    if (guestData) {
                        if (window.mbqTurnstile) {
                            window.mbqTurnstile.reset('#mbq-guest-turnstile');
                            window.mbqTurnstile.reset('#mbq-turnstile-container');
                        }
                        turnstileToken = '';
                    }
                    var fbLink = getFbLink(orderData.sku || '');
                    
                    showError(
                        '<div style="text-align: left; margin-bottom: 10px; line-height: 1.4; color: #721c24;">' +
                        'Lỗi hệ thống, quý khách hãy:' +
                        '</div>' +
                        '<div class="mbq-fallback-buttons">' +
                        '  <a class="btn-late01" rel="noopener noreferrer" href="' + fbLink + '" target="_blank">► Đặt hàng qua inbox Facebook</a>' +
                        '</div>'
                    );
                    $btn.prop('disabled', false).text(originalText);
                },
                complete: function() {
                    // Siteverify consumes guest tokens even when rejected. The
                    // legacy order challenge is also single-use after submit.
                    if (!isCurrentCheckout(generation)) return;
                    if (guestData && window.mbqTurnstile) window.mbqTurnstile.reset('#mbq-guest-turnstile', submittedGuestToken);
                    if (window.mbqTurnstile) window.mbqTurnstile.reset('#mbq-turnstile-container', submittedTurnstileToken);
                    if (turnstileToken === submittedTurnstileToken) turnstileToken = '';
                }
            });
        }, generation);
    }

    function scheduleOrderStatusPoll() {
        if (pollingInterval) {
            clearTimeout(pollingInterval);
            pollingInterval = null;
        }
        if (stopPaidPollingIfTimedOut()) return;
        var scheduledGeneration = checkoutGeneration;
        var scheduledOrderId = currentOrderId;
        var attempt = window.mbqPollAttempt || 0;
        // 5s, 8s, 12s, 18s... capped at 30s
        var delay = Math.min(30000, Math.round(5000 * Math.pow(1.5, Math.min(attempt, 6))));
        var scheduledTimeout = setTimeout(function() {
            if (pollingInterval === scheduledTimeout) pollingInterval = null;
            if (!isCurrentCheckout(scheduledGeneration) || scheduledOrderId !== currentOrderId) return;
            if (stopPaidPollingIfTimedOut()) return;
            pollOrderStatus();
        }, delay);
        pollingInterval = scheduledTimeout;
    }

    function renderPaidStatus(hasTimedOut) {
        var $status = $('#mbq_polling_status').empty().css('color', '');
        var $message = $('<div>').css({ color: '#856404', lineHeight: '1.6' });

        $message.append($('<strong>').text('✅ Đã nhận thanh toán thành công!'));
        $message.append('<br><br>');
        $message.append(document.createTextNode('⏳ Sản phẩm đang được admin xử lý giao hàng.'));

        if (hasTimedOut) {
            $message.append('<br>');
            $message.append(document.createTextNode('Hệ thống đã tạm dừng kiểm tra tự động để tránh làm chậm website. '));
            $message.append(
                $('<button>', {
                    type: 'button',
                    id: 'mbq-refresh-paid-order',
                    class: 'mbq-btn-secondary',
                    text: 'Kiểm tra lại'
                })
            );
            if (mbq_ajax.delivery_url && (mbq_ajax.is_logged_in || window.mbqUserLoggedInDuringSession)) {
                $message.append('<br>');
                $message.append(
                    $('<a>', {
                        href: mbq_ajax.delivery_url,
                        text: 'Tìm lại đơn trong Tài khoản'
                    })
                );
            } else if (!mbq_ajax.is_logged_in && !window.mbqUserLoggedInDuringSession) {
                $message.append('<br>');
                $message.append(document.createTextNode('Vui lòng kiểm tra email xác nhận giao hàng để mở liên kết nhận sản phẩm.'));
            }
        }

        $message.append('<br>');
        $message.append(document.createTextNode('📞 Nếu chờ lâu, liên hệ admin:'));
        $message.append('<br>• Telegram: ');
        $message.append($('<a>', { href: 'https://t.me/BinLate207', target: '_blank', rel: 'noopener noreferrer', text: '@BinLate207' }));
        $message.append('<br>• Zalo: ');
        $message.append($('<a>', { href: 'https://zalo.me/0834564901', target: '_blank', rel: 'noopener noreferrer', text: '0834564901' }));
        $status.append($message);
    }

    function stopPaidPollingIfTimedOut() {
        if (paidPollingStartedAt === null || Date.now() - paidPollingStartedAt < paidPollingMaxDuration) {
            return false;
        }
        if (pollingInterval) {
            clearTimeout(pollingInterval);
            pollingInterval = null;
        }
        renderPaidStatus(true);
        return true;
    }

    function pollOrderStatus(isManualCheck) {
        if (!currentOrderId) return;
        if (!isManualCheck && stopPaidPollingIfTimedOut()) return;
        
        var pollingOrderId = currentOrderId;
        var pollingGeneration = checkoutGeneration;
        var email = $('#mbq_guest_email').val() || $('#mbq_reg_email').val() || ''; 
        
        $.ajax({
            url: mbq_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'mbq_check_order',
                nonce: mbq_ajax.nonce,
                order_id: currentOrderId,
                email: window.mbqCurrentEmail || email,
                access_token: currentOrderAccessToken
            },
            success: function(response) {
                if (!isCurrentCheckout(pollingGeneration) || pollingOrderId !== currentOrderId) return;
                
                if (response.success) {
                    var status = response.data.status;
                    if (status === 'DELIVERED') {
                        clearDelayedCloseTimeout();
                        if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                        clearInterval(countdownInterval);
                        $('#mbq_polling_status').text('Thanh toán thành công! Đang chuyển hướng...').css('color', 'green');
                        
                        var guestUrl = guestDeliveryUrl(response.data.delivery_url);
                        if (guestUrl) {
                            window.location.href = guestUrl;
                        } else if (mbq_ajax.is_logged_in || window.mbqUserLoggedInDuringSession) {
                            var accountUrl = new URL(mbq_ajax.delivery_url, window.location.origin);
                            accountUrl.searchParams.set('view', currentOrderId);
                            window.location.href = accountUrl.href;
                        } else {
                            $('#mbq_polling_status').text('Đơn hàng đã được giao. Vui lòng kiểm tra email xác nhận giao hàng để mở liên kết nhận sản phẩm; nếu chưa nhận được email, vui lòng liên hệ hỗ trợ.').css('color', '#856404');
                        }
                    } else if (status === 'PAID') {
                        clearDelayedCloseTimeout();
                        clearInterval(countdownInterval);
                        $('#mbq-cancel-order-btn').hide();
                        if (paidPollingStartedAt === null) {
                            paidPollingStartedAt = Date.now();
                        }
                        if (stopPaidPollingIfTimedOut()) return;
                        renderPaidStatus(false);
                        // Manual fulfilment can move PAID to DELIVERED after the
                        // customer has paid. Keep watching at the capped 30s
                        // cadence for a bounded window so the delivery redirect
                        // still happens without polling forever.
                        window.mbqPollAttempt = Math.max(window.mbqPollAttempt || 0, 6);
                        scheduleOrderStatusPoll();
                    } else if (status === 'EXPIRED' || status === 'CANCELLED') {
                        if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                        clearInterval(countdownInterval);
                        var statusText = status === 'EXPIRED' ? 'hết hạn' : 'bị hủy';
                        $('#mbq_polling_status').text('Đơn hàng đã ' + statusText + '. Popup sẽ tự động đóng sau 3 giây...').css('color', 'red');
                        $('#mbq-cancel-order-btn').hide();
                        var terminalGeneration = pollingGeneration;
                        var terminalOrderId = pollingOrderId;
                        clearDelayedCloseTimeout();
                        var terminalCloseVersion = delayedCloseVersion;
                        var terminalCloseTimeout = setTimeout(function() {
                            if (delayedCloseTimeout === terminalCloseTimeout) delayedCloseTimeout = null;
                            if (terminalCloseVersion !== delayedCloseVersion) return;
                            if (!isCurrentCheckout(terminalGeneration) || terminalOrderId !== currentOrderId) return;
                            if (typeof window.mbqCloseModalWithoutConfirm === 'function') {
                                window.mbqCloseModalWithoutConfirm();
                            } else {
                                jQuery('.mbq-close').first().trigger('click');
                            }
                        }, 3000);
                        delayedCloseTimeout = terminalCloseTimeout;
                    } else {
                        if (isManualCheck) {
                            renderPaidStatus(true);
                            return;
                        }
                        window.mbqPollAttempt = (window.mbqPollAttempt || 0) + 1;
                        scheduleOrderStatusPoll();
                    }
                } else {
                    if (isManualCheck) {
                        renderPaidStatus(true);
                        return;
                    }
                    window.mbqPollAttempt = (window.mbqPollAttempt || 0) + 1;
                    scheduleOrderStatusPoll();
                }
            },
            error: function() {
                if (!isCurrentCheckout(pollingGeneration) || pollingOrderId !== currentOrderId) return;
                if (isManualCheck) {
                    renderPaidStatus(true);
                    return;
                }
                window.mbqPollAttempt = (window.mbqPollAttempt || 0) + 1;
                scheduleOrderStatusPoll();
            }
        });
    }

    $(document).on('click', '#mbq-refresh-paid-order', function() {
        var $btn = $(this);
        if (!currentOrderId || $btn.prop('disabled')) return;
        $btn.prop('disabled', true).text('Đang kiểm tra...');
        pollOrderStatus(true);
    });

    // Handle Cancel Order using delegation
    $(document).on('click', '#mbq-cancel-order-btn', function(e) {
        e.preventDefault();
        if (!currentOrderId) return;

        if (!confirm('Bạn có chắc chắn muốn hủy đơn hàng này?')) {
            return;
        }

        var $btn = $(this);
        var cancellingOrderId = currentOrderId;
        var cancellingAccessToken = currentOrderAccessToken;
        var cancellingGeneration = checkoutGeneration;
        $btn.prop('disabled', true).text('Đang hủy...');

        getFreshNonce(function(nonce) {
            $.ajax({
                url: mbq_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'mbq_cancel_order',
                    nonce: nonce,
                    order_id: cancellingOrderId,
                    email: window.mbqCurrentEmail,
                    access_token: cancellingAccessToken
                },
                success: function(response) {
                    // A delayed response for an older order must never reset a
                    // newer checkout opened in the same modal.
                    if (!isCurrentCheckout(cancellingGeneration) || cancellingOrderId !== currentOrderId) return;

                    if (!response || response.success !== true) {
                        var message = response && response.data && response.data.message
                            ? response.data.message
                            : 'Không thể hủy đơn hàng lúc này.';
                        alert(message);
                        $btn.prop('disabled', false).text('Hủy đơn hàng');
                        scheduleOrderStatusPoll();
                        return;
                    }

                    // A successful API response can report that payment won
                    // the race. Only the authoritative CANCELLED state closes
                    // this checkout; otherwise fetch/render the current order.
                    if (!response.data || response.data.status !== 'CANCELLED') {
                        $btn.prop('disabled', false).text('Hủy đơn hàng');
                        var cancellationStatus = response.data && response.data.status;
                        if (cancellationStatus === 'PAID' || cancellationStatus === 'DELIVERED') {
                            // The payment state is already authoritative even
                            // if the follow-up status request is slow or fails.
                            clearDelayedCloseTimeout();
                            clearInterval(countdownInterval);
                            $('#mbq-cancel-order-btn').hide();
                            if (paidPollingStartedAt === null) paidPollingStartedAt = Date.now();
                            window.mbqPollAttempt = Math.max(window.mbqPollAttempt || 0, 6);
                            renderPaidStatus(false);
                        }
                        if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                        pollOrderStatus();
                        return;
                    }

                    if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                    clearInterval(countdownInterval);
                    
                    alert('Đơn hàng đã được hủy thành công!');
                    
                    if (window.mbqUserLoggedInDuringSession) {
                        window.location.reload();
                        return;
                    }
                    
                    $('#mbq-cancel-order-btn').hide();
                    if (typeof window.mbqCloseModalWithoutConfirm === 'function') {
                        window.mbqCloseModalWithoutConfirm();
                    } else {
                        $('#mbq-checkout-modal').hide().removeClass('mbq-modal-active');
                        $('body').removeClass('mbq-modal-open');
                        window.mbqResetCheckout();
                    }
                },
                error: function() {
                    if (!isCurrentCheckout(cancellingGeneration) || cancellingOrderId !== currentOrderId) return;
                    alert('Lỗi kết nối server, không thể hủy đơn hàng lúc này.');
                    $btn.prop('disabled', false).text('Hủy đơn hàng');
                    scheduleOrderStatusPoll();
                }
            });
        }, cancellingGeneration);
    });

    // Expose close cancellation function to window so mbq-popup.js can trigger background order cancellation on overlay OK đóng


    // Expose reset function to window so mbq-popup.js can call it on close
    window.mbqResetCheckout = function() {
        beginCheckoutGeneration();
        clearPromotionQuote('', false);
        $('#mbq-promo-code').val('');
        $('#mbq-promo-apply').prop('disabled', false);
        if (typeof window.mbqSetQuantityLocked === 'function') window.mbqSetQuantityLocked(false);
        if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
        if (countdownInterval) clearInterval(countdownInterval);
        currentOrderId = null;
        currentOrderAccessToken = '';
        paidPollingStartedAt = null;
        $('.mbq-submit-auth').prop('disabled', false).text('Tiếp tục thanh toán');
        if (window.mbqTurnstile) {
            window.mbqTurnstile.remove('#mbq-turnstile-container');
            window.mbqTurnstile.resetAll();
        } else {
            $('#mbq-turnstile-container').hide().empty();
        }
        turnstileToken = '';
        clearAuthErrors();
        $('#mbq-post-login-contact').hide().empty();
    };
});
