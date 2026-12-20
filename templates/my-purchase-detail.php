<?php if (!defined('ABSPATH')) exit; ?>

<div class="mbq-premium-delivery-container">
    <div class="mbq-breadcrumb">
        <a href="<?php echo esc_url(wc_get_endpoint_url('san-pham-da-mua')); ?>" class="mbq-back-btn">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
            Quay lại danh sách
        </a>
    </div>

    <div class="mbq-bento-grid">
        <!-- Header Card -->
        <div class="mbq-bento-card mbq-card-header mbq-glass-effect">
            <div class="mbq-header-content">
                <div class="mbq-product-badge">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                    Sản phẩm số
                </div>
                <h1 class="mbq-product-title">
                    <?php 
                    $bot_username = get_option('mbq_bot_username', 'MuaBanQuyen_bot');
                    $product_link = "https://t.me/" . esc_attr($bot_username) . "?start=product_" . intval($delivery['product_id']) . "_vi";
                    ?>
                    <a href="<?php echo esc_url($product_link); ?>" target="_blank" style="text-decoration: none; color: #3b82f6;">
                        <?php echo esc_html($delivery['product_name']); ?>
                    </a>
                    <?php if ($delivery['quantity'] > 1) echo '<span class="mbq-qty-badge">x' . intval($delivery['quantity']) . '</span>'; ?>
                </h1>
                <div class="mbq-status-badge mbq-status-success">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    Đã giao hàng
                </div>
            </div>
            
            <div class="mbq-order-meta">
                <div class="mbq-meta-item">
                    <span class="mbq-meta-label">Mã đơn hàng</span>
                    <span class="mbq-meta-value"><?php echo esc_html($delivery['order_id']); ?></span>
                </div>
                <div class="mbq-meta-item">
                    <span class="mbq-meta-label">Thanh toán</span>
                    <span class="mbq-meta-value"><?php echo number_format($delivery['amount'], 0, ',', '.'); ?>đ</span>
                </div>
                <div class="mbq-meta-item">
                    <span class="mbq-meta-label">Thời gian</span>
                    <span class="mbq-meta-value"><?php echo date('d/m/Y H:i', strtotime($delivery['delivered_at'])); ?></span>
                </div>
            </div>
        </div>

        <!-- License Keys Section -->
        <div class="mbq-bento-card mbq-card-keys">
            <div class="mbq-card-title-wrap">
                <h2>Thông tin Tài khoản / License Key</h2>
                <?php
                $mbq_keys = (isset($delivery['keys']) && is_array($delivery['keys'])) ? $delivery['keys'] : [];
                $mbq_keys = array_values(array_filter($mbq_keys, function ($k) {
                    return trim((string) $k) !== '';
                }));
                ?>
                <?php if (!empty($mbq_keys)): ?>
                <div class="mbq-bulk-actions">
                    <button type="button" id="mbq_copy_all_btn" class="mbq-btn-action">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                        Copy tất cả
                    </button>
                    <button type="button" id="mbq_download_txt_btn" class="mbq-btn-action mbq-btn-download">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        Lưu TXT
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <div class="mbq-keys-grid" id="mbq_keys_wrapper">
                <?php if (empty($mbq_keys)): ?>
                    <div class="mbq-keys-empty" role="status">
                        <p><strong>Chưa có thông tin giao hàng để hiển thị.</strong></p>
                        <p>Đơn đã được đánh dấu giao nhưng hệ thống không tìm thấy key/tài khoản. Vui lòng liên hệ hỗ trợ và cung cấp mã đơn <code><?php echo esc_html($delivery['order_id']); ?></code>.</p>
                    </div>
                <?php else: ?>
                <?php foreach ($mbq_keys as $index => $key): ?>
                    <div class="mbq-key-item-card">
                        <div class="mbq-key-item-header">
                            <div class="mbq-key-idx">Sản phẩm #<?php echo $index + 1; ?></div>
                            <div class="mbq-key-tools">
                                <button type="button" class="mbq-icon-btn mbq-toggle-btn" title="Ẩn bảo mật">
                                    <svg class="mbq-icon-eye" style="display:none; width:18px; height:18px; stroke:currentColor; fill:none;" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    <svg class="mbq-icon-eye-off" style="display:block; width:18px; height:18px; stroke:currentColor; fill:none;" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                                </button>
                                <button type="button" class="mbq-icon-btn mbq-copy-btn" title="Copy dữ liệu">
                                    <svg style="display:block; width:18px; height:18px; stroke:currentColor; fill:none;" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                                </button>
                            </div>
                        </div>
                        <div class="mbq-key-item-body mbq-revealed">
                            <textarea class="mbq-key-data" readonly spellcheck="false"><?php echo esc_textarea($key); ?></textarea>
                            <div class="mbq-key-overlay">
                                <div class="mbq-dots">
                                    <span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span>
                                </div>
                                <div class="mbq-overlay-text">Đã ẩn bảo mật</div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Security Warning -->
        <div class="mbq-bento-card mbq-card-warning">
            <div class="mbq-warning-icon">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
            </div>
            <div class="mbq-warning-text">
                <h4>Lưu ý bảo mật</h4>
                <p>Vui lòng sao chép và lưu trữ thông tin này ở nơi an toàn. Không chia sẻ tài khoản cho người khác để tránh bị vô hiệu hóa dịch vụ.</p>
            </div>
        </div>
    </div>
</div>

<div id="mbq_toast" class="mbq-toast-modern">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
    <span>Đã copy thành công</span>
</div>
