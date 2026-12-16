<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * Instagram Feed settings map: binds the shared schema to the option keys the plugin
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
return [
    'name' => 'Instagram Feed',
    'platform' => 'Instagram',
    'items' => 'posts',
    'item' => 'post',
    'nonce' => 'sbi-admin',
    'nonce_field' => 'nonce',
    // Old page save action, kept as an alias (SettingsPage::ajax_legacy_save): its payload names, as sbi_save_settings read them.
    'legacy' => ['save' => ['sbi_save_settings' => [
        'root' => 'model',
        'fields' => [
            'general.preserveSettings' => 'sb_instagram_settings[sb_instagram_preserve_settings]',
            'feeds.gdpr' => 'sb_instagram_settings[gdpr]',
            'feeds.cronInterval' => 'sb_instagram_settings[sbi_cache_cron_interval]',
            'feeds.cronTime' => 'sb_instagram_settings[sbi_cache_cron_time]',
            'feeds.cronAmPm' => 'sb_instagram_settings[sbi_cache_cron_am_pm]',
            'advanced.sbi_ajax' => 'sb_instagram_settings[sb_instagram_ajax_theme]',
            'advanced.sbi_enable_resize' => 'sb_instagram_settings[sb_instagram_disable_resize]',
            'advanced.image_format' => 'sb_instagram_settings[image_format]',
            'advanced.sbi_enqueue_js_in_head' => 'sb_instagram_settings[enqueue_js_in_head]',
            'advanced.sbi_enqueue_css_in_shortcode' => 'sb_instagram_settings[enqueue_css_in_shortcode]',
            'advanced.sbi_enable_js_image_loading' => 'sb_instagram_settings[disable_js_image_loading]',
            'advanced.enable_admin_notice' => 'sb_instagram_settings[disable_admin_notice]',
            'advanced.enable_email_report' => 'sb_instagram_settings[enable_email_report]',
            'advanced.sbi_ajax_initial' => 'sb_instagram_settings[sb_ajax_initial]',
            'advanced.sb_ajax_initial' => 'sb_instagram_settings[sb_ajax_initial]',
            // the Free model's name for it
            'advanced.sbi_ai_write_enabled' => 'sb_instagram_settings[sb_instagram_ai_write_enabled]',
            'advanced.email_notification' => 'sb_instagram_settings[email_notification]',
            'advanced.email_notification_addresses' => 'sb_instagram_settings[email_notification_addresses]',
            'advanced.sbi_swipeview_enabled' => 'sb_instagram_settings[sbi_swipeview_enabled]',
            'advanced.usage_tracking' => 'sbi_usage_tracking[enabled]',
        ],
        // No control on the new page (custom code moved, legacy CSS deprecated): written as the old handler did.
        'raw' => ['feeds.customCSS' => ['sb_instagram_settings', 'sb_instagram_custom_css', 'code'], 'feeds.customJS' => ['sb_instagram_settings', 'sb_instagram_custom_js', 'code'], 'advanced.enqueue_legacy_css' => ['sb_instagram_settings', 'enqueue_legacy_css', 'bool']],
        'consent' => \true,
        // Released AI write handling: Free reconciled a stale tab with the loaded marker (reconcile_ai_write_toggle), Pro took the
        // posted value as is (SBI_Global_Settings.php v6.17.1:145), and both read a missing key as off (! empty()).
        'ai_reconcile' => !\defined('SBI_TAGGED_PREFIX'),
        'absent_off' => ['advanced.sbi_ai_write_enabled'],
        // The released save's license step on the plain POST field (Pro handleLicenseKeyUpdates :212-246, Free inline :104-126).
        'after' => static function (array $post) {
            $key = \sanitize_text_field(isset($post['sbi_license_key']) ? (string) $post['sbi_license_key'] : '');
            if ('inactive' === \get_option('sbi_license_status')) {
                if ('' === $key) {
                    \delete_option('sbi_license_key');
                    \delete_option('sbi_license_data');
                    \delete_option('sbi_license_status');
                } else {
                    \update_option('sbi_license_key', $key);
                }
                return;
            }
            $stored = \trim((string) \get_option('sbi_license_key', ''));
            $stored = \defined('SBI_TAGGED_PREFIX') ? $stored : \sanitize_key($stored);
            // Free sanitize_key()ed the stored key
            if ('' === $key && '' !== $stored) {
                \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Schema::call('bare InstagramFeed\Admin\SBI_Global_Settings->get_license_data', [$stored, 'deactivate_license']);
                // item name: its SBI_PLUGIN_NAME default
                \delete_option('sbi_license_key');
                \delete_option('sbi_license_data');
                \delete_option('sbi_license_status');
            }
        },
        'response' => ['cronNextCheck' => 'bare InstagramFeed\Admin\SBI_Global_Settings->get_cron_next_check', 'aiWriteEnabled' => ['sb_instagram_settings', 'sb_instagram_ai_write_enabled']],
    ]], 'notices_action' => ['sbi_header_notices', 'sbi_admin_header_notices', 'sbi_admin_notices']],
    'cron' => 'sbi_feed_update',
    'wpcode' => ['instagram-feed', 'pro'],
    // WPCode library tag of the Pro Code Snippets tab (InstagramFeed\Integrations\WPCode::load_snippets); Free listed none
    'product' => 'Instagram Feed Pro',
    'license' => [
        'status' => ['option' => 'sbi_license_status'],
        'key' => ['option' => 'sbi_license_key'],
        'data' => ['option' => 'sbi_license_data'],
        'actions' => [
            'activate' => \defined('SBI_TAGGED_PREFIX') ? 'sbi_activate_license' : 'sbi_maybe_upgrade_redirect',
            // Lite "Install Pro": the old page's one click upgrade
            'deactivate' => 'sbi_deactivate_license',
            'test' => 'sbi_test_connection',
            'recheck' => 'sbi_recheck_connection',
        ],
        'args' => ['recheck' => ['option_name' => 'sbi']],
        'install' => \true,
        // Lite: the one click upgrade, labelled Install Pro as in the mockup
        // Emptied key + Save (SBI_Global_Settings::handleLicenseKeyUpdates): deactivate at the store unless the
        // status is 'inactive', then delete key, data and status.
        'remove' => ['delete' => ['sbi_license_key', 'sbi_license_data', 'sbi_license_status'], 'deactivate' => 'bare InstagramFeed\Admin\SBI_Global_Settings->get_license_data'],
        // The old page reads the state from sbi_license_data and rechecks it every 90 days on view.
        'state' => 'data',
        'msgs' => ['activate' => 'License activated', 'deactivate' => 'License Deactivated', 'test_fail' => 'Connection failed'],
        // released (SBI_Feed_Builder strings, settings Test Connection)
        'recheck' => ['stamp' => 'sbi_license_last_check_timestamp', 'days' => 90, 'call' => 'bare InstagramFeed\Admin\SBI_Global_Settings->get_license_data'],
    ],
    // MCP abilities (Free and Pro, as the plugin's development branch ships them): the AI Agents card and its write
    // toggle, on the key the old page saved; Lite also lists what Pro adds.
    'ai' => ['write' => ['option' => 'sb_instagram_settings', 'key' => 'sb_instagram_ai_write_enabled', 'on' => \true, 'off' => \false, 'default' => \false], 'upsell' => ['features' => 'Smashballoon\TwitterFeed\Vendor\InstagramFeed\Abilities\SBI_Pro_Upsell::banner_feature_names', 'url' => 'Smashballoon\TwitterFeed\Vendor\InstagramFeed\Abilities\SBI_Pro_Upsell::upgrade_url']],
    'utm' => 'instagram-%s',
    // utm_campaign of the released settings screen links, %s = plan
    'urls' => [
        'upgrade' => 'https://smashballoon.com/instagram-feed/pricing/',
        'upgrade_license' => 'https://smashballoon.com/instagram-feed/pricing/?upgrade=true',
        // the released license row's Upgrade link, sent with the stored key (SBI_Global_Settings::$upgrade_url)
        // The rail's second link is the released footer banner button (SMASH-989): See Pro plans, sent as is (it carries its UTMs).
        'demo' => 'https://smashballoon.com/instagram-feed/instagram-lite-upgrade/?utm_campaign=instagram-free&utm_source=settings&utm_medium=footer-banner&utm_content=SeeProPlans',
        'features' => 'https://smashballoon.com/instagram-feed/features/',
        'gdpr_doc' => 'https://smashballoon.com/doc/instagram-feed-gdpr-compliance/',
    ],
    'sources' => ['connect' => '&connect_source=1', 'shortcode' => 'instagram-feed', 'table' => 'sbi_sources', 'feeds' => 'sbi_feeds', 'delete' => 'sbi_feed_saver_manager_delete_source', 'personal' => 'sbi_update_personal_account', 'page' => 'sbi-feed-builder', 'columns' => [
        // The old Manage Sources errors: SBI_Feed_Builder::get_source_list().
        'status' => ['select' => ['error', 'access_token', 'info'], 'check' => static function (array $row) {
            // Pro namespaces the class, Free keeps it global.
            $enc = \implode('\\', ['InstagramFeed', 'SB_Instagram_Data_Encryption']);
            return \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Sources::token_error($row, \class_exists($enc) ? $enc : 'SB_Instagram_Data_Encryption');
        }],
        // The builder's picture and type label: SBI_Feed_Builder::get_source_list() + sources-list-popup.php.
        'card' => static function (array $row) {
            $enc = \implode('\\', ['InstagramFeed', 'SB_Instagram_Data_Encryption']);
            $enc = \class_exists($enc) ? $enc : 'SB_Instagram_Data_Encryption';
            // Free keeps the class global
            $account = 'SB_Instagram_Connected_Account';
            // variables and implode, not class literals: php-scoper prefixes those in every other plugin's copy
            $parse = 'SB_Instagram_Parse';
            $info = '' !== $row['info'] && \class_exists($enc) ? \json_decode((new $enc())->decrypt($row['info']), \true) : [];
            $info = \is_array($info) ? $info : [];
            if (\is_callable([$account, 'local_avatar_exists']) && \call_user_func([$account, 'local_avatar_exists'], $row['username'])) {
                $info['local_avatar_url'] = \call_user_func([$account, 'get_local_avatar_url'], $row['username']);
            }
            return [
                // Personal accounts: the old gear's Add / Update Avatar and Bio (settings general.php, sbi_update_personal_account).
                'name' => '@' . \ltrim((string) $row['username'], '@'),
                'personal' => 'basic' === $row['account_type'] ? ['bio' => isset($info['biography']) ? (string) $info['biography'] : '', 'set' => !empty($info['biography']) || !empty($info['local_avatar_url'])] : null,
                'avatar' => \is_callable([$parse, 'get_avatar']) ? \call_user_func([$parse, 'get_avatar'], $info, ['gdpr' => 'no']) : '',
                'type' => !empty($info['account_type']) ? \ucwords(\strtolower(\str_replace('_', ' ', $info['account_type']))) : 'Business Advanced',
            ];
        },
    ]],
    'feeds_table' => 'sbi_feeds',
    // Every released save wrote [ enabled, last_send ] (SBI_Global_Settings.php v6.17.1:168-183): last_send kept or 0, and on a first save the
    // option is created with the edition default the page showed.
    // sb_instagram_settings: every released save posted the whole model and wrote each of these keys (Pro v6.17.1:116-157, Free
    // v6.17.1:143-181), from sbi_defaults() when not stored yet. Custom CSS / JS only for unfiltered_html users, swipe view only on Pro.
    'autoload_off' => ['sbi_usage_tracking'],
    // the released save wrote it with autoload off (SBI_Global_Settings.php v6.17.1:193-200)
    'fill_keys' => ['sbi_usage_tracking' => ['enabled' => \defined('SBI_TAGGED_PREFIX'), 'last_send' => 0], 'sb_instagram_settings' => ['sb_instagram_preserve_settings' => '', 'gdpr' => 'auto', 'sbi_cache_cron_interval' => '12hours', 'sbi_cache_cron_time' => '1', 'sbi_cache_cron_am_pm' => 'am', 'sb_instagram_ajax_theme' => '', 'sb_instagram_disable_resize' => \false, 'image_format' => 'webp', 'sb_ajax_initial' => \false, 'enqueue_js_in_head' => \false, 'enqueue_css_in_shortcode' => \false, 'disable_js_image_loading' => \false, 'disable_admin_notice' => \false, 'enable_email_report' => \true, 'enqueue_legacy_css' => \false, 'sb_instagram_ai_write_enabled' => \false, 'email_notification' => 'monday', 'email_notification_addresses' => \get_option('admin_email')] + (\defined('SBI_TAGGED_PREFIX') ? ['sbi_swipeview_enabled' => \true] : []) + (\function_exists('current_user_can') && \current_user_can('unfiltered_html') ? ['sb_instagram_custom_css' => '', 'sb_instagram_custom_js' => ''] : [])],
    // Every released save ran SBI_Consent::update( flags ) (SBI_Global_Settings.php v6.17.1 Free:215-222, Pro:160-167; SBI_Consent is
    // ConsentManager's alias): with no Pro active it stored both flags as '1' / '', so a first save created them as ''.
    'fill_options' => \class_exists(\Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Consent\ConsentManager::class) && !\Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Consent\ConsentManager::is_locked_by_pro() ? ['sbc_data_sharing_consent' => '', 'sbc_in_plugin_notifications' => ''] : [],
    'bind' => [
        'import_feed' => ['ajax' => 'sbi_import_settings_json'],
        'export_feed' => ['ajax' => 'sbi_export_settings_json', 'method' => 'get', 'cap' => ['manage_instagram_feed_options', 'sbi_settings_pages_capability']],
        // the handler's own check (sbi_current_user_can), not the menu's manage_custom_instagram_feed_options; reads $_GET['feed_id']
        'preserve_settings' => ['option' => 'sb_instagram_settings', 'key' => 'sb_instagram_preserve_settings', 'on' => \true, 'off' => \false, 'fill' => ''],
        // sbi_defaults() '': the released first save posted it untouched
        'gdpr' => ['option' => 'sb_instagram_settings', 'key' => 'gdpr', 'default' => 'auto'],
        'usage_tracking' => ['option' => 'sbi_usage_tracking', 'key' => 'enabled', 'on' => \true, 'off' => \false, 'default' => \defined('SBI_TAGGED_PREFIX')],
        // UsageTracking\Config::DEFAULT_ENABLED: true on Pro, false on Lite.
        'delete_platform_data' => ['ajax' => 'sbi_dpa_reset'],
        'cache_interval' => ['option' => 'sb_instagram_settings', 'key' => 'sbi_cache_cron_interval', 'default' => '12hours'],
        'cache_time' => ['option' => 'sb_instagram_settings', 'key' => 'sbi_cache_cron_time', 'default' => '1'],
        'cache_ampm' => ['option' => 'sb_instagram_settings', 'key' => 'sbi_cache_cron_am_pm', 'default' => 'am'],
        'clear_cache' => ['ajax' => 'sbi_clear_cache'],
        'reset_image_storage' => ['ajax' => 'sbi_clear_image_resize_cache'],
        'image_optimization' => ['option' => 'sb_instagram_settings', 'key' => 'sb_instagram_disable_resize', 'on' => \false, 'off' => \true],
        'enqueue_js_in_head' => ['option' => 'sb_instagram_settings', 'key' => 'enqueue_js_in_head', 'on' => \true, 'off' => \false],
        'admin_error_notice' => ['option' => 'sb_instagram_settings', 'key' => 'disable_admin_notice', 'on' => \false, 'off' => \true],
        'email_reports' => ['option' => 'sb_instagram_settings', 'key' => 'enable_email_report', 'on' => \true, 'off' => \false, 'default' => \true],
        // sbi_defaults(), which sbi_get_database_settings() merges in
        'email_day' => ['option' => 'sb_instagram_settings', 'key' => 'email_notification', 'default' => 'monday'],
        'email_addresses' => ['option' => 'sb_instagram_settings', 'key' => 'email_notification_addresses', 'default' => \get_option('admin_email')],
        // sbi_defaults(), and where reports go when empty
        'reset_error_log' => ['ajax' => 'sbi_clear_error_log'],
        'js_image_loading' => ['option' => 'sb_instagram_settings', 'key' => 'disable_js_image_loading', 'on' => \false, 'off' => \true],
        'ajax_theme' => ['option' => 'sb_instagram_settings', 'key' => 'sb_instagram_ajax_theme', 'on' => '1', 'off' => ''],
        'custom_css' => ['copy' => ['option' => 'sb_instagram_settings', 'key' => 'sb_instagram_custom_css']],
        'custom_js' => ['copy' => ['option' => 'sb_instagram_settings', 'key' => 'sb_instagram_custom_js']],
    ],
    'sections' => ['sources' => ['description' => 'Add or remove connected {platform} accounts.']],
    // The released GDPR help per option (admin/views/settings/tab/feeds.php, SBI_Global_Settings gdprBox and get_gdpr_auto_info()).
    // A detected consent plugin shows its name and the list toggle; the released 'someFacebook' line resolved to nothing here.
    'gdpr_notice' => ['domain' => 'instagram-feed', 'yes' => 'No requests will be made to third-party websites. To accommodate this, some features of the plugin will be limited.', 'no' => 'The plugin will function as normal and load images and videos directly from Instagram', 'auto_none' => ['free' => 'No GDPR consent plugin detected. Install a compatible GDPR consent %s, or manually enable the setting to display a GDPR compliant version of the feed to all visitors.', 'pro' => 'No GDPR consent plugin detected. Install a compatible {a}GDPR consent plugin{/a}, or manually enable the setting to display a GDPR compliant version of the feed to all visitors.'], 'auto_none_args' => ['free' => ['{a}plugin{/a}'], 'pro' => ['https://smashballoon.com/doc/instagram-feed-gdpr-compliance/?instagram&utm_campaign=instagram-pro&utm_source=settings&utm_medium=docs']], 'auto_none_link' => ['free' => ' href="https://smashballoon.com/doc/instagram-feed-gdpr-compliance/?instagram&utm_campaign=instagram-free&utm_source=settings&utm_medium=docs" target="_blank" rel="noopener"', 'pro' => ' href="%s" target="_blank"'], 'detect' => 'SB_Instagram_GDPR_Integrations::gdpr_plugins_active', 'limited_when_detected' => \true, 'limited' => ['headline' => 'Features that would be disabled or limited include: ', 'items' => ['free' => ['Only local images (not from Instagram\'s CDN) will be displayed in the feed.', 'Placeholder blank images will be displayed until images are available.', 'Video posts will link to the post on Instagram.com for visitors to watch.', 'Carousel posts will only show the first image in the lightbox.', 'The maximum image resolution will be 640 pixels wide in the lightbox.'], 'pro' => ['Only local images (not from Instagram\'s CDN) will be displayed in the feed.', 'Placeholder blank images will be displayed until images are available.', 'To view videos, visitors will click a link to view the video on Instagram.', 'Carousel posts will only show the first image in the lightbox.', 'The maximum image resolution will be 640 pixels wide in the lightbox.']]]],
    'copy' => ['delete_platform_data' => ['help' => 'Permanently removes all connected accounts, cached posts and stored images this plugin has saved.'], 'cache_interval' => ['options' => [['value' => '30mins', 'label' => 'Every 30 minutes'], ['value' => '1hour', 'label' => 'Every hour'], ['value' => '12hours', 'label' => 'Every 12 hours'], ['value' => '24hours', 'label' => 'Every 24 hours']]]],
    'omit' => ['cache_status', 'cache_duration', 'custom_templates', 'show_credit', 'locale', 'translations'],
    'extra' => [
        // Kept from the old page, not in the mockup (Pro): the tier upgrade banner (general.php sb-propro-box), shown while
        // SBI_Upgrader_Pro has flagged an upgraded license. Update Plugin posts the old sbi_maybe_upgrade_redirect (the plugin
        // uses its stored key) and follows the URL it answers with.
        ['section' => 'license', 'tab' => 'general', 'after' => 'license', 'control' => ['type' => 'action', 'key' => 'propro_upgrade', 'kept' => \true, 'plan' => 'pro', 'label' => 'Congratulations! You have upgraded to a higher Instagram Feeds plan', 'help' => 'Please update the plugin by clicking the button on the right for changes to take effect.', 'buttonLabel' => 'Update Plugin', 'variant' => 'primary', 'when_stored_only' => ['option' => 'sbi_islicence_upgraded'], 'bind' => ['ajax' => 'sbi_maybe_upgrade_redirect']]],
        // Kept from the old page, not in the mockup (Pro): the Reels swipe viewer.
        ['section' => 'media', 'tab' => 'performance', 'after' => 'image_format', 'control' => ['type' => 'toggle', 'key' => 'swipeview', 'kept' => \true, 'plan' => 'pro', 'label' => 'Swipe view for Reels', 'help' => 'Opens Reels in a full-screen, swipeable viewer instead of the standard lightbox. Turn this off to restore the classic lightbox for Reels.', 'bind' => ['option' => 'sb_instagram_settings', 'key' => 'sbi_swipeview_enabled', 'on' => \true, 'off' => \false, 'default' => \true]]],
        ['section' => 'caching', 'tab' => 'performance', 'after' => 'clear_cache', 'control' => ['type' => 'toggle', 'key' => 'ajax_initial', 'label' => 'Load posts after the page', 'help' => 'Fetches the first posts in a separate request once the page renders, so page-caching plugins can’t serve a stale feed. Posts appear a moment later.', 'bind' => ['option' => 'sb_instagram_settings', 'key' => 'sb_ajax_initial', 'on' => \true, 'off' => \false]]],
        ['section' => 'media', 'tab' => 'performance', 'after' => 'image_optimization', 'control' => ['type' => 'select', 'options' => [['value' => 'webp', 'label' => 'WebP'], ['value' => 'jpg', 'label' => 'JPG']], 'key' => 'image_format', 'label' => 'Default image format', 'help' => 'The format used for locally stored copies. WebP is smaller; use JPG if your server can\'t create WebP files.', 'condition' => ['image_optimization' => [\true]], 'bind' => ['option' => 'sb_instagram_settings', 'key' => 'image_format', 'default' => 'webp']]],
        ['section' => 'scripts', 'tab' => 'performance', 'after' => 'enqueue_js_in_head', 'control' => ['type' => 'toggle', 'key' => 'enqueue_css_in_shortcode', 'label' => 'Load styles only on feed pages', 'help' => 'Skips the feed stylesheet on pages that don’t show a feed. Off, it loads site-wide.', 'bind' => ['option' => 'sb_instagram_settings', 'key' => 'enqueue_css_in_shortcode', 'on' => \true, 'off' => \false]]],
        // The design's Deprecated card (instagram-settings.html, Advanced > Deprecated, data-key enqueue_legacy_css): frozen, the saved
        // value keeps loading css/legacy/ (Util::sbi_legacy_css_enabled) until it is removed; Reset to defaults / Restore change it.
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => null, 'control' => ['type' => 'toggle', 'key' => 'legacy_css', 'disabled' => \true, 'label' => 'Use legacy CSS', 'help' => 'Revert to the stylesheet used before version 6.3 if your customizations depend on the old class names.', 'bind' => ['option' => 'sb_instagram_settings', 'key' => 'enqueue_legacy_css', 'on' => \true, 'off' => \false]]],
    ],
    'rail' => ['logo' => 'ig-logo.svg', 'logo_size' => 36, 'kicker' => 'Grow followers and engagement', 'product' => 'Instagram Feed Pro', 'features' => ['Add social proof with hashtag and tagged feeds', 'Sell straight from your feed with shoppable posts', 'Style your feed with carousel and masonry layouts', 'View photos and videos in a popup lightbox', 'Filter out the posts you don’t want shown', 'Show likes and comments', 'Priority support'], 'more' => 'Plus 20+ more Pro features', 'demo_label' => 'See Pro plans'],
];
