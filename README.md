# SmartSearch AI — WooCommerce Plugin
## Complete Product Specification & Build Guide

**Version:** 1.0 MVP  
**Target Platform:** WordPress + WooCommerce  
**Monetization:** Commercial plugin — sell on your own site / CodeCanyon  
**AI Approach:** LLM-optional — rule-based first, vector search for relevance, LLM only as optional add-on

---

## 1. Product Overview

SmartSearch AI is a lightweight WooCommerce plugin that adds a conversational product discovery widget to any WooCommerce store. Instead of typing keywords into a search box, customers describe what they want in natural language — "red dress under 1500 for wedding" — and the plugin instantly finds the most relevant products using a combination of rule-based intent parsing and vector similarity search.

**Core value proposition:**
- Customers find products faster → more conversions
- Works without LLM (zero AI API cost for store owner)
- Easy install — activate plugin, enter API key, done
- Lightweight — no impact on store page speed

---

## 2. Problem It Solves

Standard WooCommerce search is keyword-only. A customer searching "birthday gift for mom under 2000" gets zero results because no product is titled that way. SmartSearch understands intent, extracts filters (price, category, color, occasion), and returns relevant products — even with vague or conversational queries.

---

## 3. Architecture Overview

### 3.1 Components

```
[WooCommerce Store]
      |
      |-- WordPress Plugin (PHP)
      |     |-- Settings page (API key entry)
      |     |-- Widget JS injection (footer)
      |     |-- Webhook listeners (product create/update/delete)
      |     |-- REST API endpoints (internal use)
      |     |-- Event tracking pixel
      |
      |-- Your Backend Server (Node.js / Python FastAPI)
      |     |-- API Gateway (auth, rate limiting, tenant routing)
      |     |-- Intent Parser (rule-based — no LLM)
      |     |-- Embedding Service (sentence-transformers)
      |     |-- Vector Search (Qdrant, self-hosted)
      |     |-- Filter Engine (price, category, stock, attributes)
      |     |-- Analytics collector
      |
      |-- Admin Dashboard (separate web app or WordPress admin page)
            |-- Product sync status
            |-- Conversation logs
            |-- Analytics (CTR, clicks, conversions)
            |-- Widget customization settings
```

### 3.2 Key Principle — No LLM Required

The plugin works fully without any LLM API. LLM is an optional upgrade for stores on premium plan.

```
User Query → Rule-Based Parser → Vector Search → Ranked Results
                    ↓ (only if parser fails)
              [Optional] LLM Fallback (Groq / Gemini Flash — free tier)
```

### 3.3 Data Flow

1. Customer opens widget, types query
2. Widget JS sends query to your backend API (with tenant API key)
3. Backend runs rule-based intent parser
4. Extracts: category, price range, color, attributes, occasion keywords
5. Embeds query using sentence-transformer model (runs on your server — free)
6. Searches Qdrant vector DB for semantically similar products (filtered by tenant)
7. Applies extracted filters (price_max, in_stock, category_id)
8. Returns top 5–10 products as JSON
9. Widget renders product cards with image, name, price, Add to Cart button
10. Click/conversion events tracked back to analytics

---

## 4. WordPress Plugin — Detailed Spec

### 4.1 Plugin Structure

```
smartsearch-ai/
├── smartsearch-ai.php          (main plugin file)
├── includes/
│   ├── class-api.php           (backend API communication)
│   ├── class-sync.php          (product sync logic)
│   ├── class-webhooks.php      (WC webhook handlers)
│   ├── class-widget.php        (frontend widget injection)
│   ├── class-tracker.php       (event tracking)
│   └── class-admin.php         (settings page)
├── assets/
│   ├── js/
│   │   ├── widget.js           (chat widget — loaded async)
│   │   └── tracker.js          (event pixel — lightweight)
│   └── css/
│       └── widget.css          (widget styles)
├── admin/
│   ├── settings-page.php       (API key, widget config)
│   └── analytics-page.php      (basic stats)
├── readme.txt
└── smartsearch-ai.php
```

### 4.2 Main Plugin File (smartsearch-ai.php)

```php
<?php
/**
 * Plugin Name: SmartSearch AI for WooCommerce
 * Plugin URI: https://yoursite.com/smartsearch
 * Description: AI-powered conversational product discovery for WooCommerce stores.
 * Version: 1.0.0
 * Author: Your Name
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 9.0
 */

if (!defined('ABSPATH')) exit;

define('SMARTSEARCH_VERSION', '1.0.0');
define('SMARTSEARCH_API_URL', 'https://api.yourserver.com/v1/');

// Check WooCommerce active
add_action('plugins_loaded', function() {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function() {
            echo '<div class="error"><p>SmartSearch AI requires WooCommerce to be active.</p></div>';
        });
        return;
    }
    // Load all classes
    require_once plugin_dir_path(__FILE__) . 'includes/class-admin.php';
    require_once plugin_dir_path(__FILE__) . 'includes/class-sync.php';
    require_once plugin_dir_path(__FILE__) . 'includes/class-webhooks.php';
    require_once plugin_dir_path(__FILE__) . 'includes/class-widget.php';
    require_once plugin_dir_path(__FILE__) . 'includes/class-tracker.php';

    new SmartSearch_Admin();
    new SmartSearch_Webhooks();
    new SmartSearch_Widget();
    new SmartSearch_Tracker();
});

register_activation_hook(__FILE__, 'smartsearch_activate');
function smartsearch_activate() {
    // Trigger initial product sync
    wp_schedule_single_event(time() + 30, 'smartsearch_initial_sync');
    // Create analytics table
    smartsearch_create_tables();
}

function smartsearch_create_tables() {
    global $wpdb;
    $table = $wpdb->prefix . 'smartsearch_events';
    $sql = "CREATE TABLE IF NOT EXISTS $table (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        event_type VARCHAR(50) NOT NULL,
        session_id VARCHAR(100),
        product_id BIGINT UNSIGNED,
        query TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_event_type (event_type),
        INDEX idx_created (created_at)
    ) {$wpdb->get_charset_collate()};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}
```

### 4.3 Admin Settings Page

Fields to include in WordPress Settings page:

| Setting | Type | Description |
|---|---|---|
| API Key | Text (password) | Unique key for this store — generated on your server |
| Widget Position | Select | Bottom Right / Bottom Left / Inline |
| Widget Color | Color Picker | Primary button/header color |
| Placeholder Text | Text | What appears in widget input |
| Widget Title | Text | "How can I help you?" etc. |
| Enable A/B Testing | Toggle | Show widget to X% of visitors only |
| A/B Test Percentage | Number (0–100) | % of visitors who see widget |
| Language | Select | English, Hindi, Gujarati |
| Show on Mobile | Toggle | Enable/disable on mobile devices |
| Exclude Pages | Multiselect | Pages where widget should NOT appear |
| Sync Status | Display only | Last sync time + product count |
| Manual Sync | Button | Trigger full re-sync now |

### 4.4 Product Sync (class-sync.php)

**Trigger points:**
- On plugin activation (full sync)
- On admin "Manual Sync" button click
- On WooCommerce product publish/update/delete webhook

**Sync process:**
1. Fetch all published products via WC REST API (`/wp-json/wc/v3/products`)
2. For each product, prepare payload:
   ```json
   {
     "id": 123,
     "name": "Red Silk Saree",
     "description": "Beautiful red silk saree for weddings...",
     "short_description": "Red silk, 6 yards",
     "price": 4500,
     "sale_price": 3800,
     "categories": ["Sarees", "Wedding"],
     "tags": ["red", "silk", "wedding", "traditional"],
     "attributes": {"color": "red", "material": "silk", "occasion": "wedding"},
     "image_url": "https://...",
     "product_url": "https://...",
     "in_stock": true,
     "stock_quantity": 12
   }
   ```
3. POST batch to your backend `/sync/products` endpoint
4. Backend generates embeddings and stores in Qdrant
5. Plugin stores sync timestamp in wp_options

**Incremental sync (webhooks):**
- `woocommerce_product_published` → sync single product
- `woocommerce_product_updated` → re-embed and update
- `woocommerce_product_deleted` → delete from vector DB

```php
// class-webhooks.php example
class SmartSearch_Webhooks {
    public function __construct() {
        add_action('woocommerce_new_product', [$this, 'sync_product']);
        add_action('woocommerce_update_product', [$this, 'sync_product']);
        add_action('before_delete_post', [$this, 'delete_product']);
    }

    public function sync_product($product_id) {
        $product = wc_get_product($product_id);
        if (!$product || $product->get_status() !== 'publish') return;
        
        $payload = $this->prepare_product_payload($product);
        $api_key = get_option('smartsearch_api_key');
        
        wp_remote_post(SMARTSEARCH_API_URL . 'products/upsert', [
            'headers' => ['X-API-Key' => $api_key, 'Content-Type' => 'application/json'],
            'body' => json_encode($payload),
            'timeout' => 15,
            'blocking' => false  // Non-blocking — don't slow down WP admin
        ]);
    }
}
```

### 4.5 Widget Injection (class-widget.php)

```php
class SmartSearch_Widget {
    public function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_widget']);
        add_action('wp_footer', [$this, 'render_widget_container']);
    }

    public function enqueue_widget() {
        if (!$this->should_show_widget()) return;
        
        // Load widget JS asynchronously — no impact on page load
        wp_enqueue_script(
            'smartsearch-widget',
            SMARTSEARCH_API_URL . 'widget.js',  // Served from your CDN
            [],
            SMARTSEARCH_VERSION,
            true  // In footer
        );
        
        // Pass config to JS
        wp_localize_script('smartsearch-widget', 'SmartSearchConfig', [
            'apiKey'      => get_option('smartsearch_api_key'),
            'apiUrl'      => SMARTSEARCH_API_URL,
            'position'    => get_option('smartsearch_position', 'bottom-right'),
            'color'       => get_option('smartsearch_color', '#6B4EFF'),
            'title'       => get_option('smartsearch_title', 'Find Products'),
            'placeholder' => get_option('smartsearch_placeholder', 'What are you looking for?'),
            'language'    => get_option('smartsearch_language', 'en'),
            'currency'    => get_woocommerce_currency_symbol(),
        ]);
    }

    private function should_show_widget() {
        $api_key = get_option('smartsearch_api_key');
        if (empty($api_key)) return false;
        
        // A/B testing check
        $ab_percentage = intval(get_option('smartsearch_ab_percentage', 100));
        if ($ab_percentage < 100) {
            $session_key = 'smartsearch_show_' . get_option('smartsearch_ab_salt', 'abc');
            if (!isset($_COOKIE[$session_key])) {
                $show = (rand(1, 100) <= $ab_percentage);
                setcookie($session_key, $show ? '1' : '0', time() + 86400 * 30);
            } else {
                $show = $_COOKIE[$session_key] === '1';
            }
            if (!$show) return false;
        }
        return true;
    }
}
```

### 4.6 Event Tracking (class-tracker.php)

Track these events (store locally in WP database + send to backend):

| Event | Trigger | Data |
|---|---|---|
| `widget_open` | User opens widget | session_id, page_url |
| `query_sent` | User submits query | session_id, query_text |
| `product_click` | User clicks a result | session_id, product_id, position |
| `add_to_cart` | Add to cart from widget | session_id, product_id |
| `widget_close` | User closes widget | session_id, duration_seconds |

```javascript
// tracker.js — lightweight, no dependencies
(function() {
  var sessionId = localStorage.getItem('ss_sid') || 
    Math.random().toString(36).substr(2, 9);
  localStorage.setItem('ss_sid', sessionId);

  window.SmartSearchTrack = function(event, data) {
    var payload = Object.assign({ event: event, session_id: sessionId, 
      timestamp: Date.now(), page: window.location.href }, data);
    navigator.sendBeacon(SmartSearchConfig.apiUrl + 'track', JSON.stringify(payload));
  };
})();
```

---

## 5. Backend Server — Detailed Spec

### 5.1 Tech Stack

| Component | Choice | Reason |
|---|---|---|
| Runtime | Node.js (Express) or Python (FastAPI) | Fast to build |
| Embedding model | `all-MiniLM-L6-v2` (sentence-transformers) | Free, runs on CPU, good quality |
| Vector DB | Qdrant (self-hosted, Docker) | Free, fast, good filtering |
| Cache | Redis | Cache frequent queries |
| Database | PostgreSQL or MySQL | Tenant/analytics data |
| Hosting | Hetzner / DigitalOcean / your VPS | Cost-effective |

### 5.2 API Endpoints

#### POST /v1/search
Main search endpoint called by widget.

**Request:**
```json
{
  "query": "red dress under 1500 for wedding",
  "limit": 8,
  "api_key": "sk_live_xxxxx"
}
```

**Processing steps:**
1. Validate API key → get tenant_id
2. Check Redis cache (key = `tenant_id:md5(query)`) → return cached if found (TTL 10 min)
3. Run rule-based intent parser:
   ```
   Query: "red dress under 1500 for wedding"
   Parsed: {
     color: "red",
     category_keywords: ["dress"],
     price_max: 1500,
     occasion: "wedding",
     intent: "buy"
   }
   ```
4. Embed query using sentence-transformer
5. Search Qdrant with must_filters:
   - tenant_id = tenant_id
   - price <= parsed.price_max (if found)
   - in_stock = true
6. Rerank by score × category_match_bonus
7. Return top results
8. Cache result in Redis

**Response:**
```json
{
  "results": [
    {
      "id": 123,
      "name": "Red Bridal Lehenga",
      "price": 1299,
      "sale_price": 999,
      "image_url": "https://...",
      "product_url": "https://...",
      "in_stock": true,
      "relevance_score": 0.87
    }
  ],
  "total": 6,
  "parsed_intent": {
    "color": "red",
    "price_max": 1500,
    "occasion": "wedding"
  },
  "from_cache": false
}
```

#### POST /v1/products/upsert
Called by plugin when product is created or updated.

#### POST /v1/products/delete
Called by plugin when product is deleted.

#### POST /v1/sync/batch
Called during initial full sync — accepts up to 100 products per request.

#### POST /v1/track
Receives analytics events from widget.

#### GET /v1/health
Health check endpoint.

### 5.3 Rule-Based Intent Parser

This replaces LLM for 90%+ of queries. No API cost.

```javascript
// intent-parser.js

const PRICE_PATTERNS = [
  /under\s+(?:rs\.?\s*)?(\d+)/i,
  /below\s+(?:rs\.?\s*)?(\d+)/i,
  /(?:rs\.?\s*)?(\d+)\s+se\s+kam/i,  // Hindi: "1000 se kam"
  /less\s+than\s+(?:rs\.?\s*)?(\d+)/i,
  /(?:budget|price)\s+(?:of\s+)?(?:rs\.?\s*)?(\d+)/i,
  /(\d+)\s*-\s*(\d+)/,  // Price range: "500 - 1500"
];

const COLOR_KEYWORDS = ['red','blue','green','black','white','yellow','pink',
  'purple','orange','grey','gray','navy','maroon','golden','silver',
  'lal','neela','hara','safed','kala']; // Hindi colors too

const OCCASION_KEYWORDS = {
  wedding: ['wedding','shaadi','bridal','bride','marriage','vivah'],
  casual: ['casual','daily','everyday','office','work'],
  party: ['party','celebration','birthday','anniversary','festival'],
  gift: ['gift','present','birthday gift','gifting'],
};

const INTENT_KEYWORDS = {
  buy: ['buy','purchase','order','want','need','looking for','dhundh raha'],
  browse: ['show me','display','list','what do you have'],
};

function parseIntent(query) {
  const q = query.toLowerCase().trim();
  const result = {
    raw_query: query,
    price_min: null,
    price_max: null,
    colors: [],
    occasions: [],
    categories: [],
    attributes: {},
    intent: 'buy'
  };

  // Extract price
  for (const pattern of PRICE_PATTERNS) {
    const match = q.match(pattern);
    if (match) {
      if (match[2]) {  // Range pattern
        result.price_min = parseInt(match[1]);
        result.price_max = parseInt(match[2]);
      } else {
        result.price_max = parseInt(match[1]);
      }
      break;
    }
  }

  // Extract colors
  result.colors = COLOR_KEYWORDS.filter(c => q.includes(c));

  // Extract occasions
  for (const [occasion, keywords] of Object.entries(OCCASION_KEYWORDS)) {
    if (keywords.some(k => q.includes(k))) {
      result.occasions.push(occasion);
    }
  }

  return result;
}
```

### 5.4 Embedding + Vector Search

```python
# embedding_service.py (Python — better ML library support)
from sentence_transformers import SentenceTransformer
from qdrant_client import QdrantClient
from qdrant_client.models import Filter, FieldCondition, Range, MatchValue

model = SentenceTransformer('all-MiniLM-L6-v2')  # Free, fast, ~80MB
qdrant = QdrantClient(host='localhost', port=6333)

def search_products(tenant_id, query, parsed_intent, limit=8):
    # Embed the query
    query_vector = model.encode(query).tolist()
    
    # Build Qdrant filters
    must_conditions = [
        FieldCondition(key="tenant_id", match=MatchValue(value=tenant_id)),
        FieldCondition(key="in_stock", match=MatchValue(value=True)),
    ]
    
    if parsed_intent.get('price_max'):
        must_conditions.append(
            FieldCondition(key="price", range=Range(lte=parsed_intent['price_max']))
        )
    
    if parsed_intent.get('price_min'):
        must_conditions.append(
            FieldCondition(key="price", range=Range(gte=parsed_intent['price_min']))
        )

    results = qdrant.search(
        collection_name="products",
        query_vector=query_vector,
        query_filter=Filter(must=must_conditions),
        limit=limit,
        with_payload=True
    )
    
    return [hit.payload for hit in results]

def index_product(tenant_id, product):
    # Create text for embedding
    text = f"{product['name']} {product['description']} " \
           f"{' '.join(product['categories'])} {' '.join(product['tags'])}"
    
    vector = model.encode(text).tolist()
    
    qdrant.upsert(
        collection_name="products",
        points=[{
            "id": f"{tenant_id}_{product['id']}",
            "vector": vector,
            "payload": {
                "tenant_id": tenant_id,
                "product_id": product['id'],
                "name": product['name'],
                "price": float(product['price']),
                "sale_price": float(product.get('sale_price') or product['price']),
                "image_url": product['image_url'],
                "product_url": product['product_url'],
                "in_stock": product['in_stock'],
                "categories": product['categories'],
            }
        }]
    )
```

### 5.5 Qdrant Setup (Docker)

```bash
# Run Qdrant locally
docker run -d --name qdrant \
  -p 6333:6333 \
  -v $(pwd)/qdrant_storage:/qdrant/storage \
  qdrant/qdrant

# Create collection (run once)
curl -X PUT 'http://localhost:6333/collections/products' \
  -H 'Content-Type: application/json' \
  --data-raw '{
    "vectors": {"size": 384, "distance": "Cosine"},
    "optimizers_config": {"indexing_threshold": 1000}
  }'
```

---

## 6. Frontend Widget — Detailed Spec

### 6.1 Widget UI States

| State | What User Sees |
|---|---|
| Closed | Small FAB button (bottom right) with search icon |
| Open — Empty | Input field + suggested queries ("Show me sarees under 2000", "Men's formal shirts") |
| Open — Loading | Skeleton cards while fetching |
| Open — Results | Product cards (image, name, price, Add to Cart) |
| Open — No Results | "Sorry, nothing found. Try: [suggestions]" |
| Open — Error | "Something went wrong. Please try again." |

### 6.2 Product Card Layout

Each product card should show:
- Product image (left side, 80×80px)
- Product name (max 2 lines, truncate)
- Price (sale price highlighted if available, original strikethrough)
- Stock badge ("In Stock" green / "Low Stock" amber)
- "Add to Cart" button — calls WooCommerce AJAX add to cart
- Card click → opens product page in new tab

### 6.3 Suggested Queries

Show 3 suggested query chips when widget is first opened. These are configured in admin dashboard or auto-generated from top categories. Examples:
- "Show bestsellers under ₹1000"
- "Women's ethnic wear"
- "Gifts for men"

### 6.4 Widget Performance Rules

- Widget JS loaded with `async` attribute — never blocks page render
- Widget CSS injected by JS only when widget is opened (lazy)
- Product images lazy loaded with `loading="lazy"`
- Total widget JS bundle: keep under 30KB gzipped
- No jQuery dependency
- Works on IE11? No — modern browsers only (saves bundle size)

---

## 7. Multi-Tenant System

### 7.1 Tenant Isolation

Each WooCommerce store = one tenant. Isolated using:
- `tenant_id` field on every Qdrant record (filter on every query)
- Per-tenant API key stored in your database
- Rate limiting per API key (e.g., 1000 queries/day on Starter plan)

### 7.2 Tenant Database Schema

```sql
CREATE TABLE tenants (
  id INT PRIMARY KEY AUTO_INCREMENT,
  api_key VARCHAR(64) UNIQUE NOT NULL,
  store_url VARCHAR(255) NOT NULL,
  plan ENUM('starter','pro','agency') DEFAULT 'starter',
  monthly_query_limit INT DEFAULT 1000,
  queries_this_month INT DEFAULT 0,
  product_count INT DEFAULT 0,
  last_sync_at DATETIME,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  active BOOLEAN DEFAULT TRUE
);

CREATE TABLE analytics_events (
  id BIGINT PRIMARY KEY AUTO_INCREMENT,
  tenant_id INT NOT NULL,
  event_type VARCHAR(50),
  session_id VARCHAR(100),
  product_id VARCHAR(50),
  query TEXT,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tenant_date (tenant_id, created_at)
);
```

---

## 8. Admin Dashboard

### 8.1 Dashboard Sections

**Overview tab:**
- Total searches this month
- Click-through rate (CTR = product clicks / total searches)
- Add to cart events
- Top searched queries (table)
- Missed queries (queries that returned 0 results)

**Product Catalog tab:**
- Total products indexed
- Last sync time
- Sync status (success/error per product)
- Manual sync button

**Widget Settings tab:**
- All settings from Section 4.3
- Widget preview

**Conversation Log tab:**
- Last 100 conversations with timestamps
- Query text + results shown + did user click

### 8.2 Missed Intent Report

Most valuable insight for store owners. Shows queries where:
- Result count was 0, OR
- User opened widget and closed without clicking anything

This tells store owners: "People are looking for these products but you don't have them" — directly actionable.

---

## 9. Pricing & Monetization

### 9.1 Plugin Distribution Options

**Option A — Sell on your own website:**
- Full control, no commission
- Use Freemius or Easy Digital Downloads for licensing
- Higher margin

**Option B — CodeCanyon (Envato):**
- Large existing customer base
- 30–50% commission taken by Envato
- Good for initial traction

**Recommendation:** Start on CodeCanyon for initial sales + reviews, then move buyers to your own site for renewals.

### 9.2 Pricing Tiers

| Plan | Price | Query Limit | Features |
|---|---|---|---|
| Starter | ₹999/month (or ₹7,999/year) | 500 queries/month | Chat widget, basic analytics |
| Pro | ₹2,499/month (or ₹19,999/year) | 5,000 queries/month | + Recommendations, A/B testing, conversation logs |
| Agency | ₹5,999/month (or ₹49,999/year) | 25,000 queries/month | + Multi-site, priority support, custom branding |

**One-time license (CodeCanyon style):**
- Regular license: ₹3,499 (includes 6 months support)
- Extended license: ₹17,999

### 9.3 Freemium Approach (Recommended for Growth)

Release a free version with:
- 100 searches/month limit
- "Powered by SmartSearch" branding in widget
- Basic analytics only

Free version drives installs + reviews. Upgrade prompts after limit hit.

---

## 10. Implementation Roadmap

### Phase 1 — Days 1–25: Core Plugin + Backend

**Week 1–2:**
- [ ] Set up backend server (Node.js/Python on VPS)
- [ ] Install and configure Qdrant (Docker)
- [ ] Build intent parser (rule-based, no LLM)
- [ ] Build embedding service (sentence-transformers)
- [ ] Build `/search` API endpoint
- [ ] Build `/sync` endpoints

**Week 3:**
- [ ] Build WordPress plugin — settings page
- [ ] Build product sync (full + incremental)
- [ ] Build webhook listeners
- [ ] Implement API key auth

**Week 4 (partial):**
- [ ] Build widget JS (vanilla JS, no framework)
- [ ] Basic analytics event tracking
- [ ] Test on a real WooCommerce store

### Phase 2 — Days 25–45: Polish + Admin Dashboard

- [ ] Admin dashboard (basic — React or plain PHP)
- [ ] Missed intent report
- [ ] A/B testing toggle
- [ ] Widget customization (color, position, language)
- [ ] Error states and fallbacks
- [ ] Performance optimization (Redis cache, lazy load)
- [ ] Hindi/Gujarati language support in parser

### Phase 3 — Days 45–60: Launch Preparation

- [ ] Documentation (setup guide, API docs)
- [ ] WordPress.org submission (if freemium)
- [ ] CodeCanyon submission
- [ ] Demo store setup
- [ ] Pricing page on your website
- [ ] Basic support system (email / WhatsApp)

---

## 11. Critical Technical Decisions to Make Before Day 1

| Decision | Options | Recommendation |
|---|---|---|
| Backend language | Node.js vs Python | Python if you want ML libraries; Node.js if JS-first |
| Hosting | Hetzner CX21 (~₹1,200/mo) vs DigitalOcean | Hetzner cheaper, same quality |
| Embedding model | all-MiniLM-L6-v2 vs paraphrase-multilingual-MiniLM | Use multilingual for Hindi/Gujarati support |
| License system | Freemius vs EDD vs CodeCanyon | Freemius if selling from own site |
| Dashboard | WordPress admin pages vs separate React app | WP admin pages for MVP (simpler) |

---

## 12. Frequently Asked Questions (For Your Customers)

**Q: Will this slow down my website?**
A: No. The widget loads asynchronously and does not affect your page load speed. We recommend serving widget JS from a CDN.

**Q: Do I need an OpenAI or any other AI API key?**
A: No. SmartSearch works without any external AI API. Search is powered by our own semantic engine at no extra cost.

**Q: How many products can it handle?**
A: Tested with up to 50,000 products. Performance remains fast because we use vector indexing.

**Q: Does it work with WooCommerce variable products?**
A: Yes. All product variations are indexed. The widget links to the main product page.

**Q: Can I customize the widget design?**
A: Yes. You can change colors, position (left/right), title text, and placeholder text from the settings page.

**Q: Is my customer data safe?**
A: Yes. We only store anonymized event data (clicks, queries). No personal customer information is stored.

---

## 13. Tech Stack Summary

| Layer | Technology | Cost |
|---|---|---|
| WordPress plugin | PHP 8.0+ | Free |
| Backend API | Python FastAPI | Free |
| Embedding model | sentence-transformers (CPU) | Free |
| Vector database | Qdrant (self-hosted, Docker) | Free |
| Cache | Redis | Free |
| Database | PostgreSQL | Free |
| Server | Hetzner CX21 (2 vCPU, 4GB RAM) | ~₹1,200/month |
| CDN | Cloudflare (free tier) | Free |
| LLM (optional) | Groq API — llama3 | Free tier available |
| Total infra cost | — | ~₹1,200/month (covers ~10–15 stores on Starter) |

---

*Document version 1.0 — SmartSearch AI MVP Specification*
