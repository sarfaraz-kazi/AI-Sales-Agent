<?php
/**
 * WooCommerce webhooks handler
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Webhooks {
    
    private $sync;
    
    public function __construct() {
        $this->sync = new SmartSearch_Sync();
        
        // Product hooks
        add_action('woocommerce_new_product', [$this, 'on_product_save']);
        add_action('woocommerce_update_product', [$this, 'on_product_save']);
        add_action('before_delete_post', [$this, 'on_product_delete']);
        add_action('woocommerce_product_set_stock', [$this, 'on_stock_change']);
        add_action('woocommerce_variation_set_stock', [$this, 'on_variation_stock_change']);
        add_action('woocommerce_save_product_variation', [$this, 'on_variation_save'], 10, 2);
        
        // Trash/restore
        add_action('wp_trash_post', [$this, 'on_product_trash']);
        add_action('untrash_post', [$this, 'on_product_restore']);
    }
    
    /**
     * Handle product save
     */
    public function on_product_save($product_id) {
        // Don't sync during autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        // Don't sync revisions
        if (wp_is_post_revision($product_id)) {
            return;
        }
        
        $product = wc_get_product($product_id);
        if (!$product) {
            return;
        }
        
        // Only sync published products
        if ($product->get_status() !== 'publish') {
            return;
        }
        
        // Schedule async sync (don't block admin)
        wp_schedule_single_event(time(), 'smartsearch_sync_single_product', [$product_id]);
    }
    
    /**
     * Handle product delete
     */
    public function on_product_delete($post_id) {
        $pt = get_post_type($post_id);
        if ($pt !== 'product' && $pt !== 'product_variation') {
            return;
        }
        
        $this->sync->delete_product($post_id);
    }
    
    /**
     * Handle product trash
     */
    public function on_product_trash($post_id) {
        $pt = get_post_type($post_id);
        if ($pt !== 'product' && $pt !== 'product_variation') {
            return;
        }
        
        $this->sync->delete_product($post_id);
    }
    
    /**
     * Handle product restore
     */
    public function on_product_restore($post_id) {
        $pt = get_post_type($post_id);
        if ($pt !== 'product' && $pt !== 'product_variation') {
            return;
        }
        
        $this->sync->sync_product($post_id);
    }
    
    /**
     * Variation saved from product editor
     */
    public function on_variation_save($variation_id, $i = null) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        wp_schedule_single_event(time(), 'smartsearch_sync_single_product', [$variation_id]);
    }
    
    /**
     * Handle stock changes
     */
    public function on_stock_change($product) {
        if (!$product) {
            return;
        }
        
        $this->sync->sync_product($product->get_id());
    }
    
    /**
     * Handle variation stock changes
     */
    public function on_variation_stock_change($variation) {
        if (!$variation) {
            return;
        }
        
        // Sync parent product
        $parent_id = $variation->get_parent_id();
        if ($parent_id) {
            $this->sync->sync_product($parent_id);
        }
    }
}

// Register async sync action
add_action('smartsearch_sync_single_product', function($product_id) {
    $sync = new SmartSearch_Sync();
    $sync->sync_product($product_id);
});
