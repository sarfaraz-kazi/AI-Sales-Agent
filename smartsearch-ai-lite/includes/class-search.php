<?php
/**
 * Enhanced search engine
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Search {
    
    private $parser;
    
    public function __construct() {
        $this->parser = new SmartSearch_Parser();
    }
    
    /**
     * Main search function
     */
    public function search($query, $limit = 8) {
        global $wpdb;
        
        // Parse the query
        $parsed = $this->parser->parse($query);
        
        // Expand keywords with synonyms
        $all_keywords = $this->parser->expand_with_synonyms($parsed['keywords']);
        $all_keywords = array_merge($all_keywords, $parsed['colors'], $parsed['occasions']);
        
        if (empty($all_keywords)) {
            // Fallback: use original query words
            $all_keywords = preg_split('/\s+/', mb_strtolower($query));
        }

        $all_keywords = $this->typo_expand_via_synonyms($all_keywords);
        
        // Build the search query
        $product_scores = $this->calculate_scores($all_keywords, $parsed);
        
        // Apply filters and get products ($limit may be large for theme search pagination)
        $products = $this->get_filtered_products($product_scores, $parsed, $limit);
        
        return [
            'products' => $products,
            'total' => count($products),
            'parsed' => [
                'colors' => $parsed['colors'],
                'occasions' => $parsed['occasions'],
                'gender' => $parsed['gender'],
                'price_min' => $parsed['price_min'],
                'price_max' => $parsed['price_max'],
                'keywords' => $parsed['keywords'],
            ],
        ];
    }
    
    /**
     * Calculate relevance scores for products
     */
    private function calculate_scores($keywords, $parsed) {
        global $wpdb;
        
        $index_table = $wpdb->prefix . 'smartsearch_index';
        
        if (empty($keywords)) {
            return [];
        }
        
        // Build CASE statements for weighted matching
        $placeholders = [];
        $values = [];
        
        foreach ($keywords as $kw) {
            $placeholders[] = "WHEN term = %s THEN weight * 2";  // Exact match
            $values[] = $kw;
            $placeholders[] = "WHEN term LIKE %s THEN weight";   // Partial match
            $values[] = $kw . '%';
        }
        
        $case_sql = implode(' ', $placeholders);
        
        // Query to get scored products
        $sql = "SELECT product_id, SUM(
            CASE 
                $case_sql
                ELSE 0 
            END
        ) as score
        FROM $index_table
        WHERE ";
        
        // Build WHERE clause for term matching
        $where_parts = [];
        foreach ($keywords as $kw) {
            $where_parts[] = "term = %s";
            $values[] = $kw;
            $where_parts[] = "term LIKE %s";
            $values[] = $kw . '%';
        }
        
        $sql .= "(" . implode(' OR ', $where_parts) . ")";
        $sql .= ' GROUP BY product_id HAVING score > 0 ORDER BY score DESC LIMIT 500';
        
        $results = $wpdb->get_results($wpdb->prepare($sql, $values), ARRAY_A);
        
        $scores = [];
        foreach ($results as $row) {
            $scores[$row['product_id']] = floatval($row['score']);
        }
        
        return $scores;
    }
    
    /**
     * Fuzzy-match keywords against synonym table (Levenshtein distance 1, length ≥ 4).
     */
    private function typo_expand_via_synonyms(array $keywords) {
        global $wpdb;

        $table = $wpdb->prefix . 'smartsearch_synonyms';
        $extra = [];

        foreach ($keywords as $kw) {
            $kw = mb_strtolower((string) $kw);
            if (mb_strlen($kw) < 4 || !function_exists('levenshtein')) {
                continue;
            }
            $like = $wpdb->esc_like(mb_substr($kw, 0, 2)) . '%';
            $terms = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT term FROM `{$table}` WHERE term LIKE %s LIMIT 100", $like));
            foreach ($terms as $t) {
                $t = mb_strtolower((string) $t);
                if ($t === $kw) {
                    continue;
                }
                if (levenshtein($kw, $t) === 1) {
                    $extra[] = $t;
                }
            }
        }

        return array_values(array_unique(array_merge($keywords, $extra)));
    }

    /**
     * Get filtered products with details
     *
     * @param int $max_return Max products to return (widget uses ~8; shop may use 300).
     */
    private function get_filtered_products($product_scores, $parsed, $max_return) {
        if (empty($product_scores)) {
            return $this->get_fallback_products(min($max_return, 24));
        }
        
        $product_ids = array_keys($product_scores);
        
        // Build WC query args
        $args = [
            'status' => 'publish',
            'include' => $product_ids,
            'limit' => min(500, max(count($product_ids), $max_return * 2)),
            'stock_status' => 'instock',
        ];
        
        // Price filters
        if ($parsed['price_max']) {
            $args['price'] = [0, $parsed['price_max']];
        }
        if ($parsed['price_min']) {
            if (isset($args['price'])) {
                $args['price'][0] = $parsed['price_min'];
            } else {
                $args['price'] = [$parsed['price_min'], PHP_FLOAT_MAX];
            }
        }
        
        $products = wc_get_products($args);
        
        // Format and sort by score
        $formatted = [];
        foreach ($products as $product) {
            $pid = $product->get_id();
            $score = $product_scores[$pid] ?? 0;
            
            // Boost score based on additional matches
            $score = $this->apply_boosts($product, $parsed, $score);
            
            $formatted[] = [
                'id' => $pid,
                'name' => $product->get_name(),
                'price' => floatval($product->get_price()),
                'sale_price' => $product->is_on_sale() ? floatval($product->get_sale_price()) : null,
                'image_url' => wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail'),
                'product_url' => get_permalink($pid),
                'in_stock' => $product->is_in_stock(),
                'score' => $score,
            ];
        }
        
        // Sort by score descending
        usort($formatted, function($a, $b) {
            return $b['score'] <=> $a['score'];
        });
        
        return array_slice($formatted, 0, min(500, (int) $max_return));
    }
    
    /**
     * Apply score boosts based on parsed intent
     */
    private function apply_boosts($product, $parsed, $score) {
        // Color match boost
        if (!empty($parsed['colors'])) {
            $product_colors = $this->get_product_attribute($product, 'color');
            foreach ($parsed['colors'] as $color) {
                if (stripos($product_colors, $color) !== false) {
                    $score *= 1.5;
                    break;
                }
            }
        }
        
        // Category match boost for occasions
        if (!empty($parsed['occasions'])) {
            $categories = wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'names']);
            $cat_string = mb_strtolower(implode(' ', $categories));
            
            foreach ($parsed['occasions'] as $occasion) {
                if (stripos($cat_string, $occasion) !== false) {
                    $score *= 1.3;
                    break;
                }
            }
        }
        
        // Sale boost (people like deals)
        if ($product->is_on_sale()) {
            $score *= 1.1;
        }
        
        // Featured boost
        if ($product->is_featured()) {
            $score *= 1.2;
        }
        
        return $score;
    }
    
    /**
     * Get product attribute value
     */
    private function get_product_attribute($product, $attribute_name) {
        $attributes = $product->get_attributes();
        
        foreach ($attributes as $attr_key => $attr) {
            if (stripos($attr_key, $attribute_name) !== false) {
                if (is_object($attr) && method_exists($attr, 'get_options')) {
                    return implode(' ', $attr->get_options());
                }
            }
        }
        
        return '';
    }
    
    /**
     * Fallback when no matches found
     */
    private function get_fallback_products($limit) {
        $products = wc_get_products([
            'status' => 'publish',
            'limit' => $limit,
            'stock_status' => 'instock',
            'orderby' => 'date',
            'order' => 'DESC',
        ]);
        
        $formatted = [];
        foreach ($products as $product) {
            $formatted[] = [
                'id' => $product->get_id(),
                'name' => $product->get_name(),
                'price' => floatval($product->get_price()),
                'sale_price' => $product->is_on_sale() ? floatval($product->get_sale_price()) : null,
                'image_url' => wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail'),
                'product_url' => get_permalink($product->get_id()),
                'in_stock' => $product->is_in_stock(),
                'score' => 0,
            ];
        }
        
        return $formatted;
    }
}
