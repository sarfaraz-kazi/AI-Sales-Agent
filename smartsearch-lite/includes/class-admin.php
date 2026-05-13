<?php
/**
 * Admin settings
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Admin {
    
    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('wp_ajax_smartsearch_rebuild_index', [$this, 'ajax_rebuild_index']);
        add_action('wp_ajax_smartsearch_test_connection', [$this, 'ajax_test_connection']);
        add_action('wp_ajax_smartsearch_sync_products', [$this, 'ajax_sync_products']);
    }
    
    public function add_menu() {
        add_menu_page(
            'SmartSearch AI',
            'SmartSearch',
            'manage_woocommerce',
            'smartsearch',
            [$this, 'render_settings_page'],
            'dashicons-search',
            56
        );
        
        add_submenu_page(
            'smartsearch',
            'Settings',
            'Settings',
            'manage_woocommerce',
            'smartsearch'
        );

        add_submenu_page(
            'smartsearch',
            'SmartSearch AI',
            'SmartSearch AI',
            'manage_woocommerce',
            'smartsearch-pro',
            [$this, 'render_pro_page']
        );
        
        add_submenu_page(
            'smartsearch',
            'Analytics',
            'Analytics',
            'manage_woocommerce',
            'smartsearch-analytics',
            [$this, 'render_analytics_page']
        );
        
        add_submenu_page(
            'smartsearch',
            'Synonyms',
            'Synonyms',
            'manage_woocommerce',
            'smartsearch-synonyms',
            [$this, 'render_synonyms_page']
        );
    }
    
    public function register_settings() {
        register_setting('smartsearch_settings', 'smartsearch_enabled');
        register_setting('smartsearch_settings', 'smartsearch_position');
        register_setting('smartsearch_settings', 'smartsearch_color', ['sanitize_callback' => 'sanitize_hex_color']);
        register_setting('smartsearch_settings', 'smartsearch_title', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('smartsearch_settings', 'smartsearch_placeholder', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('smartsearch_settings', 'smartsearch_show_mobile');
        register_setting('smartsearch_settings', 'smartsearch_shop_search_integration', [
            'sanitize_callback' => function ($v) {
                return ($v === '1' || $v === 1) ? '1' : '0';
            },
            'default' => '1',
        ]);
        register_setting('smartsearch_settings', 'smartsearch_quick_chips', [
            'sanitize_callback' => [$this, 'sanitize_quick_chips'],
            'default' => '',
        ]);
        register_setting('smartsearch_settings', 'smartsearch_pro_api_url', ['sanitize_callback' => 'esc_url_raw']);
        register_setting('smartsearch_settings', 'smartsearch_pro_api_key', ['sanitize_callback' => 'sanitize_text_field']);
    }

    /**
     * One suggestion label per line for widget chips (max 20 lines).
     */
    public function sanitize_quick_chips($value) {
        if (!is_string($value)) {
            return '';
        }
        $lines = preg_split('/\r\n|\r|\n/', $value);
        $out = [];
        foreach ($lines as $line) {
            $line = sanitize_text_field(trim($line));
            if ($line !== '' && count($out) < 20) {
                $out[] = $line;
            }
        }

        return implode("\n", $out);
    }
    
    public function enqueue_scripts($hook) {
        if (strpos($hook, 'smartsearch') === false) {
            return;
        }
        
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        
        wp_enqueue_style(
            'smartsearch-admin',
            SMARTSEARCH_PLUGIN_URL . 'assets/css/admin.css',
            [],
            SMARTSEARCH_VERSION
        );
        
        wp_enqueue_script(
            'smartsearch-admin',
            SMARTSEARCH_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery', 'wp-color-picker'],
            SMARTSEARCH_VERSION,
            true
        );
        
        wp_localize_script('smartsearch-admin', 'smartsearchAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('smartsearch_admin'),
        ]);
    }
    
    public function render_settings_page() {
        $indexer = new SmartSearch_Indexer();
        $stats   = $indexer->get_stats();
        $is_pro  = SmartSearch_License::is_active();
        $fresh   = (int) $stats['products_indexed'] === 0;
        ?>
        <div class="wrap smartsearch-admin">

            <!-- Page header -->
            <div class="ss-page-header">
                <div class="ss-page-header-left">
                    <div class="ss-page-header-icon">
                        <span class="dashicons dashicons-search" aria-hidden="true"></span>
                    </div>
                    <div>
                        <h1><?php esc_html_e( 'SmartSearch AI', 'smartsearch-lite' ); ?></h1>
                        <p><?php echo esc_html( 'v' . SMARTSEARCH_VERSION . ' — Lite Plugin' ); ?></p>
                    </div>
                </div>
                <div class="ss-page-header-right">
                    <?php if ( $is_pro ) : ?>
                        <span class="ss-badge ss-badge-pro">
                            <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                            <?php esc_html_e( 'Pro Active', 'smartsearch-lite' ); ?>
                        </span>
                    <?php else : ?>
                        <span class="ss-badge ss-badge-lite"><?php esc_html_e( 'Lite', 'smartsearch-lite' ); ?></span>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=smartsearch-pro' ) ); ?>" class="button button-primary">
                            <?php esc_html_e( 'Activate Pro ↗', 'smartsearch-lite' ); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <?php settings_errors(); ?>

            <?php if ( $fresh ) : ?>
            <!-- Getting started (shown when index is empty) -->
            <div class="ss-getting-started">
                <span class="dashicons dashicons-welcome-learn-more ss-getting-started-icon" aria-hidden="true"></span>
                <div>
                    <h2><?php esc_html_e( 'Getting Started', 'smartsearch-lite' ); ?></h2>
                    <p><?php esc_html_e( 'Your search index is empty. Follow these steps to activate the widget:', 'smartsearch-lite' ); ?></p>
                    <ol>
                        <li><?php esc_html_e( 'Review the widget settings below and click Save Changes.', 'smartsearch-lite' ); ?></li>
                        <li><?php esc_html_e( 'Click "Rebuild Search Index" in the Search Index card below.', 'smartsearch-lite' ); ?></li>
                        <li><?php esc_html_e( 'Visit your store — a floating search button will appear.', 'smartsearch-lite' ); ?></li>
                    </ol>
                </div>
            </div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields( 'smartsearch_settings' ); ?>

                <!-- Widget card -->
                <div class="ss-card">
                    <div class="ss-card-header">
                        <div class="ss-card-icon-wrap">
                            <span class="dashicons dashicons-admin-customizer" aria-hidden="true"></span>
                        </div>
                        <div class="ss-card-title-group">
                            <h2><?php esc_html_e( 'Widget', 'smartsearch-lite' ); ?></h2>
                            <p><?php esc_html_e( 'Appearance and behavior of the floating search button', 'smartsearch-lite' ); ?></p>
                        </div>
                    </div>
                    <div class="ss-card-body">

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Enable Widget', 'smartsearch-lite' ); ?></strong>
                            </div>
                            <div class="ss-field-control">
                                <label class="ss-toggle">
                                    <input type="checkbox" name="smartsearch_enabled" value="1"
                                           <?php checked( get_option( 'smartsearch_enabled', '1' ), '1' ); ?>>
                                    <span class="ss-toggle-track"></span>
                                    <span class="ss-toggle-label"><?php esc_html_e( 'Show on store pages', 'smartsearch-lite' ); ?></span>
                                </label>
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Show on Mobile', 'smartsearch-lite' ); ?></strong>
                            </div>
                            <div class="ss-field-control">
                                <label class="ss-toggle">
                                    <input type="checkbox" name="smartsearch_show_mobile" value="1"
                                           <?php checked( get_option( 'smartsearch_show_mobile', '1' ), '1' ); ?>>
                                    <span class="ss-toggle-track"></span>
                                    <span class="ss-toggle-label"><?php esc_html_e( 'Display widget on mobile devices', 'smartsearch-lite' ); ?></span>
                                </label>
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Position', 'smartsearch-lite' ); ?></strong>
                                <p class="ss-field-desc"><?php esc_html_e( 'Corner of the screen', 'smartsearch-lite' ); ?></p>
                            </div>
                            <div class="ss-field-control">
                                <select name="smartsearch_position">
                                    <option value="bottom-right" <?php selected( get_option( 'smartsearch_position' ), 'bottom-right' ); ?>><?php esc_html_e( 'Bottom Right', 'smartsearch-lite' ); ?></option>
                                    <option value="bottom-left"  <?php selected( get_option( 'smartsearch_position' ), 'bottom-left' ); ?>><?php esc_html_e( 'Bottom Left', 'smartsearch-lite' ); ?></option>
                                </select>
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Primary Color', 'smartsearch-lite' ); ?></strong>
                                <p class="ss-field-desc"><?php esc_html_e( 'Button and panel header', 'smartsearch-lite' ); ?></p>
                            </div>
                            <div class="ss-field-control">
                                <input type="text" name="smartsearch_color"
                                       value="<?php echo esc_attr( get_option( 'smartsearch_color', '#6B4EFF' ) ); ?>"
                                       class="smartsearch-color-picker">
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Widget Title', 'smartsearch-lite' ); ?></strong>
                                <p class="ss-field-desc"><?php esc_html_e( 'Shown in the panel header', 'smartsearch-lite' ); ?></p>
                            </div>
                            <div class="ss-field-control">
                                <input type="text" name="smartsearch_title" class="regular-text"
                                       value="<?php echo esc_attr( get_option( 'smartsearch_title', 'Find Products' ) ); ?>">
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Placeholder Text', 'smartsearch-lite' ); ?></strong>
                                <p class="ss-field-desc"><?php esc_html_e( 'Search input hint', 'smartsearch-lite' ); ?></p>
                            </div>
                            <div class="ss-field-control">
                                <input type="text" name="smartsearch_placeholder" class="regular-text"
                                       value="<?php echo esc_attr( get_option( 'smartsearch_placeholder', "Describe what you're looking for..." ) ); ?>">
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Quick Chips', 'smartsearch-lite' ); ?></strong>
                                <p class="ss-field-desc"><?php esc_html_e( 'Tappable shortcuts, one per line (max 20)', 'smartsearch-lite' ); ?></p>
                            </div>
                            <div class="ss-field-control">
                                <textarea name="smartsearch_quick_chips" rows="4" class="large-text"
                                    placeholder="<?php echo esc_attr( 'Under ' . get_woocommerce_currency_symbol() . "1000\nNew arrivals\nOn sale" ); ?>"><?php echo esc_textarea( get_option( 'smartsearch_quick_chips', '' ) ); ?></textarea>
                                <p class="description"><?php esc_html_e( 'Leave empty to show automatic defaults.', 'smartsearch-lite' ); ?></p>
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Theme Search', 'smartsearch-lite' ); ?></strong>
                                <p class="ss-field-desc"><?php esc_html_e( "Store's search results page", 'smartsearch-lite' ); ?></p>
                            </div>
                            <div class="ss-field-control">
                                <input type="hidden" name="smartsearch_shop_search_integration" value="0" />
                                <label class="ss-toggle">
                                    <input type="checkbox" name="smartsearch_shop_search_integration" value="1"
                                           <?php checked( get_option( 'smartsearch_shop_search_integration', '1' ), '1' ); ?>>
                                    <span class="ss-toggle-track"></span>
                                    <span class="ss-toggle-label"><?php esc_html_e( 'Use SmartSearch ranking for WooCommerce product search', 'smartsearch-lite' ); ?></span>
                                </label>
                                <p class="description"><?php esc_html_e( 'When customers use the theme search box, results are ordered by SmartSearch relevance. Cap: 300 results (filter: smartsearch_shop_max_results).', 'smartsearch-lite' ); ?></p>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Search Index card -->
                <div class="ss-card">
                    <div class="ss-card-header">
                        <div class="ss-card-icon-wrap ss-icon-blue">
                            <span class="dashicons dashicons-database" aria-hidden="true"></span>
                        </div>
                        <div class="ss-card-title-group">
                            <h2><?php esc_html_e( 'Search Index', 'smartsearch-lite' ); ?></h2>
                            <p><?php esc_html_e( 'Local keyword index — auto-rebuilds when products change', 'smartsearch-lite' ); ?></p>
                        </div>
                    </div>
                    <div class="ss-card-body">
                        <div class="ss-index-stats-row">
                            <div class="ss-index-stat-item">
                                <div class="ss-index-stat-num"><?php echo esc_html( $stats['products_indexed'] ); ?></div>
                                <div class="ss-index-stat-label"><?php esc_html_e( 'Products', 'smartsearch-lite' ); ?></div>
                            </div>
                            <div class="ss-index-stat-item">
                                <div class="ss-index-stat-num"><?php echo esc_html( number_format( $stats['total_terms'] ) ); ?></div>
                                <div class="ss-index-stat-label"><?php esc_html_e( 'Index Terms', 'smartsearch-lite' ); ?></div>
                            </div>
                            <div class="ss-index-stat-item">
                                <div class="ss-index-stat-num" style="font-size:14px;color:#50575e;font-weight:600;"><?php echo esc_html( $stats['last_index'] ); ?></div>
                                <div class="ss-index-stat-label"><?php esc_html_e( 'Last Rebuilt', 'smartsearch-lite' ); ?></div>
                            </div>
                        </div>
                        <div class="ss-action-row">
                            <button type="button" id="rebuild-index" class="button">
                                <span class="dashicons dashicons-update" aria-hidden="true"></span>
                                <?php esc_html_e( 'Rebuild Search Index', 'smartsearch-lite' ); ?>
                            </button>
                            <span id="index-status" class="ss-feedback" aria-live="polite"></span>
                        </div>
                        <p class="description" style="margin-top:10px;">
                            <?php esc_html_e( 'Manual rebuild is only needed if search results seem stale or products were imported via CSV/WP-CLI.', 'smartsearch-lite' ); ?>
                        </p>
                    </div>
                </div>

                <?php if ( $is_pro ) : ?>
                <!-- Pro API Settings -->
                <div class="ss-card ss-card-pro">
                    <div class="ss-card-header">
                        <div class="ss-card-icon-wrap">
                            <span class="dashicons dashicons-cloud" aria-hidden="true"></span>
                        </div>
                        <div class="ss-card-title-group">
                            <h2>
                                <?php esc_html_e( 'Pro API Settings', 'smartsearch-lite' ); ?>
                                <span class="ss-pro-pill"><?php esc_html_e( 'Pro', 'smartsearch-lite' ); ?></span>
                            </h2>
                            <p><?php esc_html_e( 'Connect to your SmartSearch AI backend — widget auto-switches to semantic search once URL and key are set', 'smartsearch-lite' ); ?></p>
                        </div>
                    </div>
                    <div class="ss-card-body">

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Backend API URL', 'smartsearch-lite' ); ?></strong>
                                <p class="ss-field-desc"><?php esc_html_e( 'Must end with /v1/', 'smartsearch-lite' ); ?></p>
                            </div>
                            <div class="ss-field-control">
                                <input type="url" name="smartsearch_pro_api_url" class="regular-text"
                                       placeholder="https://yourserver.com/v1/"
                                       value="<?php echo esc_attr( get_option( 'smartsearch_pro_api_url', '' ) ); ?>">
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'API Key', 'smartsearch-lite' ); ?></strong>
                                <p class="ss-field-desc"><?php esc_html_e( 'Your tenant key from the backend', 'smartsearch-lite' ); ?></p>
                            </div>
                            <div class="ss-field-control">
                                <input type="text" name="smartsearch_pro_api_key" class="regular-text ss-monospace"
                                       placeholder="sk_live_••••••••••••••••••••••"
                                       value="<?php echo esc_attr( get_option( 'smartsearch_pro_api_key', '' ) ); ?>"
                                       autocomplete="off" spellcheck="false">
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Connection', 'smartsearch-lite' ); ?></strong>
                            </div>
                            <div class="ss-field-control">
                                <div class="ss-action-row">
                                    <button type="button" id="ss-test-connection" class="button">
                                        <span class="dashicons dashicons-yes" aria-hidden="true"></span>
                                        <?php esc_html_e( 'Test Connection', 'smartsearch-lite' ); ?>
                                    </button>
                                    <span id="ss-connection-feedback" class="ss-feedback" aria-live="polite"></span>
                                </div>
                                <p class="description"><?php esc_html_e( 'Save settings first if you changed the URL or key.', 'smartsearch-lite' ); ?></p>
                            </div>
                        </div>

                        <div class="ss-field-row">
                            <div class="ss-field-label">
                                <strong><?php esc_html_e( 'Product Sync', 'smartsearch-lite' ); ?></strong>
                                <p class="ss-field-desc"><?php esc_html_e( 'Push full catalog to backend', 'smartsearch-lite' ); ?></p>
                            </div>
                            <div class="ss-field-control">
                                <div class="ss-action-row">
                                    <button type="button" id="ss-sync-products" class="button">
                                        <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                                        <?php esc_html_e( 'Sync Products Now', 'smartsearch-lite' ); ?>
                                    </button>
                                    <span id="ss-sync-feedback" class="ss-feedback" aria-live="polite"></span>
                                </div>
                                <p class="description"><?php esc_html_e( 'Uploads all published products for vector embedding. Do this once after initial setup, then updates happen automatically.', 'smartsearch-lite' ); ?></p>
                            </div>
                        </div>

                    </div>
                </div>
                <?php else : ?>
                <!-- Pro upsell -->
                <div class="ss-card ss-card-upsell">
                    <div class="ss-upsell-inner">
                        <div class="ss-upsell-icon">
                            <span class="dashicons dashicons-cloud" aria-hidden="true"></span>
                        </div>
                        <div class="ss-upsell-text">
                            <h3><?php esc_html_e( 'Upgrade to Pro for Semantic Search', 'smartsearch-lite' ); ?></h3>
                            <p><?php esc_html_e( 'Vector embeddings + natural language intent parsing + hosted backend. Customers find products by meaning — not just exact keywords.', 'smartsearch-lite' ); ?></p>
                        </div>
                        <div class="ss-upsell-action">
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=smartsearch-pro' ) ); ?>" class="button button-primary">
                                <?php esc_html_e( 'Learn More →', 'smartsearch-lite' ); ?>
                            </a>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="ss-submit-bar">
                    <?php submit_button( null, 'primary', 'submit', false ); ?>
                    <span class="description"><?php esc_html_e( 'Changes take effect immediately after saving.', 'smartsearch-lite' ); ?></span>
                </div>
            </form>
        </div>
        <?php
    }
    
    public function render_analytics_page() {
        global $wpdb;
        $table  = $wpdb->prefix . 'smartsearch_events';
        $cutoff = date( 'Y-m-d H:i:s', strtotime( '-30 days' ) );

        $total_searches  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE event_type = 'search' AND created_at >= %s", $cutoff ) );
        $total_clicks    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE event_type = 'click' AND created_at >= %s", $cutoff ) );
        $widget_opens    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE event_type = 'widget_open' AND created_at >= %s", $cutoff ) );
        $add_to_cart     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE event_type = 'add_to_cart' AND created_at >= %s", $cutoff ) );
        $zero_count      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE event_type = 'search' AND results_count = 0 AND created_at >= %s", $cutoff ) );
        $ctr             = $total_searches > 0 ? round( ( $total_clicks / $total_searches ) * 100, 1 ) : 0;
        $zero_rate       = $total_searches > 0 ? round( ( $zero_count / $total_searches ) * 100, 1 ) : 0;

        $top_queries = $wpdb->get_results( $wpdb->prepare(
            "SELECT query, COUNT(*) AS cnt FROM `{$table}` WHERE event_type = 'search' AND query IS NOT NULL AND query != '' AND created_at >= %s GROUP BY query ORDER BY cnt DESC LIMIT 20",
            $cutoff
        ) );

        $zero_results = $wpdb->get_results( $wpdb->prepare(
            "SELECT query, COUNT(*) AS cnt FROM `{$table}` WHERE event_type = 'search' AND results_count = 0 AND query IS NOT NULL AND query != '' AND created_at >= %s GROUP BY query ORDER BY cnt DESC LIMIT 20",
            $cutoff
        ) );
        ?>
        <div class="wrap smartsearch-admin">

            <div class="ss-page-header">
                <div class="ss-page-header-left">
                    <div class="ss-page-header-icon" style="background:#dbeafe;">
                        <span class="dashicons dashicons-chart-bar" aria-hidden="true" style="color:#2563eb;"></span>
                    </div>
                    <div>
                        <h1><?php esc_html_e( 'Analytics', 'smartsearch-lite' ); ?></h1>
                        <p><?php esc_html_e( 'Last 30 days', 'smartsearch-lite' ); ?></p>
                    </div>
                </div>
            </div>

            <!-- Stat cards -->
            <div class="ss-stat-grid">
                <div class="ss-stat-card">
                    <div class="ss-stat-icon">
                        <span class="dashicons dashicons-search" aria-hidden="true"></span>
                    </div>
                    <div class="ss-stat-body">
                        <div class="ss-stat-value"><?php echo esc_html( number_format( $total_searches ) ); ?></div>
                        <div class="ss-stat-label"><?php esc_html_e( 'Searches', 'smartsearch-lite' ); ?></div>
                        <div class="ss-stat-period"><?php esc_html_e( 'Last 30 days', 'smartsearch-lite' ); ?></div>
                    </div>
                </div>
                <div class="ss-stat-card">
                    <div class="ss-stat-icon ss-si-green">
                        <span class="dashicons dashicons-cursor" aria-hidden="true"></span>
                    </div>
                    <div class="ss-stat-body">
                        <div class="ss-stat-value"><?php echo esc_html( number_format( $total_clicks ) ); ?></div>
                        <div class="ss-stat-label"><?php esc_html_e( 'Product Clicks', 'smartsearch-lite' ); ?></div>
                        <div class="ss-stat-period"><?php echo esc_html( $ctr . '% CTR' ); ?></div>
                    </div>
                </div>
                <div class="ss-stat-card">
                    <div class="ss-stat-icon ss-si-blue">
                        <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                    </div>
                    <div class="ss-stat-body">
                        <div class="ss-stat-value"><?php echo esc_html( number_format( $widget_opens ) ); ?></div>
                        <div class="ss-stat-label"><?php esc_html_e( 'Widget Opens', 'smartsearch-lite' ); ?></div>
                        <div class="ss-stat-period"><?php esc_html_e( 'Last 30 days', 'smartsearch-lite' ); ?></div>
                    </div>
                </div>
                <div class="ss-stat-card">
                    <div class="ss-stat-icon ss-si-orange">
                        <span class="dashicons dashicons-cart" aria-hidden="true"></span>
                    </div>
                    <div class="ss-stat-body">
                        <div class="ss-stat-value"><?php echo esc_html( number_format( $add_to_cart ) ); ?></div>
                        <div class="ss-stat-label"><?php esc_html_e( 'Add to Cart', 'smartsearch-lite' ); ?></div>
                        <div class="ss-stat-period"><?php esc_html_e( 'From widget', 'smartsearch-lite' ); ?></div>
                    </div>
                </div>
                <div class="ss-stat-card">
                    <div class="ss-stat-icon ss-si-red">
                        <span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
                    </div>
                    <div class="ss-stat-body">
                        <div class="ss-stat-value"><?php echo esc_html( $zero_rate . '%' ); ?></div>
                        <div class="ss-stat-label"><?php esc_html_e( 'Zero Result Rate', 'smartsearch-lite' ); ?></div>
                        <div class="ss-stat-period"><?php echo esc_html( number_format( $zero_count ) . ' queries' ); ?></div>
                    </div>
                </div>
            </div>

            <!-- Data tables -->
            <div class="ss-tables-grid">
                <div class="ss-table-card">
                    <div class="ss-table-card-header">
                        <span class="dashicons dashicons-search" aria-hidden="true"></span>
                        <h3><?php esc_html_e( 'Top Searches', 'smartsearch-lite' ); ?></h3>
                        <span class="ss-table-count"><?php echo esc_html( count( $top_queries ) . ' queries' ); ?></span>
                    </div>
                    <?php if ( $top_queries ) : ?>
                    <table class="ss-data-table">
                        <thead>
                            <tr>
                                <th class="ss-td-rank">#</th>
                                <th><?php esc_html_e( 'Query', 'smartsearch-lite' ); ?></th>
                                <th><?php esc_html_e( 'Count', 'smartsearch-lite' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $top_queries as $i => $q ) : ?>
                            <tr>
                                <td class="ss-td-rank"><?php echo esc_html( $i + 1 ); ?></td>
                                <td><?php echo esc_html( $q->query ); ?></td>
                                <td><span class="ss-count-pill"><?php echo esc_html( $q->cnt ); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else : ?>
                    <div class="ss-table-empty"><?php esc_html_e( 'No search data yet. The widget collects data as customers search.', 'smartsearch-lite' ); ?></div>
                    <?php endif; ?>
                </div>

                <div class="ss-table-card">
                    <div class="ss-table-card-header">
                        <span class="dashicons dashicons-dismiss" aria-hidden="true" style="color:#dc2626;"></span>
                        <h3><?php esc_html_e( 'Zero Result Searches', 'smartsearch-lite' ); ?></h3>
                        <span class="ss-table-count"><?php echo esc_html( count( $zero_results ) . ' queries' ); ?></span>
                    </div>
                    <?php if ( $zero_results ) : ?>
                    <table class="ss-data-table">
                        <thead>
                            <tr>
                                <th class="ss-td-rank">#</th>
                                <th><?php esc_html_e( 'Query', 'smartsearch-lite' ); ?></th>
                                <th><?php esc_html_e( 'Count', 'smartsearch-lite' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $zero_results as $i => $q ) : ?>
                            <tr>
                                <td class="ss-td-rank"><?php echo esc_html( $i + 1 ); ?></td>
                                <td><?php echo esc_html( $q->query ); ?></td>
                                <td><span class="ss-count-pill ss-count-pill-red"><?php echo esc_html( $q->cnt ); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else : ?>
                    <div class="ss-table-empty"><?php esc_html_e( 'No zero-result searches. Great!', 'smartsearch-lite' ); ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ( $zero_results ) : ?>
            <p class="description" style="margin-top:-10px;padding-bottom:16px;">
                <?php esc_html_e( 'Fix zero-result queries by adding products or creating synonyms under SmartSearch → Synonyms.', 'smartsearch-lite' ); ?>
            </p>
            <?php endif; ?>
        </div>
        <?php
    }
    
    public function render_synonyms_page() {
        global $wpdb;
        $table = $wpdb->prefix . 'smartsearch_synonyms';

        if ( isset( $_POST['add_synonym'] ) && wp_verify_nonce( $_POST['_wpnonce'], 'smartsearch_synonym' ) ) {
            $term    = sanitize_text_field( wp_unslash( $_POST['term'] ?? '' ) );
            $synonym = sanitize_text_field( wp_unslash( $_POST['synonym'] ?? '' ) );
            if ( $term && $synonym ) {
                $wpdb->replace( $table, [ 'term' => mb_strtolower( $term ), 'synonym' => mb_strtolower( $synonym ) ] );
                $wpdb->replace( $table, [ 'term' => mb_strtolower( $synonym ), 'synonym' => mb_strtolower( $term ) ] );
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Synonym pair added.', 'smartsearch-lite' ) . '</p></div>';
            }
        }

        if ( isset( $_GET['delete'] ) && wp_verify_nonce( $_GET['_wpnonce'], 'delete_synonym' ) ) {
            $wpdb->delete( $table, [ 'id' => (int) $_GET['delete'] ] );
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Synonym deleted.', 'smartsearch-lite' ) . '</p></div>';
        }

        $synonyms = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY term ASC LIMIT 500" );
        $total    = count( $synonyms );
        ?>
        <div class="wrap smartsearch-admin">

            <div class="ss-page-header">
                <div class="ss-page-header-left">
                    <div class="ss-page-header-icon" style="background:#f0fdf4;">
                        <span class="dashicons dashicons-translation" aria-hidden="true" style="color:#16a34a;"></span>
                    </div>
                    <div>
                        <h1><?php esc_html_e( 'Synonyms', 'smartsearch-lite' ); ?></h1>
                        <p>
                            <?php
                            /* translators: %d = number of synonym pairs */
                            echo esc_html( sprintf( _n( '%d pair — bidirectional word associations', '%d pairs — bidirectional word associations', $total, 'smartsearch-lite' ), $total ) );
                            ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Add new synonym -->
            <div class="ss-card">
                <div class="ss-card-header">
                    <div class="ss-card-icon-wrap ss-icon-green">
                        <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
                    </div>
                    <div class="ss-card-title-group">
                        <h2><?php esc_html_e( 'Add Synonym Pair', 'smartsearch-lite' ); ?></h2>
                        <p><?php esc_html_e( 'When customers search for either word, products matching either word are returned.', 'smartsearch-lite' ); ?></p>
                    </div>
                </div>
                <div class="ss-card-body">
                    <form method="post">
                        <?php wp_nonce_field( 'smartsearch_synonym' ); ?>
                        <div class="ss-synonym-add-form">
                            <div class="ss-synonym-field">
                                <label for="ss-term"><?php esc_html_e( 'Term', 'smartsearch-lite' ); ?></label>
                                <input type="text" id="ss-term" name="term" class="regular-text"
                                       placeholder="<?php esc_attr_e( 'e.g., red', 'smartsearch-lite' ); ?>" required>
                            </div>
                            <span class="ss-synonym-arrow" aria-hidden="true">⇄</span>
                            <div class="ss-synonym-field">
                                <label for="ss-synonym"><?php esc_html_e( 'Synonym', 'smartsearch-lite' ); ?></label>
                                <input type="text" id="ss-synonym" name="synonym" class="regular-text"
                                       placeholder="<?php esc_attr_e( 'e.g., lal (Hindi for red)', 'smartsearch-lite' ); ?>" required>
                            </div>
                            <button type="submit" name="add_synonym" class="button button-primary" style="align-self:flex-end;">
                                <?php esc_html_e( 'Add Pair', 'smartsearch-lite' ); ?>
                            </button>
                        </div>
                        <p class="description"><?php esc_html_e( 'Both directions are saved automatically — you only need to add each pair once.', 'smartsearch-lite' ); ?></p>
                    </form>
                </div>
            </div>

            <!-- Synonym list -->
            <div class="ss-table-card">
                <div class="ss-table-card-header">
                    <span class="dashicons dashicons-list-view" aria-hidden="true"></span>
                    <h3><?php esc_html_e( 'All Synonyms', 'smartsearch-lite' ); ?></h3>
                    <span class="ss-table-count"><?php echo esc_html( $total ); ?></span>
                </div>
                <?php if ( $synonyms ) : ?>
                <table class="ss-data-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Term', 'smartsearch-lite' ); ?></th>
                            <th><?php esc_html_e( 'Synonym', 'smartsearch-lite' ); ?></th>
                            <th style="width:80px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $synonyms as $s ) : ?>
                        <tr>
                            <td><strong><?php echo esc_html( $s->term ); ?></strong></td>
                            <td><?php echo esc_html( $s->synonym ); ?></td>
                            <td>
                                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=smartsearch-synonyms&delete=' . $s->id ), 'delete_synonym' ) ); ?>"
                                   class="button button-link-delete button-small"
                                   onclick="return confirm('<?php esc_attr_e( 'Delete this synonym?', 'smartsearch-lite' ); ?>')">
                                    <?php esc_html_e( 'Delete', 'smartsearch-lite' ); ?>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else : ?>
                <div class="ss-table-empty">
                    <?php esc_html_e( 'No synonyms yet. Add your first pair above.', 'smartsearch-lite' ); ?><br>
                    <small style="margin-top:6px;display:inline-block;"><?php esc_html_e( 'Default synonyms (colors, occasions, categories) were added when the plugin activated.', 'smartsearch-lite' ); ?></small>
                </div>
                <?php endif; ?>
            </div>

        </div>
        <?php
    }
    
    public function ajax_rebuild_index() {
        check_ajax_referer('smartsearch_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Unauthorized');
        }
        
        $indexer = new SmartSearch_Indexer();
        $result = $indexer->build_full_index();
        $stats = $indexer->get_stats();
        
        wp_send_json_success([
            'message' => sprintf('Index rebuilt! %d products indexed.', $stats['products_indexed']),
            'stats' => $stats,
        ]);
    }

    public function render_pro_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $upgrade_url = apply_filters( 'smartsearch_pro_upgrade_url', '#' );
        include SMARTSEARCH_PLUGIN_DIR . 'includes/view-pro-upgrade.php';
    }

    public function ajax_test_connection(): void {
        check_ajax_referer( 'smartsearch_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'smartsearch-lite' ) ] );
        }

        $api_url = trailingslashit( (string) get_option( 'smartsearch_pro_api_url', '' ) );
        $api_key = (string) get_option( 'smartsearch_pro_api_key', '' );

        if ( empty( $api_url ) || $api_url === '/' || empty( $api_key ) ) {
            wp_send_json_error( [ 'message' => __( 'Save your API URL and key first.', 'smartsearch-lite' ) ] );
        }

        $response = wp_remote_get(
            $api_url . 'health',
            [
                'timeout'    => 10,
                'user-agent' => 'SmartSearch-Lite/' . SMARTSEARCH_VERSION,
                'headers'    => [ 'X-API-Key' => $api_key ],
            ]
        );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( [ 'message' => __( 'Could not reach the backend. Check your API URL.', 'smartsearch-lite' ) ] );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code === 200 ) {
            wp_send_json_success( [ 'message' => __( 'Connection successful!', 'smartsearch-lite' ) ] );
        } else {
            /* translators: %d = HTTP status code */
            wp_send_json_error( [ 'message' => sprintf( __( 'Backend returned HTTP %d. Check your API key.', 'smartsearch-lite' ), $code ) ] );
        }
    }

    public function ajax_sync_products(): void {
        check_ajax_referer( 'smartsearch_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'smartsearch-lite' ) ] );
        }

        $api_url = trailingslashit( (string) get_option( 'smartsearch_pro_api_url', '' ) );
        $api_key = (string) get_option( 'smartsearch_pro_api_key', '' );

        if ( empty( $api_url ) || $api_url === '/' || empty( $api_key ) ) {
            wp_send_json_error( [ 'message' => __( 'Configure and save your API URL and key first.', 'smartsearch-lite' ) ] );
        }

        $product_ids = get_posts( [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ] );

        $batch  = [];
        $synced = 0;
        $failed = 0;

        foreach ( $product_ids as $pid ) {
            $product = wc_get_product( $pid );
            if ( ! $product ) {
                continue;
            }

            $cats  = wp_get_post_terms( $pid, 'product_cat', [ 'fields' => 'names' ] );
            $tags  = wp_get_post_terms( $pid, 'product_tag', [ 'fields' => 'names' ] );
            $attrs = [];
            foreach ( $product->get_attributes() as $attr ) {
                if ( method_exists( $attr, 'get_terms' ) ) {
                    $terms = $attr->get_terms();
                    if ( $terms ) {
                        $attrs[] = implode( ', ', array_map( fn( $t ) => $t->name, $terms ) );
                    }
                }
            }

            $batch[] = [
                'id'                => $pid,
                'name'              => $product->get_name(),
                'description'       => wp_strip_all_tags( $product->get_description() ),
                'short_description' => wp_strip_all_tags( $product->get_short_description() ),
                'price'             => (float) $product->get_price(),
                'regular_price'     => (float) $product->get_regular_price(),
                'sale_price'        => $product->get_sale_price() !== '' ? (float) $product->get_sale_price() : null,
                'sku'               => $product->get_sku(),
                'categories'        => is_array( $cats ) ? $cats : [],
                'tags'              => is_array( $tags ) ? $tags : [],
                'attributes'        => $attrs,
                'in_stock'          => $product->is_in_stock(),
                'product_url'       => get_permalink( $pid ),
                'image_url'         => get_the_post_thumbnail_url( $pid, 'woocommerce_thumbnail' ) ?: '',
            ];

            if ( count( $batch ) >= 100 ) {
                $this->send_sync_batch( $api_url, $api_key, $batch ) ? ( $synced += 100 ) : ( $failed += 100 );
                $batch = [];
            }
        }

        if ( ! empty( $batch ) ) {
            $n = count( $batch );
            $this->send_sync_batch( $api_url, $api_key, $batch ) ? ( $synced += $n ) : ( $failed += $n );
        }

        if ( $failed > 0 ) {
            wp_send_json_error( [
                /* translators: 1: synced count 2: failed count */
                'message' => sprintf( __( 'Partial sync: %1$d synced, %2$d failed.', 'smartsearch-lite' ), $synced, $failed ),
            ] );
        } else {
            wp_send_json_success( [
                /* translators: %d = product count */
                'message' => sprintf( __( '%d products synced successfully.', 'smartsearch-lite' ), $synced ),
            ] );
        }
    }

    private function send_sync_batch( string $api_url, string $api_key, array $products ): bool {
        $response = wp_remote_post(
            $api_url . 'products/sync/batch',
            [
                'timeout'    => 60,
                'user-agent' => 'SmartSearch-Lite/' . SMARTSEARCH_VERSION,
                'headers'    => [
                    'Content-Type' => 'application/json',
                    'X-API-Key'    => $api_key,
                ],
                'body'       => wp_json_encode( [ 'products' => $products ] ),
            ]
        );

        return ! is_wp_error( $response ) && (int) wp_remote_retrieve_response_code( $response ) === 200;
    }
}
