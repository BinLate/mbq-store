/* Shared v2 checkbox lifecycle for the popup and Classic checkout. */
(function () {
    'use strict';
    var widgets = new WeakMap();
    var loading = null;
    var scriptId = 'mbq-google-recaptcha';

    function status(container, message) {
        var box = container.parentNode.querySelector('.mbq-recaptcha-status');
        if (!box) {
            box = document.createElement('p');
            box.className = 'mbq-recaptcha-status';
            box.setAttribute('role', 'status');
            container.parentNode.appendChild(box);
        }
        if (box.textContent !== message) box.textContent = message;
    }

    function input(container) {
        var field = container.parentNode.querySelector('input[name="mbq_recaptcha_token"]');
        if (!field) {
            field = document.createElement('input');
            field.type = 'hidden';
            field.name = 'mbq_recaptcha_token';
            container.parentNode.appendChild(field);
        }
        return field;
    }

    function retryAction(container, callback) {
        if (container.parentNode.querySelector('.mbq-recaptcha-retry')) return;
        var retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'mbq-recaptcha-retry';
        retry.textContent = 'Thử lại xác minh';
        retry.addEventListener('click', function () { retry.remove(); callback(); });
        container.parentNode.appendChild(retry);
    }

    function load() {
        if (window.grecaptcha && typeof window.grecaptcha.render === 'function') return Promise.resolve();
        if (loading) return loading;
        loading = new Promise(function (resolve, reject) {
            var script = document.querySelector('script[src*="google.com/recaptcha/api.js"],script[src*="recaptcha.net/recaptcha/api.js"]');
            var ownsScript = !script;
            if (!script) {
                script = document.createElement('script');
                script.id = scriptId;
                script.src = 'https://www.google.com/recaptcha/api.js?render=explicit&hl=vi';
                script.async = true;
                script.defer = true;
            }
            var tries = 0;
            var timer = setInterval(function () {
                if (window.grecaptcha && typeof window.grecaptcha.render === 'function') {
                    clearInterval(timer);
                    resolve();
                } else if (++tries >= 80) {
                    clearInterval(timer);
                    if (ownsScript) script.remove();
                    loading = null;
                    reject(new Error('unavailable'));
                }
            }, 250);
            if (ownsScript) document.head.appendChild(script);
        });
        return loading;
    }

    function render(container) {
        if (widgets.has(container) || !container.getClientRects().length) return;
        var key = container.getAttribute('data-sitekey');
        if (!key) {
            status(container, 'Xác minh bảo mật chưa được cấu hình. Vui lòng liên hệ hỗ trợ.');
            return;
        }
        widgets.set(container, { id: null, token: '' });
        status(container, 'Đang tải xác minh bảo mật…');
        load().then(function () {
            if (!container.isConnected) return;
            var record = widgets.get(container);
            record.id = window.grecaptcha.render(container, {
                sitekey: key,
                size: container.parentNode.clientWidth < 310 ? 'compact' : 'normal',
                callback: function (token) {
                    record.token = token;
                    input(container).value = token;
                    status(container, 'Đã hoàn thành xác minh bảo mật.');
                },
                'expired-callback': function () {
                    record.token = '';
                    input(container).value = '';
                    status(container, 'Xác minh đã hết hạn. Vui lòng xác minh lại.');
                },
                'error-callback': function () {
                    record.token = '';
                    input(container).value = '';
                    status(container, 'Xác minh Google gặp lỗi. Vui lòng thử lại hoặc liên hệ hỗ trợ.');
                    retryAction(container, function () { window.mbqRecaptcha.reset(container); });
                }
            });
            status(container, 'Vui lòng hoàn thành reCAPTCHA.');
        }).catch(function () {
            widgets.delete(container);
            status(container, 'Không thể tải xác minh bảo mật. Kiểm tra kết nối và thử lại.');
            retryAction(container, function () { render(container); });
        });
    }

    window.mbqRecaptcha = {
        renderAll: function () { document.querySelectorAll('.mbq-recaptcha-widget').forEach(render); },
        getToken: function (container) { var record = container && widgets.get(container); return record ? record.token : ''; },
        reset: function (container) {
            var record = container && widgets.get(container);
            if (!record) return;
            record.token = '';
            input(container).value = '';
            if (record.id !== null && window.grecaptcha) window.grecaptcha.reset(record.id);
            status(container, 'Vui lòng xác minh lại trước khi tiếp tục.');
        }
    };

    function ready() {
        window.mbqRecaptcha.renderAll();
        // The popup's visibility and WooCommerce fragments can change after load.
        var scheduled = false;
        new MutationObserver(function () {
            if (scheduled) return;
            scheduled = true;
            window.requestAnimationFrame(function () { scheduled = false; window.mbqRecaptcha.renderAll(); });
        }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style'] });
        if (window.jQuery) {
            var acknowledged = false;
            window.jQuery(document.body).on('update_checkout', function () {
                var checkbox = document.querySelector('[name="mbq_email_acknowledged"]');
                acknowledged = checkbox ? checkbox.checked : acknowledged;
            }).on('updated_checkout', function () {
                var checkbox = document.querySelector('[name="mbq_email_acknowledged"]');
                if (checkbox) checkbox.checked = acknowledged;
                window.mbqRecaptcha.renderAll();
            }).on('checkout_error', function () {
                document.querySelectorAll('.mbq-recaptcha-widget').forEach(window.mbqRecaptcha.reset);
            });
            window.jQuery('form.checkout').on('checkout_place_order', function () {
                var form = this;
                var first = form.querySelector('[name="billing_email"]');
                var confirm = form.querySelector('[name="billing_email_confirm"]');
                if (first && confirm) {
                    confirm.setCustomValidity(first.value.trim().toLowerCase() === confirm.value.trim().toLowerCase() ? '' : 'Hai địa chỉ email không khớp. Vui lòng kiểm tra lại để bảo đảm bạn nhận được sản phẩm.');
                }
                if (!form.checkValidity()) { form.reportValidity(); return false; }
            });
            window.jQuery(document.body).on('input', '[name="billing_email"], [name="billing_email_confirm"]', function () {
                var confirm = document.querySelector('[name="billing_email_confirm"]');
                if (confirm) confirm.setCustomValidity('');
            });
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
    else ready();
}());
