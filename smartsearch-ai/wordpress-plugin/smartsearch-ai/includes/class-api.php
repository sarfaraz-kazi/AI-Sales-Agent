<?php
/**
 * API communication class
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_API {
    
    private $api_url;
    private $api_key;
    
    public function __construct() {
        // In addon mode (alongside Lite) the URL and key come from WP options
        // set in Lite's settings page. Fall back to the compiled constant only
        // when running standalone (no Lite plugin active).
        $url = (string) get_option( 'smartsearch_pro_api_url', '' );
        $this->api_url = $url !== '' ? trailingslashit( $url ) : SMARTSEARCH_PRO_API_URL;

        // Key stored under different option names depending on which admin is active.
        $key = (string) get_option( 'smartsearch_pro_api_key', '' );
        if ( $key === '' ) {
            $key = (string) get_option( 'smartsearch_api_key', '' );
        }
        $this->api_key = $key;
    }
    
    /**
     * Make API request
     */
    public function request($endpoint, $method = 'GET', $body = null, $blocking = true) {
        if (empty($this->api_key)) {
            return new WP_Error('no_api_key', 'API key not configured');
        }
        
        $url = trailingslashit($this->api_url) . ltrim($endpoint, '/');
        
        $args = [
            'method'  => $method,
            'timeout' => $blocking ? 30 : 1,
            'blocking' => $blocking,
            'headers' => [
                'X-API-Key' => $this->api_key,
                'Content-Type' => 'application/json',
            ],
        ];
        
        if ($body !== null) {
            $args['body'] = json_encode($body);
        }
        
        $response = wp_remote_request($url, $args);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($code >= 400) {
            $message = isset($body['detail']) ? $body['detail'] : 'API request failed';
            return new WP_Error('api_error', $message, ['status' => $code]);
        }
        
        return $body;
    }
    
    /**
     * Search products (supports offset for API clients; shop integration uses a single bulk limit).
     */
    public function search($query, $limit = 8, $offset = 0, $in_stock_only = true) {
        return $this->request('search', 'POST', [
            'query' => $query,
            'limit' => (int) $limit,
            'offset' => (int) $offset,
            'in_stock_only' => (bool) $in_stock_only,
        ]);
    }
    
    /**
     * Sync single product
     */
    public function sync_product($product_data, $blocking = false) {
        return $this->request('products/upsert', 'POST', $product_data, $blocking);
    }
    
    /**
     * Sync batch of products
     */
    public function sync_batch($products) {
        return $this->request('products/sync/batch', 'POST', [
            'products' => $products,
        ]);
    }
    
    /**
     * Delete product
     */
    public function delete_product($product_id) {
        return $this->request("products/{$product_id}", 'DELETE');
    }
    
    /**
     * Get product count
     */
    public function get_product_count() {
        return $this->request('products/count');
    }
    
    /**
     * Get analytics stats
     */
    public function get_stats($days = 30) {
        return $this->request("track/stats?days={$days}");
    }
    
    /**
     * Track event
     */
    public function track_event($event_data) {
        return $this->request('track', 'POST', $event_data, false);
    }
    
    /**
     * Test API connection
     */
    public function test_connection() {
        $url = trailingslashit($this->api_url) . 'health';
        
        $response = wp_remote_get($url, [
            'timeout' => 10,
            'headers' => [
                'X-API-Key' => $this->api_key,
            ],
        ]);
        
        if (is_wp_error($response)) {
            return false;
        }
        
        return wp_remote_retrieve_response_code($response) === 200;
    }
}
