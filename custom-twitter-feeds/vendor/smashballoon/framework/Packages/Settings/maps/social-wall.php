<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * Social Wall settings map: binds the shared schema to the option keys the plugin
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
$sbsw_gdpr = 'Smashballoon\TwitterFeed\Vendor\SB\SocialWall\GDPR_Integrations';
// Variable, not literal: php-scoper prefixes class_exists() literals.
return [
    'name' => 'Social Wall',
    'platform' => 'your feeds',
    'nonce' => 'sbsw_admin_settings',
    'nonce_field' => 'nonce',
    // Old page save action, kept as an alias (SettingsPage::ajax_legacy_save): stored keys posted flat.
    'legacy' => ['save' => ['sw_save_settings' => ['stored' => ['sbsw_settings'], 'rest' => \true, 'response' => 'sbsw_settings', 'response_omit' => ['license_key'], 'code' => 'textcode', 'defaults' => ['custom_css', 'custom_js', 'license_key'], 'copy' => ['license_key' => 'sbsw_license_key']]]],
    'product' => 'Social Wall',
    'license' => [
        'status' => ['option' => 'sbsw_license_status'],
        'key' => ['option' => 'sbsw_license_key'],
        'data' => ['option' => 'sbsw_license_data'],
        'actions' => ['activate' => 'sbsw_activate_license', 'deactivate' => 'sbsw_deactivate_license', 'test' => 'sbsw_activate_license', 'recheck' => 'sbsw_activate_license'],
        // the old page's Test Connection and Recheck License both activate with the stored key (sent server side)
        'lrow' => \false,
        'upgrade' => \false,
        // the mockup's license card has no Upgrade link
        // Released: "license is {status}!" with the stored status word, in the mockup's casing.
        'status_text' => ['active' => 'Your %s license is Active!', 'inactive' => 'Your %s license is Inactive!', 'expired' => 'Your %s license is Expired!', 'invalid' => 'Your %s license is Invalid!'],
        'edd_reason' => \true,
        // its handler answers a bare {success:false}; the store's answer names the reason (expired)
        'recheck_always' => \true,
        // released: Recheck License always shows, with or without a key, in that wording
        // Emptied key + Save: the old save wrote '' to the key option and the settings copy (Settings::save).
        'remove' => ['set' => [['sbsw_license_key', null], ['sbsw_settings', 'license_key']]],
        'inactive' => ['inactive', 'deactivated', ''],
    ],
    'utm' => 'social-wall',
    // utm_campaign of the released settings screen links (one campaign, no plan suffix)
    'urls' => ['upgrade' => 'https://smashballoon.com/social-wall/pricing/', 'demo' => 'https://smashballoon.com/social-wall/demo/', 'features' => 'https://smashballoon.com/social-wall/', 'gdpr_doc' => 'https://smashballoon.com/doc/gdpr-plugin-list/'],
    'feeds_table' => 'sw_feeds',
    'bind' => [
        // 'true' / 'false' strings, as the released app posted them (FormData) and Ajax::save_settings stored them (sanitize_text_field).
        'preserve_settings' => ['option' => 'sbsw_settings', 'key' => 'preserve_settings', 'on' => 'true', 'off' => 'false'],
        'gdpr' => ['option' => 'sbsw_settings', 'key' => 'gdpr', 'values' => ['auto' => 'automatic'], 'default' => 'automatic'],
        'cache_interval' => ['option' => 'sbsw_settings', 'key' => 'cache_cron_interval', 'default' => '1hour'],
        'clear_cache' => ['ajax' => 'sbsw_clear_feed_cache'],
        // fill: a released save from another tab never posted it, so Settings::get_defaults() stored a real false.
        'custom_templates' => ['option' => 'sbsw_settings', 'key' => 'customtemplates', 'on' => 'true', 'off' => 'false', 'fill' => \false],
        // The design's Advanced / Troubleshooting row (social-wall-settings.html, data-key ajaxtheme). fill: as custom_templates.
        'ajax_theme' => ['option' => 'sbsw_settings', 'key' => 'ajaxtheme', 'on' => 'true', 'off' => 'false', 'fill' => \false],
        // plain: the old save ran sanitize_text_field on every key (src/Admin/Services/Ajax.php save_settings).
        'custom_css' => ['copy' => ['option' => 'sbsw_settings', 'key' => 'custom_css'], 'plain' => \true],
        'custom_js' => ['copy' => ['option' => 'sbsw_settings', 'key' => 'custom_js'], 'plain' => \true],
    ],
    // Released Settings::save stored wp_parse_args( posted, Settings::get() ): every default plus the license and GDPR
    // detection values get() adds (src/Admin/Settings.php get, save, get_defaults). Missing keys only; stored keys stay.
    'fill_keys' => ['sbsw_settings' => ['custom_css' => '', 'custom_js' => '']],
    // get() set these from the live values on every call, so each released save rewrote them (src/Admin/Settings.php get).
    'refresh_keys' => ['sbsw_settings' => [
        'license_status' => \get_option('sbsw_license_status', 'inactive'),
        // License::get_license_status()
        'license_key' => \get_option('sbsw_license_key', ''),
        // License::get_license_key()
        'gdpr_plugin_detected' => \class_exists($sbsw_gdpr) ? $sbsw_gdpr::gdpr_plugins_active() : \false,
    ]],
    // The released page always posted license_key (General tab), so Settings::save created sbsw_license_key.
    'fill_options' => ['sbsw_license_key' => ''],
    'sections' => ['preserve-settings' => ['label' => 'Uninstall', 'description' => 'What survives if the plugin is removed.'], 'gdpr' => ['description' => 'Consent handling for the walls on your site.'], 'caching' => ['description' => 'How often walls check {platform} for new posts. Each platform plugin fetches its own posts on its own schedule.'], 'appearance' => ['description' => 'How walls are rendered. Layout, colors and post styling live in Customize.'], 'custom-code' => ['description' => 'Site-wide CSS and JS for walls live in WPCode snippets.'], 'troubleshooting' => ['description' => 'Compatibility workarounds for themes that need them.']],
    // The released GDPR help per option (assets/src/components/Settings/tabs/Feeds.js): without a consent plugin every option shows the no-plugin text.
    'gdpr_notice' => ['domain' => 'social-wall', 'yes' => 'No requests will be made to third-party websites. To accommodate this, some features of the plugin will be limited.', 'no' => 'The plugin will function as normal and load images and videos directly from Instagram', 'auto_none' => 'No GDPR consent plugin detected. Install a compatible {a}GDPR consent plugin{/a}, or manually enable the setting to display a GDPR compliant version of the feed to all visitors.', 'auto_none_args' => ['https://smashballoon.com/doc/instagram-feed-gdpr-compliance/?instagram&utm_campaign=social-wall&utm_source=settings&utm_medium=docs'], 'auto_none_link' => ' href="%s" target="_blank" class="sw-underline"', 'detect' => 'Smashballoon\TwitterFeed\Vendor\SB\SocialWall\GDPR_Integrations::gdpr_plugins_active', 'limited_when_detected' => \true, 'none_everywhere' => \true, 'limited' => ['headline' => 'Features that would be disabled or limited include: ', 'items' => ['Only local images (not from Instagram\'s CDN) will be displayed in the feed.', 'Placeholder blank images will be displayed until images are available.', 'To view videos, visitors will click a link to view the video on Instagram.', 'Carousel posts will only show the first image in the lightbox.', 'The maximum image resolution will be 640 pixels wide in the lightbox.']]],
    'copy' => ['preserve_settings' => ['help' => 'Keep your walls and settings even if the plugin is uninstalled. Feeds and sources live in their own plugins and are never touched.'], 'gdpr' => ['help' => 'Only load wall assets after visitors give consent. Automatic detects your consent plugin. Per-platform consent handling stays in each feed plugin.'], 'cache_interval' => ['help' => 'How often walls check for new posts in the background. Changing this resets the check schedule.'], 'ajax_theme' => ['help' => 'Workaround for themes that load content with AJAX and skip wall scripts. Leave off unless your theme author confirms it\'s needed.'], 'clear_cache' => ['label' => 'Refresh walls now', 'help' => 'Pulls the newest posts from {platform} into every wall right away.'], 'custom_templates' => ['help' => 'Use HTML templates from your theme folder instead of the built-in wall markup.'], 'install_wpcode' => ['help' => 'Add custom CSS and JavaScript for your walls as managed snippets. Ready-made Smash Balloon snippets appear here once WPCode is active.'], 'custom_css' => ['help' => 'CSS added to every page with a wall. For new styles, use WPCode snippets under Customization → Code.'], 'custom_js' => ['help' => 'JavaScript added to every page with a wall. For new code, use WPCode snippets under Customization → Code.']],
    'omit' => ['sources', 'import_feed', 'export_feed', 'usage_tracking', 'delete_platform_data', 'cache_status', 'cache_duration', 'image_optimization', 'enqueue_js_in_head', 'show_credit', 'locale', 'translations', 'admin_error_notice', 'email_reports', 'email_day', 'email_addresses', 'reset_error_log', 'js_image_loading'],
];
