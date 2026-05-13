<?php
/**
 * Analytics tracking
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Tracker {
    
    public function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }
    
    public function register_routes() {
        register_rest_route('smartsearch/v1', '/track', [
            'methods' => 'POST',
            'callback' => [$this, 'track_event'],
            'permission_callback' => function ($request) {
                return SmartSearch_REST_Security::permission_with_nonce_and_ratelimit($request, 'track');
            },
        ]);
    }
    
    public function track_event($request) {
        global $wpdb;
        
        $event_type = sanitize_text_field($request->get_param('event'));
        $session_id = sanitize_text_field($request->get_param('session_id'));
        $product_id = intval($request->get_param('product_id'));
        $query = sanitize_text_field($request->get_param('query'));
        $results_count = intval($request->get_param('results_count'));
        
        $valid_events = ['search', 'click', 'add_to_cart', 'widget_open', 'widget_close'];
        if (!in_array($event_type, $valid_events)) {
            return new WP_Error('invalid_event', 'Invalid event type', ['status' => 400]);
        }
        
        $wpdb->insert(
            $wpdb->prefix . 'smartsearch_events',
            [
                'event_type' => $event_type,
                'session_id' => $session_id,
                'product_id' => $product_id > 0 ? $product_id : null,
                'query' => $query ?: null,
                'results_count' => $results_count,
                'created_at' => current_time('mysql'),
            ]
        );
        
        return rest_ensure_response(['success' => true]);
    }
}
