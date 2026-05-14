<?php
/**
 * REST API hardening: nonce verification + per-IP rate limits.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_REST_Security {

    /**
     * Verify WordPress REST nonce (from wp_localize_script) and apply rate limit.
     *
     * @param WP_REST_Request $request
     * @param string          $bucket 'search'|'track'
     * @return bool|WP_Error
     */
    public static function permission_with_nonce_and_ratelimit($request, $bucket) {
        if (!class_exists('WooCommerce')) {
            return new WP_Error('rest_forbidden', __('WooCommerce is required.', 'smartsearch-lite'), ['status' => 503]);
        }

        $nonce = $request->get_header('X-WP-Nonce');
        if (!$nonce || !wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), 'wp_rest')) {
            return new WP_Error('rest_forbidden', __('Invalid or expired session. Refresh the page.', 'smartsearch-lite'), ['status' => 403]);
        }

        if (!self::rate_limit_allow($bucket)) {
            return new WP_Error('rest_too_many_requests', __('Too many requests. Please wait a moment.', 'smartsearch-lite'), ['status' => 429]);
        }

        return true;
    }

    /**
     * Sliding window rate limit using transients (per IP + bucket).
     */
    public static function rate_limit_allow($bucket) {
        $ip = self::client_ip();
        $max = (int) apply_filters(
            'smartsearch_lite_rate_limit_per_minute',
            $bucket === 'search' ? 45 : 120,
            $bucket
        );
        if ($max <= 0) {
            return true;
        }

        $key = 'ssrl_' . md5($ip . '|' . $bucket);
        $data = get_transient($key);
        if (!is_array($data) || !isset($data['count'], $data['start'])) {
            set_transient($key, ['count' => 1, 'start' => time()], MINUTE_IN_SECONDS + 5);
            return true;
        }

        if ((time() - (int) $data['start']) > MINUTE_IN_SECONDS) {
            set_transient($key, ['count' => 1, 'start' => time()], MINUTE_IN_SECONDS + 5);
            return true;
        }

        if ((int) $data['count'] >= $max) {
            return false;
        }

        $data['count'] = (int) $data['count'] + 1;
        set_transient($key, $data, MINUTE_IN_SECONDS + 5);
        return true;
    }

    private static function client_ip() {
        // Prefer REMOTE_ADDR; optionally honor first hop in X-Forwarded-For if filtered by your proxy plugin.
        $xff = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'])) : '';
        if ($xff !== '' && apply_filters('smartsearch_lite_trust_x_forwarded_for', false)) {
            $parts = explode(',', $xff);
            $candidate = trim($parts[0]);
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $candidate;
            }
        }
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0.0.0.0';
        return $ip ?: '0.0.0.0';
    }
}
