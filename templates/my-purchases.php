<?php if (!defined('ABSPATH')) exit; ?>

<div class="mbq-purchases-container">
    <style>
        /* CSS Reset & Desktop Layout */
        .mbq-purchases-container { overflow-x: auto; }
        .mbq-purchases-table { width: auto; max-width: 100%; table-layout: auto; border-collapse: collapse; margin-top: 16px; min-width: 600px; }
        .mbq-purchases-table thead th {
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            color: #64748b;
            padding: 12px 32px 12px 0;
            border-bottom: 2px solid #e2e8f0;
            text-align: left;
        }
        .mbq-purchases-table tbody td {
            padding: 16px 32px 16px 0;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
            text-align: left;
        }
        .mbq-purchases-table th:last-child, .mbq-purchases-table td:last-child { padding-right: 0; }
        .mbq-purchases-table tbody tr { height: 56px; transition: background 0.2s; }
        .mbq-purchases-table tbody tr:hover { background: #f8fafc; }
        
        /* Column Widths & Alignments */
        .mbq-purchases-table th:nth-child(1), .mbq-purchases-table td:nth-child(1) { white-space: nowrap; }
        .mbq-purchases-table th:nth-child(2), .mbq-purchases-table td:nth-child(2) { min-width: 200px; }
        .mbq-purchases-table th:nth-child(3), .mbq-purchases-table td:nth-child(3) { white-space: nowrap; }
        .mbq-purchases-table th:nth-child(4), .mbq-purchases-table td:nth-child(4) { white-space: nowrap; color: #64748b; font-size: 14px; }
        .mbq-purchases-table th:nth-child(5), .mbq-purchases-table td:nth-child(5) { white-space: nowrap; }

        /* Status Badge */
        .status-badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 13px; font-weight: 500; }
        .status-delivered { background: #ecfdf5; color: #16a34a; }
        .status-pending { background: #fefce8; color: #ca8a04; }

        /* Typography & Links */
        .mbq-order-link { font-weight: 600; color: #3b82f6; text-decoration: none; }
        .mbq-order-link:hover { text-decoration: underline; }
        .mbq-product-link { font-weight: 600; color: #0f172a; text-decoration: none; }
        .mbq-product-link:hover { color: #3b82f6; }

        .mbq-purchases-hint {
            display: block;
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
            margin: 12px 0 0 0;
            padding: 14px 18px;
            border: 1px solid #ffeeba;
            border-radius: 4px;
            background-color: #fff3cd;
            color: #856404;
            font-size: 18px;
            font-weight: 500;
            line-height: 1.45;
        }
        .mbq-purchases-hint strong {
            font-weight: 700;
            color: #664d03;
        }

        /* Mobile Responsive: Card Layout */
        @media (max-width: 768px) {
            .mbq-purchases-table thead { display: none; }
            .mbq-purchases-container { overflow-x: visible; }
            .mbq-purchases-table, .mbq-purchases-table tbody { display: block; width: 100%; min-width: 0; }
            .mbq-purchases-table tr {
                display: flex; flex-direction: column;
                background: #fff; border: 1px solid #e2e8f0;
                border-radius: 12px; padding: 16px; margin-bottom: 16px;
                box-shadow: 0 1px 3px rgba(0,0,0,.08);
                height: auto;
            }
            .mbq-purchases-table tr:hover { background: #fff; } /* Vô hiệu hóa hover bg trên mobile */
            .mbq-purchases-table td {
                display: flex; justify-content: space-between; align-items: center;
                padding: 6px 0; border: none; width: 100%; min-width: 0; text-align: right !important;
                gap: 12px; overflow-wrap: anywhere;
            }
            .mbq-purchases-table td::before {
                content: attr(data-title); font-weight: 500; color: #64748b; font-size: 13px;
            }
            /* Định dạng lại thứ tự và style trên Mobile theo Card */
            .mbq-purchases-table td[data-title="Sản phẩm"] { order: 1; padding-bottom: 12px; margin-bottom: 8px; border-bottom: 1px solid #f1f5f9; justify-content: flex-start; }
            .mbq-purchases-table td[data-title="Sản phẩm"]::before { display: none; }
            .mbq-purchases-table td[data-title="Mã đơn"] { order: 2; }
            .mbq-purchases-table td[data-title="Số tiền"] { order: 3; }
            .mbq-purchases-table td[data-title="Ngày mua"] { order: 4; }
            .mbq-purchases-table td[data-title="Trạng thái"] { order: 5; margin-top: 8px; }
            
            .mbq-product-link { font-size: 16px; overflow-wrap: anywhere; }
            .mbq-order-link { overflow-wrap: anywhere; }
        }
    </style>

    <h2>Sản phẩm đã mua</h2>

    <?php 
    // Account tracks paid orders while fulfilment is pending, but delivery
    // details remain linked only after the backend reports DELIVERED.
    if (!empty($orders)) {
        $orders = array_filter($orders, function($order) {
            return isset($order['status']) && in_array($order['status'], ['PAID', 'DELIVERED'], true);
        });
    }
    ?>

    <?php if (!empty($orders_error)): ?>
        <div class="woocommerce-error" role="alert">
            <?php echo esc_html($orders_error); ?>
            <a href="<?php echo esc_url(wc_get_endpoint_url('san-pham-da-mua')); ?>" class="button">Thử lại</a>
        </div>
    <?php elseif (empty($orders)): ?>
        <div class="woocommerce-info">Bạn chưa có đơn hàng đã thanh toán.</div>
    <?php else: ?>
        <div class="mbq-purchases-hint" role="status">Đơn đã giao có thể mở bằng <strong>MÃ ĐƠN</strong>; đơn đang giao sẽ tự cập nhật khi hoàn tất.</div>
        <table class="mbq-purchases-table">
            <thead>
                <tr>
                    <th>Mã đơn</th>
                    <th>Sản phẩm</th>
                    <th>Số tiền</th>
                    <th>Ngày mua</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td data-title="Mã đơn">
                            <?php if ($order['status'] === 'DELIVERED'): ?>
                                <a href="<?php echo esc_url(add_query_arg('view', $order['order_id'], wc_get_endpoint_url('san-pham-da-mua'))); ?>" class="mbq-order-link">
                                    <?php echo esc_html($order['order_id']); ?>
                                </a>
                            <?php else: ?>
                                <?php echo esc_html($order['order_id']); ?>
                            <?php endif; ?>
                        </td>
                        <td data-title="Sản phẩm">
                            <?php 
                            $bot_username = get_option('mbq_bot_username', 'MuaBanQuyen_bot');
                            $product_link = "https://t.me/" . esc_attr($bot_username) . "?start=product_" . intval($order['product_id']) . "_vi";
                            ?>
                            <a href="<?php echo esc_url($product_link); ?>" target="_blank" rel="noopener noreferrer" class="mbq-product-link">
                                <?php echo esc_html($order['product_name']); ?>
                            </a>
                            <?php if ($order['quantity'] > 1): ?>
                                <strong style="color: #64748b; font-size: 13px; margin-left: 6px;">x<?php echo intval($order['quantity']); ?></strong>
                            <?php endif; ?>
                        </td>
                        <td data-title="Số tiền">
                            <strong><?php echo number_format($order['amount'], 0, ',', '.'); ?>đ</strong>
                        </td>
                        <td data-title="Ngày mua">
                            <?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?>
                        </td>
                        <td data-title="Trạng thái">
                            <?php
                            if ($order['status'] === 'DELIVERED') {
                                echo '<span class="status-badge status-delivered">✓ Đã giao</span>';
                            } elseif ($order['status'] === 'PAID') {
                                echo '<span class="status-badge status-pending">⏳ Đang giao hàng</span>';
                            } else {
                                echo esc_html($order['status']);
                            }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
