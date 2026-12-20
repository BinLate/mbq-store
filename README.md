# MuaBanQuyen Store Plugin (v3.1.0)

Tích hợp thanh toán VietQR Telegram Bot vào WooCommerce: popup đặt hàng nhanh (CRO), trang nhận key trong Tài khoản (Bento Grid), email tự động, rate-limit & anti-bot, cấu hình tập trung.

## 🚀 Tính năng
- **Buy Modal Checkout:** mua nhanh bỏ qua giỏ hàng, hỗ trợ biến thể/số lượng, countdown giữ chỗ, hủy đơn.
- **My Account "Sản phẩm đã mua":** endpoint `san-pham-da-mua`, danh sách + chi tiết keys Bento Grid, copy/download.
- **Giao hàng bảo mật:** key chỉ trả khi email khớp (`delivery-secure`); email giao hàng chống trùng (dedupe 24h).
- **Cloudflare Turnstile:** anti-spam luồng tạo đơn.
- **Anti-Hoarding Cooldown:** backend VPS phạt spam đơn hết hạn; WP-side rate-limit bổ sung.
- **Mới 3.1:** Rate limit IP (login 5/15', register 3/h, order 12/h), honeypot + time-trap, register tôn trọng *Anyone can register* (có toggle luôn cho phép), password ≥8 + validate Zalo VN, Resend Delivery hoàn thiện (3 lần/giờ/email).

## ⚙️ Cấu hình
Menu **MBQ Store**: tab Kết nối (API URL/Key, Bot Username, Facebook, Turnstile Site Key, chế độ đăng ký popup), Buybox, Email, Popup.

Backend FastAPI cần expose: `/store/v1/catalog|orders|orders/{id}|orders/{id}/cancel|customer/orders|orders/{id}/delivery-secure`.

WP REST: `POST /wp-json/mbq/v1/sync-price` (X-API-Key), `GET /mbq/v1/popup-config`, `GET /mbq/v1/nonce`.

## 🛠️ Cache (WP Rocket/LiteSpeed)
Never cache: `/nhan-hang`, `/nhan-hang/(.*)`, `/my-account/(.*)`. Loại trừ Delay JS: `/wp-content/plugins/mbq-store/assets/js/(.*)` và `https://challenges.cloudflare.com/turnstile/v0/api.js`. Cache lifespan ≤ 10h (plugin vẫn refresh nonce dự phòng).

## 🗺️ Luồng dữ liệu
```
[Khách] ─MUA NGAY─► [Popup + Turnstile] ─AJAX mbq_create_order─► [WP] ─API─► [VPS FastAPI Bot]
[VPS] ◄IPN VietQR─ ► lấy key ─► DELIVERED
[Khách poll mbq_check_order] ─► status DELIVERED + token (email khớp) ─► email giao key + xem key tại My Account
```
Lưu ý: email giao hàng được kích hoạt bởi polling trình duyệt khách — chưa có webhook đẩy VPS→WP.

## 📁 Cấu trúc
```text
mbq-store/
├── mbq-store.php                # Bootstrap, enqueue, activation (flush rewrite + flag)
├── uninstall.php                # Dọn options/pages/transients khi gỡ (mới)
├── includes/                    # ajax, api-client, rate-limit (mới), email,
│                                # facebook-link, my-account, product-field,
│                                # rest-api, settings (sanitized), shortcodes,
│                                # telegram-link, wc-hooks
├── templates/                   # popup-checkout, telegram-popup, my-purchases,
│                                # my-purchase-detail, email-welcome,
│                                # email-order-delivered
└── assets/ css/ js/             # checkout, popup, countdown, delivery,
                                 # turnstile, admin
```
Dead templates `delivery.php`, `email-order-created.php` đã loại bỏ ở v3.1.0.

## 🔧 Cài đặt
1. Copy vào `/wp-content/plugins/`, kích hoạt qua menu Plugins.
2. **MBQ Store → Kết nối**: nhập API URL/API Key/Bot Username.
3. (Tuỳ chọn) Turnstile Site Key; kiểm tra page `/nhan-hang` được tạo tự động.
4. Endpoint My Account bị 404 lần đầu → lưu **Settings → Permalinks** một lần (v3.1 tự flush).

## 🧹 Gỡ cài đặt
Xoá plugin kích hoạt `uninstall.php`: dọn options `mbq_*`, transients rate-limit/dedupe, xoá page `/nhan-hang`. User meta liên lạc khách được giữ nguyên chủ đích.

## 📝 Changelog
- **3.1.0:** Resend Delivery hoàn thiện; rate-limit + honeypot/time-trap; hardening register (password/Zalo/Membership); guard delivery_token theo email; sanitize callbacks toàn bộ settings + option đăng ký popup; activation flush rewrite 1 lần + flag page; uninstall.php; dọn dead templates; đồng bộ docs.
- **3.0.x:** Buybox 3 nhánh bot/FB/native, category deep-link, Turnstile, popup Telegram, REST sync-price, Bento Grid My Account.
