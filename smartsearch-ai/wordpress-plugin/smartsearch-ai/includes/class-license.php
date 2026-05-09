<?php
/**
 * Premium license validation against your licensing server.
 *
 * Expected remote API (adjust paths to match your server):
 * POST {SMARTSEARCH_LICENSE_API_URL}
 * Body: { "license_key": "...", "site_url": "https://store.example" }
 * Response: { "valid": true, "expires_at": "2026-12-31", "signature": "..." } or { "valid": false, "message": "..." }
 *
 * Optional HMAC: define SMARTSEARCH_LICENSE_HMAC_SECRET in wp-config.php. The server must set
 * signature = hash_hmac('sha256', (valid ? '1' : '0') . '|' . expires_at . '|' . site_url, SECRET).
 */

if (!defined('ABSPATH')) {
    exit;
}

class SmartSearch_License {

    const OPTION_KEY = 'smartsearch_license_key';
    const OPTION_STATUS = 'smartsearch_license_status';
    const OPTION_LAST_CHECK = 'smartsearch_license_last_check';
    const TRANSIENT_RESULT = 'smartsearch_license_remote_result';

    public function __construct() {
        add_filter('cron_schedules', [$this, 'add_weekly_schedule']);
        add_action('smartsearch_license_periodic_check', [$this, 'remote_validate_cached']);
    }

    public function add_weekly_schedule($schedules) {
        if (!isset($schedules['weekly'])) {
            $schedules['weekly'] = [
                'interval' => WEEK_IN_SECONDS,
                'display' => __('Once Weekly', 'smartsearch-ai'),
            ];
        }
        return $schedules;
    }

    /**
     * Whether premium features may run (valid or grace when server unreachable).
     */
    public static function is_active() {
        $api = self::api_url();
        if ($api === '') {
            // No licensing server configured — typical for self-hosted / direct sales.
            return true;
        }

        $status = get_option(self::OPTION_STATUS, 'inactive');
        if ($status === 'active') {
            return true;
        }

        // Grace: if last successful check was recent, allow short window (optional).
        $last = (int) get_option(self::OPTION_LAST_CHECK, 0);
        $grace = (int) apply_filters('smartsearch_license_offline_grace_seconds', 3 * DAY_IN_SECONDS);
        if ($last > 0 && (time() - $last) < $grace && get_option(self::OPTION_KEY, '') !== '') {
            return (bool) apply_filters('smartsearch_license_grace_active', true, $last);
        }

        return false;
    }

    public static function api_url() {
        if (defined('SMARTSEARCH_LICENSE_API_URL')) {
            return (string) SMARTSEARCH_LICENSE_API_URL;
        }
        return (string) apply_filters('smartsearch_license_api_url', '');
    }

    /**
     * Force remote validation (admin save, cron).
     */
    public function remote_validate_cached() {
        delete_transient(self::TRANSIENT_RESULT);

        $key = get_option(self::OPTION_KEY, '');
        if ($key === '' || self::api_url() === '') {
            update_option(self::OPTION_STATUS, 'inactive');
            return ['valid' => false, 'message' => 'no_key_or_api'];
        }

        $result = $this->remote_validate($key);
        set_transient(self::TRANSIENT_RESULT, $result, HOUR_IN_SECONDS);
        return $result;
    }

    public function remote_validate($license_key) {
        $url = self::api_url();
        if ($url === '') {
            return ['valid' => false, 'message' => 'api_not_configured'];
        }

        $response = wp_remote_post(
            $url,
            [
                'timeout' => 15,
                'headers' => ['Content-Type' => 'application/json'],
                'body' => wp_json_encode([
                    'license_key' => $license_key,
                    'site_url' => home_url('/'),
                ]),
            ]
        );

        if (is_wp_error($response)) {
            return ['valid' => false, 'message' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code >= 400 || !is_array($body)) {
            return ['valid' => false, 'message' => 'invalid_response'];
        }

        $valid = !empty($body['valid']);
        $expires_at = isset($body['expires_at']) ? (string) $body['expires_at'] : '';

        $hmac_secret = '';
        if (defined('SMARTSEARCH_LICENSE_HMAC_SECRET')) {
            $hmac_secret = (string) SMARTSEARCH_LICENSE_HMAC_SECRET;
        } else {
            $hmac_secret = (string) apply_filters('smartsearch_license_hmac_secret', '');
        }

        if ($hmac_secret !== '') {
            $sig = isset($body['signature']) ? (string) $body['signature'] : '';
            $canonical = ($valid ? '1' : '0') . '|' . $expires_at . '|' . home_url('/');
            $expected = hash_hmac('sha256', $canonical, $hmac_secret);
            if ($sig === '' || !hash_equals($expected, $sig)) {
                update_option(self::OPTION_STATUS, 'inactive');
                return ['valid' => false, 'message' => 'invalid_signature'];
            }
        }

        update_option(self::OPTION_STATUS, $valid ? 'active' : 'inactive');
        update_option(self::OPTION_LAST_CHECK, time());

        return [
            'valid' => $valid,
            'message' => isset($body['message']) ? (string) $body['message'] : '',
            'expires_at' => $expires_at,
        ];
    }
}
