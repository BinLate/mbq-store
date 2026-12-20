<?php
if (!defined('ABSPATH')) exit;

/**
 * Email ownership verification.
 *
 * Purchase history in this store is keyed by email address on the external
 * backend, so an unverified address must never be treated as proof of
 * ownership. New accounts get a verification link; email changes reset the
 * flag. Legacy grandfather flags are retained only as audit evidence; they do
 * not grant purchase-history or license access until the current email is
 * proven by a verification link or an explicit administrator action.
 */
class MBQ_Email_Verify {

    const META_VERIFIED      = '_mbq_email_verified';
    const META_TOKEN         = '_mbq_verify_token';
    const META_TOKEN_EXPIRES = '_mbq_verify_expires';
    const META_TOKEN_EMAIL   = '_mbq_verify_email_hash';
    const META_TOKEN_RECORD  = '_mbq_verify_issuance';
    const META_GRANDFATHERED = '_mbq_verify_grandfathered';
    const META_VERIFIED_EMAIL = '_mbq_verified_email_hash';
    const META_VERIFIED_AT     = '_mbq_verified_at';
    const META_VERIFIED_SOURCE = '_mbq_verified_source';
    const TOKEN_TTL          = 15 * MINUTE_IN_SECONDS;
    const QUERY_VAR          = 'mbq_verify';
    const RESEND_BUCKET      = 'verify_resend';
    const VERIFIED_SOURCES   = ['email_link', 'admin_created', 'admin_profile'];

    public static function init() {
        add_action('user_register', [__CLASS__, 'on_user_register'], 10, 1);
        add_action('profile_update', [__CLASS__, 'on_email_changed'], 10, 2);
        add_action('woocommerce_save_account_details', [__CLASS__, 'on_email_changed'], 10, 2);
        add_action('template_redirect', [__CLASS__, 'handle_verification_link']);
        add_action('wp_ajax_mbq_resend_verify', [__CLASS__, 'ajax_resend']);
        add_action('wp_ajax_nopriv_mbq_resend_verify', [__CLASS__, 'ajax_resend']);

        // Retire the legacy grandfather migration without rewriting user rows.
        // The option guard makes this a single, metadata-only operation.
        add_action('init', [__CLASS__, 'maybe_grandfather_existing_users'], 20);

        // Admin tool: un-verify a suspect account from the user profile screen.
        add_action('show_user_profile', [__CLASS__, 'render_admin_field']);
        add_action('edit_user_profile', [__CLASS__, 'render_admin_field']);
        add_action('personal_options_update', [__CLASS__, 'save_admin_field']);
        add_action('edit_user_profile_update', [__CLASS__, 'save_admin_field']);
    }

    /**
     * Is this user's email verified?
     */
    public static function is_verified($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return false;
        }
        if (!(bool) get_user_meta($user_id, self::META_VERIFIED, true)) {
            return false;
        }
        $user = get_userdata($user_id);
        if (!$user || !is_email($user->user_email)) {
            return false;
        }
        $stored_hash = (string) get_user_meta($user_id, self::META_VERIFIED_EMAIL, true);
        $source      = (string) get_user_meta($user_id, self::META_VERIFIED_SOURCE, true);
        $verified_at = (int) get_user_meta($user_id, self::META_VERIFIED_AT, true);
        return $stored_hash !== ''
            && in_array($source, self::VERIFIED_SOURCES, true)
            && $verified_at > 0
            && hash_equals($stored_hash, self::email_hash($user->user_email));
    }

    /**
     * Mark a user's current email as verified and clear pending tokens.
     */
    public static function mark_verified($user_id, $source = 'email_link', $proven_email = '') {
        $user_id = (int) $user_id;
        $user    = get_userdata($user_id);
        if (!$user || !is_email($user->user_email)) {
            return false;
        }
        $source = sanitize_key((string) $source);
        if (!in_array($source, self::VERIFIED_SOURCES, true)) {
            return false;
        }

        // A link proves the address it was sent to, not whichever address the
        // account happens to contain when the request finishes. Admin actions
        // explicitly attest the current address and therefore bind it here.
        if ($source === 'email_link') {
            if (!is_email($proven_email)) {
                return false;
            }
            $proven_hash = self::email_hash($proven_email);
            if (!hash_equals($proven_hash, self::email_hash($user->user_email))) {
                return false;
            }
        } else {
            $proven_hash = self::email_hash($user->user_email);
        }

        $marked = self::mark_verified_hash($user_id, $source, $proven_hash);
        if (!$marked) {
            return false;
        }
        delete_user_meta($user_id, self::META_GRANDFATHERED);
        delete_user_meta($user_id, self::META_TOKEN);
        delete_user_meta($user_id, self::META_TOKEN_EXPIRES);
        delete_user_meta($user_id, self::META_TOKEN_EMAIL);
        delete_user_meta($user_id, self::META_TOKEN_RECORD);
        return true;
    }

    /**
     * Persist proof derived from one immutable issuance record.
     */
    private static function mark_verified_hash($user_id, $source, $proven_hash) {
        $user = get_userdata((int) $user_id);
        if (!$user || !is_email($user->user_email) || !is_string($proven_hash) || $proven_hash === '') {
            return false;
        }
        if (!hash_equals($proven_hash, self::email_hash($user->user_email))) {
            return false;
        }

        update_user_meta($user_id, self::META_VERIFIED, 1);
        // Persist the issuance hash, never a later read of the mutable user
        // address. If the email changes concurrently after the comparison,
        // is_verified() sees a mismatch and fails closed.
        update_user_meta($user_id, self::META_VERIFIED_EMAIL, $proven_hash);
        update_user_meta($user_id, self::META_VERIFIED_AT, time());
        update_user_meta($user_id, self::META_VERIFIED_SOURCE, $source);
        return true;
    }

    /**
     * Mark a user's email as unverified (used on email change / admin revoke).
     */
    public static function mark_unverified($user_id) {
        $user_id = (int) $user_id;
        delete_user_meta($user_id, self::META_VERIFIED);
        delete_user_meta($user_id, self::META_VERIFIED_EMAIL);
        delete_user_meta($user_id, self::META_VERIFIED_AT);
        delete_user_meta($user_id, self::META_VERIFIED_SOURCE);
        delete_user_meta($user_id, self::META_TOKEN);
        delete_user_meta($user_id, self::META_TOKEN_EXPIRES);
        delete_user_meta($user_id, self::META_TOKEN_EMAIL);
        delete_user_meta($user_id, self::META_TOKEN_RECORD);
    }

    private static function email_hash($email) {
        return hash_hmac('sha256', strtolower(trim((string) $email)), wp_salt('auth'));
    }

    /**
     * Create a fresh token and send the verification email.
     *
     * Volume guards (class MBQ_Anti_Abuse):
     *  - addresses that can never receive mail (reserved test domains,
     *    domains without any MX/A record) are never mailed;
     *  - at most one verification per account per cooldown (default 10 min)
     *    — a bot hammering "save account details" can no longer generate a
     *    mail on every request;
     *  - at most N verification mails per destination domain per hour, so a
     *    run of throwaway accounts cannot be used to relay-bomb one domain.
     *
     * @param bool $force Skip the per-user cooldown (used by the explicit
     *                    "resend" button, which has its own rate limit).
     * @return bool True when the mail was handed to wp_mail().
     */
    public static function send_verification($user_id, $force = false) {
        $user_id = (int) $user_id;
        $user    = get_userdata($user_id);
        if (!$user || !is_email($user->user_email)) {
            return false;
        }

        if (class_exists('MBQ_Anti_Abuse') && MBQ_Anti_Abuse::enabled()) {
            $reason = MBQ_Anti_Abuse::email_rejection_reason($user->user_email);
            if ($reason !== null) {
                MBQ_Anti_Abuse::log('verify_email', $reason, $user->user_email);
                return false;
            }

            // Per-account+per-address cooldown: at most one verification
            // mail per destination within the window. Keying on the address
            // too means a customer who fixes a typo'd email still receives
            // the mail for the corrected address immediately. Overall volume
            // stays bounded by the registration and email-change global
            // caps, so no per-domain cap is applied here (it would throttle
            // real Gmail/Outlook customers whenever several sign up within
            // an hour).
            $cooldown = (int) MBQ_Anti_Abuse::setting('verify_cooldown', 10 * MINUTE_IN_SECONDS);
            if (!$force && $cooldown > 0) {
                $cd_key = '_mbq_verify_cd_' . $user_id . '_' . md5(strtolower($user->user_email));
                if (get_transient($cd_key)) {
                    return false; // this exact address was just mailed
                }
            }
        }

        $token = wp_generate_password(32, false, false);
        $issuance = [
            'token_hash' => wp_hash_password($token),
            'email_hash' => self::email_hash($user->user_email),
            'expires_at' => time() + self::TOKEN_TTL,
        ];
        // One serialized meta value is the security boundary. Reading token,
        // email and expiry from separate rows allows concurrent issuance A/B
        // to be mixed into a proof that never existed.
        update_user_meta($user_id, self::META_TOKEN_RECORD, $issuance);
        delete_user_meta($user_id, self::META_TOKEN);
        delete_user_meta($user_id, self::META_TOKEN_EXPIRES);
        delete_user_meta($user_id, self::META_TOKEN_EMAIL);

        $sent = wp_mail(
            $user->user_email,
            '[MuaBanQuyen] Xác minh địa chỉ email của bạn',
            self::render_email_body($user, self::build_verification_url($user_id, $token)),
            ['Content-Type: text/html; charset=UTF-8']
        );

        if ($sent && isset($cd_key) && $cooldown > 0) {
            set_transient($cd_key, 1, $cooldown);
        }

        return $sent;
    }

    /**
     * Verification link for a freshly generated token.
     */
    private static function build_verification_url($user_id, $token) {
        return add_query_arg(
            [
                self::QUERY_VAR => rawurlencode($token),
                'uid'           => $user_id,
            ],
            wc_get_page_permalink('myaccount') ?: home_url('/my-account/')
        );
    }

    /**
     * Verification email body.
     */
    private static function render_email_body($user, $url) {
        $name = $user->display_name ?: $user->user_login;
        ob_start();
        ?>
        <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #333;">
            <h2 style="color: #2c3e50;">Xác minh địa chỉ email</h2>
            <p>Xin chào <?php echo esc_html($name); ?>,</p>
            <p>Vui lòng xác minh địa chỉ email này để xem được sản phẩm đã mua và License Key trong tài khoản của bạn.</p>
            <div style="text-align: center; margin: 22px 0;">
                <a href="<?php echo esc_url($url); ?>" style="background: #3498db; color: #ffffff; padding: 12px 25px; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 16px; display: inline-block;">XÁC MINH EMAIL</a>
            </div>
            <p style="font-size: 13px; color: #555;">Link có hiệu lực trong <?php echo (int) (self::TOKEN_TTL / MINUTE_IN_SECONDS); ?> phút. Nếu bạn không tạo tài khoản này, hãy bỏ qua email.</p>
            <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
            <p style="font-size: 12px; color: #777;">Trân trọng,<br>MuaBanQuyen Team</p>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * New account created — send the first verification email.
     */
    public static function on_user_register($user_id) {
        // Admins creating users by hand are trusted; mark those verified.
        if (is_admin() && current_user_can('manage_options')) {
            self::mark_verified($user_id, 'admin_created');
            return;
        }
        self::send_verification($user_id);
    }

    /**
     * Email changed — the new address must be proven before it grants access.
     */
    public static function on_email_changed($user_id, $old_data = null) {
        $user_id = (int) $user_id;
        $user    = get_userdata($user_id);
        if (!$user) {
            return;
        }

        $old_email = '';
        if (is_object($old_data) && isset($old_data->user_email)) {
            $old_email = (string) $old_data->user_email;
        } elseif (is_array($old_data) && isset($old_data['user_email'])) {
            $old_email = (string) $old_data['user_email'];
        } elseif (isset($_POST['account_email'])) { // WooCommerce account details form.
            $old_email = (string) get_userdata($user_id)->user_email;
        }

        // Only react when the address actually changed.
        if ($old_email !== '' && strcasecmp($old_email, $user->user_email) === 0) {
            return;
        }

        self::mark_unverified($user_id);
        self::send_verification($user_id);
    }

    /**
     * Handle the ?mbq_verify=... link.
     */
    public static function handle_verification_link() {
        if (empty($_GET[self::QUERY_VAR])) {
            return;
        }

        $token  = sanitize_text_field(wp_unslash($_GET[self::QUERY_VAR]));
        $uid    = isset($_GET['uid']) ? (int) $_GET['uid'] : 0;
        $target = wc_get_page_permalink('myaccount') ?: home_url('/my-account/');

        if ($uid <= 0 || $token === '') {
            wp_safe_redirect(add_query_arg('mbq_verify_status', 'invalid', $target));
            exit;
        }

        if (!self::verify_token($uid, $token)) {
            wp_safe_redirect(add_query_arg('mbq_verify_status', 'invalid', $target));
            exit;
        }
        wp_safe_redirect(add_query_arg('mbq_verify_status', 'ok', $target));
        exit;
    }

    /**
     * Consume a verification token using one atomic issuance snapshot.
     *
     * @return bool True only when token, expiry and current email all match the
     *              same issuance record.
     */
    public static function verify_token($user_id, $token) {
        $user_id = (int) $user_id;
        $token   = (string) $token;
        $record  = get_user_meta($user_id, self::META_TOKEN_RECORD, true);
        if (!is_array($record)) {
            return false;
        }

        $token_hash = isset($record['token_hash']) ? (string) $record['token_hash'] : '';
        $email_hash = isset($record['email_hash']) ? (string) $record['email_hash'] : '';
        $expires_at = isset($record['expires_at']) ? (int) $record['expires_at'] : 0;
        if ($token === '' || $token_hash === '' || $email_hash === '' || $expires_at < time()) {
            return false;
        }
        if (!wp_check_password($token, $token_hash)) {
            return false;
        }
        if (!self::mark_verified_hash($user_id, 'email_link', $email_hash)) {
            return false;
        }

        delete_user_meta($user_id, self::META_GRANDFATHERED);
        // Compare-and-delete only this issuance. A concurrent resend record
        // must survive instead of being erased by an older request.
        delete_user_meta($user_id, self::META_TOKEN_RECORD, $record);
        return true;
    }

    /**
     * "Resend verification email" button on the account page.
     */
    public static function ajax_resend() {
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'mbq_store_action')) {
            wp_send_json_error(['message' => 'Lỗi bảo mật (Invalid Nonce). Vui lòng tải lại trang.']);
        }

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Vui lòng đăng nhập.']);
        }

        $user_id = get_current_user_id();
        if (self::is_verified($user_id)) {
            wp_send_json_success(['message' => 'Email của bạn đã được xác minh.']);
        }

        if (!MBQ_Rate_Limit::hit(self::RESEND_BUCKET, 3, HOUR_IN_SECONDS)) {
            wp_send_json_error(['message' => 'Bạn đã yêu cầu quá nhiều lần. Vui lòng thử lại sau 1 giờ.']);
        }

        // The explicit resend button has its own rate limit; skip the
        // per-account cooldown so a customer can still get a fresh mail.
        $sent = self::send_verification($user_id, true);
        if (!$sent) {
            wp_send_json_error(['message' => 'Không gửi được email. Vui lòng thử lại sau ít phút hoặc liên hệ hỗ trợ.']);
        }

        wp_send_json_success(['message' => 'Đã gửi lại email xác minh. Vui lòng kiểm tra hộp thư (cả thư rác).']);
    }

    /**
     * Retire the old grandfather migration without treating account age as
     * proof of email ownership. Existing legacy flags remain as audit evidence
     * but is_verified() ignores them until the current email is proven.
     */
    public static function maybe_grandfather_existing_users() {
        if (get_option('mbq_email_verify_grandfathered', '') === 'yes') {
            return;
        }

        update_option('mbq_email_verify_grandfathered', 'yes', false);
    }

    /**
     * Admin field on the user profile to inspect / revoke verification.
     */
    public static function render_admin_field($user) {
        if (!current_user_can('manage_options')) {
            return;
        }
        $verified = self::is_verified($user->ID);
        ?>
        <h3>Xác minh email (MuaBanQuyen)</h3>
        <table class="form-table">
            <tr>
                <th><label for="mbq_email_verified">Trạng thái</label></th>
                <td>
                    <label>
                        <input type="checkbox" name="mbq_email_verified" id="mbq_email_verified" value="1" <?php checked($verified); ?>>
                        Email đã được xác minh
                    </label>
                    <p class="description">
                        Bỏ chọn để thu hồi quyền xem "Sản phẩm đã mua" của tài khoản này (dùng khi nghi ngờ tài khoản bị chiếm).
                        Người dùng sẽ phải xác minh lại email.
                    </p>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function save_admin_field($user_id) {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (isset($_POST['mbq_email_verified'])) {
            self::mark_verified($user_id, 'admin_profile');
        } else {
            self::mark_unverified($user_id);
        }
    }

    /**
     * Notice shown on My Account after following a verification link.
     */
    public static function render_status_notice() {
        if (empty($_GET['mbq_verify_status'])) {
            return;
        }
        $status = sanitize_key(wp_unslash($_GET['mbq_verify_status']));
        if ($status === 'ok') {
            wc_print_notice('Email của bạn đã được xác minh thành công.', 'success');
        } elseif ($status === 'invalid') {
            wc_print_notice('Link xác minh không hợp lệ hoặc đã hết hạn. Vui lòng gửi lại email xác minh.', 'error');
        }
    }
}
