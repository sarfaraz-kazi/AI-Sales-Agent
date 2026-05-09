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
        $stats = $indexer->get_stats();
        ?>
        <div class="wrap smartsearch-admin">
            <h1>SmartSearch AI Settings</h1>
            
            <?php settings_errors(); ?>
            
            <form method="post" action="options.php">
                <?php settings_fields('smartsearch_settings'); ?>
                
                <!-- Widget Settings -->
                <div class="smartsearch-card">
                    <h2>Widget Settings</h2>
                    
                    <table class="form-table">
                        <tr>
                            <th>Enable Widget</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="smartsearch_enabled" value="1" 
                                           <?php checked(get_option('smartsearch_enabled', '1'), '1'); ?>>
                                    Show search widget on store pages
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th>Position</th>
                            <td>
                                <select name="smartsearch_position">
                                    <option value="bottom-right" <?php selected(get_option('smartsearch_position'), 'bottom-right'); ?>>Bottom Right</option>
                                    <option value="bottom-left" <?php selected(get_option('smartsearch_position'), 'bottom-left'); ?>>Bottom Left</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th>Primary Color</th>
                            <td>
                                <input type="text" name="smartsearch_color" 
                                       value="<?php echo esc_attr(get_option('smartsearch_color', '#6B4EFF')); ?>"
                                       class="smartsearch-color-picker">
                            </td>
                        </tr>
                        <tr>
                            <th>Widget Title</th>
                            <td>
                                <input type="text" name="smartsearch_title" class="regular-text"
                                       value="<?php echo esc_attr(get_option('smartsearch_title', 'Find Products')); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th>Placeholder Text</th>
                            <td>
                                <input type="text" name="smartsearch_placeholder" class="regular-text"
                                       value="<?php echo esc_attr(get_option('smartsearch_placeholder', "Describe what you're looking for...")); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th>Show on Mobile</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="smartsearch_show_mobile" value="1"
                                           <?php checked(get_option('smartsearch_show_mobile', '1'), '1'); ?>>
                                    Display widget on mobile devices
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th>Theme search</th>
                            <td>
                                <input type="hidden" name="smartsearch_shop_search_integration" value="0" />
                                <label>
                                    <input type="checkbox" name="smartsearch_shop_search_integration" value="1"
                                           <?php checked(get_option('smartsearch_shop_search_integration', '1'), '1'); ?>>
                                    Use SmartSearch ranking for the main WooCommerce product search (search results page)
                                </label>
                                <p class="description">When customers use the store&rsquo;s search box (not only the widget), results are ordered with the same smart algorithm. You can raise the result cap with the <code>smartsearch_shop_max_results</code> filter (default 300).</p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Index Status -->
                <div class="smartsearch-card">
                    <h2>Search Index</h2>
                    
                    <table class="form-table">
                        <tr>
                            <th>Index Status</th>
                            <td>
                                <p><strong>Products Indexed:</strong> <?php echo esc_html($stats['products_indexed']); ?></p>
                                <p><strong>Total Terms:</strong> <?php echo esc_html(number_format($stats['total_terms'])); ?></p>
                                <p><strong>Last Rebuilt:</strong> <?php echo esc_html($stats['last_index']); ?></p>
                                <p>
                                    <button type="button" id="rebuild-index" class="button">
                                        Rebuild Search Index
                                    </button>
                                    <span id="index-status"></span>
                                </p>
                                <p class="description">
                                    The index rebuilds automatically when products are added or updated. 
                                    Manual rebuild is only needed if search results seem outdated.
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
    
    public function render_analytics_page() {
        global $wpdb;
        $table = $wpdb->prefix . 'smartsearch_events';
        
        // Get stats for last 30 days
        $cutoff = date('Y-m-d H:i:s', strtotime('-30 days'));
        
        $total_searches = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE event_type = 'search' AND created_at >= %s",
            $cutoff
        ));
        
        $total_clicks = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE event_type = 'click' AND created_at >= %s",
            $cutoff
        ));
        
        $ctr = $total_searches > 0 ? round(($total_clicks / $total_searches) * 100, 2) : 0;
        
        $top_queries = $wpdb->get_results($wpdb->prepare(
            "SELECT query, COUNT(*) as count 
             FROM $table 
             WHERE event_type = 'search' AND query IS NOT NULL AND created_at >= %s
             GROUP BY query 
             ORDER BY count DESC 
             LIMIT 20",
            $cutoff
        ));
        
        $zero_results = $wpdb->get_results($wpdb->prepare(
            "SELECT query, COUNT(*) as count 
             FROM $table 
             WHERE event_type = 'search' AND results_count = 0 AND created_at >= %s
             GROUP BY query 
             ORDER BY count DESC 
             LIMIT 20",
            $cutoff
        ));
        ?>
        <div class="wrap smartsearch-admin">
            <h1>SmartSearch Analytics</h1>
            
            <div class="smartsearch-stats-grid">
                <div class="smartsearch-stat-card">
                    <h3>Total Searches</h3>
                    <div class="stat-value"><?php echo esc_html(number_format($total_searches)); ?></div>
                    <div class="stat-period">Last 30 days</div>
                </div>
                
                <div class="smartsearch-stat-card">
                    <h3>Product Clicks</h3>
                    <div class="stat-value"><?php echo esc_html(number_format($total_clicks)); ?></div>
                    <div class="stat-period">Last 30 days</div>
                </div>
                
                <div class="smartsearch-stat-card">
                    <h3>Click-Through Rate</h3>
                    <div class="stat-value"><?php echo esc_html($ctr); ?>%</div>
                    <div class="stat-period">Last 30 days</div>
                </div>
            </div>
            
            <div class="smartsearch-tables-grid">
                <div class="smartsearch-card">
                    <h2>Top Searches</h2>
                    <?php if ($top_queries): ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Query</th>
                                <th width="80">Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_queries as $q): ?>
                            <tr>
                                <td><?php echo esc_html($q->query); ?></td>
                                <td><?php echo esc_html($q->count); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <p>No search data yet.</p>
                    <?php endif; ?>
                </div>
                
                <div class="smartsearch-card">
                    <h2>Zero Result Searches</h2>
                    <p class="description">These queries returned no results. Consider adding products or synonyms.</p>
                    <?php if ($zero_results): ?>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Query</th>
                                <th width="80">Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($zero_results as $q): ?>
                            <tr>
                                <td><?php echo esc_html($q->query); ?></td>
                                <td><?php echo esc_html($q->count); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <p>No zero-result searches. Great!</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }
    
    public function render_synonyms_page() {
        global $wpdb;
        $table = $wpdb->prefix . 'smartsearch_synonyms';
        
        // Handle form submission
        if (isset($_POST['add_synonym']) && wp_verify_nonce($_POST['_wpnonce'], 'smartsearch_synonym')) {
            $term = sanitize_text_field($_POST['term']);
            $synonym = sanitize_text_field($_POST['synonym']);
            
            if ($term && $synonym) {
                $wpdb->replace($table, ['term' => mb_strtolower($term), 'synonym' => mb_strtolower($synonym)]);
                $wpdb->replace($table, ['term' => mb_strtolower($synonym), 'synonym' => mb_strtolower($term)]);
                echo '<div class="notice notice-success"><p>Synonym added!</p></div>';
            }
        }
        
        if (isset($_GET['delete']) && wp_verify_nonce($_GET['_wpnonce'], 'delete_synonym')) {
            $id = intval($_GET['delete']);
            $wpdb->delete($table, ['id' => $id]);
            echo '<div class="notice notice-success"><p>Synonym deleted!</p></div>';
        }
        
        $synonyms = $wpdb->get_results("SELECT * FROM $table ORDER BY term ASC LIMIT 200");
        ?>
        <div class="wrap smartsearch-admin">
            <h1>Search Synonyms</h1>
            <p>Add word associations to improve search results. When someone searches for "term", products with "synonym" will also be found.</p>
            
            <div class="smartsearch-card">
                <h2>Add New Synonym</h2>
                <form method="post">
                    <?php wp_nonce_field('smartsearch_synonym'); ?>
                    <table class="form-table">
                        <tr>
                            <th>Term</th>
                            <td><input type="text" name="term" class="regular-text" placeholder="e.g., red"></td>
                        </tr>
                        <tr>
                            <th>Synonym</th>
                            <td><input type="text" name="synonym" class="regular-text" placeholder="e.g., lal (Hindi for red)"></td>
                        </tr>
                    </table>
                    <p><button type="submit" name="add_synonym" class="button button-primary">Add Synonym</button></p>
                </form>
            </div>
            
            <div class="smartsearch-card">
                <h2>Current Synonyms</h2>
                <?php if ($synonyms): ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Term</th>
                            <th>Synonym</th>
                            <th width="100">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($synonyms as $s): ?>
                        <tr>
                            <td><?php echo esc_html($s->term); ?></td>
                            <td><?php echo esc_html($s->synonym); ?></td>
                            <td>
                                <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=smartsearch-synonyms&delete=' . $s->id), 'delete_synonym'); ?>" 
                                   class="button button-small" 
                                   onclick="return confirm('Delete this synonym?')">Delete</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p>No synonyms added yet.</p>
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
}
