# License → Pro Mode Flow

## Overview

The Lite plugin runs keyword search by default and is fully functional with no license. Entering a valid Pro license key + backend credentials switches the widget to semantic Pro mode. No separate plugin installation is required for this upgrade path.

---

## Flow

### 1. User enters license key
**Page:** SmartSearch → SmartSearch AI (admin submenu)
**File:** `smartsearch-lite/includes/view-pro-upgrade.php`

Admin JS fires → `wp_ajax_smartsearch_activate_license`

---

### 2. Remote activation
**File:** `smartsearch-lite/includes/class-license.php` → `activate()`

```
WordPress  →  POST https://plugatiq.com/wp-json/smartsearch-license/v1/validate
              body: license_key, site_url, action=activate, plugin, version
```

On success, five WP options are written:

| Option | Value |
|---|---|
| `smartsearch_license_key` | raw key (kept after deactivation so field re-populates) |
| `smartsearch_license_status` | `"active"` |
| `smartsearch_license_expires` | expiry date from server |
| `smartsearch_license_plan` | plan name from server |
| `smartsearch_license_last_check` | `time()` — seeds the offline grace window |

On failure → status set to `"invalid"`, error message displayed on page.

---

### 3. Settings page unlocks
**File:** `smartsearch-lite/includes/class-admin.php`

`SmartSearch_License::is_active()` returns `true`. Two things change:
- Header badge: grey **"Lite"** → green **"Pro Active"**
- Upsell card replaced by **Pro API Settings** card (Backend URL + API Key fields)

---

### 4. Admin enters backend credentials
In Settings, admin fills in:
- **Backend API URL** → saved as `smartsearch_pro_api_url`
- **API Key** (tenant `sk_live_...` key) → saved as `smartsearch_pro_api_key`
- **Test Connection** → `GET {api_url}health` with `X-API-Key` header
- **Sync Products Now** → batches all products to `POST {api_url}products/sync/batch` (100/request)

---

### 5. Widget switches mode
**File:** `smartsearch-lite/includes/class-widget.php`

Every page load evaluates:

```php
$use_pro = SmartSearch_License::is_active()
           && ! empty( $pro_url )
           && ! empty( $pro_key );
```

All three must be true. Result passed to JS:

```js
// Pro mode
{ mode: 'pro', apiUrl: 'https://...', apiKey: 'sk_live_...' }

// Lite mode (any gate fails → silent fallback)
{ mode: 'lite', restUrl: '/wp-json/smartsearch/v1/', nonce: '...' }
```

---

### 6. Widget JS routes the search call
**File:** `smartsearch-lite/assets/js/widget.js`

```js
const isPro = config.mode === 'pro';
const url   = isPro ? config.apiUrl + 'search'   // FastAPI backend
                    : config.restUrl + 'search';  // Local WP REST

headers = isPro
    ? { 'X-API-Key': config.apiKey }
    : { 'X-WP-Nonce': config.nonce }
```

Tracking events (clicks, opens, add-to-cart) follow the same fork — Pro sends to `{apiUrl}track`, Lite sends to `{restUrl}track`.

---

### 7. Weekly license recheck (anti-piracy)
**Files:** `smartsearch-lite/smartsearch-lite.php`, `smartsearch-lite/includes/class-license.php`

#### Cron scheduling

`add_cron_schedules()` in the main class registers the `weekly` interval (WordPress core only ships `hourly`, `twicedaily`, `daily`). The event `smartsearch_license_periodic_check` is scheduled on plugin activation and cleared on deactivation.

#### Recheck method: `verify()` not `activate()`

The cron calls `verify()`, which posts `action=verify` to the license server. This is a **read-only** check — the server must never count it as a new seat activation. Contrast with `activate()` (posted on manual key entry) which uses `action=activate` and may consume an activation slot.

`verify()` returns a nullable bool:
- `true` → server confirmed valid; updates status, expiry, plan, last_check timestamp
- `false` → server explicitly rejected; marks status `invalid` immediately (no grace)
- `null` → server unreachable or 5xx; caller (`periodic_recheck`) applies the grace window

#### Offline grace window

```
periodic_recheck() receives null from verify()
      │
      ├─ last_check timestamp exists AND (now - last_check) < grace_secs
      │     → leave status unchanged, return silently
      │
      └─ grace expired (or no prior successful check)
            → update status to "invalid"
            → widget reverts to Lite mode on next page load
```

Default grace: **3 days** (`smartsearch_license_grace_days` filter, returns int days).

A hard rejection from the server (`false`) bypasses the grace check entirely — a revoked or expired license disables Pro features immediately.

---

## The 3-condition gate

```
license_status = "active"
AND smartsearch_pro_api_url is set
AND smartsearch_pro_api_key is set
→  widget uses FastAPI (semantic search)

Any one missing → falls back to local keyword search silently
```

---

## Customisation filters

| Filter | Default | Purpose |
|---|---|---|
| `smartsearch_license_verify_url` | `https://plugatiq.com/wp-json/smartsearch-license/v1/validate` | Override license server endpoint |
| `smartsearch_license_grace_days` | `3` | Offline grace window in days |
| `smartsearch_test_license_key` | `TEST-SMARTSEARCH-PRO-2026` | Dev bypass key — set to `''` before production |
| `smartsearch_pro_upgrade_url` | `'#'` | CTA URL on the upgrade page |

---

## Note on the Pro WordPress Plugin

`smartsearch-ai/wordpress-plugin/` is a **standalone replacement** for the Lite plugin — not an add-on. It ships as the paid download and adds A/B testing, richer webhooks, and a more complete admin UI. The Lite plugin already contains everything required to run in Pro mode via license key: license check, API settings, widget switching, and product sync. The Pro plugin adds a second, independent `SmartSearch_License` class with HMAC signature verification and its own 3-day grace period for deployments that define `SMARTSEARCH_LICENSE_API_URL`.
