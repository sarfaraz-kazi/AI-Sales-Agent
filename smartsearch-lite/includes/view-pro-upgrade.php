<?php
/**
 * SmartSearch AI — upgrade/license page (admin).
 *
 * @var string $upgrade_url Filtered URL for primary CTA.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$license_key    = SmartSearch_License::get_key();
$license_status = SmartSearch_License::get_status();
$license_expiry = SmartSearch_License::get_expiry();
$license_plan   = SmartSearch_License::get_plan();
$is_active      = SmartSearch_License::is_active();
?>
<div class="wrap smartsearch-admin smartsearch-pro-wrap">

    <?php /* ── LICENSE SECTION ───────────────────────────────────────────── */ ?>
    <div class="ss-license-box <?php echo $is_active ? 'ss-license-active' : 'ss-license-inactive'; ?>">

        <?php if ( $is_active ) : ?>
            <div class="ss-license-status-row">
                <span class="ss-license-badge ss-badge-active">
                    <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                    <?php esc_html_e( 'License Active', 'smartsearch-lite' ); ?>
                </span>
                <?php if ( $license_plan ) : ?>
                    <span class="ss-license-plan"><?php echo esc_html( ucfirst( $license_plan ) ); ?> Plan</span>
                <?php endif; ?>
            </div>

            <p class="ss-license-key-display">
                <strong><?php esc_html_e( 'Key:', 'smartsearch-lite' ); ?></strong>
                <code><?php echo esc_html( SmartSearch_License::masked_key() ); ?></code>
            </p>

            <?php if ( $license_expiry ) : ?>
                <p class="ss-license-expiry">
                    <?php
                    printf(
                        /* translators: %s = expiry date */
                        esc_html__( 'Expires: %s', 'smartsearch-lite' ),
                        '<strong>' . esc_html( $license_expiry ) . '</strong>'
                    );
                    ?>
                </p>
            <?php endif; ?>

            <p class="ss-license-deactivate-row">
                <button type="button" id="ss-deactivate-license" class="button button-link-delete">
                    <?php esc_html_e( 'Deactivate License', 'smartsearch-lite' ); ?>
                </button>
            </p>

        <?php else : ?>

            <div class="ss-license-inactive-inner">
                <div class="ss-license-inactive-icon">
                    <span class="dashicons dashicons-lock" aria-hidden="true"></span>
                </div>
                <div class="ss-license-inactive-content">
                    <h2 class="ss-license-heading">
                        <?php esc_html_e( 'Activate Your Pro License', 'smartsearch-lite' ); ?>
                    </h2>

                    <?php if ( $license_status === SmartSearch_License::STATUS_INVALID ) : ?>
                        <div class="notice notice-error inline ss-license-notice">
                            <p><?php esc_html_e( 'The license key entered is invalid or already active on another site.', 'smartsearch-lite' ); ?></p>
                        </div>
                    <?php elseif ( $license_status === SmartSearch_License::STATUS_EXPIRED ) : ?>
                        <div class="notice notice-warning inline ss-license-notice">
                            <p><?php esc_html_e( 'Your license has expired. Please renew to continue using Pro features.', 'smartsearch-lite' ); ?></p>
                        </div>
                    <?php endif; ?>

                    <p class="ss-license-desc">
                        <?php esc_html_e( 'Enter your SmartSearch AI license key to unlock semantic vector search, analytics, and all Pro features on this site.', 'smartsearch-lite' ); ?>
                        <?php if ( $upgrade_url && $upgrade_url !== '#' ) : ?>
                            <a href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer">
                                <?php esc_html_e( 'Get a license →', 'smartsearch-lite' ); ?>
                            </a>
                        <?php endif; ?>
                    </p>

                    <div class="ss-license-form-row">
                        <input
                            type="text"
                            id="ss-license-key-input"
                            class="regular-text ss-license-input"
                            placeholder="sk_live_••••••••••••••••••••••"
                            value="<?php echo esc_attr( $license_key ); ?>"
                            autocomplete="off"
                            spellcheck="false"
                        >
                        <button type="button" id="ss-activate-license" class="button button-primary">
                            <?php esc_html_e( 'Activate License', 'smartsearch-lite' ); ?>
                        </button>
                        <span id="ss-license-feedback" class="ss-license-feedback" aria-live="polite"></span>
                    </div>
                </div>
            </div>

        <?php endif; ?>
    </div>

    <?php /* ── NEXT STEPS (only when license is active) ───────────────────── */ ?>
    <?php if ( $is_active ) : ?>
    <div class="ss-next-steps">
        <div class="ss-next-steps-header">
            <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
            <h2><?php esc_html_e( 'License Active — What\'s Next?', 'smartsearch-lite' ); ?></h2>
        </div>
        <div class="ss-next-steps-grid">
            <div class="ss-next-step-item">
                <div class="ss-next-step-num">1</div>
                <div class="ss-next-step-text">
                    <strong><?php esc_html_e( 'Deploy your backend', 'smartsearch-lite' ); ?></strong>
                    <p><?php esc_html_e( 'Run the FastAPI stack (Docker Compose) on your server. Note the /v1/ URL.', 'smartsearch-lite' ); ?></p>
                </div>
            </div>
            <div class="ss-next-step-item">
                <div class="ss-next-step-num">2</div>
                <div class="ss-next-step-text">
                    <strong><?php esc_html_e( 'Create a tenant', 'smartsearch-lite' ); ?></strong>
                    <p><?php esc_html_e( 'POST /v1/admin/tenants with your X-Admin-Key to get an API key for this store.', 'smartsearch-lite' ); ?></p>
                </div>
            </div>
            <div class="ss-next-step-item">
                <div class="ss-next-step-num">3</div>
                <div class="ss-next-step-text">
                    <strong><?php esc_html_e( 'Add API URL + Key', 'smartsearch-lite' ); ?></strong>
                    <p><?php esc_html_e( 'Paste the URL and sk_live_... key into SmartSearch → Settings → Pro API Settings.', 'smartsearch-lite' ); ?></p>
                </div>
            </div>
            <div class="ss-next-step-item">
                <div class="ss-next-step-num">4</div>
                <div class="ss-next-step-text">
                    <strong><?php esc_html_e( 'Test + Sync', 'smartsearch-lite' ); ?></strong>
                    <p><?php esc_html_e( 'Click Test Connection, then Sync Products Now to push your catalog for embedding.', 'smartsearch-lite' ); ?></p>
                </div>
            </div>
        </div>
        <p class="ss-next-steps-footer">
            <?php
            printf(
                /* translators: %s = link to settings */
                esc_html__( 'Widget automatically switches to semantic Pro mode once the API URL and key are saved. %s', 'smartsearch-lite' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=smartsearch' ) ) . '">' . esc_html__( 'Go to Settings →', 'smartsearch-lite' ) . '</a>'
            );
            ?>
        </p>
    </div>
    <?php endif; ?>

    <?php /* ── HERO ────────────────────────────────────────────────────────── */ ?>
    <div class="smartsearch-pro-hero">
        <div class="smartsearch-pro-hero-inner">
            <div class="ss-hero-eyebrow">
                <span class="dashicons dashicons-superhero" aria-hidden="true"></span>
                <?php esc_html_e( 'SmartSearch AI Pro', 'smartsearch-lite' ); ?>
            </div>
            <h1><?php esc_html_e( 'Search that understands your customers', 'smartsearch-lite' ); ?></h1>
            <p class="smartsearch-pro-lead">
                <?php esc_html_e( 'Move beyond keyword matching. Vector-powered semantic search finds products by meaning — handles natural language, Hindi, Gujarati, typos, and intent out of the box.', 'smartsearch-lite' ); ?>
            </p>
            <div class="ss-hero-actions">
                <?php if ( $upgrade_url && $upgrade_url !== '#' ) : ?>
                <a class="ss-btn-hero-primary" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e( 'View Pro Plans', 'smartsearch-lite' ); ?>
                    <span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span>
                </a>
                <?php endif; ?>
                <span class="ss-hero-running-note">
                    <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                    <?php esc_html_e( 'You\'re running Lite — local keyword index + synonyms. Pro adds cloud-grade semantic relevance.', 'smartsearch-lite' ); ?>
                </span>
            </div>
        </div>
        <div class="ss-hero-stats-bar">
            <div class="ss-hero-stat">
                <strong>384-dim</strong>
                <span><?php esc_html_e( 'Multilingual vectors', 'smartsearch-lite' ); ?></span>
            </div>
            <div class="ss-hero-stat-divider"></div>
            <div class="ss-hero-stat">
                <strong>&lt; 100ms</strong>
                <span><?php esc_html_e( 'Redis-cached results', 'smartsearch-lite' ); ?></span>
            </div>
            <div class="ss-hero-stat-divider"></div>
            <div class="ss-hero-stat">
                <strong>Hindi &amp; Gujarati</strong>
                <span><?php esc_html_e( 'Native language support', 'smartsearch-lite' ); ?></span>
            </div>
            <div class="ss-hero-stat-divider"></div>
            <div class="ss-hero-stat">
                <strong>100k+ SKUs</strong>
                <span><?php esc_html_e( 'Large catalog ready', 'smartsearch-lite' ); ?></span>
            </div>
        </div>
    </div>

    <?php /* ── FEATURE GRID ────────────────────────────────────────────────── */ ?>
    <div class="ss-section-label"><?php esc_html_e( 'What you unlock with Pro', 'smartsearch-lite' ); ?></div>
    <div class="smartsearch-pro-grid">
        <div class="smartsearch-pro-card">
            <div class="ss-pro-card-icon ss-icon-purple">
                <span class="dashicons dashicons-cloud" aria-hidden="true"></span>
            </div>
            <h3><?php esc_html_e( 'Hosted API & tenant keys', 'smartsearch-lite' ); ?></h3>
            <p><?php esc_html_e( 'Each store gets a scoped API key. The widget talks to your SmartSearch backend over HTTPS with auth and per-minute rate limiting.', 'smartsearch-lite' ); ?></p>
        </div>
        <div class="smartsearch-pro-card">
            <div class="ss-pro-card-icon ss-icon-blue">
                <span class="dashicons dashicons-database" aria-hidden="true"></span>
            </div>
            <h3><?php esc_html_e( 'Vector similarity search', 'smartsearch-lite' ); ?></h3>
            <p><?php esc_html_e( 'Sentence-transformer embeddings + Qdrant vector DB find products by meaning — not just exact keywords in the title.', 'smartsearch-lite' ); ?></p>
        </div>
        <div class="smartsearch-pro-card">
            <div class="ss-pro-card-icon ss-icon-green">
                <span class="dashicons dashicons-update" aria-hidden="true"></span>
            </div>
            <h3><?php esc_html_e( 'Sync & webhooks', 'smartsearch-lite' ); ?></h3>
            <p><?php esc_html_e( 'Full catalog sync on activation, then incremental updates via WooCommerce hooks. Embeddings always stay fresh automatically.', 'smartsearch-lite' ); ?></p>
        </div>
        <div class="smartsearch-pro-card">
            <div class="ss-pro-card-icon ss-icon-orange">
                <span class="dashicons dashicons-performance" aria-hidden="true"></span>
            </div>
            <h3><?php esc_html_e( 'Redis caching & scale', 'smartsearch-lite' ); ?></h3>
            <p><?php esc_html_e( '10-minute Redis query cache, batch upserts of 100 products per request, and architecture designed for tens of thousands of SKUs.', 'smartsearch-lite' ); ?></p>
        </div>
        <div class="smartsearch-pro-card">
            <div class="ss-pro-card-icon ss-icon-indigo">
                <span class="dashicons dashicons-chart-line" aria-hidden="true"></span>
            </div>
            <h3><?php esc_html_e( 'Unlimited analytics + CSV export', 'smartsearch-lite' ); ?></h3>
            <p>
                <?php esc_html_e( 'Lite tracks only the last 100 events. Pro lifts the cap entirely — see every search, click, and add-to-cart ever recorded, plus one-click CSV export.', 'smartsearch-lite' ); ?>
            </p>
        </div>
        <div class="smartsearch-pro-card">
            <div class="ss-pro-card-icon ss-icon-green">
                <span class="dashicons dashicons-translation" aria-hidden="true"></span>
            </div>
            <h3><?php esc_html_e( 'Unlimited synonyms', 'smartsearch-lite' ); ?></h3>
            <p>
                <?php esc_html_e( 'Lite caps custom synonym pairs at 50. Pro removes the limit — build deep multilingual and domain-specific synonym libraries without restriction.', 'smartsearch-lite' ); ?>
            </p>
        </div>
        <div class="smartsearch-pro-card">
            <div class="ss-pro-card-icon ss-icon-rose">
                <span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
            </div>
            <h3>
                <?php esc_html_e( 'LLM fallback', 'smartsearch-lite' ); ?>
                <span class="ss-roadmap-pill"><?php esc_html_e( 'Roadmap', 'smartsearch-lite' ); ?></span>
            </h3>
            <p><?php esc_html_e( 'Rule-based intent parsing handles 90%+ of queries today at zero LLM cost. A lightweight model fallback for edge cases is planned for a future release.', 'smartsearch-lite' ); ?></p>
        </div>
    </div>

    <?php /* ── HOW PRO ANSWERS A QUERY ─────────────────────────────────────── */ ?>
    <div class="ss-section-label"><?php esc_html_e( 'How Pro answers a query', 'smartsearch-lite' ); ?></div>
    <div class="ss-flow-timeline">
        <div class="ss-flow-step">
            <div class="ss-flow-step-icon">
                <span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
            </div>
            <div class="ss-flow-step-body">
                <strong><?php esc_html_e( 'Customer query', 'smartsearch-lite' ); ?></strong>
                <p><?php esc_html_e( 'Natural language input — e.g. "birthday gift for mom under ₹2000".', 'smartsearch-lite' ); ?></p>
            </div>
        </div>
        <div class="ss-flow-connector"></div>
        <div class="ss-flow-step">
            <div class="ss-flow-step-icon">
                <span class="dashicons dashicons-filter" aria-hidden="true"></span>
            </div>
            <div class="ss-flow-step-body">
                <strong><?php esc_html_e( 'Intent parsing', 'smartsearch-lite' ); ?></strong>
                <p><?php esc_html_e( 'Rule-based parser extracts price range, category hints, occasion, and color filters.', 'smartsearch-lite' ); ?></p>
            </div>
        </div>
        <div class="ss-flow-connector"></div>
        <div class="ss-flow-step">
            <div class="ss-flow-step-icon">
                <span class="dashicons dashicons-search" aria-hidden="true"></span>
            </div>
            <div class="ss-flow-step-body">
                <strong><?php esc_html_e( 'Vector search', 'smartsearch-lite' ); ?></strong>
                <p><?php esc_html_e( 'Cleaned query is embedded; Qdrant returns nearest products filtered by tenant, stock, and price.', 'smartsearch-lite' ); ?></p>
            </div>
        </div>
        <div class="ss-flow-connector"></div>
        <div class="ss-flow-step">
            <div class="ss-flow-step-icon">
                <span class="dashicons dashicons-yes" aria-hidden="true"></span>
            </div>
            <div class="ss-flow-step-body">
                <strong><?php esc_html_e( 'Ranked results', 'smartsearch-lite' ); ?></strong>
                <p><?php esc_html_e( 'Color and category boosts applied; cached JSON served to the widget. Clicks tracked for analytics.', 'smartsearch-lite' ); ?></p>
            </div>
        </div>
    </div>

    <?php /* ── LITE VS PRO ──────────────────────────────────────────────────── */ ?>
    <div class="ss-section-label"><?php esc_html_e( 'Lite vs Pro', 'smartsearch-lite' ); ?></div>
    <div class="ss-compare-table-wrap">
        <table class="ss-compare-table">
            <thead>
                <tr>
                    <th class="ss-compare-th-feature"><?php esc_html_e( 'Capability', 'smartsearch-lite' ); ?></th>
                    <th class="ss-compare-th-lite">
                        <span class="ss-compare-plan-badge ss-badge-lite-col">
                            <?php esc_html_e( 'Lite', 'smartsearch-lite' ); ?>
                        </span>
                        <span class="ss-compare-plan-sub"><?php esc_html_e( 'This plugin', 'smartsearch-lite' ); ?></span>
                    </th>
                    <th class="ss-compare-th-pro">
                        <span class="ss-compare-plan-badge ss-badge-pro-col">
                            <span class="dashicons dashicons-star-filled" aria-hidden="true"></span>
                            <?php esc_html_e( 'Pro', 'smartsearch-lite' ); ?>
                        </span>
                        <span class="ss-compare-plan-sub"><?php esc_html_e( 'Hosted backend', 'smartsearch-lite' ); ?></span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><?php esc_html_e( 'Search engine', 'smartsearch-lite' ); ?></td>
                    <td><span class="ss-cmp-val"><?php esc_html_e( 'Keyword index + synonyms + rule parser', 'smartsearch-lite' ); ?></span></td>
                    <td class="ss-compare-pro-col"><span class="ss-cmp-val ss-cmp-pro"><?php esc_html_e( 'Embeddings + Qdrant vector DB + reranking', 'smartsearch-lite' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Infrastructure', 'smartsearch-lite' ); ?></td>
                    <td><span class="ss-cmp-val"><?php esc_html_e( 'WordPress + MySQL only', 'smartsearch-lite' ); ?></span></td>
                    <td class="ss-compare-pro-col"><span class="ss-cmp-val ss-cmp-pro"><?php esc_html_e( 'FastAPI + Qdrant + Redis (Docker Compose)', 'smartsearch-lite' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Language support', 'smartsearch-lite' ); ?></td>
                    <td><span class="ss-cmp-check ss-cmp-partial"><?php esc_html_e( 'English, Hindi, Gujarati (rule-based)', 'smartsearch-lite' ); ?></span></td>
                    <td class="ss-compare-pro-col"><span class="ss-cmp-check ss-cmp-yes"><?php esc_html_e( 'Full multilingual embeddings (50+ languages)', 'smartsearch-lite' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Product sync', 'smartsearch-lite' ); ?></td>
                    <td><span class="ss-cmp-check ss-cmp-yes"><?php esc_html_e( 'Local MySQL index (auto-rebuilt)', 'smartsearch-lite' ); ?></span></td>
                    <td class="ss-compare-pro-col"><span class="ss-cmp-check ss-cmp-yes"><?php esc_html_e( 'Cloud sync + webhooks (incremental)', 'smartsearch-lite' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Analytics records', 'smartsearch-lite' ); ?></td>
                    <td><span class="ss-cmp-check ss-cmp-partial"><?php esc_html_e( 'Last 100 events only — no export', 'smartsearch-lite' ); ?></span></td>
                    <td class="ss-compare-pro-col"><span class="ss-cmp-check ss-cmp-yes"><?php esc_html_e( 'Unlimited — every event + CSV export', 'smartsearch-lite' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'Synonym pairs', 'smartsearch-lite' ); ?></td>
                    <td><span class="ss-cmp-check ss-cmp-partial"><?php esc_html_e( 'Up to 50 custom pairs', 'smartsearch-lite' ); ?></span></td>
                    <td class="ss-compare-pro-col"><span class="ss-cmp-check ss-cmp-yes"><?php esc_html_e( 'Unlimited', 'smartsearch-lite' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'A/B testing', 'smartsearch-lite' ); ?></td>
                    <td><span class="ss-cmp-check ss-cmp-no"><?php esc_html_e( 'Not available', 'smartsearch-lite' ); ?></span></td>
                    <td class="ss-compare-pro-col"><span class="ss-cmp-check ss-cmp-yes"><?php esc_html_e( 'Included', 'smartsearch-lite' ); ?></span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e( 'External API fees', 'smartsearch-lite' ); ?></td>
                    <td><span class="ss-cmp-check ss-cmp-yes"><?php esc_html_e( 'None', 'smartsearch-lite' ); ?></span></td>
                    <td class="ss-compare-pro-col"><span class="ss-cmp-check ss-cmp-partial"><?php esc_html_e( 'Hosting cost only — semantic core is API-free', 'smartsearch-lite' ); ?></span></td>
                </tr>
            </tbody>
        </table>
    </div>

    <?php if ( $upgrade_url && $upgrade_url !== '#' ) : ?>
    <div class="ss-pro-cta-bar">
        <div class="ss-pro-cta-bar-inner">
            <div class="ss-pro-cta-copy">
                <strong><?php esc_html_e( 'Ready to upgrade?', 'smartsearch-lite' ); ?></strong>
                <span><?php esc_html_e( 'Activate your license key above, or get a new one from the store.', 'smartsearch-lite' ); ?></span>
            </div>
            <a class="button button-primary" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e( 'View Pro Plans →', 'smartsearch-lite' ); ?>
            </a>
        </div>
    </div>
    <?php endif; ?>

    <div class="smartsearch-pro-footnote">
        <p>
            <?php esc_html_e( 'Developers: override the upgrade URL with', 'smartsearch-lite' ); ?>
            <code>add_filter( 'smartsearch_pro_upgrade_url', function () { return 'https://example.com/pro'; } );</code>
        </p>
    </div>
</div>
