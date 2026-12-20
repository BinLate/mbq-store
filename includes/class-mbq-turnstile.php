<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Strict Cloudflare Turnstile verification for MBQ popup and guest checkout. */
class MBQ_Turnstile {
    const ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    const MAX_TOKEN_AGE = 300;

    public static function site_key() {
        if (defined('MBQ_TURNSTILE_SITE_KEY') && is_string(MBQ_TURNSTILE_SITE_KEY) && trim(MBQ_TURNSTILE_SITE_KEY) !== '') {
            return trim(MBQ_TURNSTILE_SITE_KEY);
        }
        $key = get_option('mbq_turnstile_site_key', '');
        return is_string($key) ? trim($key) : '';
    }

    private static function secret_key() {
        if (defined('MBQ_TURNSTILE_SECRET_KEY') && is_string(MBQ_TURNSTILE_SECRET_KEY) && trim(MBQ_TURNSTILE_SECRET_KEY) !== '') {
            return trim(MBQ_TURNSTILE_SECRET_KEY);
        }
        $key = get_option('mbq_turnstile_secret_key', '');
        return is_string($key) ? trim($key) : '';
    }

    public static function configured() {
        return self::site_key() !== '' && self::secret_key() !== '';
    }

    /**
     * Verify one token for exactly one MBQ flow. Cloudflare enforces expiry and
     * single use; hostname, action and challenge timestamp are checked locally.
     * This deliberately does not honor Anti_Abuse fail-open settings.
     */
    public static function verify($token, $expected_action) {
        $actions = ['mbq_guest_checkout', 'mbq_login', 'mbq_register'];
        if (!is_string($token) || trim($token) === '' || strlen($token) > 2048
            || !is_string($expected_action) || !in_array($expected_action, $actions, true)
            || !self::configured()) {
            return false;
        }

        $response = wp_remote_post(self::ENDPOINT, [
            'timeout' => 8,
            'redirection' => 0,
            'body' => [
                'secret' => self::secret_key(),
                'response' => trim($token),
            ],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return false;
        }

        $result = json_decode(wp_remote_retrieve_body($response));
        if (!is_object($result) || !isset($result->success) || $result->success !== true
            || !isset($result->hostname) || !is_string($result->hostname)
            || !isset($result->action) || !is_string($result->action)
            || !isset($result->challenge_ts) || !is_string($result->challenge_ts)) {
            return false;
        }

        $expected_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        if ($expected_host === '' || !hash_equals($expected_host, strtolower($result->hostname))
            || !hash_equals($expected_action, $result->action)) {
            return false;
        }

        $challenge_time = strtotime($result->challenge_ts);
        $now = time();
        return $challenge_time !== false && $challenge_time <= $now && ($now - $challenge_time) <= self::MAX_TOKEN_AGE;
    }
}
