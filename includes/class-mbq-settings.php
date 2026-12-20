<?php
if (!defined('ABSPATH')) exit;

class MBQ_Settings {
    public function __construct() {
        add_action('admin_menu', [$this, 'add_plugin_page']);
        add_action('admin_init', [$this, 'page_init']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
    }

    public static function show_telegram_buy_button() {
        return get_option('mbq_show_telegram_buy_btn', 'yes') === 'yes';
    }

    public static function show_facebook_buy_button() {
        return get_option('mbq_show_facebook_buy_btn', 'yes') === 'yes';
    }

    public function enqueue_admin_assets($hook) {
        if ($hook !== 'toplevel_page_mbq-store') {
            return;
        }

        wp_enqueue_style(
            'mbq-admin-css',
            MBQ_STORE_URL . 'assets/css/mbq-admin.css',
            [],
            mbq_store_asset_version('assets/css/mbq-admin.css')
        );
        wp_enqueue_editor();
        wp_enqueue_media();
        wp_enqueue_script(
            'mbq-admin-js',
            MBQ_STORE_URL . 'assets/js/mbq-admin.js',
            ['jquery', 'editor'],
            mbq_store_asset_version('assets/js/mbq-admin.js'),
            true
        );
        wp_localize_script('mbq-admin-js', 'mbqAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('mbq_admin_email'),
            'templates' => [
                'created' => [
                    'subject' => MBQ_Email::get_subject('created'),
                    'body'    => MBQ_Email::get_body('created'),
                ],
                'delivered' => [
                    'subject' => MBQ_Email::get_subject('delivered'),
                    'body'    => MBQ_Email::get_body('delivered'),
                ],
            ],
            'placeholders' => [
                '{madonhang}' => 'Mã đơn hàng',
                '{tenkhach}' => 'Tên khách',
                '{email}' => 'Email khách',
                '{sotien}' => 'Số tiền (đơn chờ thanh toán hoặc thành tiền)',
                '{tensanpham}' => 'Tên sản phẩm đã mua',
                '{soluong}' => 'Số lượng đã mua',
                '{giagoc}' => 'Giá trước mã giảm giá',
                '{magiamgia}' => 'Mã giảm giá đã áp dụng',
                '{sotiengiam}' => 'Số tiền được giảm',
                '{thanhtien}' => 'Thành tiền sau giảm',
                '{chitietdonhang}' => 'Bảng chi tiết sản phẩm và giá',
                '{linknhanhang}' => 'Link nhận hàng (email thành công)',
                '{nganhang}' => 'Ngân hàng',
                '{sotaikhoan}' => 'Số tài khoản',
                '{chutaikhoan}' => 'Chủ tài khoản',
                '{noidungck}' => 'Nội dung CK',
                '{qr_url}' => 'URL ảnh QR',
                '{phuthethan}' => 'Phút hết hạn giữ chỗ',
            ],
            'i18n' => [
                'saved' => 'Đã lưu mẫu email.',
                'sent' => 'Đã gửi email test.',
                'error' => 'Có lỗi xảy ra.',
                'saving' => 'Đang lưu…',
                'testing' => 'Đang gửi…',
            ],
        ]);
    }

    public function add_plugin_page() {
        add_menu_page(
            'MBQ Store Settings',
            'MBQ Store',
            'manage_options',
            'mbq-store',
            [$this, 'create_admin_page'],
            'dashicons-store',
            58
        );
    }

    public function create_admin_page() {
        wp_enqueue_editor();
        ?>
        <div class="mbq-admin-wrap">
            <div class="mbq-admin__header">
                <h1>MBQ Store</h1>
                <p>Cấu hình kết nối Bot, buybox sản phẩm, email và popup Telegram.</p>
            </div>

            <div class="mbq-admin__card">
                <nav class="mbq-admin__tabs" role="tablist" aria-label="MBQ Store settings">
                    <button type="button" class="mbq-admin__tab is-active" data-tab="connection" role="tab" aria-selected="true">Kết nối</button>
                    <button type="button" class="mbq-admin__tab" data-tab="buybox" role="tab" aria-selected="false">Buybox</button>
                    <button type="button" class="mbq-admin__tab" data-tab="email" role="tab" aria-selected="false">Email</button>
                    <button type="button" class="mbq-admin__tab" data-tab="popup" role="tab" aria-selected="false">Popup</button>
                    <button type="button" class="mbq-admin__tab" data-tab="chat" role="tab" aria-selected="false">Chat</button>
                    <button type="button" class="mbq-admin__tab" data-tab="antispam" role="tab" aria-selected="false">Chống Spam</button>
                    <?php do_action('mbq_store_settings_tabs'); ?>
                </nav>

                <form method="post" action="options.php">
                    <?php settings_fields('mbq_option_group'); ?>

                    <div class="mbq-admin__body">
                        <section class="mbq-admin__panel is-active" data-tab="connection" role="tabpanel">
                            <h2 class="mbq-admin__panel-title">Kết nối API &amp; liên kết</h2>
                            <p class="mbq-admin__panel-desc">Thông tin kết nối giữa website WooCommerce và Telegram Bot backend.</p>
                            <div class="mbq-admin__fields">
                                <?php $this->render_field('mbq_api_url'); ?>
                                <?php $this->render_field('mbq_api_key'); ?>
                                <?php $this->render_field('mbq_bot_username'); ?>
                                <?php $this->render_field('mbq_facebook_link'); ?>
                                <?php $this->render_field('mbq_turnstile_site_key'); ?>
                                <?php $this->render_field('mbq_allow_popup_register'); ?>
                            </div>
                        </section>

                        <section class="mbq-admin__panel" data-tab="buybox" role="tabpanel">
                            <h2 class="mbq-admin__panel-title">Nút mua trên trang sản phẩm</h2>
                            <p class="mbq-admin__panel-desc">Bật/tắt các nút trong khu vực mua hàng (buybox). Nút <strong>Đặt hàng</strong> vẫn hiển thị khi sản phẩm có bot ID.</p>
                            <div class="mbq-admin__fields">
                                <?php $this->render_field('mbq_show_telegram_buy_btn'); ?>
                                <?php $this->render_field('mbq_show_facebook_buy_btn'); ?>
                                <?php $this->render_field('mbq_stock_out_of_stock_text'); ?>
                                <?php $this->render_field('mbq_stock_low_threshold'); ?>
                            </div>
                        </section>

                        <section class="mbq-admin__panel" data-tab="email" role="tabpanel">
                            <h2 class="mbq-admin__panel-title">Thông báo email</h2>
                            <p class="mbq-admin__panel-desc">Email tự động gửi cho khách khi đặt hàng qua website.</p>
                            <div class="mbq-admin__fields">
                                <?php $this->render_field('mbq_enable_order_created_email'); ?>
                                <?php $this->render_field('mbq_enable_order_delivered_email'); ?>
                            </div>
                        </section>

                        <section class="mbq-admin__panel" data-tab="popup" role="tabpanel">
                            <div class="mbq-admin__panel-header">
                                <h2 class="mbq-admin__panel-title">Popup quảng bá Telegram</h2>
                                <p class="mbq-admin__panel-desc">Cấu hình giao diện, nội dung ưu đãi, nút CTA và tần suất hiển thị của popup quảng bá Telegram.</p>
                            </div>

                            <div class="mbq-popup-settings-grid">
                                <div class="mbq-popup-settings-col">
                                    <!-- SECTION A: DISPLAY -->
                                    <div class="mbq-admin__card-section">
                                        <div class="mbq-admin__section-header">
                                            <span class="mbq-admin__section-badge">A</span>
                                            <h3>Hiển thị (Display)</h3>
                                        </div>
                                        <div class="mbq-admin__section-body">
                                            <?php $this->render_field('mbq_popup_enabled'); ?>
                                            <div class="mbq-admin__grid-3">
                                                <?php $this->render_field('mbq_popup_position'); ?>
                                                <?php $this->render_field('mbq_popup_delay'); ?>
                                                <?php $this->render_field('mbq_popup_max_width'); ?>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- SECTION B: CONTENT -->
                                    <div class="mbq-admin__card-section">
                                        <div class="mbq-admin__section-header">
                                            <span class="mbq-admin__section-badge">B</span>
                                            <h3>Nội dung (Content)</h3>
                                        </div>
                                        <div class="mbq-admin__section-body">
                                            <div class="mbq-admin__inline-group">
                                                <?php $this->render_field('mbq_popup_icon'); ?>
                                                <?php $this->render_field('mbq_popup_title'); ?>
                                            </div>
                                            <?php $this->render_field('mbq_popup_desc'); ?>
                                            <?php $this->render_field('mbq_popup_benefits'); ?>
                                        </div>
                                    </div>

                                    <!-- SECTION C: CTA BUTTON -->
                                    <div class="mbq-admin__card-section">
                                        <div class="mbq-admin__section-header">
                                            <span class="mbq-admin__section-badge">C</span>
                                            <h3>Nút kêu gọi hành động (CTA Button)</h3>
                                        </div>
                                        <div class="mbq-admin__section-body">
                                            <div class="mbq-admin__grid-2">
                                                <?php $this->render_field('mbq_popup_btn_text'); ?>
                                                <?php $this->render_field('mbq_popup_cta_url'); ?>
                                            </div>
                                            <?php $this->render_field('mbq_popup_cta_newtab'); ?>
                                        </div>
                                    </div>

                                    <!-- SECTION D: BEHAVIOR -->
                                    <div class="mbq-admin__card-section">
                                        <div class="mbq-admin__section-header">
                                            <span class="mbq-admin__section-badge">D</span>
                                            <h3>Hành vi &amp; Tần suất (Behavior)</h3>
                                        </div>
                                        <div class="mbq-admin__section-body">
                                            <?php $this->render_field('mbq_popup_dismiss_duration'); ?>
                                        </div>
                                    </div>

                                    <!-- SECTION E: PAGE RULES -->
                                    <div class="mbq-admin__card-section">
                                        <div class="mbq-admin__section-header">
                                            <span class="mbq-admin__section-badge">E</span>
                                            <h3>Quy tắc hiển thị (Page Rules)</h3>
                                        </div>
                                        <div class="mbq-admin__section-body">
                                            <?php $this->render_field('mbq_popup_pages'); ?>
                                        </div>
                                    </div>
                                </div>

                                <!-- SECTION F: LIVE PREVIEW -->
                                <div class="mbq-popup-preview-col">
                                    <div class="mbq-admin__card-section mbq-popup-preview-sticky">
                                        <div class="mbq-admin__section-header mbq-preview-header">
                                            <div>
                                                <span class="mbq-admin__section-badge">F</span>
                                                <h3 style="display:inline-block; margin:0;">Xem trước trực tiếp</h3>
                                            </div>
                                            <div class="mbq-preview-device-switch">
                                                <button type="button" class="mbq-device-btn is-active" data-device="desktop" title="Xem trên máy tính">💻 Desktop</button>
                                                <button type="button" class="mbq-device-btn" data-device="mobile" title="Xem trên điện thoại">📱 Mobile</button>
                                            </div>
                                        </div>
                                        <div class="mbq-preview-canvas" id="mbqPopupPreviewCanvas">
                                            <div class="mbq-preview-mockup-wrapper device-desktop">
                                                <div class="mbq-preview-popup" id="mbqPopupPreview">
                                                    <button type="button" class="mbq-preview-popup__close" aria-label="Đóng">&times;</button>
                                                    <div class="mbq-preview-popup__icon" id="previewIcon">🎁</div>
                                                    <h3 class="mbq-preview-popup__title" id="previewTitle">Mua hàng qua Telegram Bot</h3>
                                                    <p class="mbq-preview-popup__desc" id="previewDesc">Tự động 24/7, nhận hàng ngay sau khi thanh toán.</p>
                                                    <ul class="mbq-preview-popup__benefits" id="previewBenefits">
                                                        <!-- Rendered by JS -->
                                                    </ul>
                                                    <div class="mbq-preview-popup__cta" id="previewCta">Mua qua Telegram</div>
                                                </div>
                                            </div>
                                        </div>
                                        <p class="mbq-admin__hint" style="text-align: center; margin-top: 10px;">Xem trước tương đối giao diện popup thực tế trên website.</p>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="mbq-admin__panel mbq-chat-panel" data-tab="chat" role="tabpanel">
                            <h2 class="mbq-admin__panel-title">Nút liên hệ nổi (Chat)</h2>
                            <p class="mbq-admin__panel-desc">
                                Khối nút liên hệ cố định ở góc màn hình: Zalo, Messenger, Telegram, hotline…
                                Khách bấm là mở đúng kênh liên hệ, không cần cài ứng dụng chat trên website.
                            </p>

                            <div class="mbq-admin__card-section">
                                <div class="mbq-admin__section-header">
                                    <span class="mbq-admin__section-badge">A</span>
                                    <h3>Bật &amp; kiểu hiển thị</h3>
                                </div>
                                <div class="mbq-admin__section-body">
                                    <?php $this->render_field('mbq_chat_enabled'); ?>
                                    <div class="mbq-chat-grid mbq-chat-grid--2">
                                        <?php $this->render_field('mbq_chat_skin'); ?>
                                        <?php $this->render_field('mbq_chat_main_icon'); ?>
                                    </div>
                                    <div class="mbq-chat-grid mbq-chat-grid--2">
                                        <?php $this->render_field('mbq_chat_hide_on_scroll'); ?>
                                        <?php $this->render_field('mbq_chat_newtab'); ?>
                                    </div>
                                </div>
                            </div>

                            <div class="mbq-admin__card-section">
                                <div class="mbq-admin__section-header">
                                    <span class="mbq-admin__section-badge">B</span>
                                    <h3>Vị trí &amp; giao diện</h3>
                                </div>
                                <div class="mbq-admin__section-body">
                                    <div class="mbq-chat-grid mbq-chat-grid--3">
                                        <?php $this->render_field('mbq_chat_position'); ?>
                                        <?php $this->render_field('mbq_chat_offset_x'); ?>
                                        <?php $this->render_field('mbq_chat_offset_y'); ?>
                                    </div>
                                    <div class="mbq-chat-grid mbq-chat-grid--2">
                                        <?php $this->render_field('mbq_chat_opacity'); ?>
                                        <?php $this->render_field('mbq_chat_radius'); ?>
                                    </div>
                                    <div class="mbq-chat-grid mbq-chat-grid--2">
                                        <?php $this->render_field('mbq_chat_color'); ?>
                                        <?php $this->render_field('mbq_chat_icon_color'); ?>
                                    </div>
                                </div>
                            </div>

                            <div class="mbq-admin__card-section">
                                <div class="mbq-admin__section-header">
                                    <span class="mbq-admin__section-badge">C</span>
                                    <h3>Danh sách kênh liên hệ</h3>
                                </div>
                                <div class="mbq-admin__section-body">
                                    <?php $this->render_field('mbq_chat_buttons'); ?>
                                </div>
                            </div>
                        </section>

                        <section class="mbq-admin__panel" data-tab="antispam" role="tabpanel">
                            <h2 class="mbq-admin__panel-title">Chống spam &amp; chống lạm dụng</h2>
                            <p class="mbq-admin__panel-desc">
                                Các lớp giới hạn áp dụng cho đăng ký, đổi email, gửi email xác minh, quên mật khẩu, đăng nhập và checkout.
                                Tắt <em>Bật bảo vệ</em> để tạm thời quay lại hành vi trước đó (rollback tức thì, không cần đổi code).
                            </p>
                            <?php $this->render_antispam_panel(); ?>
                        </section>
                    </div>

                    <div class="mbq-admin__footer">
                        <span class="mbq-admin__note">Thay đổi có hiệu lực ngay sau khi lưu.</span>
                        <div class="mbq-admin__submit">
                            <?php submit_button('Lưu cài đặt', 'primary', 'submit', false); ?>
                        </div>
                    </div>
                </form>
                <?php do_action('mbq_store_settings_after_form'); ?>
            </div>

            <div id="mbq-email-editor-modal" class="mbq-admin__modal" hidden>
                <div class="mbq-admin__modal-backdrop" data-mbq-email-close></div>
                <div class="mbq-admin__modal-dialog" role="dialog" aria-modal="true" aria-labelledby="mbq-email-editor-title">
                    <div class="mbq-admin__modal-header">
                        <h2 id="mbq-email-editor-title">Soạn thảo email</h2>
                        <button type="button" class="mbq-admin__modal-close" data-mbq-email-close aria-label="Đóng">&times;</button>
                    </div>
                    <div class="mbq-admin__modal-body">
                        <input type="hidden" id="mbq-email-editor-type" value="" />
                        <label class="mbq-admin__label" for="mbq-email-editor-subject">Tiêu đề (Subject)</label>
                        <input type="text" id="mbq-email-editor-subject" class="mbq-admin__modal-input" />
                        <label class="mbq-admin__label" for="mbq_email_editor_body">Nội dung email</label>
                        <div class="mbq-admin__email-wp-editor">
                            <?php
                            wp_editor(
                                '',
                                'mbq_email_editor_body',
                                [
                                    'textarea_name' => 'mbq_email_editor_body',
                                    'textarea_rows' => 16,
                                    'media_buttons' => true,
                                    'teeny'         => false,
                                    'quicktags'     => true,
                                    'tinymce'       => [
                                        'wpautop'   => true,
                                        'toolbar1'  => 'formatselect,bold,italic,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,wp_adv',
                                        'toolbar2'  => 'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help',
                                    ],
                                    'editor_height' => 360,
                                    'drag_drop_upload' => true,
                                ]
                            );
                            ?>
                        </div>
                        <p class="mbq-admin__hint mbq-admin__placeholder-help">
                            Trường cố định (chèn vào nội dung khi cần):
                            <code>{madonhang}</code>, <code>{tenkhach}</code>, <code>{email}</code>, <code>{sotien}</code>,
                            <code>{tensanpham}</code>, <code>{soluong}</code>, <code>{giagoc}</code>, <code>{magiamgia}</code>,
                            <code>{sotiengiam}</code>, <code>{thanhtien}</code>, <code>{chitietdonhang}</code>,
                            <code>{linknhanhang}</code>, <code>{nganhang}</code>, <code>{sotaikhoan}</code>,
                            <code>{chutaikhoan}</code>, <code>{noidungck}</code>, <code>{qr_url}</code>, <code>{phuthethan}</code>
                        </p>
                        <p id="mbq-email-editor-status" class="mbq-admin__email-status" hidden></p>
                    </div>
                    <div class="mbq-admin__modal-footer">
                        <button type="button" class="button" data-mbq-email-close>Đóng</button>
                        <button type="button" class="button button-primary" id="mbq-email-editor-save">Lưu mẫu</button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_field($field_id) {
        echo '<div class="mbq-admin__field mbq-admin__field--' . esc_attr($field_id) . '">';
        switch ($field_id) {
            case 'mbq_api_url':
                $this->api_url_callback();
                break;
            case 'mbq_api_key':
                $this->api_key_callback();
                break;
            case 'mbq_bot_username':
                $this->bot_username_callback();
                break;
            case 'mbq_facebook_link':
                $this->facebook_link_callback();
                break;
            case 'mbq_turnstile_site_key':
                $this->turnstile_site_key_callback();
                break;
            case 'mbq_show_telegram_buy_btn':
                $this->show_telegram_buy_btn_callback();
                break;
            case 'mbq_show_facebook_buy_btn':
                $this->show_facebook_buy_btn_callback();
                break;
            case 'mbq_stock_out_of_stock_text':
                printf('<label class="mbq-admin__label" for="mbq_stock_out_of_stock_text">Thông báo hết hàng trên trang sản phẩm</label><input type="text" id="mbq_stock_out_of_stock_text" name="mbq_stock_out_of_stock_text" value="%s" />', esc_attr(get_option('mbq_stock_out_of_stock_text', 'Sản phẩm tạm hết hàng.')));
                break;
            case 'mbq_stock_low_threshold':
                printf('<label class="mbq-admin__label" for="mbq_stock_low_threshold">Ngưỡng cảnh báo tồn kho thấp</label><input type="number" min="1" max="1000" id="mbq_stock_low_threshold" name="mbq_stock_low_threshold" value="%s" /><p class="mbq-admin__hint">Hiện “Chỉ còn…” khi số lượng từ 1 đến ngưỡng này. Chỉ thay đổi cách hiển thị, không điều chỉnh kho.</p>', esc_attr(get_option('mbq_stock_low_threshold', 5)));
                break;
            case 'mbq_enable_order_created_email':
                $this->email_created_callback();
                break;
            case 'mbq_enable_order_delivered_email':
                $this->email_delivered_callback();
                break;
            case 'mbq_popup_enabled':
                $this->popup_enabled_callback();
                break;
            case 'mbq_popup_position':
                $this->popup_position_callback();
                break;
            case 'mbq_popup_delay':
                $this->popup_delay_callback();
                break;
            case 'mbq_popup_max_width':
                $this->popup_max_width_callback();
                break;
            case 'mbq_popup_icon':
                $this->popup_icon_callback();
                break;
            case 'mbq_popup_title':
                $this->popup_title_callback();
                break;
            case 'mbq_popup_desc':
                $this->popup_desc_callback();
                break;
            case 'mbq_popup_benefits':
                $this->popup_benefits_callback();
                break;
            case 'mbq_popup_btn_text':
                $this->popup_btn_text_callback();
                break;
            case 'mbq_popup_cta_url':
                $this->popup_cta_url_callback();
                break;
            case 'mbq_popup_cta_newtab':
                $this->popup_cta_newtab_callback();
                break;
            case 'mbq_popup_dismiss_duration':
                $this->popup_dismiss_duration_callback();
                break;
            case 'mbq_popup_pages':
                $this->popup_pages_callback();
                break;
            case 'mbq_allow_popup_register':
                $this->allow_popup_register_callback();
                break;
            case 'mbq_chat_enabled':
                $this->chat_enabled_callback();
                break;
            case 'mbq_chat_skin':
                $this->chat_skin_callback();
                break;
            case 'mbq_chat_main_icon':
                $this->chat_main_icon_callback();
                break;
            case 'mbq_chat_position':
                $this->chat_position_callback();
                break;
            case 'mbq_chat_offset_x':
                $this->chat_offset_callback('mbq_chat_offset_x', 'Cách mép ngang', 'px', 10);
                break;
            case 'mbq_chat_offset_y':
                $this->chat_offset_callback('mbq_chat_offset_y', 'Cách mép dọc (dưới)', 'px', 10);
                break;
            case 'mbq_chat_opacity':
                $this->chat_opacity_callback();
                break;
            case 'mbq_chat_radius':
                $this->chat_radius_callback();
                break;
            case 'mbq_chat_color':
                $this->chat_color_callback('mbq_chat_color', 'Màu nút chính', '#4caf50');
                break;
            case 'mbq_chat_icon_color':
                $this->chat_color_callback('mbq_chat_icon_color', 'Màu nền icon kênh (tùy chọn)', '');
                break;
            case 'mbq_chat_newtab':
                $this->chat_newtab_callback();
                break;
            case 'mbq_chat_hide_on_scroll':
                $this->chat_hide_on_scroll_callback();
                break;
            case 'mbq_chat_buttons':
                $this->chat_buttons_callback();
                break;
        }
        echo '</div>';
    }

    public function page_init() {
        $options = [
            // option name => sanitizer method
            'mbq_api_url'                      => 'sanitize_api_url',
            'mbq_stock_out_of_stock_text'       => 'sanitize_stock_message',
            'mbq_stock_low_threshold'          => 'sanitize_stock_threshold',
            'mbq_api_key'                      => 'sanitize_plain_text',
            'mbq_bot_username'                 => 'sanitize_bot_username',
            'mbq_facebook_link'                => 'sanitize_url_field',
            'mbq_turnstile_site_key'           => 'sanitize_plain_text',
            'mbq_show_telegram_buy_btn'        => 'sanitize_yes_no',
            'mbq_show_facebook_buy_btn'        => 'sanitize_yes_no',
            'mbq_enable_order_created_email'   => 'sanitize_yes_no',
            'mbq_enable_order_delivered_email' => 'sanitize_yes_no',
            'mbq_popup_enabled'                => 'sanitize_yes_no',
            'mbq_popup_position'               => 'sanitize_popup_position',
            'mbq_popup_delay'                  => 'sanitize_popup_delay',
            'mbq_popup_max_width'              => 'sanitize_popup_max_width',
            'mbq_popup_icon'                   => 'sanitize_popup_icon',
            'mbq_popup_title'                  => 'sanitize_plain_text',
            'mbq_popup_desc'                   => 'sanitize_textarea',
            'mbq_popup_benefits'               => 'sanitize_popup_benefits',
            'mbq_popup_content'                => 'sanitize_popup_content',
            'mbq_popup_btn_text'               => 'sanitize_plain_text',
            'mbq_popup_cta_url'                => 'sanitize_url_field',
            'mbq_popup_cta_newtab'             => 'sanitize_yes_no',
            'mbq_popup_dismiss_duration'       => 'sanitize_popup_dismiss_duration',
            'mbq_popup_pages'                  => 'sanitize_popup_pages',
            'mbq_allow_popup_register'         => 'sanitize_register_mode',
            'mbq_chat_enabled'                 => 'sanitize_yes_no',
            'mbq_chat_skin'                    => 'sanitize_chat_skin',
            'mbq_chat_main_icon'               => 'sanitize_chat_main_icon',
            'mbq_chat_position'                => 'sanitize_chat_position',
            'mbq_chat_offset_x'                => 'sanitize_chat_offset',
            'mbq_chat_offset_y'                => 'sanitize_chat_offset',
            'mbq_chat_opacity'                 => 'sanitize_chat_opacity',
            'mbq_chat_radius'                  => 'sanitize_chat_radius',
            'mbq_chat_color'                   => 'sanitize_hex_or_default',
            'mbq_chat_icon_color'              => 'sanitize_hex_or_empty',
            'mbq_chat_newtab'                  => 'sanitize_yes_no',
            'mbq_chat_hide_on_scroll'          => 'sanitize_yes_no',
            'mbq_chat_buttons'                 => 'sanitize_chat_buttons',
            'mbq_abuse_enabled'                => 'sanitize_yes_no',
            'mbq_abuse_trust_cf_ip'            => 'sanitize_yes_no',
            'mbq_turnstile_secret_key'         => 'sanitize_turnstile_secret_key',
            'mbq_abuse_settings'               => 'sanitize_abuse_settings',
        ];

        foreach ($options as $option => $callback) {
            register_setting('mbq_option_group', $option, [
                'sanitize_callback' => [$this, $callback],
            ]);
        }
    }

    public function sanitize_api_url($value) {
        $url = trim((string) $value);
        if ($url === '') {
            return '';
        }
        return esc_url_raw($url);
    }

    public function sanitize_stock_message($value) {
        $text = is_scalar($value) ? sanitize_text_field((string) $value) : '';
        return $text !== '' ? $text : 'Sản phẩm tạm hết hàng.';
    }

    public function sanitize_stock_threshold($value) {
        return is_scalar($value) ? max(1, min(1000, absint($value))) : 5;
    }

    public function sanitize_url_field($value) {
        $url = trim((string) $value);
        if ($url === '') {
            return '';
        }
        return esc_url_raw($url);
    }

    public function sanitize_plain_text($value) {
        return sanitize_text_field((string) $value);
    }

    /** Keep the existing Turnstile secret unless a replacement is supplied. */
    public function sanitize_turnstile_secret_key($value) {
        $value = sanitize_text_field((string) $value);
        return $value === '' ? (string) get_option('mbq_turnstile_secret_key', '') : $value;
    }

    public function sanitize_textarea($value) {
        return sanitize_textarea_field((string) $value);
    }

    public function sanitize_yes_no($value) {
        return ($value === 'yes') ? 'yes' : 'no';
    }

    public function sanitize_bot_username($value) {
        $username = ltrim(sanitize_text_field((string) $value), '@');
        $username = preg_replace('/[^A-Za-z0-9_]/', '', $username);
        return substr($username, 0, 64);
    }

    public function sanitize_popup_position($value) {
        return in_array($value, ['bottom-left', 'bottom-right'], true) ? $value : 'bottom-left';
    }

    public function sanitize_popup_delay($value) {
        $delay = absint($value);
        return (string) min($delay, 600);
    }

    public function sanitize_popup_max_width($value) {
        $width = absint($value);
        if ($width <= 0) $width = 360;
        return (string) min(max($width, 280), 520);
    }

    public function sanitize_popup_icon($value) {
        $icon = sanitize_text_field((string) $value);
        return function_exists('mb_substr') ? mb_substr($icon, 0, 16) : substr($icon, 0, 64);
    }

    public function sanitize_popup_benefits($value) {
        if (is_string($value)) {
            $items = json_decode($value, true);
        } else {
            $items = $value;
        }

        if (!is_array($items)) {
            return '';
        }

        $clean_items = [];
        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $text = isset($item['text']) ? sanitize_text_field($item['text']) : '';
            if ($text === '') continue;
            $icon = isset($item['icon']) ? sanitize_text_field($item['icon']) : '✓';
            if (function_exists('mb_substr')) {
                $icon = mb_substr($icon, 0, 16);
            }
            $clean_items[] = [
                'icon' => $icon,
                'text' => $text,
            ];
        }

        return !empty($clean_items) ? wp_json_encode($clean_items) : '';
    }

    public function sanitize_popup_content($value) {
        return wp_kses_post((string) $value);
    }

    public function sanitize_popup_dismiss_duration($value) {
        $allowed = ['session', '30m', '6h', '1d', '3d', '7d'];
        return in_array($value, $allowed, true) ? $value : '1d';
    }

    public function sanitize_popup_pages($value) {
        return in_array($value, ['all', 'woocommerce'], true) ? $value : 'all';
    }

    public function sanitize_register_mode($value) {
        return in_array($value, ['respect_wp', 'always'], true) ? $value : 'respect_wp';
    }

    /* ==========================================================================
       CHAT WIDGET SANITIZERS
       ========================================================================== */

    public function sanitize_chat_skin($value) {
        return (is_string($value) && isset(MBQ_Chat::SKINS[$value])) ? $value : 'default';
    }

    public function sanitize_chat_main_icon($value) {
        $allowed = ['main_default', 'main_2', 'main_3', 'main_4', 'main_5'];
        return in_array($value, $allowed, true) ? $value : 'main_default';
    }

    public function sanitize_chat_position($value) {
        return $value === 'right' ? 'right' : 'left';
    }

    public function sanitize_chat_offset($value) {
        return (string) min(absint($value), MBQ_Chat::MAX_OFFSET);
    }

    public function sanitize_chat_opacity($value) {
        $opacity = (float) $value;
        if ($opacity <= 0) {
            $opacity = 1.0;
        }
        return (string) min(max(round($opacity, 2), 0.1), 1.0);
    }

    public function sanitize_chat_radius($value) {
        return (string) min(absint($value), 50);
    }

    public function sanitize_hex_or_default($value) {
        $color = sanitize_hex_color((string) $value);
        return $color ? $color : '#4caf50';
    }

    public function sanitize_hex_or_empty($value) {
        $color = sanitize_hex_color((string) $value);
        return $color ? $color : '';
    }

    /**
     * Chat buttons are stored as a JSON array. Each row carries the channel
     * type, the visible label, the destination value and (custom only) an SVG.
     */
    public function sanitize_chat_buttons($value) {
        $items = is_string($value) ? json_decode($value, true) : $value;
        if (!is_array($items)) {
            return '';
        }

        $clean = [];
        foreach ($items as $item) {
            if (!is_array($item)) continue;

            $type_raw = isset($item['type']) && is_string($item['type']) ? $item['type'] : '';
            $type = isset(MBQ_Chat::CONTACT_TYPES[$type_raw]) ? $type_raw : 'custom';
            $value_field = isset($item['value']) && is_scalar($item['value'])
                ? trim(sanitize_text_field((string) $item['value']))
                : '';
            if ($value_field === '') continue;

            $icon = '';
            if ($type === 'custom' && !empty($item['icon']) && is_string($item['icon'])) {
                // wp_kses() lowercases attribute names, which breaks SVG's
                // case-sensitive viewBox; strip executables with a regex instead.
                $icon = MBQ_Chat::sanitize_svg((string) $item['icon']);
            }

            $clean[] = [
                'type'  => $type,
                'text'  => isset($item['text']) && is_scalar($item['text']) ? sanitize_text_field((string) $item['text']) : '',
                'value' => $value_field,
                'icon'  => $icon,
            ];
        }

        return !empty($clean) ? wp_json_encode($clean) : '';
    }

    /**
     * Sanitize the anti-abuse settings array. Unknown keys dropped, numeric
     * limits clamped to sane ranges so a typo can never disable a limit.
     */
    public function sanitize_abuse_settings($value) {
        if (!is_array($value)) {
            return MBQ_Anti_Abuse::defaults();
        }
        $defaults = MBQ_Anti_Abuse::defaults();
        $clean    = $defaults; // start from defaults so nothing can go missing

        $ints = [
            'register_ip_max', 'register_email_max', 'register_global_max', 'register_window',
            'emailchange_user_max', 'emailchange_user_window', 'emailchange_ip_max', 'emailchange_global_max',
            'verify_cooldown',
            'checkout_ip_max', 'checkout_email_max', 'checkout_global_max', 'checkout_window',
            'checkout_pending_max',
        ];
        foreach ($ints as $key) {
            if (isset($value[$key])) {
                $clean[$key] = max(1, min(100000, absint($value[$key])));
            }
        }

        $yesnos = ['dns_check', 'require_password_on_email_change', 'turnstile_register', 'turnstile_failopen'];
        foreach ($yesnos as $key) {
            // The settings form always posts the mbq_abuse_settings array
            // (all tabs live in one form), so a missing key means the
            // checkbox was unchecked — normalize to 'no' instead of keeping
            // the default 'yes'.
            $clean[$key] = (isset($value[$key]) && $value[$key] === 'yes') ? 'yes' : 'no';
        }

        if (isset($value['blocklist_extra'])) {
            $clean['blocklist_extra'] = sanitize_textarea_field((string) $value['blocklist_extra']);
        }

        return $clean;
    }

    /**
     * "Chống Spam" tab renderer.
     */
    private function render_antispam_panel() {
        $enabled     = get_option(MBQ_Anti_Abuse::OPT_MASTER, 'yes') === 'yes';
        $settings    = MBQ_Anti_Abuse::settings();
        $trust_cf    = get_option('mbq_abuse_trust_cf_ip', 'no') === 'yes';
        $secret_set  = (string) get_option('mbq_turnstile_secret_key', '') !== '';
        $site_key_set = (string) get_option('mbq_turnstile_site_key', '') !== '';
        $stats       = MBQ_Anti_Abuse::recent_stats();
        ?>
        <div class="mbq-admin__fields">

            <div class="mbq-admin__field">
                <!-- Hidden "no" first: unchecked checkboxes are omitted from
                     the POST, which would otherwise leave the option at its
                     previous value ("cannot turn off via UI"). -->
                <input type="hidden" name="mbq_abuse_enabled" value="no" />
                <label class="mbq-admin__label">
                    <input type="checkbox" name="mbq_abuse_enabled" value="yes" <?php checked($enabled); ?> />
                    <strong>Bật bảo vệ chống spam</strong> (master switch — tắt để rollback toàn bộ lớp giới hạn)
                </label>
            </div>

            <div class="mbq-admin__field">
                <label class="mbq-admin__label" for="mbq_turnstile_secret_key">Turnstile Secret Key (xác minh phía server)</label>
                <input type="password" id="mbq_turnstile_secret_key" name="mbq_turnstile_secret_key" class="regular-text"
                       value="" autocomplete="new-password" placeholder="Đã cấu hình — nhập khóa mới để thay đổi" />
                <p class="description">
                    Lấy từ Cloudflare Dashboard → Turnstile. Để trống để giữ khóa hiện tại; khóa đã lưu không được xuất vào trang quản trị.
                    Đăng nhập popup, đăng ký và Guest Checkout đều được xác minh ở máy chủ.
                    <?php if ($site_key_set && !$secret_set): ?><br /><strong>Đang thiếu Secret Key — xác minh Turnstile chưa khả dụng.</strong><?php endif; ?>
                </p>
            </div>

            <div class="mbq-admin__field">
                <label class="mbq-admin__label" for="mbq_abuse_trust_cf_ip">Tin tưởng header IP của Cloudflare</label>
                <select id="mbq_abuse_trust_cf_ip" name="mbq_abuse_trust_cf_ip">
                    <option value="no" <?php selected(!$trust_cf); ?>>Không (dùng REMOTE_ADDR — mặc định an toàn)</option>
                    <option value="yes" <?php selected($trust_cf); ?>>Có (dùng CF-Connecting-IP)</option>
                </select>
                <p class="description">
                    Chỉ bật khi origin <strong>chỉ chấp nhận truy cập qua Cloudflare</strong> (firewall chặn IP ngoài Cloudflare).
                    Bật đúng cách giúp giới hạn theo IP hoạt động chính xác với IP thật của khách; để Sai khi origin mở trực tiếp sẽ cho phép làm giả IP.
                </p>
            </div>

            <p class="description">Giới hạn đăng nhập sai và quên mật khẩu do Wordfence quản lý. MBQ Store không đặt ngưỡng khóa riêng.</p>
            <h3 style="margin-top:18px;">Giới hạn theo hành vi</h3>
            <?php
            $groups = [
                'Đăng ký tài khoản (mọi form)' => [
                    'register_ip_max'        => 'Số tài khoản / giờ / IP',
                    'register_email_max'     => 'Lần / giờ / cùng một email',
                    'register_global_max'    => 'Tổng / giờ / toàn website (chống xoay IP)',
                    'register_window'        => 'Cửa sổ đếm (giây)',
                ],
                'Đổi địa chỉ email' => [
                    'emailchange_user_max'   => 'Lần / 24h / tài khoản',
                    'emailchange_user_window'=> 'Cửa sổ theo tài khoản (giây)',
                    'emailchange_ip_max'     => 'Lần / giờ / IP',
                    'emailchange_global_max' => 'Tổng / giờ / toàn website',
                ],
                'Email xác minh' => [
                    'verify_cooldown'        => 'Khoảng nghỉ tối thiểu giữa 2 lần gửi / tài khoản (giây)',
                ],
                'Checkout / tạo đơn' => [
                    'checkout_ip_max'        => 'Đơn / 30 phút / IP',
                    'checkout_email_max'     => 'Đơn / 30 phút / email',
                    'checkout_global_max'    => 'Tổng / 30 phút / toàn website',
                    'checkout_window'        => 'Cửa sổ đếm (giây)',
                    'checkout_pending_max'   => 'Số đơn chưa thanh toán đang mở tối đa / email',
                ],
            ];
            foreach ($groups as $title => $fields):
                ?>
                <div class="mbq-admin__field">
                    <strong><?php echo esc_html($title); ?></strong>
                    <table class="form-table" style="max-width:640px;">
                        <?php foreach ($fields as $key => $label): ?>
                        <tr>
                            <th scope="row" style="width:60%;"><?php echo esc_html($label); ?></th>
                            <td>
                                <input type="number" min="1" max="100000" style="width:110px;"
                                       name="mbq_abuse_settings[<?php echo esc_attr($key); ?>]"
                                       value="<?php echo esc_attr($settings[$key]); ?>" />
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endforeach; ?>

            <div class="mbq-admin__field">
                <label class="mbq-admin__label" for="mbq_abuse_settings_blocklist">Tên miền email bị chặn thêm (mỗi dòng hoặc phân cách bằng dấu phẩy)</label>
                <textarea id="mbq_abuse_settings_blocklist" name="mbq_abuse_settings[blocklist_extra]" rows="3" class="large-text"><?php
                    echo esc_textarea($settings['blocklist_extra']);
                ?></textarea>
                <p class="description">Đã chặn sẵn: test, invalid, example.com/net/org, localhost… (tên miền kiểm thử không bao giờ nhận được thư).</p>
            </div>

            <div class="mbq-admin__field">
                <label class="mbq-admin__label" style="display:block; margin-bottom:6px;">Tùy chọn khác</label>
                <label style="display:block; margin-bottom:4px;">
                    <input type="checkbox" name="mbq_abuse_settings[dns_check]" value="yes" <?php checked($settings['dns_check'] === 'yes'); ?> />
                    Chặn email có tên miền không có bản ghi thư (MX/A) — chỉ chặn khi chắc chắn không nhận được thư
                </label>
                <label style="display:block; margin-bottom:4px;">
                    <input type="checkbox" name="mbq_abuse_settings[require_password_on_email_change]" value="yes" <?php checked($settings['require_password_on_email_change'] === 'yes'); ?> />
                    Yêu cầu mật khẩu hiện tại khi đổi địa chỉ email
                </label>
                <label style="display:block; margin-bottom:4px;">
                    <input type="checkbox" name="mbq_abuse_settings[turnstile_register]" value="yes" <?php checked($settings['turnstile_register'] === 'yes'); ?> />
                    Bắt buộc Turnstile khi đăng ký (cần Secret Key phía trên)
                </label>
                <label style="display:block;">
                    <input type="checkbox" name="mbq_abuse_settings[turnstile_failopen]" value="yes" <?php checked($settings['turnstile_failopen'] === 'yes'); ?> />
                    Cho phép đi qua khi Cloudflare siteverify không kết nối được (fail-open; các lớp giới hạn vẫn áp dụng)
                </label>
            </div>

            <h3 style="margin-top:18px;">Lượt bị chặn (7 ngày gần nhất)</h3>
            <?php if (empty($stats)): ?>
                <p class="description">Chưa có dữ liệu.</p>
            <?php else: ?>
                <table class="widefat striped" style="max-width:640px;">
                    <thead><tr><th>Ngày</th><th>Hành vi : lý do</th><th>Số lần</th></tr></thead>
                    <tbody>
                    <?php foreach (array_reverse($stats, true) as $day => $items): foreach ($items as $k => $count): ?>
                        <tr><td><?php echo esc_html($day); ?></td><td><?php echo esc_html($k); ?></td><td><?php echo esc_html($count); ?></td></tr>
                    <?php endforeach; endforeach; ?>
                    </tbody>
                </table>
                <p class="description">Chi tiết đầy đủ trong WooCommerce → Status → Logs, nguồn <code>mbq-antiabuse</code>.</p>
            <?php endif; ?>
        </div>
        <?php
    }


    public function allow_popup_register_callback() {
        $val = get_option('mbq_allow_popup_register', 'respect_wp');
        printf(
            '<label class="mbq-admin__label" for="mbq_allow_popup_register">Đăng ký tài khoản qua popup</label>
            <select id="mbq_allow_popup_register" name="mbq_allow_popup_register">
                <option value="respect_wp"%s>Theo cài đặt WordPress (Membership)</option>
                <option value="always"%s>Luôn cho phép</option>
            </select>
            <p class="mbq-admin__hint">Chế độ "Theo cài đặt WordPress": popup chỉ cho phép tạo tài khoản khi site bật <em>Anyone can register</em>. Chọn "Luôn cho phép" nếu muốn khách luôn đăng ký được qua popup.</p>',
            selected($val, 'respect_wp', false),
            selected($val, 'always', false)
        );
    }

    public function api_url_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_api_url">API URL</label>
            <input type="url" id="mbq_api_url" name="mbq_api_url" value="%s" placeholder="http://localhost:8000" />
            <p class="mbq-admin__hint">URL FastAPI backend của Telegram Bot.</p>',
            esc_attr(get_option('mbq_api_url', 'http://localhost:8000'))
        );
    }

    public function api_key_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_api_key">API Key</label>
            <input type="password" id="mbq_api_key" name="mbq_api_key" value="%s" autocomplete="off" />
            <p class="mbq-admin__hint">Khóa xác thực khi website gọi API bot.</p>',
            esc_attr(get_option('mbq_api_key', ''))
        );
    }

    public function bot_username_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_bot_username">Telegram Bot Username</label>
            <input type="text" id="mbq_bot_username" name="mbq_bot_username" value="%s" placeholder="e.g. MuaBanQuyen_bot" />
            <p class="mbq-admin__hint">Không gõ @ — dùng cho link t.me và nút Mua nhanh qua bot Telegram.</p>',
            esc_attr(get_option('mbq_bot_username', 'TestMBQ_bot'))
        );
    }

    public function facebook_link_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_facebook_link">Facebook Inbox Link</label>
            <input type="url" id="mbq_facebook_link" name="mbq_facebook_link" value="%s" placeholder="https://m.me/..." />
            <p class="mbq-admin__hint">Link Messenger cho nút buybox và fallback khi lỗi/hết hàng.</p>',
            esc_attr(get_option('mbq_facebook_link', 'https://m.me/muabanquyen.software'))
        );
    }

    public function turnstile_site_key_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_turnstile_site_key">Cloudflare Turnstile Site Key</label>
            <input type="text" id="mbq_turnstile_site_key" name="mbq_turnstile_site_key" value="%s" placeholder="0x4AAAAAA..." />
            <p class="mbq-admin__hint">Để trống nếu không dùng captcha Turnstile.</p>',
            esc_attr(get_option('mbq_turnstile_site_key', ''))
        );
    }

    public function show_telegram_buy_btn_callback() {
        $val = get_option('mbq_show_telegram_buy_btn', 'yes');
        echo '<input type="hidden" name="mbq_show_telegram_buy_btn" value="no" />';
        printf(
            '<label class="mbq-admin__toggle">
                <input type="checkbox" id="mbq_show_telegram_buy_btn" name="mbq_show_telegram_buy_btn" value="yes" %s />
                <span class="mbq-admin__toggle-text">
                    <strong>Hiện nút &ldquo;Mua nhanh qua bot Telegram&rdquo;</strong>
                    <span>Nút xanh trong buybox trang sản phẩm (.mbq-buy-telegram-btn). Không ảnh hưởng popup ưu đãi.</span>
                </span>
            </label>',
            checked($val, 'yes', false)
        );
    }

    public function show_facebook_buy_btn_callback() {
        $val = get_option('mbq_show_facebook_buy_btn', 'yes');
        echo '<input type="hidden" name="mbq_show_facebook_buy_btn" value="no" />';
        printf(
            '<label class="mbq-admin__toggle">
                <input type="checkbox" id="mbq_show_facebook_buy_btn" name="mbq_show_facebook_buy_btn" value="yes" %s />
                <span class="mbq-admin__toggle-text">
                    <strong>Hiện nút &ldquo;Đặt hàng qua inbox Facebook&rdquo;</strong>
                    <span>Nút xanh Facebook trong buybox trang sản phẩm (.mbq-buy-facebook-btn).</span>
                </span>
            </label>',
            checked($val, 'yes', false)
        );
    }

    public function email_created_callback() {
        $this->render_email_row(
            'created',
            'mbq_enable_order_created_email',
            'Email đơn hàng chờ thanh toán',
            'Gửi email khi khách tạo đơn và đang chờ thanh toán.'
        );
    }

    public function email_delivered_callback() {
        $this->render_email_row(
            'delivered',
            'mbq_enable_order_delivered_email',
            'Email đơn hàng thành công',
            'Gửi email khi thanh toán xong, kèm link nhận hàng.'
        );
    }

    private function render_email_row($type, $option_name, $title, $desc) {
        $val = get_option($option_name, 'yes');
        echo '<input type="hidden" name="' . esc_attr($option_name) . '" value="no" />';
        echo '<div class="mbq-admin__email-row">';
        echo '<div class="mbq-admin__email-main">';
        printf(
            '<label class="mbq-admin__email-check" for="%1$s"><input type="checkbox" id="%1$s" name="%1$s" value="yes" %2$s /></label>',
            esc_attr($option_name),
            checked($val, 'yes', false)
        );
        printf(
            '<button type="button" class="mbq-admin__email-open" data-email-type="%1$s" data-email-title="%2$s">'
            . '<strong>%3$s</strong>'
            . '<span>%4$s</span>'
            . '</button>',
            esc_attr($type),
            esc_attr($title),
            esc_html($title),
            esc_html($desc)
        );
        echo '</div>';
        printf(
            '<button type="button" class="button mbq-admin__email-test" data-email-type="%s">Test</button>',
            esc_attr($type)
        );
        echo '</div>';
    }

    /* ==========================================================================
       POPUP SETTINGS CALLBACKS (REDESIGNED)
       ========================================================================== */

    public static function get_default_benefits() {
        return [
            ['icon' => '🎉', 'text' => 'Thưởng nạp ví 10%'],
            ['icon' => '🎟️', 'text' => 'Cào thẻ voucher sau khi mua hàng'],
            ['icon' => '💸', 'text' => 'Voucher 5K, 10K, 20K'],
            ['icon' => '🔥', 'text' => 'Giảm giá lên đến 20%'],
        ];
    }

    public static function get_popup_benefits() {
        $raw = get_option('mbq_popup_benefits', '');
        if (!empty($raw)) {
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($decoded) && !empty($decoded)) {
                $cleaned = [];
                foreach ($decoded as $item) {
                    if (is_array($item) && !empty($item['text'])) {
                        $cleaned[] = [
                            'icon' => sanitize_text_field($item['icon'] ?? '✓'),
                            'text' => sanitize_text_field($item['text']),
                        ];
                    }
                }
                if (!empty($cleaned)) {
                    return $cleaned;
                }
            }
        }
        return self::get_default_benefits();
    }

    public function popup_enabled_callback() {
        $val = get_option('mbq_popup_enabled', 'yes');
        echo '<input type="hidden" name="mbq_popup_enabled" value="no" />';
        printf(
            '<label class="mbq-admin__toggle">
                <input type="checkbox" id="mbq_popup_enabled" name="mbq_popup_enabled" value="yes" %s />
                <span class="mbq-admin__toggle-text">
                    <strong>Bật popup quảng bá Telegram</strong>
                    <span>Hiển thị popup góc màn hình với thiết kế hiện đại, gọn gàng trên website.</span>
                </span>
            </label>',
            checked($val, 'yes', false)
        );
    }

    public function popup_position_callback() {
        $val = get_option('mbq_popup_position', 'bottom-left');
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_position">Vị trí hiển thị</label>
            <select id="mbq_popup_position" name="mbq_popup_position" class="mbq-admin__select">
                <option value="bottom-left"%s>Góc dưới bên trái (Khuyên dùng)</option>
                <option value="bottom-right"%s>Góc dưới bên phải</option>
            </select>
            <p class="mbq-admin__hint">Góc trái tránh đè lên các nút chat (Messenger, Zalo) ở góc phải.</p>',
            selected($val, 'bottom-left', false),
            selected($val, 'bottom-right', false)
        );
    }

    public function popup_delay_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_delay">Thời gian chờ</label>
            <div class="mbq-input-suffix">
                <input type="number" id="mbq_popup_delay" name="mbq_popup_delay" value="%s" min="0" max="600" />
                <span>giây</span>
            </div>
            <p class="mbq-admin__hint">Thời gian đợi trước khi popup hiện lên.</p>',
            esc_attr(get_option('mbq_popup_delay', '5'))
        );
    }

    public function popup_max_width_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_max_width">Độ rộng tối đa</label>
            <div class="mbq-input-suffix">
                <input type="number" id="mbq_popup_max_width" name="mbq_popup_max_width" value="%s" min="280" max="520" step="10" />
                <span>px</span>
            </div>
            <p class="mbq-admin__hint">Khuyên dùng: 340 - 380px cho desktop.</p>',
            esc_attr(get_option('mbq_popup_max_width', '360'))
        );
    }

    public function popup_icon_callback() {
        printf(
            '<div class="mbq-field-icon-wrap">
                <label class="mbq-admin__label" for="mbq_popup_icon">Icon</label>
                <input type="text" id="mbq_popup_icon" name="mbq_popup_icon" value="%s" placeholder="🎁" class="mbq-input-icon" maxlength="8" />
            </div>',
            esc_attr(get_option('mbq_popup_icon', '🎁'))
        );
    }

    public function popup_title_callback() {
        printf(
            '<div class="mbq-field-title-wrap">
                <label class="mbq-admin__label" for="mbq_popup_title">Tiêu đề popup</label>
                <input type="text" id="mbq_popup_title" name="mbq_popup_title" value="%s" placeholder="Mua hàng qua Telegram Bot" />
            </div>',
            esc_attr(get_option('mbq_popup_title', 'Mua hàng qua Telegram Bot'))
        );
    }

    public function popup_desc_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_desc">Mô tả ngắn</label>
            <textarea id="mbq_popup_desc" name="mbq_popup_desc" rows="2" placeholder="Tự động 24/7, nhận hàng ngay sau khi thanh toán.">%s</textarea>
            <p class="mbq-admin__hint">Khuyên dùng 1 - 2 dòng ngắn gọn để popup không bị cao.</p>',
            esc_textarea(get_option('mbq_popup_desc', 'Tự động 24/7, nhận hàng ngay sau khi thanh toán.'))
        );
    }

    public function popup_benefits_callback() {
        $benefits = self::get_popup_benefits();
        $json_val = wp_json_encode($benefits);
        ?>
        <label class="mbq-admin__label">Danh sách ưu đãi (Benefits Repeater)</label>
        <p class="mbq-admin__hint" style="margin-bottom: 8px;">Nhập các ưu đãi nổi bật dạng gạch đầu dòng gọn gàng. Có thể thêm, xóa, đổi icon và kéo thả sắp xếp.</p>
        
        <input type="hidden" id="mbq_popup_benefits" name="mbq_popup_benefits" value="<?php echo esc_attr($json_val); ?>" />
        
        <div class="mbq-benefits-repeater" id="mbqBenefitsRepeater">
            <div class="mbq-benefits-list" id="mbqBenefitsList">
                <?php foreach ($benefits as $index => $b): ?>
                    <div class="mbq-benefit-row" data-index="<?php echo esc_attr($index); ?>">
                        <span class="mbq-benefit-handle" title="Kéo để sắp xếp">☰</span>
                        <input type="text" class="mbq-benefit-icon" value="<?php echo esc_attr($b['icon'] ?? '✓'); ?>" placeholder="Icon" maxlength="8" />
                        <input type="text" class="mbq-benefit-text" value="<?php echo esc_attr($b['text'] ?? ''); ?>" placeholder="Nội dung ưu đãi..." />
                        <button type="button" class="mbq-benefit-del" title="Xóa ưu đãi">&times;</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="button mbq-btn-add-benefit" id="mbqAddBenefitBtn">
                <span class="dashicons dashicons-plus-alt2"></span> Thêm ưu đãi
            </button>
        </div>
        <?php
    }

    public function popup_btn_text_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_btn_text">Chữ trên nút CTA</label>
            <input type="text" id="mbq_popup_btn_text" name="mbq_popup_btn_text" value="%s" placeholder="Mua qua Telegram" />',
            esc_attr(get_option('mbq_popup_btn_text', 'Mua qua Telegram'))
        );
    }

    public function popup_cta_url_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_cta_url">Link đích tùy chỉnh (Tùy chọn)</label>
            <input type="url" id="mbq_popup_cta_url" name="mbq_popup_cta_url" value="%s" placeholder="Mặc định tự động theo bot Telegram" />
            <p class="mbq-admin__hint">Để trống để tự động dẫn tới Bot Telegram tương ứng với sản phẩm đang xem.</p>',
            esc_attr(get_option('mbq_popup_cta_url', ''))
        );
    }

    public function popup_cta_newtab_callback() {
        $val = get_option('mbq_popup_cta_newtab', 'yes');
        echo '<input type="hidden" name="mbq_popup_cta_newtab" value="no" />';
        printf(
            '<label class="mbq-admin__toggle" style="margin-top: 10px;">
                <input type="checkbox" id="mbq_popup_cta_newtab" name="mbq_popup_cta_newtab" value="yes" %s />
                <span class="mbq-admin__toggle-text">
                    <strong>Mở link trong tab mới (_blank)</strong>
                    <span>Khách bấm nút sẽ mở Telegram trong tab mới, giữ nguyên trang web hiện tại.</span>
                </span>
            </label>',
            checked($val, 'yes', false)
        );
    }

    public function popup_dismiss_duration_callback() {
        $val = get_option('mbq_popup_dismiss_duration', '1d');
        $options = [
            'session' => 'Đến khi đóng trình duyệt (Browser session)',
            '30m'     => '30 phút',
            '6h'      => '6 giờ',
            '1d'      => '1 ngày (Khuyên dùng)',
            '3d'      => '3 ngày',
            '7d'      => '7 ngày',
        ];
        echo '<label class="mbq-admin__label" for="mbq_popup_dismiss_duration">Ẩn popup sau khi khách bấm đóng (✕)</label>';
        echo '<select id="mbq_popup_dismiss_duration" name="mbq_popup_dismiss_duration" class="mbq-admin__select" style="max-width: 320px;">';
        foreach ($options as $k => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($k), selected($val, $k, false), esc_html($label));
        }
        echo '</select>';
        echo '<p class="mbq-admin__hint">Lưu thời gian đóng vào trình duyệt của khách (localStorage). Popup sẽ không hiện lại làm phiền khi khách chuyển trang trong thời gian này.</p>';
    }

    public function popup_pages_callback() {
        $val = get_option('mbq_popup_pages', 'all');
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_pages">Nơi hiển thị popup</label>
            <select id="mbq_popup_pages" name="mbq_popup_pages" class="mbq-admin__select" style="max-width: 320px;">
                <option value="all"%s>Toàn bộ trang web (Toàn site)</option>
                <option value="woocommerce"%s>Chỉ trang WooCommerce (Shop, Sản phẩm, Giỏ hàng, Đặt hàng)</option>
            </select>
            <p class="mbq-admin__hint">Chọn phạm vi trang mà bạn muốn kích hoạt popup quảng bá Telegram.</p>',
            selected($val, 'all', false),
            selected($val, 'woocommerce', false)
        );
    }

    /* ==========================================================================
       CHAT WIDGET CALLBACKS
       ========================================================================== */

    public static function get_chat_buttons() {
        $raw = get_option('mbq_chat_buttons', '');
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        return is_array($decoded) ? $decoded : [];
    }

    public function chat_enabled_callback() {
        $val = get_option('mbq_chat_enabled', 'no');
        echo '<input type="hidden" name="mbq_chat_enabled" value="no" />';
        printf(
            '<label class="mbq-admin__toggle">
                <input type="checkbox" id="mbq_chat_enabled" name="mbq_chat_enabled" value="yes" %s />
                <span class="mbq-admin__toggle-text">
                    <strong>Bật nút liên hệ nổi</strong>
                    <span>Hiển thị khối nút liên hệ ở góc màn hình trên toàn bộ trang khách truy cập.</span>
                </span>
            </label>',
            checked($val, 'yes', false)
        );
    }

    public function chat_skin_callback() {
        $val = get_option('mbq_chat_skin', 'default');
        echo '<label class="mbq-admin__label" for="mbq_chat_skin">Kiểu hiển thị</label>';
        echo '<select id="mbq_chat_skin" name="mbq_chat_skin" class="mbq-admin__select">';
        foreach (MBQ_Chat::SKINS as $key => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($key), selected($val, $key, false), esc_html($label));
        }
        echo '</select>';
        echo '<p class="mbq-admin__hint">Kiểu <em>Nút tròn</em> gom mọi kênh vào một nút, phù hợp khi có từ 3 kênh trở lên.</p>';
    }

    public function chat_main_icon_callback() {
        $val = get_option('mbq_chat_main_icon', 'main_default');
        $options = [
            'main_default' => 'Icon liên hệ (mặc định)',
            'main_2'       => 'Icon bong bóng chat',
            'main_3'       => 'Icon tai nghe hỗ trợ',
            'main_4'       => 'Icon tổng đài',
            'main_5'       => 'Icon 4 chấm',
        ];
        echo '<label class="mbq-admin__label" for="mbq_chat_main_icon">Icon nút chính</label>';
        echo '<select id="mbq_chat_main_icon" name="mbq_chat_main_icon" class="mbq-admin__select">';
        foreach ($options as $key => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($key), selected($val, $key, false), esc_html($label));
        }
        echo '</select>';
        echo '<p class="mbq-admin__hint">Chỉ áp dụng cho kiểu <em>Nút tròn</em>.</p>';
    }

    public function chat_position_callback() {
        $val = get_option('mbq_chat_position', 'left');
        printf(
            '<label class="mbq-admin__label" for="mbq_chat_position">Vị trí</label>
            <select id="mbq_chat_position" name="mbq_chat_position" class="mbq-admin__select">
                <option value="left"%s>Góc dưới bên trái</option>
                <option value="right"%s>Góc dưới bên phải</option>
            </select>
            <p class="mbq-admin__hint">Chọn phía đối diện với popup quảng bá để hai khối không đè lên nhau.</p>',
            selected($val, 'left', false),
            selected($val, 'right', false)
        );
    }

    public function chat_offset_callback($option, $label, $unit, $default) {
        printf(
            '<label class="mbq-admin__label" for="%1$s">%2$s</label>
            <div class="mbq-input-suffix">
                <input type="number" id="%1$s" name="%1$s" value="%3$s" min="0" max="300" />
                <span>%4$s</span>
            </div>',
            esc_attr($option),
            esc_html($label),
            esc_attr(get_option($option, (string) $default)),
            esc_html($unit)
        );
    }

    public function chat_opacity_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_chat_opacity">Độ trong suốt</label>
            <div class="mbq-input-suffix">
                <input type="number" id="mbq_chat_opacity" name="mbq_chat_opacity" value="%s" min="0.1" max="1" step="0.05" />
                <span>0.1 - 1</span>
            </div>
            <p class="mbq-admin__hint">1 là đậm hoàn toàn; giá trị nhỏ giúp nút chìm vào nền hơn.</p>',
            esc_attr(get_option('mbq_chat_opacity', '1'))
        );
    }

    public function chat_radius_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_chat_radius">Bo góc</label>
            <div class="mbq-input-suffix">
                <input type="number" id="mbq_chat_radius" name="mbq_chat_radius" value="%s" min="0" max="50" />
                <span>px</span>
            </div>',
            esc_attr(get_option('mbq_chat_radius', '50'))
        );
    }

    public function chat_color_callback($option, $label, $default) {
        $val = get_option($option, $default);
        printf(
            '<label class="mbq-admin__label" for="%1$s">%2$s</label>
            <input type="text" id="%1$s" name="%1$s" value="%3$s" class="mbq-input-color" placeholder="#4caf50" maxlength="7" />',
            esc_attr($option),
            esc_html($label),
            esc_attr($val)
        );
        if ($option === 'mbq_chat_icon_color') {
            echo '<p class="mbq-admin__hint">Để trống để giữ màu thương hiệu mặc định của từng kênh (Zalo xanh, Messenger xanh dương…).</p>';
        }
    }

    public function chat_newtab_callback() {
        $val = get_option('mbq_chat_newtab', 'yes');
        echo '<input type="hidden" name="mbq_chat_newtab" value="no" />';
        printf(
            '<label class="mbq-admin__toggle">
                <input type="checkbox" id="mbq_chat_newtab" name="mbq_chat_newtab" value="yes" %s />
                <span class="mbq-admin__toggle-text">
                    <strong>Mở kênh liên hệ trong tab mới</strong>
                    <span>Khách bấm nút sẽ mở Zalo/Messenger… ở tab mới, giữ nguyên trang web.</span>
                </span>
            </label>',
            checked($val, 'yes', false)
        );
    }

    public function chat_hide_on_scroll_callback() {
        $val = get_option('mbq_chat_hide_on_scroll', 'no');
        echo '<input type="hidden" name="mbq_chat_hide_on_scroll" value="no" />';
        printf(
            '<label class="mbq-admin__toggle">
                <input type="checkbox" id="mbq_chat_hide_on_scroll" name="mbq_chat_hide_on_scroll" value="yes" %s />
                <span class="mbq-admin__toggle-text">
                    <strong>Ẩn nút khi cuộn xuống</strong>
                    <span>Nút trượt ra khỏi màn hình lúc khách cuộn xuống, hiện lại khi cuộn lên.</span>
                </span>
            </label>',
            checked($val, 'yes', false)
        );
    }

    public function chat_buttons_callback() {
        $buttons = self::get_chat_buttons();
        $json_val = wp_json_encode($buttons);
        ?>
        <p class="mbq-admin__hint">
            Mỗi dòng là một kênh. Với <strong>Custom</strong> và <strong>Maps</strong> hãy nhập link đầy đủ;
            các kênh còn lại chỉ cần nhập ID hoặc số điện thoại. Kéo ☰ để đổi thứ tự hiển thị.
        </p>

        <input type="hidden" id="mbq_chat_buttons" name="mbq_chat_buttons" value="<?php echo esc_attr($json_val); ?>" />

        <div class="mbq-benefits-repeater" id="mbqChatRepeater">
            <p class="mbq-chat-empty" id="mbqChatEmpty"<?php echo empty($buttons) ? '' : ' hidden'; ?>>
                Chưa có kênh liên hệ nào. Bấm <strong>Thêm kênh liên hệ</strong> để tạo kênh đầu tiên.
            </p>
            <div class="mbq-benefits-list" id="mbqChatList">
                <?php foreach ($buttons as $index => $button): ?>
                    <?php $row_type = $button['type'] ?? 'custom'; ?>
                    <div class="mbq-benefit-row mbq-chat-row<?php echo $row_type === 'custom' ? ' is-custom' : ''; ?>" data-index="<?php echo esc_attr($index); ?>">
                        <span class="mbq-benefit-handle" title="Kéo để sắp xếp">☰</span>
                        <select class="mbq-chat-type">
                            <?php foreach (MBQ_Chat::CONTACT_TYPES as $key => $label): ?>
                                <option value="<?php echo esc_attr($key); ?>"<?php selected($button['type'] ?? 'custom', $key); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" class="mbq-chat-text" value="<?php echo esc_attr($button['text'] ?? ''); ?>" placeholder="Tên hiển thị (VD: Chat Zalo)" />
                        <input type="text" class="mbq-chat-value" value="<?php echo esc_attr($button['value'] ?? ''); ?>" placeholder="ID / SĐT / Link" />
                        <textarea class="mbq-chat-icon" rows="2" placeholder="Dán mã SVG icon (chỉ dùng cho Custom)"><?php echo esc_textarea($button['icon'] ?? ''); ?></textarea>
                        <button type="button" class="mbq-benefit-del" title="Xóa kênh">&times;</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="mbq-btn-add-benefit" id="mbqAddChatBtn">
                <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> Thêm kênh liên hệ
            </button>
        </div>

        <?php // Source of truth for newly added rows, including on an empty list. ?>
        <template id="mbqChatTypeTemplate">
            <?php foreach (MBQ_Chat::CONTACT_TYPES as $key => $label): ?>
                <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </template>
        <?php
    }
}
