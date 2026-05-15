# SmartSearch AI — WooCommerce Conversational Search Plugin

Let customers find products by describing what they want in natural language:

> *"red saree under 2000 for wedding"* → instant, relevant results  
> *"birthday gift for mom under 1500"* → finds matching products even if none are titled that way  
> *"men's formal shirt"* → understands gender, category, and intent

Works **without any LLM API**. No OpenAI. No per-query cost. Ships with its own rule-based intent parser and optional semantic vector search.

---

## Two Products in One Repository

| | **SmartSearch AI Lite** | **SmartSearch AI Premium** |
|---|---|---|
| **What it is** | Free WordPress-only plugin | Paid plugin + Python backend |
| **How search works** | Keyword index + synonyms + scoring | Sentence-transformer embeddings + Qdrant vector search |
| **Setup** | Install plugin, done | Install plugin + run Docker backend |
| **Server cost** | None (runs on your WP host) | ~₹1,200/month VPS (covers 10–15 stores) |
| **Hindi/Gujarati support** | Manual synonym dictionary | Automatic via multilingual ML model |
| **Semantic matching** | Limited (synonym-based) | Full semantic similarity |
| **Best for** | Stores with < 10k products | Stores with 10k+ products or heavy regional language use |
| **Folder** | `smartsearch-lite/` | `smartsearch-ai/` |

---

## Architecture

```
Customer browser
      │
      ▼
[Widget JS — vanilla JS, no jQuery, async loaded]
      │  POST /wp-json/smartsearch/v1/search  (Lite)
      │  POST /v1/search                      (Premium)
      ▼
WordPress (WooCommerce)
      │                   ┌─────────────────────────────┐
      │  Lite only ──────►│ Rule-based intent parser     │
      │                   │ MySQL keyword index          │
      │                   │ Synonym expansion            │
      │                   │ Weighted scoring + boosts    │
      │                   └─────────────────────────────┘
      │
      │  Premium only ───► Your FastAPI Server
      │                       │
      │                       ├── Intent parser (rule-based, no LLM)
      │                       ├── Sentence-transformer embedding
      │                       │   (paraphrase-multilingual-MiniLM-L12-v2)
      │                       ├── Qdrant vector search (tenant-isolated)
      │                       ├── Redis cache (10-min TTL)
      │                       └── PostgreSQL (tenants, analytics)
```

---

## Quick Start — Lite (Free)

**Requirements:** WordPress 6+, PHP 8.0+, WooCommerce 7+

1. Copy `smartsearch-lite/` into `wp-content/plugins/`
2. Activate **SmartSearch AI Lite** in WordPress Admin → Plugins
3. The plugin builds a search index automatically (~60 seconds after activation)
4. Go to **SmartSearch → Settings** to configure widget color, position, and suggestion chips
5. Open your storefront — the floating search button appears at the bottom right

**First search test:** Open the widget and type *"red under 1000"* — it should return matching products filtered by color and price.

---

## Quick Start — Premium (Paid)

**Requirements:** Everything above + Docker (or manual installs of Python 3.11+, PostgreSQL 15+, Redis 7+, Qdrant)

### Step 1 — Start the backend

```bash
cd smartsearch-ai/backend

# Edit docker-compose.yml first:
# - Change ADMIN_SECRET_KEY from the default placeholder
# - Uncomment CORS_ORIGINS and set it to your store's domain

docker compose up -d --build
# First run downloads the embedding model (~500MB). Takes 3–5 minutes.
```

### Step 2 — Confirm backend is running

```bash
curl http://localhost:8000/health
# → {"status":"healthy","version":"1.0.0"}

curl http://localhost:8000/v1/health
# → {"status":"healthy","version":"1.0.0"}
```

### Step 3 — Create a tenant (your store)

```bash
curl -X POST http://localhost:8000/v1/admin/tenants \
  -H "Content-Type: application/json" \
  -H "X-Admin-Key: YOUR-ADMIN-SECRET-KEY" \
  -d '{
    "store_url": "https://your-store.com",
    "store_name": "My Store",
    "plan": "starter"
  }'
# Response includes "api_key": "sk_live_..."  ← save this
```

### Step 4 — Install the WordPress plugin

1. Open `smartsearch-ai/wordpress-plugin/smartsearch-ai/smartsearch-ai.php`
2. Set `SMARTSEARCH_API_URL` to your server: `http://YOUR-SERVER-IP:8000/v1/`
3. Copy `smartsearch-ai/wordpress-plugin/smartsearch-ai/` to `wp-content/plugins/`
4. Activate the plugin in WordPress
5. Go to **SmartSearch AI → Settings**, paste the API key, click **Test Connection**
6. Click **Sync All Products Now** — products are sent to the backend and embedded
7. Open your storefront and test the widget

---

## Configuration

### Lite — Settings Page (SmartSearch → Settings)

| Setting | Default | Description |
|---|---|---|
| Enable widget | On | Show/hide the floating search button |
| Position | Bottom Right | Bottom Right or Bottom Left |
| Primary color | `#6B4EFF` | Widget button and header color |
| Widget title | Find Products | Header text inside the widget |
| Placeholder | Describe what you're looking for... | Input placeholder text |
| Show on mobile | On | Enable/disable on mobile devices |
| Quick suggestion chips | Under ₹1000, New arrivals, On sale | Tappable shortcuts shown above the search input |
| Theme search integration | On | Use SmartSearch ranking for the main WooCommerce search box |

### Premium — Backend Environment Variables

Set in `docker-compose.yml` or `.env`:

| Variable | Default | Description |
|---|---|---|
| `DATABASE_URL` | postgres://smartsearch:password@postgres:5432/smartsearch | PostgreSQL connection |
| `REDIS_URL` | redis://redis:6379/0 | Redis for caching and burst limiting |
| `QDRANT_HOST` | qdrant | Qdrant host |
| `QDRANT_PORT` | 6333 | Qdrant port |
| `ADMIN_SECRET_KEY` | *(must set)* | Header value for `POST /v1/admin/*` endpoints |
| `CORS_ORIGINS` | `*` | Comma-separated allowed origins. Set to your store domain in production |
| `BURST_QUERIES_PER_MINUTE` | 120 | Per-tenant request throttle (Redis) |
| `LOG_LEVEL` | INFO | Logging verbosity |

---

## How Search Works

### Lite — Keyword + Synonym Engine

```
User query: "red saree under 2000 shaadi"
      │
      ▼
Intent Parser (class-parser.php)
  • price_max = 2000
  • colors = ["red"]
  • occasions = ["wedding"]  ← "shaadi" mapped via synonym
  • keywords = ["saree"]
      │
      ▼
Synonym Expansion (wp_smartsearch_synonyms table)
  "red" → also search "lal", "maroon", "crimson"
  "saree" → also search "sari"
  + Levenshtein distance-1 typo correction
  + Plural/singular variants ("sarees" → "saree")
      │
      ▼
SQL Weighted Scoring (wp_smartsearch_index table)
  term_type weights: name=3.0, SKU=2.5, category=2.0,
                     attribute=1.8, tag=1.5, short_desc=0.8, content=0.5
      │
      ▼
PHP Score Boosts
  color match × 1.5 | occasion match × 1.3
  on-sale × 1.1     | featured × 1.2
      │
      ▼
Price filter (PHP, supports variable product min-price)
→ sorted results as JSON
```

### Premium — Semantic Vector Search

```
User query: "red saree under 2000 shaadi"
      │
      ▼
Intent Parser (Python, intent_parser.py)
  price_max=2000, colors=["red"], occasions=["wedding"]
  cleaned_query = "saree"  ← price/fillers stripped for embedding
      │
      ▼
Redis cache check (key = MD5(query|limit|offset|in_stock_only))
  → cache hit: return immediately (10-min TTL)
      │
      ▼ (cache miss)
Sentence-transformer embedding
  model: paraphrase-multilingual-MiniLM-L12-v2 (Hindi/Gujarati aware)
  encode("saree") → 384-dim vector
      │
      ▼
Qdrant vector search
  must filters: tenant_id=X, in_stock=true, price≤2000
  cosine similarity on product vectors
      │
      ▼
Reranker: +0.1 if color match, +0.1 if category match
→ results cached → JSON response
```

---

## Backend API Reference

All endpoints are under `/v1/`. Auth via `X-API-Key` header (except `/health` and `/v1/admin/*`).

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| GET | `/health` | None | Health check |
| GET | `/v1/health` | None | Health check (WordPress plugin uses this) |
| POST | `/v1/search` | API Key | Search products with natural language query |
| POST | `/v1/products/upsert` | API Key | Insert/update a single product |
| POST | `/v1/products/sync/batch` | API Key | Batch sync up to 100 products |
| DELETE | `/v1/products/{id}` | API Key | Remove a product from the index |
| GET | `/v1/products/count` | API Key | Get indexed product count |
| POST | `/v1/track` | API Key | Record analytics event |
| POST | `/v1/admin/tenants` | Admin Key | Create a new store tenant |
| GET | `/v1/admin/tenants` | Admin Key | List all tenants |
| POST | `/v1/admin/tenants/{id}/reset-usage` | Admin Key | Reset monthly query counter |
| POST | `/v1/admin/reset-all-usage` | Admin Key | Reset all tenants (run on 1st of month) |

Interactive API docs: `http://localhost:8000/docs`

### Search request example

```bash
curl -X POST http://localhost:8000/v1/search \
  -H "X-API-Key: sk_live_YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"query": "red saree under 2000", "limit": 8}'
```

```json
{
  "results": [
    {
      "product_id": "42",
      "name": "Kanjivaram Silk Saree",
      "price": 1899.0,
      "sale_price": 1499.0,
      "image_url": "https://...",
      "product_url": "https://...",
      "in_stock": true,
      "relevance_score": 0.91
    }
  ],
  "total": 6,
  "parsed_intent": {
    "colors": ["red"],
    "price_max": 2000,
    "occasions": ["wedding"],
    "intent": "buy"
  },
  "from_cache": false,
  "has_more": false
}
```

---

## Database Tables

### Lite (MySQL — created by plugin on activation)

| Table | Purpose |
|---|---|
| `wp_smartsearch_index` | Product term index with weights. One row per (product, term, term_type). |
| `wp_smartsearch_synonyms` | Synonym pairs (bidirectional). Pre-seeded with 40+ English/Hindi pairs. |
| `wp_smartsearch_events` | Analytics events: searches, clicks, add-to-cart, widget open/close. |

### Premium (PostgreSQL — created by SQLAlchemy on startup)

| Table | Purpose |
|---|---|
| `tenants` | One row per WooCommerce store. Stores API key, plan, monthly query count, product count. |
| `analytics_events` | Per-query and per-click events with tenant isolation. |
| `sync_logs` | Product sync history (success/partial/error + counts). |

---

## Plugin File Structure

### Lite

```
smartsearch-lite/
├── smartsearch-lite.php        Main plugin file — bootstrap, DB tables, REST routes, cron scheduling
├── includes/
│   ├── functions.php           Shared helpers (quick chip labels)
│   ├── class-rest-security.php Nonce verification + per-IP sliding-window rate limit
│   ├── class-license.php       License activate / verify / deactivate + weekly cron recheck
│   ├── class-parser.php        Rule-based intent parser (price, color, occasion, gender)
│   ├── class-search.php        Search engine (scoring, synonym expansion, boosts, fallbacks)
│   ├── class-indexer.php       MySQL index builder (simple + variable products)
│   ├── class-admin.php         Settings, analytics, synonyms pages + AJAX rebuild
│   ├── class-widget.php        Widget injection + script localization
│   ├── class-tracker.php       REST tracking endpoint
│   ├── class-shop-search.php   Theme search integration (pre_get_posts hook)
│   └── view-pro-upgrade.php    License UI + Pro upgrade prompt page
├── assets/
│   ├── css/admin.css           Admin page styles
│   ├── css/widget.css          Widget styles
│   ├── js/admin.js             Admin AJAX (rebuild index, color picker, license activate/deactivate)
│   └── js/widget.js            Storefront widget — vanilla JS, no jQuery
```

### Premium WordPress Plugin

```
smartsearch-ai/wordpress-plugin/smartsearch-ai/
├── smartsearch-ai.php          Main plugin file — set SMARTSEARCH_API_URL here
├── includes/
│   ├── class-license.php       Optional license check (only if SMARTSEARCH_LICENSE_API_URL set)
│   ├── class-api.php           Backend API communication wrapper
│   ├── class-admin.php         Settings page (API key, test connection, sync button, analytics)
│   ├── class-sync.php          Full product sync to backend (batched, 100/request)
│   ├── class-webhooks.php      WooCommerce hooks — sync on product create/update/delete
│   ├── class-widget.php        Widget injection with A/B testing support
│   ├── class-tracker.php       Event tracking to backend
│   └── class-shop-search.php   Theme search integration
├── admin/
│   ├── settings-page.php       Settings page template
│   └── analytics-page.php      Analytics page template
└── assets/
    ├── css/admin.css
    └── js/widget.js            Copy of smartsearch-ai/widget/dist/widget.min.js
```

### Premium Python Backend

```
smartsearch-ai/backend/
├── docker-compose.yml          Starts api, postgres:15, redis:7, qdrant (with healthchecks)
├── Dockerfile
├── requirements.txt
├── app/
│   ├── main.py                 FastAPI app, CORS, lifespan (DB init + model preload)
│   ├── config.py               Pydantic settings (env vars)
│   ├── database.py             SQLAlchemy engine + session
│   ├── models.py               Tenant, AnalyticsEvent, SyncLog ORM models
│   ├── routers/
│   │   ├── search.py           POST /v1/search — full search pipeline
│   │   ├── products.py         Upsert, batch sync, delete, count
│   │   ├── tracking.py         Analytics events
│   │   └── admin.py            Tenant management (admin key required)
│   ├── services/
│   │   ├── intent_parser.py    Rule-based parser (no LLM) — singleton
│   │   ├── embedding.py        Sentence-transformer wrapper — singleton
│   │   ├── vector_search.py    Qdrant client — lazy-init singleton
│   │   └── cache.py            Redis cache — singleton
│   └── utils/
│       └── auth.py             API key → monthly quota → burst rate limit chain
└── tests/
    └── test_intent_parser.py
```

---

## License & Freemium Upgrade

The Lite plugin is fully functional with no license required. A Pro license key unlocks the Pro API Settings card in the admin UI and enables semantic search via the FastAPI backend.

### Upgrade flow

1. Go to **SmartSearch → SmartSearch AI** in wp-admin
2. Enter your license key and click **Activate License**
3. The plugin calls `POST https://plugatiq.com/wp-json/smartsearch-license/v1/validate` with `action=activate`
4. On success the header badge flips to **"Pro Active"** and the Pro API Settings card appears
5. Paste your FastAPI backend URL and tenant `sk_live_...` key, click **Test Connection**, then **Sync Products Now**
6. The widget switches to semantic mode on the next page load automatically

### WP options written by the license system

| Option | Set by | Value |
|---|---|---|
| `smartsearch_license_key` | `activate()` | Raw key — retained after deactivation for re-entry UX |
| `smartsearch_license_status` | `activate()` / `verify()` | `active` · `invalid` · `expired` · `inactive` |
| `smartsearch_license_expires` | `activate()` / `verify()` | Expiry date string from server |
| `smartsearch_license_plan` | `activate()` / `verify()` | Plan name from server |
| `smartsearch_license_last_check` | `activate()` / `verify()` | Unix timestamp of last confirmed-valid server response |

### Anti-piracy recheck (weekly cron)

A weekly WP-Cron event (`smartsearch_license_periodic_check`) silently re-verifies the key by sending `action=verify` — never `action=activate`, so the server never counts it as a new seat activation.

**Offline grace window:** if the licensing server is temporarily unreachable (network error or 5xx), Pro features stay active for up to **3 days** after the last successful check (filterable via `smartsearch_license_grace_days`). If the server explicitly rejects the key, Pro features disable immediately — no grace. If the server stays unreachable past the grace window, the widget falls back to Lite keyword mode silently on the next page load.

### Customisation filters

```php
// Override the license server endpoint
add_filter( 'smartsearch_license_verify_url', fn() => 'https://mysite.com/wp-json/edd-sl/v3/' );

// Extend the offline grace period (days)
add_filter( 'smartsearch_license_grace_days', fn() => 7 );

// Override the CTA URL on the upgrade page
add_filter( 'smartsearch_pro_upgrade_url', fn() => 'https://plugatiq.com/smartsearch-pro/' );
```

---

## Plan Limits (SaaS Tiers)

| Plan | Monthly queries | Suggested price |
|---|---|---|
| Starter | 1,000 | ₹999/month or ₹7,999/year |
| Pro | 5,000 | ₹2,499/month or ₹19,999/year |
| Agency | 25,000 | ₹5,999/month or ₹49,999/year |

Monthly usage resets by calling `POST /v1/admin/reset-all-usage` with the admin key. Run this on the 1st of each month via cron.

---

## Security

| Layer | Mechanism |
|---|---|
| Lite REST endpoints | WordPress nonce (`wp_rest`) required on every request |
| Lite rate limiting | Sliding-window transient per IP: 45 search/min, 120 track/min |
| Premium API auth | `X-API-Key` header → validated against `tenants` table |
| Premium monthly quota | Checked before every search; returns 429 if exceeded |
| Premium burst limit | Redis: 120 requests/minute/tenant (fails open if Redis is down) |
| Premium admin API | Separate `X-Admin-Key` header; returns 503 if key not configured |
| CORS | Premium backend: set `CORS_ORIGINS` env var to store domain(s) in production |
| SQL injection | Lite: all queries via `$wpdb->prepare()`. Premium: SQLAlchemy ORM. |
| XSS | Widget uses DOM `textContent` for HTML escaping — never `innerHTML` with user data |

---

## Troubleshooting

| Problem | Fix |
|---|---|
| Widget not appearing | Check SmartSearch → Settings: widget must be enabled and (for Premium) API key must be set |
| Lite returns no results | Go to Settings → Rebuild Search Index; check if products exist and are published |
| Lite REST 403 | Nonce expired — page refresh gives a fresh nonce to the widget |
| Premium "Test Connection" fails | Verify `SMARTSEARCH_API_URL` ends with `/v1/`; confirm backend is reachable from WordPress server |
| Premium 401 on search | API key is wrong or tenant is inactive in the database |
| Premium 429 on search | Monthly quota hit — reset via admin API, or tenant needs a plan upgrade |
| Premium empty results | Run product sync; verify Qdrant has indexed points; check `in_stock` filter matches your catalog |
| Backend slow on first request | First run downloads the embedding model (~500MB); allow several minutes |
| `yourserver.com` admin notice | Set `SMARTSEARCH_API_URL` in `smartsearch-ai.php` to your real server address |
| License key shows invalid | Check your plugatiq.com account — key may be already active on another site or expired |
| Pro features disappeared after working | Weekly cron recheck failed; check server reachability. Grace window is 3 days. Re-enter key on the SmartSearch AI tab to force a fresh activation |
| Pro API Settings card not visible | License must be `active` AND both API URL and API key must be saved; all three gates must pass |

---

## Development

### Run Lite locally

Any WordPress local stack (LocalWP, XAMPP, Docker). Install WooCommerce, activate the Lite plugin, add some products.

### Run Premium backend locally

```bash
cd smartsearch-ai/backend
docker compose up -d --build
# API: http://localhost:8000
# Qdrant dashboard: http://localhost:6333/dashboard
# API docs: http://localhost:8000/docs
```

### Python tests

```bash
cd smartsearch-ai/backend
pip install -r requirements-dev.txt
PYTHONPATH=. pytest tests/ -q
```

### Code standards

- **PHP:** WordPress Coding Standards. All functions/classes prefixed `SmartSearch_`.
- **Python:** type hints throughout, services separated from routes, Pydantic for validation.
- **JS:** Vanilla JS, no framework. `escapeHtml` via DOM `textContent` only.

---

## License

GPL v2 or later — see [LICENSE](LICENSE)
