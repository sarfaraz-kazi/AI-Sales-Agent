<?php
/**
 * Theme / shop product search uses the same remote vector ranking as the widget.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Shop_Search {

    public function __construct() {
        add_action('pre_get_posts', [$this, 'integrate_product_search'], 50);
        add_filter('posts_search', [$this, 'strip_native_search_sql'], 9999, 2);
    }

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

        if (class_exists('SmartSearch_License') && !SmartSearch_License::is_active()) {
            return;
        }

        $api_key = get_option('smartsearch_api_key', '');
        if ($api_key === '') {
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

        $cap = (int) apply_filters('smartsearch_shop_max_results', 100);
        $cap = min(100, max(12, $cap));

        $api = new SmartSearch_API();
        $res = $api->search($term, $cap, 0, true);

        if (is_wp_error($res) || empty($res['results']) || !is_array($res['results'])) {
            return;
        }

        $ids = [];
        foreach ($res['results'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $pid = isset($row['product_id']) ? (int) $row['product_id'] : 0;
            if ($pid > 0) {
                $ids[] = $pid;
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
