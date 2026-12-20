(function () {
    'use strict';

    var EMAIL_EDITOR_ID = 'mbq_email_editor_body';

    function initMbqAdminTabs() {
        var root = document.querySelector('.mbq-admin-wrap');
        if (!root) return;

        var tabs = root.querySelectorAll('.mbq-admin__tab');
        var panels = root.querySelectorAll('.mbq-admin__panel');
        if (!tabs.length || !panels.length) return;

        function activate(tabId) {
            tabs.forEach(function (tab) {
                var active = tab.getAttribute('data-tab') === tabId;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            panels.forEach(function (panel) {
                panel.classList.toggle('is-active', panel.getAttribute('data-tab') === tabId);
            });
            try {
                window.localStorage.setItem('mbq_admin_active_tab', tabId);
            } catch (e) {
                /* ignore */
            }
        }

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                activate(tab.getAttribute('data-tab'));
            });
        });

        var saved = '';
        try {
            saved = window.localStorage.getItem('mbq_admin_active_tab') || '';
        } catch (e) {
            saved = '';
        }
        var initial = saved && root.querySelector('.mbq-admin__tab[data-tab="' + saved + '"]') ? saved : tabs[0].getAttribute('data-tab');
        activate(initial);
    }

    function getEmailBody() {
        if (window.tinymce) {
            var ed = tinymce.get(EMAIL_EDITOR_ID);
            if (ed) {
                return ed.getContent();
            }
        }
        if (window.wp && wp.editor && typeof wp.editor.getContent === 'function') {
            try {
                return wp.editor.getContent(EMAIL_EDITOR_ID);
            } catch (e) { /* ignore */ }
        }
        var el = document.getElementById(EMAIL_EDITOR_ID);
        return el ? el.value : '';
    }

    function setEmailBody(html) {
        html = html || '';
        if (window.tinymce) {
            var ed = tinymce.get(EMAIL_EDITOR_ID);
            if (ed) {
                ed.setContent(html);
                return;
            }
        }
        var el = document.getElementById(EMAIL_EDITOR_ID);
        if (el) {
            el.value = html;
        }
    }

    /**
     * TinyMCE often fails when first inited inside display:none.
     * Re-init after the modal is visible.
     */
    function refreshVisualEditor(html, done) {
        var content = html || '';

        function finish() {
            setEmailBody(content);
            if (typeof done === 'function') done();
        }

        if (!(window.wp && wp.editor && typeof wp.editor.initialize === 'function')) {
            finish();
            return;
        }

        try {
            if (typeof wp.editor.remove === 'function') {
                wp.editor.remove(EMAIL_EDITOR_ID);
            }
        } catch (e) { /* ignore */ }

        // Ensure textarea exists for re-init
        var el = document.getElementById(EMAIL_EDITOR_ID);
        if (el) {
            el.value = content;
        }

        wp.editor.initialize(EMAIL_EDITOR_ID, {
            tinymce: {
                wpautop: true,
                toolbar1: 'formatselect,bold,italic,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,wp_adv',
                toolbar2: 'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help',
                height: 360
            },
            quicktags: true,
            mediaButtons: true
        });

        // TinyMCE init is async
        var tries = 0;
        (function waitReady() {
            tries += 1;
            if (window.tinymce && tinymce.get(EMAIL_EDITOR_ID)) {
                setEmailBody(content);
                if (typeof done === 'function') done();
                return;
            }
            if (tries < 40) {
                setTimeout(waitReady, 50);
            } else if (typeof done === 'function') {
                done();
            }
        })();
    }

    function initMbqEmailEditor() {
        if (typeof mbqAdmin === 'undefined') return;

        var modal = document.getElementById('mbq-email-editor-modal');
        if (!modal) return;

        var typeInput = document.getElementById('mbq-email-editor-type');
        var subjectInput = document.getElementById('mbq-email-editor-subject');
        var titleEl = document.getElementById('mbq-email-editor-title');
        var statusEl = document.getElementById('mbq-email-editor-status');
        var saveBtn = document.getElementById('mbq-email-editor-save');

        function setStatus(msg, isError) {
            if (!statusEl) return;
            if (!msg) {
                statusEl.hidden = true;
                statusEl.textContent = '';
                return;
            }
            statusEl.hidden = false;
            statusEl.textContent = msg;
            statusEl.classList.toggle('is-error', !!isError);
        }

        function openEditor(type, label) {
            var tpl = (mbqAdmin.templates && mbqAdmin.templates[type]) ? mbqAdmin.templates[type] : { subject: '', body: '' };
            typeInput.value = type;
            subjectInput.value = tpl.subject || '';
            if (titleEl) {
                titleEl.textContent = 'Soạn thảo: ' + (label || type);
            }
            setStatus('');
            modal.hidden = false;
            document.body.classList.add('mbq-admin-modal-open');
            subjectInput.focus();

            // Defer until modal is painted so TinyMCE gets correct size
            setTimeout(function () {
                refreshVisualEditor(tpl.body || '', function () {
                    subjectInput.focus();
                });
            }, 30);
        }

        function closeEditor() {
            modal.hidden = true;
            document.body.classList.remove('mbq-admin-modal-open');
            setStatus('');
        }

        document.querySelectorAll('.mbq-admin__email-open').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                openEditor(btn.getAttribute('data-email-type'), btn.getAttribute('data-email-title'));
            });
        });

        modal.querySelectorAll('[data-mbq-email-close]').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                closeEditor();
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.hidden) {
                closeEditor();
            }
        });

        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                var type = typeInput.value;
                saveBtn.disabled = true;
                setStatus(mbqAdmin.i18n.saving || 'Đang lưu…', false);
                var body = new FormData();
                body.append('action', 'mbq_save_email_template');
                body.append('nonce', mbqAdmin.nonce);
                body.append('email_type', type);
                body.append('subject', subjectInput.value);
                body.append('body', getEmailBody());

                fetch(mbqAdmin.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (json) {
                        saveBtn.disabled = false;
                        if (!json || !json.success) {
                            setStatus((json && json.data && json.data.message) || mbqAdmin.i18n.error, true);
                            return;
                        }
                        if (!mbqAdmin.templates) mbqAdmin.templates = {};
                        mbqAdmin.templates[type] = {
                            subject: json.data.subject,
                            body: json.data.body
                        };
                        setEmailBody(json.data.body || '');
                        setStatus(json.data.message || mbqAdmin.i18n.saved, false);
                    })
                    .catch(function () {
                        saveBtn.disabled = false;
                        setStatus(mbqAdmin.i18n.error, true);
                    });
            });
        }

        document.querySelectorAll('.mbq-admin__email-test').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var type = btn.getAttribute('data-email-type');
                var original = btn.textContent;
                btn.disabled = true;
                btn.textContent = mbqAdmin.i18n.testing || 'Đang gửi…';
                var body = new FormData();
                body.append('action', 'mbq_test_store_email');
                body.append('nonce', mbqAdmin.nonce);
                body.append('email_type', type);

                fetch(mbqAdmin.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (json) {
                        btn.disabled = false;
                        btn.textContent = original;
                        window.alert((json && json.data && json.data.message) || (json && json.success ? mbqAdmin.i18n.sent : mbqAdmin.i18n.error));
                    })
                    .catch(function () {
                        btn.disabled = false;
                        btn.textContent = original;
                        window.alert(mbqAdmin.i18n.error);
                    });
            });
        });
    }

    /* ==========================================================================
       POPUP BENEFITS REPEATER & LIVE PREVIEW
       ========================================================================== */

    function initMbqPopupSettings() {
        var repeater = document.getElementById('mbqBenefitsRepeater');
        var hiddenInput = document.getElementById('mbq_popup_benefits');
        var list = document.getElementById('mbqBenefitsList');
        var addBtn = document.getElementById('mbqAddBenefitBtn');

        // Live preview elements
        var preview = document.getElementById('mbqPopupPreview');
        var previewIcon = document.getElementById('previewIcon');
        var previewTitle = document.getElementById('previewTitle');
        var previewDesc = document.getElementById('previewDesc');
        var previewBenefits = document.getElementById('previewBenefits');
        var previewCta = document.getElementById('previewCta');
        var mockupWrapper = document.querySelector('.mbq-preview-mockup-wrapper');

        // Inputs
        var inputIcon = document.getElementById('mbq_popup_icon');
        var inputTitle = document.getElementById('mbq_popup_title');
        var inputDesc = document.getElementById('mbq_popup_desc');
        var inputBtnText = document.getElementById('mbq_popup_btn_text');
        var inputMaxWidth = document.getElementById('mbq_popup_max_width');

        function updatePreview() {
            if (!preview) return;

            if (previewIcon && inputIcon) {
                previewIcon.textContent = inputIcon.value.trim() || '🎁';
            }
            if (previewTitle && inputTitle) {
                previewTitle.textContent = inputTitle.value.trim() || 'Mua hàng qua Telegram Bot';
            }
            if (previewDesc && inputDesc) {
                var desc = inputDesc.value.trim();
                previewDesc.textContent = desc;
                previewDesc.style.display = desc ? 'block' : 'none';
            }
            if (previewCta && inputBtnText) {
                previewCta.textContent = inputBtnText.value.trim() || 'Mua qua Telegram';
            }

            if (mockupWrapper && inputMaxWidth && mockupWrapper.classList.contains('device-desktop')) {
                var mw = parseInt(inputMaxWidth.value, 10);
                if (mw >= 280 && mw <= 520) {
                    mockupWrapper.style.maxWidth = mw + 'px';
                } else {
                    mockupWrapper.style.maxWidth = '360px';
                }
            }

            if (previewBenefits && list) {
                var rows = list.querySelectorAll('.mbq-benefit-row');
                var html = '';
                rows.forEach(function (row) {
                    var iconEl = row.querySelector('.mbq-benefit-icon');
                    var textEl = row.querySelector('.mbq-benefit-text');
                    var icon = (iconEl && iconEl.value.trim()) || '✓';
                    var text = (textEl && textEl.value.trim()) || '';
                    if (text) {
                        html += '<li><span class="benefit-ico">' + escapeHtml(icon) + '</span> <span>' + escapeHtml(text) + '</span></li>';
                    }
                });
                previewBenefits.innerHTML = html;
            }
        }

        function escapeHtml(str) {
            var div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function syncBenefitsToHidden() {
            if (!list || !hiddenInput) return;
            var rows = list.querySelectorAll('.mbq-benefit-row');
            var items = [];
            rows.forEach(function (row) {
                var iconEl = row.querySelector('.mbq-benefit-icon');
                var textEl = row.querySelector('.mbq-benefit-text');
                var text = (textEl && textEl.value.trim()) || '';
                if (text) {
                    items.push({
                        icon: (iconEl && iconEl.value.trim()) || '✓',
                        text: text
                    });
                }
            });
            hiddenInput.value = JSON.stringify(items);
            updatePreview();
        }

        function bindRowEvents(row) {
            var delBtn = row.querySelector('.mbq-benefit-del');
            if (delBtn) {
                delBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    row.remove();
                    syncBenefitsToHidden();
                });
            }

            var inputs = row.querySelectorAll('input');
            inputs.forEach(function (inp) {
                inp.addEventListener('input', syncBenefitsToHidden);
            });

            // HTML5 Drag and Drop reordering
            row.setAttribute('draggable', 'true');
            row.addEventListener('dragstart', function (e) {
                row.classList.add('is-dragging');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', '');
            });

            row.addEventListener('dragend', function () {
                row.classList.remove('is-dragging');
                syncBenefitsToHidden();
            });

            row.addEventListener('dragover', function (e) {
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                var dragging = list.querySelector('.is-dragging');
                if (dragging && dragging !== row) {
                    var rect = row.getBoundingClientRect();
                    var midY = rect.top + rect.height / 2;
                    if (e.clientY < midY) {
                        list.insertBefore(dragging, row);
                    } else {
                        list.insertBefore(dragging, row.nextSibling);
                    }
                }
            });
        }

        if (list) {
            list.querySelectorAll('.mbq-benefit-row').forEach(bindRowEvents);
        }

        if (addBtn && list) {
            addBtn.addEventListener('click', function (e) {
                e.preventDefault();
                var newRow = document.createElement('div');
                newRow.className = 'mbq-benefit-row';
                newRow.innerHTML =
                    '<span class="mbq-benefit-handle" title="Kéo để sắp xếp">☰</span>' +
                    '<input type="text" class="mbq-benefit-icon" value="✓" placeholder="Icon" maxlength="8" />' +
                    '<input type="text" class="mbq-benefit-text" value="" placeholder="Nội dung ưu đãi mới..." />' +
                    '<button type="button" class="mbq-benefit-del" title="Xóa ưu đãi">&times;</button>';
                list.appendChild(newRow);
                bindRowEvents(newRow);
                var newText = newRow.querySelector('.mbq-benefit-text');
                if (newText) newText.focus();
                syncBenefitsToHidden();
            });
        }

        // Live inputs listener
        [inputIcon, inputTitle, inputDesc, inputBtnText, inputMaxWidth].forEach(function (el) {
            if (el) {
                el.addEventListener('input', updatePreview);
            }
        });

        // Device Switcher
        var deviceBtns = document.querySelectorAll('.mbq-device-btn');
        deviceBtns.forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                deviceBtns.forEach(function (b) { b.classList.remove('is-active'); });
                btn.classList.add('is-active');
                var device = btn.getAttribute('data-device');
                if (mockupWrapper) {
                    mockupWrapper.classList.remove('device-desktop', 'device-mobile');
                    mockupWrapper.classList.add('device-' + device);
                    if (device === 'desktop') {
                        var mw = parseInt(inputMaxWidth ? inputMaxWidth.value : '360', 10) || 360;
                        mockupWrapper.style.maxWidth = mw + 'px';
                    } else {
                        mockupWrapper.style.maxWidth = '300px';
                    }
                }
            });
        });

        updatePreview();
    }

    /* ==========================================================================
       CHAT CHANNELS REPEATER
       ========================================================================== */

    function initMbqChatSettings() {
        var repeater = document.getElementById('mbqChatRepeater');
        var list = document.getElementById('mbqChatList');
        var hiddenInput = document.getElementById('mbq_chat_buttons');
        var addBtn = document.getElementById('mbqAddChatBtn');
        var emptyMsg = document.getElementById('mbqChatEmpty');
        if (!repeater || !list || !hiddenInput) return;

        function refreshEmptyState() {
            if (!emptyMsg) return;
            emptyMsg.hidden = list.querySelectorAll('.mbq-chat-row').length > 0;
        }

        // The SVG box only means something for the Custom channel.
        function syncRowMode(row) {
            var typeEl = row.querySelector('.mbq-chat-type');
            row.classList.toggle('is-custom', !!typeEl && typeEl.value === 'custom');
        }

        function syncToHidden() {
            var rows = list.querySelectorAll('.mbq-chat-row');
            var items = [];
            rows.forEach(function (row) {
                var typeEl = row.querySelector('.mbq-chat-type');
                var textEl = row.querySelector('.mbq-chat-text');
                var valueEl = row.querySelector('.mbq-chat-value');
                var iconEl = row.querySelector('.mbq-chat-icon');
                var value = (valueEl && valueEl.value.trim()) || '';
                if (!value) return;
                var type = (typeEl && typeEl.value) || 'custom';
                items.push({
                    type: type,
                    text: (textEl && textEl.value.trim()) || '',
                    value: value,
                    icon: type === 'custom' && iconEl ? iconEl.value : ''
                });
            });
            hiddenInput.value = JSON.stringify(items);
            refreshEmptyState();
        }

        function bindRow(row) {
            var delBtn = row.querySelector('.mbq-benefit-del');
            if (delBtn) {
                delBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    row.remove();
                    syncToHidden();
                });
            }

            syncRowMode(row);

            row.querySelectorAll('input, textarea, select').forEach(function (el) {
                el.addEventListener('input', syncToHidden);
                el.addEventListener('change', function () {
                    syncRowMode(row);
                    syncToHidden();
                });
            });

            row.setAttribute('draggable', 'true');
            row.addEventListener('dragstart', function (e) {
                row.classList.add('is-dragging');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', '');
            });
            row.addEventListener('dragend', function () {
                row.classList.remove('is-dragging');
                syncToHidden();
            });
            row.addEventListener('dragover', function (e) {
                e.preventDefault();
                var dragging = list.querySelector('.is-dragging');
                if (dragging && dragging !== row) {
                    var rect = row.getBoundingClientRect();
                    if (e.clientY < rect.top + rect.height / 2) {
                        list.insertBefore(dragging, row);
                    } else {
                        list.insertBefore(dragging, row.nextSibling);
                    }
                }
            });
        }

        list.querySelectorAll('.mbq-chat-row').forEach(bindRow);
        refreshEmptyState();

        if (addBtn) {
            addBtn.addEventListener('click', function (e) {
                e.preventDefault();
                // Read the channel options from the PHP-rendered template, not
                // from an existing row: on a fresh install there are no rows,
                // and copying a row would also propagate a stale option list.
                var template = document.getElementById('mbqChatTypeTemplate');
                var optionsHtml = template ? template.innerHTML : '';
                if (!optionsHtml) return;

                var newRow = document.createElement('div');
                newRow.className = 'mbq-benefit-row mbq-chat-row';
                newRow.innerHTML =
                    '<span class="mbq-benefit-handle" title="Kéo để sắp xếp">☰</span>' +
                    '<select class="mbq-chat-type">' + optionsHtml + '</select>' +
                    '<input type="text" class="mbq-chat-text" value="" placeholder="Tên hiển thị (VD: Chat Zalo)" />' +
                    '<input type="text" class="mbq-chat-value" value="" placeholder="ID / SĐT / Link" />' +
                    '<textarea class="mbq-chat-icon" rows="2" placeholder="Dán mã SVG icon (chỉ dùng cho Custom)"></textarea>' +
                    '<button type="button" class="mbq-benefit-del" title="Xóa kênh">&times;</button>';
                list.appendChild(newRow);
                bindRow(newRow);
                var valueInput = newRow.querySelector('.mbq-chat-value');
                if (valueInput) valueInput.focus();
                syncToHidden();
            });
        }
    }

    function boot() {
        initMbqAdminTabs();
        initMbqEmailEditor();
        initMbqPopupSettings();
        initMbqChatSettings();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
