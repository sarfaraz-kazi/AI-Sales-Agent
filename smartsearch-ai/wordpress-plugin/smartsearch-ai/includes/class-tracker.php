<?php
/**
 * Event tracking
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Tracker {
    
    public function __construct() {
        add_action('wp_ajax_smartsearch_track', [$this, 'handle_tracking']);
        add_action('wp_ajax_nopriv_smartsearch_track', [$this, 'handle_tracking']);
        add_action('wp_ajax_smartsearch_add_to_cart', [$this, 'handle_add_to_cart']);
        add_action('wp_ajax_nopriv_smartsearch_add_to_cart', [$this, 'handle_add_to_cart']);
    }
    
    /**
     * Handle tracking events
     */
    public function handle_tracking() {
        check_ajax_referer('smartsearch_widget', 'nonce');
        
        global $wpdb;
        
        $event_type = sanitize_text_field($_POST['event'] ?? '');
        $session_id = sanitize_text_field($_POST['session_id'] ?? '');
        $product_id = intval($_POST['product_id'] ?? 0);
        $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        $page_url = esc_url_raw($_POST['page'] ?? '');
        $position = isset($_POST['position']) ? intval($_POST['position']) : null;
        $duration_seconds = isset($_POST['duration_seconds']) ? max(0, intval($_POST['duration_seconds'])) : null;
        
        $valid_events = ['widget_open', 'widget_close', 'query_sent', 'product_click', 'add_to_cart', 'search_no_results'];
        if (!in_array($event_type, $valid_events)) {
            wp_send_json_error('Invalid event type');
        }
        
        $row = [
            'event_type' => $event_type,
            'session_id' => $session_id,
            'product_id' => $product_id > 0 ? $product_id : null,
            'query' => $query !== '' ? $query : null,
            'page_url' => $page_url ?: null,
            'created_at' => current_time('mysql'),
        ];
        if ($position !== null) {
            $row['position'] = $position;
        }
        if ($duration_seconds !== null) {
            $row['duration_seconds'] = $duration_seconds;
        }
        $wpdb->insert($wpdb->prefix . 'smartsearch_events', $row);
        
        $api = new SmartSearch_API();
        $payload = [
            'event' => $event_type,
            'session_id' => $session_id,
            'product_id' => $product_id > 0 ? (string) $product_id : null,
            'query' => $query !== '' ? $query : null,
            'page' => $page_url ?: null,
        ];
        if ($position !== null) {
            $payload['position'] = $position;
        }
        if ($duration_seconds !== null) {
            $payload['duration_seconds'] = $duration_seconds;
        }
        $api->track_event($payload);
        
        wp_send_json_success();
    }
    
    /**
     * Handle add to cart from widget
     */
    public function handle_add_to_cart() {
        check_ajax_referer('smartsearch_widget', 'nonce');
        
        $product_id = intval($_POST['product_id'] ?? 0);
        $quantity = intval($_POST['quantity'] ?? 1);
        
        if ($product_id <= 0) {
            wp_send_json_error('Invalid product ID');
        }
        
        $product = wc_get_product($product_id);
        if (!$product) {
            wp_send_json_error('Product not found');
        }
        
        // Add to cart
        $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity);
        
        if ($cart_item_key) {
            // Track event
            $this->track_add_to_cart($product_id);
            
            wp_send_json_success([
                'message' => sprintf(__('%s added to cart', 'smartsearch-ai'), $product->get_name()),
                'cart_url' => wc_get_cart_url(),
                'cart_count' => WC()->cart->get_cart_contents_count(),
            ]);
        } else {
            wp_send_json_error('Could not add to cart');
        }
    }
    
    /**
     * Track add to cart event
     */
    private function track_add_to_cart($product_id) {
        global $wpdb;
        
        $wpdb->insert(
            $wpdb->prefix . 'smartsearch_events',
            [
                'event_type' => 'add_to_cart',
                'product_id' => $product_id,
                'created_at' => current_time('mysql'),
            ]
        );
    }
}
