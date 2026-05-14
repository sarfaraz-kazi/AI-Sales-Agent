<?php
/**
 * Admin settings page
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Admin {
    
    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('admin_notices', [$this, 'license_notice']);
        add_action('wp_ajax_smartsearch_test_connection', [$this, 'ajax_test_connection']);
        add_action('wp_ajax_smartsearch_manual_sync', [$this, 'ajax_manual_sync']);
    }

    public function license_notice() {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        if (!class_exists('SmartSearch_License') || SmartSearch_License::api_url() === '') {
            return;
        }
        if (SmartSearch_License::is_active()) {
            return;
        }
        echo '<div class="notice notice-error"><p>';
        esc_html_e('SmartSearch AI: Your license is inactive or could not be verified. Enter a valid license key below or check your connection to the license server.', 'smartsearch-ai');
        echo '</p></div>';
    }
    
    /**
     * Add admin menu
     */
    public function add_menu() {
        add_menu_page(
            __('SmartSearch AI', 'smartsearch-ai'),
            __('SmartSearch AI', 'smartsearch-ai'),
            'manage_woocommerce',
            'smartsearch-settings',
            [$this, 'render_settings_page'],
            'dashicons-search',
            56
        );
        
        add_submenu_page(
            'smartsearch-settings',
            __('Settings', 'smartsearch-ai'),
            __('Settings', 'smartsearch-ai'),
            'manage_woocommerce',
            'smartsearch-settings'
        );
        
        add_submenu_page(
            'smartsearch-settings',
            __('Analytics', 'smartsearch-ai'),
            __('Analytics', 'smartsearch-ai'),
            'manage_woocommerce',
            'smartsearch-analytics',
            [$this, 'render_analytics_page']
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        // API Settings
        register_setting('smartsearch_settings', 'smartsearch_api_key', [
            'sanitize_callback' => 'sanitize_text_field',
        ]);

        register_setting('smartsearch_settings', SmartSearch_License::OPTION_KEY, [
            'sanitize_callback' => function ($raw) {
                $v = sanitize_text_field($raw);
                delete_transient(SmartSearch_License::TRANSIENT_RESULT);
                if ($v === '') {
                    update_option(SmartSearch_License::OPTION_STATUS, 'inactive');
                    return '';
                }
                if (SmartSearch_License::api_url() !== '') {
                    $lic = new SmartSearch_License();
                    $lic->remote_validate($v);
                }
                return $v;
            },
        ]);
        
        // Widget Settings
        register_setting('smartsearch_settings', 'smartsearch_position');
        register_setting('smartsearch_settings', 'smartsearch_color', [
            'sanitize_callback' => 'sanitize_hex_color',
        ]);
        register_setting('smartsearch_settings', 'smartsearch_title', [
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        register_setting('smartsearch_settings', 'smartsearch_placeholder', [
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        register_setting('smartsearch_settings', 'smartsearch_language');
        register_setting('smartsearch_settings', 'smartsearch_show_mobile');
        
        // A/B Testing
        register_setting('smartsearch_settings', 'smartsearch_ab_enabled');
        register_setting('smartsearch_settings', 'smartsearch_ab_percentage', [
            'sanitize_callback' => 'absint',
        ]);
        
        // Excluded pages (post IDs)
        register_setting('smartsearch_settings', 'smartsearch_shop_search_integration', [
            'sanitize_callback' => function ($v) {
                return ($v === '1' || $v === 1) ? '1' : '0';
            },
            'default' => '1',
        ]);

        register_setting('smartsearch_settings', 'smartsearch_excluded_pages', [
            'sanitize_callback' => function ($value) {
                if (empty($value) || !is_array($value)) {
                    return [];
                }
                $ids = array_values(array_unique(array_map('absint', $value)));
                return array_values(array_filter($ids));
            },
            'default' => [],
        ]);
    }
    
    /**
     * Enqueue admin scripts
     */
    public function enqueue_scripts($hook) {
        if (strpos($hook, 'smartsearch') === false) {
            return;
        }
        
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        
        wp_enqueue_style(
            'smartsearch-admin',
            SMARTSEARCH_PRO_PLUGIN_URL . 'assets/css/admin.css',
            [],
            SMARTSEARCH_PRO_VERSION
        );
        
        wp_enqueue_script(
            'smartsearch-admin',
            SMARTSEARCH_PRO_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery', 'wp-color-picker'],
            SMARTSEARCH_PRO_VERSION,
            true
        );
        
        wp_localize_script('smartsearch-admin', 'smartsearchAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('smartsearch_admin'),
        ]);
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        $api_key = get_option('smartsearch_api_key', '');
        $license_key = get_option(SmartSearch_License::OPTION_KEY, '');
        $license_status = get_option(SmartSearch_License::OPTION_STATUS, '');
        $position = get_option('smartsearch_position', 'bottom-right');
        $color = get_option('smartsearch_color', '#6B4EFF');
        $title = get_option('smartsearch_title', 'Find Products');
        $placeholder = get_option('smartsearch_placeholder', 'What are you looking for?');
        $language = get_option('smartsearch_language', 'en');
        $show_mobile = get_option('smartsearch_show_mobile', '1');
        $shop_search_integration = get_option('smartsearch_shop_search_integration', '1');
        $ab_enabled = get_option('smartsearch_ab_enabled', '0');
        $ab_percentage = get_option('smartsearch_ab_percentage', '100');
        $last_sync = get_option('smartsearch_last_sync', '');
        $product_count = get_option('smartsearch_product_count', 0);
        $excluded_pages = get_option('smartsearch_excluded_pages', []);
        if (!is_array($excluded_pages)) {
            $excluded_pages = [];
        }
        $excluded_pages = array_map('intval', $excluded_pages);
        
        ?>
        <div class="wrap smartsearch-admin">
            <h1><?php _e('SmartSearch AI Settings', 'smartsearch-ai'); ?></h1>
            
            <?php settings_errors(); ?>
            
            <form method="post" action="options.php">
                <?php settings_fields('smartsearch_settings'); ?>
                
                <!-- API Configuration -->
                <div class="smartsearch-card">
                    <h2><?php _e('API Configuration', 'smartsearch-ai'); ?></h2>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="smartsearch_api_key"><?php _e('API Key', 'smartsearch-ai'); ?></label>
                            </th>
                            <td>
                                <input type="password" 
                                       id="smartsearch_api_key" 
                                       name="smartsearch_api_key" 
                                       value="<?php echo esc_attr($api_key); ?>" 
                                       class="regular-text">
                                <button type="button" id="test-connection" class="button">
                                    <?php _e('Test Connection', 'smartsearch-ai'); ?>
                                </button>
                                <span id="connection-status"></span>
                                <p class="description">
                                    <?php _e('Enter your SmartSearch API key. Get one at yoursite.com/pricing', 'smartsearch-ai'); ?>
                                </p>
                            </td>
                        </tr>
                        <?php if (SmartSearch_License::api_url() !== '') : ?>
                        <tr>
                            <th scope="row">
                                <label for="smartsearch_license_key"><?php _e('License Key', 'smartsearch-ai'); ?></label>
                            </th>
                            <td>
                                <input type="password"
                                       id="smartsearch_license_key"
                                       name="<?php echo esc_attr(SmartSearch_License::OPTION_KEY); ?>"
                                       value="<?php echo esc_attr($license_key); ?>"
                                       class="regular-text"
                                       autocomplete="off">
                                <p class="description">
                                    <?php
                                    printf(
                                        /* translators: %s: license status */
                                        esc_html__('Status: %s', 'smartsearch-ai'),
                                        esc_html($license_status !== '' ? $license_status : __('unknown', 'smartsearch-ai'))
                                    );
                                    ?>
                                </p>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
                
                <!-- Widget Appearance -->
                <div class="smartsearch-card">
                    <h2><?php _e('Widget Appearance', 'smartsearch-ai'); ?></h2>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="smartsearch_position"><?php _e('Position', 'smartsearch-ai'); ?></label>
                            </th>
                            <td>
                                <select id="smartsearch_position" name="smartsearch_position">
                                    <option value="bottom-right" <?php selected($position, 'bottom-right'); ?>>
                                        <?php _e('Bottom Right', 'smartsearch-ai'); ?>
                                    </option>
                                    <option value="bottom-left" <?php selected($position, 'bottom-left'); ?>>
                                        <?php _e('Bottom Left', 'smartsearch-ai'); ?>
                                    </option>
                                    <option value="inline" <?php selected($position, 'inline'); ?>>
                                        <?php _e('Inline (in footer slot)', 'smartsearch-ai'); ?>
                                    </option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="smartsearch_color"><?php _e('Primary Color', 'smartsearch-ai'); ?></label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="smartsearch_color" 
                                       name="smartsearch_color" 
                                       value="<?php echo esc_attr($color); ?>" 
                                       class="smartsearch-color-picker">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="smartsearch_title"><?php _e('Widget Title', 'smartsearch-ai'); ?></label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="smartsearch_title" 
                                       name="smartsearch_title" 
                                       value="<?php echo esc_attr($title); ?>" 
                                       class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="smartsearch_placeholder"><?php _e('Input Placeholder', 'smartsearch-ai'); ?></label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="smartsearch_placeholder" 
                                       name="smartsearch_placeholder" 
                                       value="<?php echo esc_attr($placeholder); ?>" 
                                       class="regular-text">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="smartsearch_language"><?php _e('Language', 'smartsearch-ai'); ?></label>
                            </th>
                            <td>
                                <select id="smartsearch_language" name="smartsearch_language">
                                    <option value="en" <?php selected($language, 'en'); ?>>English</option>
                                    <option value="hi" <?php selected($language, 'hi'); ?>>Hindi</option>
                                    <option value="gu" <?php selected($language, 'gu'); ?>>Gujarati</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <?php _e('Show on Mobile', 'smartsearch-ai'); ?>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" 
                                           name="smartsearch_show_mobile" 
                                           value="1" 
                                           <?php checked($show_mobile, '1'); ?>>
                                    <?php _e('Display widget on mobile devices', 'smartsearch-ai'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <?php _e('Theme product search', 'smartsearch-ai'); ?>
                            </th>
                            <td>
                                <input type="hidden" name="smartsearch_shop_search_integration" value="0" />
                                <label>
                                    <input type="checkbox"
                                           name="smartsearch_shop_search_integration"
                                           value="1"
                                           <?php checked($shop_search_integration, '1'); ?>>
                                    <?php _e('Use the same AI search ranking on the WooCommerce search results page (store search box)', 'smartsearch-ai'); ?>
                                </label>
                                <p class="description">
                                    <?php _e('Uses your API (counts toward query quota). Cap per page is lower than Lite; adjust with the smartsearch_shop_max_results filter.', 'smartsearch-ai'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Exclude pages -->
                <div class="smartsearch-card">
                    <h2><?php _e('Exclude Pages', 'smartsearch-ai'); ?></h2>
                    <p class="description"><?php _e('The widget will not load on the selected pages.', 'smartsearch-ai'); ?></p>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="smartsearch_excluded_pages"><?php _e('Pages', 'smartsearch-ai'); ?></label>
                            </th>
                            <td>
                                <input type="hidden" name="smartsearch_excluded_pages[]" value="0" />
                                <select id="smartsearch_excluded_pages"
                                        name="smartsearch_excluded_pages[]"
                                        multiple
                                        size="8"
                                        style="width:100%;max-width:480px;">
                                    <?php
                                    $pages = get_pages(['sort_column' => 'post_title', 'sort_order' => 'ASC']);
                                    foreach ($pages as $p) {
                                        $pid = (int) $p->ID;
                                        printf(
                                            '<option value="%1$d"%3$s>%2$s</option>',
                                            $pid,
                                            esc_html($p->post_title),
                                            in_array($pid, $excluded_pages, true) ? ' selected' : ''
                                        );
                                    }
                                    ?>
                                </select>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- A/B Testing -->
                <div class="smartsearch-card">
                    <h2><?php _e('A/B Testing', 'smartsearch-ai'); ?></h2>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <?php _e('Enable A/B Testing', 'smartsearch-ai'); ?>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" 
                                           name="smartsearch_ab_enabled" 
                                           value="1" 
                                           <?php checked($ab_enabled, '1'); ?>>
                                    <?php _e('Show widget to only a percentage of visitors', 'smartsearch-ai'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="smartsearch_ab_percentage"><?php _e('Percentage', 'smartsearch-ai'); ?></label>
                            </th>
                            <td>
                                <input type="number" 
                                       id="smartsearch_ab_percentage" 
                                       name="smartsearch_ab_percentage" 
                                       value="<?php echo esc_attr($ab_percentage); ?>" 
                                       min="1" 
                                       max="100" 
                                       class="small-text">
                                <span>%</span>
                                <p class="description">
                                    <?php _e('Percentage of visitors who will see the widget', 'smartsearch-ai'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Sync Status -->
                <div class="smartsearch-card">
                    <h2><?php _e('Product Sync', 'smartsearch-ai'); ?></h2>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php _e('Sync Status', 'smartsearch-ai'); ?></th>
                            <td>
                                <p>
                                    <strong><?php _e('Products Indexed:', 'smartsearch-ai'); ?></strong> 
                                    <span id="product-count"><?php echo esc_html($product_count); ?></span>
                                </p>
                                <p>
                                    <strong><?php _e('Last Sync:', 'smartsearch-ai'); ?></strong> 
                                    <span id="last-sync">
                                        <?php echo $last_sync ? esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($last_sync))) : __('Never', 'smartsearch-ai'); ?>
                                    </span>
                                </p>
                                <p>
                                    <button type="button" id="manual-sync" class="button button-secondary">
                                        <?php _e('Sync All Products Now', 'smartsearch-ai'); ?>
                                    </button>
                                    <span id="sync-status"></span>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
    
    /**
     * Render analytics page
     */
    public function render_analytics_page() {
        $api = new SmartSearch_API();
        $stats = $api->get_stats(30);
        
        ?>
        <div class="wrap smartsearch-admin">
            <h1><?php _e('SmartSearch Analytics', 'smartsearch-ai'); ?></h1>
            
            <?php if (is_wp_error($stats)): ?>
                <div class="notice notice-error">
                    <p><?php _e('Unable to load analytics. Please check your API connection.', 'smartsearch-ai'); ?></p>
                </div>
            <?php else: ?>
                <!-- Stats Cards -->
                <div class="smartsearch-stats-grid">
                    <div class="smartsearch-stat-card">
                        <h3><?php _e('Total Searches', 'smartsearch-ai'); ?></h3>
                        <div class="stat-value"><?php echo esc_html($stats['total_searches'] ?? 0); ?></div>
                        <div class="stat-period"><?php _e('Last 30 days', 'smartsearch-ai'); ?></div>
                    </div>
                    
                    <div class="smartsearch-stat-card">
                        <h3><?php _e('Product Clicks', 'smartsearch-ai'); ?></h3>
                        <div class="stat-value"><?php echo esc_html($stats['total_clicks'] ?? 0); ?></div>
                        <div class="stat-period"><?php _e('Last 30 days', 'smartsearch-ai'); ?></div>
                    </div>
                    
                    <div class="smartsearch-stat-card">
                        <h3><?php _e('Click-Through Rate', 'smartsearch-ai'); ?></h3>
                        <div class="stat-value"><?php echo esc_html($stats['ctr_percent'] ?? 0); ?>%</div>
                        <div class="stat-period"><?php _e('Last 30 days', 'smartsearch-ai'); ?></div>
                    </div>
                    
                    <div class="smartsearch-stat-card">
                        <h3><?php _e('Add to Cart', 'smartsearch-ai'); ?></h3>
                        <div class="stat-value"><?php echo esc_html($stats['add_to_cart'] ?? 0); ?></div>
                        <div class="stat-period"><?php _e('Last 30 days', 'smartsearch-ai'); ?></div>
                    </div>
                </div>
                
                <!-- Usage -->
                <div class="smartsearch-card">
                    <h2><?php _e('Usage This Month', 'smartsearch-ai'); ?></h2>
                    <p>
                        <strong><?php echo esc_html($stats['queries_this_month'] ?? 0); ?></strong> 
                        / <?php echo esc_html($stats['monthly_limit'] ?? 1000); ?> 
                        <?php _e('queries used', 'smartsearch-ai'); ?>
                    </p>
                    <div class="usage-bar">
                        <?php 
                        $usage_percent = ($stats['monthly_limit'] ?? 1000) > 0 
                            ? min(100, ($stats['queries_this_month'] ?? 0) / ($stats['monthly_limit'] ?? 1000) * 100)
                            : 0;
                        ?>
                        <div class="usage-fill" style="width: <?php echo esc_attr($usage_percent); ?>%"></div>
                    </div>
                </div>
                
                <!-- Top Queries -->
                <?php if (!empty($stats['top_queries'])): ?>
                <div class="smartsearch-card">
                    <h2><?php _e('Top Searches', 'smartsearch-ai'); ?></h2>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php _e('Query', 'smartsearch-ai'); ?></th>
                                <th width="100"><?php _e('Count', 'smartsearch-ai'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats['top_queries'] as $query): ?>
                            <tr>
                                <td><?php echo esc_html($query['query']); ?></td>
                                <td><?php echo esc_html($query['count']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * AJAX: Test API connection
     */
    public function ajax_test_connection() {
        check_ajax_referer('smartsearch_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Unauthorized');
        }
        
        $api = new SmartSearch_API();
        $connected = $api->test_connection();
        
        if ($connected) {
            wp_send_json_success(['message' => __('Connection successful!', 'smartsearch-ai')]);
        } else {
            wp_send_json_error(['message' => __('Connection failed. Check your API key.', 'smartsearch-ai')]);
        }
    }
    
    /**
     * AJAX: Manual sync
     */
    public function ajax_manual_sync() {
        check_ajax_referer('smartsearch_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Unauthorized');
        }
        
        $sync = new SmartSearch_Sync();
        $result = $sync->sync_all_products();
        
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        } else {
            wp_send_json_success([
                'message' => sprintf(
                    __('Synced %d products successfully!', 'smartsearch-ai'),
                    $result['synced']
                ),
                'synced' => $result['synced'],
                'failed' => $result['failed'],
            ]);
        }
    }
}
