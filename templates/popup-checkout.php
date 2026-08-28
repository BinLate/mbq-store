<?php if (!defined('ABSPATH')) exit; ?>

<div id="mbq-checkout-modal" class="mbq-modal">
    <div class="mbq-modal-content">
        <span class="mbq-close">&times;</span>
        <div class="mbq-modal-header">
            <h2>ĐẶT HÀNG NHANH</h2>
            <div class="mbq-product-summary">
                <div class="mbq-summary-item" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                    <span style="white-space: nowrap;">Sản phẩm:</span>
                    <strong id="mbq-modal-product-name" style="margin-top: 0; text-align: right; display: inline-block;"></strong>
                </div>
                <div class="mbq-summary-row">
                    <p class="mbq-summary-qty">Số lượng: <strong id="mbq-modal-quantity">1</strong></p>
                    <p class="mbq-summary-total">Tổng tiền: <strong id="mbq-modal-total-price" class="mbq-price-highlight"></strong></p>
                </div>
            </div>
        </div>

        <div class="mbq-modal-body" id="mbq-step-1">
            <div id="mbq-auth-error" class="mbq-error" style="display:none;" role="alert"></div>
            <div id="mbq-post-login-contact" style="display:none;"></div>

            <!-- Anti-bot: honeypot (phải để trống) + mốc thời gian mở form -->
            <input type="text" id="mbq_honeypot" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;">
            <input type="hidden" name="form_ts" id="mbq_form_ts" value="">

            <?php if (!is_user_logged_in()): ?>
                <div class="mbq-tabs">
                    <button class="mbq-tab-link active" data-tab="mbq-tab-login">Đăng nhập</button>
                    <button class="mbq-tab-link" data-tab="mbq-tab-register">Tạo tài khoản</button>
                </div>

                <!-- Đăng nhập -->
                <form id="mbq-tab-login" class="mbq-tab-content active">
                    <div id="mbq-login-error" class="mbq-error" style="display:none;" role="alert"></div>
                    <div class="mbq-form-group">
                        <label>Tên đăng nhập hoặc Email</label>
                        <input type="text" id="mbq_login_username" class="mbq-input">
                    </div>
                    <div class="mbq-form-group">
                        <label>Mật khẩu</label>
                        <div class="mbq-password-wrapper">
                            <input type="password" id="mbq_login_password" class="mbq-input">
                            <span class="mbq-toggle-password" data-target="mbq_login_password">
                                <svg class="mbq-icon-eye" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg class="mbq-icon-eye-off" style="display:none;" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                            </span>
                        </div>
                    </div>
                    <div class="mbq-form-actions">
                        <button type="submit" class="mbq-btn-primary mbq-submit-auth" data-action="login">Đăng nhập & Tiếp tục</button>
                        <a href="<?php echo esc_url(wp_lostpassword_url()); ?>" class="mbq-lost-password">Quên mật khẩu?</a>
                    </div>
                </form>

                <!-- Tạo tài khoản -->
                <form id="mbq-tab-register" class="mbq-tab-content" style="display:none;">
                    <div class="mbq-form-group">
                        <label>Tên đăng nhập *</label>
                        <input type="text" id="mbq_reg_username" class="mbq-input" required>
                    </div>
                    <div class="mbq-form-group">
                        <label>Email *</label>
                        <input type="email" id="mbq_reg_email" class="mbq-input" required>
                    </div>
                    <div class="mbq-form-group">
                        <label>Mật khẩu *</label>
                        <div class="mbq-password-wrapper">
                            <input type="password" id="mbq_reg_password" class="mbq-input" required>
                            <span class="mbq-toggle-password" data-target="mbq_reg_password">
                                <svg class="mbq-icon-eye" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg class="mbq-icon-eye-off" style="display:none;" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                            </span>
                        </div>
                    </div>
                    <div class="mbq-form-group">
                        <label>Xác nhận mật khẩu *</label>
                        <div class="mbq-password-wrapper">
                            <input type="password" id="mbq_reg_password_confirm" class="mbq-input" required>
                            <span class="mbq-toggle-password" data-target="mbq_reg_password_confirm">
                                <svg class="mbq-icon-eye" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg class="mbq-icon-eye-off" style="display:none;" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                            </span>
                        </div>
                    </div>
                    <p class="mbq-contact-heading">Thông tin liên lạc:</p>
                    <div class="mbq-form-group">
                        <label>Số điện thoại Zalo *</label>
                        <input type="text" id="mbq_reg_zalo_phone" class="mbq-input" placeholder="SĐT Zalo để nhận hàng/liên hệ" required>
                    </div>
                    <div class="mbq-form-group">
                        <label>Telegram Username (Tùy chọn)</label>
                        <input type="text" id="mbq_reg_telegram_username" class="mbq-input" placeholder="@username">
                    </div>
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
                        <label>Số điện thoại Zalo *</label>
                        <input type="text" id="mbq_logged_zalo_phone" class="mbq-input" value="<?php echo esc_attr($saved_zalo); ?>" placeholder="SĐT Zalo để nhận hàng/liên hệ" required>
                    </div>
                    <div class="mbq-form-group">
                        <label>Telegram Username (Tùy chọn)</label>
                        <input type="text" id="mbq_logged_telegram_username" class="mbq-input" value="<?php echo esc_attr($saved_telegram); ?>" placeholder="@username">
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
            <div id="mbq_polling_status" class="mbq-polling-active">&nbsp;&nbsp;Đang chờ quét mã thanh toán...</div>
            <div class="mbq-payment-info">
                <p>Ngân hàng: <strong id="mbq_bank_name"></strong></p>
                <p>Số TK: <strong id="mbq_account_no"></strong></p>
                <p>Chủ TK: <strong id="mbq_account_name"></strong></p>
                <p>Số tiền: <strong id="mbq_amount"></strong>đ</p>
                <p>Nội dung CK: <strong id="mbq_memo"></strong></p>
            </div>
            <div class="mbq-cancel-order-container">
                <button type="button" id="mbq-cancel-order-btn" class="mbq-btn-danger">Hủy đơn hàng</button>
            </div>
        </div>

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
