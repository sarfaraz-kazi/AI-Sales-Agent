import re
from typing import Optional
from dataclasses import dataclass, field


@dataclass
class ParsedIntent:
    raw_query: str
    price_min: Optional[float] = None
    price_max: Optional[float] = None
    colors: list = field(default_factory=list)
    occasions: list = field(default_factory=list)
    categories: list = field(default_factory=list)
    attributes: dict = field(default_factory=dict)
    gender: Optional[str] = None
    intent: str = "buy"
    cleaned_query: str = ""


class IntentParser:
    """Rule-based intent parser - no LLM required."""
    
    PRICE_PATTERNS = [
        (r'under\s+(?:rs\.?\s*)?(\d+)', 'max'),
        (r'below\s+(?:rs\.?\s*)?(\d+)', 'max'),
        (r'(?:rs\.?\s*)?(\d+)\s+se\s+kam', 'max'),  # Hindi
        (r'less\s+than\s+(?:rs\.?\s*)?(\d+)', 'max'),
        (r'(?:budget|price)\s+(?:of\s+)?(?:rs\.?\s*)?(\d+)', 'max'),
        (r'(?:rs\.?\s*)?(\d+)\s*(?:to|-)\s*(?:rs\.?\s*)?(\d+)', 'range'),
        (r'above\s+(?:rs\.?\s*)?(\d+)', 'min'),
        (r'over\s+(?:rs\.?\s*)?(\d+)', 'min'),
        (r'(?:rs\.?\s*)?(\d+)\s+se\s+upar', 'min'),  # Hindi
    ]
    
    COLORS = {
        'english': ['red', 'blue', 'green', 'black', 'white', 'yellow', 'pink',
                   'purple', 'orange', 'grey', 'gray', 'navy', 'maroon', 'golden',
                   'silver', 'brown', 'beige', 'cream', 'teal', 'coral', 'magenta'],
        'hindi': ['lal', 'neela', 'hara', 'safed', 'kala', 'peela', 'gulabi'],
        'hindi_to_english': {
            'lal': 'red', 'neela': 'blue', 'hara': 'green',
            'safed': 'white', 'kala': 'black', 'peela': 'yellow', 'gulabi': 'pink'
        },
        # Latin transliterations common in Gujarati search queries
        'gujarati': ['lal', 'nilu', 'nila', 'hara', 'safed', 'kalo', 'peelu', 'gulabi', 'jamli', 'bhura'],
        'gujarati_to_english': {
            'nilu': 'blue', 'nila': 'blue', 'kalo': 'black', 'peelu': 'yellow',
            'jamli': 'purple', 'bhura': 'brown',
        },
    }
    
    OCCASIONS = {
        'wedding': ['wedding', 'shaadi', 'bridal', 'bride', 'marriage', 'vivah', 'dulhan'],
        'casual': ['casual', 'daily', 'everyday', 'office', 'work', 'regular'],
        'party': ['party', 'celebration', 'birthday', 'anniversary', 'festival', 'festive'],
        'gift': ['gift', 'present', 'birthday gift', 'gifting', 'tohfa'],
        'formal': ['formal', 'meeting', 'interview', 'professional'],
        'traditional': ['traditional', 'ethnic', 'desi', 'indian'],
    }
    
    GENDER_KEYWORDS = {
        'men': ['men', 'mens', "men's", 'male', 'gents', 'boys', 'boy', 'him', 'husband', 'dad', 'father', 'brother'],
        'women': ['women', 'womens', "women's", 'female', 'ladies', 'girls', 'girl', 'her', 'wife', 'mom', 'mother', 'sister'],
        'kids': ['kids', 'children', 'child', 'baby', 'infant', 'toddler'],
    }
    
    INTENT_KEYWORDS = {
        'browse': ['show me', 'display', 'list', 'what do you have', 'what all', 'catalog', 'browse'],
        'buy': ['buy', 'purchase', 'order', 'want', 'need', 'looking for', 'dhundh raha', 'chahiye', 'find me', 'get me'],
    }
    
    CATEGORY_KEYWORDS = {
        'saree': ['saree', 'sarees', 'sari', 'saris'],
        'dress': ['dress', 'dresses', 'gown', 'gowns', 'frock'],
        'shirt': ['shirt', 'shirts', 'top', 'tops', 'blouse'],
        'pants': ['pants', 'trousers', 'jeans', 'bottom', 'bottoms'],
        'kurti': ['kurti', 'kurtis', 'kurta', 'kurtas'],
        'lehenga': ['lehenga', 'lehengas', 'lehnga'],
        'jewelry': ['jewelry', 'jewellery', 'necklace', 'earrings', 'bracelet', 'ring'],
        'shoes': ['shoes', 'footwear', 'sandals', 'heels', 'sneakers', 'boots'],
        'bags': ['bag', 'bags', 'purse', 'handbag', 'clutch', 'wallet'],
        'watch': ['watch', 'watches'],
        'electronics': ['phone', 'mobile', 'laptop', 'tablet', 'headphones', 'earbuds'],
    }
    
    def parse(self, query: str) -> ParsedIntent:
        """Parse natural language query into structured intent."""
        q = query.lower().strip()
        result = ParsedIntent(raw_query=query, cleaned_query=q)
        
        # Extract price
        result.price_min, result.price_max = self._extract_price(q)
        
        # Extract colors
        result.colors = self._extract_colors(q)
        
        # Extract occasions
        result.occasions = self._extract_occasions(q)
        
        # Extract gender
        result.gender = self._extract_gender(q)
        
        # Extract categories
        result.categories = self._extract_categories(q)
        
        # buy vs browse (browse wins if both match)
        result.intent = self._extract_intent(q)
        
        # Clean query for embedding (remove extracted entities)
        result.cleaned_query = self._clean_query(q, result)
        
        return result
    
    def _extract_price(self, query: str) -> tuple:
        """Extract price constraints from query."""
        price_min, price_max = None, None
        
        for pattern, ptype in self.PRICE_PATTERNS:
            match = re.search(pattern, query, re.IGNORECASE)
            if match:
                if ptype == 'range':
                    price_min = float(match.group(1))
                    price_max = float(match.group(2))
                elif ptype == 'max':
                    price_max = float(match.group(1))
                elif ptype == 'min':
                    price_min = float(match.group(1))
                break
        
        return price_min, price_max
    
    def _extract_colors(self, query: str) -> list:
        """Extract color mentions from query."""
        colors = []
        words = query.split()
        gu_map = self.COLORS.get('gujarati_to_english', {})
        
        for word in words:
            word_clean = re.sub(r'[^\w]', '', word)
            if word_clean in self.COLORS['english']:
                colors.append(word_clean)
            elif word_clean in self.COLORS['hindi']:
                colors.append(self.COLORS['hindi_to_english'].get(word_clean, word_clean))
            elif word_clean in self.COLORS.get('gujarati', []):
                colors.append(gu_map.get(word_clean, word_clean))
        
        return list(set(colors))
    
    def _extract_intent(self, query: str) -> str:
        """Classify query as browse vs buy (default buy)."""
        if any(kw in query for kw in self.INTENT_KEYWORDS['browse']):
            return 'browse'
        if any(kw in query for kw in self.INTENT_KEYWORDS['buy']):
            return 'buy'
        return 'buy'
    
    def _extract_occasions(self, query: str) -> list:
        """Extract occasion mentions from query."""
        occasions = []
        
        for occasion, keywords in self.OCCASIONS.items():
            if any(kw in query for kw in keywords):
                occasions.append(occasion)
        
        return occasions
    
    def _extract_gender(self, query: str) -> Optional[str]:
        """Extract gender/target audience from query."""
        for gender, keywords in self.GENDER_KEYWORDS.items():
            if any(kw in query for kw in keywords):
                return gender
        return None
    
    def _extract_categories(self, query: str) -> list:
        """Extract product category mentions from query."""
        categories = []
        
        for category, keywords in self.CATEGORY_KEYWORDS.items():
            if any(kw in query for kw in keywords):
                categories.append(category)
        
        return categories
    
    def _clean_query(self, query: str, intent: ParsedIntent) -> str:
        """Remove extracted entities to get cleaner text for embedding."""
        cleaned = query
        
        # Remove price patterns
        for pattern, _ in self.PRICE_PATTERNS:
            cleaned = re.sub(pattern, '', cleaned, flags=re.IGNORECASE)
        
        # Remove filler words
        fillers = ['show me', 'i want', 'looking for', 'find me', 'search for',
                   'give me', 'i need', 'please', 'can you', 'mujhe', 'chahiye']
        for filler in fillers:
            cleaned = cleaned.replace(filler, '')
        
        # Clean up whitespace
        cleaned = ' '.join(cleaned.split())
        
        return cleaned if cleaned else query


# Singleton instance
intent_parser = IntentParser()
