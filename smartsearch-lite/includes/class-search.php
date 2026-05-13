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
        $all_keywords = $this->expand_plural_variants($all_keywords);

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
     * Add simple singular/plural variants so "button" matches indexed "buttons".
     *
     * @param array<int, string> $keywords
     * @return array<int, string>
     */
    private function expand_plural_variants(array $keywords) {
        $extra = [];
        foreach ($keywords as $kw) {
            $kw = (string) $kw;
            $len = mb_strlen($kw);
            if ($len > 4 && mb_substr($kw, -2) === 'es') {
                $extra[] = mb_substr($kw, 0, -2);
            } elseif ($len > 3 && mb_substr($kw, -1) === 's') {
                $extra[] = mb_substr($kw, 0, -1);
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
            $fb_keywords = array_merge(
                (array) ($parsed['keywords'] ?? []),
                (array) ($parsed['colors'] ?? []),
                (array) ($parsed['occasions'] ?? [])
            );
            $fb_keywords = array_values(array_unique(array_filter(array_map('strval', $fb_keywords))));
            $from_sql = $this->get_keyword_sql_fallback_ids($fb_keywords, $parsed);
            if (!empty($from_sql)) {
                $product_scores = array_fill_keys($from_sql, 1.0);
            } else {
                return $this->get_fallback_products(min($max_return, 24), $parsed);
            }
        }

        $product_ids = array_keys($product_scores);

        // Build WC query args (price range is applied in PHP — wc_get_products "price" is not a reliable min/max range).
        $args = [
            'status' => 'publish',
            'include' => $product_ids,
            'limit' => min(500, max(count($product_ids), $max_return * 2)),
        ];

        $products = wc_get_products($args);
        
        // Format and sort by score
        $formatted = [];
        foreach ($products as $product) {
            if (!$this->product_passes_catalog_rules($product)) {
                continue;
            }
            if (!$this->product_matches_price_range($product, $parsed)) {
                continue;
            }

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
     * When the keyword index has no hits, find product IDs from titles/content (same DB WooCommerce uses).
     *
     * @param array<int, string> $keywords
     * @return array<int, int>
     */
    private function get_keyword_sql_fallback_ids(array $keywords, array $parsed) {
        global $wpdb;

        $keywords = array_values(array_unique(array_filter(array_map(function ($w) {
            $w = mb_strtolower(preg_replace('/[^\p{L}\p{N}\-]/u', '', (string) $w));
            return mb_strlen($w) >= 2 ? $w : '';
        }, $keywords))));

        if (empty($keywords)) {
            return [];
        }

        $where = ["p.post_type = 'product'", "p.post_status = 'publish'"];
        $params = [];

        foreach ($keywords as $kw) {
            $like = '%' . $wpdb->esc_like($kw) . '%';
            $where[] = '(LOWER(p.post_title) LIKE %s OR LOWER(p.post_excerpt) LIKE %s OR LOWER(p.post_content) LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = 'SELECT DISTINCT p.ID FROM ' . $wpdb->posts . ' p WHERE ' . implode(' AND ', $where)
            . ' ORDER BY p.post_modified DESC LIMIT 200';
        $prepared = $wpdb->prepare($sql, $params);
        $ids = $wpdb->get_col($prepared);

        return array_map('intval', $ids ?: []);
    }

    /**
     * Effective catalog price for filtering (variable products use minimum variation price).
     */
    private function get_product_effective_price(\WC_Product $product) {
        if ($product->is_type('variable')) {
            $min = $product->get_variation_price('min', true);
            return $min !== '' ? floatval(wc_format_decimal($min)) : 0.0;
        }

        return floatval(wc_format_decimal($product->get_price()));
    }

    private function product_matches_price_range(\WC_Product $product, array $parsed) {
        $price = $this->get_product_effective_price($product);
        if (!empty($parsed['price_min']) && $price < (float) $parsed['price_min']) {
            return false;
        }
        if (!empty($parsed['price_max']) && $price > 0 && $price > (float) $parsed['price_max']) {
            return false;
        }

        return true;
    }

    private function product_passes_catalog_rules(\WC_Product $product) {
        if (!$product->is_visible()) {
            return false;
        }
        if (get_option('woocommerce_hide_out_of_stock_items') === 'yes' && !$product->is_in_stock()) {
            return false;
        }

        return true;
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
    private function get_fallback_products($limit, array $parsed = []) {
        $products = wc_get_products([
            'status' => 'publish',
            'limit' => min(100, $limit * 4),
            'orderby' => 'date',
            'order' => 'DESC',
        ]);

        $formatted = [];
        foreach ($products as $product) {
            if (!$this->product_passes_catalog_rules($product)) {
                continue;
            }
            if (!empty($parsed) && !$this->product_matches_price_range($product, $parsed)) {
                continue;
            }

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

        return array_slice($formatted, 0, (int) $limit);
    }
}
