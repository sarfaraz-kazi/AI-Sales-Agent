<?php
/**
 * Shared helpers for SmartSearch AI Lite.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Quick suggestion chips shown above the widget search input (editable under Settings).
 *
 * @return array<int, string>
 */
function smartsearch_lite_get_quick_chips() {
    $raw = get_option('smartsearch_quick_chips');
    if (!is_string($raw)) {
        $raw = '';
    }
    $raw = trim($raw);

    if ($raw === '') {
        $sym = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '₹';
        $defaults = [
            sprintf('Under %s1000', $sym),
            'New arrivals',
            'On sale',
        ];

        return apply_filters('smartsearch_lite_quick_chips', $defaults);
    }

    $lines = preg_split('/\r\n|\r|\n/', $raw);
    $out = [];
    foreach ($lines as $line) {
        $line = sanitize_text_field(trim($line));
        if ($line !== '' && count($out) < 20) {
            $out[] = $line;
        }
    }

    if (empty($out)) {
        $sym = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '₹';
        $out = [
            sprintf('Under %s1000', $sym),
            'New arrivals',
            'On sale',
        ];
    }

    return apply_filters('smartsearch_lite_quick_chips', $out);
}
