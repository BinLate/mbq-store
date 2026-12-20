<?php
if (!defined('ABSPATH')) exit;

/** Admin controls and lifecycle for the narrowly scoped wf503 presentation. */
class MBQ_Wordfence_Override {
    const ENABLED = 'mbq_wordfence_override_enabled';
    const RESULT = 'mbq_wordfence_override_result';

    public static function init() {
        add_action('mbq_store_settings_tabs', [__CLASS__, 'tab']);
        add_action('mbq_store_settings_after_form', [__CLASS__, 'panel']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('admin_post_mbq_wordfence_override', [__CLASS__, 'save']);
        add_action('wp_ajax_mbq_wordfence_design_preview', [__CLASS__, 'preview']);
        add_filter('upgrader_pre_install', [__CLASS__, 'before_update'], 1, 2);
        add_action('upgrader_process_complete', [__CLASS__, 'after_update'], 20, 2);
        add_action('admin_notices', [__CLASS__, 'notice']);
    }

    public static function assets($hook) {
        if ($hook !== 'toplevel_page_mbq-store' || !current_user_can('manage_options')) return;
        wp_enqueue_media();
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_style('mbq-wordfence-admin', MBQ_STORE_URL . 'assets/css/mbq-wordfence-admin.css', ['mbq-admin-css', 'wp-color-picker'], mbq_store_asset_version('assets/css/mbq-wordfence-admin.css'));
        wp_enqueue_script('mbq-wordfence-admin', MBQ_STORE_URL . 'assets/js/mbq-wordfence-admin.js', ['jquery', 'wp-color-picker', 'mbq-admin-js'], mbq_store_asset_version('assets/js/mbq-wordfence-admin.js'), true);
        wp_localize_script('mbq-wordfence-admin', 'mbqWordfenceDesign', ['url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('mbq_wordfence_design_preview')]);
    }

    public static function tab() {
        echo '<button type="button" class="mbq-admin__tab" data-tab="wordfence" role="tab" aria-selected="false">Wordfence</button>';
    }

    private static function remember($result) {
        update_option(self::RESULT, $result, false);
        return $result;
    }

    public static function activate() {
        if (get_option(self::ENABLED) === 'yes') {
            self::remember(MBQ_Wordfence_Override_Engine::apply());
        }
    }

    public static function deactivate() {
        update_option(self::ENABLED, 'no', false);
        if (!MBQ_Wordfence_Override_Engine::has_managed_receipts()) return;
        $result = self::remember(MBQ_Wordfence_Override_Engine::restore());
        if (empty($result['ok']) || !in_array($result['state'] ?? '', ['original', 'absent'], true)) {
            // Keep the updater guard/recovery module loaded until restore succeeds.
            wp_die('Chưa thể vô hiệu hóa MBQ Store vì file Wordfence chưa được khôi phục an toàn. Kiểm tra tab Wordfence hoặc khôi phục template Wordfence gốc đã xác minh rồi thử lại.');
        }
    }

    public static function after_update($upgrader, $info) {
        MBQ_Wordfence_Override_Engine::end_update();
        if (!is_array($info) || ($info['type'] ?? '') !== 'plugin' || ($info['action'] ?? '') !== 'update'
            || get_option(self::ENABLED) !== 'yes') return;
        $plugins = isset($info['plugins']) && is_array($info['plugins']) ? $info['plugins'] : [$info['plugin'] ?? ''];
        if (!in_array('wordfence/wordfence.php', $plugins, true)
            && !in_array(plugin_basename(MBQ_STORE_DIR . 'mbq-store.php'), $plugins, true)) return;
        self::remember(MBQ_Wordfence_Override_Engine::apply());
    }

    public static function before_update($response, $info) {
        if (is_wp_error($response) || !is_array($info)) return $response;
        $plugin = $info['plugin'] ?? '';
        if (!in_array($plugin, ['wordfence/wordfence.php', plugin_basename(MBQ_STORE_DIR . 'mbq-store.php')], true)) return $response;
        if (!MBQ_Wordfence_Override_Engine::begin_update(true)) {
            // Never impede a security update for an unused integration on a
            // filesystem where neither this updater guard nor Apply can lock.
            // Contention still means a real mutation may be in flight.
            if (get_option(self::ENABLED) !== 'yes' && !MBQ_Wordfence_Override_Engine::has_managed_receipts()
                && MBQ_Wordfence_Override_Engine::last_lock_failure() === 'unavailable') return $response;
            return new WP_Error('mbq_wordfence_busy', 'Đang áp dụng hoặc khôi phục giao diện Wordfence. Vui lòng thử cập nhật lại sau.');
        }
        return $response;
    }

    public static function save() {
        if (!current_user_can('manage_options')) wp_die('Không có quyền thực hiện thao tác.', '', ['response' => 403]);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Phương thức không hợp lệ.', '', ['response' => 405]);
        check_admin_referer('mbq_wordfence_override');
        if (function_exists('is_multisite') && is_multisite()) wp_die('Tính năng ghi template hiện chỉ hỗ trợ WordPress single-site.', '', ['response' => 403]);
        $mode = isset($_POST['mode']) && is_string($_POST['mode']) ? $_POST['mode'] : '';
        if ($mode === 'save_design' || $mode === 'reset_design') {
            if ($mode === 'save_design') {
                if (!isset($_POST['mbq_wf_design']) || !is_array($_POST['mbq_wf_design'])) wp_die('Cấu hình không hợp lệ.', '', ['response' => 400]);
                $settings = MBQ_Wordfence_Design::sanitize(wp_unslash($_POST['mbq_wf_design']));
                if (!self::valid_image_choices($_POST['mbq_wf_design'], $settings)) wp_die('Ảnh không hợp lệ. Chọn ảnh raster trong Media Library, cùng website và không quá 256 KB.', '', ['response' => 400]);
                update_option(MBQ_Wordfence_Design::OPTION, $settings, false);
                if (get_option(MBQ_Wordfence_Design::OPTION) !== $settings) wp_die('Không lưu được cấu hình.', '', ['response' => 500]);
            } else {
                delete_option(MBQ_Wordfence_Design::OPTION);
                $absent = new stdClass();
                if (get_option(MBQ_Wordfence_Design::OPTION, $absent) !== $absent) wp_die('Không khôi phục được cấu hình mặc định.', '', ['response' => 500]);
            }
            if (get_option(self::ENABLED) === 'yes') {
                $result = MBQ_Wordfence_Override_Engine::apply();
                $result['message'] = !empty($result['managed']) ? 'Đã lưu và áp dụng cấu hình lên trang Wordfence.' : 'Đã lưu cấu hình nhưng chưa áp dụng: ' . $result['message'];
            } else {
                $result = ['ok' => true, 'managed' => false, 'state' => 'saved', 'message' => 'Đã lưu cấu hình. Bật giao diện để áp dụng lên trang Wordfence thật.'];
            }
        } elseif ($mode === 'enable' || $mode === 'reapply') {
            $result = MBQ_Wordfence_Override_Engine::apply();
            if (!empty($result['managed'])) update_option(self::ENABLED, 'yes', false);
        } elseif ($mode === 'disable') {
            // Stop automatic reapplication even if a read-only filesystem prevents restore.
            update_option(self::ENABLED, 'no', false);
            $result = MBQ_Wordfence_Override_Engine::has_managed_receipts()
                ? MBQ_Wordfence_Override_Engine::restore()
                : ['ok' => true, 'state' => 'unmanaged', 'managed' => false, 'message' => 'Đã tắt tự động áp dụng. Không có file do MBQ quản lý cần khôi phục.'];
        } else {
            wp_die('Thao tác không hợp lệ.', '', ['response' => 400]);
        }
        self::remember($result);
        wp_safe_redirect(admin_url('admin.php?page=mbq-store&mbq_wf_result=1') . '#wordfence');
        exit;
    }

    public static function preview() {
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Không có quyền xem trước.'], 403);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_send_json_error(['message' => 'Phương thức không hợp lệ.'], 405);
        check_ajax_referer('mbq_wordfence_design_preview', 'nonce');
        nocache_headers();
        if (!isset($_POST['settings']) || !is_array($_POST['settings'])) wp_send_json_error(['message' => 'Cấu hình không hợp lệ.'], 400);
        $settings = MBQ_Wordfence_Design::sanitize(wp_unslash($_POST['settings']));
        if (!self::valid_image_choices($_POST['settings'], $settings)) wp_send_json_error(['message' => 'Ảnh không hợp lệ: cần ảnh raster cùng website, tối đa 256 KB.'], 400);
        $html = MBQ_Wordfence_Design::preview_document($settings);
        if ($html === false) wp_send_json_error(['message' => 'Không thể tạo bản xem trước. Kiểm tra ảnh đã chọn.'], 400);
        wp_send_json_success(['html' => $html]);
    }

    private static function valid_image_choices($raw, $clean) {
        foreach (['logo_id', 'favicon_id'] as $key) {
            $value = $raw[$key] ?? 0;
            if (!in_array($value, [0, '0', '', null], true) && !$clean[$key]) return false;
        }
        return true;
    }

    public static function notice() {
        if (!current_user_can('manage_options')) return;
        $receipt = MBQ_Wordfence_Override_Engine::has_managed_receipts();
        if (get_option(self::ENABLED) !== 'yes' && !$receipt) return;
        $status = MBQ_Wordfence_Override_Engine::inspect();
        if (!empty($status['managed']) && !empty($status['design_current']) && get_option(self::ENABLED) === 'yes') return;
        $message = !empty($status['managed']) && empty($status['design_current']) ? 'Cấu hình đã lưu chưa đồng bộ với trang thật. Hãy áp dụng lại.' : ($status['message'] ?? 'Cần kiểm tra trạng thái giao diện.');
        echo '<div class="notice notice-warning"><p><strong>MBQ Wordfence:</strong> ' . esc_html($message)
            . ' <a href="' . esc_url(admin_url('admin.php?page=mbq-store#wordfence')) . '">Kiểm tra / khôi phục</a></p></div>';
    }

    private static function button($mode, $label, $primary = false) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mbq_wordfence_override"><input type="hidden" name="mode" value="' . esc_attr($mode) . '">';
        wp_nonce_field('mbq_wordfence_override');
        echo '<button type="submit" class="button' . ($primary ? ' button-primary' : '') . '">' . esc_html($label) . '</button></form>';
    }

    public static function panel() {
        if (!current_user_can('manage_options')) return;
        $status = MBQ_Wordfence_Override_Engine::inspect();
        $enabled = get_option(self::ENABLED) === 'yes';
        $result = get_option(self::RESULT, []);
        if (!function_exists('is_plugin_active')) include_once ABSPATH . 'wp-admin/includes/plugin.php';
        $wordfenceActive = function_exists('is_plugin_active') && is_plugin_active('wordfence/wordfence.php');
        if (!$wordfenceActive && function_exists('is_multisite') && is_multisite()
            && function_exists('is_plugin_active_for_network')) {
            $wordfenceActive = is_plugin_active_for_network('wordfence/wordfence.php');
        }
        ?>
        <section class="mbq-admin__panel mbq-wf-override" data-tab="wordfence" role="tabpanel" aria-labelledby="mbq-wf-title">
            <header class="mbq-wf-heading">
                <div><h2 class="mbq-admin__panel-title" id="mbq-wf-title">Giao diện Wordfence</h2>
                    <p class="mbq-admin__panel-desc">Tùy chỉnh trang khóa tạm thời và trang khóa đăng nhập. Quy tắc bảo mật và xử lý khóa vẫn do Wordfence quản lý.</p></div>
                <span class="mbq-wf-scope">Xác minh theo nội dung template</span>
            </header>
            <?php if (isset($_GET['mbq_wf_result']) && is_array($result)) : ?>
                <p class="mbq-wf-feedback <?php echo !empty($result['ok']) ? 'is-success' : 'is-error'; ?>" role="status"><?php echo esc_html($result['message'] ?? 'Đã xử lý thao tác.'); ?></p>
            <?php endif; ?>
            <div class="mbq-wf-statusbar">
                <dl class="mbq-wf-summary">
                    <?php foreach (['wf503' => 'Trang chặn (wf503)', 'locked_out' => 'Khóa đăng nhập (wfLockedOut)'] as $templateId => $templateLabel) :
                        $templateStatus = $status['templates'][$templateId] ?? [];
                    ?>
                        <div data-wf-template="<?php echo esc_attr($templateId); ?>">
                            <dt><?php echo esc_html($templateLabel); ?></dt>
                            <dd><?php echo esc_html($templateStatus['message'] ?? 'Chưa xác định'); ?></dd>
                        </div>
                    <?php endforeach; ?>
                    <div><dt>Override tự động</dt><dd><span class="mbq-wf-state <?php echo $enabled ? 'is-on' : 'is-off'; ?>"><?php echo $enabled ? 'Đang bật' : 'Đang tắt'; ?></span></dd></div>
                    <div><dt>Wordfence</dt><dd><span class="mbq-wf-state <?php echo $wordfenceActive ? 'is-on' : 'is-off'; ?>"><?php echo $wordfenceActive ? 'Đang hoạt động' : 'Chưa hoạt động'; ?></span><span class="mbq-wf-version"><?php echo esc_html($status['version'] ?? 'Chưa phát hiện phiên bản'); ?></span></dd></div>
                    <div><dt>Trạng thái file</dt><dd><?php echo esc_html($status['message'] ?? 'Chưa xác định'); ?></dd></div>
                    <div><dt>Cấu hình giao diện</dt><dd><?php echo !empty($status['managed']) && !empty($status['design_current']) ? 'Đã áp dụng' : 'Chưa áp dụng'; ?></dd></div>
                </dl>
                <div class="mbq-wf-controls" aria-label="Thao tác override">
                    <?php self::button($enabled ? 'disable' : 'enable', $enabled ? 'Tắt và khôi phục bản gốc' : 'Bật giao diện tùy chỉnh', !$enabled); ?>
                    <?php self::button('reapply', 'Áp dụng lại'); ?>
                    <?php if (!$enabled) self::button('disable', 'Khôi phục bản gốc'); ?>
                </div>
            </div>
            <?php if (!$wordfenceActive) : ?><p class="mbq-wf-warning" role="note">Wordfence chưa hoạt động; MBQ Store không giới hạn đăng nhập thay thế.</p><?php endif; ?>
            <p class="mbq-wf-compatibility">MBQ Store tự áp dụng giao diện khi nội dung template Wordfence khớp bản đã xác minh, kể cả sau cập nhật phiên bản. Nếu template thay đổi, MBQ Store giữ nguyên bản hiện tại và báo cần kiểm tra.</p>
            <div class="mbq-wf-design-layout">
                <div class="mbq-wf-editor">
                    <form class="mbq-wf-design-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="mbq_wordfence_override"><input type="hidden" name="mode" value="save_design">
                        <?php wp_nonce_field('mbq_wordfence_override'); MBQ_Wordfence_Design::render_fields(); ?>
                        <div class="mbq-wf-editor__actions">
                            <button type="submit" class="button button-primary">Lưu thay đổi</button>
                            <span class="mbq-wf-unsaved" data-wf-design-dirty role="status" aria-live="polite" hidden>Đang xem trước thay đổi chưa lưu</span>
                        </div>
                    </form>
                    <div class="mbq-wf-reset-actions"><?php self::button('reset_design', 'Khôi phục cấu hình mặc định'); ?></div>
                </div>
                <section class="mbq-wf-design-preview" aria-label="Xem trước trang khóa">
                    <div class="mbq-wf-preview-toolbar">
                        <div><h3>Xem trước</h3><p>Phản ánh các trường đang chỉnh sửa. Không gửi email.</p></div>
                        <div class="mbq-wf-preview-toolbar__actions">
                            <div role="group" aria-label="Kích thước xem trước">
                                <button type="button" class="button" data-wf-design-viewport="desktop" aria-pressed="true">Desktop</button>
                                <button type="button" class="button" data-wf-design-viewport="mobile" aria-pressed="false">Mobile</button>
                            </div>
                            <button type="button" class="button" data-wf-design-refresh aria-label="Cập nhật bản xem trước">Cập nhật</button>
                        </div>
                    </div>
                    <p class="mbq-wf-preview-status" role="status" aria-live="polite" data-wf-design-status>Đang chờ bản xem trước.</p>
                    <iframe title="Xem trước giao diện trang khóa Wordfence (mô phỏng)" sandbox="" referrerpolicy="no-referrer" data-wf-design-frame></iframe>
                </section>
            </div>
            <details class="mbq-wf-technical">
                <summary>Phạm vi và lưu ý tương thích</summary>
                <div><p><strong>Phạm vi:</strong> Chỉ <code>lib/wf503.php</code> và <code>lib/wfLockedOut.php</code>. Các trang WAF khác vẫn dùng giao diện Wordfence.</p>
                    <p>Không thay đổi ngưỡng chặn, HTTP status, thời gian khóa, nonce hay email mở khóa. File lạ hoặc phiên bản chưa kiểm chứng được giữ nguyên.</p>
                    <p class="mbq-admin__hint">Wordfence có thể cảnh báo file plugin đã thay đổi. MBQ Store không ẩn cảnh báo hoặc tự thêm ngoại lệ quét. Nếu Wordfence Repair khôi phục file gốc, có thể chủ động áp dụng lại tại đây.</p></div>
            </details>
        </section>
        <?php
    }
}
