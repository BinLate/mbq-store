(function ($) {
    'use strict';

    $(function () {
        var root = document.querySelector('.mbq-admin-wrap');
        var panel = root && root.querySelector('.mbq-wf-override');
        if (!panel) return;

        var oldForm = root.querySelector('form[action="options.php"]');
        var designForm = panel.querySelector('.mbq-wf-design-form');
        var frame = panel.querySelector('[data-wf-design-frame]');
        var status = panel.querySelector('[data-wf-design-status]');
        var dirtyStatus = panel.querySelector('[data-wf-design-dirty]');
        var sequence = 0;
        var request = null;
        var timer = null;
        var started = false;
        var savedSettings = '';

        function collect() {
            var values = {};
            panel.querySelectorAll('[data-wf-design-field]').forEach(function (field) {
                values[field.dataset.wfDesignField] = field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value;
            });
            return values;
        }

        function updateDirty() {
            if (!dirtyStatus) return;
            var isDirty = JSON.stringify(collect()) !== savedSettings;
            dirtyStatus.hidden = !isDirty;
            if (isDirty) dirtyStatus.textContent = 'Đang xem trước thay đổi chưa lưu';
        }

        function setStatus(message, state) {
            if (!status) return;
            status.textContent = message;
            if (state) status.dataset.state = state;
            else delete status.dataset.state;
        }

        function sync() {
            var active = panel.classList.contains('is-active');
            root.classList.toggle('is-wordfence-active', active);
            if (oldForm) oldForm.hidden = active;
            if (active && !started) {
                started = true;
                refresh();
            }
        }

        function refresh() {
            if (!frame || typeof mbqWordfenceDesign === 'undefined') return;
            updateDirty();
            var current = ++sequence;
            if (request) request.abort();
            setStatus('Đang cập nhật bản xem trước…', 'loading');
            request = $.ajax({
                url: mbqWordfenceDesign.url,
                type: 'POST',
                data: {
                    action: 'mbq_wordfence_design_preview',
                    nonce: mbqWordfenceDesign.nonce,
                    settings: collect()
                }
            }).done(function (response) {
                if (current !== sequence) return;
                if (response.success && response.data && typeof response.data.html === 'string') {
                    frame.srcdoc = response.data.html;
                    setStatus(dirtyStatus && !dirtyStatus.hidden
                        ? 'Bản xem trước đã cập nhật từ thay đổi chưa lưu.'
                        : 'Bản xem trước đang hiển thị cấu hình đã lưu.', 'success');
                } else {
                    setStatus('Không thể tạo bản xem trước. Vui lòng kiểm tra cấu hình rồi thử lại.', 'error');
                }
            }).fail(function (xhr, reason) {
                if (current !== sequence || reason === 'abort') return;
                var data = xhr.responseJSON && xhr.responseJSON.data;
                setStatus(data && data.message ? data.message : 'Không thể cập nhật bản xem trước. Vui lòng thử lại.', 'error');
            });
        }

        function schedule() {
            updateDirty();
            clearTimeout(timer);
            timer = setTimeout(refresh, 250);
        }

        // Capture the server-rendered values before initializing color picker widgets.
        savedSettings = JSON.stringify(collect());

        panel.querySelectorAll('[data-wf-design-field]').forEach(function (field) {
            field.addEventListener('input', schedule);
            field.addEventListener('change', schedule);
        });

        $(panel).find('.mbq-wf-design-color').each(function () {
            var input = this;
            $(input).wpColorPicker({
                // WordPress supports a compact Iris width; it fits the 320px editor.
                width: 220,
                change: function (event, ui) {
                    input.value = ui.color.toString();
                    schedule();
                },
                clear: schedule
            });
            $(input).closest('.wp-picker-container').find('.wp-color-result')
                .attr('aria-label', $(input).data('wf-design-color-label'));
        });

        panel.querySelectorAll('[data-wf-design-media]').forEach(function (button) {
            button.addEventListener('click', function () {
                if (!window.wp || !wp.media) {
                    setStatus('Không mở được Media Library. Hãy tải lại trang rồi thử lại.', 'error');
                    return;
                }
                var key = button.dataset.wfDesignMedia;
                var picker = wp.media({ title: 'Chọn ảnh thương hiệu', library: { type: 'image' }, multiple: false });
                picker.on('select', function () {
                    var attachment = picker.state().get('selection').first().toJSON();
                    if (['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif'].indexOf(attachment.mime) < 0
                        || attachment.filesizeInBytes > 262144) {
                        setStatus('Chọn ảnh PNG, JPEG, GIF, WebP hoặc AVIF không quá 256 KB. SVG không được hỗ trợ.', 'error');
                        return;
                    }
                    panel.querySelector('[data-wf-design-field="' + key + '"]').value = attachment.id;
                    var slot = panel.querySelector('[data-wf-design-media-slot="' + key + '"]');
                    var image = document.createElement('img');
                    image.alt = '';
                    image.src = attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url;
                    slot.replaceChildren(image);
                    schedule();
                });
                picker.open();
            });
        });

        panel.querySelectorAll('[data-wf-design-media-clear]').forEach(function (button) {
            button.addEventListener('click', function () {
                var key = button.dataset.wfDesignMediaClear;
                panel.querySelector('[data-wf-design-field="' + key + '"]').value = '0';
                panel.querySelector('[data-wf-design-media-slot="' + key + '"]').replaceChildren();
                schedule();
            });
        });

        var refreshButton = panel.querySelector('[data-wf-design-refresh]');
        if (refreshButton) refreshButton.addEventListener('click', refresh);

        panel.querySelectorAll('[data-wf-design-viewport]').forEach(function (button) {
            button.addEventListener('click', function () {
                if (frame) frame.classList.toggle('is-mobile', button.dataset.wfDesignViewport === 'mobile');
                panel.querySelectorAll('[data-wf-design-viewport]').forEach(function (item) {
                    item.setAttribute('aria-pressed', String(item === button));
                });
            });
        });

        if (designForm) {
            designForm.addEventListener('submit', function () {
                var saveButton = designForm.querySelector('button[type="submit"]');
                if (saveButton) {
                    saveButton.disabled = true;
                    saveButton.textContent = 'Đang lưu…';
                }
                if (dirtyStatus) {
                    dirtyStatus.hidden = false;
                    dirtyStatus.textContent = 'Đang lưu cấu hình…';
                }
            });
        }

        root.querySelectorAll('.mbq-admin__tab').forEach(function (tab) {
            tab.addEventListener('click', function () { window.setTimeout(sync, 0); });
        });
        if (window.location.hash === '#wordfence') {
            var tab = root.querySelector('.mbq-admin__tab[data-tab="wordfence"]');
            if (tab) tab.click();
        }
        sync();
    });
}(jQuery));
