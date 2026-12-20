<?php if (!defined('ABSPATH')) exit; ?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <title>Nhận sản phẩm — MuaBanQuyen</title>
    <script src="<?php echo esc_url(MBQ_STORE_URL . 'assets/js/mbq-guest-delivery.js?ver=' . mbq_store_asset_version('assets/js/mbq-guest-delivery.js')); ?>"></script>
    <link rel="stylesheet" href="<?php echo esc_url(MBQ_STORE_URL . 'assets/css/mbq-guest-delivery.css?ver=' . mbq_store_asset_version('assets/css/mbq-guest-delivery.css')); ?>">
</head>
<body>
<main class="receipt" id="mbq-guest-receipt" data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>">
    <header><a class="brand" href="<?php echo esc_url(home_url('/')); ?>">MuaBanQuyen<span>.com</span></a></header>
    <h1>Nhận sản phẩm đã mua</h1>
    <p class="intro">Xem thông tin tài khoản hoặc mã bản quyền của đơn hàng. Không cần đăng nhập.</p>
    <p id="receipt-status" role="status" aria-live="polite">Đang kiểm tra link nhận hàng…</p>
    <section id="receipt-result" hidden aria-label="Thông tin sản phẩm">
        <div class="order-meta"><span id="receipt-order"></span><span>Đã giao hàng</span></div>
        <h2 id="receipt-product"></h2>
        <div id="receipt-keys"></div>
        <p class="private-note">Thông tin này chỉ dành cho người mua. Hãy lưu lại sản phẩm và giữ riêng email chứa link nhận hàng; link có hiệu lực 24 giờ từ khi được cấp.</p>
    </section>
    <button id="receipt-retry" type="button" hidden>Thử lại</button>
    <noscript><p>Bật JavaScript để mở sản phẩm bằng link bảo mật. Nếu cần hỗ trợ, vui lòng liên hệ cửa hàng.</p></noscript>
    <footer><a href="<?php echo esc_url(home_url('/')); ?>">Về cửa hàng</a><a href="https://t.me/BinLate207" rel="noreferrer noopener" target="_blank">Liên hệ hỗ trợ</a></footer>
</main>
</body>
</html>
