<?php if (!defined('ABSPATH')) exit; ?>
<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #333;">
    <h2 style="color: #2c3e50;">Chào mừng bạn đến với MuaBanQuyen!</h2>
    <p>Xin chào <?php echo esc_html($user->display_name); ?>,</p>
    <p>Tài khoản của bạn đã được tạo thành công với thông tin như sau:</p>
    <ul>
        <li><strong>Tên đăng nhập:</strong> <?php echo esc_html($user->user_login); ?></li>
        <li><strong>Email:</strong> <?php echo esc_html($user->user_email); ?></li>
        <li><strong>Mật khẩu:</strong> (mật khẩu bạn đã chọn khi đăng ký)</li>
    </ul>
    <p>Bạn có thể đăng nhập ngay để quản lý đơn hàng của mình tại: <br>
       <a href="<?php echo esc_url(site_url('/my-account/')); ?>"><?php echo esc_html(site_url('/my-account/')); ?></a>
    </p>
    <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
    <p style="font-size: 12px; color: #777;">Trân trọng,<br>MuaBanQuyen Team</p>
</div>
