<?php
/**
 * Use the same SmartSearch ranking for the main WooCommerce / WordPress product search (theme search box).
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Shop_Search {

    public function __construct() {
        add_action('pre_get_posts', [$this, 'integrate_product_search'], 50);
        add_filter('posts_search', [$this, 'strip_native_search_sql'], 9999, 2);
    }

    /**
     * Remove default post_title/content LIKE clauses so post__in relevance order is not filtered out.
     */
    public function strip_native_search_sql($search, $wp_query) {
        if (is_admin() || !$wp_query->is_main_query()) {
            return $search;
        }
        if (!$wp_query->get('smartsearch_bypass_native_search')) {
            return $search;
        }
        return '';
    }

    public function integrate_product_search($query) {
        if (is_admin() || !$query->is_main_query() || !$query->is_search()) {
            return;
        }

        if (get_option('smartsearch_shop_search_integration', '1') !== '1') {
            return;
        }

        if (!class_exists('WooCommerce')) {
            return;
        }

        $post_type = $query->get('post_type');
        $is_product = ($post_type === 'product')
            || (is_array($post_type) && in_array('product', $post_type, true));

        if (!$is_product) {
            return;
        }

        $term = $query->get('s');
        if (!is_string($term) || mb_strlen(trim($term)) < 2) {
            return;
        }

        $term = sanitize_text_field(wp_unslash($term));

        $cap = (int) apply_filters('smartsearch_shop_max_results', 300);
        $cap = min(500, max(24, $cap));

        $engine = new SmartSearch_Search();
        $result = $engine->search($term, $cap);

        $ids = [];
        foreach ($result['products'] as $p) {
            if (!empty($p['id'])) {
                $ids[] = (int) $p['id'];
            }
        }

        $ids = array_values(array_unique(array_filter($ids)));

        if (empty($ids)) {
            $query->set('post__in', [0]);
            $query->set('smartsearch_bypass_native_search', true);
            return;
        }

        $query->set('post__in', $ids);
        $query->set('orderby', 'post__in');
        $query->set('order', 'ASC');
        $query->set('smartsearch_bypass_native_search', true);
    }
}
