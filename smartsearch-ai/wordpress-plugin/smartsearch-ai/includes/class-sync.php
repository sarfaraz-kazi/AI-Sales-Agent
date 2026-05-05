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
    
    public function __construct() {
        $this->api = new SmartSearch_API();
        
        // Hook into initial sync
        add_action('smartsearch_initial_sync', [$this, 'sync_all_products']);
        
        // Daily sync (optional)
        add_action('smartsearch_daily_sync', [$this, 'sync_all_products']);
    }
    
    /**
     * Sync all products
     */
    public function sync_all_products() {
        global $wpdb;
        
        $api_key = get_option('smartsearch_api_key', '');
        if (empty($api_key)) {
            return new WP_Error('no_api_key', 'API key not configured');
        }
        
        // Log sync start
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
        
        do {
            // Get products
            $products = wc_get_products([
                'status' => 'publish',
                'limit' => $this->batch_size,
                'page' => $page,
                'type' => ['simple', 'variable'],
            ]);
            
            if (empty($products)) {
                break;
            }
            
            // Prepare batch
            $batch = [];
            foreach ($products as $product) {
                $batch[] = $this->prepare_product_data($product);
            }
            
            // Send batch to API
            $result = $this->api->sync_batch($batch);
            
            if (!is_wp_error($result)) {
                $total_synced += $result['synced'] ?? 0;
                $total_failed += $result['failed'] ?? 0;
            } else {
                $total_failed += count($batch);
            }
            
            $page++;
            
            // Prevent timeout
            if (function_exists('set_time_limit')) {
                set_time_limit(30);
            }
            
        } while (count($products) === $this->batch_size);
        
        // Update sync log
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
        
        // Update options
        update_option('smartsearch_last_sync', current_time('mysql'));
        update_option('smartsearch_product_count', $total_synced);
        
        return [
            'synced' => $total_synced,
            'failed' => $total_failed,
        ];
    }
    
    /**
     * Sync single product
     */
    public function sync_product($product_id) {
        $product = wc_get_product($product_id);
        
        if (!$product || $product->get_status() !== 'publish') {
            return false;
        }
        
        $data = $this->prepare_product_data($product);
        $result = $this->api->sync_product($data, false); // Non-blocking
        
        return !is_wp_error($result);
    }
    
    /**
     * Delete product from index
     */
    public function delete_product($product_id) {
        return $this->api->delete_product($product_id);
    }
    
    /**
     * Prepare product data for API
     */
    public function prepare_product_data($product) {
        // Get categories
        $categories = [];
        $terms = get_the_terms($product->get_id(), 'product_cat');
        if ($terms && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                $categories[] = $term->name;
            }
        }
        
        // Get tags
        $tags = [];
        $tag_terms = get_the_terms($product->get_id(), 'product_tag');
        if ($tag_terms && !is_wp_error($tag_terms)) {
            foreach ($tag_terms as $term) {
                $tags[] = $term->name;
            }
        }
        
        // Get attributes
        $attributes = [];
        $product_attributes = $product->get_attributes();
        foreach ($product_attributes as $attr_name => $attr) {
            if (is_object($attr)) {
                $options = $attr->get_options();
                if ($attr->is_taxonomy()) {
                    $options = [];
                    foreach ($attr->get_terms() as $term) {
                        $options[] = $term->name;
                    }
                }
                $attributes[$attr_name] = $options;
            }
        }
        
        // Get image URL
        $image_id = $product->get_image_id();
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : '';
        
        // Stock status
        $in_stock = $product->is_in_stock();
        $stock_quantity = $product->get_stock_quantity();
        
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
            'in_stock' => $in_stock,
            'stock_quantity' => $stock_quantity ?? 0,
        ];
    }
}
