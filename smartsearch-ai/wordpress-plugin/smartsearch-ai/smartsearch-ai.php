<?php
/**
 * Plugin Name: SmartSearch AI for WooCommerce
 * Plugin URI: [yoursite.com](https://yoursite.com/smartsearch)
 * Description: AI-powered conversational product discovery for WooCommerce stores. Customers describe what they want in natural language and get instant, relevant results.
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: [yoursite.com](https://yoursite.com)
 * License: GPL v2 or later
 * License URI: [gnu.org](https://www.gnu.org/licenses/gpl-2.0.html)
 * Text Domain: smartsearch-ai
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 9.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('SMARTSEARCH_VERSION', '1.0.0');
define('SMARTSEARCH_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SMARTSEARCH_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SMARTSEARCH_API_URL', '[api.yourserver.com](https://api.yourserver.com/v1/)'); // Change this

/**
 * Check if WooCommerce is active
 */
function smartsearch_check_woocommerce() {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function() {
            ?>
            <div class="notice notice-error">
                <p><?php _e('SmartSearch AI requires WooCommerce to be installed and active.', 'smartsearch-ai'); ?></p>
            </div>
            <?php
        });
        return false;
    }
    return true;
}

/**
 * Initialize plugin
 */
function smartsearch_init() {
    if (!smartsearch_check_woocommerce()) {
        return;
    }

    // Load classes
    require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-api.php';
    require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-admin.php';
    require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-sync.php';
    require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-webhooks.php';
    require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-widget.php';
    require_once SMARTSEARCH_PLUGIN_DIR . 'includes/class-tracker.php';

    // Initialize components
    new SmartSearch_Admin();
    new SmartSearch_Sync();
    new SmartSearch_Webhooks();
    new SmartSearch_Widget();
    new SmartSearch_Tracker();
}
add_action('plugins_loaded', 'smartsearch_init');

/**
 * Plugin activation
 */
function smartsearch_activate() {
    // Create custom tables
    smartsearch_create_tables();
    
    // Schedule initial sync after 30 seconds
    if (!wp_next_scheduled('smartsearch_initial_sync')) {
        wp_schedule_single_event(time() + 30, 'smartsearch_initial_sync');
    }
    
    // Set default options
    add_option('smartsearch_position', 'bottom-right');
    add_option('smartsearch_color', '#6B4EFF');
    add_option('smartsearch_title', 'Find Products');
    add_option('smartsearch_placeholder', 'What are you looking for?');
    add_option('smartsearch_language', 'en');
    add_option('smartsearch_show_mobile', '1');
    add_option('smartsearch_ab_enabled', '0');
    add_option('smartsearch_ab_percentage', '100');
    
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'smartsearch_activate');

/**
 * Plugin deactivation
 */
function smartsearch_deactivate() {
    wp_clear_scheduled_hook('smartsearch_initial_sync');
    wp_clear_scheduled_hook('smartsearch_daily_sync');
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'smartsearch_deactivate');

/**
 * Create custom database tables
 */
function smartsearch_create_tables() {
    global $wpdb;
    
    $charset_collate = $wpdb->get_charset_collate();
    
    // Events table for local analytics
    $table_events = $wpdb->prefix . 'smartsearch_events';
    $sql_events = "CREATE TABLE IF NOT EXISTS $table_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        event_type VARCHAR(50) NOT NULL,
        session_id VARCHAR(100),
        product_id BIGINT UNSIGNED,
        query TEXT,
        page_url TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_event_type (event_type),
        INDEX idx_created_at (created_at)
    ) $charset_collate;";
    
    // Sync log table
    $table_sync = $wpdb->prefix . 'smartsearch_sync_log';
    $sql_sync = "CREATE TABLE IF NOT EXISTS $table_sync (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        status VARCHAR(20) NOT NULL,
        products_synced INT DEFAULT 0,
        products_failed INT DEFAULT 0,
        error_message TEXT,
        started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        completed_at DATETIME,
        INDEX idx_status (status)
    ) $charset_collate;";
    
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql_events);
    dbDelta($sql_sync);
}

/**
 * Add settings link on plugins page
 */
function smartsearch_settings_link($links) {
    $settings_link = '<a href="admin.php?page=smartsearch-settings">' . __('Settings', 'smartsearch-ai') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'smartsearch_settings_link');
