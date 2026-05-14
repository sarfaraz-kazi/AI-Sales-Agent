# License → Pro Mode Flow

## Overview

The Lite plugin runs keyword search by default. Entering a valid license key + backend credentials switches the widget to semantic Pro mode — no separate plugin needed.

---

## Flow

### 1. User enters license key
**Page:** SmartSearch → SmartSearch AI (admin submenu)
**File:** `smartsearch-lite/includes/view-pro-upgrade.php`

Admin JS fires → `wp_ajax_smartsearch_activate_license`

---

### 2. Remote verification
**File:** `smartsearch-lite/includes/class-license.php` → `activate()`

```
WordPress  →  POST https://plugatiq.com/wp-json/smartsearch-license/v1/validate
              body: license_key, site_url, action=activate
```

On success, four WP options are written:

| Option | Value |
|---|---|
| `smartsearch_license_key` | raw key |
| `smartsearch_license_status` | `"active"` |
| `smartsearch_license_expires` | expiry date |
| `smartsearch_license_plan` | plan name |

On failure → status set to `"invalid"`, error shown on page.

---

### 3. Settings page unlocks
**File:** `smartsearch-lite/includes/class-admin.php`

`SmartSearch_License::is_active()` returns `true`. Two things change:
- Header badge: grey "Lite" → green **"Pro Active"**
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

// Lite mode (fallback)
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

### 7. Weekly license recheck
**File:** `smartsearch-lite/smartsearch-lite.php`

A weekly WP-Cron job (`smartsearch_license_periodic_check`) silently re-calls `activate()`. If the server rejects the key, status flips to `"invalid"` and the widget reverts to Lite mode on the next page load automatically.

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

## Note on the Pro WordPress Plugin

`smartsearch-ai/wordpress-plugin/` is a **standalone replacement** for the Lite plugin — not an add-on. It ships on CodeCanyon as the paid download and adds A/B testing, richer webhooks, and a more complete admin UI. The Lite plugin already contains everything required to run in Pro mode (license check, API settings, widget switching, product sync).
