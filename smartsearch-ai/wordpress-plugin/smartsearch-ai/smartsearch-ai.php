<?php
/**
 * Plugin Name: SmartSearch AI for WooCommerce
 * Plugin URI: https://plugatiq.com
 * Description: Pro add-on for SmartSearch AI Lite — enables semantic vector search, real-time product sync, WooCommerce webhooks, and A/B testing. Works alongside the Lite plugin or standalone.
 * Version: 1.0.0
 * Author: Plugatiq
 * Author URI: https://plugatiq.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: smartsearch-ai
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Pro constants — prefixed so they never clash with the Lite plugin.
define( 'SMARTSEARCH_PRO_VERSION',    '1.0.0' );
define( 'SMARTSEARCH_PRO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SMARTSEARCH_PRO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SMARTSEARCH_PRO_LOADED',     true );   // Signals Lite to unlock Pro API settings + widget mode.

// Compiled-in API URL — only used when Lite is NOT active (standalone mode).
// In addon mode the URL comes from the WP option set in Lite's settings page.
define( 'SMARTSEARCH_PRO_API_URL', 'https://api.yourserver.com/v1/' );

add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

/**
 * Main init — runs at plugins_loaded.
 *
 * Addon mode  (Lite active): only load the three Pro-specific classes
 *             that Lite does not have: API, Sync, Webhooks.
 *             Lite's own Admin / Widget / Tracker / Shop_Search / License
 *             already run — no need to duplicate them.
 *             SMARTSEARCH_PRO_LOADED tells Lite to show the Pro API
 *             settings card and switch the widget to Pro mode.
 *
 * Standalone  (Lite NOT active): load the full class set so the plugin
 *             works without Lite.
 */
function smartsearch_pro_init() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        return;
    }

    $lite_active = class_exists( 'SmartSearch_AI' ); // Lite bootstraps as SmartSearch_AI singleton.

    // Pro-exclusive classes — always safe to load; Lite has none of these.
    require_once SMARTSEARCH_PRO_PLUGIN_DIR . 'includes/class-api.php';
    require_once SMARTSEARCH_PRO_PLUGIN_DIR . 'includes/class-sync.php';
    require_once SMARTSEARCH_PRO_PLUGIN_DIR . 'includes/class-webhooks.php';

    new SmartSearch_Sync();
    new SmartSearch_Webhooks();

    if ( ! $lite_active ) {
        // Standalone mode: prompt the user to also install Lite.
        add_action( 'admin_notices', function () {
            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                return;
            }
            echo '<div class="notice notice-warning is-dismissible"><p>'
                . '<strong>' . esc_html__( 'SmartSearch AI Pro', 'smartsearch-ai' ) . ':</strong> '
                . esc_html__( 'For the best experience, please also activate the SmartSearch AI Lite plugin. Pro works as an add-on to Lite and relies on it for the admin interface, widget, and search index.', 'smartsearch-ai' )
                . '</p></div>';
        } );

        // Standalone mode: load classes that Lite would otherwise provide.
        require_once SMARTSEARCH_PRO_PLUGIN_DIR . 'includes/class-license.php';
        require_once SMARTSEARCH_PRO_PLUGIN_DIR . 'includes/class-admin.php';
        require_once SMARTSEARCH_PRO_PLUGIN_DIR . 'includes/class-widget.php';
        require_once SMARTSEARCH_PRO_PLUGIN_DIR . 'includes/class-tracker.php';
        require_once SMARTSEARCH_PRO_PLUGIN_DIR . 'includes/class-shop-search.php';

        new SmartSearch_License();
        new SmartSearch_Admin();
        new SmartSearch_Widget();
        new SmartSearch_Tracker();
        new SmartSearch_Shop_Search();

        // Warn if API URL constant is still the placeholder.
        add_action( 'admin_notices', function () {
            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                return;
            }
            if ( strpos( SMARTSEARCH_PRO_API_URL, 'yourserver.com' ) !== false ) {
                echo '<div class="notice notice-warning is-dismissible"><p>'
                    . '<strong>' . esc_html__( 'SmartSearch AI Pro', 'smartsearch-ai' ) . ':</strong> '
                    . esc_html__( 'Backend API URL is not configured. Open smartsearch-ai.php and set SMARTSEARCH_PRO_API_URL.', 'smartsearch-ai' )
                    . '</p></div>';
            }
        } );
    }
    // In addon mode nothing more is needed — SMARTSEARCH_PRO_LOADED does the rest.
}
add_action( 'plugins_loaded', 'smartsearch_pro_init' );
add_action( 'plugins_loaded', 'smartsearch_pro_maybe_upgrade_db', 5 );

/**
 * Add position / duration_seconds columns to the events table if missing.
 * Safe to run whether Lite created the table or Pro did.
 */
function smartsearch_pro_maybe_upgrade_db() {
    global $wpdb;
    $ver = get_option( 'smartsearch_db_version', '1.0' );
    if ( version_compare( $ver, '1.1', '>=' ) ) {
        return;
    }
    $table = $wpdb->prefix . 'smartsearch_events';
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
        if ( $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'position'" ) === null ) {
            $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN position INT NULL" );
        }
        if ( $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'duration_seconds'" ) === null ) {
            $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN duration_seconds INT UNSIGNED NULL" );
        }
    }
    update_option( 'smartsearch_db_version', '1.1' );
}

/**
 * Activation hook.
 */
function smartsearch_pro_activate() {
    smartsearch_pro_create_tables();

    if ( ! wp_next_scheduled( 'smartsearch_initial_sync' ) ) {
        wp_schedule_single_event( time() + 30, 'smartsearch_initial_sync' );
    }
    if ( ! wp_next_scheduled( 'smartsearch_daily_sync' ) ) {
        wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'smartsearch_daily_sync' );
    }

    // Only set defaults when running standalone (Lite already sets them).
    if ( ! class_exists( 'SmartSearch_AI' ) ) {
        add_option( 'smartsearch_position',               'bottom-right' );
        add_option( 'smartsearch_color',                  '#6B4EFF' );
        add_option( 'smartsearch_title',                  'Find Products' );
        add_option( 'smartsearch_placeholder',            'What are you looking for?' );
        add_option( 'smartsearch_show_mobile',            '1' );
        add_option( 'smartsearch_ab_enabled',             '0' );
        add_option( 'smartsearch_ab_percentage',          '100' );
        add_option( 'smartsearch_shop_search_integration','1' );
    }

    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'smartsearch_pro_activate' );

/**
 * Deactivation hook.
 */
function smartsearch_pro_deactivate() {
    wp_clear_scheduled_hook( 'smartsearch_initial_sync' );
    wp_clear_scheduled_hook( 'smartsearch_daily_sync' );
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'smartsearch_pro_deactivate' );

/**
 * Create Pro-specific DB tables.
 * The events table is Lite's responsibility; Pro only owns sync_log.
 * In standalone mode we also create the events table.
 */
function smartsearch_pro_create_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    // Sync log — Pro-only table.
    $table_sync = $wpdb->prefix . 'smartsearch_sync_log';
    $sql_sync   = "CREATE TABLE IF NOT EXISTS $table_sync (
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
    dbDelta( $sql_sync );

    // Events table — only create here when Lite is not present.
    if ( ! class_exists( 'SmartSearch_AI' ) ) {
        $table_events = $wpdb->prefix . 'smartsearch_events';
        $sql_events   = "CREATE TABLE IF NOT EXISTS $table_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            event_type VARCHAR(50) NOT NULL,
            session_id VARCHAR(100),
            product_id BIGINT UNSIGNED,
            query TEXT,
            page_url TEXT,
            position INT NULL,
            duration_seconds INT UNSIGNED NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_event_type (event_type),
            INDEX idx_created_at (created_at)
        ) $charset_collate;";
        dbDelta( $sql_events );
    }
}

/**
 * Plugins-page settings link — points to Lite's menu when in addon mode.
 */
function smartsearch_pro_settings_link( $links ) {
    $page = class_exists( 'SmartSearch_AI' ) ? 'smartsearch' : 'smartsearch-settings';
    array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . $page ) ) . '">' . __( 'Settings', 'smartsearch-ai' ) . '</a>' );
    return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'smartsearch_pro_settings_link' );
