<?php if (!defined('ABSPATH')) exit; ?>
<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #333;">
    <h2 style="color: #2ecc71;">Thanh toán thành công!</h2>
    <p>Xin chào <?php echo esc_html($name ?: 'Quý khách'); ?>,</p>
    <p>Cảm ơn bạn đã thanh toán. Đơn hàng <strong>#<?php echo esc_html($order_id); ?></strong> của bạn đã được giao.</p>
    
    <div style="text-align: center; margin: 18px 0;">
        <a href="<?php echo esc_url($delivery_url); ?>" style="background: #3498db; color: #ffffff; padding: 12px 25px; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 16px; display: inline-block;">👉 XEM SẢN PHẨM TRONG TÀI KHOẢN</a>
    </div>
    
    <div style="background: #f8f9fa; color: #2c3e50; padding: 10px; border-radius: 4px; font-size: 13px;">
        💡 <strong>Lưu ý:</strong> Bạn có thể xem lại thông tin sản phẩm và License Key bất cứ lúc nào tại trang <strong>Tài Khoản → Sản phẩm đã mua</strong>.
    </div>

    <div style="margin-top: 14px; padding: 14px 16px; background: #fff5f5; border-left: 4px solid #e03131; border-radius: 0 8px 8px 0; font-size: 14px; line-height: 1.55; color: #212529;">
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
