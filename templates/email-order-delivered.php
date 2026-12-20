<?php if (!defined('ABSPATH')) exit; ?>
<?php $is_guest_delivery = strpos((string) $delivery_url, '#order_id=') !== false; ?>
<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #333;">
    <h2 style="color: #2ecc71;">Thanh toán thành công!</h2>
    <p>Xin chào <?php echo esc_html($name ?: 'Quý khách'); ?>,</p>
    <p>Cảm ơn bạn đã thanh toán. Đơn hàng <strong>#<?php echo esc_html($order_id); ?></strong> của bạn đã được giao.</p>

    <?php echo isset($order_summary_html) ? $order_summary_html : ''; ?>
    
    <div style="text-align: center; margin: 18px 0;">
        <a href="<?php echo esc_url($delivery_url); ?>" style="background: #3498db; color: #ffffff; padding: 12px 25px; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 16px; display: inline-block;">👉 <?php echo $is_guest_delivery ? 'XEM SẢN PHẨM ĐÃ MUA' : 'XEM SẢN PHẨM TRONG TÀI KHOẢN'; ?></a>
    </div>
    
    <div style="background: #f8f9fa; color: #2c3e50; padding: 10px; border-radius: 4px; font-size: 13px;">
        <?php if ($is_guest_delivery) : ?>
            Mở liên kết an toàn ở trên để xem sản phẩm đã mua. Liên kết có hiệu lực tối đa 24 giờ kể từ khi giao hàng và không cần đăng nhập.
        <?php else : ?>
            Đăng nhập tài khoản đã mua để xem lại sản phẩm và License Key trong mục Sản phẩm đã mua.
        <?php endif; ?>
    </div>

    <div style="margin-top: 14px; padding: 14px 16px; background: #fff5f5; border-radius: 8px; font-size: 14px; line-height: 1.55; color: #212529;">
        <p style="margin: 0 0 8px; font-weight: 700; color: #c92a2a;">Thông tin liên hệ chính thức</p>
        <p style="margin: 0 0 8px;">Bên mình chỉ có một website duy nhất là <a href="<?php echo esc_url(home_url('/')); ?>" style="color: #1864ab; font-weight: 700; text-decoration: underline;">MuaBanQuyen.Com</a>,</p>
        <p style="margin: 0 0 8px;">Bot telegram mua hàng tự động giao hàng 24/7: <a href="https://t.me/MuaBanQuyen_bot" style="color: #1864ab; font-weight: 700; text-decoration: underline;">https://t.me/MuaBanQuyen_bot</a></p>
        <p style="margin: 0;">
            Fanpage: <a href="https://www.facebook.com/muabanquyengiare" style="color: #1864ab; font-weight: 700; text-decoration: underline;">Mua Bản Quyền</a>,
            Zalo <a href="https://zalo.me/0834564901" style="color: #1864ab; font-weight: 700; text-decoration: underline;">0834564901</a>,
            Telegram <a href="http://t.me/BinLate207" style="color: #1864ab; font-weight: 700; text-decoration: underline;">@BinLate207</a>
        </p>
    </div>
    
    <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
    <p style="font-size: 12px; color: #777;">Trân trọng,<br>MuaBanQuyen Team</p>
</div>
