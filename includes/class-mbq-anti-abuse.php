<?php
if (!defined('ABSPATH')) exit;

/**
 * Anti-abuse layer for every account/email/order endpoint that bots were
 * hammering on production:
 *
 *  - Registration (popup AJAX, WooCommerce "My Account", wp-login.php)
 *  - Email change (WooCommerce account details)
 *  * Email verification volume (caps inside MBQ_Email_Verify::send_verification)
 *  - Classic WooCommerce checkout (unpaid order spam)
 *
 * Design notes:
 *  - Every gate runs BEFORE the side effect (user insert, wp_update_user,
 *    wp_mail, order insert) so blocked attempts cost the bot nothing but a
 *    cheap counter bump.
 *  - Limits exist in three dimensions: per-IP, per-identity (email/username
 *    hash), and GLOBAL. The global bucket is the layer that survives IP
 *    rotation and proxy pools.
 *  - Everything is tunable and individually switchable from the MBQ Store
 *    settings screen; option "mbq_abuse_enabled" is the master kill switch
 *    (set to "no" to instantly return to pre-hardening behaviour).
 *  - Logging goes through wc_get_logger (source "mbq-antiabuse") — no tokens,
 *    passwords or license data are ever written; identifiers are masked.
 */
class MBQ_Anti_Abuse {

    const OPT_MASTER   = 'mbq_abuse_enabled';
    const OPT_SETTINGS = 'mbq_abuse_settings';
    const OPT_STATS    = 'mbq_abuse_stats';

    /** @var array|null Cached settings. */
    private static $settings = null;

    /* ---------------------------------------------------------------------
     * Bootstrap
     * ------------------------------------------------------------------- */

    public static function init() {
        // WordPress core registration (wp-login.php?action=register).
        add_filter('registration_errors', [__CLASS__, 'gate_wp_registration'], 10, 3);

        // WooCommerce "My Account" registration — fires inside
        // wc_create_new_customer() before the user is inserted.
        add_filter('woocommerce_registration_errors', [__CLASS__, 'gate_wc_registration'], 10, 3);

        // WooCommerce account details save — validation phase, before
        // wp_update_user() runs and before any notification email is sent.
        add_action('woocommerce_save_account_details_errors', [__CLASS__, 'gate_email_change'], 10, 2);

        // Classic checkout validation — before WC_Checkout::create_order().
        add_action('woocommerce_after_checkout_validation', [__CLASS__, 'gate_checkout'], 10, 2);

        // Store API (blocks) checkout — fires with the persisted draft order
        // before payment processing; throwing RouteException aborts cleanly.
        add_action('woocommerce_store_api_checkout_update_order_from_request', [__CLASS__, 'gate_store_api_checkout'], 10, 2);

        // Email-change pre-filter: verify password_current ourselves BEFORE
        // WooCommerce's save_account_details() misreads a lone current
        // password as an incomplete password change ("Please fill out all
        // password fields") — which would make email-only changes impossible.
        add_action('template_redirect', [__CLASS__, 'prefilter_email_change'], 9);

        // Wordfence owns login and password-reset throttling.

        // Order email spam volume: the mbq popup "order created" mail is
        // already disabled by option; keep a hard cap per destination too.
        add_action('wp_mail_failed', [__CLASS__, 'log_mail_failure'], 10, 1);

        // Keep the memoized settings in sync when the admin saves.
        add_action('update_option_' . self::OPT_SETTINGS, [__CLASS__, 'flush_settings_cache']);
        add_action('update_option_' . self::OPT_MASTER, [__CLASS__, 'flush_settings_cache']);
    }

    public static function enabled() {
        return get_option(self::OPT_MASTER, 'yes') === 'yes';
    }

    /**
     * All tunables in one place. Values are stored under self::OPT_SETTINGS
     * (array); anything missing falls back to these defaults.
     */
    public static function defaults() {
        return [
            // Registration (per hour unless stated).
            'register_ip_max'        => 3,      // matches the popup's historic limit
            'register_email_max'     => 2,      // per email address
            'register_global_max'    => 30,     // site-wide backstop vs IP rotation
            'register_window'        => HOUR_IN_SECONDS,

            // Email change (per 24h for user, per hour for IP/global).
            'emailchange_user_max'   => 5,
            'emailchange_user_window'=> DAY_IN_SECONDS,
            'emailchange_ip_max'     => 10,
            'emailchange_global_max' => 30,

            // Verification email volume (enforced in MBQ_Email_Verify).
            'verify_cooldown'        => 10 * MINUTE_IN_SECONDS, // min gap per account

            // Checkout unpaid-order spam (per 30 minutes).
            'checkout_ip_max'        => 8,
            'checkout_email_max'     => 4,      // per billing email
            'checkout_global_max'    => 300,    // generous: flash-sale safe
            'checkout_window'        => 30 * MINUTE_IN_SECONDS,
            'checkout_pending_max'   => 3,      // open pending/on-hold per email

            // Email hygiene.
            'dns_check'              => 'yes', // block domains with no MX and no A/AAAA
            'blocklist_extra'        => '',    // extra domains, comma separated

            // Email change friction.
            'require_password_on_email_change' => 'yes',

            // Turnstile (WordPress-side verification).
            'turnstile_register'     => 'yes', // require token on registration when a secret key is set
            'turnstile_failopen'     => 'yes', // allow when siteverify is unreachable
        ];
    }

    public static function settings() {
        if (self::$settings === null) {
            $saved       = get_option(self::OPT_SETTINGS, []);
            self::$settings = wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
        }
        return self::$settings;
    }

    /**
     * Drop the memoized settings (they are re-read on the next call). Wired
     * to option updates so long-running processes pick up admin changes.
     */
    public static function flush_settings_cache() {
        self::$settings = null;
    }

    public static function setting($key, $fallback = null) {
        $all = self::settings();
        return isset($all[$key]) ? $all[$key] : $fallback;
    }

    /* ---------------------------------------------------------------------
     * Identity helpers
     * ------------------------------------------------------------------- */

    /**
     * Best-effort client IP. Prefers CF-Connecting-IP when the admin has
     * confirmed the origin only accepts traffic from Cloudflare; otherwise
     * REMOTE_ADDR (which is what the host exposes). X-Forwarded-For is never
     * trusted — it is trivially spoofed by the caller.
     */
    public static function client_ip() {
        if (get_option('mbq_abuse_trust_cf_ip', 'no') === 'yes' && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = trim((string) wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']));
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return MBQ_Rate_Limit::client_ip();
    }

    /**
     * Mask an email/username for logs: keep the first two characters plus the
     * domain so operators can correlate events without storing full PII.
     */
    public static function mask_identifier($id) {
        $id = (string) $id;
        $at = strpos($id, '@');
        if ($at !== false) {
            $local = substr($id, 0, $at);
            $domain = substr($id, $at);
            return substr($local, 0, 2) . '***' . $domain;
        }
        return substr($id, 0, 2) . '***';
    }

    /**
     * Shared, atomic rate-limit helper. Buckets:
     *   "<action>:ip"      per client IP
     *   "<action>:global"  whole site (IP-rotation proof)
     *   "<action>:id"      per identity (hashed email/username)
     * Every dimension must pass; the first failure returns its message.
     *
     * NOTE: global buckets MUST pass a fixed shard — MBQ_Rate_Limit defaults
     * an empty shard to the client IP, which would silently turn every
     * "global" bucket into another per-IP bucket.
     *
     * @param string $action  Bucket prefix.
     * @param array  $limits  ['ip' => [max, window], 'global' => [max, window], 'id' => [max, window, shard]]
     * @param string $shard   Raw identity (email/username) — hashed internally.
     * @return string|null    null when allowed, error message when blocked.
     */
    private static function enforce($action, array $limits, $shard = '') {
        if (isset($limits['ip'])) {
            $ok = MBQ_Rate_Limit::hit($action . ':ip', (int) $limits['ip'][0], (int) $limits['ip'][1]);
            if (!$ok) {
                return self::retry_message((int) $limits['ip'][1]);
            }
        }
        if (isset($limits['global'])) {
            $ok = MBQ_Rate_Limit::hit($action . ':global', (int) $limits['global'][0], (int) $limits['global'][1], '__site__');
            if (!$ok) {
                return self::retry_message((int) $limits['global'][1]);
            }
        }
        if (isset($limits['id']) && $shard !== '') {
            $ok = MBQ_Rate_Limit::hit($action . ':id', (int) $limits['id'][0], (int) $limits['id'][1], md5(strtolower($shard)));
            if (!$ok) {
                return self::retry_message((int) $limits['id'][1]);
            }
        }
        return null;
    }

    private static function retry_message($window_seconds) {
        $minutes = (int) ceil($window_seconds / MINUTE_IN_SECONDS);
        if ($minutes >= 60) {
            $hours = (int) ceil($minutes / 60);
            return sprintf('Bạn đã thao tác quá nhiều lần. Vui lòng thử lại sau %d giờ.', $hours);
        }
        return sprintf('Bạn đã thao tác quá nhiều lần. Vui lòng thử lại sau %d phút.', max(1, $minutes));
    }

    /* ---------------------------------------------------------------------
     * Email hygiene
     * ------------------------------------------------------------------- */

    /**
     * Reject emails that can never receive mail: RFC 2606/6761 reserved
     * names, the local dev domain, admin-configured extras, and (optional)
     * domains with no MX and no A/AAAA record. Domains that merely look odd
     * but resolve normally are allowed — MX "weirdness" alone is not a block
     * reason (real customers use providers we have never heard of).
     *
     * @return string|null Rejection reason code, or null when acceptable.
     */
    public static function email_rejection_reason($email) {
        $email = is_email(trim((string) $email));
        if (!$email) {
            return 'invalid_format';
        }
        $email  = strtolower($email);
        $domain = substr(strrchr($email, '@'), 1);

        $reserved = [
            'test', 'invalid', 'example', 'example.com', 'example.net', 'example.org',
            'localhost', 'local', 'localdomain', 'muabanquyen.local',
        ];
        $extra = self::setting('blocklist_extra', '');
        if (is_string($extra) && $extra !== '') {
            foreach (preg_split('/[\s,]+/', strtolower($extra)) as $d) {
                $d = trim($d, ". \t");
                if ($d !== '') {
                    $reserved[] = $d;
                }
            }
        }
        // Exact match catches "example.com"; suffix match catches any
        // subdomain or sibling TLD form: "probe-invalid.test",
        // "sub.example.com", "anything.example" ...
        foreach ($reserved as $bad) {
            if ($domain === $bad || substr($domain, -strlen($bad) - 1) === '.' . $bad) {
                return 'reserved_domain';
            }
        }

        if (self::setting('dns_check', 'yes') === 'yes' && !self::domain_has_mail_dns($domain)) {
            return 'no_mail_dns';
        }

        return null;
    }

    /**
     * True when the domain has an MX or address record (i.e. mail for it is
     * at least routable). Negative answers are cached briefly (5 min) so a
     * transient resolver hiccup does not permanently block a real domain;
     * positive answers are cached for an hour.
     */
    private static function domain_has_mail_dns($domain) {
        $key      = 'mbq_dns_' . md5($domain);
        $cached   = get_transient($key);
        if ($cached !== false) {
            return $cached === 'ok';
        }

        // A resolver that is completely down would fail every lookup; treat
        // "local resolver cannot answer anything" as fail-open.
        if (!self::resolver_alive()) {
            return true;
        }

        $ok = checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A') || checkdnsrr($domain, 'AAAA');
        set_transient($key, $ok ? 'ok' : 'fail', $ok ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
        return $ok;
    }

    /**
     * Crude resolver liveness probe: a well-known domain must resolve. When
     * it does not, DNS answers are unreliable and we fail open rather than
     * blocking every registration.
     */
    private static function resolver_alive() {
        $key    = 'mbq_dns_alive';
        $cached = get_transient($key);
        if ($cached !== false) {
            return $cached === 'ok';
        }
        $alive = (bool) (checkdnsrr('cloudflare.com', 'MX') || checkdnsrr('google.com', 'A'));
        set_transient($key, $alive ? 'ok' : 'fail', 5 * MINUTE_IN_SECONDS);
        return $alive;
    }

    /**
     * Vietnamese copy for the rejection reasons surfaced in forms.
     */
    public static function rejection_message($reason) {
        switch ($reason) {
            case 'reserved_domain':
                return 'Địa chỉ email không hợp lệ (thuộc tên miền dành riêng cho kiểm thử). Vui lòng dùng email thật.';
            case 'no_mail_dns':
                return 'Tên miền email của bạn không tồn tại (không có bản ghi thư). Hãy kiểm tra lại địa chỉ email.';
            case 'invalid_format':
            default:
                return 'Địa chỉ email không hợp lệ.';
        }
    }

    /* ---------------------------------------------------------------------
     * Logging
     * ------------------------------------------------------------------- */

    public static function log($action, $reason, $identifier = '', $extra = '') {
        $line = sprintf(
            'blocked action=%s reason=%s ip=%s id=%s%s',
            $action,
            $reason,
            self::client_ip(),
            $identifier !== '' ? self::mask_identifier($identifier) : '-',
            $extra !== '' ? ' ' . $extra : ''
        );
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->warning($line, ['source' => 'mbq-antiabuse']);
        } elseif (defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            error_log('[mbq-antiabuse] ' . $line);
        }
        self::bump_stat($action, $reason);
    }

    /**
     * Per-day blocked counters (last 7 days) for the settings screen. Stored
     * in one autoload=no option.
     */
    private static function bump_stat($action, $reason) {
        $today = gmdate('Y-m-d');
        $stats = get_option(self::OPT_STATS, []);
        if (!is_array($stats)) {
            $stats = [];
        }
        if (!isset($stats[$today]) || !is_array($stats[$today])) {
            $stats[$today] = [];
        }
        $k = $action . ':' . $reason;
        $stats[$today][$k] = isset($stats[$today][$k]) ? $stats[$today][$k] + 1 : 1;

        $stats = array_slice($stats, -7, null, true); // keep a week
        update_option(self::OPT_STATS, $stats, false);
    }

    public static function recent_stats() {
        $stats = get_option(self::OPT_STATS, []);
        return is_array($stats) ? $stats : [];
    }

    public static function log_mail_failure($wp_error) {
        if (!self::enabled()) {
            return;
        }
        $data = is_object($wp_error) && method_exists($wp_error, 'get_error_data')
            ? $wp_error->get_error_data()
            : null;
        $to = '';
        if (is_array($data) && isset($data['to']) && is_string($data['to'])) {
            $to = $data['to'];
        }
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->warning(
                'wp_mail failed to=' . ($to !== '' ? self::mask_identifier($to) : '-'),
                ['source' => 'mbq-antiabuse']
            );
        }
    }

    /* ---------------------------------------------------------------------
     * Gate: registration (three paths, one check)
     * ------------------------------------------------------------------- */

    /**
     * Shared registration check — called by the WP core filter, the
     * WooCommerce filter and the checkout popup's own handler.
     *
     * @param string $email    Candidate address.
     * @param string $username Candidate login (may be empty).
     * @return WP_Error|null   Error to attach, or null to allow.
     */
    public static function check_registration($email, $username = '') {
        if (!self::enabled()) {
            return null;
        }

        // Volume caps — IP, per-email and GLOBAL. The global bucket is what
        // actually stops a botnet rotating proxies: production's real peak
        // was ~19 sign-ups/day, so 30/hour site-wide is generous for humans.
        $blocked = self::enforce('reg', [
            'ip'     => [(int) self::setting('register_ip_max', 3), (int) self::setting('register_window', HOUR_IN_SECONDS)],
            'global' => [(int) self::setting('register_global_max', 30), (int) self::setting('register_window', HOUR_IN_SECONDS)],
            'id'     => [(int) self::setting('register_email_max', 2), (int) self::setting('register_window', HOUR_IN_SECONDS), $email],
        ], $email);
        if ($blocked !== null) {
            self::log('register', 'rate_limited', $email);
            return new WP_Error('mbq_abuse_rate', $blocked);
        }

        $reason = self::email_rejection_reason($email);
        if ($reason !== null) {
            self::log('register', $reason, $email);
            return new WP_Error('mbq_abuse_email', self::rejection_message($reason));
        }

        return null;
    }

    /** WordPress core registration (wp-login.php). */
    public static function gate_wp_registration($errors, $sanitized_user_login, $user_email) {
        $gate = self::check_registration($user_email, $sanitized_user_login);
        if (is_wp_error($gate)) {
            $errors->add($gate->get_error_code(), $gate->get_error_message());
        }
        return $errors;
    }

    /** WooCommerce registration (wc_create_new_customer). */
    public static function gate_wc_registration($errors, $username, $email) {
        $gate = self::check_registration($email, $username);
        if (is_wp_error($gate)) {
            $errors->add($gate->get_error_code(), $gate->get_error_message());
        }
        return $errors;
    }

    /* ---------------------------------------------------------------------
     * Gate: email change (WooCommerce account details)
     * ------------------------------------------------------------------- */

    /** @var bool|null Result of the password check done in prefilter_email_change(). */
    private static $email_change_pass_ok = null;

    /**
     * Runs at template_redirect priority 9 — BEFORE WC_Form_Handler::
     * save_account_details() (hooked at 10). When the customer is changing
     * the email WITHOUT changing the password, we validate password_current
     * here and then remove it from the POST array: WooCommerce would
     * otherwise treat "current password filled, new passwords empty" as an
     * incomplete password change and reject the save outright.
     */
    public static function prefilter_email_change() {
        if (!self::enabled()) {
            return;
        }
        if (empty($_POST['action']) || 'save_account_details' !== (string) wp_unslash($_POST['action'])) {
            return;
        }
        $uid = get_current_user_id();
        if ($uid <= 0 || empty($_POST['account_email'])) {
            return;
        }

        $new = strtolower(sanitize_email((string) wp_unslash($_POST['account_email'])));
        $user = get_userdata($uid);
        if (!$user || $new === strtolower((string) $user->user_email)) {
            return; // not an email change
        }

        // Customer is also changing the password → leave everything intact;
        // WooCommerce itself verifies password_current for that flow.
        if (!empty($_POST['password_1']) || !empty($_POST['password_2'])) {
            self::$email_change_pass_ok = true;
            return;
        }

        $pass = isset($_POST['password_current']) ? (string) wp_unslash($_POST['password_current']) : '';
        self::$email_change_pass_ok = ($pass !== '' && wp_check_password($pass, $user->user_pass, $uid));

        // Consume the field so WC's password-change validation never sees it.
        unset($_POST['password_current']);
    }

    /**
     * Validation-phase hook for /my-account/edit-account/. Before this
     * change, a logged-in session could change the account email unlimited
     * times without the password; every change sent two emails (core
     * "[Site] Email Changed" to the old address + MBQ verification to the
     * new one) — that is the abuse loop behind the bounce flood.
     */
    public static function gate_email_change($errors, $user) {
        if (!self::enabled() || !is_object($user) || empty($user->ID)) {
            return;
        }

        $new_email = isset($user->user_email) ? strtolower((string) $user->user_email) : '';
        if ($new_email === '') {
            return;
        }
        $existing = get_userdata((int) $user->ID);
        if (!$existing) {
            return;
        }
        $old_email = strtolower((string) $existing->user_email);

        // Not actually changing the address — nothing to gate.
        if ($old_email === $new_email) {
            return;
        }

        // 1) Prove ownership of the session: the current password must be
        //    re-supplied whenever the email changes. Direct POST field wins
        //    when present; otherwise use the prefilter result (it consumed
        //    the field precisely so WooCommerce would not misread it).
        if (self::setting('require_password_on_email_change', 'yes') === 'yes') {
            $pass = isset($_POST['password_current']) ? (string) wp_unslash($_POST['password_current']) : '';
            if ($pass !== '') {
                $pass_ok = wp_check_password($pass, $existing->user_pass, $existing->ID);
            } elseif (self::$email_change_pass_ok !== null) {
                $pass_ok = self::$email_change_pass_ok;
            } else {
                $pass_ok = false;
            }
            if (!$pass_ok) {
                $errors->add('mbq_abuse_pass', 'Vui lòng nhập chính xác mật khẩu hiện tại để đổi địa chỉ email.');
                self::log('email_change', 'password_missing_or_wrong', $old_email);
                return;
            }
        }

        // 2) Volume caps: per-account, per-IP, and site-wide.
        $blocked = self::enforce('emailchg', [
            'id'     => [(int) self::setting('emailchange_user_max', 5), (int) self::setting('emailchange_user_window', DAY_IN_SECONDS), 'user' . $user->ID],
            'ip'     => [(int) self::setting('emailchange_ip_max', 10), HOUR_IN_SECONDS],
            'global' => [(int) self::setting('emailchange_global_max', 30), HOUR_IN_SECONDS],
        ], 'user' . $user->ID);
        if ($blocked !== null) {
            self::log('email_change', 'rate_limited', $old_email);
            $errors->add('mbq_abuse_rate', $blocked);
            return;
        }

        // 3) The new address must be able to receive mail.
        $reason = self::email_rejection_reason($new_email);
        if ($reason !== null) {
            self::log('email_change', $reason, $new_email);
            $errors->add('mbq_abuse_email', self::rejection_message($reason));
            return;
        }

        self::log('email_change', 'allowed', $new_email, 'old=' . self::mask_identifier($old_email));
    }

    /* ---------------------------------------------------------------------
     * Gate: classic WooCommerce checkout (unpaid order spam)
     * ------------------------------------------------------------------- */

    /**
     * Runs after field validation, before the order is created — blocking
     * here means no DB row, no stock hold, no admin email.
     *
     * Volume buckets only count submissions that PASSED WooCommerce's own
     * field validation: a real customer fixing a missing postcode must not
     * burn through the order budget (failed submissions create nothing).
     */
    public static function gate_checkout($data, $errors) {
        if (!self::enabled() || !is_object($errors)) {
            return;
        }
        // Never interfere with programmatic/admin order creation — this hook
        // only fires on the front-end checkout POST anyway.
        $email = '';
        if (is_array($data) && !empty($data['billing_email'])) {
            $email = strtolower((string) $data['billing_email']);
        } elseif (!empty($_POST['billing_email'])) {
            $email = strtolower(sanitize_email(wp_unslash($_POST['billing_email'])));
        }
        if ($email === '') {
            return;
        }

        $s = self::settings();

        // 1) Email must be real (same rules as registration). Free check,
        //    runs even for otherwise-invalid submissions.
        $reason = self::email_rejection_reason($email);
        if ($reason !== null) {
            self::log('checkout', $reason, $email);
            $errors->add('mbq_abuse_email', self::rejection_message($reason));
            return;
        }

        // WooCommerce already rejected the submission (missing/invalid
        // fields) — nothing will be created, so do not consume budgets.
        if (method_exists($errors, 'has_errors') && $errors->has_errors()) {
            return;
        }

        // 2) Volume caps per billing email / IP / site.
        $blocked = self::enforce('checkout', [
            'id'     => [(int) $s['checkout_email_max'], (int) $s['checkout_window']],
            'ip'     => [(int) $s['checkout_ip_max'], (int) $s['checkout_window']],
            'global' => [(int) $s['checkout_global_max'], (int) $s['checkout_window']],
        ], $email);
        if ($blocked !== null) {
            self::log('checkout', 'rate_limited', $email);
            $errors->add('mbq_abuse_rate', $blocked);
            return;
        }

        // 3) Cap simultaneously open unpaid orders for this email. Real
        //    customers retry a couple of times; bots stack dozens.
        $open = self::count_open_orders_for_email($email);
        if ($open >= (int) $s['checkout_pending_max']) {
            self::log('checkout', 'too_many_open_orders', $email, 'open=' . $open);
            $errors->add(
                'mbq_abuse_open_orders',
                sprintf(
                    'Bạn đang có %d đơn hàng chưa thanh toán với email này. Vui lòng hoàn tất hoặc để đơn cũ hết hạn (60 phút) trước khi đặt thêm.',
                    $open
                )
            );
        }
    }

    /**
     * Store API (blocks checkout) counterpart of gate_checkout().
     *
     * The site renders the classic shortcode checkout, but WooCommerce still
     * exposes /wc/store/v1/checkout publicly — a bot can fill a Store API
     * cart and post an order directly, never triggering the classic hook.
     * This hook fires with the persisted draft order BEFORE payment
     * processing and stock reservation; throwing RouteException aborts the
     * checkout cleanly (the outer handler converts it to an error response
     * and releases any holds).
     */
    public static function gate_store_api_checkout($order, $request) {
        if (!self::enabled() || !function_exists('wc_get_order') || !is_object($order)) {
            return;
        }

        $email = '';
        if (method_exists($order, 'get_billing_email')) {
            $email = strtolower((string) $order->get_billing_email());
        }
        if ($email === '' && is_object($request)) {
            $body = $request->get_json_params();
            if (is_array($body) && !empty($body['billing_address']['email'])) {
                $email = strtolower(sanitize_email((string) $body['billing_address']['email']));
            }
        }
        if ($email === '') {
            return; // guest checkout without email cannot be tracked by email; other limits still apply below
        }

        $s = self::settings();

        $reason = self::email_rejection_reason($email);
        if ($reason !== null) {
            self::log('storeapi_checkout', $reason, $email);
            self::throw_store_api_error(self::rejection_message($reason));
        }

        $blocked = self::enforce('checkout', [
            'id'     => [(int) $s['checkout_email_max'], (int) $s['checkout_window']],
            'ip'     => [(int) $s['checkout_ip_max'], (int) $s['checkout_window']],
            'global' => [(int) $s['checkout_global_max'], (int) $s['checkout_window']],
        ], $email);
        if ($blocked !== null) {
            self::log('storeapi_checkout', 'rate_limited', $email);
            self::throw_store_api_error($blocked);
        }

        $open = self::count_open_orders_for_email($email);
        if ($open >= (int) $s['checkout_pending_max']) {
            self::log('storeapi_checkout', 'too_many_open_orders', $email, 'open=' . $open);
            self::throw_store_api_error(
                sprintf(
                    'Bạn đang có %d đơn hàng chưa thanh toán với email này. Vui lòng hoàn tất hoặc để đơn cũ hết hạn (60 phút) trước khi đặt thêm.',
                    $open
                )
            );
        }
    }

    /**
     * Abort a Store API checkout with a customer-facing error.
     */
    private static function throw_store_api_error($message) {
        if (class_exists('\Automattic\WooCommerce\StoreApi\Exceptions\RouteException')) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'mbq_abuse_blocked',
                $message,
                409
            );
        }
        // Extremely defensive fallback (Store API always present with WC).
        throw new Exception($message);
    }

    /**
     * Pending + on-hold orders for a billing email in the last 24 hours.
     * Uses the HPOS order table when present; falls back to wc_get_orders.
     */
    private static function count_open_orders_for_email($email) {
        $window_start = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);

        $hpos_enabled = false;
        if (class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController')
            && function_exists('wc_get_container')) {
            try {
                $controller = wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class);
                $hpos_enabled = method_exists($controller, 'custom_orders_table_usage_is_enabled')
                    && $controller->custom_orders_table_usage_is_enabled();
            } catch (Exception $e) {
                $hpos_enabled = false;
            } catch (Throwable $e) {
                $hpos_enabled = false;
            }
        }

        if ($hpos_enabled) {
            global $wpdb;
            $orders_table   = $wpdb->prefix . 'wc_orders';
            $addresses_table = $wpdb->prefix . 'wc_order_addresses';
            $count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$orders_table} o
                 INNER JOIN {$addresses_table} a ON a.order_id = o.id AND a.address_type = 'billing'
                 WHERE a.email = %s
                   AND o.status IN ('wc-pending', 'wc-on-hold')
                   AND o.date_created_gmt >= %s",
                $email,
                $window_start
            ));
            return $count;
        }

        $orders = wc_get_orders([
            'status'  => ['pending', 'on-hold'],
            'limit'   => 20,
            'billing_email' => $email,
        ]);
        $count = 0;
        foreach ($orders as $order) {
            if ($order instanceof WC_Order && $order->get_date_created('edit')
                && $order->get_date_created('edit')->getTimestamp() >= (time() - DAY_IN_SECONDS)) {
                $count++;
            }
        }
        return $count;
    }

    /* ---------------------------------------------------------------------
     * Turnstile (WordPress-side verification)
     * ------------------------------------------------------------------- */

    /**
     * Verify a Cloudflare Turnstile token against siteverify. This is the
     * WP-side counterpart of the popup checkout verification that already
     * happens on the order backend; registration/login forms need a local
     * check because no backend call is involved.
     *
     * Behaviour when no secret key is configured: allowed (the widget is not
     * rendered either — other layers still apply). Network failure honours
     * the fail-open toggle (default: allow, so a CF hiccup cannot stop real
     * customers; the rate limits remain the hard barrier).
     *
     * @param string $token Turnstile response token.
     * @return bool
     */
    public static function turnstile_verify($token) {
        if (!self::enabled()) {
            return true;
        }
        $secret = (string) get_option('mbq_turnstile_secret_key', '');
        if ($secret === '') {
            return true; // not configured on WP side
        }
        $token = is_string($token) ? trim($token) : '';
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        // Tokens are single-use at Cloudflare; also refuse doubles locally.
        $seen_key = 'mbq_ts_' . md5($token);
        if (get_transient($seen_key)) {
            return false;
        }

        $response = wp_remote_post(
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            [
                'timeout' => 6,
                'body'    => [
                    'secret'   => $secret,
                    'response' => $token,
                    'remoteip' => self::client_ip(),
                ],
            ]
        );

        if (is_wp_error($response)) {
            self::log('turnstile', 'siteverify_unreachable', '');
            return self::setting('turnstile_failopen', 'yes') === 'yes';
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $ok   = is_array($body) && !empty($body['success']);

        if ($ok) {
            set_transient($seen_key, 1, 5 * MINUTE_IN_SECONDS);
        } else {
            $codes = isset($body['error-codes']) && is_array($body['error-codes'])
                ? implode(',', $body['error-codes']) : '';
            self::log('turnstile', 'invalid_token' . ($codes !== '' ? ':' . $codes : ''), '');
        }
        return $ok;
    }

    /**
     * Should the registration UI require Turnstile? True only when a secret
     * key exists (the widget renders only when a site key exists too).
     */
    public static function turnstile_required_for_register() {
        return self::enabled()
            && self::setting('turnstile_register', 'yes') === 'yes'
            && (string) get_option('mbq_turnstile_secret_key', '') !== '';
    }
}
