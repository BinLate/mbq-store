(function ($, window, document) {
    'use strict';

    var config = window.mbqStockDisplay || {};
    var threshold = Number(config.lowThreshold) || 5;
    var updatingText = config.updatingText || 'Đang cập nhật tồn kho';
    var unknownText = config.unknownText || 'Chưa có số lượng tồn kho';
    var emptyText = config.outOfStockText || 'Sản phẩm tạm hết hàng.';
    var readyText = config.readyText || 'Sẵn sàng giao ngay';
    var states = new WeakMap();

    function icon(name) {
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 20 20');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        if (name === 'check') {
            path.setAttribute('d', 'M16.7 5.3a1 1 0 0 1 0 1.4l-7.4 7.4a1 1 0 0 1-1.4 0L4.3 10.5a1 1 0 1 1 1.4-1.4l2.9 2.9 6.7-6.7a1 1 0 0 1 1.4 0Z');
        } else if (name === 'warning') {
            path.setAttribute('d', 'M10 2a1 1 0 0 1 .9.55l7.1 13.2A1 1 0 0 1 17.1 17H2.9a1 1 0 0 1-.9-1.25l7.1-13.2A1 1 0 0 1 10 2Zm0 4.2a.9.9 0 0 0-.9.9v4.4a.9.9 0 1 0 1.8 0V7.1a.9.9 0 0 0-.9-.9Zm0 8.8a1 1 0 1 0 0 2 1 1 0 0 0 0-2Z');
        } else if (name === 'empty') {
            path.setAttribute('d', 'M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm3.7 10.3a1 1 0 0 1-1.4 1.4L10 11.4l-2.3 2.3a1 1 0 1 1-1.4-1.4L8.6 10 6.3 7.7a1 1 0 1 1 1.4-1.4L10 8.6l2.3-2.3a1 1 0 0 1 1.4 1.4L11.4 10l2.3 2.3Z');
        } else {
            path.setAttribute('d', 'M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm1 12H9V9h2v5Zm0-7H9V5h2v2Z');
        }
        svg.appendChild(path);
        return svg;
    }

    function stateFor(slot) {
        var state = states.get(slot);
        if (!state) {
            state = { epoch: 0, request: null, timer: null, selection: null, pendingRetries: 0 };
            states.set(slot, state);
        }
        return state;
    }

    // Ultra opts in per form so other storefront/landing controls stay unchanged.
    function syncLandingControls(slot, status, quantity) {
        var form = slot.closest('form[data-gu-stock-controls]');
        if (!form) return;
        var blocked = status === 'out' || form.getAttribute('data-gu-purchasable') !== 'true';
        form.querySelectorAll('.mbq-buy-now-btn, [data-qty-delta], input[name="quantity"]').forEach(function (control) {
            // Own only the stock lock; do not clear a checkout loading lock.
            if (blocked) {
                if (!control.hasAttribute('data-stock-disabled')) {
                    control.setAttribute('data-stock-disabled', control.disabled ? 'true' : 'false');
                }
                control.disabled = true;
            } else if (control.hasAttribute('data-stock-disabled')) {
                control.disabled = control.getAttribute('data-stock-disabled') === 'true';
                control.removeAttribute('data-stock-disabled');
            }
        });
        form.querySelectorAll('.mbq-buy-telegram-btn').forEach(function (link) {
            // Keep the linked bot available even when website inventory is empty.
            link.hidden = form.getAttribute('data-gu-purchasable') !== 'true';
        });
        var input = form.querySelector('input[name="quantity"]');
        if (input) {
            if (!input.hasAttribute('data-stock-original-max')) {
                input.setAttribute('data-stock-original-max', input.getAttribute('max') || '');
            }
            var originalMax = Number(input.getAttribute('data-stock-original-max')) || 99;
            var max = Number.isSafeInteger(quantity) && quantity > 0 ? Math.min(originalMax, quantity) : originalMax;
            input.setAttribute('max', String(max));
            input.value = String(Math.min(max, Math.max(1, parseInt(input.value, 10) || 1)));
        }
    }

    function render(slot, status, text, iconName, quantity) {
        syncLandingControls(slot, status, quantity);
        slot.replaceChildren();
        slot.className = 'mbq-stock-display mbq-stock-display--' + status;
        var primary = document.createElement('span');
        primary.className = 'mbq-stock-display__primary';
        if (iconName) primary.appendChild(icon(iconName));
        var label = document.createElement('span');
        label.textContent = text;
        primary.appendChild(label);
        slot.appendChild(primary);
        if (status === 'available' || status === 'low') {
            var ready = document.createElement('span');
            ready.className = 'mbq-stock-display__ready';
            ready.textContent = readyText;
            slot.appendChild(ready);
        }
        slot.hidden = false;
    }

    function hide(slot) {
        slot.hidden = true;
        slot.replaceChildren();
        slot.className = 'mbq-stock-display';
    }

    function cancel(state) {
        state.epoch += 1;
        state.pendingRetries = 0;
        if (state.timer) window.clearTimeout(state.timer);
        state.timer = null;
        if (state.request) {
            state.request.abort();
            state.request = null;
        }
    }

    function query(slot, selection, epoch) {
        var state = stateFor(slot);
        if (epoch !== state.epoch || !selection || !selection.botId) return;

        render(slot, 'updating', updatingText, 'info');
        var requestedAt = Date.now();
        state.request = $.ajax({
            url: config.endpoint,
            method: 'GET',
            dataType: 'json',
            timeout: 7000,
            cache: false,
            data: {
                product_id: slot.getAttribute('data-product-id'),
                variation_id: selection.variationId || 0
            }
        }).done(function (snapshot, _textStatus, xhr) {
            if (epoch !== state.epoch || state.selection !== selection) return;
            state.request = null;
            var now = Math.floor(Date.now() / 1000);
            // The origin's response time shares the cached expiry's PHP clock;
            // device and CDN clocks may differ. HTTP Date supports old payloads.
            // Subtract cache age and transit without renewing source lifetime.
            var responseDate = Date.parse(xhr.getResponseHeader('Date') || '');
            var responseAge = xhr.getResponseHeader('Age') || '';
            if (responseAge !== '' && !/^\d+$/.test(responseAge)) {
                render(slot, 'unknown', unknownText, 'info');
                retryLater(slot, selection, epoch, 60000);
                return;
            }
            if (Object.prototype.hasOwnProperty.call(snapshot || {}, 'server_time')) {
                if (!Number.isSafeInteger(snapshot.server_time) || snapshot.server_time <= 0) {
                    render(slot, 'unknown', unknownText, 'info');
                    retryLater(slot, selection, epoch, 60000);
                    return;
                }
                now = snapshot.server_time + Number(responseAge || 0)
                    + Math.ceil(Math.max(0, Date.now() - requestedAt) / 1000);
            } else if (Number.isFinite(responseDate)) {
                now = Math.floor(responseDate / 1000) + Number(responseAge || 0)
                    + Math.ceil(Math.max(0, Date.now() - requestedAt) / 1000);
            }
            if (
                !snapshot
                || !Number.isSafeInteger(snapshot.checked_at) || snapshot.checked_at <= 0
                || snapshot.checked_at > now + 5
                || !Number.isSafeInteger(snapshot.expires_at) || snapshot.expires_at <= now
                || snapshot.expires_at <= snapshot.checked_at
                || snapshot.expires_at > now + 300
            ) {
                render(slot, 'unknown', unknownText, 'info');
                var expiredInTransit = snapshot && Number.isSafeInteger(snapshot.checked_at)
                    && Number.isSafeInteger(snapshot.expires_at) && snapshot.expires_at > snapshot.checked_at
                    && snapshot.expires_at <= now
                    && (snapshot.stock_status === 'outofstock'
                        || (Number.isSafeInteger(snapshot.quantity) && snapshot.quantity >= 0));
                var pending = snapshot && (snapshot.retry_after === 5 || expiredInTransit) && state.pendingRetries < 3;
                if (pending) state.pendingRetries += 1;
                retryLater(slot, selection, epoch, pending ? 5000 : 60000);
                return;
            }

            if (snapshot.stock_status === 'outofstock') {
                render(slot, 'out', emptyText, 'empty');
            } else if (snapshot.stock_status === 'unknown' || !Number.isSafeInteger(snapshot.quantity) || snapshot.quantity < 0) {
                render(slot, 'unknown', unknownText, 'info');
                retryLater(slot, selection, epoch, 60000);
                return;
            } else if (snapshot.quantity === 0) {
                render(slot, 'out', emptyText, 'empty');
            } else if (snapshot.quantity <= threshold) {
                render(slot, 'low', 'Chỉ còn ' + snapshot.quantity + ' sản phẩm', 'warning', snapshot.quantity);
            } else {
                render(slot, 'available', 'Còn ' + snapshot.quantity + ' sản phẩm', 'check', snapshot.quantity);
            }

            var remaining = Math.max(1, (snapshot.expires_at - now) * 1000);
            state.pendingRetries = 0;
            state.timer = window.setTimeout(function () {
                if (epoch !== state.epoch || state.selection !== selection) return;
                render(slot, 'unknown', unknownText, 'info');
                query(slot, selection, epoch);
            }, remaining);
        }).fail(function (_xhr, status) {
            if (epoch !== state.epoch) return;
            state.request = null;
            if (status !== 'abort') {
                render(slot, 'unknown', unknownText, 'info');
                retryLater(slot, selection, epoch, 60000);
            }
        });
    }

    function retryLater(slot, selection, epoch, delay) {
        var state = stateFor(slot);
        state.timer = window.setTimeout(function () {
            state.timer = null;
            if (epoch === state.epoch && state.selection === selection) query(slot, selection, epoch);
        }, delay);
    }

    function select(slot, selection) {
        var state = stateFor(slot);
        cancel(state);
        state.selection = selection;
        if (!selection || !selection.botId) {
            if (slot.closest('form[data-gu-stock-controls]')) {
                render(slot, 'unknown', unknownText, 'info');
            } else {
                hide(slot);
            }
            return;
        }
        render(slot, 'updating', updatingText, 'info');
        var epoch = state.epoch;
        state.timer = window.setTimeout(function () {
            state.timer = null;
            query(slot, selection, epoch);
        }, 200);
    }

    function selectedVariation(form) {
        var selectedId = String($(form).find('input[name="variation_id"]').val() || '');
        if (!selectedId) return null;
        var variations = $(form).data('product_variations');
        if (!Array.isArray(variations)) return null;
        var variation = variations.find(function (item) {
            return String(item.variation_id) === selectedId;
        });
        if (!variation) return null;
        return {
            variationId: selectedId,
            botId: String(variation.mbq_stock_bot_product_id || '')
        };
    }

    function landingSelection(slot, detail) {
        var variationId = detail && detail.variationId != null
            ? String(detail.variationId)
            : slot.getAttribute('data-variation-id') || '';
        var botId = detail && detail.botId != null
            ? String(detail.botId)
            : slot.getAttribute('data-bot-product-id') || '';
        if (!variationId || !botId) return null;
        return { variationId: variationId, botId: botId };
    }

    $(function () {
        document.querySelectorAll('.mbq-stock-display').forEach(function (slot) {
            var variable = slot.getAttribute('data-variable') === 'true';
            if (slot.getAttribute('data-landing-stock') === 'true') {
                select(slot, landingSelection(slot));
                return;
            }
            if (!variable) {
                select(slot, { variationId: '', botId: slot.getAttribute('data-product-id') ? 'simple' : '' });
                return;
            }

            var form = slot.closest('.variations_form');
            if (!form) return;
            var initial = selectedVariation(form);
            if (initial) select(slot, initial);

            form.addEventListener('change', function (event) {
                // Capture runs before Woo's bubbling handler, which may resolve a variation synchronously.
                if (event.target && event.target.matches('select[name^="attribute_"]')) {
                    select(slot, null);
                }
            }, true);
            $(form).on('change.mbqStockDisplay', 'input.variation_id, input[name="variation_id"]', function () {
                // Also catches jQuery-triggered attribute changes from swatch/card plugins.
                if (!this.value) select(slot, null);
            });
            $(form).on('found_variation.mbqStockDisplay', function (_event, variation) {
                select(slot, variation ? {
                    variationId: String(variation.variation_id || ''),
                    botId: String(variation.mbq_stock_bot_product_id || '')
                } : null);
            });
            $(form).on('reset_data.mbqStockDisplay hide_variation.mbqStockDisplay', function () {
                select(slot, null);
            });
            if (!initial) {
                window.setTimeout(function () {
                    if (!states.get(slot) || !states.get(slot).selection) {
                        $(form).trigger('check_variations');
                    }
                }, 0);
            }
        });

        document.addEventListener('mbq:stock-selection', function (event) {
            var target = event.target;
            if (!target || !target.closest) return;
            var slot = target.closest('.mbq-stock-display[data-landing-stock="true"]');
            if (!slot) return;
            select(slot, landingSelection(slot, event.detail));
        });

        document.addEventListener('visibilitychange', function () {
            document.querySelectorAll('.mbq-stock-display').forEach(function (slot) {
                var state = states.get(slot);
                if (!state) return;
                if (document.hidden) {
                    cancel(state);
                    if (state.selection && state.selection.botId) {
                        render(slot, 'unknown', unknownText, 'info');
                    }
                    return;
                }
                if (state.selection && state.selection.botId) select(slot, state.selection);
            });
        });
    });
})(jQuery, window, document);
