/* Shared, lazy-loaded Cloudflare Turnstile widgets for MBQ forms. */
(function (window, document, $) {
    'use strict';

    var records = new WeakMap();
    var loading = null;
    var lastContainer = null;
    var scriptId = 'mbq-cloudflare-turnstile';

    function resolve(container) {
        if (typeof container === 'string') return document.querySelector(container);
        return container && container.nodeType === 1 ? container : null;
    }

    function fieldName(container) {
        var explicit = container.getAttribute('data-token-field');
        if (explicit) return explicit;
        var action = container.getAttribute('data-action');
        if (action === 'mbq_guest_checkout') return 'mbq_guest_turnstile_token';
        if (action === 'mbq_login' || action === 'mbq_register') return 'turnstile_token';
        return '';
    }

    function fieldHost(container) {
        if (typeof container.closest === 'function') {
            var form = container.closest('form');
            if (form) return form;
        }
        return container.parentNode;
    }

    function hiddenField(container) {
        var name = fieldName(container);
        var host = fieldHost(container);
        if (!name || !host) return null;
        var selector = 'input[type="hidden"][name="' + name + '"]';
        var field = host.querySelector(selector);
        if (!field) {
            field = document.createElement('input');
            field.type = 'hidden';
            field.name = name;
            host.appendChild(field);
        }
        return field;
    }

    function status(container, message) {
        if (!container.parentNode) return;
        var box = container.parentNode.querySelector('.mbq-turnstile-status');
        if (!box) {
            box = document.createElement('p');
            box.className = 'mbq-turnstile-status';
            box.setAttribute('role', 'status');
            container.parentNode.appendChild(box);
        }
        box.textContent = message;
    }

    function retryButton(container, callback) {
        if (!container.parentNode || container.parentNode.querySelector('.mbq-turnstile-retry')) return;
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'mbq-turnstile-retry';
        button.textContent = 'Thử tải lại xác minh';
        button.addEventListener('click', function () {
            button.remove();
            callback();
        });
        container.parentNode.appendChild(button);
    }

    function clearToken(container, record) {
        record.token = '';
        var field = hiddenField(container);
        if (field) field.value = '';
    }

    function loadScript() {
        if (window.turnstile && typeof window.turnstile.render === 'function') return Promise.resolve();
        if (loading) return loading;

        loading = new Promise(function (resolveLoad, rejectLoad) {
            var script = document.querySelector('script[src*="challenges.cloudflare.com/turnstile/v0/api.js"]');
            var ownsScript = !script;
            var poll = null;
            if (!script) {
                script = document.createElement('script');
                script.id = scriptId;
                script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=mbqTurnstileReady';
                script.async = true;
                script.defer = true;
            }

            var settled = false;
            var timer = setTimeout(function () {
                finish(new Error('unavailable'));
            }, 15000);
            function finish(error) {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                if (poll) clearInterval(poll);
                if (error) {
                    if (ownsScript) script.remove();
                    loading = null;
                    rejectLoad(error);
                } else {
                    resolveLoad();
                }
            }

            window.mbqTurnstileReady = function () {
                if (window.turnstile && typeof window.turnstile.render === 'function') finish();
            };
            if (window.turnstile && typeof window.turnstile.render === 'function') finish();
            else if (ownsScript) document.head.appendChild(script);
            else {
                var tries = 0;
                poll = setInterval(function () {
                    if (window.turnstile && typeof window.turnstile.render === 'function') {
                        clearInterval(poll);
                        finish();
                    } else if (++tries >= 60) {
                        clearInterval(poll);
                    }
                }, 250);
            }
        });
        return loading;
    }

    function render(container, callbacks) {
        if (!container || !container.isConnected || !container.getClientRects().length) return Promise.resolve(false);
        var existing = records.get(container);
        if (existing && existing.id !== null) {
            // Callbacks carry the active checkout generation. Refresh them even
            // when Cloudflare already rendered this container.
            existing.callbacks = callbacks || existing.callbacks;
            return Promise.resolve(true);
        }
        var key = container.getAttribute('data-sitekey') || (callbacks && callbacks.siteKey) || '';
        var action = container.getAttribute('data-action') || (callbacks && callbacks.action) || '';
        if (!key || !action) {
            status(container, 'Cấu hình xác minh chống spam chưa đầy đủ. Vui lòng thử lại sau.');
            return Promise.resolve(false);
        }

        var record = existing || { id: null, token: '', callbacks: null, loading: false };
        if (record.loading) return record.promise || Promise.resolve(false);
        record.loading = true;
        record.callbacks = callbacks || record.callbacks;
        records.set(container, record);
        lastContainer = container;
        status(container, 'Đang tải xác minh chống spam…');

        record.promise = loadScript().then(function () {
            record.loading = false;
            if (!container.isConnected || !container.getClientRects().length) return false;
            var width = container.parentNode ? container.parentNode.clientWidth : container.clientWidth;
            try {
                record.id = window.turnstile.render(container, {
                    sitekey: key,
                    action: action,
                    size: width && width < 320 ? 'compact' : 'normal',
                    callback: function (token) {
                        record.token = typeof token === 'string' ? token : '';
                        var field = hiddenField(container);
                        if (field) field.value = record.token;
                        status(container, 'Đã hoàn thành xác minh chống spam.');
                        if (record.callbacks && typeof record.callbacks.success === 'function') record.callbacks.success(record.token);
                    },
                    'expired-callback': function () {
                        clearToken(container, record);
                        status(container, 'Xác minh đã hết hạn. Vui lòng thực hiện lại.');
                        if (record.callbacks && typeof record.callbacks.expired === 'function') record.callbacks.expired();
                    },
                    'error-callback': function () {
                        clearToken(container, record);
                        status(container, 'Không thể xác minh với Cloudflare. Vui lòng thử lại.');
                        retryButton(container, function () { reset(container); });
                        if (record.callbacks && typeof record.callbacks.error === 'function') record.callbacks.error('Không thể xác minh với Cloudflare. Vui lòng thử lại.');
                    },
                    'timeout-callback': function () {
                        clearToken(container, record);
                        status(container, 'Xác minh đã hết thời gian. Vui lòng thực hiện lại.');
                        if (record.callbacks && typeof record.callbacks.expired === 'function') record.callbacks.expired();
                    }
                });
                status(container, 'Vui lòng hoàn thành xác minh Cloudflare.');
                return true;
            } catch (error) {
                record.id = null;
                status(container, 'Không thể hiển thị xác minh Cloudflare. Vui lòng thử lại.');
                retryButton(container, function () { render(container, record.callbacks); });
                if (record.callbacks && typeof record.callbacks.error === 'function') record.callbacks.error('Không thể hiển thị xác minh Cloudflare. Vui lòng thử lại.');
                return false;
            }
        }).catch(function () {
            record.loading = false;
            record.promise = null;
            status(container, 'Không thể tải xác minh Cloudflare. Kiểm tra kết nối rồi thử lại.');
            retryButton(container, function () { render(container, record.callbacks); });
            if (record.callbacks && typeof record.callbacks.error === 'function') record.callbacks.error('Không thể tải xác minh Cloudflare. Kiểm tra kết nối rồi thử lại.');
            return false;
        });
        return record.promise;
    }

    function reset(container, expectedToken) {
        container = resolve(container) || lastContainer;
        if (!container) return;
        var record = records.get(container);
        if (!record) return;
        if (typeof expectedToken === 'string' && record.token !== expectedToken) return false;
        clearToken(container, record);
        if (record.id !== null && window.turnstile && typeof window.turnstile.reset === 'function') {
            try { window.turnstile.reset(record.id); } catch (error) { /* widget may have expired */ }
        }
        var retry = container.parentNode && container.parentNode.querySelector('.mbq-turnstile-retry');
        if (retry) retry.remove();
        if (record.id !== null) status(container, 'Vui lòng xác minh lại trước khi tiếp tục.');
        return true;
    }

    function remove(container) {
        container = resolve(container);
        if (!container) return;
        var record = records.get(container);
        if (record && record.id !== null && window.turnstile && typeof window.turnstile.remove === 'function') {
            try { window.turnstile.remove(record.id); } catch (error) { /* already removed */ }
        }
        if (record) clearToken(container, record);
        records.delete(container);
        if (lastContainer === container) lastContainer = null;
        container.replaceChildren();
        container.hidden = true;
    }

    function renderAll(root) {
        (root || document).querySelectorAll('.mbq-turnstile-widget').forEach(function (container) { render(container); });
    }

    window.mbqTurnstile = {
        render: function (container, siteKey, success, failure, action, expired) {
            container = resolve(container);
            if (!container) return Promise.resolve(false);
            if (siteKey) container.setAttribute('data-sitekey', siteKey);
            if (action) container.setAttribute('data-action', action);
            var callbacks = {
                siteKey: siteKey,
                action: action,
                success: typeof success === 'function' ? success : null,
                error: typeof failure === 'function' ? failure : null,
                expired: typeof expired === 'function' ? expired : null
            };
            container.hidden = false;
            if ($) $(container).show();
            else container.style.display = '';
            return render(container, callbacks);
        },
        renderAll: renderAll,
        getToken: function (container) {
            container = resolve(container) || lastContainer;
            var record = container && records.get(container);
            return record ? record.token : '';
        },
        reset: reset,
        remove: remove,
        resetAll: function () { document.querySelectorAll('.mbq-turnstile-widget').forEach(reset); }
    };

    if ($) {
        $(function () {
            renderAll();
            $(document.body).on('updated_checkout', function () { renderAll(); }).on('checkout_error', function () {
                document.querySelectorAll('.mbq-turnstile-widget').forEach(reset);
            });
            $('form.checkout').on('checkout_place_order', function () {
                var form = this;
                var email = form.querySelector('[name="billing_email"]');
                var confirm = form.querySelector('[name="billing_email_confirm"]');
                if (email && confirm) {
                    confirm.setCustomValidity(email.value.trim().toLowerCase() === confirm.value.trim().toLowerCase()
                        ? '' : 'Hai địa chỉ email không khớp. Vui lòng kiểm tra lại để bảo đảm bạn nhận được sản phẩm.');
                }
                if (!form.checkValidity()) { form.reportValidity(); return false; }
                if (window.mbq_ajax && !window.mbq_ajax.is_logged_in && window.mbq_ajax.turnstile_login_required) {
                    var token = form.querySelector('[name="mbq_guest_turnstile_token"]');
                    if (!token || !token.value) {
                        var widget = form.querySelector('.mbq-turnstile-widget');
                        if (widget) {
                            status(widget, 'Vui lòng hoàn thành xác minh Cloudflare trước khi đặt hàng.');
                            widget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return false;
                    }
                }
            });
            $('form.checkout').on('input', '[name="billing_email"], [name="billing_email_confirm"]', function () {
                var confirm = this.form.querySelector('[name="billing_email_confirm"]');
                if (confirm) confirm.setCustomValidity('');
            });
        });
    }
}(window, document, window.jQuery));
