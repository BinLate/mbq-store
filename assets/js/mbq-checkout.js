jQuery(document).ready(function($) {
    var pollingInterval;
    var countdownInterval;
    var currentOrderId;
    window.mbqUserLoggedInDuringSession = false;

    function getFreshNonce(callback) {
        if (typeof mbq_ajax !== 'undefined' && mbq_ajax.ajax_url) {
            $.ajax({
                url: mbq_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'mbq_get_nonce'
                },
                success: function(response) {
                    if (response && response.success && response.data && response.data.nonce) {
                        mbq_ajax.nonce = response.data.nonce;
                    }
                    callback(mbq_ajax.nonce);
                },
                error: function() {
                    callback(mbq_ajax.nonce);
                }
            });
        } else if (typeof mbq_ajax !== 'undefined' && mbq_ajax.rest_url) {
            $.ajax({
                url: mbq_ajax.rest_url,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    if (response && response.nonce) {
                        mbq_ajax.nonce = response.nonce;
                    }
                    callback(mbq_ajax.nonce);
                },
                error: function() {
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
     * After login without saved Zalo: show contact panel instead of create_order error on login form.
     */
    function showPostLoginContactPanel(opts) {
        var email = opts.email || '';
        var name = opts.name || '';
        var telegram = opts.telegram || '';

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
            +     '<input type="text" id="mbq_logged_zalo_phone" class="mbq-input" placeholder="SĐT Zalo để nhận hàng/liên hệ" required>'
            +   '</div>'
            +   '<div class="mbq-form-group">'
            +     '<label>Telegram Username (Tùy chọn)</label>'
            +     '<input type="text" id="mbq_logged_telegram_username" class="mbq-input" value="' + escapeHtml(telegram) + '" placeholder="@username">'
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
        var originalText = $btn.text();

        var email = '';
        var name = '';

        clearAuthErrors();

        if (action === 'guest') {
            // Không cần gọi AJAX auth, đi thẳng qua tạo đơn
            email = $('#mbq_guest_email').val();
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
            proceedToCreateOrder(email, name, $btn, originalText, null, zaloPhone, telegramUsername);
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

        $btn.prop('disabled', true).text('Đang xử lý...');

        getFreshNonce(function(nonce) {
            var data = {
                nonce: nonce,
                website: $('#mbq_honeypot').val() || '',
                form_ts: $('#mbq_form_ts').val() || ''
            };

            if (action === 'login') {
                data.action = 'mbq_login';
                data.username = $('#mbq_login_username').val();
                data.password = $('#mbq_login_password').val();
            } else if (action === 'register') {
                data.action = 'mbq_register';
                data.username = $('#mbq_reg_username').val();
                data.email = $('#mbq_reg_email').val();
                data.password = $('#mbq_reg_password').val();
                data.zalo_phone = $('#mbq_reg_zalo_phone').val() || '';
                data.telegram_username = $('#mbq_reg_telegram_username').val() || '';
            }

            // Gửi AJAX Auth
            $.ajax({
                url: mbq_ajax.ajax_url,
                type: 'POST',
                data: data,
                success: function(response) {
                    if (response.success) {
                        window.mbqUserLoggedInDuringSession = true;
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
                                telegram: teleVal
                            });
                            $btn.prop('disabled', false).text(originalText);
                            return;
                        }

                        proceedToCreateOrder(response.data.email, response.data.name, $btn, originalText, null, zaloVal, teleVal);
                    } else {
                        var errTarget = (action === 'login') ? '#mbq-login-error' : '#mbq-auth-error';
                        showError((response.data && response.data.message) ? response.data.message : 'Đăng nhập thất bại', errTarget);
                        $btn.prop('disabled', false).text(originalText);
                    }
                },
                error: function() {
                    var errTarget = (action === 'login') ? '#mbq-login-error' : '#mbq-auth-error';
                    showError('Lỗi kết nối máy chủ', errTarget);
                    $btn.prop('disabled', false).text(originalText);
                }
            });
        });
    }

    // Handle Authentication & Create Order using event delegation for dynamic WooCommerce templates
    $(document).on('submit', '#mbq-tab-login, #mbq-tab-register', function(e) {
        e.preventDefault();
        var $btn = $(this).find('.mbq-submit-auth');
        var action = $btn.attr('data-action');
        processAuth(action, $btn);
    });

    $(document).on('click', '.mbq-submit-auth', function(e) {
        var action = $(this).attr('data-action');
        if (action === 'guest') {
            e.preventDefault();
            processAuth(action, $(this));
        }
    });

    var turnstileToken = '';

    function renderTurnstileWidget(email, name, $btn, originalText, zaloPhone, telegramUsername) {
        var siteKey = mbq_ajax.turnstile_site_key;
        if (!siteKey) {
            showError('Hệ thống yêu cầu xác thực bảo mật nhưng Turnstile Site Key chưa được cấu hình.');
            return;
        }

        if (typeof window.mbqTurnstile === 'undefined') {
            showError('Đang tải Captcha bảo mật...');
            $.getScript('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', function() {
                initTurnstileHelper(siteKey, email, name, $btn, originalText, zaloPhone, telegramUsername);
            });
        } else {
            initTurnstileHelper(siteKey, email, name, $btn, originalText, zaloPhone, telegramUsername);
        }
    }

    function initTurnstileHelper(siteKey, email, name, $btn, originalText, zaloPhone, telegramUsername) {
        showError('Vui lòng hoàn thành xác minh bên dưới để tạo đơn.');
        window.mbqTurnstile.render('#mbq-turnstile-container', siteKey, function(token) {
            turnstileToken = token;
            $('#mbq-auth-error').hide();
            $btn.prop('disabled', true).text('Đang xác thực...');
            proceedToCreateOrder(email, name, $btn, originalText, token, zaloPhone, telegramUsername);
        }, function(errorMsg) {
            showError(errorMsg);
            $btn.prop('disabled', false).text(originalText);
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

    function proceedToCreateOrder(email, name, $btn, originalText, token, zaloPhone, telegramUsername) {
        $btn.text('Đang tạo đơn hàng...');
        
        window.mbqCurrentEmail = email; // Store for polling
        var orderData = window.mbqCurrentOrder;
        if (!orderData) return;

        getFreshNonce(function(nonce) {
            var postData = {
                action: 'mbq_create_order',
                nonce: nonce,
                bot_product_id: orderData.bot_product_id,
                quantity: orderData.quantity,
                email: email,
                name: name
            };

            if (zaloPhone) {
                postData.zalo_phone = zaloPhone;
            }
            if (telegramUsername) {
                postData.telegram_username = telegramUsername;
            }

            if (token) {
                postData.turnstile_token = token;
            } else if (turnstileToken) {
                postData.turnstile_token = turnstileToken;
            }

            $.ajax({
                url: mbq_ajax.ajax_url,
                type: 'POST',
                data: postData,
                success: function(response) {
                    if (response.success) {
                        if (window.mbqTurnstile) {
                            window.mbqTurnstile.remove('#mbq-turnstile-container');
                        } else {
                            $('#mbq-turnstile-container').hide().empty();
                        }
                        turnstileToken = '';
                        
                        var data = response.data;
                        currentOrderId = data.order_id;
                        
                        $('#mbq-step-1').hide();
                        $('#mbq-step-2').show();
                        
                        if (data.auto_cancelled_order_id) {
                            var cancelNotice = $('<div style="background-color:#fff3cd; color:#856404; padding:10px; margin-bottom:15px; border-radius:5px; border:1px solid #ffeeba; font-size: 14px;">Đơn hàng chưa thanh toán trước đó (' + data.auto_cancelled_order_id + ') đã tự động hủy để đặt đơn mới này.</div>');
                            $('#mbq-step-2').prepend(cancelNotice);
                            setTimeout(function() { cancelNotice.fadeOut(function() { $(this).remove(); }); }, 6000);
                        }
                        
                        // Reset status text and show cancel button
                        $('#mbq_polling_status').html('&nbsp;&nbsp;Đang chờ quét mã thanh toán...').css('color', '#856404');
                        $('#mbq-cancel-order-btn').show();
                        
                        $('#mbq_qr_img').attr('src', data.payment.qr_url);
                        $('#mbq_bank_name').text(data.payment.bank_name);
                        $('#mbq_account_no').text(data.payment.account_number);
                        $('#mbq_account_name').text(data.payment.account_name);
                        $('#mbq_amount').text(new Intl.NumberFormat('vi-VN').format(data.amount));
                        $('#mbq_memo').text(data.payment.memo);
                        
                        // Tính thời gian countdown từ expires_at của server
                        var secondsLeft = getCountdownSeconds(data);
                        var display = document.querySelector('#mbq_timer');
                        countdownInterval = mbqStartCountdown(secondsLeft, display, function() {
                            $('#mbq_polling_status').text('Đơn hàng đã hết hạn. Popup sẽ tự động đóng sau 3 giây...').css('color', 'red');
                            if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                            $('#mbq-cancel-order-btn').hide();
                            setTimeout(function() {
                                if (typeof window.mbqCloseModalWithoutConfirm === 'function') {
                                    window.mbqCloseModalWithoutConfirm();
                                } else {
                                    jQuery('.mbq-close').first().trigger('click');
                                }
                            }, 3000);
                        });
                        
                        // Start polling with backoff (PERF-05)
                        window.mbqPollAttempt = 0;
                        scheduleOrderStatusPoll();
                    } else {
                        if (response.data.turnstile_required) {
                            renderTurnstileWidget(email, name, $btn, originalText, zaloPhone, telegramUsername);
                            $btn.prop('disabled', false).text(originalText);
                            return;
                        }
                        var errorMsg = response.data.message || 'Lỗi không xác định khi tạo đơn';
                        var lowerMsg = errorMsg.toLowerCase();
                        if (lowerMsg.indexOf('out of stock') !== -1 || lowerMsg.indexOf('hết hàng') !== -1 || lowerMsg.indexOf('server error') !== -1 || lowerMsg.indexOf('lỗi kết nối') !== -1 || lowerMsg.indexOf('invalid api key') !== -1 || lowerMsg.indexOf('không thể đặt hàng') !== -1 || lowerMsg.indexOf('số lượng lớn') !== -1) {
                            var fbLink = getFbLink(orderData.sku || '');
                            
                            showError(
                                '<div style="text-align: left; margin-bottom: 10px; line-height: 1.4; color: #721c24;">' +
                                errorMsg +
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
                                errorMsg +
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
                            showError(errorMsg);
                        }
                        $btn.prop('disabled', false).text(originalText);
                    }
                },
                error: function() {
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
                }
            });
        });
    }

    function scheduleOrderStatusPoll() {
        if (pollingInterval) {
            clearTimeout(pollingInterval);
            pollingInterval = null;
        }
        var attempt = window.mbqPollAttempt || 0;
        // 5s, 8s, 12s, 18s... capped at 30s
        var delay = Math.min(30000, Math.round(5000 * Math.pow(1.5, Math.min(attempt, 6))));
        pollingInterval = setTimeout(function() {
            pollOrderStatus();
        }, delay);
    }

    function pollOrderStatus() {
        if (!currentOrderId) return;
        
        var pollingOrderId = currentOrderId;
        var email = $('#mbq_guest_email').val() || $('#mbq_reg_email').val() || ''; 
        
        $.ajax({
            url: mbq_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'mbq_check_order',
                nonce: mbq_ajax.nonce,
                order_id: currentOrderId,
                email: window.mbqCurrentEmail || email
            },
            success: function(response) {
                if (pollingOrderId !== currentOrderId) return;
                
                if (response.success) {
                    var status = response.data.status;
                    if (status === 'DELIVERED') {
                        if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                        clearInterval(countdownInterval);
                        $('#mbq_polling_status').text('Thanh toán thành công! Đang chuyển hướng...').css('color', 'green');
                        
                        var redirectUrl = mbq_ajax.delivery_url;
                        if (redirectUrl.indexOf('?') === -1) {
                            window.location.href = redirectUrl + '?view=' + currentOrderId;
                        } else {
                            window.location.href = redirectUrl + '&view=' + currentOrderId;
                        }
                    } else if (status === 'PAID') {
                        if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                        clearInterval(countdownInterval);
                        $('#mbq-cancel-order-btn').hide();
                        $('#mbq_polling_status').html(
                            '<div style="color: #856404; line-height: 1.6;">' +
                            '✅ Đã nhận thanh toán thành công!<br><br>' +
                            '⏳ Sản phẩm đang được admin xử lý giao hàng.<br>' +
                            '📞 Nếu chờ lâu, liên hệ admin:<br>' +
                            '• Telegram: <a href="https://t.me/BinLate207" target="_blank">@BinLate207</a><br>' +
                            '• Zalo: <a href="https://zalo.me/0834564901" target="_blank">0834564901</a>' +
                            '</div>'
                        );
                    } else if (status === 'EXPIRED' || status === 'CANCELLED') {
                        if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                        clearInterval(countdownInterval);
                        var statusText = status === 'EXPIRED' ? 'hết hạn' : 'bị hủy';
                        $('#mbq_polling_status').text('Đơn hàng đã ' + statusText + '. Popup sẽ tự động đóng sau 3 giây...').css('color', 'red');
                        $('#mbq-cancel-order-btn').hide();
                        setTimeout(function() {
                            if (typeof window.mbqCloseModalWithoutConfirm === 'function') {
                                window.mbqCloseModalWithoutConfirm();
                            } else {
                                jQuery('.mbq-close').first().trigger('click');
                            }
                        }, 3000);
                    } else {
                        window.mbqPollAttempt = (window.mbqPollAttempt || 0) + 1;
                        scheduleOrderStatusPoll();
                    }
                } else {
                    window.mbqPollAttempt = (window.mbqPollAttempt || 0) + 1;
                    scheduleOrderStatusPoll();
                }
            },
            error: function() {
                window.mbqPollAttempt = (window.mbqPollAttempt || 0) + 1;
                scheduleOrderStatusPoll();
            }
        });
    }

    // Handle Cancel Order using delegation
    $(document).on('click', '#mbq-cancel-order-btn', function(e) {
        e.preventDefault();
        if (!currentOrderId) return;

        if (!confirm('Bạn có chắc chắn muốn hủy đơn hàng này?')) {
            return;
        }

        var $btn = $(this);
        $btn.prop('disabled', true).text('Đang hủy...');

        getFreshNonce(function(nonce) {
            $.ajax({
                url: mbq_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'mbq_cancel_order',
                    nonce: nonce,
                    order_id: currentOrderId,
                    email: window.mbqCurrentEmail
                },
                success: function(response) {
                    if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
                    clearInterval(countdownInterval);
                    
                    alert('Đơn hàng đã được hủy thành công!');
                    
                    if (window.mbqUserLoggedInDuringSession) {
                        window.location.reload();
                        return;
                    }
                    
                    // Hide modal and reset
                    $('#mbq-checkout-modal').hide();
                    $('#mbq-step-2').hide();
                    $('#mbq-step-1').show();
                    $('.mbq-submit-auth').prop('disabled', false).text('Tiếp tục thanh toán');
                    
                    // Reset fields
                    currentOrderId = null;
                    $btn.prop('disabled', false).text('Hủy đơn hàng');
                },
                error: function() {
                    alert('Lỗi kết nối server, không thể hủy đơn hàng lúc này.');
                    $btn.prop('disabled', false).text('Hủy đơn hàng');
                }
            });
        });
    });

    // Expose close cancellation function to window so mbq-popup.js can trigger background order cancellation on overlay OK đóng


    // Expose reset function to window so mbq-popup.js can call it on close
    window.mbqResetCheckout = function() {
        if (pollingInterval) { clearTimeout(pollingInterval); pollingInterval = null; }
        if (countdownInterval) clearInterval(countdownInterval);
        currentOrderId = null;
        $('.mbq-submit-auth').prop('disabled', false).text('Tiếp tục thanh toán');
        if (window.mbqTurnstile) {
            window.mbqTurnstile.remove('#mbq-turnstile-container');
        } else {
            $('#mbq-turnstile-container').hide().empty();
        }
        turnstileToken = '';
        clearAuthErrors();
        $('#mbq-post-login-contact').hide().empty();
    };
});
