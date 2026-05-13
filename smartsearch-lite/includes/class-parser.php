<?php
/**
 * Natural language intent parser (rule-based, no ML)
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_Parser {
    
    private $price_patterns = [
        '/under\s+(?:rs\.?\s*|₹\s*)?(\d+)/i' => 'max',
        '/below\s+(?:rs\.?\s*|₹\s*)?(\d+)/i' => 'max',
        '/less\s+than\s+(?:rs\.?\s*|₹\s*)?(\d+)/i' => 'max',
        '/(?:rs\.?\s*|₹\s*)?(\d+)\s+se\s+kam/i' => 'max',  // Hindi
        '/(?:budget|price)\s+(?:rs\.?\s*|₹\s*)?(\d+)/i' => 'max',
        '/above\s+(?:rs\.?\s*|₹\s*)?(\d+)/i' => 'min',
        '/over\s+(?:rs\.?\s*|₹\s*)?(\d+)/i' => 'min',
        '/more\s+than\s+(?:rs\.?\s*|₹\s*)?(\d+)/i' => 'min',
        '/(?:rs\.?\s*|₹\s*)?(\d+)\s+se\s+upar/i' => 'min',  // Hindi
        '/(?:rs\.?\s*|₹\s*)?(\d+)\s*(?:to|-)\s*(?:rs\.?\s*|₹\s*)?(\d+)/i' => 'range',
    ];
    
    private $colors = [
        'english' => ['red', 'blue', 'green', 'black', 'white', 'yellow', 'pink', 
                     'purple', 'orange', 'grey', 'gray', 'navy', 'maroon', 'golden',
                     'silver', 'brown', 'beige', 'cream', 'teal', 'coral', 'magenta',
                     'turquoise', 'violet', 'indigo'],
        'hindi' => [
            'lal' => 'red', 'neela' => 'blue', 'hara' => 'green',
            'safed' => 'white', 'kala' => 'black', 'peela' => 'yellow',
            'gulabi' => 'pink', 'narangi' => 'orange',
        ],
    ];
    
    private $occasions = [
        'wedding' => ['wedding', 'shaadi', 'bridal', 'bride', 'marriage', 'vivah', 'dulhan', 'dulha'],
        'party' => ['party', 'celebration', 'birthday', 'anniversary', 'festive', 'festival'],
        'casual' => ['casual', 'daily', 'everyday', 'regular'],
        'formal' => ['formal', 'office', 'work', 'professional', 'meeting', 'interview'],
        'traditional' => ['traditional', 'ethnic', 'desi', 'indian', 'cultural'],
        'gift' => ['gift', 'present', 'gifting', 'tohfa'],
    ];
    
    private $genders = [
        'men' => ['men', 'mens', "men's", 'male', 'gents', 'boys', 'boy', 'him', 
                 'husband', 'dad', 'father', 'brother', 'boyfriend'],
        'women' => ['women', 'womens', "women's", 'female', 'ladies', 'girls', 'girl', 
                   'her', 'wife', 'mom', 'mother', 'sister', 'girlfriend'],
        'kids' => ['kids', 'children', 'child', 'baby', 'babies', 'infant', 'toddler'],
        'unisex' => ['unisex', 'anyone', 'all'],
    ];
    
    private $sort_keywords = [
        'popular' => ['popular', 'bestseller', 'best seller', 'trending', 'top'],
        'newest' => ['new', 'newest', 'latest', 'recent', 'just arrived'],
        'price_low' => ['cheap', 'cheapest', 'budget', 'affordable', 'low price', 'sasta'],
        'price_high' => ['expensive', 'premium', 'luxury', 'high end'],
    ];
    
    /**
     * Parse natural language query
     */
    public function parse($query) {
        $q = mb_strtolower(trim($query));
        
        $result = [
            'original_query' => $query,
            'price_min' => null,
            'price_max' => null,
            'colors' => [],
            'occasions' => [],
            'gender' => null,
            'sort' => null,
            'keywords' => [],
            'excluded_terms' => [],
        ];
        
        // Extract price constraints
        $this->extract_price($q, $result);
        
        // Extract colors
        $this->extract_colors($q, $result);
        
        // Extract occasions
        $this->extract_occasions($q, $result);
        
        // Extract gender
        $this->extract_gender($q, $result);
        
        // Extract sort preference
        $this->extract_sort($q, $result);
        
        // Extract remaining keywords
        $this->extract_keywords($q, $result);
        
        return $result;
    }
    
    private function extract_price($query, &$result) {
        foreach ($this->price_patterns as $pattern => $type) {
            if (preg_match($pattern, $query, $matches)) {
                if ($type === 'range' && isset($matches[2])) {
                    $result['price_min'] = floatval($matches[1]);
                    $result['price_max'] = floatval($matches[2]);
                } elseif ($type === 'max') {
                    $result['price_max'] = floatval($matches[1]);
                } elseif ($type === 'min') {
                    $result['price_min'] = floatval($matches[1]);
                }
                break;
            }
        }
    }
    
    private function extract_colors($query, &$result) {
        $words = preg_split('/\s+/', $query);
        
        foreach ($words as $word) {
            $word = preg_replace('/[^\w]/', '', $word);
            
            // Check English colors
            if (in_array($word, $this->colors['english'])) {
                $result['colors'][] = $word;
            }
            
            // Check Hindi colors
            if (isset($this->colors['hindi'][$word])) {
                $result['colors'][] = $this->colors['hindi'][$word];
            }
        }
        
        $result['colors'] = array_unique($result['colors']);
    }
    
    private function extract_occasions($query, &$result) {
        foreach ($this->occasions as $occasion => $keywords) {
            foreach ($keywords as $kw) {
                if (strpos($query, $kw) !== false) {
                    $result['occasions'][] = $occasion;
                    break;
                }
            }
        }
        $result['occasions'] = array_unique($result['occasions']);
    }
    
    private function extract_gender($query, &$result) {
        foreach ($this->genders as $gender => $keywords) {
            foreach ($keywords as $kw) {
                if (preg_match('/\b' . preg_quote($kw, '/') . '\b/', $query)) {
                    $result['gender'] = $gender;
                    return;
                }
            }
        }
    }
    
    private function extract_sort($query, &$result) {
        foreach ($this->sort_keywords as $sort => $keywords) {
            foreach ($keywords as $kw) {
                if (strpos($query, $kw) !== false) {
                    $result['sort'] = $sort;
                    return;
                }
            }
        }
    }
    
    private function extract_keywords($query, &$result) {
        // Remove stopwords and filler phrases
        $stopwords = [
            'show', 'me', 'find', 'search', 'looking', 'for', 'want', 'need',
            'i', 'a', 'an', 'the', 'to', 'of', 'and', 'or', 'in', 'on', 'with',
            'please', 'can', 'you', 'give', 'get', 'some', 'any',
            'mujhe', 'chahiye', 'dikhao', 'do', 'kuch', 'accha',
            'under', 'below', 'above', 'over', 'less', 'more', 'than',
            'rs', 'rupees', 'inr', 'price', 'budget', 'range',
        ];
        
        $cleaned = $query;
        
        // Remove price patterns
        foreach ($this->price_patterns as $pattern => $type) {
            $cleaned = preg_replace($pattern, '', $cleaned);
        }
        
        // Split and filter
        $words = preg_split('/\s+/', $cleaned);
        $keywords = [];
        
        foreach ($words as $word) {
            $word = preg_replace('/[^\w\-]/', '', $word);
            if (strlen($word) >= 2 && !in_array($word, $stopwords)) {
                $keywords[] = $word;
            }
        }
        
        $result['keywords'] = array_unique($keywords);
    }
    
    /**
     * Get synonyms for a term
     */
    public function get_synonyms($term) {
        global $wpdb;
        $table = $wpdb->prefix . 'smartsearch_synonyms';
        
        $synonyms = $wpdb->get_col($wpdb->prepare(
            "SELECT synonym FROM $table WHERE term = %s",
            mb_strtolower($term)
        ));
        
        return $synonyms ?: [];
    }
    
    /**
     * Expand keywords with synonyms
     */
    public function expand_with_synonyms($keywords) {
        $expanded = $keywords;
        
        foreach ($keywords as $kw) {
            $synonyms = $this->get_synonyms($kw);
            $expanded = array_merge($expanded, $synonyms);
        }
        
        return array_unique($expanded);
    }
}
