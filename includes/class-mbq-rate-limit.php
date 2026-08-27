<?php
if (!defined('ABSPATH')) exit;

/**
 * Lightweight transient-based rate limiter shared by every public MBQ
 * AJAX endpoint. Counters are keyed by bucket name + client IP.
 */
class MBQ_Rate_Limit {

	/**
	 * Best-effort client IP (only used to shard counters).
	 */
	public static function client_ip() {
		$ip = isset($_SERVER['REMOTE_ADDR']) ? (string) wp_unslash($_SERVER['REMOTE_ADDR']) : '';
		if ($ip === '') {
			return 'unknown';
		}
		return preg_match('/^[0-9a-fA-F:.]+$/', $ip) ? $ip : 'unknown';
	}

	private static function key($bucket) {
		return 'mbq_rl_' . md5($bucket . '|' . self::client_ip());
	}

	/**
	 * Record one hit against a bucket.
	 *
	 * @param string $bucket          Logical action name (login, register...).
	 * @param int    $max             Allowed hits per window.
	 * @param int    $window_seconds  Window length.
	 * @return bool True when still under the limit, false when blocked.
	 */
	public static function hit($bucket, $max, $window_seconds) {
		$key      = self::key($bucket);
		$attempts = (int) get_transient($key);

		if ($attempts >= (int) $max) {
			return false;
		}

		set_transient($key, $attempts + 1, (int) $window_seconds);
		return true;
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