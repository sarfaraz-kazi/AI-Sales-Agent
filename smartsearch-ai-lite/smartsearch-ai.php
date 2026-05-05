<?php
/**
 * Plugin Name: SmartSearch AI for WooCommerce
 * Plugin URI: [yoursite.com](https://yoursite.com/smartsearch)
 * Description: Conversational product search for WooCommerce - no external APIs required.
 * Version: 1.0.0
 * Author: Your Name
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 9.0
 * License: GPL v2 or later
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SMARTSEARCH_VERSION', '1.0.0');
define('SMARTSEARCH_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SMARTSEARCH_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Main plugin class
 */
final class SmartSearch_AI {
    
    private static $instance = null;
    
    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->check_requirements();
        $this->includes();
        $this->init_hooks();
    }
    
    private function check_requirements() {
        add_action('admin_init', function() {
            if (!class_exists('WooCommerce')) {
                add_action('admin_notices', function() {
                    echo '<div class="notice notice-error"><p><strong>SmartSearch AI</strong> requires WooCommerce to be installed and active.</p></div>';
                });
                deactivate_plugins(plugin_basename(__FILE__));
            }
        });
    }
    
    private function includes() {
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-parser.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-search.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-indexer.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-admin.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-widget.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-tracker.php';
    }
    
    private function init_hooks() {
        add_action('plugins_loaded', [$this, 'init']);
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);
    }
    
    public function init() {
        if (!class_exists('WooCommerce')) {
            return;
        }
        
        new SmartSearch_Admin();
        new SmartSearch_Indexer();
        new SmartSearch_Widget();
        new SmartSearch_Tracker();
        
        // Register REST API endpoint
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }
    
    public function register_rest_routes() {
        register_rest_route('smartsearch/v1', '/search', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_search'],
            'permission_callback' => '__return_true',
        ]);
    }
    
    public function handle_search($request) {
        $query = sanitize_text_field($request->get_param('query'));
        $limit = intval($request->get_param('limit')) ?: 8;
        
        if (empty($query) || strlen($query) < 2) {
            return new WP_Error('invalid_query', 'Query too short', ['status' => 400]);
        }
        
        $search = new SmartSearch_Search();
        $results = $search->search($query, $limit);
        
        return rest_ensure_response([
            'results' => $results['products'],
            'total' => $results['total'],
            'parsed' => $results['parsed'],
        ]);
    }
    
    public function activate() {
        $this->create_tables();
        
        // Set default options
        add_option('smartsearch_enabled', '1');
        add_option('smartsearch_position', 'bottom-right');
        add_option('smartsearch_color', '#6B4EFF');
        add_option('smartsearch_title', 'Find Products');
        add_option('smartsearch_placeholder', 'Describe what you\'re looking for...');
        
        // Schedule index build
        if (!wp_next_scheduled('smartsearch_build_index')) {
            wp_schedule_single_event(time() + 60, 'smartsearch_build_index');
        }
        
        flush_rewrite_rules();
    }
    
    public function deactivate() {
        wp_clear_scheduled_hook('smartsearch_build_index');
        wp_clear_scheduled_hook('smartsearch_daily_index');
        flush_rewrite_rules();
    }
    
    private function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Search index table
        $table_index = $wpdb->prefix . 'smartsearch_index';
        $sql_index = "CREATE TABLE IF NOT EXISTS $table_index (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            product_id BIGINT UNSIGNED NOT NULL,
            term VARCHAR(100) NOT NULL,
            term_type VARCHAR(20) NOT NULL,
            weight FLOAT DEFAULT 1.0,
            INDEX idx_term (term(50)),
            INDEX idx_product (product_id),
            INDEX idx_type (term_type),
            UNIQUE KEY unique_entry (product_id, term, term_type)
        ) $charset_collate;";
        
        // Analytics table
        $table_events = $wpdb->prefix . 'smartsearch_events';
        $sql_events = "CREATE TABLE IF NOT EXISTS $table_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            event_type VARCHAR(50) NOT NULL,
            session_id VARCHAR(100),
            product_id BIGINT UNSIGNED,
            query TEXT,
            results_count INT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_event (event_type),
            INDEX idx_date (created_at)
        ) $charset_collate;";
        
        // Synonyms table
        $table_synonyms = $wpdb->prefix . 'smartsearch_synonyms';
        $sql_synonyms = "CREATE TABLE IF NOT EXISTS $table_synonyms (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            term VARCHAR(100) NOT NULL,
            synonym VARCHAR(100) NOT NULL,
            UNIQUE KEY unique_pair (term, synonym),
            INDEX idx_term (term)
        ) $charset_collate;";
        
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_index);
        dbDelta($sql_events);
        dbDelta($sql_synonyms);
        
        // Insert default synonyms
        $this->insert_default_synonyms();
    }
    
    private function insert_default_synonyms() {
        global $wpdb;
        $table = $wpdb->prefix . 'smartsearch_synonyms';
        
        $synonyms = [
            // Colors
            ['red', 'lal'], ['red', 'maroon'], ['red', 'crimson'],
            ['blue', 'neela'], ['blue', 'navy'], ['blue', 'azure'],
            ['green', 'hara'], ['green', 'olive'], ['green', 'emerald'],
            ['white', 'safed'], ['white', 'ivory'], ['white', 'cream'],
            ['black', 'kala'], ['black', 'dark'],
            ['yellow', 'peela'], ['yellow', 'gold'], ['yellow', 'golden'],
            ['pink', 'gulabi'], ['pink', 'rose'],
            
            // Occasions
            ['wedding', 'shaadi'], ['wedding', 'marriage'], ['wedding', 'bridal'],
            ['party', 'celebration'], ['party', 'festive'],
            ['casual', 'daily'], ['casual', 'everyday'],
            ['formal', 'office'], ['formal', 'professional'],
            
            // Categories
            ['dress', 'frock'], ['dress', 'gown'],
            ['shirt', 'top'], ['shirt', 'blouse'],
            ['pants', 'trousers'], ['pants', 'jeans'],
            ['saree', 'sari'],
            ['shoes', 'footwear'], ['shoes', 'sandals'],
            
            // Common terms
            ['cheap', 'budget'], ['cheap', 'affordable'],
            ['expensive', 'premium'], ['expensive', 'luxury'],
            ['gift', 'present'], ['gift', 'gifting'],
            ['men', 'gents'], ['men', 'male'],
            ['women', 'ladies'], ['women', 'female'],
            ['kids', 'children'], ['kids', 'child'],
        ];
        
        foreach ($synonyms as $pair) {
            $wpdb->replace($table, [
                'term' => $pair[0],
                'synonym' => $pair[1],
            ]);
            // Also add reverse
            $wpdb->replace($table, [
                'term' => $pair[1],
                'synonym' => $pair[0],
            ]);
        }
    }
}

// Initialize
function smartsearch_ai() {
    return SmartSearch_AI::instance();
}
smartsearch_ai();
