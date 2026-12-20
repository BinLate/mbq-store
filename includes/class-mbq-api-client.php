<?php
if (!defined('ABSPATH')) exit;

class MBQ_API_Client {
    private $api_url;
    private $api_key;

    /**
     * Order IDs are opaque backend identifiers. They are interpolated into
     * authenticated request paths, so anything outside this allowlist must be
     * rejected before a request is built — otherwise the caller controls the
     * endpoint and query string (confused-deputy / URL injection).
     *
     * @param mixed $order_id Raw identifier.
     * @return string Validated ID, or '' when invalid.
     */
    public static function validate_order_id($order_id) {
        if (!is_string($order_id) && !is_int($order_id)) {
            return '';
        }
        $order_id = trim((string) $order_id);
        if ($order_id === '' || strlen($order_id) > 64) {
            return '';
        }
        return preg_match('/^[A-Za-z0-9_-]+$/', $order_id) ? $order_id : '';
    }

    /**
     * Percent-encode a validated ID for use as a single path segment.
     */
    private static function path_segment($id) {
        return rawurlencode((string) $id);
    }

    public function __construct() {
        $api_url = get_option('mbq_api_url', 'http://localhost:8000');
        if (!empty($api_url) && !preg_match('#^https?://#i', $api_url)) {
            $api_url = 'https://' . $api_url;
        }
        $this->api_url = $api_url;
        $this->api_key = get_option('mbq_api_key', '');
    }

    /**
     * Sign a customer-scoped request.
     *
     * The backend rejects /customer/orders and /orders/{id}/delivery-secure
     * without proof that the caller holds the store API key, because an email
     * address alone is not proof of ownership. The signature binds purpose,
     * optional order id, the sorted email list and an expiry to the shared
     * secret, so a leaked response cannot be replayed against another mailbox.
     *
     * The payload layout must stay byte-identical to the backend's
     * store/services.py create_customer_assertion():
     *   "v1\n{purpose}\n{order_id}\n{emails}\n{expires}"
     *
     * @param string   $purpose  'customer-orders' or 'delivery-secure'.
     * @param string[] $emails   Customer mailbox(es) being claimed.
     * @param string   $order_id Order id; only used by delivery-secure.
     * @return string Assertion header value, or '' when it cannot be signed.
     */
    private function customer_assertion($purpose, $emails, $order_id = '') {
        $key = (string) $this->api_key;
        if ($key === '') {
            return '';
        }

        $normalized = [];
        foreach ((array) $emails as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '') $normalized[$email] = true;
        }
        $normalized = array_keys($normalized);
        sort($normalized, SORT_STRING);
        if (empty($normalized)) {
            return '';
        }

        $expires = time() + 300;
        $payload = "v1\n" . $purpose . "\n" . $order_id . "\n" . implode(',', $normalized) . "\n" . $expires;
        return $expires . '.' . hash_hmac('sha256', $payload, $key);
    }

    public function get_catalog() {
        return $this->request('GET', '/store/v1/catalog');
    }
    
    public function get_product($id) {
        $id = (int) $id;
        if ($id <= 0) {
            return ['error' => true, 'status_code' => 400, 'detail' => 'Invalid product ID'];
        }
        return $this->request('GET', "/store/v1/products/{$id}");
    }

    /**
     * Sellable stock for a bot product. Cached briefly so repeated button
     * presses do not hammer the backend (which may query supplier APIs).
     *
     * @param int $bot_product_id Bot-side product ID.
     * @return int|null Stock count, or null when it cannot be determined.
     */
    public function get_product_stock($bot_product_id) {
        $bot_product_id = (int) $bot_product_id;
        if ($bot_product_id <= 0) {
            return null;
        }

        $cache_key = 'mbq_stock_' . $bot_product_id;
        $cached    = get_transient($cache_key);
        if ($cached !== false) {
            return (int) $cached;
        }

        $response = $this->request('GET', "/store/v1/products/{$bot_product_id}/stock");
        if (!$response || isset($response['error']) || !array_key_exists('stock_available', $response)) {
            // Do not cache failures — the next click should retry.
            return null;
        }

        $stock = (int) $response['stock_available'];
        set_transient($cache_key, $stock, 30);
        return $stock;
    }

    /**
     * Read only the bot's explicitly verified, customer-display stock snapshot.
     * The checkout stock_available field is intentionally not used here: it may
     * contain the manual-fulfilment cap used by the order preflight contract.
     *
     * @param int $bot_product_id Bot-side product ID.
     * @return array{quantity:int|null,checked_at:int|null,expires_at:int|null}|null
     */
    public function get_product_stock_snapshot($bot_product_id) {
        $bot_product_id = (int) $bot_product_id;
        if ($bot_product_id <= 0) {
            return null;
        }

        // Reuse the deployed, read-only batch availability API. Its POST is a
        // stock query, never an order or a supplier purchase/refresh.
        $response = $this->request('POST', '/store/v1/stock-status', ['product_ids' => [$bot_product_id]], [], 0, 4, true);
        return $this->parse_product_stock_snapshot($response, $bot_product_id);
    }

    /** Existing availability sync uses the same authenticated batch response. */
    public function get_stock_snapshot($product_ids) {
        return $this->request('POST', '/store/v1/stock-status', ['product_ids' => array_values($product_ids)], [], 0, 15, true);
    }

    /** Pure parser; ingestion never renews the response's observation time. */
    public function parse_product_stock_snapshot($response, $bot_product_id) {
        $bot_product_id = (int) $bot_product_id;
        if ($bot_product_id <= 0) return null;
        if (!$response || isset($response['error']) || !is_array($response)) {
            return null;
        }

        if (($response['complete'] ?? null) !== true || !isset($response['products'])
            || !is_array($response['products']) || count($response['products']) !== 1) {
            return null;
        }
        $server_time = $response['_mbq_server_time'] ?? null;
        $response_age = $response['_mbq_response_age'] ?? null;
        $received_at = $response['_mbq_received_at'] ?? null;
        if (!is_int($received_at) || $received_at <= 0 || $received_at > time() + 5) return null;
        $response = reset($response['products']);
          if (!is_array($response) || !isset($response['product_id']) || !is_int($response['product_id']) || $response['product_id'] !== $bot_product_id) {
              return ['quantity' => null, 'checked_at' => null, 'expires_at' => null];
          }

        $quantity = $response['quantity'] ?? null;
        $checked_at = $response['checked_at'] ?? null;
        $expires_at = $response['expires_at'] ?? null;
        $stock_status = in_array($response['stock_status'] ?? '', ['instock', 'outofstock', 'unknown'], true)
            ? $response['stock_status'] : 'unknown';

        // Availability and an exact inventory count are independent. Inactive
        // products can be authoritatively unavailable without an exposed count.
        // This freshness describes the status response, never a supplier count.
        if ($stock_status === 'outofstock' && $quantity === null && $checked_at === null && $expires_at === null
            && is_int($response_age) && $response_age >= 0 && $response_age < 60) {
            $observed_at = $received_at - $response_age;
            if ($observed_at + 60 <= time()) return null;
            return ['quantity' => null, 'stock_status' => 'outofstock', 'checked_at' => $observed_at, 'expires_at' => $observed_at + 60];
        }

        if (
            !in_array($response['source'] ?? '', ['local', 'api', 'hybrid'], true)
              || !is_int($quantity)
              || $quantity < 0
              || !is_int($checked_at)
              || !is_int($expires_at)
              || $checked_at <= 0
              || $expires_at <= $checked_at
        ) {
            return ['quantity' => null, 'checked_at' => null, 'expires_at' => null];
        }

        // Source and LocalWP clocks may differ. Preserve the source age/TTL
        // using the authenticated response's HTTP Date, not a new lifetime.
        if (is_int($server_time)) {
            if ($checked_at > $server_time + 5 || $expires_at <= $server_time || $expires_at - $checked_at > 300) {
                return ['quantity' => null, 'checked_at' => null, 'expires_at' => null];
            }
            $offset = $received_at - $server_time;
            $checked_at += $offset;
            $expires_at += $offset;
        }

        return [
              'quantity' => $quantity,
                'stock_status' => $stock_status,
              'checked_at' => $checked_at,
              'expires_at' => min($expires_at, $received_at + 60),
        ];
    }

    /**
     * Read a customer-facing message template so the storefront shows the same
     * wording the admin edits on the bot's message-templates page.
     *
     * @param string $key    Template key (must be whitelisted server-side).
     * @param string $locale Locale code.
     * @return string|null Template body, or null when unavailable.
     */
    public function get_message_template($key, $locale = 'vi') {
        $key = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $key));
        if ($key === '') {
            return null;
        }

        $cache_key = 'mbq_tpl_' . md5($key . '|' . $locale);
        $cached    = get_transient($cache_key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->request('GET', '/store/v1/message-template/' . rawurlencode($key) . '?locale=' . rawurlencode($locale));
        if (!$response || isset($response['error']) || empty($response['body'])) {
            return null;
        }

        $body = (string) $response['body'];
        set_transient($cache_key, $body, 5 * MINUTE_IN_SECONDS);
        return $body;
    }

    public function create_order($data) {
        return $this->request('POST', '/store/v1/orders', $data);
    }

    public function quote_promotion_code($data) {
        return $this->request('POST', '/store/v1/promotion-code/quote', $data);
    }
    
    public function get_order_status($id, $email = null, $access_token = null) {
        $id = self::validate_order_id($id);
        if ($id === '') {
            return ['error' => true, 'status_code' => 400, 'detail' => 'Mã đơn hàng không hợp lệ.'];
        }
        $path = '/store/v1/orders/' . self::path_segment($id);
        if (!empty($email)) {
            $path .= '?email=' . rawurlencode($email);
        }
        $headers = !empty($access_token)
            ? ['X-Order-Access-Token' => (string) $access_token]
            : [];
        return $this->request('GET', $path, null, $headers);
    }
    
    public function get_delivery($id, $token) {
        $id = self::validate_order_id($id);
        if ($id === '') {
            return ['error' => true, 'status_code' => 400, 'detail' => 'Mã đơn hàng không hợp lệ.'];
        }
        if (!is_string($token) || !preg_match('/^[A-Za-z0-9_-]{32,256}$/D', $token)) {
            return ['error' => true, 'status_code' => 403, 'detail' => 'Link nhận hàng không hợp lệ.'];
        }
        return $this->request('POST', '/store/v1/orders/' . self::path_segment($id) . '/delivery', null, ['X-Delivery-Token' => $token]);
    }
    
    public function cancel_order($id, $email = null, $access_token = null) {
        $id = self::validate_order_id($id);
        if ($id === '') {
            return ['error' => true, 'status_code' => 400, 'detail' => 'Mã đơn hàng không hợp lệ.'];
        }
        $body = $email ? ['email' => $email, 'access_token' => $access_token] : null;
        return $this->request('POST', '/store/v1/orders/' . self::path_segment($id) . '/cancel', $body);
    }
    public function get_customer_orders($emails) {
        if (empty($emails)) return [];
        $email_str = implode(',', array_map('trim', $emails));
        $assertion = $this->customer_assertion('customer-orders', $emails);
        $headers = $assertion !== '' ? ['X-Customer-Assertion' => $assertion] : [];
        return $this->request('GET', '/store/v1/customer/orders?emails=' . rawurlencode($email_str), null, $headers);
    }
    
    public function get_delivery_secure($order_id, $emails) {
        if (empty($emails)) return null;
        $order_id = self::validate_order_id($order_id);
        if ($order_id === '') {
            return ['error' => true, 'status_code' => 400, 'detail' => 'Mã đơn hàng không hợp lệ.'];
        }
        $email_str = implode(',', array_map('trim', $emails));
        $assertion = $this->customer_assertion('delivery-secure', $emails, $order_id);
        $headers = $assertion !== '' ? ['X-Customer-Assertion' => $assertion] : [];
        return $this->request('GET', '/store/v1/orders/' . self::path_segment($order_id) . '/delivery-secure?emails=' . rawurlencode($email_str), null, $headers);
    }
    
    private function request($method, $path, $body = null, $extra_headers = [], $redirection = 0, $timeout = 15, $include_clock = false) {
        $args = [
            'method'  => $method,
            'headers' => array_merge(['X-API-Key' => $this->api_key], (array) $extra_headers),
            'timeout' => $timeout,
            'sslverify' => true,
            'redirection' => $redirection,
        ];
        if ($body) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }
        $url = rtrim($this->api_url, '/') . $path;
        
        $request_started = microtime(true);
        $response = wp_remote_request($url, $args);
        $request_elapsed = microtime(true) - $request_started;
        
        if (is_wp_error($response)) {
            // Transport messages may contain request URLs, emails or tokens.
            error_log('MBQ Store API transport failure');
            return [
                'error' => true,
                'status_code' => 500,
                'detail' => 'Không thể kết nối máy chủ. Vui lòng thử lại sau ít phút.',
                'turnstile_required' => false
            ];
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body_raw = wp_remote_retrieve_body($response);
        $decoded = json_decode($body_raw, true);
        
        if ($status_code >= 400) {
            // Never persist an upstream response body: delivery/error payloads
            // can contain customer data or access credentials.
            error_log('MBQ Store API HTTP failure: ' . (int) $status_code);
            $detail = isset($decoded['detail']) ? $decoded['detail'] : 'API Error';
            $turnstile_required = false;
            $error_code = '';
            
            if (is_array($detail)) {
                $turnstile_required = isset($detail['turnstile_required']) ? (bool)$detail['turnstile_required'] : false;
                $error_code = isset($detail['error_code']) ? (string) $detail['error_code'] : '';
                $detail = isset($detail['message']) ? $detail['message'] : 'API Error';
            }
            if ($status_code >= 500) {
                $detail = 'Máy chủ đang tạm thời gián đoạn. Vui lòng thử lại sau ít phút.';
            }
            
            return [
                'error' => true,
                'status_code' => $status_code,
                'detail' => $detail,
                'error_code' => $error_code,
                'turnstile_required' => $turnstile_required
            ];
        }
        
        if ($include_clock && is_array($decoded) && function_exists('wp_remote_retrieve_header')) {
            $date = wp_remote_retrieve_header($response, 'date');
            $server_time = is_string($date) ? strtotime($date) : false;
            $age = wp_remote_retrieve_header($response, 'age');
            // Always overwrite internal metadata; never accept similarly named
            // JSON fields as proof of transport freshness.
            unset($decoded['_mbq_server_time'], $decoded['_mbq_response_age'], $decoded['_mbq_received_at']);
            $decoded['_mbq_received_at'] = time();
            if ($age === '' || (is_scalar($age) && preg_match('/^\d+$/D', (string) $age))) {
                $response_age = (int) $age + (int) ceil($request_elapsed);
                $decoded['_mbq_response_age'] = $response_age;
                if ($server_time !== false) {
                    $decoded['_mbq_server_time'] = $server_time + $response_age;
                }
            }
        }
        return $decoded;
    }
}
