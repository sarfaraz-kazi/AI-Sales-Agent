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

            <h2 class="ss-license-heading">
                <?php esc_html_e( 'Activate Your License', 'smartsearch-lite' ); ?>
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
                <?php esc_html_e( 'Enter your SmartSearch AI license key to unlock Pro features on this site.', 'smartsearch-lite' ); ?>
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
        <p style="margin:14px 0 0;font-size:13px;color:#166534;">
            <?php
            printf(
                /* translators: %s = link to settings */
                esc_html__( 'Widget automatically switches to semantic Pro mode once the API URL and key are saved. %s', 'smartsearch-lite' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=smartsearch' ) ) . '" style="color:#166534;font-weight:600;">' . esc_html__( 'Go to Settings →', 'smartsearch-lite' ) . '</a>'
            );
            ?>
        </p>
    </div>
    <?php endif; ?>

    <?php /* ── HERO + FEATURE GRID ────────────────────────────────────────── */ ?>
    <div class="smartsearch-pro-hero">
        <div class="smartsearch-pro-hero-inner">
            <span class="smartsearch-pro-kicker"><?php esc_html_e('Full semantic stack', 'smartsearch-lite'); ?></span>
            <h1><?php esc_html_e('SmartSearch AI', 'smartsearch-lite'); ?></h1>
            <p class="smartsearch-pro-lead">
                <?php esc_html_e('Hosted backend with vector search, product sync, and analytics — built for stores that outgrow keyword-only discovery.', 'smartsearch-lite'); ?>
            </p>
            <p class="smartsearch-pro-hero-note">
                <?php esc_html_e('You are running SmartSearch AI Lite on this site (local keyword index + synonyms). Pro adds cloud-grade relevance at scale.', 'smartsearch-lite'); ?>
            </p>
            <p class="smartsearch-pro-cta-row">
                <a class="button button-primary button-hero" href="<?php echo esc_url($upgrade_url); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e('View Pro plans', 'smartsearch-lite'); ?>
                </a>
            </p>
        </div>
    </div>

    <div class="smartsearch-pro-grid">
        <div class="smartsearch-pro-card">
            <span class="dashicons dashicons-cloud smartsearch-pro-icon" aria-hidden="true"></span>
            <h3><?php esc_html_e('Hosted API & tenant keys', 'smartsearch-lite'); ?></h3>
            <p><?php esc_html_e('Each store gets an API key; the widget talks to your SmartSearch backend over HTTPS with auth and rate limits.', 'smartsearch-lite'); ?></p>
        </div>
        <div class="smartsearch-pro-card">
            <span class="dashicons dashicons-database smartsearch-pro-icon" aria-hidden="true"></span>
            <h3><?php esc_html_e('Vector similarity search', 'smartsearch-lite'); ?></h3>
            <p><?php esc_html_e('Embeddings (e.g. sentence-transformers) plus Qdrant (or similar) find products by meaning — not only exact title keywords.', 'smartsearch-lite'); ?></p>
        </div>
        <div class="smartsearch-pro-card">
            <span class="dashicons dashicons-update smartsearch-pro-icon" aria-hidden="true"></span>
            <h3><?php esc_html_e('Sync & webhooks', 'smartsearch-lite'); ?></h3>
            <p><?php esc_html_e('Full catalog sync on activation; incremental updates when products change via WooCommerce hooks — embeddings stay fresh.', 'smartsearch-lite'); ?></p>
        </div>
        <div class="smartsearch-pro-card">
            <span class="dashicons dashicons-performance smartsearch-pro-icon" aria-hidden="true"></span>
            <h3><?php esc_html_e('Caching & scale', 'smartsearch-lite'); ?></h3>
            <p><?php esc_html_e('Redis-friendly query caching, batch upserts, and architecture aimed at large catalogs (tens of thousands of SKUs).', 'smartsearch-lite'); ?></p>
        </div>
        <div class="smartsearch-pro-card">
            <span class="dashicons dashicons-chart-line smartsearch-pro-icon" aria-hidden="true"></span>
            <h3><?php esc_html_e('Analytics pipeline', 'smartsearch-lite'); ?></h3>
            <p><?php esc_html_e('Events (opens, queries, clicks, conversions) sent to the backend for CTR tuning and merchant dashboards.', 'smartsearch-lite'); ?></p>
        </div>
        <div class="smartsearch-pro-card">
            <span class="dashicons dashicons-admin-plugins smartsearch-pro-icon" aria-hidden="true"></span>
            <h3><?php esc_html_e('Optional LLM fallback', 'smartsearch-lite'); ?></h3>
            <p><?php esc_html_e('Rule-based intent parsing covers most queries at zero LLM cost; premium tier can add a lightweight model when needed.', 'smartsearch-lite'); ?></p>
        </div>
    </div>

    <div class="smartsearch-pro-flow">
        <h2><?php esc_html_e('How Pro answers a query', 'smartsearch-lite'); ?></h2>
        <ol class="smartsearch-pro-steps">
            <li><?php esc_html_e('Customer asks in natural language (e.g. “birthday gift for mom under 2000”).', 'smartsearch-lite'); ?></li>
            <li><?php esc_html_e('Backend intent parser extracts filters (price, category hints, occasion, colors).', 'smartsearch-lite'); ?></li>
            <li><?php esc_html_e('Query is embedded; vector DB returns nearest products filtered by tenant and stock/price.', 'smartsearch-lite'); ?></li>
            <li><?php esc_html_e('Ranked JSON goes to the widget; optional tracking records clicks for analytics.', 'smartsearch-lite'); ?></li>
        </ol>
    </div>

    <div class="smartsearch-pro-compare-wrap">
        <h2><?php esc_html_e('Lite vs Pro', 'smartsearch-lite'); ?></h2>
        <table class="widefat striped smartsearch-pro-table">
            <thead>
                <tr>
                    <th><?php esc_html_e('Capability', 'smartsearch-lite'); ?></th>
                    <th><?php esc_html_e('Lite (this plugin)', 'smartsearch-lite'); ?></th>
                    <th><?php esc_html_e('Pro', 'smartsearch-lite'); ?></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><?php esc_html_e('Search engine', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('Local keyword index + synonyms + rule-based parser', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('Embeddings + vector DB + hosted ranking', 'smartsearch-lite'); ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Infrastructure', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('Runs entirely on WordPress / MySQL', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('Your FastAPI (or Node) stack + Qdrant + Redis', 'smartsearch-lite'); ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Product data', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('Indexed locally from WooCommerce', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('Synced to backend for embedding & analytics', 'smartsearch-lite'); ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Cost profile', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('No external API fees', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('Hosting + optional LLM tier; semantic core stays API-light', 'smartsearch-lite'); ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Extras', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('Shop search integration, analytics (local)', 'smartsearch-lite'); ?></td>
                    <td><?php esc_html_e('A/B exposure, page exclusions, license checks, deeper dashboards', 'smartsearch-lite'); ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="smartsearch-pro-footnote">
        <p>
            <?php esc_html_e('Developers: point the primary button elsewhere with', 'smartsearch-lite'); ?>
            <code>add_filter( 'smartsearch_pro_upgrade_url', function () { return 'https://example.com/pro'; } );</code>
        </p>
    </div>
</div>
