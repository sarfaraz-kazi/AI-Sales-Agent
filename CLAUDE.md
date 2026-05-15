# CLAUDE.md

## Project Overview

SmartSearch AI is a WooCommerce conversational search plugin sold as a commercial product.
It ships as **two separate products** in one repository:

| Product | Folder | What it does |
|---|---|---|
| **SmartSearch AI Lite** | `smartsearch-lite/` | Free WordPress-only plugin — keyword search with synonym expansion, no external server |
| **SmartSearch AI Premium** | `smartsearch-ai/` | Paid plugin + Python FastAPI backend — semantic vector search via Qdrant |

---

## Core Architecture

### Lite (WordPress only)

```
Widget JS (vanilla, no jQuery)
  → POST /wp-json/smartsearch/v1/search  (nonce required)
  → class-search.php (weighted keyword scoring + synonym expansion)
  → wp_smartsearch_index (MySQL) → ranked product list
```

### Premium (WordPress + Python backend)

```
Widget JS
  → POST /v1/search (X-API-Key header)
  → FastAPI (auth → quota → burst limit → cache check)
  → intent_parser.py (rule-based, no LLM)
  → embedding.py (sentence-transformers, paraphrase-multilingual-MiniLM-L12-v2)
  → vector_search.py (Qdrant, always filtered by tenant_id)
  → reranker → Redis cache → JSON response
```

---

## Tech Stack

### WordPress Plugin (both Lite and Premium)
- PHP 8.0+, WordPress 6+, WooCommerce 7+
- Vanilla JS (no jQuery, no framework)
- WordPress REST API for widget ↔ plugin communication
- `$wpdb->prepare()` for all SQL — no raw queries

### Python Backend (Premium only)
- FastAPI 0.109 + uvicorn
- SQLAlchemy 2.0 + psycopg2 (PostgreSQL 15)
- redis-py 5.0 (cache + burst rate limiting)
- qdrant-client 1.7 (vector search)
- sentence-transformers 2.2 (embeddings)
- pydantic-settings 2.1 (env var config)

### Infrastructure (Premium)
- Docker Compose: `api`, `postgres:15`, `redis:7-alpine`, `qdrant/qdrant:latest`
- All services have health checks; `api` only starts when all three dependencies are healthy

---

## Important Principles

- No LLM required — rule-based intent parser handles 90%+ of queries
- Keep plugin lightweight — no jQuery, no heavy dependencies
- Widget JS must load async — never blocks page render
- Never block WooCommerce admin requests (all sync calls are `'blocking' => false`)
- Multi-tenant: every Qdrant query MUST include `tenant_id` filter
- Redis cache TTL = 600 seconds (10 minutes)
- Follow WordPress Coding Standards in PHP
- Prefix all PHP functions/classes with `SmartSearch_`
- Use prepared SQL queries — never raw `$wpdb->query()` with unescaped input
- Sanitize/escape all outputs in PHP
- Use nonce verification on all Lite REST endpoints

---

## Actual File Structure

### Lite Plugin (`smartsearch-lite/`)

```
smartsearch-lite/
├── smartsearch-lite.php         Singleton bootstrap (SmartSearch_AI class)
│                                Creates 3 tables on activation, seeds synonyms,
│                                registers REST routes for /search and /suggestions,
│                                registers 'weekly' cron schedule via add_cron_schedules(),
│                                schedules smartsearch_license_periodic_check on activation
├── includes/
│   ├── functions.php            smartsearch_lite_get_quick_chips() helper
│   ├── class-rest-security.php  Nonce verification + sliding-window rate limit (transients)
│   ├── class-license.php        License activate / verify / deactivate + weekly cron recheck
│   │                            Five WP options: key, status, expires, plan, last_check
│   ├── class-parser.php         Rule-based intent parser
│   ├── class-search.php         Search engine (scoring, boosts, fallbacks)
│   ├── class-indexer.php        MySQL index builder (handles simple + variable products)
│   ├── class-admin.php          Admin: settings, analytics, synonyms, AJAX rebuild
│   ├── class-widget.php         Widget injection + wp_localize_script
│   ├── class-tracker.php        POST /wp-json/smartsearch/v1/track REST endpoint
│   ├── class-shop-search.php    pre_get_posts hook for theme search box
│   └── view-pro-upgrade.php     License UI (active/inactive states) + Pro upsell page
└── assets/
    ├── css/admin.css, css/widget.css
    └── js/admin.js, js/widget.js  (widget.js is vanilla JS, XSS-safe via textContent)
```

### Premium WordPress Plugin (`smartsearch-ai/wordpress-plugin/smartsearch-ai/`)

```
smartsearch-ai.php               SMARTSEARCH_API_URL constant — must be changed before deploy
                                 Shows admin_notices error if URL still contains 'yourserver.com'
includes/
├── class-license.php            Optional license check (only if SMARTSEARCH_LICENSE_API_URL const defined)
├── class-api.php                Backend API HTTP wrapper (wp_remote_post/get)
├── class-admin.php              Settings: API key, test connection, sync, analytics
├── class-sync.php               Full batch sync to /v1/products/sync/batch (100/request)
├── class-webhooks.php           woocommerce_new/update/before_delete_post hooks
├── class-widget.php             Widget injection, A/B testing, wp_localize_script
├── class-tracker.php            Sends events to backend /v1/track
└── class-shop-search.php        pre_get_posts → SmartSearch ranking for theme search
admin/
├── settings-page.php
└── analytics-page.php
assets/js/widget.js              Same as smartsearch-ai/widget/dist/widget.min.js (copy manually)
```

### Python Backend (`smartsearch-ai/backend/`)

```
docker-compose.yml               Health-checked compose (postgres, redis, qdrant, api)
Dockerfile
requirements.txt
app/
├── main.py                      FastAPI app; lifespan: DB tables + embedding model preload
├── config.py                    Pydantic settings; cors_origins is a str (parse in main.py)
├── database.py                  SQLAlchemy engine + get_db dependency
├── models.py                    Tenant, AnalyticsEvent, SyncLog
├── routers/
│   ├── search.py                POST /v1/search — full pipeline with cache
│   ├── products.py              Upsert, sync/batch (max 100), delete, count
│   ├── tracking.py              POST /v1/track
│   └── admin.py                 Tenant CRUD + usage reset (X-Admin-Key required)
├── services/
│   ├── intent_parser.py         Rule-based parser — singleton `intent_parser`
│   ├── embedding.py             SentenceTransformer singleton `embedding_service`
│   ├── vector_search.py         Qdrant lazy-init singleton `vector_search`
│   └── cache.py                 Redis cache singleton `cache_service`
└── utils/
    └── auth.py                  get_tenant → check_rate_limit → check_burst_limit chain
tests/
└── test_intent_parser.py
```

---

## Database Schema

### Lite (MySQL, created by `create_tables()` on activation)

**`wp_smartsearch_index`** — product term index
- `product_id BIGINT` — WooCommerce product/variation ID
- `term VARCHAR(100)` — tokenized word (lowercase)
- `term_type VARCHAR(20)` — name|sku|category|tag|attribute|description|content
- `weight FLOAT` — name=3.0, sku=2.5, category=2.0, attribute=1.8, tag=1.5, short_desc=0.8, content=0.5
- UNIQUE KEY on (product_id, term, term_type)

**`wp_smartsearch_synonyms`** — bidirectional synonym pairs
- Pre-seeded with 40+ pairs (English/Hindi/Gujarati colors, occasions, categories)
- Admin can add/delete via SmartSearch → Synonyms

**`wp_smartsearch_events`** — analytics
- event_type: search|click|add_to_cart|widget_open|widget_close
- session_id, product_id, query, results_count, created_at

### Premium (PostgreSQL, created by SQLAlchemy `create_all`)

**`tenants`** — one row per WooCommerce store
- api_key (sk_live_... prefix, 48 hex chars), store_url, store_name
- plan: starter(1000/mo)|pro(5000/mo)|agency(25000/mo)
- queries_this_month, product_count, last_sync_at

**`analytics_events`** — per-event tracking
- tenant_id (indexed), event_type, session_id, product_id, query, page_url, position, duration_seconds

**`sync_logs`** — product sync history
- tenant_id, status (success|partial|error), products_synced, products_failed

---

## Key Classes and Their Responsibilities

### Lite PHP Classes

**`SmartSearch_License`** (`class-license.php`)
- `activate($key)` → remote POST with `action=activate`; on success writes key/status/expiry/plan/last_check
- `verify()` → remote POST with `action=verify` (never counts as a seat activation); returns `true` (confirmed), `false` (hard rejected), or `null` (server unreachable/5xx)
- `deactivate()` → non-blocking remote call, clears status/expiry/plan locally; keeps key so field re-populates
- `periodic_recheck()` → hooked to weekly cron `smartsearch_license_periodic_check`; calls `verify()`, applies 3-day offline grace on `null`, marks invalid immediately on `false`
- `is_active()` → static; reads stored `smartsearch_license_status` only — grace logic lives in `periodic_recheck()`
- `masked_key()` → static; shows last 4 chars, rest replaced with `•`
- Five stored options: `smartsearch_license_key`, `smartsearch_license_status`, `smartsearch_license_expires`, `smartsearch_license_plan`, `smartsearch_license_last_check`
- Filterable: `smartsearch_license_verify_url`, `smartsearch_license_grace_days` (int, default 3), `smartsearch_test_license_key` (set to `''` before production)

**`SmartSearch_Parser`** (`class-parser.php`)
- `parse($query)` → returns array with price_min, price_max, colors, occasions, gender, keywords
- Handles English, Hindi (lal=red, shaadi=wedding), Gujarati (nilu=blue, kalo=black)
- 9 price patterns including "under 1500", "1000 se kam", "500-1500" ranges

**`SmartSearch_Search`** (`class-search.php`)
- `search($query, $limit)` → array with products, total, parsed
- Expands keywords via synonym DB, typo-tolerance (Levenshtein=1 on synonym table), plural variants
- Two fallback layers: SQL LIKE on post_title/excerpt, then latest products
- Respects `woocommerce_hide_out_of_stock_items` and catalog visibility

**`SmartSearch_Indexer`** (`class-indexer.php`)
- `build_full_index()` — paginates through all products (50/page), TRUNCATE + rebuild
- `index_product($id)` — handles simple, variable (loops variations), variation types
- Variable product indexing: indexes each variation with parent's categories/tags + variation attributes
- Auto-triggered by `woocommerce_new_product`, `woocommerce_update_product`, `woocommerce_save_product_variation`

**`SmartSearch_REST_Security`** (`class-rest-security.php`)
- `permission_with_nonce_and_ratelimit($request, $bucket)` — used as `permission_callback` on REST routes
- Bucket 'search': 45/min/IP. Bucket 'track': 120/min/IP
- Rate limit via WP transients (sliding window)
- X-Forwarded-For only trusted if `smartsearch_lite_trust_x_forwarded_for` filter returns true

**`SmartSearch_Shop_Search`** (`class-shop-search.php`)
- Hooks `pre_get_posts` at priority 50 for product search queries
- Replaces WP native LIKE search with SmartSearch's ranked `post__in`
- Default cap: 300 results (filterable via `smartsearch_shop_max_results`)
- Only runs if `smartsearch_shop_search_integration` option is '1'

### Python Services

**`IntentParser`** (`intent_parser.py`)
- `parse(query)` → `ParsedIntent` dataclass
- `cleaned_query` field: original query minus price patterns and filler words — used for embedding
- Singleton: `intent_parser = IntentParser()`

**`EmbeddingService`** (`embedding.py`)
- Uses `paraphrase-multilingual-MiniLM-L12-v2` — 384 dimensions, supports Hindi/Gujarati
- `embed_product(product)` — concatenates name + desc + short_desc + categories + tags + attributes
- `embed_text(text)` — for query embedding
- Singleton, loaded at FastAPI startup via lifespan

**`VectorSearchService`** (`vector_search.py`)
- **Lazy init** — Qdrant client created on first method call, not at import time
- `_connect()` → creates client + calls `_ensure_collection()` once
- UUID5 for point IDs: deterministic from `f"{tenant_id}_{product_id}"`
- tenant_id filter on EVERY search query — critical for multi-tenancy
- Singleton: `vector_search = VectorSearchService()`

**`CacheService`** (`cache.py`)
- Cache key = `search:{tenant_id}:{MD5(query|limit|offset|in_stock_only)}`
- `invalidate_tenant(tenant_id)` — called after any product sync
- Singleton: `cache_service = CacheService()`

**Auth chain** (`utils/auth.py`)
- `get_tenant` (API key lookup) → `check_rate_limit` (monthly quota) → `check_burst_limit` (Redis/min)
- Burst limit fails open if Redis is down — search still works

---

## API Endpoints (Premium Backend)

All under `/v1/`. Auth via `X-API-Key` header.

```
POST /v1/search              { query, limit=8, offset=0, in_stock_only=true }
POST /v1/products/upsert     { id, name, price, description, categories, tags, attributes, ... }
POST /v1/products/sync/batch { products: [...] }  max 100 per request
DELETE /v1/products/{id}
GET  /v1/products/count
POST /v1/track               { event, session_id, product_id, query, ... }
POST /v1/admin/tenants       X-Admin-Key required
GET  /v1/admin/tenants       X-Admin-Key required
POST /v1/admin/tenants/{id}/reset-usage
POST /v1/admin/reset-all-usage
GET  /health                 (no auth)
GET  /v1/health              (no auth — WordPress plugin Test Connection uses this)
```

Search response includes `has_more: bool` — fetches limit+1 to detect next page without a count query.

---

## Lite REST Endpoints

```
POST /wp-json/smartsearch/v1/search        { query, limit }   — nonce required
GET  /wp-json/smartsearch/v1/suggestions   ?q=...             — nonce required
POST /wp-json/smartsearch/v1/track         { event, session_id, product_id, query, results_count }
```

---

## Security Model

| Concern | Lite | Premium |
|---|---|---|
| REST auth | WP nonce (`wp_rest`) | `X-API-Key` in DB |
| Rate limiting | WP transient (45 search/min, 120 track/min per IP) | Monthly quota + Redis burst (120/min/tenant) |
| Admin API | Not applicable | `X-Admin-Key` header (503 if not configured) |
| SQL injection | `$wpdb->prepare()` everywhere | SQLAlchemy ORM |
| XSS in widget | DOM `textContent` for escaping | Same |
| CORS | WordPress nonce handles this | `CORS_ORIGINS` env var (default `*` — restrict in prod) |

---

## CORS Configuration (Premium)

`config.py` stores `cors_origins` as a `str` (default `"*"`).
`main.py` parses it: `"*"` → `["*"]`, else split on comma.

**Production:** set `CORS_ORIGINS=https://your-store.com,https://www.your-store.com` in docker-compose env or `.env`.

---

## Backend Rules

- Use FastAPI routers — never put business logic in `main.py`
- Embedding logic is in `services/embedding.py` — never import `SentenceTransformer` in routes
- Qdrant filters MUST always include `tenant_id` — this is the multi-tenancy boundary
- Redis cache TTL = 600 seconds (10 minutes) — defined in `config.py` as `cache_ttl_seconds`
- All services are singletons instantiated at module level (except VectorSearch which lazy-inits)
- APIs are stateless — no session state between requests

---

## Search Flow (Premium)

1. `X-API-Key` header → validate tenant, check monthly quota, check Redis burst bucket
2. Check Redis cache (`search:{tenant_id}:{MD5(query|limit|offset|in_stock_only)}`)
3. If miss: parse intent → strip price/fillers → embed `cleaned_query`
4. Qdrant search with `tenant_id + in_stock + price range` filters, fetch `limit+1` for `has_more`
5. Rerank: +0.1 boost if color match, +0.1 if category match (capped at 1.0)
6. Cache result, increment `tenant.queries_this_month`, return JSON

---

## Performance Rules

- Widget JS bundle must stay under 30KB gzipped
- Use lazy loading for product images (`loading="lazy"`)
- All product sync from WP to backend: `'blocking' => false` (non-blocking HTTP)
- Backend sync uses batches of 100 products per POST to `/v1/products/sync/batch`
- Qdrant collection uses cosine distance, 384 dimensions (matches model output)

---

## What Is NOT Implemented (by design or deferred)

| Feature | Status | Notes |
|---|---|---|
| Inline widget position | Not implemented | Only bottom-left and bottom-right |
| A/B testing | Lite: not implemented (Pro only) | Premium has it |
| Translation (.pot files) | Not created | Text Domain declared but no strings extracted |
| Elasticsearch alternative | Not planned | Qdrant only |
| LLM fallback | Not implemented | Spec lists it as future; rule-based parser handles 90%+ |
| Voice search | Not implemented | Future feature |
| Analytics dashboard (separate web app) | Not implemented | WP admin pages used for MVP |
| `Author: Your Name` placeholder | Not replaced | Update before publishing to marketplace |
| Plugin URI placeholder | Not replaced | Update `yoursite.com` before CodeCanyon submission |

---

## Deployment Checklist

### Lite
- [ ] Replace `Author: Your Name` and `Plugin URI` in `smartsearch-lite/smartsearch-lite.php`
- [ ] Remove or blank the `smartsearch_test_license_key` filter default before publishing
- [ ] Test on a real WooCommerce install with products
- [ ] Verify widget appears and returns results
- [ ] Confirm theme search integration works (enable in settings)
- [ ] Verify weekly cron fires: activate plugin, confirm `smartsearch_license_periodic_check` is scheduled in WP cron viewer

### Premium Backend
- [ ] Change `ADMIN_SECRET_KEY` in `docker-compose.yml` from `change-me-before-production`
- [ ] Set `CORS_ORIGINS` to your store domain in `docker-compose.yml`
- [ ] Use HTTPS in production (put API behind nginx/Cloudflare with SSL)
- [ ] Set up monthly cron to call `POST /v1/admin/reset-all-usage`
- [ ] Monitor Qdrant storage volume as catalog grows

### Premium WordPress Plugin
- [ ] Set `SMARTSEARCH_API_URL` in `smartsearch-ai.php` to real server URL (must end with `/v1/`)
- [ ] Replace `Author: Your Name` placeholder
- [ ] Confirm admin notice disappears after URL is set correctly

---

## Future Features (from product roadmap)

- AI reranking (LLM optional upgrade)
- Product recommendations
- Multi-language intent parser
- Voice search
- Standalone analytics dashboard
- LLM fallback (Groq/Gemini Flash free tier)

---

## Important Notes

- This project is **multi-tenant**. Every Qdrant query MUST include `tenant_id` filter. Never query without it.
- Do not introduce expensive AI dependencies unless optional. Primary search must work without LLM APIs.
- The Lite plugin is the freemium driver — keep it functional and fast.
- The Python backend uses `paraphrase-multilingual-MiniLM-L12-v2` (NOT `all-MiniLM-L6-v2`) because Indian stores need Hindi/Gujarati support.
- `VectorSearchService` uses lazy initialization — the Qdrant connection is made on first API call, not at import time. This prevents startup crashes when Qdrant container is still initializing.
- **License recheck cron must use `verify()` (action=verify), never `activate()` (action=activate).** Sending activate on every weekly cron would consume activation slots on the server and appear as new installations.
- **WordPress does not ship a `weekly` cron interval.** The `add_cron_schedules()` method in `SmartSearch_AI` registers it. If this filter is missing, the `smartsearch_license_periodic_check` event is silently never scheduled.
- **Offline grace window is 3 days by default** (`smartsearch_license_grace_days` filter). Grace applies only when the server is unreachable — hard rejections from the server disable Pro features immediately regardless of the grace window.
