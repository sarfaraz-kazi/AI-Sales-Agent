<?php
/**
 * Admin settings
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Admin {
    
    /** Lite synonym row cap — upgrade to Pro for unlimited pairs. */
    const LITE_SYNONYM_LIMIT = 200;

    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'maybe_export_csv']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('admin_notices', [$this, 'maybe_show_license_notice']);
        add_action('wp_ajax_smartsearch_rebuild_index', [$this, 'ajax_rebuild_index']);
        add_action('wp_ajax_smartsearch_test_connection', [$this, 'ajax_test_connection']);
        add_action('wp_ajax_smartsearch_sync_products', [$this, 'ajax_sync_products']);

        // Guard: warn before deactivating Lite while Pro add-on is active.
        if (defined('SMARTSEARCH_PRO_LOADED')) {
            add_action('admin_footer-plugins.php', [$this, 'render_deactivation_guard']);
        }
    }

    /**
     * Admin notice on all SmartSearch pages:
     * - When Pro plugin is installed but no license has been activated.
     * - When Pro API URL/key are saved but the Pro plugin is not active.
     */
    public function maybe_show_license_notice() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }
        $screen = get_current_screen();
        if ( ! $screen || strpos( $screen->id, 'smartsearch' ) === false ) {
            return;
        }

        $pro_plugin_active = defined( 'SMARTSEARCH_PRO_LOADED' );
        $licensed          = SmartSearch_License::is_active();

        // Pro plugin is active but no license has been activated.
        if ( $pro_plugin_active && ! $licensed ) {
            $activate_url = admin_url( 'admin.php?page=smartsearch-pro' );
            echo '<div class="notice notice-warning"><p>'
                . '<strong>' . esc_html__( 'SmartSearch AI Pro is installed but your license is not active.', 'smartsearch-lite' ) . '</strong> '
                . esc_html__( 'Analytics is limited to the last 100 events and synonyms are capped at 50 custom pairs.', 'smartsearch-lite' )
                . ' <a href="' . esc_url( $activate_url ) . '">' . esc_html__( 'Activate your license →', 'smartsearch-lite' ) . '</a>'
                . '</p></div>';
        }
    }

    /**
     * CSV export — fires on admin_init, exits with download when requested.
     * Requires Pro license + valid nonce. Exports all records (no limit).
     */
    public function maybe_export_csv() {
        if ( ! isset( $_GET['page'], $_GET['action'] )
            || 'smartsearch-analytics' !== $_GET['page']
            || 'export_csv' !== $_GET['action']
        ) {
            return;
        }

        if ( ! current_user_can( 'manage_woocommerce' )
            || ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), 'smartsearch_export_csv' )
        ) {
            wp_die( esc_html__( 'Unauthorized.', 'smartsearch-lite' ) );
        }

        if ( ! SmartSearch_License::is_active() ) {
            wp_die( esc_html__( 'A Pro license is required to export analytics.', 'smartsearch-lite' ) );
        }

        global $wpdb;
        $table = $wpdb->prefix . 'smartsearch_events';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is safe.
        $rows = $wpdb->get_results(
            "SELECT event_type, query, session_id, product_id, results_count, created_at FROM `{$table}` ORDER BY created_at DESC",
            ARRAY_A
        );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="smartsearch-analytics-' . gmdate( 'Y-m-d' ) . '.csv"' );

        $fp = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        fputcsv( $fp, [ 'event_type', 'query', 'session_id', 'product_id', 'results_count', 'created_at' ] );
        foreach ( $rows as $row ) {
            fputcsv( $fp, array_values( $row ) );
        }
        fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    /**
     * Inline JS that intercepts the "Deactivate" link for Lite and shows a
     * confirmation dialog when the Pro add-on is also active.
     */
    public function render_deactivation_guard() {
        $lite_basename = plugin_basename(SMARTSEARCH_PLUGIN_DIR . 'smartsearch-lite.php');
        ?>
        <script>
        (function(){
            var row = document.querySelector('tr[data-slug="smartsearch-lite"]');
            if (!row) { return; }
            var link = row.querySelector('a[href*="action=deactivate"]');
            if (!link) { return; }
            link.addEventListener('click', function(e) {
                var msg = <?php echo wp_json_encode( __( 'SmartSearch AI Pro is active and requires the Lite plugin. Please deactivate SmartSearch AI Pro first.', 'smartsearch-lite' ) ); ?>;
                e.preventDefault();
                alert(msg);
            });
        })();
        </script>
        <?php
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
        // Pro mode is unlocked either by an active license key OR by the Pro plugin being active.
        $is_pro       = SmartSearch_License::is_active() || defined( 'SMARTSEARCH_PRO_LOADED' );
        $pro_via_plugin = defined( 'SMARTSEARCH_PRO_LOADED' );
        $fresh        = (int) $stats['products_indexed'] === 0;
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
                    <?php if ( $pro_via_plugin ) : ?>
                        <span class="ss-badge ss-badge-pro">
                            <span class="dashicons dashicons-superhero" aria-hidden="true"></span>
                            <?php esc_html_e( 'Pro Plugin Active', 'smartsearch-lite' ); ?>
                        </span>
                    <?php elseif ( $is_pro ) : ?>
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
                <?php else :
                    $pro_url        = (string) get_option( 'smartsearch_pro_api_url', '' );
                    $pro_key        = (string) get_option( 'smartsearch_pro_api_key', '' );
                    $has_api_config = ! empty( $pro_url ) && ! empty( $pro_key );
                    // Mask the saved URL for display: show scheme + host only.
                    $masked_url = '';
                    if ( $has_api_config ) {
                        $parsed      = wp_parse_url( $pro_url );
                        $masked_url  = isset( $parsed['scheme'], $parsed['host'] )
                            ? $parsed['scheme'] . '://' . $parsed['host'] . '/…'
                            : $pro_url;
                    }
                ?>
                <?php if ( $has_api_config ) : ?>
                <!-- Pro API configured but plugin not active -->
                <div class="ss-card ss-card-upsell" style="border-left: 4px solid #d63638;">
                    <div class="ss-upsell-inner">
                        <div class="ss-upsell-icon" style="color:#d63638;">
                            <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                        </div>
                        <div class="ss-upsell-text">
                            <h3 style="color:#d63638;"><?php esc_html_e( 'Pro Plugin Not Active — Semantic Search Disabled', 'smartsearch-lite' ); ?></h3>
                            <p>
                                <?php esc_html_e( 'A Pro API URL and key are saved on this site, but the SmartSearch AI Pro plugin is not active. The widget is running in Lite (keyword) mode.', 'smartsearch-lite' ); ?>
                            </p>
                            <p>
                                <strong><?php esc_html_e( 'Configured server:', 'smartsearch-lite' ); ?></strong>
                                <code><?php echo esc_html( $masked_url ); ?></code>
                            </p>
                        </div>
                        <div class="ss-upsell-action">
                            <a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>" class="button button-primary">
                                <?php esc_html_e( 'Activate Pro Plugin →', 'smartsearch-lite' ); ?>
                            </a>
                        </div>
                    </div>
                </div>
                <?php else : ?>
                <!-- Generic Pro upsell -->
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

        $pro_licensed = SmartSearch_License::is_active();
        $table        = $wpdb->prefix . 'smartsearch_events';

        // Lite: analyse only the most-recent 100 events.
        // Pro: no limit — read every row.
        $lite_cap = 100;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table safe.
        $total_in_db = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );

        if ( $pro_licensed ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $events = $wpdb->get_results( "SELECT event_type, query, results_count FROM `{$table}` ORDER BY created_at DESC" );
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $events = $wpdb->get_results( "SELECT event_type, query, results_count FROM `{$table}` ORDER BY created_at DESC LIMIT {$lite_cap}" );
        }

        // Compute all stats in PHP from the loaded rows.
        $total_searches  = 0;
        $total_clicks    = 0;
        $widget_opens    = 0;
        $add_to_cart     = 0;
        $zero_count      = 0;
        $query_counts    = [];
        $zero_q_counts   = [];

        foreach ( $events as $e ) {
            switch ( $e->event_type ) {
                case 'search':
                    $total_searches++;
                    if ( ! empty( $e->query ) ) {
                        $query_counts[ $e->query ] = ( $query_counts[ $e->query ] ?? 0 ) + 1;
                    }
                    if ( (int) $e->results_count === 0 ) {
                        $zero_count++;
                        if ( ! empty( $e->query ) ) {
                            $zero_q_counts[ $e->query ] = ( $zero_q_counts[ $e->query ] ?? 0 ) + 1;
                        }
                    }
                    break;
                case 'click':        $total_clicks++; break;
                case 'widget_open':  $widget_opens++; break;
                case 'add_to_cart':  $add_to_cart++;  break;
            }
        }

        $ctr       = $total_searches > 0 ? round( ( $total_clicks / $total_searches ) * 100, 1 ) : 0;
        $zero_rate = $total_searches > 0 ? round( ( $zero_count / $total_searches ) * 100, 1 ) : 0;

        arsort( $query_counts );
        arsort( $zero_q_counts );
        $top_limit    = 50;
        $top_queries  = array_slice( $query_counts, 0, $top_limit, true );
        $zero_results = array_slice( $zero_q_counts, 0, $top_limit, true );

        $hidden_events = $pro_licensed ? 0 : max( 0, $total_in_db - $lite_cap );
        ?>
        <div class="wrap smartsearch-admin">

            <div class="ss-page-header">
                <div class="ss-page-header-left">
                    <div class="ss-page-header-icon" style="background:#dbeafe;">
                        <span class="dashicons dashicons-chart-bar" aria-hidden="true" style="color:#2563eb;"></span>
                    </div>
                    <div>
                        <h1><?php esc_html_e( 'Analytics', 'smartsearch-lite' ); ?></h1>
                        <p>
                            <?php if ( $pro_licensed ) : ?>
                                <?php
                                /* translators: %d = total events in database */
                                echo esc_html( sprintf( _n( '%d event — full history', '%d events — full history', $total_in_db, 'smartsearch-lite' ), $total_in_db ) );
                                ?>
                            <?php else : ?>
                                <?php
                                /* translators: %d = records shown (cap) */
                                echo esc_html( sprintf( __( 'Showing last %d events', 'smartsearch-lite' ), min( $lite_cap, $total_in_db ) ) );
                                ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <div class="ss-page-header-right">
                    <?php if ( $pro_licensed ) : ?>
                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=smartsearch-analytics&action=export_csv' ), 'smartsearch_export_csv' ) ); ?>"
                       class="button">
                        <span class="dashicons dashicons-download" aria-hidden="true"></span>
                        <?php esc_html_e( 'Export CSV', 'smartsearch-lite' ); ?>
                    </a>
                    <?php else : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=smartsearch-pro' ) ); ?>" class="ss-analytics-lite-badge">
                        <span class="dashicons dashicons-lock" aria-hidden="true"></span>
                        <?php esc_html_e( 'Upgrade for unlimited records &amp; CSV export', 'smartsearch-lite' ); ?>
                    </a>
                    <?php endif; ?>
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
                        <div class="ss-stat-period"><?php esc_html_e( 'In tracked records', 'smartsearch-lite' ); ?></div>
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
                        <div class="ss-stat-period"><?php esc_html_e( 'In tracked records', 'smartsearch-lite' ); ?></div>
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
                        <span class="ss-table-count">
                            <?php echo esc_html( number_format( count( $top_queries ) ) ); ?>
                            <?php if ( ! $pro_licensed ) : ?>
                                <span class="ss-tbl-limit-badge"><?php esc_html_e( 'from last 100 events — Pro: unlimited', 'smartsearch-lite' ); ?></span>
                            <?php endif; ?>
                        </span>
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
                            <?php $rank = 1; foreach ( $top_queries as $query => $cnt ) : ?>
                            <tr>
                                <td class="ss-td-rank"><?php echo esc_html( $rank++ ); ?></td>
                                <td><?php echo esc_html( $query ); ?></td>
                                <td><span class="ss-count-pill"><?php echo esc_html( $cnt ); ?></span></td>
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
                        <span class="ss-table-count"><?php echo esc_html( number_format( count( $zero_results ) ) ); ?></span>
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
                            <?php $rank = 1; foreach ( $zero_results as $query => $cnt ) : ?>
                            <tr>
                                <td class="ss-td-rank"><?php echo esc_html( $rank++ ); ?></td>
                                <td><?php echo esc_html( $query ); ?></td>
                                <td><span class="ss-count-pill ss-count-pill-red"><?php echo esc_html( $cnt ); ?></span></td>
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

            <?php if ( ! $pro_licensed && $hidden_events > 0 ) : ?>
            <!-- Analytics upsell (Lite) -->
            <div class="ss-card ss-card-upsell" style="margin-top:16px;">
                <div class="ss-upsell-inner">
                    <div class="ss-upsell-icon">
                        <span class="dashicons dashicons-chart-line" aria-hidden="true"></span>
                    </div>
                    <div class="ss-upsell-text">
                        <h3><?php esc_html_e( 'Unlock full analytics with Pro', 'smartsearch-lite' ); ?></h3>
                        <p>
                            <?php
                            echo esc_html( sprintf(
                                /* translators: %d = number of hidden events */
                                _n(
                                    'You\'re seeing the latest 100 events. %d older event is hidden. Upgrade to Pro for unlimited history and CSV export.',
                                    'You\'re seeing the latest 100 events. %d older events are hidden. Upgrade to Pro for unlimited history and CSV export.',
                                    $hidden_events,
                                    'smartsearch-lite'
                                ),
                                number_format( $hidden_events )
                            ) );
                            ?>
                        </p>
                    </div>
                    <div class="ss-upsell-action">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=smartsearch-pro' ) ); ?>" class="button button-primary">
                            <?php esc_html_e( 'Upgrade to Pro →', 'smartsearch-lite' ); ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div>
        <?php
    }
    
    public function render_synonyms_page() {
        global $wpdb;
        $table        = $wpdb->prefix . 'smartsearch_synonyms';
        $pro_licensed = SmartSearch_License::is_active();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix.
        $row_count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . esc_sql( $table ) . '`' );
        $at_limit  = ! $pro_licensed && $row_count >= self::LITE_SYNONYM_LIMIT;

        if ( ! $at_limit && isset( $_POST['add_synonym'] ) && wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ?? '' ), 'smartsearch_synonym' ) ) {
            $term    = sanitize_text_field( wp_unslash( $_POST['term'] ?? '' ) );
            $synonym = sanitize_text_field( wp_unslash( $_POST['synonym'] ?? '' ) );
            if ( $term && $synonym ) {
                $wpdb->replace( $table, [ 'term' => mb_strtolower( $term ), 'synonym' => mb_strtolower( $synonym ) ] );
                $wpdb->replace( $table, [ 'term' => mb_strtolower( $synonym ), 'synonym' => mb_strtolower( $term ) ] );
                $row_count += 2;
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Synonym pair added.', 'smartsearch-lite' ) . '</p></div>';
            }
        }

        if ( isset( $_GET['delete'] ) && wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), 'delete_synonym' ) ) {
            $wpdb->delete( $table, [ 'id' => (int) $_GET['delete'] ] );
            $row_count -= 2;
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Synonym deleted.', 'smartsearch-lite' ) . '</p></div>';
        }

        $display_limit = $pro_licensed ? 1000 : 500;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $synonyms = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . esc_sql( $table ) . '` ORDER BY term ASC LIMIT %d', $display_limit ) );
        $total    = count( $synonyms );
        $pairs    = (int) round( $row_count / 2 );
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
                            echo esc_html( sprintf( _n( '%d pair — bidirectional word associations', '%d pairs — bidirectional word associations', $pairs, 'smartsearch-lite' ), $pairs ) );
                            if ( ! $pro_licensed ) {
                                echo ' &nbsp;<span style="color:#92400e;background:#fef3c7;border-radius:4px;padding:1px 7px;font-size:11px;">'
                                    . esc_html( sprintf(
                                        /* translators: %1$d = current rows, %2$d = max rows */
                                        __( '%1$d / %2$d rows — upgrade for unlimited', 'smartsearch-lite' ),
                                        $row_count,
                                        self::LITE_SYNONYM_LIMIT
                                    ) )
                                    . '</span>';
                            }
                            ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Add new synonym or locked upsell -->
            <?php if ( $at_limit ) : ?>
            <div class="ss-card ss-card-upsell">
                <div class="ss-upsell-inner">
                    <div class="ss-upsell-icon">
                        <span class="dashicons dashicons-lock" aria-hidden="true"></span>
                    </div>
                    <div class="ss-upsell-text">
                        <h3><?php esc_html_e( 'Synonym limit reached', 'smartsearch-lite' ); ?></h3>
                        <p>
                            <?php
                            echo esc_html( sprintf(
                                /* translators: %d = row limit */
                                __( 'Lite allows up to %d synonym rows (~50 custom pairs). Upgrade to Pro for unlimited synonyms.', 'smartsearch-lite' ),
                                self::LITE_SYNONYM_LIMIT
                            ) );
                            ?>
                        </p>
                    </div>
                    <div class="ss-upsell-action">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=smartsearch-pro' ) ); ?>" class="button button-primary">
                            <?php esc_html_e( 'Upgrade to Pro →', 'smartsearch-lite' ); ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php else : ?>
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
                        <?php if ( ! $pro_licensed ) : ?>
                        <p class="description">
                            <?php
                            echo esc_html( sprintf(
                                /* translators: %1$d = remaining, %2$d = limit */
                                __( '%1$d rows remaining before the Lite limit of %2$d rows. Upgrade to Pro for unlimited.', 'smartsearch-lite' ),
                                max( 0, self::LITE_SYNONYM_LIMIT - $row_count ),
                                self::LITE_SYNONYM_LIMIT
                            ) );
                            ?>
                        </p>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
            <?php endif; ?>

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
