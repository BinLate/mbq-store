<?php
if (!defined('ABSPATH')) exit;

/**
 * Rate limiter shared by every public MBQ AJAX endpoint.
 *
 * Counters live in a dedicated table so increments are atomic across workers
 * (transient read-then-write was racy: parallel requests all read the same
 * value and overwrote each other, letting callers exceed the limit).
 *
 * The limiter fails closed whenever its atomic counter table cannot be
 * confirmed. A transient read/modify/write fallback is not safe for security
 * buckets because concurrent requests can exceed the configured limit.
 */
class MBQ_Rate_Limit {

    const TABLE_VERSION_OPTION = 'mbq_rate_limit_db_version';
    const TABLE_VERSION        = '1.0.0';

    /** @var object|null Database object whose counter table was verified this request. */
    private static $verified_table_db = null;

    /**
     * Best-effort client IP (only used to shard counters).
     * Prefers CF-Connecting-IP when the admin has confirmed the origin only
     * accepts traffic routed through Cloudflare (option "mbq_abuse_trust_cf_ip").
     * X-Forwarded-For is never read — it is caller-controlled.
     */
    public static function client_ip() {
        if (get_option('mbq_abuse_trust_cf_ip', 'no') === 'yes' && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = trim((string) wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']));
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) wp_unslash($_SERVER['REMOTE_ADDR']) : '';
        if ($ip === '') {
            return 'unknown';
        }
        return preg_match('/^[0-9a-fA-F:.]+$/', $ip) ? $ip : 'unknown';
    }

    /**
     * Full table name.
     */
    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'mbq_rate_limit';
    }

    /**
     * Create/upgrade the counter table. Safe to call on every request — the
     * version option short-circuits once the schema is current.
     */
    public static function maybe_install_table() {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !isset($wpdb->prefix)
            || !method_exists($wpdb, 'get_var') || !method_exists($wpdb, 'prepare')) {
            return false;
        }

        if (self::$verified_table_db === $wpdb) {
            return true;
        }

        $table   = self::table();

        // Never trust the version option alone: an operator, failed restore,
        // or partial migration can leave it set after the table disappears.
        if (get_option(self::TABLE_VERSION_OPTION) === self::TABLE_VERSION) {
            try {
                $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
                if ($exists === $table && empty($wpdb->last_error)) {
                    self::$verified_table_db = $wpdb;
                    return true;
                }
                return false;
            } catch (Throwable $error) {
                return false;
            }
        }

        $charset = $wpdb->get_charset_collate();

        try {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta(
                "CREATE TABLE {$table} (
                    rl_key varchar(64) NOT NULL,
                    hits int unsigned NOT NULL DEFAULT 0,
                    expires_at int unsigned NOT NULL DEFAULT 0,
                    PRIMARY KEY  (rl_key),
                    KEY expires_at (expires_at)
                ) {$charset};"
            );

            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists === $table && empty($wpdb->last_error)) {
                update_option(self::TABLE_VERSION_OPTION, self::TABLE_VERSION, false);
                self::$verified_table_db = $wpdb;
                return true;
            }
        } catch (Throwable $error) {
            return false;
        }

        return false;
    }

    /**
     * Counter key for a bucket + shard (IP by default).
     *
     * @param string $bucket Logical action name (login, register...).
     * @param string $shard  Extra dimension, e.g. an email hash.
     */
    private static function key($bucket, $shard = '') {
        return 'mbq_rl_' . md5($bucket . '|' . ($shard !== '' ? $shard : self::client_ip()));
    }

    /**
     * Record one hit against a bucket.
     *
     * @param string $bucket          Logical action name.
     * @param int    $max             Allowed hits per window.
     * @param int    $window_seconds  Window length.
     * @param string $shard           Optional extra dimension (email, order...).
     * @return bool True when still under the limit, false when blocked.
     */
    public static function hit($bucket, $max, $window_seconds, $shard = '') {
        $max = (int) $max;
        if ($max < 1) {
            return false;
        }

        $key = self::key($bucket, $shard);

        if (!self::maybe_install_table()) {
            return false;
        }

        global $wpdb;
        $table   = self::table();
        $now     = time();
        $expires = $now + (int) $window_seconds;

        try {
            // Single statement: reset an expired window, otherwise increment.
            // MySQL serialises the row lock, so concurrent requests cannot
            // both observe the same pre-increment value.
            $result = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$table} (rl_key, hits, expires_at)
                 VALUES (%s, 1, %d)
                 ON DUPLICATE KEY UPDATE
                    hits       = IF(expires_at < %d, 1, hits + 1),
                    expires_at = IF(expires_at < %d, %d, expires_at)",
                $key,
                $expires,
                $now,
                $now,
                $expires
            ));

            if ($result === false || !empty($wpdb->last_error)) {
                return false;
            }

            $raw_hits = $wpdb->get_var($wpdb->prepare(
                "SELECT hits FROM {$table} WHERE rl_key = %s",
                $key
            ));

            if (!empty($wpdb->last_error) || !is_numeric($raw_hits) || (int) $raw_hits < 1) {
                return false;
            }

            $hits = (int) $raw_hits;
            self::maybe_cleanup($table);
            return $hits <= $max;
        } catch (Throwable $error) {
            return false;
        }
    }

    /**
     * Peek at a bucket WITHOUT counting a hit.
     *
     * @return bool True when the counter is still strictly under $max
     *              (gate semantics: the (max+1)-th attempt is refused).
     */
    public static function under($bucket, $max, $window_seconds, $shard = '') {
        $max = (int) $max;
        if ($max < 1) {
            return false;
        }
        $key = self::key($bucket, $shard);

        if (!self::maybe_install_table()) {
            return false;
        }

        global $wpdb;
        $table = self::table();
        try {
            $hits = $wpdb->get_var($wpdb->prepare(
                "SELECT hits FROM {$table} WHERE rl_key = %s AND expires_at >= %d",
                $key,
                time()
            ));

            // NULL without a DB error means there is no active window yet.
            // Query failures and malformed values must block the operation.
            if (!empty($wpdb->last_error) || $hits === false) {
                return false;
            }
            if ($hits === null) {
                return true;
            }
            if (!is_numeric($hits) || (int) $hits < 0) {
                return false;
            }

            return (int) $hits < $max;
        } catch (Throwable $error) {
            return false;
        }
    }

    /**
     * Clear a bucket (e.g. the per-username failure counter after a
     * successful login).
     */
    public static function reset($bucket, $shard = '') {
        $key = self::key($bucket, $shard);
        if (self::maybe_install_table()) {
            global $wpdb;
            $table = self::table();
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE rl_key = %s",
                $key
            ));
            return;
        }
        delete_transient($key);
    }

    /**
     * Delete expired rows occasionally so the table cannot grow forever.
     */
    private static function maybe_cleanup($table) {
        if (random_int(1, 50) !== 1) {
            return;
        }
        global $wpdb;
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE expires_at < %d", time()));
    }

    public static function blocked_message($custom = '') {
        return '' !== $custom ? $custom : 'Bạn đã thao tác quá nhiều lần. Vui lòng thử lại sau ít phút.';
    }

    /**
     * Anti-bot heuristics: honeypot must stay empty and submissions faster
     * than a human can fill a form are rejected. A missing form_ts is
     * tolerated for backward compatibility with cached HTML.
     *
     * @return bool True when the request looks automated.
     */
    public static function looks_like_bot($form_ts, $honeypot, $min_ms = 1200) {
        if (is_string($honeypot) && '' !== trim($honeypot)) {
            return true;
        }

        $form_ts = (int) $form_ts;
        if ($form_ts > 0) {
            $elapsed = (int) round(microtime(true) * 1000) - $form_ts;
            if ($elapsed >= 0 && $elapsed < $min_ms) {
                return true;
            }
        }

        return false;
    }
}
