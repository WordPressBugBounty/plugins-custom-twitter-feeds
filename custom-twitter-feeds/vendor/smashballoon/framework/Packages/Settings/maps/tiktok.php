<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * TikTok Feeds settings map: binds the shared schema to the option keys the plugin
 * saves today, lists the shared controls it omits, and adds its plugin-only controls.
 *
 * Plain data, no WordPress calls, so it can be dumped to JSON for the
 * sb-framework React SchemaForm later. See README.md.
 *
 * @package Settings
 */
if (!\defined('ABSPATH')) {
    exit;
}
// Refresh frequency text follows the license tier, as the released page (sb-customizer ManageCaching.js:48 at the
// v1.10.1 lock): any paid tier (Basic, Plus, Elite) says twice daily; Free and an unlicensed Pro build say daily.
$sbtt_auth = \implode('\\', ['SmashBalloon', 'TikTokFeeds', 'Common', 'AuthorizationStatusCheck']);
$sbtt_tier = \class_exists($sbtt_auth) ? (new $sbtt_auth())->get_license_tier() : 'free';
return [
    'name' => 'TikTok Feeds',
    'platform' => 'TikTok',
    'items' => 'TikToks',
    'item' => 'TikTok',
    'nonce' => 'sbtt-admin',
    'nonce_field' => 'nonce',
    // Old page: save action kept as an alias (stored keys under settings[]), and its notifications filter still runs on the page.
    // `defaults`: model keys with no control the old handler merged even when not stored yet (its get_global_settings_defaults()).
    'legacy' => [
        'save' => ['sbtt_update_global_settings' => ['root' => 'settings', 'stored' => ['sbtt_global_settings'], 'rest' => \true, 'defaults' => ['admin_error_notices', 'feed_issue_reports'], 'response' => ['settings' => ['ai_write_enabled' => ['sbtt_global_settings', 'ai_write_enabled'], 'ai_write_enabled_loaded' => ['sbtt_global_settings', 'ai_write_enabled']]]]],
        // response: only the MCP write state, as released (saved_toggle_state), never the license key or site token
        'notices' => 'sbtt_admin_notices_filter',
    ],
    'cron' => 'sbtt_feed_update_routine',
    'product' => 'TikTok Feeds Pro',
    // the mockup's name
    'license' => [
        'status_text' => ['active' => 'Your %s license is Active!', 'inactive' => 'Your %s license is Inactive!', 'expired' => 'Your %s license is Expired!'],
        // the mockup's casing
        'msgs' => ['activate' => 'License Activated!', 'deactivate' => 'License Deactivated!'],
        // released
        'install' => \true,
        // the released Lite button said "Install Pro"; the others said "Activate"
        'status' => ['option' => 'sbtt_global_settings', 'key' => 'license_status'],
        'key' => ['option' => 'sbtt_global_settings', 'key' => 'license_key'],
        'data' => ['option' => 'sbtt_global_settings', 'key' => 'license_info'],
        'actions' => [
            // Lite "Install Pro" goes through PluginUpgraderService::maybe_upgrade_redirect, as on the old page.
            'activate' => \defined('SBTT_PRO') && \SBTT_PRO ? 'sbtt_activate_license' : 'sbtt_maybe_upgrade_redirect',
            'deactivate' => 'sbtt_deactivate_license',
            'test' => \defined('SBTT_PRO') && \SBTT_PRO ? 'sbtt_test_connection' : 'sb_settings_test_store',
            // Pro's own handler; Lite: the store check Facebook Lite runs
            'recheck' => 'sbtt_recheck_license',
        ],
        'test_needs_key' => \true,
    ],
    // MCP abilities (Free and Pro, as the plugin's development branch ships them): the AI Agents card and its write
    // toggle, on the key the old page saved; Lite also lists what Pro adds.
    'ai' => ['write' => ['option' => 'sbtt_global_settings', 'key' => 'ai_write_enabled', 'on' => \true, 'off' => \false, 'default' => \false, 'fill' => null], 'upsell' => ['features' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\TikTokFeeds\Common\Abilities\SBTT_Pro_Upsell::banner_feature_names', 'url' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\TikTokFeeds\Common\Abilities\SBTT_Pro_Upsell::upgrade_url']],
    'wpcode' => 'tiktok-feeds',
    // WPCode library tag of the plugin's Smash Balloon snippets (old Code Snippets tab)
    'utm' => 'tiktok-%s',
    // utm_campaign of the released settings screen links, %s = plan
    'urls' => [
        'upgrade' => 'https://smashballoon.com/tiktok-feeds/pricing/',
        'upgrade_license' => 'https://smashballoon.com/pricing/tiktok-feed/?upgrade=true',
        // the released license row's Upgrade link, sent with the stored key
        'demo' => 'https://smashballoon.com/tiktok-feeds/demo/',
        'features' => 'https://smashballoon.com/tiktok-feeds/features/',
        'gdpr_doc' => 'https://smashballoon.com/doc/tiktok-feed-gdpr-compliance/',
    ],
    'sources' => [
        'shortcode' => 'sbtt-tiktok',
        // the "Used in" list shows each feed's shortcode
        'remove_title' => 'Remove source (asks to confirm)',
        // the TikTok prototype's tooltip (the other prototypes say Remove source)
        'connect' => '&connect_source=1',
        // tiktok-feeds 29db604 starts the connect flow
        'table' => 'sbtt_sources',
        'feeds' => 'sbtt_feeds',
        'delete' => 'sbtt_delete_source',
        'page' => 'sbtt',
        'columns' => [
            'id' => 'open_id',
            'type' => '',
            'name' => 'display_name',
            // sbtt_delete_source deletes by row id and needs the open id for the relay.
            'args' => ['sourceID' => 'row_id', 'sourceOpenID' => 'account_id'],
            // The old Manage Sources error: SourceErrors flags by open id (Utils::get_sources_list()).
            // The builder's picture and handle (Utils::get_sources_list(): info JSON, local avatar first, FeedParse::get_avatar_url).
            'card' => static function (array $row) {
                $info = isset($row['info']) ? \json_decode((string) $row['info'], \true) : [];
                $info = \is_array($info) ? $info : [];
                $pic = !empty($info['local_avatar_url']) ? $info['local_avatar_url'] : (isset($info['avatar_url_100']) ? $info['avatar_url_100'] : '');
                return ['type' => !empty($info['username']) ? '@' . $info['username'] : '', 'avatar' => (string) $pic];
            },
            'status' => ['select' => ['info'], 'check' => static function (array $row) {
                $errors = \get_option('sbtt_source_errors', []);
                return !empty($errors[$row['account_id']]['message']) ? \__('Source invalid', 'sb-common') : '';
            }],
        ],
    ],
    'feeds_table' => 'sbtt_feeds',
    // The released save posted the whole page model, defaults included (SettingsManagerService.php v1.10.1:232-241 via
    // get_global_settings(), merged and stored at :143-146), so a first save also wrote these two keys that have no control here.
    'fill_keys' => ['sbtt_global_settings' => ['admin_error_notices' => \true, 'feed_issue_reports' => \true]],
    // Export downloads the old page's file: one get_feeds_list() row, the shape import_feed_settings reads.
    'export' => ['prefix' => 'sbtt', 'rows' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\TikTokFeeds\Common\Utils::get_feeds_list'],
    'bind' => [
        'import_feed' => ['ajax' => 'sbtt_import_feed_settings'],
        'export_feed' => ['export' => \true],
        'preserve_settings' => ['option' => 'sbtt_global_settings', 'key' => 'preserve_settings', 'on' => \true, 'off' => \false, 'fill' => null],
        // not in the released defaults: its first save never wrote it
        // Defaults mirror SettingsManagerService::get_global_settings_defaults() for unsaved keys.
        'gdpr' => ['option' => 'sbtt_global_settings', 'key' => 'gdpr', 'default' => 'auto'],
        'install_wpconsent' => ['install_ajax' => 'sbtt_install_plugin', 'activate_ajax' => ['wpconsent-cookies-banner-privacy-suite/wpconsent.php' => 'sbtt_activate_plugin'], 'install_url' => 'https://downloads.wordpress.org/plugin/wpconsent-cookies-banner-privacy-suite.latest-stable.zip'],
        'usage_tracking' => ['option' => 'sbtt_global_settings', 'key' => 'usagetracking', 'on' => \true, 'off' => \false, 'default' => \defined('SBTT_PRO') && \true === \SBTT_PRO],
        // Utils::sbtt_is_pro(), what UsageTracking\Config::is_enabled() falls back to.
        'cache_status_text' => ['text' => 'free' !== $sbtt_tier ? 'Twice daily' : 'Daily'],
        'clear_cache' => ['ajax' => 'sbtt_clear_all_caches'],
        'reset_image_storage' => ['ajax' => 'sbtt_reset_posts_images'],
        'image_optimization' => ['option' => 'sbtt_global_settings', 'key' => 'optimize_images', 'on' => \true, 'off' => \false, 'default' => \true],
    ],
    'footer' => ['caching' => [['label' => 'Check for new {items} twice daily with Pro{{icon:arrow}}', 'plan' => 'free', 'wpcode' => \false]]],
    'sections' => ['media' => ['description' => 'How images are stored and sized. Videos always stream from {platform}.'], 'sources' => ['description' => 'The {platform} accounts your feeds pull from. Removing one asks for confirmation first.'], 'caching' => ['description' => 'How often feeds collect new {items} in the background.']],
    // The released GDPR help per option (SettingsBuilder gdprInfo, sb-customizer ManageGDPR.js).
    'gdpr_notice' => ['domain' => 'feeds-for-tiktok', 'yes' => 'No requests will be made to third-party websites. To accommodate this, some features of the plugin will be limited.', 'no' => 'The plugin will function as normal and load images and videos directly from TikTok.', 'auto_none' => 'No GDPR consent plugin detected. Install a compatible GDPR consent %1$splugin%2$s, or manually enable the setting to display a GDPR compliant version of the feed to all visitors.', 'auto_none_args' => ['{a}', '{/a}'], 'auto_none_link' => ' href="https://smashballoon.com/gdpr-compliant/?tiktok&utm_campaign=tiktok-free&utm_source=settings&utm_medium=gdpr-link" target="_blank" rel="noopener"', 'detect' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\TikTokFeeds\Common\Integrations\GDPR\GDPRIntegrations::gdpr_plugins_active', 'auto_active' => 'Some TikTok Feeds features will be limited for visitors to ensure GDPR compliance, until they give consent.', 'limited_when_detected' => \true, 'limited' => ['headline' => 'Features that would be disabled or limited include:', 'items' => ['Only locally stored images will be displayed in the feed.', 'Placeholder images will be displayed until local images are available.', 'To view videos, visitors will click a link to view the video on TikTok.']]],
    'copy' => [
        'import_feed' => ['upload' => 'feedFile'],
        // import_feed_settings reads $_FILES['feedFile'].
        'gdpr' => ['help' => 'Make no requests to {platform} until visitors give consent. Automatic detects your consent plugin: WPConsent, Cookiebot, Complianz, CookieYes and more. While enforced, feeds show locally stored images and link out to watch videos on {platform}.'],
        'clear_cache' => ['help' => 'Pulls fresh {items} right away by clearing stored videos and images.'],
        'reset_image_storage' => ['buttonLabel' => 'Reset'],
        'usage_tracking' => ['help' => 'Send an anonymous report once a week to help prevent plugin and theme conflicts. Never includes access tokens, email addresses or user info.'],
        'image_optimization' => [
            'label' => 'Optimize images',
            // the mockup's and the released page's label
            'help' => 'Creates local copies of images in multiple sizes and serves the smallest one that fits where it\'s displayed.',
        ],
    ],
    'omit' => ['delete_platform_data', 'cache_interval', 'cache_duration', 'enqueue_js_in_head', 'custom_templates', 'show_credit', 'locale', 'translations', 'admin_error_notice', 'email_reports', 'email_day', 'email_addresses', 'reset_error_log', 'js_image_loading', 'ajax_theme', 'custom_css', 'custom_js'],
    'rail' => ['logo' => 'tiktok-logo.svg', 'logo_size' => 28, 'kicker' => 'Keep visitors watching longer', 'product' => 'TikTok Feeds Pro', 'features' => ['Keep viewers on your site with a built-in video player', 'Style your feed with carousel and masonry layouts', 'Put your best videos first with likes and views sorting', 'Build one unified feed from multiple TikTok accounts', 'Curate your feed with hashtag and keyword filters', 'Let visitors browse more with a Load More button', 'Priority support'], 'more' => 'Plus 20+ more Pro features'],
    'extra' => [
        // Kept from the old page, not in the mockup (Pro): the tier upgrade banner (sb-customizer ManageProUpgrade.js), shown while the
        // upgrader has flagged an upgraded license (sbtt_islicence_upgraded). Update Plugin posts the old sbtt_maybe_upgrade_redirect (the plugin
        // uses its stored key) and follows the URL it answers with.
        ['section' => 'license', 'tab' => 'general', 'after' => 'license', 'control' => ['type' => 'action', 'key' => 'propro_upgrade', 'kept' => \true, 'plan' => 'pro', 'label' => 'Congratulations! You have upgraded to a higher TikTok Feeds plan', 'help' => 'Please update the plugin by clicking the button on the right for changes to take effect.', 'buttonLabel' => 'Update Plugin', 'variant' => 'primary', 'when_stored_only' => ['option' => 'sbtt_islicence_upgraded'], 'bind' => ['ajax' => 'sbtt_maybe_upgrade_redirect']]],
    ],
];
