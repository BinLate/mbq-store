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
                '{sotien}' => 'Số tiền',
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
                            <h2 class="mbq-admin__panel-title">Popup quảng bá Telegram</h2>
                            <p class="mbq-admin__panel-desc">Popup góc màn hình — khác với nút Telegram trong buybox sản phẩm.</p>
                            <div class="mbq-admin__fields">
                                <?php $this->render_field('mbq_popup_enabled'); ?>
                                <?php $this->render_field('mbq_popup_delay'); ?>
                                <?php $this->render_field('mbq_popup_icon'); ?>
                                <?php $this->render_field('mbq_popup_title'); ?>
                                <?php $this->render_field('mbq_popup_desc'); ?>
                                <?php $this->render_field('mbq_popup_content'); ?>
                                <?php $this->render_field('mbq_popup_btn_text'); ?>
                            </div>
                        </section>
                    </div>

                    <div class="mbq-admin__footer">
                        <span class="mbq-admin__note">Thay đổi có hiệu lực ngay sau khi lưu.</span>
                        <div class="mbq-admin__submit">
                            <?php submit_button('Lưu cài đặt', 'primary', 'submit', false); ?>
                        </div>
                    </div>
                </form>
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
        echo '<div class="mbq-admin__field">';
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
            case 'mbq_enable_order_created_email':
                $this->email_created_callback();
                break;
            case 'mbq_enable_order_delivered_email':
                $this->email_delivered_callback();
                break;
            case 'mbq_popup_enabled':
                $this->popup_enabled_callback();
                break;
            case 'mbq_popup_delay':
                $this->popup_delay_callback();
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
            case 'mbq_popup_content':
                $this->popup_content_editor_callback();
                break;
            case 'mbq_popup_btn_text':
                $this->popup_btn_text_callback();
                break;
            case 'mbq_allow_popup_register':
                $this->allow_popup_register_callback();
                break;
        }
        echo '</div>';
    }

    public function page_init() {
        $options = [
            // option name => sanitizer method
            'mbq_api_url'                      => 'sanitize_api_url',
            'mbq_api_key'                      => 'sanitize_plain_text',
            'mbq_bot_username'                 => 'sanitize_bot_username',
            'mbq_facebook_link'                => 'sanitize_url_field',
            'mbq_turnstile_site_key'           => 'sanitize_plain_text',
            'mbq_show_telegram_buy_btn'        => 'sanitize_yes_no',
            'mbq_show_facebook_buy_btn'        => 'sanitize_yes_no',
            'mbq_enable_order_created_email'   => 'sanitize_yes_no',
            'mbq_enable_order_delivered_email' => 'sanitize_yes_no',
            'mbq_popup_enabled'                => 'sanitize_yes_no',
            'mbq_popup_delay'                  => 'sanitize_popup_delay',
            'mbq_popup_icon'                   => 'sanitize_popup_icon',
            'mbq_popup_title'                  => 'sanitize_plain_text',
            'mbq_popup_desc'                   => 'sanitize_textarea',
            'mbq_popup_content'                => 'sanitize_popup_content',
            'mbq_popup_btn_text'               => 'sanitize_plain_text',
            'mbq_allow_popup_register'         => 'sanitize_register_mode',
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

    public function sanitize_popup_delay($value) {
        $delay = absint($value);
        return (string) min($delay, 600);
    }

    public function sanitize_popup_icon($value) {
        $icon = sanitize_text_field((string) $value);
        return function_exists('mb_substr') ? mb_substr($icon, 0, 16) : substr($icon, 0, 64);
    }

    public function sanitize_popup_content($value) {
        return wp_kses_post((string) $value);
    }

    public function sanitize_register_mode($value) {
        return in_array($value, ['respect_wp', 'always'], true) ? $value : 'respect_wp';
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

    public function popup_enabled_callback() {
        $val = get_option('mbq_popup_enabled', 'yes');
        echo '<input type="hidden" name="mbq_popup_enabled" value="no" />';
        printf(
            '<label class="mbq-admin__toggle">
                <input type="checkbox" id="mbq_popup_enabled" name="mbq_popup_enabled" value="yes" %s />
                <span class="mbq-admin__toggle-text">
                    <strong>Bật popup quảng bá Telegram</strong>
                    <span>Hiển thị popup góc màn hình trên frontend.</span>
                </span>
            </label>',
            checked($val, 'yes', false)
        );
    }

    public function popup_delay_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_delay">Thời gian chờ (giây)</label>
            <input type="number" id="mbq_popup_delay" name="mbq_popup_delay" value="%s" min="0" style="max-width:120px;" />
            <p class="mbq-admin__hint">Số giây chờ trước khi popup xuất hiện.</p>',
            esc_attr(get_option('mbq_popup_delay', '5'))
        );
    }

    public function popup_icon_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_icon">Icon popup</label>
            <input type="text" id="mbq_popup_icon" name="mbq_popup_icon" value="%s" placeholder="🎁" style="max-width:120px;" />',
            esc_attr(get_option('mbq_popup_icon', '🎁'))
        );
    }

    public function popup_title_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_title">Tiêu đề popup</label>
            <input type="text" id="mbq_popup_title" name="mbq_popup_title" value="%s" placeholder="Mua hàng qua Telegram Bot" />',
            esc_attr(get_option('mbq_popup_title', 'Mua hàng qua Telegram Bot'))
        );
    }

    public function popup_desc_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_desc">Mô tả popup</label>
            <textarea id="mbq_popup_desc" name="mbq_popup_desc" rows="3">%s</textarea>',
            esc_textarea(get_option('mbq_popup_desc', 'Nhận nhiều khuyến mãi hấp dẫn khi mua hàng qua bot Telegram.'))
        );
    }

    public function popup_content_editor_callback() {
        $default = '<ul class="popup-offers">' . MBQ_Telegram_Link::default_popup_offers_html() . '</ul>';
        $content = get_option('mbq_popup_content', $default);
        if ($content && stripos($content, '<ul') === false && stripos($content, '<li') !== false) {
            $content = '<ul class="popup-offers">' . $content . '</ul>';
        }

        echo '<label class="mbq-admin__label" for="mbq_popup_content_editor">Nội dung danh sách ưu đãi (HTML)</label>';
        echo '<div class="mbq-admin__editor">';
        wp_editor(
            $content,
            'mbq_popup_content_editor',
            [
                'textarea_name' => 'mbq_popup_content',
                'textarea_rows' => 10,
                'media_buttons' => false,
                'teeny' => false,
                'quicktags' => true,
                'tinymce' => true,
                'editor_height' => 260,
            ]
        );
        echo '<p class="mbq-admin__hint">Dùng cho popup góc màn hình — không phải nút buybox sản phẩm.</p>';
        echo '</div>';
    }

    public function popup_btn_text_callback() {
        printf(
            '<label class="mbq-admin__label" for="mbq_popup_btn_text">Chữ trên nút popup</label>
            <input type="text" id="mbq_popup_btn_text" name="mbq_popup_btn_text" value="%s" placeholder="Mở Telegram Bot" />',
            esc_attr(get_option('mbq_popup_btn_text', 'Mở Telegram Bot'))
        );
    }
}
