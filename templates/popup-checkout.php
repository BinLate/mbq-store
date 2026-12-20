<?php if (!defined('ABSPATH')) exit; ?>

<div id="mbq-checkout-modal" class="mbq-modal" role="dialog" aria-modal="true" aria-labelledby="mbq-modal-title">
    <div class="mbq-modal-content">
        <button type="button" class="mbq-close" aria-label="Đóng"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="18" y1="6" x2="6" y2="18"></line></svg></button>
        <div class="mbq-modal-header">
            <h2 id="mbq-modal-title">Đặt hàng nhanh</h2>
        </div>
        <div class="mbq-checkout-layout">
        <div class="mbq-modal-summary">
            <div class="mbq-product-summary">
                <div class="mbq-summary-item">
                    <span>Sản phẩm</span>
                    <strong id="mbq-modal-product-name"></strong>
                </div>
                <div class="mbq-summary-row">
                    <div class="mbq-summary-qty"><span class="mbq-quantity-label">Số lượng</span><div class="mbq-quantity-control" role="group" aria-label="Chọn số lượng"><button type="button" class="mbq-quantity-button mbq-quantity-minus" aria-label="Giảm số lượng" disabled>−</button><strong id="mbq-modal-quantity" class="mbq-quantity-value" aria-live="polite" aria-atomic="true">1</strong><button type="button" class="mbq-quantity-button mbq-quantity-plus" aria-label="Tăng số lượng">+</button></div></div>
                    <p class="mbq-summary-total" aria-live="polite" aria-atomic="true">Tổng tiền: <strong id="mbq-modal-total-price" class="mbq-price-highlight"></strong></p>
                </div>
            </div>
        </div>

        <div class="mbq-modal-body" id="mbq-step-1">
            <div id="mbq-auth-error" class="mbq-error" style="display:none;" role="alert"></div>
            <!-- Anti-bot: honeypot (phải để trống) + mốc thời gian mở form -->
            <input type="text" id="mbq_honeypot" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;">
            <input type="hidden" name="form_ts" id="mbq_form_ts" value="">

            <section class="mbq-promo-box" aria-label="Mã giảm giá">
                <label for="mbq-promo-code">Mã giảm giá</label>
                <div class="mbq-promo-fields">
                    <input type="text" id="mbq-promo-code" class="mbq-input" maxlength="32" autocomplete="off" placeholder="Nhập mã giảm giá">
                    <button type="button" id="mbq-promo-apply" class="mbq-btn-secondary">Áp dụng</button>
                    <button type="button" id="mbq-promo-remove" class="mbq-btn-secondary" hidden>Gỡ mã</button>
                </div>
                <?php if (is_user_logged_in()): ?>
                <input type="hidden" id="mbq-promo-email" value="<?php echo esc_attr(wp_get_current_user()->user_email); ?>">
                <?php else: ?>
                <input type="hidden" id="mbq-promo-email" value="">
                <p class="mbq-promo-email-label">Nhập email nhận hàng trong biểu mẫu bên dưới để kiểm tra mã.</p>
                <?php endif; ?>
                <p id="mbq-promo-status" class="mbq-promo-status" role="status" aria-live="polite"></p>
            </section>
            <div id="mbq-post-login-contact" style="display:none;"></div>

            <?php if (!is_user_logged_in()): ?>
                <div class="mbq-tabs">
                    <button type="button" class="mbq-tab-link active" data-tab="mbq-tab-guest" aria-controls="mbq-tab-guest" aria-pressed="true">Mua với tư cách khách</button>
                    <button type="button" class="mbq-tab-link" data-tab="mbq-tab-login" aria-controls="mbq-tab-login" aria-pressed="false">Đăng nhập</button>
                    <button type="button" class="mbq-tab-link" data-tab="mbq-tab-register" aria-controls="mbq-tab-register" aria-pressed="false">Tạo tài khoản</button>
                </div>

                <!-- Guest purchase: confirmation is typed separately and never copied from email. -->
                <form id="mbq-tab-guest" class="mbq-tab-content active" novalidate>
                    <div class="mbq-form-group">
                        <label for="mbq_checkout_email">Email nhận sản phẩm <span aria-hidden="true">*</span></label>
                        <input type="email" id="mbq_checkout_email" class="mbq-input" autocomplete="email" aria-describedby="mbq-guest-email-help" required>
                    </div>
                    <div class="mbq-form-group">
                        <label for="mbq_checkout_email_confirm">Nhập lại địa chỉ email <span aria-hidden="true">*</span></label>
                        <input type="email" id="mbq_checkout_email_confirm" class="mbq-input" autocomplete="off" required>
                    </div>
                    <p class="mbq-guest-help" id="mbq-guest-email-help">Vui lòng nhập chính xác địa chỉ email. Thông tin sản phẩm và tài khoản sau khi mua sẽ được gửi đến email này.</p>
                    <div class="mbq-form-group">
                        <label for="mbq_checkout_phone">Số điện thoại liên hệ (không bắt buộc)</label>
                        <input type="tel" id="mbq_checkout_phone" class="mbq-input" autocomplete="tel">
                    </div>
                    <div class="mbq-form-group">
                        <label for="mbq_checkout_telegram">Telegram (không bắt buộc)</label>
                        <input type="text" id="mbq_checkout_telegram" class="mbq-input" autocomplete="off" placeholder="@Username Telegram">
                    </div>
                    <label class="mbq-email-ack" for="mbq_checkout_email_ack">
                        <input type="checkbox" id="mbq_checkout_email_ack" value="1" required>
                        <span>Tôi xác nhận đã kiểm tra kỹ và nhập chính xác địa chỉ email. Tôi hiểu rằng sản phẩm và thông tin tài khoản sau khi mua sẽ được gửi đến email này.</span>
                    </label>
                    <div class="mbq-verification-field">
                        <div id="mbq-guest-turnstile" class="mbq-turnstile-widget" data-sitekey="<?php echo esc_attr(MBQ_Turnstile::site_key()); ?>" data-action="mbq_guest_checkout" aria-label="Xác minh bảo mật Cloudflare"></div>
                    </div>
                    <div class="mbq-form-actions">
                        <button type="submit" class="mbq-btn-primary mbq-submit-auth" data-action="guest-checkout">Tiếp tục thanh toán</button>
                    </div>
                </form>

                <!-- Đăng nhập -->
                <form id="mbq-tab-login" class="mbq-tab-content" style="display:none;">
                    <div id="mbq-login-error" class="mbq-error" style="display:none;" role="alert"></div>
                    <div class="mbq-form-group">
                        <label for="mbq_login_username">Tên đăng nhập hoặc Email</label>
                        <input type="text" id="mbq_login_username" class="mbq-input" autocomplete="username">
                    </div>
                    <div class="mbq-form-group">
                        <label for="mbq_login_password">Mật khẩu</label>
                        <div class="mbq-password-wrapper">
                            <input type="password" id="mbq_login_password" class="mbq-input" autocomplete="current-password">
                            <button type="button" class="mbq-toggle-password" data-target="mbq_login_password" aria-label="Hiện mật khẩu" aria-pressed="false">
                                <svg class="mbq-icon-eye" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg class="mbq-icon-eye-off" style="display:none;" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                            </button>
                        </div>
                    </div>
                    <div id="mbq-login-turnstile" class="mbq-turnstile-widget" data-sitekey="<?php echo esc_attr(MBQ_Turnstile::site_key()); ?>" data-action="mbq_login" aria-label="Xác minh bảo mật Cloudflare"></div>
                    <div class="mbq-form-actions">
                        <button type="submit" class="mbq-btn-primary mbq-submit-auth" data-action="login">Đăng nhập & Tiếp tục</button>
                        <a href="<?php echo esc_url(wp_lostpassword_url()); ?>" class="mbq-lost-password">Quên mật khẩu?</a>
                    </div>
                </form>

                <!-- Tạo tài khoản -->
                <form id="mbq-tab-register" class="mbq-tab-content" style="display:none;">
                    <div class="mbq-form-group">
                        <label for="mbq_reg_username">Tên đăng nhập *</label>
                        <input type="text" id="mbq_reg_username" class="mbq-input" autocomplete="username" required>
                    </div>
                    <div class="mbq-form-group">
                        <label for="mbq_reg_email">Email *</label>
                        <input type="email" id="mbq_reg_email" class="mbq-input" autocomplete="email" required>
                    </div>
                    <div class="mbq-form-group">
                        <label for="mbq_reg_password">Mật khẩu *</label>
                        <div class="mbq-password-wrapper">
                            <input type="password" id="mbq_reg_password" class="mbq-input" autocomplete="new-password" required>
                            <button type="button" class="mbq-toggle-password" data-target="mbq_reg_password" aria-label="Hiện mật khẩu" aria-pressed="false">
                                <svg class="mbq-icon-eye" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg class="mbq-icon-eye-off" style="display:none;" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                            </button>
                        </div>
                    </div>
                    <div class="mbq-form-group">
                        <label for="mbq_reg_password_confirm">Xác nhận mật khẩu *</label>
                        <div class="mbq-password-wrapper">
                            <input type="password" id="mbq_reg_password_confirm" class="mbq-input" autocomplete="new-password" required>
                            <button type="button" class="mbq-toggle-password" data-target="mbq_reg_password_confirm" aria-label="Hiện mật khẩu" aria-pressed="false">
                                <svg class="mbq-icon-eye" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg class="mbq-icon-eye-off" style="display:none;" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                            </button>
                        </div>
                    </div>
                    <p class="mbq-contact-heading">Thông tin liên lạc:</p>
                    <div class="mbq-form-group">
                        <label for="mbq_reg_zalo_phone">Số điện thoại Zalo *</label>
                        <input type="text" id="mbq_reg_zalo_phone" class="mbq-input" placeholder="SĐT Zalo để nhận hàng/liên hệ" required>
                    </div>
                    <div class="mbq-form-group">
                        <label for="mbq_reg_telegram_username">Telegram Username (không bắt buộc)</label>
                        <input type="text" id="mbq_reg_telegram_username" class="mbq-input" placeholder="@username">
                    </div>
                    <div id="mbq-register-turnstile" class="mbq-turnstile-widget" data-sitekey="<?php echo esc_attr(MBQ_Turnstile::site_key()); ?>" data-action="mbq_register" aria-label="Xác minh bảo mật Cloudflare"></div>
                    <div class="mbq-form-actions">
                        <button type="submit" class="mbq-btn-primary mbq-submit-auth" data-action="register">Tạo tài khoản & Tiếp tục</button>
                    </div>
                </form>
            <?php else: ?>
                <?php 
                $current_user = wp_get_current_user(); 
                $saved_zalo = get_user_meta($current_user->ID, 'billing_phone', true);
                if (empty($saved_zalo)) {
                    $saved_zalo = get_user_meta($current_user->ID, 'mbq_zalo_phone', true);
                }
                $saved_telegram = get_user_meta($current_user->ID, 'mbq_telegram_username', true);
                ?>
                <div class="mbq-logged-in-info">
                    <p>Bạn đang đăng nhập với tài khoản: <strong><?php echo esc_html($current_user->display_name); ?></strong></p>
                    <p>Email nhận hàng: <strong><?php echo esc_html($current_user->user_email); ?></strong></p>
                    <p class="mbq-contact-heading">Thông tin liên lạc:</p>
                    <div class="mbq-form-group">
                        <label for="mbq_logged_zalo_phone">Số điện thoại Zalo *</label>
                        <input type="text" id="mbq_logged_zalo_phone" class="mbq-input" value="<?php echo esc_attr($saved_zalo); ?>" placeholder="SĐT Zalo để nhận hàng/liên hệ" required>
                    </div>
                    <div class="mbq-form-group">
                        <label for="mbq_logged_telegram_username">Telegram Username (không bắt buộc)</label>
                        <input type="text" id="mbq_logged_telegram_username" class="mbq-input" value="<?php echo esc_attr($saved_telegram); ?>" placeholder="@Username Telegram">
                    </div>
                    <input type="hidden" id="mbq_guest_email" value="<?php echo esc_attr($current_user->user_email); ?>">
                    <input type="hidden" id="mbq_guest_name" value="<?php echo esc_attr($current_user->display_name); ?>">
                    <div class="mbq-form-actions">
                        <button type="button" class="mbq-btn-primary mbq-submit-auth" data-action="guest">Tiếp tục thanh toán</button>
                    </div>
                </div>
            <?php endif; ?>

            <div id="mbq-turnstile-container" style="display:none; margin: 15px 0; justify-content: center;"></div>
        </div>

        <!-- Step 2: QR Payment -->
        <div class="mbq-modal-body" id="mbq-step-2" style="display:none;">
            <h3>Quét mã QR để thanh toán</h3>
            <div class="mbq-qr-container">
                <img id="mbq_qr_img" src="" alt="Mã QR Thanh Toán">
            </div>
            <div class="mbq-countdown">Đơn hàng hết hạn sau: <span id="mbq_timer">--:--</span></div>
            <div id="mbq_polling_status" class="mbq-polling-active" role="status" aria-live="polite">&nbsp;&nbsp;Đang chờ quét mã thanh toán...</div>
            <div class="mbq-payment-info">
                <p>Ngân hàng: <strong id="mbq_bank_name"></strong></p>
                <p>Số TK: <strong id="mbq_account_no"></strong></p>
                <p>Chủ TK: <strong id="mbq_account_name"></strong></p>
                <p>Số tiền: <strong id="mbq_amount"></strong>đ</p>
                <p id="mbq_promo_discount_row" hidden>Mã giảm giá: <strong id="mbq_promo_discount"></strong>đ</p>
                <p>Nội dung CK: <strong id="mbq_memo"></strong></p>
            </div>
            <div class="mbq-cancel-order-container">
                <button type="button" id="mbq-cancel-order-btn" class="mbq-btn-danger">Hủy đơn hàng</button>
            </div>
        </div>

        </div><!-- .mbq-checkout-layout: one scroll region for every step -->

        <!-- Confirmation dialog for closing step 2 -->
        <div id="mbq-close-confirm" class="mbq-confirm-overlay" style="display:none;">
            <div class="mbq-confirm-box">
                <p>Nếu tắt sẽ bị hủy đơn hàng, bạn có chắc chắn muốn đóng không?</p>
                <div class="mbq-confirm-buttons">
                    <button type="button" id="mbq-confirm-close-ok" class="mbq-btn-danger-confirm">OK đóng</button>
                    <button type="button" id="mbq-confirm-close-keep" class="mbq-btn-secondary-confirm">Tiếp tục đặt hàng</button>
                </div>
            </div>
        </div>

    </div>
</div>
