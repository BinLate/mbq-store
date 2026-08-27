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

    function boot() {
        initMbqAdminTabs();
        initMbqEmailEditor();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
