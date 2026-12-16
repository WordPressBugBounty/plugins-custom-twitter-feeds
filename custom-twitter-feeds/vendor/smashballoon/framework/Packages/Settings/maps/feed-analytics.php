<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * Feed Analytics settings map. The plugin's own Settings page (the React app's
 * sb-analytics-menu-settings route) only has the License Key card, so that is all
 * this binds: every plugin setting is omitted.
 *
 * License: one option, sb_analytics_license_info = [ key, status, expires ], written
 * and deleted only by the plugin's LicenseManagerService AJAX handlers. Those check
 * manage_options and accept the 'wp_rest' nonce in _wpnonce, which is what the old
 * page posted.
 *
 * Plain data, no WordPress calls. See README.md.
 *
 * @package Settings
 */
if (!\defined('ABSPATH')) {
    exit;
}
return [
    'name' => 'Feed Analytics',
    'platform' => 'your feeds',
    'nonce' => 'wp_rest',
    'nonce_field' => '_wpnonce',
    'product' => 'Feed Analytics',
    'license' => [
        'status' => ['option' => 'sb_analytics_license_info', 'key' => 'status'],
        'key' => ['option' => 'sb_analytics_license_info', 'key' => 'key'],
        'data' => ['option' => 'sb_analytics_license_info'],
        'state' => 'expires',
        // the plugin reads a past `expires` date as expired (getLicenseInfo) without storing it
        'actions' => ['activate' => 'sb_analytics_activate_license', 'deactivate' => 'sb_analytics_deactivate_license', 'test' => 'sb_analytics_check_license'],
        // check_license reports only, it stores nothing; released has no Recheck link
        'lrow' => \false,
        'msgs' => ['activate' => 'License activated successfully.', 'deactivate' => 'License deactivated successfully.', 'test' => 'Connection successful', 'test_fail' => 'Connection failed'],
        // released; its check answers "License is not valid." when the store cannot be reached
        'lite_badge' => \true,
        // the Active badge with "Renews on"; inactive and expired read as on the other Pro plugins
        'upgrade_inactive' => \true,
    ],
    'utm' => 'feed-analytics',
    // utm_campaign of the released settings screen links (one campaign, no plan suffix)
    'urls' => ['upgrade' => 'https://smashballoon.com/feed-analytics/', 'demo' => 'https://smashballoon.com/feed-analytics/', 'features' => 'https://smashballoon.com/feed-analytics/', 'gdpr_doc' => 'https://smashballoon.com/docs/feed-analytics/'],
    'bind' => [],
    'omit' => [
        'sources',
        'import_feed',
        'export_feed',
        'preserve_settings',
        'gdpr',
        'install_wpconsent',
        'data_sharing',
        // the released Analytics settings had no data sharing UI, and Analytics never inits Consent
        'usage_tracking',
        'delete_platform_data',
        'cache_status',
        'cache_interval',
        'cache_duration',
        'clear_cache',
        'image_optimization',
        'enqueue_js_in_head',
        'custom_templates',
        'show_credit',
        'locale',
        'translations',
        'install_wpcode',
        'admin_error_notice',
        'email_reports',
        'email_day',
        'email_addresses',
        'reset_error_log',
        'js_image_loading',
        'ajax_theme',
        'custom_css',
        'custom_js',
    ],
];
