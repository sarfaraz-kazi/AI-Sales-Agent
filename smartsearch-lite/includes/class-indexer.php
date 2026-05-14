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
        add_action('woocommerce_save_product_variation', [$this, 'on_variation_save'], 10, 2);
        add_action('before_delete_post', [$this, 'delete_product_index']);
        
        add_action('smartsearch_build_index', [$this, 'build_full_index']);
        add_action('smartsearch_daily_index', [$this, 'build_full_index']);
    }
    
    /**
     * Build full search index
     */
    public function build_full_index() {
        global $wpdb;
        
        // Clear existing index
        $table = $wpdb->prefix . 'smartsearch_index';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix, not user input.
        $wpdb->query( 'TRUNCATE TABLE `' . esc_sql( $table ) . '`' );
        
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

        if ($product->is_type('variation')) {
            $this->index_variation_entries($product);
            return;
        }

        if ($product->is_type('variable')) {
            $table = $wpdb->prefix . 'smartsearch_index';
            $wpdb->delete($table, ['product_id' => $product_id]);
            foreach ($product->get_children() as $vid) {
                $v = wc_get_product($vid);
                if ($v && $v->get_status() === 'publish') {
                    $this->index_variation_entries($v);
                }
            }
            return;
        }

        $this->index_simple_product_entries($product);
    }

    public function on_variation_save($variation_id, $i = null) {
        $this->index_product((int) $variation_id);
    }

    /**
     * @param WC_Product $product Simple / external / grouped parent, etc.
     */
    private function index_simple_product_entries($product) {
        global $wpdb;

        $product_id = $product->get_id();
        $table = $wpdb->prefix . 'smartsearch_index';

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
        
        foreach ($entries as $entry) {
            $wpdb->replace($table, $entry);
        }
    }

    /**
     * @param WC_Product_Variation $variation
     */
    private function index_variation_entries($variation) {
        global $wpdb;

        if (!$variation->is_type('variation')) {
            return;
        }

        $parent = wc_get_product($variation->get_parent_id());
        if (!$parent) {
            return;
        }

        $product_id = $variation->get_id();
        $table = $wpdb->prefix . 'smartsearch_index';

        $wpdb->delete($table, ['product_id' => $product_id]);

        $entries = [];

        $name_words = $this->tokenize($variation->get_name());
        foreach ($name_words as $word) {
            $entries[] = [
                'product_id' => $product_id,
                'term' => $word,
                'term_type' => 'name',
                'weight' => 3.0,
            ];
        }

        $sku = $variation->get_sku();
        if ($sku) {
            $entries[] = [
                'product_id' => $product_id,
                'term' => mb_strtolower($sku),
                'term_type' => 'sku',
                'weight' => 2.5,
            ];
        }

        $categories = wp_get_post_terms($parent->get_id(), 'product_cat', ['fields' => 'names']);
        foreach ($categories as $cat) {
            foreach ($this->tokenize($cat) as $word) {
                $entries[] = [
                    'product_id' => $product_id,
                    'term' => $word,
                    'term_type' => 'category',
                    'weight' => 2.0,
                ];
            }
        }

        $tags = wp_get_post_terms($parent->get_id(), 'product_tag', ['fields' => 'names']);
        foreach ($tags as $tag) {
            foreach ($this->tokenize($tag) as $word) {
                $entries[] = [
                    'product_id' => $product_id,
                    'term' => $word,
                    'term_type' => 'tag',
                    'weight' => 1.5,
                ];
            }
        }

        foreach ($variation->get_attributes() as $meta_key => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            $taxonomy = str_replace('attribute_', '', $meta_key);
            $taxonomy = sanitize_title($taxonomy);
            if (taxonomy_exists($taxonomy)) {
                $term = get_term_by('slug', $value, $taxonomy);
                $label = $term ? $term->name : $value;
                foreach ($this->tokenize($label) as $word) {
                    $entries[] = [
                        'product_id' => $product_id,
                        'term' => $word,
                        'term_type' => 'attribute',
                        'weight' => 1.8,
                    ];
                }
            } else {
                foreach ($this->tokenize((string) $value) as $word) {
                    $entries[] = [
                        'product_id' => $product_id,
                        'term' => $word,
                        'term_type' => 'attribute',
                        'weight' => 1.8,
                    ];
                }
            }
        }

        $short_desc = $parent->get_short_description();
        if ($short_desc) {
            foreach (array_slice($this->tokenize(wp_strip_all_tags($short_desc)), 0, 30) as $word) {
                $entries[] = [
                    'product_id' => $product_id,
                    'term' => $word,
                    'term_type' => 'description',
                    'weight' => 0.8,
                ];
            }
        }

        foreach ($entries as $entry) {
            $wpdb->replace($table, $entry);
        }
    }
    
    /**
     * Delete product from index
     */
    public function delete_product_index($post_id) {
        $pt = get_post_type($post_id);
        if ($pt !== 'product' && $pt !== 'product_variation') {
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
        
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix, not user input.
        $total_terms = $wpdb->get_var( 'SELECT COUNT(*) FROM `' . esc_sql( $table ) . '`' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- same as above.
        $unique_products = $wpdb->get_var( 'SELECT COUNT(DISTINCT product_id) FROM `' . esc_sql( $table ) . '`' );
        $last_index = get_option('smartsearch_last_index', 'Never');
        
        return [
            'total_terms' => intval($total_terms),
            'products_indexed' => intval($unique_products),
            'last_index' => $last_index,
        ];
    }
}
