<?php
/**
 * Plugin Name: SmartSearch Lite for WooCommerce
 * Plugin URI: https://plugatiq.com
 * Description: On-store smart product search (keyword index + synonyms). Upgrade to SmartSearch AI Pro for semantic / hosted AI search.
 * Version: 1.0.0
 * Text Domain: smartsearch-lite
 * Author: Plugatiq
 * Author URI: https://plugatiq.com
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

/**
 * Declare compatibility with WooCommerce features (HPOS, etc.) to clear admin warnings.
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }
});

define('SMARTSEARCH_VERSION', '1.0.2');
define('SMARTSEARCH_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SMARTSEARCH_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once SMARTSEARCH_PLUGIN_DIR . 'includes/functions.php';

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
            if (!class_exists('WooCommerce') && current_user_can('activate_plugins')) {
                add_action('admin_notices', function() {
                    echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'SmartSearch AI Lite', 'smartsearch-lite' ) . '</strong> ' . esc_html__( 'requires WooCommerce to be installed and active.', 'smartsearch-lite' ) . '</p></div>';
                });
                deactivate_plugins(plugin_basename(__FILE__));
            }
        });
    }
    
    private function includes() {
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-rest-security.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-license.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-parser.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-search.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-indexer.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-admin.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-widget.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-tracker.php';
        require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-shop-search.php';
    }
    
    private function init_hooks() {
        add_action('plugins_loaded', [$this, 'init']);
        add_filter('cron_schedules', [$this, 'add_cron_schedules']);
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);
    }

    public function add_cron_schedules(array $schedules): array {
        if (!isset($schedules['weekly'])) {
            $schedules['weekly'] = [
                'interval' => WEEK_IN_SECONDS,
                'display'  => __('Once Weekly', 'smartsearch-lite'),
            ];
        }
        return $schedules;
    }
    
    public function init() {
        if (!class_exists('WooCommerce')) {
            return;
        }
        
        new SmartSearch_License();
        new SmartSearch_Admin();
        new SmartSearch_Indexer();
        new SmartSearch_Widget();
        new SmartSearch_Tracker();
        new SmartSearch_Shop_Search();

        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('init', [$this, 'maybe_schedule_index_if_empty'], 30);
    }

    /**
     * If the index was never built (e.g. cron delayed), queue a build so search works quickly.
     */
    public function maybe_schedule_index_if_empty() {
        if (!class_exists('WooCommerce') || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'smartsearch_index';
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");
        if ($count > 0) {
            return;
        }
        if (wp_next_scheduled('smartsearch_build_index')) {
            return;
        }
        $products_exist = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' LIMIT 1"
        );
        if ($products_exist < 1) {
            return;
        }
        wp_schedule_single_event(time() + 2, 'smartsearch_build_index');
    }
    
    public function register_rest_routes() {
        register_rest_route('smartsearch/v1', '/search', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_search'],
            'permission_callback' => function ($request) {
                return SmartSearch_REST_Security::permission_with_nonce_and_ratelimit($request, 'search');
            },
        ]);

        register_rest_route('smartsearch/v1', '/suggestions', [
            'methods' => 'GET',
            'callback' => [$this, 'handle_suggestions'],
            'permission_callback' => function ($request) {
                return SmartSearch_REST_Security::permission_with_nonce_and_ratelimit($request, 'search');
            },
        ]);
    }

    public function handle_suggestions($request) {
        global $wpdb;

        $q = sanitize_text_field($request->get_param('q'));
        if ($q === '' || mb_strlen($q) < 1) {
            return rest_ensure_response([]);
        }

        $table = $wpdb->prefix . 'smartsearch_events';
        $like = $wpdb->esc_like($q) . '%';
        $sql = $wpdb->prepare(
            "SELECT DISTINCT query FROM `{$table}` WHERE event_type = %s AND query LIKE %s AND query IS NOT NULL AND query != '' ORDER BY created_at DESC LIMIT 12",
            'search',
            $like
        );
        $rows = $wpdb->get_col($sql);

        return rest_ensure_response(array_values(array_unique(array_map('sanitize_text_field', $rows))));
    }
    
    public function handle_search($request) {
        $query = sanitize_text_field($request->get_param('query'));
        $limit = (int) $request->get_param('limit');
        if ($limit < 1) {
            $limit = 8;
        }
        $limit = min(500, $limit);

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
        add_option('smartsearch_shop_search_integration', '1');

        // Schedule index build soon (large catalogs still use cron; admin can rebuild from settings).
        if (!wp_next_scheduled('smartsearch_build_index')) {
            wp_schedule_single_event(time() + 5, 'smartsearch_build_index');
        }

        if (!wp_next_scheduled('smartsearch_daily_index')) {
            wp_schedule_event(strtotime('tomorrow 3:00am'), 'daily', 'smartsearch_daily_index');
        }

        if (!wp_next_scheduled('smartsearch_license_periodic_check')) {
            wp_schedule_event(time() + WEEK_IN_SECONDS, 'weekly', 'smartsearch_license_periodic_check');
        }

        flush_rewrite_rules();
    }
    
    public function deactivate() {
        wp_clear_scheduled_hook('smartsearch_build_index');
        wp_clear_scheduled_hook('smartsearch_daily_index');
        wp_clear_scheduled_hook('smartsearch_license_periodic_check');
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
