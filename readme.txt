=== MuaBanQuyen Store ===
Contributors: binlate
Tags: woocommerce, vietqr, telegram, checkout, vnpay
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 3.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tích hợp thanh toán VietQR Telegram Bot vào WooCommerce: popup đặt hàng nhanh, trang nhận key trong Tài khoản, email tự động, rate-limit & anti-bot, cấu hình tập trung.

== Description ==

Plugin **MuaBanQuyen Store** kết nối WooCommerce với backend Telegram Bot để bán hàng kỹ thuật số (license key) qua thanh toán VietQR. Gồm:

* **Buy Modal Checkout:** nút **Mua ngay** mở popup đặt hàng nhanh (bỏ qua giỏ hàng), hỗ trợ biến thể/số lượng, countdown giữ chỗ và hủy đơn.
* **My Account "Sản phẩm đã mua":** endpoint `san-pham-da-mua`, danh sách + chi tiết keys hiển thị dạng **Bento Grid**, copy/download.
* **Giao hàng bảo mật:** key chỉ trả khi email khớp (`delivery-secure`); email giao hàng chống trùng 24h.
* **Cloudflare Turnstile:** chống spam luồng tạo đơn.
* **Anti-Hoarding Cooldown:** rate-limit theo IP cho login/register/create_order; honeypot + time-trap chống bot.
* **Resend Delivery:** gửi lại link nhận hàng (3 lần/giờ/email).
* **Cấu hình tập trung:** menu **MBQ Store** với các tab Kết nối, Buybox, Email, Popup.

== Installation ==

1. Copy thư mục `mbq-store` vào thư mục `/wp-content/plugins/`.
2. Kích hoạt plugin qua menu **Plugins**.
3. Vào **MBQ Store → Kết nối**: nhập API URL, API Key, Bot Username (tuỳ chọn thêm Turnstile Site Key).
4. Kiểm tra trang `/nhan-hang` được tạo tự động.
5. (Endpoint My Account lần đầu 404 → v3.1 tự flush rewrite; nếu chưa, vào Settings → Permalinks → Save.)

== Frequently Asked Questions ==

= Tôi cần backend nào? =
Plugin cần backend FastAPI công bố các endpoint `/store/v1/catalog`, `/orders`, `/orders/{id}`, `/orders/{id}/cancel`, `/customer/orders`, `/orders/{id}/delivery-secure`.

= Cần WooCommerce không? =
Có. Nút mua, buybox và My Account hoạt động khi WooCommerce được kích hoạt (plugin tự kiểm tra bằng `class_exists('WooCommerce')`).

= Trang đó cần cache? =
WP Rocket/LiteSpeed nên **không cache** `/nhan-hang`, `/nhan-hang/(.*)`, `/my-account/(.*)` và loại trừ Delay JS cho `assets/js/(.*)` + `challenges.cloudflare.com/turnstile`.

== Changelog ==

= 3.1.1 =
* Sửa lỗi nút ĐẶT HÀNG trên thanh dính (sticky bar) của theme Win10 CRO thêm vào giỏ WooCommerce thay vì mở popup đặt hàng cho sản phẩm bot. Plugin bắt sự kiện click ở pha capture (chạy trước handler của theme) và đặt thuộc tính disabled lên nút submit gốc khi sản phẩm đang là sản phẩm bot — KHÔNG còn phụ thuộc vào việc CSS ẩn nút. Sản phẩm không phải bot giữ nguyên luồng thêm vào giỏ.

= 3.1.0 =
* Resend Delivery hoàn thiện: tra đơn DELIVERED mới nhất theo email và gửi lại link nhận hàng (rate-limit 3 lần/giờ/email).
* Rate-limit theo IP dùng transient: login 5/15', register 3/giờ, create_order 12/giờ.
* Honeypot + form time-trap chống bot cho các endpoint công khai.
* Hardening đăng ký popup: password >= 8 ký tự, chuẩn hoá số Zalo VN `^0\d{8,10}$`, tôn trọng `users_can_register` (có chế độ luôn cho phép).
* Guard `delivery_token` theo email (`check_order` không trả token khi thiếu email).
* Sanitize callbacks cho toàn bộ 17 settings + option mới `mbq_allow_popup_register` (UI select).
* Activation flush rewrite 1 lần qua flag + tự tạo page `/nhan-hang`.
* Thêm `uninstall.php` (dọn options `mbq_*`, transients, page nhận hàng).
* Dọn các template dead `delivery.php`, `email-order-created.php`.

= 3.0.x =
* Buybox 3 nhánh bot/Facebook/native, category deep-link.
* Cloudflare Turnstile, popup Telegram, REST `sync-price`.
* My Account Bento Grid, trang chi tiết keys.

== Upgrade Notice ==

= 3.1.1 =
Hotfix: nút ĐẶT HÀNG trên thanh dính mobile không còn thêm sản phẩm bot vào giỏ WooCommerce. Chỉ JS của plugin thay đổi — nhớ xoá cache WP Rocket sau khi cập nhật để `mbq-popup.js` được tải lại.

= 3.1.0 =
Bản nâng cấp bảo mật và hoàn thiện Resend Delivery. Sau khi update nên lưu lại cấu hình để activate callback phát hành. Endpoint `san-pham-da-mua` cần một lần flush rewrite (v3.1 tự chạy khi kích hoạt/trong admin).