/* MBQ Store - floating contact chat (ported from Foxtool chat module) */
(function () {
    'use strict';

    var CLOSE_ICON =
        '<svg class="mbq-chat-svg" width="100%" height="100%" viewBox="0 0 70 70" xmlns="http://www.w3.org/2000/svg">' +
        '<g transform="matrix(0.0803948,0,0,0.0803948,14.4189,14.4189)">' +
        '<path d="M48.536,508.793C35.983,509.523 23.638,505.35 14.104,497.154C-4.7,478.238 -4.7,447.688 14.104,428.773L425.842,17.033C445.4,-1.268 476.089,-0.251 494.389,19.307C510.938,36.992 511.903,64.176 496.648,82.989L82.483,497.154C73.071,505.232 60.924,509.397 48.536,508.793Z" style="fill:#fff"/>' +
        '<path d="M459.791,508.793C447.069,508.739 434.875,503.689 425.842,494.729L14.102,82.988C-3.319,62.644 -0.95,32.029 19.393,14.607C37.55,-0.942 64.328,-0.942 82.483,14.607L496.648,426.347C516.2,444.652 517.211,475.343 498.906,494.896C498.178,495.673 497.425,496.426 496.648,497.154C486.506,505.973 473.16,510.187 459.791,508.793Z" style="fill:#fff"/>' +
        '</g></svg>';

    function init() {
        var button = document.getElementById('mbq-chat-button');
        if (button && button.getAttribute('data-mbq-chat-ready') === 'true') return;
        if (button) button.setAttribute('data-mbq-chat-ready', 'true');
        // Keep keyboard focus and an open contact panel visible while scrolling.
        var hideOnScroll = document.getElementById('mbq-chat-mojs');
        if (hideOnScroll) {
            var lastTop = 0;
            window.addEventListener('scroll', function () {
                var top = window.pageYOffset || document.documentElement.scrollTop;
                var contactPanel = document.getElementById('mbq-chat-panel');
                var engaged = hideOnScroll.contains(document.activeElement) ||
                    (contactPanel && contactPanel.style.display === 'block');
                hideOnScroll.classList.toggle('mbq-chat-hide', top > lastTop && !engaged);
                lastTop = top <= 0 ? 0 : top;
            }, { passive: true });
            hideOnScroll.addEventListener('focusin', function () {
                hideOnScroll.classList.remove('mbq-chat-hide');
            });
        }

        var overlay = document.getElementById('mbq-chat-overlay');
        var panel = document.getElementById('mbq-chat-panel');
        var originalIcon = button ? button.innerHTML : '';
        function setOpen(open) {
            if (overlay) overlay.style.display = open ? 'block' : 'none';
            if (panel) panel.style.display = open ? 'block' : 'none';
            if (button) {
                button.setAttribute('aria-expanded', String(open));
                button.setAttribute('aria-label', open ? 'Đóng liên hệ hỗ trợ' : 'Liên hệ hỗ trợ');
                button.innerHTML = open ? CLOSE_ICON : originalIcon;
            }
        }

        // Swap the trigger icon to a close icon while the panel is open.
        if (button && overlay) {
            button.setAttribute('aria-controls', 'mbq-chat-panel');
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-label', 'Liên hệ hỗ trợ');
            button.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                setOpen(overlay.style.display !== 'block');
            });
        }

        if (overlay) {
            overlay.addEventListener('click', function (event) {
                event.stopPropagation();
                setOpen(false);
            });
        }
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && overlay && overlay.style.display === 'block') {
                setOpen(false);
                if (button) button.focus();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
