/**
 * Cloudflare Turnstile Helper for mbq-store
 * Handles explicit loading, rendering, resetting, and cleaning up Turnstile widgets.
 */
window.mbqTurnstile = (function($) {
    var widgetId = null;
    var currentToken = '';

    return {
        /**
         * Render Turnstile widget in a container.
         * 
         * @param {string} containerId CSS selector of the container element.
         * @param {string} siteKey Cloudflare Turnstile Site Key.
         * @param {function} callback Success callback with token.
         * @param {function} errorCallback Error callback with error message.
         */
        render: function(containerId, siteKey, callback, errorCallback) {
            var $container = $(containerId);
            $container.show().empty();
            currentToken = '';

            if (typeof turnstile === 'undefined') {
                if (typeof errorCallback === 'function') {
                    errorCallback('Không thể kết nối đến máy chủ xác thực (Turnstile SDK). Vui lòng thử lại.');
                }
                return;
            }

            try {
                widgetId = turnstile.render(containerId, {
                    sitekey: siteKey,
                    callback: function(token) {
                        currentToken = token;
                        if (typeof callback === 'function') {
                            callback(token);
                        }
                    },
                    'error-callback': function() {
                        currentToken = '';
                        if (typeof errorCallback === 'function') {
                            errorCallback('Lỗi xác minh Captcha. Vui lòng thử lại.');
                        }
                    }
                });
            } catch (e) {
                console.error('Turnstile render error:', e);
                if (typeof errorCallback === 'function') {
                    errorCallback('Lỗi hiển thị Captcha. Vui lòng tải lại trang.');
                }
            }
        },

        /**
         * Reset the Turnstile widget.
         */
        reset: function() {
            if (widgetId !== null && typeof turnstile !== 'undefined') {
                try {
                    turnstile.reset(widgetId);
                } catch(e) {
                    console.error('Turnstile reset error:', e);
                }
            }
            currentToken = '';
        },

        /**
         * Get the current validated token.
         * 
         * @returns {string} The token.
         */
        getToken: function() {
            return currentToken;
        },

        /**
         * Remove Turnstile widget and hide container.
         * 
         * @param {string} containerId CSS selector of the container element.
         */
        remove: function(containerId) {
            if (widgetId !== null && typeof turnstile !== 'undefined') {
                try {
                    turnstile.remove(widgetId);
                } catch(e) {
                    console.error('Turnstile remove error:', e);
                }
            }
            widgetId = null;
            currentToken = '';
            $(containerId).hide().empty();
        }
    };
})(jQuery);
