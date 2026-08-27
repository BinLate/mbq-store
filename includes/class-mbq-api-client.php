<?php
if (!defined('ABSPATH')) exit;

class MBQ_API_Client {
    private $api_url;
    private $api_key;
    
    public function __construct() {
        $api_url = get_option('mbq_api_url', 'http://localhost:8000');
        if (!empty($api_url) && !preg_match('#^https?://#i', $api_url)) {
            $api_url = 'https://' . $api_url;
        }
        $this->api_url = $api_url;
        $this->api_key = get_option('mbq_api_key', '');
    }
    
    public function get_catalog() {
        return $this->request('GET', '/store/v1/catalog');
    }
    
    public function get_product($id) {
        return $this->request('GET', "/store/v1/products/{$id}");
    }
    
    public function create_order($data) {
        return $this->request('POST', '/store/v1/orders', $data);
    }
    
    public function get_order_status($id, $email = null) {
        $path = "/store/v1/orders/{$id}";
        if (!empty($email)) {
            $path .= '?email=' . rawurlencode($email);
        }
        return $this->request('GET', $path);
    }
    
    public function get_delivery($id, $token) {
        return $this->request('GET', "/store/v1/orders/{$id}/delivery?token={$token}");
    }
    
    public function cancel_order($id, $email = null) {
        $body = $email ? ['email' => $email] : null;
        return $this->request('POST', "/store/v1/orders/{$id}/cancel", $body);
    }
    public function get_customer_orders($emails) {
        if (empty($emails)) return [];
        $email_str = implode(',', array_map('trim', $emails));
        return $this->request('GET', '/store/v1/customer/orders?emails=' . urlencode($email_str));
    }
    
    public function get_delivery_secure($order_id, $emails) {
        if (empty($emails)) return null;
        $email_str = implode(',', array_map('trim', $emails));
        return $this->request('GET', "/store/v1/orders/{$order_id}/delivery-secure?emails=" . urlencode($email_str));
    }
    
    private function request($method, $path, $body = null) {
        $args = [
            'method'  => $method,
            'headers' => ['X-API-Key' => $this->api_key],
            'timeout' => 15,
            'sslverify' => true,
        ];
        if ($body) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }
        $url = rtrim($this->api_url, '/') . $path;
        
        $response = wp_remote_request($url, $args);
        
        if (is_wp_error($response)) {
            $err_msg = $response->get_error_message();
            error_log('MBQ Store API Error: ' . $err_msg);
            return [
                'error' => true,
                'status_code' => 500,
                'detail' => 'Lỗi kết nối máy chủ VPS: ' . $err_msg,
                'turnstile_required' => false
            ];
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body_raw = wp_remote_retrieve_body($response);
        $decoded = json_decode($body_raw, true);
        
        if ($status_code >= 400) {
            error_log('MBQ Store API Error (' . $status_code . '): ' . $body_raw);
            $detail = isset($decoded['detail']) ? $decoded['detail'] : 'API Error';
            $turnstile_required = false;
            
            if (is_array($detail)) {
                $turnstile_required = isset($detail['turnstile_required']) ? (bool)$detail['turnstile_required'] : false;
                $detail = isset($detail['message']) ? $detail['message'] : 'API Error';
            }
            
            return [
                'error' => true,
                'status_code' => $status_code,
                'detail' => $detail,
                'turnstile_required' => $turnstile_required
            ];
        }
        
        return $decoded;
    }
}
