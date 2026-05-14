<?php
/**
 * Frontend widget injection
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Widget {
    
    public function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_widget']);
        add_action('wp_footer', [$this, 'render_widget_container']);
    }
    
    /**
     * Check if widget should be shown
     */
    private function should_show_widget() {
        if (class_exists('SmartSearch_License') && !SmartSearch_License::is_active()) {
            return false;
        }

        // Check API key
        $api_key = get_option('smartsearch_api_key', '');
        if (empty($api_key)) {
            return false;
        }
        
        // Check if on excluded page
        $excluded = get_option('smartsearch_excluded_pages', []);
        if (!empty($excluded) && is_array($excluded)) {
            if (in_array(get_the_ID(), $excluded)) {
                return false;
            }
        }
        
        // Check mobile setting
        $show_mobile = get_option('smartsearch_show_mobile', '1');
        if ($show_mobile !== '1' && wp_is_mobile()) {
            return false;
        }
        
        // A/B testing
        $ab_enabled = get_option('smartsearch_ab_enabled', '0');
        if ($ab_enabled === '1') {
            $ab_percentage = intval(get_option('smartsearch_ab_percentage', '100'));

            $cookie_name = 'smartsearch_ab_' . md5(site_url());

            if (isset($_COOKIE[$cookie_name])) {
                $this->ab_variant = $_COOKIE[$cookie_name] === '1' ? 'test' : 'control';
                return $_COOKIE[$cookie_name] === '1';
            }

            $show = (mt_rand(1, 100) <= $ab_percentage);
            $this->ab_variant = $show ? 'test' : 'control';

            // Set cookie (30 days)
            setcookie($cookie_name, $show ? '1' : '0', time() + (30 * DAY_IN_SECONDS), '/');

            if (!$show) {
                return false;
            }
        }

        return true;
    }

    /** @var string A/B variant for this visitor: 'test' | 'control' | '' */
    private $ab_variant = '';
    
    /**
     * Enqueue widget scripts
     */
    public function enqueue_widget() {
        if (!$this->should_show_widget()) {
            return;
        }
        
        // Widget JS - loaded async to not block page
        wp_enqueue_script(
            'smartsearch-widget',
            SMARTSEARCH_PRO_PLUGIN_URL . 'assets/js/widget.js',
            [],
            SMARTSEARCH_PRO_VERSION,
            true
        );
        
        // Pass configuration to widget
        wp_localize_script('smartsearch-widget', 'SmartSearchConfig', [
            'apiKey'      => get_option('smartsearch_api_key'),
            'apiUrl'      => SMARTSEARCH_PRO_API_URL,
            'position'    => get_option('smartsearch_position', 'bottom-right'),
            'color'       => get_option('smartsearch_color', '#6B4EFF'),
            'title'       => get_option('smartsearch_title', 'Find Products'),
            'placeholder' => get_option('smartsearch_placeholder', 'What are you looking for?'),
            'language'    => get_option('smartsearch_language', 'en'),
            'currency'    => get_woocommerce_currency_symbol(),
            'addToCartUrl' => wc_get_cart_url(),
            'ajaxUrl'     => admin_url('admin-ajax.php'),
            'nonce'       => wp_create_nonce('smartsearch_widget'),
            'abVariant'   => $this->ab_variant, // 'test' | 'control' | '' — sent in every tracking call
        ]);
    }
    
    /**
     * Render widget container
     */
    public function render_widget_container() {
        if (!$this->should_show_widget()) {
            return;
        }
        
        echo '<div id="smartsearch-widget-root"></div>';
    }
}
