<?php
/**
 * Search index builder
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Indexer {
    
    public function __construct() {
        // Hooks for automatic reindexing
        add_action('woocommerce_new_product', [$this, 'index_product']);
        add_action('woocommerce_update_product', [$this, 'index_product']);
        add_action('before_delete_post', [$this, 'delete_product_index']);
        
        // Scheduled full rebuild
        add_action('smartsearch_build_index', [$this, 'build_full_index']);
        add_action('smartsearch_daily_index', [$this, 'build_full_index']);
        
        // Schedule daily rebuild
        if (!wp_next_scheduled('smartsearch_daily_index')) {
            wp_schedule_event(strtotime('tomorrow 3:00am'), 'daily', 'smartsearch_daily_index');
        }
    }
    
    /**
     * Build full search index
     */
    public function build_full_index() {
        global $wpdb;
        
        // Clear existing index
        $table = $wpdb->prefix . 'smartsearch_index';
        $wpdb->query("TRUNCATE TABLE $table");
        
        // Get all published products
        $page = 1;
        $per_page = 50;
        
        do {
            $products = wc_get_products([
                'status' => 'publish',
                'limit' => $per_page,
                'page' => $page,
            ]);
            
            foreach ($products as $product) {
                $this->index_product($product->get_id());
            }
            
            $page++;
            
            // Prevent timeout
            if (function_exists('set_time_limit')) {
                set_time_limit(30);
            }
            
        } while (count($products) === $per_page);
        
        // Update last index time
        update_option('smartsearch_last_index', current_time('mysql'));
        
        return true;
    }
    
    /**
     * Index a single product
     */
    public function index_product($product_id) {
        global $wpdb;
        
        $product = wc_get_product($product_id);
        if (!$product || $product->get_status() !== 'publish') {
            return;
        }
        
        $table = $wpdb->prefix . 'smartsearch_index';
        
        // Remove existing entries for this product
        $wpdb->delete($table, ['product_id' => $product_id]);
        
        $entries = [];
        
        // Product name (highest weight)
        $name_words = $this->tokenize($product->get_name());
        foreach ($name_words as $word) {
            $entries[] = [
                'product_id' => $product_id,
                'term' => $word,
                'term_type' => 'name',
                'weight' => 3.0,
            ];
        }
        
        // SKU
        $sku = $product->get_sku();
        if ($sku) {
            $entries[] = [
                'product_id' => $product_id,
                'term' => mb_strtolower($sku),
                'term_type' => 'sku',
                'weight' => 2.5,
            ];
        }
        
        // Categories
        $categories = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']);
        foreach ($categories as $cat) {
            $cat_words = $this->tokenize($cat);
            foreach ($cat_words as $word) {
                $entries[] = [
                    'product_id' => $product_id,
                    'term' => $word,
                    'term_type' => 'category',
                    'weight' => 2.0,
                ];
            }
        }
        
        // Tags
        $tags = wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names']);
        foreach ($tags as $tag) {
            $tag_words = $this->tokenize($tag);
            foreach ($tag_words as $word) {
                $entries[] = [
                    'product_id' => $product_id,
                    'term' => $word,
                    'term_type' => 'tag',
                    'weight' => 1.5,
                ];
            }
        }
        
        // Attributes (color, size, material, etc.)
        $attributes = $product->get_attributes();
        foreach ($attributes as $attr_name => $attr) {
            $values = [];
            if (is_object($attr) && method_exists($attr, 'get_options')) {
                if ($attr->is_taxonomy()) {
                    $terms = $attr->get_terms();
                    if ($terms) {
                        foreach ($terms as $term) {
                            $values[] = $term->name;
                        }
                    }
                } else {
                    $values = $attr->get_options();
                }
            }
            
            foreach ($values as $value) {
                $attr_words = $this->tokenize($value);
                foreach ($attr_words as $word) {
                    $entries[] = [
                        'product_id' => $product_id,
                        'term' => $word,
                        'term_type' => 'attribute',
                        'weight' => 1.8,
                    ];
                }
            }
        }
        
        // Short description
        $short_desc = $product->get_short_description();
        if ($short_desc) {
            $desc_words = $this->tokenize(wp_strip_all_tags($short_desc));
            foreach (array_slice($desc_words, 0, 30) as $word) { // Limit words
                $entries[] = [
                    'product_id' => $product_id,
                    'term' => $word,
                    'term_type' => 'description',
                    'weight' => 0.8,
                ];
            }
        }
        
        // Full description (lower weight)
        $full_desc = $product->get_description();
        if ($full_desc) {
            $desc_words = $this->tokenize(wp_strip_all_tags($full_desc));
            foreach (array_slice($desc_words, 0, 50) as $word) {
                $entries[] = [
                    'product_id' => $product_id,
                    'term' => $word,
                    'term_type' => 'content',
                    'weight' => 0.5,
                ];
            }
        }
        
        // Batch insert
        foreach ($entries as $entry) {
            $wpdb->replace($table, $entry);
        }
    }
    
    /**
     * Delete product from index
     */
    public function delete_product_index($post_id) {
        if (get_post_type($post_id) !== 'product') {
            return;
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'smartsearch_index';
        $wpdb->delete($table, ['product_id' => $post_id]);
    }
    
    /**
     * Tokenize text into searchable words
     */
    private function tokenize($text) {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}\s\-]/u', ' ', $text);
        
        $words = preg_split('/\s+/', $text);
        
        $stopwords = ['the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 
                      'to', 'for', 'of', 'with', 'by', 'is', 'are', 'was', 'were'];
        
        $filtered = [];
        foreach ($words as $word) {
            $word = trim($word, '-');
            if (mb_strlen($word) >= 2 && !in_array($word, $stopwords)) {
                $filtered[] = $word;
            }
        }
        
        return array_unique($filtered);
    }
    
    /**
     * Get index statistics
     */
    public function get_stats() {
        global $wpdb;
        $table = $wpdb->prefix . 'smartsearch_index';
        
        $total_terms = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        $unique_products = $wpdb->get_var("SELECT COUNT(DISTINCT product_id) FROM $table");
        $last_index = get_option('smartsearch_last_index', 'Never');
        
        return [
            'total_terms' => intval($total_terms),
            'products_indexed' => intval($unique_products),
            'last_index' => $last_index,
        ];
    }
}
