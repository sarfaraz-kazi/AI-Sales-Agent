# SmartSearch — Complete setup guide (Lite + Premium)

This document explains **how to run** both products from this repository:

| Product | What it is | What you run |
|--------|------------|--------------|
| **SmartSearch AI Lite** | Free / trial — smart **keyword** search (MySQL index + synonyms), no external server | WordPress only |
| **SmartSearch AI Premium** | Paid — **semantic** search via your **Python (FastAPI)** API, Qdrant, Redis, PostgreSQL | WordPress **+** backend stack |

---

## Prerequisites

### For Lite only
- **WordPress 6+**, **PHP 8.0+**, **WooCommerce 7+**
- A server or local stack that can run WordPress (XAMPP, LocalWP, Docker WP, etc.)

### For Premium (full stack)
- Everything above, **plus**:
- **Docker** and **Docker Compose** (recommended), **or** manual installs of:
  - **Python 3.11+**
  - **PostgreSQL 15+**
  - **Redis 7+**
  - **Qdrant** (vector DB)
- **~4 GB RAM** minimum on the machine running embeddings + Qdrant (more for large catalogs)

---

# Part A — SmartSearch AI Lite

Lite lives in the folder: **`smartsearch-ai-lite/`**

## A1. Install the plugin in WordPress

1. Copy the entire **`smartsearch-ai-lite`** directory into your WordPress plugins folder:
   - Path: `wp-content/plugins/smartsearch-ai-lite/`
   - After copy you should have: `wp-content/plugins/smartsearch-ai-lite/smartsearch-ai.php`

2. In **WordPress Admin → Plugins**, activate **“SmartSearch AI Lite for WooCommerce”**.

3. Ensure **WooCommerce** is installed and active (required).

## A2. First-time index

- On activation, a **single** full index is scheduled (~60 seconds after activation).
- You can also rebuild from **SmartSearch → Settings → Rebuild Search Index**.

The plugin builds a **MySQL table** (`wp_smartsearch_index`) of product terms (name, SKU, categories, tags, attributes, descriptions). **Variable products** are indexed **per variation**.

## A3. Configure the widget

Go to **SmartSearch → Settings**:

- Enable/disable widget, position, color, title, placeholder, mobile visibility.
- **Theme product search**: enable *“Use SmartSearch ranking for the main WooCommerce product search”* so the **store search box** uses the same ranking as the widget (requires searches with `post_type=product`).

## A4. REST API (widget + security)

The storefront widget calls:

- `POST /wp-json/smartsearch/v1/search` — requires **`X-WP-Nonce`** (`wp_rest`) and is **rate-limited per IP**.
- `GET /wp-json/smartsearch/v1/suggestions?q=...` — optional query suggestions (same nonce header as other REST calls from JS).

No separate Python service is used for Lite.

## A5. Verify Lite

1. Open the storefront; confirm the **floating search** appears (if enabled).
2. Run a query like **“red saree under 1500”** in the widget.
3. Use the theme’s **product search** (with product post type) and confirm ordering matches smart ranking if theme integration is on.

---

# Part B — SmartSearch AI Premium

Premium has **two parts**:

1. **WordPress plugin** — `smartsearch-ai/wordpress-plugin/smartsearch-ai/`
2. **Python backend** — `smartsearch-ai/backend/` (FastAPI + sentence-transformers + Qdrant + Redis + PostgreSQL)

```
Customer browser
      │
      ▼
WordPress (WooCommerce) ──► Premium plugin (widget, sync, REST proxy N/A)
      │                              │
      │                              ├── Sync products ──► POST /v1/products/...
      │                              └── Widget search ──► POST /v1/search
      ▼
Your FastAPI server ──► Redis (cache) + Qdrant (vectors) + PostgreSQL (tenants, analytics)
```

## B1. Backend layout (what the Python app is)

- **`smartsearch-ai/backend/app/main.py`** — FastAPI app, CORS, `/health`, `/v1/health`, middleware logging.
- **`smartsearch-ai/backend/app/routers/search.py`** — `POST /v1/search` (intent, embedding, vector search, cache).
- **`smartsearch-ai/backend/app/routers/products.py`** — upsert, batch sync, delete, count.
- **`smartsearch-ai/backend/app/routers/tracking.py`** — analytics events.
- **`smartsearch-ai/backend/app/routers/admin.py`** — create tenants (requires **`X-Admin-Key`** = `ADMIN_SECRET_KEY`).
- **Docker Compose** — starts **api**, **postgres**, **redis**, **qdrant**.

## B2. Run Premium backend with Docker (recommended)

### Step 1 — Open a terminal on your machine

```bash
cd /path/to/AI-Sales-Agent/smartsearch-ai/backend
```

(Replace `/path/to/AI-Sales-Agent` with your actual clone path.)

### Step 2 — (Optional) Create a `.env` file

Docker Compose injects env vars in `docker-compose.yml`. For **local overrides**, you can add `.env` in the same folder; `pydantic-settings` loads it for the app when variables are passed through Compose.

Important variables (see also **B5**):

| Variable | Purpose |
|----------|---------|
| `DATABASE_URL` | PostgreSQL connection string |
| `REDIS_URL` | Redis URL for caching + burst limits |
| `QDRANT_HOST` / `QDRANT_PORT` | Qdrant server |
| `ADMIN_SECRET_KEY` | Secret for `POST /v1/admin/*` (tenant creation) |
| `LOG_LEVEL` | e.g. `INFO` |
| `BURST_QUERIES_PER_MINUTE` | Short-term throttle per tenant |

### Step 3 — Start all services

```bash
docker compose up -d --build
```

Wait until containers are healthy (first start downloads images and the embedding model — can take several minutes).

### Step 4 — Confirm API is up

```bash
curl -s http://localhost:8000/health
curl -s http://localhost:8000/v1/health
```

You should see JSON like `{"status":"healthy","version":"1.0.0"}`.

### Step 5 — Create a tenant (store) and get an API key

**You must use the same admin key as in Compose** (`ADMIN_SECRET_KEY`). In the default `docker-compose.yml` it is:

`change-me-before-production`

**Change this in production** and keep it secret.

```bash
curl -s -X POST "http://localhost:8000/v1/admin/tenants" \
  -H "Content-Type: application/json" \
  -H "X-Admin-Key: change-me-before-production" \
  -d '{
    "store_url": "https://your-real-store.test",
    "store_name": "My Woo Store",
    "plan": "starter"
  }'
```

Response includes **`api_key`** (e.g. `sk_live_...`). **Save it** — this is what you paste into WordPress.

### Step 6 — Expose the API to WordPress

- **Local WordPress on same PC:** API URL is often `http://localhost:8000/v1/` or `http://127.0.0.1:8000/v1/`.
- **WordPress on another host:** use your server’s public URL or tunnel (ngrok, Cloudflare Tunnel) and **HTTPS** in production.

The plugin constant **`SMARTSEARCH_API_URL`** must end with **`/v1/`**.

## B3. Install the Premium WordPress plugin

1. Copy **`smartsearch-ai/wordpress-plugin/smartsearch-ai`** to:

   `wp-content/plugins/smartsearch-ai/`

2. Edit **`smartsearch-ai.php`** and set:

   ```php
   define('SMARTSEARCH_API_URL', 'http://YOUR-API-HOST:8000/v1/');
   ```

   Use **HTTPS** and your real hostname in production.

3. **Activate** the plugin in WordPress (WooCommerce must be active).

4. Go to **SmartSearch AI → Settings**:
   - Paste the **API key** from B2 Step 5.
   - **Test Connection** (uses `/v1/health`).
   - **Sync All Products Now** (sends products to `/v1/products/sync/batch` and indexes vectors).
   - Optionally enable **Theme product search** (uses same API for the WooCommerce search results page).

## B4. Widget JavaScript

The plugin loads:

`wp-content/plugins/smartsearch-ai/assets/js/widget.js`

Source of truth in the repo is also:

`smartsearch-ai/widget/src/widget.js`

If you change the source file, copy it to `assets/js/widget.js` (or rebuild/minify if you prefer).

## B5. Premium — run Python without Docker (advanced)

Use this if you manage Postgres, Redis, and Qdrant yourself.

```bash
cd smartsearch-ai/backend
python3 -m venv .venv
source .venv/bin/activate   # Windows: .venv\Scripts\activate
pip install -r requirements.txt
```

Create `.env` in `backend/`:

```env
DATABASE_URL=postgresql://smartsearch:password@localhost:5432/smartsearch
REDIS_URL=redis://localhost:6379/0
QDRANT_HOST=localhost
QDRANT_PORT=6333
ADMIN_SECRET_KEY=your-long-random-secret
LOG_LEVEL=INFO
BURST_QUERIES_PER_MINUTE=120
```

Ensure PostgreSQL has database `smartsearch` and user/password matching `DATABASE_URL`.

Start Qdrant (example):

```bash
docker run -d --name qdrant -p 6333:6333 qdrant/qdrant:latest
```

Start Redis and Postgres similarly (or use local installs).

Run the API:

```bash
cd smartsearch-ai/backend
source .venv/bin/activate
uvicorn app.main:app --host 0.0.0.0 --port 8000 --reload
```

API docs: **http://localhost:8000/docs**

## B6. Optional — licensing server (Premium)

If you sell licenses centrally:

1. Define in `wp-config.php` (or plugin bootstrap):

   ```php
   define('SMARTSEARCH_LICENSE_API_URL', 'https://license.yoursite.com/v1/validate');
   define('SMARTSEARCH_LICENSE_HMAC_SECRET', 'shared-secret-with-your-license-app');
   ```

2. Your license server should return JSON like:

   `{"valid": true, "expires_at": "2026-12-31", "signature": "<hmac>"}`

   Signature: `hash_hmac('sha256', (valid?'1':'0').'|'.$expires_at.'|'.home_url('/'), SECRET)` on the server.

If **`SMARTSEARCH_LICENSE_API_URL`** is **not** set, the plugin behaves as **self-hosted / no remote license check** (full features as long as API key works).

## B7. Monthly query reset (Premium SaaS)

Tenant usage is stored in PostgreSQL (`queries_this_month`). Reset monthly via your automation calling:

`POST /v1/admin/reset-all-usage` with header `X-Admin-Key: <ADMIN_SECRET_KEY>`.

(Or reset per tenant: `/v1/admin/tenants/{id}/reset-usage`.)

## B8. Verify Premium

1. `curl` health endpoints (B2 Step 4).
2. WordPress: **Test Connection** succeeds.
3. **Sync** finishes; product count > 0 in settings.
4. Storefront: open widget, search **“mobile under 5000”** (or similar).
5. Check **SmartSearch AI → Analytics** (if events reach the API).

---

# Part C — Development tests (optional)

### Python unit tests (intent parser)

```bash
cd smartsearch-ai/backend
pip install -r requirements-dev.txt
PYTHONPATH=. pytest tests/ -q
```

### Code quality (optional)

- **PHPCS / PHPStan** configs live in the repo root: `phpcs.xml.dist`, `phpstan.neon.dist` (install tooling separately).

---

# Part D — Troubleshooting

| Issue | What to check |
|--------|----------------|
| Premium **Test Connection** fails | `SMARTSEARCH_API_URL` must end with `/v1/`; `/v1/health` reachable from the **WordPress server** (firewall, HTTPS, wrong host). |
| **401** on search | API key wrong or tenant inactive in DB. |
| **429** on search | Monthly quota or **burst** limit; Redis must be up for burst (if Redis fails, burst check may fail open — still monitor). |
| **Empty search results** | Run sync; check Qdrant has points; check `in_stock` filters match your catalog. |
| **Embedding / slow first request** | First run downloads the sentence-transformers model; allow time and disk. |
| Lite **REST 403** | Nonce missing or expired — refresh page; widget must load `wp_rest` nonce from `wp_localize_script`. |
| **Theme search** unchanged | Integration disabled in settings, or search form does not use **`post_type=product`**. |

---

# Quick reference — folder map

```
AI-Sales-Agent/
├── SMARTSEARCH_COMPLETE_SETUP.md    ← this file
├── smartsearch-ai-lite/             ← Lite plugin (copy to wp-content/plugins/)
├── smartsearch-ai/
│   ├── backend/                     ← Python FastAPI (docker compose here)
│   ├── wordpress-plugin/smartsearch-ai/   ← Premium plugin
│   └── widget/src/widget.js         ← Widget source (copy to plugin assets/js/)
```

---

*After deployment, change all default passwords, `ADMIN_SECRET_KEY`, and database credentials. Do not commit real secrets to git.*
