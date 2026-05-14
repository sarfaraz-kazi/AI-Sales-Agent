<?php
/**
 * Product sync functionality
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Sync {
    
    private $api;
    private $batch_size = 50;
    
    /** @var int Max payloads per API request */
    private $api_batch_max = 100;
    
    public function __construct() {
        $this->api = new SmartSearch_API();
        
        add_action('smartsearch_initial_sync', [$this, 'sync_all_products']);
        add_action('smartsearch_daily_sync', [$this, 'sync_all_products']);
    }
    
    /**
     * Sync all products (simple + variable; variable products expand to each variation)
     */
    public function sync_all_products() {
        global $wpdb;

        if (class_exists('SmartSearch_License') && !SmartSearch_License::is_active()) {
            return new WP_Error('license', __('SmartSearch license is not active.', 'smartsearch-ai'));
        }
        
        // In addon mode the key is under smartsearch_pro_api_key; standalone uses smartsearch_api_key.
        $api_key = (string) get_option( 'smartsearch_pro_api_key', '' );
        if ( $api_key === '' ) {
            $api_key = (string) get_option( 'smartsearch_api_key', '' );
        }
        if ( empty( $api_key ) ) {
            return new WP_Error( 'no_api_key', 'API key not configured' );
        }
        
        $wpdb->insert(
            $wpdb->prefix . 'smartsearch_sync_log',
            [
                'status' => 'running',
                'started_at' => current_time('mysql'),
            ]
        );
        $log_id = $wpdb->insert_id;
        
        $page = 1;
        $total_synced = 0;
        $total_failed = 0;
        $pending = [];
        
        do {
            $products = wc_get_products([
                'status' => 'publish',
                'limit' => $this->batch_size,
                'page' => $page,
                'type' => ['simple', 'variable'],
            ]);
            
            if (empty($products)) {
                break;
            }
            
            foreach ($products as $product) {
                foreach ($this->expand_product_payloads($product) as $payload) {
                    $pending[] = $payload;
                    if (count($pending) >= $this->api_batch_max) {
                        $result = $this->api->sync_batch($pending);
                        if (!is_wp_error($result)) {
                            $total_synced += $result['synced'] ?? 0;
                            $total_failed += $result['failed'] ?? 0;
                        } else {
                            $total_failed += count($pending);
                        }
                        $pending = [];
                    }
                }
            }
            
            $page++;
            
            if (function_exists('set_time_limit')) {
                set_time_limit(30);
            }
            
        } while (count($products) === $this->batch_size);
        
        if (!empty($pending)) {
            $result = $this->api->sync_batch($pending);
            if (!is_wp_error($result)) {
                $total_synced += $result['synced'] ?? 0;
                $total_failed += $result['failed'] ?? 0;
            } else {
                $total_failed += count($pending);
            }
        }
        
        $wpdb->update(
            $wpdb->prefix . 'smartsearch_sync_log',
            [
                'status' => $total_failed === 0 ? 'success' : 'partial',
                'products_synced' => $total_synced,
                'products_failed' => $total_failed,
                'completed_at' => current_time('mysql'),
            ],
            ['id' => $log_id]
        );
        
        update_option('smartsearch_last_sync', current_time('mysql'));
        update_option('smartsearch_product_count', $total_synced);
        
        return [
            'synced' => $total_synced,
            'failed' => $total_failed,
        ];
    }
    
    /**
     * Sync one WooCommerce product or variation (by post ID)
     */
    public function sync_product($product_id) {
        if (class_exists('SmartSearch_License') && !SmartSearch_License::is_active()) {
            return false;
        }

        $product = wc_get_product($product_id);
        
        if (!$product || $product->get_status() !== 'publish') {
            return false;
        }
        
        $payloads = $this->expand_product_payloads($product);
        $ok = true;
        
        foreach ($payloads as $payload) {
            $result = $this->api->sync_product($payload, false);
            if (is_wp_error($result)) {
                $ok = false;
            }
        }
        
        return $ok;
    }
    
    /**
     * Remove product or variation vector from index
     */
    public function delete_product($product_id) {
        return $this->api->delete_product($product_id);
    }
    
    /**
     * API payloads to index for this catalog item (variable → one row per variation)
     *
     * @param WC_Product $product
     * @return array<int, array<string, mixed>>
     */
    public function expand_product_payloads($product) {
        if ($product->is_type('variable')) {
            $out = [];
            foreach ($product->get_children() as $vid) {
                $v = wc_get_product($vid);
                if ($v && $v->exists() && $v->get_status() === 'publish') {
                    $row = $this->prepare_variation_payload($v);
                    if ($row) {
                        $out[] = $row;
                    }
                }
            }
            return $out;
        }
        
        if ($product->is_type('variation')) {
            $row = $this->prepare_variation_payload($product);
            return $row ? [$row] : [];
        }
        
        return [$this->prepare_simple_product_payload($product)];
    }
    
    /**
     * @param WC_Product $product
     */
    public function prepare_product_data($product) {
        $all = $this->expand_product_payloads($product);
        return $all[0] ?? [];
    }
    
    /**
     * @param WC_Product $product
     */
    private function prepare_simple_product_payload($product) {
        $categories = $this->get_category_names($product->get_id());
        $tags = $this->get_tag_names($product->get_id());
        $attributes = $this->collect_attributes($product);
        
        $image_id = $product->get_image_id();
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : '';
        
        return [
            'id' => $product->get_id(),
            'name' => $product->get_name(),
            'description' => $product->get_description(),
            'short_description' => $product->get_short_description(),
            'price' => (float) $product->get_price(),
            'sale_price' => $product->is_on_sale() ? (float) $product->get_sale_price() : null,
            'categories' => $categories,
            'tags' => $tags,
            'attributes' => $attributes,
            'image_url' => $image_url,
            'product_url' => get_permalink($product->get_id()),
            'in_stock' => $product->is_in_stock(),
            'stock_quantity' => $product->get_stock_quantity() ?? 0,
        ];
    }
    
    /**
     * @param WC_Product_Variation $variation
     */
    private function prepare_variation_payload($variation) {
        if (!$variation || !$variation->is_type('variation')) {
            return null;
        }
        
        $parent_id = $variation->get_parent_id();
        $parent = wc_get_product($parent_id);
        if (!$parent) {
            return null;
        }
        
        $categories = $this->get_category_names($parent_id);
        $tags = $this->get_tag_names($parent_id);
        $attributes = $this->collect_variation_attributes($variation, $parent);
        
        $image_id = $variation->get_image_id();
        if (!$image_id) {
            $image_id = $parent->get_image_id();
        }
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : '';
        
        $name = $variation->get_name();
        if ($name === '') {
            $name = $parent->get_name();
        }
        
        return [
            'id' => $variation->get_id(),
            'name' => $name,
            'description' => $parent->get_description(),
            'short_description' => $parent->get_short_description(),
            'price' => (float) $variation->get_price(),
            'sale_price' => $variation->is_on_sale() ? (float) $variation->get_sale_price() : null,
            'categories' => $categories,
            'tags' => $tags,
            'attributes' => $attributes,
            'image_url' => $image_url,
            'product_url' => $variation->get_permalink(),
            'in_stock' => $variation->is_in_stock(),
            'stock_quantity' => $variation->get_stock_quantity() ?? 0,
        ];
    }
    
    private function get_category_names($product_id) {
        $categories = [];
        $terms = get_the_terms($product_id, 'product_cat');
        if ($terms && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                $categories[] = $term->name;
            }
        }
        return $categories;
    }
    
    private function get_tag_names($product_id) {
        $tags = [];
        $tag_terms = get_the_terms($product_id, 'product_tag');
        if ($tag_terms && !is_wp_error($tag_terms)) {
            foreach ($tag_terms as $term) {
                $tags[] = $term->name;
            }
        }
        return $tags;
    }
    
    /**
     * @param WC_Product $product
     */
    private function collect_attributes($product) {
        $attributes = [];
        foreach ($product->get_attributes() as $attr_name => $attr) {
            if (!is_object($attr)) {
                continue;
            }
            $options = $attr->get_options();
            if ($attr->is_taxonomy()) {
                $options = [];
                foreach ($attr->get_terms() as $term) {
                    $options[] = $term->name;
                }
            }
            $attributes[ $attr_name ] = $options;
        }
        return $attributes;
    }
    
    /**
     * @param WC_Product_Variation $variation
     * @param WC_Product $parent
     */
    private function collect_variation_attributes($variation, $parent) {
        $attributes = [];
        foreach ($variation->get_attributes() as $meta_key => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            $taxonomy = str_replace('attribute_', '', $meta_key);
            $taxonomy = sanitize_title($taxonomy);
            if (taxonomy_exists($taxonomy)) {
                $term = get_term_by('slug', $value, $taxonomy);
                $label = wc_attribute_label($taxonomy, $parent);
                $attributes[ $label ] = $term ? [ $term->name ] : [ $value ];
            } else {
                $attributes[ wc_attribute_label($taxonomy, $parent) ] = [ $value ];
            }
        }
        return $attributes;
    }
}
