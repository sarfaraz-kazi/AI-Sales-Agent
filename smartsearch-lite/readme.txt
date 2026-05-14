=== SmartSearch Lite for WooCommerce ===
Contributors: plugatiq
Tags: woocommerce, search, product search, smart search, synonym search
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

On-store smart product search for WooCommerce — keyword index, synonym expansion, and a floating AI-style chat widget. No external API required.

== Description ==

SmartSearch Lite adds a floating search widget to your WooCommerce store. It builds a private search index directly in your database so every search stays on your server — no external API key, no third-party data sharing.

**Key features:**

* Floating search widget (bottom-left or bottom-right)
* Weighted keyword scoring: product name, SKU, categories, tags, attributes, description
* Synonym expansion — search "red" and also match "lal", "maroon", "crimson"
* Multi-language synonym table pre-seeded with English, Hindi, and Gujarati terms
* Typo tolerance via Levenshtein distance on the synonym table
* Quick-chip suggestion buttons configurable per store
* Theme search-box integration via `pre_get_posts` (optional)
* Analytics: tracks searches, clicks, and add-to-cart events (last 100 events in Lite; unlimited with Pro)
* Per-IP rate limiting via WordPress transients
* No jQuery dependency — pure vanilla JavaScript widget
* HPOS (High-Performance Order Storage) compatible

**Lite limits vs Pro:**

| Feature | Lite (free) | Pro (license) |
|---|---|---|
| Search engine | Keyword index + synonyms | Vector embeddings (Qdrant) |
| Analytics records | Last 100 events only | Unlimited records + CSV export |
| Synonym pairs | Up to 50 custom pairs | Unlimited |
| A/B testing | Not available | Included |
| Product sync | Local MySQL index | Cloud sync + webhooks |

**Upgrade to SmartSearch AI Pro**

Unlock semantic vector search (powered by sentence-transformers and Qdrant), real-time product sync, A/B testing, and multi-language AI intent parsing with the SmartSearch AI Pro add-on from [plugatiq.com](https://plugatiq.com).

== Installation ==

1. Upload the `smartsearch-lite` folder to the `/wp-content/plugins/` directory, or install through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Go to **SmartSearch → Settings** and configure the widget appearance.
4. Click **Rebuild Search Index** to index your products.
5. Visit your store — the floating search button will appear.

== Frequently Asked Questions ==

= Does this require an API key or external service? =

No. The Lite version is entirely self-hosted. All search happens in your own WordPress database. No data leaves your server.

= Does it work with variable products? =

Yes. Each variation is indexed individually with its own attributes (color, size, etc.) plus the parent product's categories and tags.

= How do I add custom synonyms? =

Go to **SmartSearch → Synonyms**. Each pair you add is bidirectional — adding "dress → frock" also matches "frock → dress".

= Are there limits in the free version? =

Yes. Analytics shows only the last 100 events (searches, clicks, add-to-carts). Synonyms are capped at 50 custom pairs beyond the pre-seeded defaults. Upgrading to SmartSearch AI Pro removes both limits and adds unlimited event history, CSV export, and unlimited synonyms.

= Does it replace the WooCommerce default search? =

Optionally. Enable **Theme Search Integration** in settings to route the native WooCommerce search box through SmartSearch's ranking engine. The floating widget always uses SmartSearch regardless of this setting.

= How many products can it index? =

The index is a standard MySQL table; practical limits depend on your hosting. Stores with tens of thousands of products work well. For very large catalogs (100k+ SKUs) consider the Pro version with Qdrant vector search.

= Will it slow down my site? =

The widget JavaScript is loaded in the footer and is under 30 KB gzipped. The search index is built in the background via WP-Cron and never blocks page load.

= Is it compatible with WooCommerce HPOS? =

Yes. The plugin declares compatibility with WooCommerce High-Performance Order Storage (custom_order_tables).

== Screenshots ==

1. Floating search widget open on a product page
2. Settings page — widget appearance and index status
3. Analytics dashboard — recent searches and click-through rates
4. Synonyms manager — add and remove term pairs

== Changelog ==

= 1.0.0 =
* Initial release.
* Weighted keyword search index (name, SKU, category, tag, attribute, description).
* Synonym expansion with pre-seeded English/Hindi/Gujarati pairs.
* Floating vanilla-JS widget with configurable position and color.
* Theme search-box integration via pre_get_posts.
* Per-IP sliding-window rate limiting.
* Analytics event tracking (search, click, add-to-cart).
* WooCommerce HPOS compatibility declaration.

== Upgrade Notice ==

= 1.0.0 =
Initial release. After activation, go to SmartSearch → Settings and click "Rebuild Search Index" to populate the index.
