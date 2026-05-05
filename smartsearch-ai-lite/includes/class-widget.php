<?php
/**
 * Frontend widget
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Widget {
    
    public function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('wp_footer', [$this, 'render_widget']);
    }
    
    private function should_show() {
        if (get_option('smartsearch_enabled', '1') !== '1') {
            return false;
        }
        
        if (get_option('smartsearch_show_mobile', '1') !== '1' && wp_is_mobile()) {
            return false;
        }
        
        // Only show on WooCommerce pages or if WC is active
        if (!class_exists('WooCommerce')) {
            return false;
        }
        
        return true;
    }
    
    public function enqueue_scripts() {
        if (!$this->should_show()) {
            return;
        }
        
        wp_enqueue_style(
            'smartsearch-widget',
            SMARTSEARCH_PLUGIN_URL . 'assets/css/widget.css',
            [],
            SMARTSEARCH_VERSION
        );
        
        wp_enqueue_script(
            'smartsearch-widget',
            SMARTSEARCH_PLUGIN_URL . 'assets/js/widget.js',
            [],
            SMARTSEARCH_VERSION,
            true
        );
        
        wp_localize_script('smartsearch-widget', 'SmartSearchConfig', [
            'restUrl' => rest_url('smartsearch/v1/'),
            'nonce' => wp_create_nonce('wp_rest'),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'position' => get_option('smartsearch_position', 'bottom-right'),
            'color' => get_option('smartsearch_color', '#6B4EFF'),
            'title' => get_option('smartsearch_title', 'Find Products'),
            'placeholder' => get_option('smartsearch_placeholder', "Describe what you're looking for..."),
            'currency' => get_woocommerce_currency_symbol(),
        ]);
    }
    
    public function render_widget() {
        if (!$this->should_show()) {
            return;
        }
        
        echo '<div id="smartsearch-root"></div>';
    }
}
