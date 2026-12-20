/* Receipt credentials stay in memory; never analytics, query strings or storage. */
(function () {
    'use strict';
    var params = new URLSearchParams(window.location.hash.slice(1));
    var order = params.get('order_id') || '';
    var token = params.get('token') || '';
    if (window.location.hash || window.location.search) {
        window.history.replaceState(null, '', window.location.pathname);
    }
    params = null;
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.getElementById('mbq-guest-receipt');
        if (!root) return;
        var status = document.getElementById('receipt-status');
        var retry = document.getElementById('receipt-retry');
        var result = document.getElementById('receipt-result');
        var busy = false;
        function message(text, error) {
            status.textContent = text;
            status.classList.toggle('error', !!error);
        }
        async function load() {
            if (busy) return;
            if (!/^[A-Za-z0-9_-]{1,64}$/.test(order) || !/^[A-Za-z0-9_-]{32,256}$/.test(token)) {
                message('Vui lòng mở link nhận hàng đầy đủ trong email. Nếu link đã hết hạn, hãy liên hệ hỗ trợ và cung cấp mã đơn hàng.', true);
                return;
            }
            busy = true; retry.hidden = true;
            message('Đang xác minh quyền nhận sản phẩm…', false);
            try {
                var endpoint = new URL(root.getAttribute('data-endpoint'), window.location.href);
                if (endpoint.origin !== window.location.origin) throw new Error('endpoint');
                var response = await fetch(endpoint.href, {
                    method: 'POST', credentials: 'omit', cache: 'no-store', referrerPolicy: 'no-referrer',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                    body: new URLSearchParams({ action: 'mbq_guest_delivery', order_id: order, token: token })
                });
                var payload = await response.json();
                if (!response.ok || !payload.success || !payload.data || payload.data.order_id !== order || !Array.isArray(payload.data.keys)) {
                    message(payload.data && typeof payload.data.message === 'string' ? payload.data.message : 'Không thể mở sản phẩm. Vui lòng kiểm tra link hoặc liên hệ hỗ trợ.', true);
                    retry.hidden = false; return;
                }
                var data = payload.data;
                var keys = data.keys.filter(function (key) { return typeof key === 'string' && key.trim(); });
                if (!keys.length) throw new Error('empty');
                document.getElementById('receipt-order').textContent = 'Đơn ' + order;
                document.getElementById('receipt-product').textContent = data.product_name;
                var list = document.getElementById('receipt-keys'); list.replaceChildren();
                keys.forEach(function (key, index) {
                    var item = document.createElement('section'); item.className = 'product-item';
                    var label = document.createElement('h3'); label.textContent = 'Sản phẩm ' + (index + 1);
                    var content = document.createElement('pre'); content.textContent = key;
                    var copy = document.createElement('button'); copy.type = 'button'; copy.textContent = 'Sao chép thông tin';
                    copy.addEventListener('click', async function () {
                        try { await navigator.clipboard.writeText(key); copy.textContent = 'Đã sao chép'; }
                        catch (error) { copy.textContent = 'Hãy chọn nội dung để sao chép'; }
                    });
                    item.append(label, content, copy); list.appendChild(item);
                });
                result.hidden = false;
                message('Đã xác minh. Sản phẩm của anh/chị ở bên dưới.', false);
                token = ''; // No credential retained after the authorized response.
            } catch (error) {
                message('Chưa kết nối được để nhận sản phẩm. Vui lòng thử lại hoặc liên hệ hỗ trợ.', true);
                retry.hidden = false;
            } finally { busy = false; }
        }
        retry.addEventListener('click', load);
        window.addEventListener('pagehide', function () { token = ''; document.getElementById('receipt-keys').replaceChildren(); });
        load();
    });
}());
