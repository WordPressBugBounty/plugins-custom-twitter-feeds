<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * YouTube Feed settings map: binds the shared schema to the option keys the plugin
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
// The license tier class comes from the customizer package, unscoped in every build: named through implode so php-scoper leaves it.
$sby_cpt = ['call' => 'new ' . \implode('\\', ['Smashballoon', 'Customizer', 'YouTube_License_Tier']) . '->tier_features', 'has' => 'convert_videos_to_cpt'];
// What the released save (SettingsPage::handle_settings_update, SBY_Settings::update_settings) wrote on top of the posted
// fields: sby_get_database_settings(), i.e. every sby_settings_defaults() key, plus the SBY_Settings constructor's
// caching_type 'background' and showheader false when no account or API key is stored (SBY_Settings.php:112-127, v2.12.1).
$sby_db = \function_exists('get_option') ? (array) \get_option('sby_settings', []) : [];
$sby_defs = 'sby_settings_defaults';
// Variable, not literal: php-scoper prefixes function_exists() literals, so the check never found it.
$sby_fill = (\function_exists($sby_defs) ? $sby_defs() : []) + ['preserve_settings' => \false, 'api_key' => ''];
// the General tab (the released landing route) always posted these two
$sby_fill = ['action' => 'sby_update_settings', 'caching_type' => 'background'] + (empty($sby_db['connected_accounts']) && empty($sby_db['api_key']) ? ['showheader' => \false] : []) + $sby_fill;
return [
    'name' => 'YouTube Feed',
    'platform' => 'YouTube',
    'items' => 'videos',
    'item' => 'video',
    'nonce' => 'sby-admin',
    'nonce_field' => 'nonce',
    // Old page: save action kept as an alias (stored keys posted flat, single video details as single_video_info_*),
    // and its JS settings object filter still runs on the page.
    'legacy' => [
        'save' => ['sby_update_settings' => [
            'stored' => ['sby_settings'],
            'code' => 'slashcode',
            // custom code stored slashed, as the old handler
            'response' => ['aiWriteEnabled' => ['sby_settings', 'sby_ai_write_enabled']],
            'rest' => 'text',
            // the old handler stored every posted value as text, 'true'/'false' as bools
            // What else SettingsPage::handle_settings_update + SBY_Settings::update_settings did (v2.12.1 SettingsPage.php:49-111,
            // SBY_Settings.php:110-127, 787-797): merged EVERY posted key (not only known ones) over sby_get_database_settings()
            // as the constructor left it, and always rewrote sby_videos_settings from the single_video_info_* fields.
            // Custom code stays remove-only (generic), MCP write access keeps the generic stale-tab reconcile.
            'after' => static function (array $post) {
                $db = (array) \get_option('sby_settings', []);
                $defs = 'sby_settings_defaults';
                // Variable, not literal (php-scoper).
                $settings = \function_exists($defs) ? $defs() : [];
                $settings = \array_merge($settings, $db);
                if (isset($settings['num'])) {
                    $settings['num'] = \min(9999, \abs((int) $settings['num']));
                    // absint()
                    $settings['nummobile'] = $settings['num'];
                }
                $settings['caching_type'] = 'background';
                if (empty($db['connected_accounts']) && empty($db['api_key'])) {
                    $settings['showheader'] = \false;
                }
                $include = [];
                $status = 'draft';
                foreach ($post as $key => $value) {
                    if (!\is_scalar($value) || \in_array($key, ['nonce', 'custom_css', 'custom_js', 'sby_ai_write_enabled', 'sby_ai_write_enabled_loaded'], \true)) {
                        continue;
                    }
                    if (0 === \strpos($key, 'single_video_info_')) {
                        $name = \substr($key, 18);
                        if ('post_status' === $name) {
                            $status = \sanitize_text_field((string) $value);
                        } elseif ('true' === $value) {
                            $include[] = $name;
                        }
                    } elseif ('action' !== $key && \array_key_exists($key, $db)) {
                        continue;
                        // The shared save handles these existing settings.
                    }
                    // The released handler also merged the posted action and single-video fields into sby_settings.
                    $value = \sanitize_text_field((string) $value);
                    $settings[$key] = 'true' === $value ? \true : ('false' === $value ? \false : $value);
                }
                if ($settings !== $db) {
                    \update_option('sby_settings', $settings);
                }
                \update_option('sby_videos_settings', ['include' => $include, 'post_status' => $status]);
                \wp_clear_scheduled_hook('sby_feed_update');
            },
            'fields' => ['single_video_info_post_status' => 'sby_videos_settings[post_status]', 'single_video_info_title' => 'sby_videos_settings[include][title]', 'single_video_info_user' => 'sby_videos_settings[include][user]', 'single_video_info_views' => 'sby_videos_settings[include][views]', 'single_video_info_date' => 'sby_videos_settings[include][date]', 'single_video_info_countdown' => 'sby_videos_settings[include][countdown]', 'single_video_info_stats' => 'sby_videos_settings[include][stats]'],
        ]],
        'localize' => ['sby_settings', 'sby_localized_settings', 'sby_settings'],
        // JS global, filter, option for settings
        'notices' => 'new SmashBalloon\YouTubeFeed\Admin\SBY_Notifications->output_return',
    ],
    'cron' => 'sby_feed_update',
    'fill_keys' => ['sby_settings' => $sby_fill],
    'product' => 'YouTube Feed Pro',
    'license' => [
        'status' => ['option' => 'sby_license_status'],
        'install' => \true,
        // Lite: the one click upgrade, labelled Install Pro as in the mockup
        'key' => ['option' => 'sby_license_key'],
        'data' => ['option' => 'sby_license_data'],
        'remove' => ['set' => [['sby_license_key', null]], 'only' => 'inactive'],
        // emptied on the deactivated card + Save: only the key goes ('' as Social Wall), status and data stay as Deactivate left them
        'status_text' => ['invalid' => 'Your %s license is Invalid!'],
        // released LicenseSection statusText
        'msgs' => ['activate' => 'License activated', 'deactivate' => 'License Deactivated', 'test_fail' => 'Connection failed'],
        // released
        'lite_key' => \true,
        // the Lite page showed a stored active key with Deactivate, as the released Free build
        'actions' => [
            'activate' => \defined('SBY_PRO') && \SBY_PRO ? 'sby_license_activation' : 'sby_maybe_upgrade_redirect',
            // Lite "Install Pro": the old page's one click upgrade
            'deactivate' => 'sby_license_deactivation',
            'test' => 'sby_check_connection',
            'recheck' => 'sby_recheck_connection',
        ],
        'recheck_always' => \true,
    ],
    // MCP abilities (Free and Pro, as the plugin's development branch ships them): the AI Agents card and its write
    // toggle, on the key the old page saved; Lite also lists what Pro adds.
    'ai' => ['write' => ['option' => 'sby_settings', 'key' => 'sby_ai_write_enabled', 'on' => \true, 'off' => \false, 'default' => \false], 'upsell' => ['features' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\YouTubeFeed\Abilities\SBY_Pro_Upsell::banner_feature_names', 'url' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\YouTubeFeed\Abilities\SBY_Pro_Upsell::upgrade_url']],
    'utm' => 'youtube-%s',
    // utm_campaign of the released settings screen links, %s = plan
    'urls' => [
        'upgrade' => 'https://smashballoon.com/youtube-feed/pricing/',
        'upgrade_license' => 'https://smashballoon.com/youtube-feed/youtube-lite-upgrade/?upgrade=true',
        // the released license row's Upgrade link, sent with the stored key
        'demo' => 'https://smashballoon.com/youtube-feed/demo/',
        'features' => 'https://smashballoon.com/youtube-feed/features/',
        'gdpr_doc' => 'https://smashballoon.com/doc/feeds-for-youtube-gdpr-compliance/',
    ],
    'feeds_table' => 'sby_feeds',
    'plan' => ['translations' => 'pro'],
    'strings' => [
        ['label' => 'views', 'fields' => [['field' => ['option' => 'sby_settings', 'key' => 'viewstext', 'slashed' => \true], 'placeholder' => 'views']], 'help' => 'After view counts, e.g. “392K views”'],
        ['label' => 'Watch Now', 'fields' => [['field' => ['option' => 'sby_settings', 'key' => 'watchnowtext', 'slashed' => \true], 'placeholder' => 'Watch Now']], 'help' => 'Call to action while a video streams live'],
        ['label' => 'ago', 'fields' => [['field' => ['option' => 'sby_settings', 'key' => 'agotext', 'slashed' => \true], 'placeholder' => 'ago']], 'help' => 'Timestamp suffix, e.g. “3 days ago”'],
        ['group' => 'Live streams', 'more' => \true],
        ['label' => 'Streaming live', 'fields' => [['field' => ['option' => 'sby_settings', 'key' => 'beforedatetext', 'slashed' => \true], 'placeholder' => 'Streaming live']], 'help' => 'Shown before a live stream’s date', 'more' => \true],
        ['label' => 'Streaming live in', 'fields' => [['field' => ['option' => 'sby_settings', 'key' => 'beforestreamtimetext', 'slashed' => \true], 'placeholder' => 'Streaming live in']], 'help' => 'Shown before the countdown to a stream', 'more' => \true],
        ['group' => 'Counts & stats', 'more' => \true],
        ['label' => 'K', 'fields' => [['field' => ['option' => 'sby_settings', 'key' => 'thousandstext', 'slashed' => \true], 'placeholder' => 'K', 'aria' => 'Translation for the thousands abbreviation']], 'help' => 'Thousands abbreviation, e.g. “392K views”', 'more' => \true],
        ['label' => 'M', 'fields' => [['field' => ['option' => 'sby_settings', 'key' => 'millionstext', 'slashed' => \true], 'placeholder' => 'M', 'aria' => 'Translation for the millions abbreviation']], 'help' => 'Millions abbreviation, e.g. “4.2M views”', 'more' => \true],
        ['group' => 'Timestamps', 'more' => \true],
        ['label' => 'minutes', 'fields' => [['field' => ['option' => 'sby_settings', 'key' => 'minutestext', 'slashed' => \true], 'placeholder' => 'minutes']], 'help' => 'Timestamp and video length unit', 'more' => \true],
        // one box, as the design; a stored minutetext keeps working
        ['label' => 'hours', 'fields' => [['field' => ['option' => 'sby_settings', 'key' => 'hourstext', 'slashed' => \true], 'placeholder' => 'hours']], 'help' => 'Timestamp and video length unit', 'more' => \true],
    ],
    'bind' => [
        'install_wpconsent' => ['install_ajax' => 'sby_install_wpconsent', 'activate_ajax' => ['wpconsent-cookies-banner-privacy-suite/wpconsent.php' => 'sby_activate_wpconsent']],
        'import_feed' => ['ajax' => 'sby_do_feed_import'],
        'export_feed' => ['export' => 'sby'],
        // {feedName, ...settings} as sby-feed-<id>.json, like the old page
        'preserve_settings' => ['option' => 'sby_settings', 'key' => 'preserve_settings', 'on' => \true, 'off' => \false],
        'gdpr' => ['option' => 'sby_settings', 'key' => 'gdpr', 'default' => 'auto'],
        'usage_tracking' => ['option' => 'sby_settings', 'key' => 'usagetracking', 'on' => \true, 'off' => \false, 'default' => \defined('SBY_PRO') && \true === \SBY_PRO, 'fill' => null],
        // fill null: not in the released defaults, only posted with the Advanced tab open; UsageTracking\Config::is_enabled(): an absent key is on for Pro, off for Free
        'cache_interval' => ['option' => 'sby_settings', 'key' => 'cache_cron_interval', 'default' => '1hour'],
        'cache_time' => ['option' => 'sby_settings', 'key' => 'cache_cron_time', 'default' => '1', 'fill' => '1:00'],
        // a first save stores the released sby defaults '1:00'; the old select stored the hour (1-12); a stored '1:00' default stays selectable
        'cache_ampm' => ['option' => 'sby_settings', 'key' => 'cache_cron_am_pm', 'default' => 'am'],
        'clear_cache' => ['ajax' => 'sby_clear_cache'],
        'enqueue_js_in_head' => ['option' => 'sby_settings', 'key' => 'enqueue_js_in_head', 'on' => \true, 'off' => \false, 'fill' => null],
        // not in the released defaults, only posted with the Advanced tab open
        'custom_templates' => ['option' => 'sby_settings', 'key' => 'customtemplates', 'on' => \true, 'off' => \false],
        'ajax_theme' => ['option' => 'sby_settings', 'key' => 'ajaxtheme', 'on' => \true, 'off' => \false],
        // Stored slashed, as the old save stored $_POST; AssetsService strips them on output.
        'custom_css' => ['copy' => ['option' => 'sby_settings', 'key' => 'custom_css', 'slashed' => \true]],
        'custom_js' => ['copy' => ['option' => 'sby_settings', 'key' => 'custom_js', 'slashed' => \true]],
    ],
    'sections' => ['sources' => ['description' => 'Where your feeds pull data from. You only need one of these.'], 'appearance' => ['description' => 'How feeds look on the page.'], 'translations' => ['description' => 'The words feeds show.']],
    // The released GDPR help per option (frontend/src/components/Settings/Feeds/GDPRSection.js).
    'gdpr_notice' => [
        'domain' => 'feeds-for-youtube',
        'yes' => 'No requests will be made to third-party websites. To accommodate this, some features of the plugin will be limited.',
        'no' => 'The plugin will function as normal and load videos directly from YouTube.',
        'auto_none' => 'No GDPR consent plugin detected. Install a compatible {a}GDPR consent plugin{/a}, or manually enable the setting to display a GDPR compliant version of the feed to all visitors.',
        'auto_none_link' => " href='https://smashballoon.com/doc/feeds-for-youtube-gdpr-compliance/?youtube' target='_blank'",
        'detect' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\YouTubeFeed\SBY_GDPR_Integrations::gdpr_plugins_active',
        'auto_active' => 'detected',
        // released: '{plugin} detected'
        'limited' => ['headline' => '', 'items' => ['YouTube Player API will not be loaded.', 'Thumbnail images for videos will be displayed instead of the actual video.', 'To view videos, visitors will click on links to view the video on youtube.com.']],
    ],
    'copy' => [
        'import_feed' => ['upload' => 'feedFile'],
        // sby_do_feed_import reads $_FILES['feedFile'].
        'cache_time' => ['ariaLabel' => 'Time of day'],
        // the YouTube prototype's name for the hour select (the shared one says Start time)
        'usage_tracking' => ['help' => 'Send a weekly anonymous report about settings and site stats. Never includes access tokens, emails or user info.'],
        'gdpr' => ['help' => 'Only load the {platform} player after visitors give consent. Thumbnails link to youtube.com until then. Automatic detects your consent plugin.'],
    ],
    'omit' => ['sources', 'delete_platform_data', 'cache_status', 'cache_duration', 'image_optimization', 'show_credit', 'locale', 'admin_error_notice', 'email_reports', 'email_day', 'email_addresses', 'reset_error_log', 'js_image_loading'],
    'extra' => [
        // Kept from the old page, not in the mockup (Pro): the tier upgrade banner (LicenseSection.js), shown while the
        // upgrader has flagged an upgraded license (sby_islicence_upgraded). Update Plugin posts the old sby_maybe_upgrade_redirect (the plugin
        // uses its stored key) and follows the URL it answers with.
        ['section' => 'license', 'tab' => 'general', 'after' => 'license', 'control' => ['type' => 'action', 'key' => 'propro_upgrade', 'kept' => \true, 'plan' => 'pro', 'label' => 'Congratulations! You have upgraded to a higher YouTube Feed plan', 'help' => 'Please update the plugin by clicking the button on the right for changes to take effect.', 'buttonLabel' => 'Update Plugin', 'variant' => 'primary', 'when_stored_only' => ['option' => 'sby_islicence_upgraded'], 'bind' => ['ajax' => 'sby_maybe_upgrade_redirect']]],
        ['section' => 'sources', 'tab' => 'general', 'after' => null, 'control' => ['type' => 'group', 'controls' => [
            // Posted as api_key with Update through the plugin's own verify_api_key, which saves it.
            ['type' => 'text', 'key' => 'api_key', 'ariaLabel' => 'YouTube API key', 'masked' => \true, 'placeholder' => 'Paste API key', 'param' => 'api_key', 'value' => ['option' => 'sby_settings', 'key' => 'api_key']],
            [
                'type' => 'action',
                'buttonLabel' => 'Add',
                'key' => 'api_key_action',
                'bind' => ['ajax' => 'verify_api_key'],
                // A stored key: Update (the mockup's bordered button) checks and saves the key typed over the mask.
                'when_stored' => ['value' => ['option' => 'sby_settings', 'key' => 'api_key'], 'buttonLabel' => 'Update'],
            ],
            [
                // Remove stays, as the secondary action. verify_api_key saves an empty key as removed.
                'type' => 'action',
                'buttonLabel' => 'Remove',
                'variant' => 'quiet',
                'key' => 'api_key_remove',
                'when_stored_only' => ['option' => 'sby_settings', 'key' => 'api_key'],
                'confirm' => 'Remove the API key? Feeds that need it fall back to RSS.',
                'bind' => ['ajax' => 'verify_api_key', 'args' => ['removeApiKey' => 'true', 'api_key' => '']],
            ],
        ], 'label' => '{platform} API key', 'help' => 'Powers every feed type, plus view counts and stats.', 'link' => ['label' => 'Learn how to get a free key', 'href' => 'https://smashballoon.com/doc/youtube-api-key/', 'newline' => \true], 'badge' => ['variant' => 'rec', 'label' => 'Recommended'], 'id' => 'api_key']],
        ['section' => 'sources', 'tab' => 'general', 'after' => 'api_key', 'control' => ['type' => 'custom', 'component' => 'option_accounts', 'key' => 'connected_accounts', 'label' => 'Connected Google account', 'help' => 'Connected as {account}. Powers channel feeds only. Add a free API key to unlock more.', 'help_empty' => 'Powers channel feeds only. Add a free API key to unlock more.', 'buttonLabel' => 'Re-authenticate', 'removeLabel' => 'Disconnect account', 'connectLabel' => 'Connect', 'bind' => [
            'option' => 'sby_settings',
            'key' => 'connected_accounts',
            'name' => 'username',
            'id' => 'channel_id',
            'remove' => 'remove_connected_account',
            'no_reply' => 'ok',
            // SourcesService::ajax_remove_account answers nothing: admin-ajax's "0"
            'avatar' => 'profile_picture',
            'shortcode' => 'youtube-feed',
            'builder' => 'sby-feed-builder',
            'connect_fn' => ['Smashballoon\TwitterFeed\Vendor\Smashballoon\Customizer\Feed_Builder::oauth_connet_url', 'admin.php?page=youtube-feed-settings'],
        ], 'id' => 'connected_accounts']],
        ['section' => 'sources', 'tab' => 'general', 'after' => 'connected_accounts', 'control' => ['key' => 'rss_fallback', 'type' => 'note', 'help' => '{{icon:info}} If neither is provided, the plugin falls back to RSS.']],
        ['section' => 'gdpr', 'tab' => 'privacy', 'after' => 'install_wpconsent', 'control' => ['type' => 'toggle', 'key' => 'disablecdn', 'label' => 'Block CDN images', 'help' => 'Show a blank placeholder instead of {platform} CDN thumbnails until consent is given. Only applies when GDPR is set to Yes.', 'bind' => ['option' => 'sby_settings', 'key' => 'disablecdn', 'on' => \true, 'off' => \false]]],
        ['section' => 'translations', 'tab' => 'customization', 'after' => 'translations', 'control' => ['type' => 'group', 'controls' => [], 'id' => 'note']],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => null, 'control' => ['type' => 'toggle', 'key' => 'disable_wp_posts', 'reveals' => 'rev-vposts', 'label' => 'Store videos as WordPress posts', 'help' => 'Saves each imported video as a post so visitors can browse and watch videos on your site.', 'bind' => ['option' => 'sby_settings', 'key' => 'disable_wp_posts', 'on' => \false, 'off' => \true]], 'new_section' => ['id' => 'video-posts', 'label' => 'Video posts', 'description' => 'Videos stored as WordPress posts. Manage imported videos on the Single Videos page.', 'after' => null]],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => 'disable_wp_posts', 'control' => [
            'type' => 'select',
            'options' => [['value' => 'draft', 'label' => 'Draft'], ['value' => 'publish', 'label' => 'Published']],
            'key' => 'single_video_info_post_status',
            'requires' => $sby_cpt,
            // released: Single Videos tab only with convert_videos_to_cpt in the license tier (Tabs.js:17)
            'label' => 'Save new videos as',
            'help' => 'Imported single videos are created with this post status.',
            'condition' => ['disable_wp_posts' => [\true]],
            'plan' => 'pro',
            'bind' => ['option' => 'sby_videos_settings', 'key' => 'post_status', 'default' => 'draft'],
        ], 'new_section' => ['id' => 'video-posts', 'label' => 'Video posts', 'description' => 'Videos stored as WordPress posts. Manage imported videos on the Single Videos page.', 'after' => null]],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => 'single_video_info_post_status', 'control' => [
            'type' => 'toggle',
            'key' => 'save_featured_images',
            'requires' => $sby_cpt,
            // released: Single Videos tab only with convert_videos_to_cpt in the license tier (Tabs.js:17)
            'label' => 'Save featured images',
            'help' => 'Download video thumbnails to the media library and set them as each post\'s featured image.',
            'condition' => ['disable_wp_posts' => [\true]],
            'plan' => 'pro',
            'bind' => ['option' => 'sby_settings', 'key' => 'save_featured_images', 'on' => \true, 'off' => \false],
        ], 'new_section' => ['id' => 'video-posts', 'label' => 'Video posts', 'description' => 'Videos stored as WordPress posts. Manage imported videos on the Single Videos page.', 'after' => null]],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => 'save_featured_images', 'control' => [
            'type' => 'action',
            'buttonLabel' => 'Choose details',
            'key' => 'video_details',
            'requires' => $sby_cpt,
            // released: Single Videos tab only with convert_videos_to_cpt in the license tier (Tabs.js:17)
            'reveals' => 'sb-rev-video_details',
            'label' => 'Details shown on video posts',
            'help' => 'Title, user name, views, date, live stream countdown, and stats can each be shown or hidden.',
            'condition' => ['disable_wp_posts' => [\true]],
            'plan' => 'pro',
        ], 'new_section' => ['id' => 'video-posts', 'label' => 'Video posts', 'description' => 'Videos stored as WordPress posts. Manage imported videos on the Single Videos page.', 'after' => null]],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => 'video_details', 'control' => [
            'type' => 'toggle',
            'key' => 'video_detail_title',
            'requires' => $sby_cpt,
            // released: Single Videos tab only with convert_videos_to_cpt in the license tier (Tabs.js:17)
            'label' => 'Title',
            'condition' => ['video_details' => [\true]],
            'kept' => \true,
            // old page setting, not in the mockup
            'plan' => 'pro',
            // One member of the list the old #/single-videos tab saved (single_video_info_title).
            'bind' => ['option' => 'sby_videos_settings', 'key' => 'include', 'member' => 'title', 'default' => ['description', 'stats']],
        ]],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => 'video_detail_title', 'control' => [
            'type' => 'toggle',
            'key' => 'video_detail_user',
            'requires' => $sby_cpt,
            // released: Single Videos tab only with convert_videos_to_cpt in the license tier (Tabs.js:17)
            'label' => 'User name',
            'condition' => ['video_details' => [\true]],
            'kept' => \true,
            // old page setting, not in the mockup
            'plan' => 'pro',
            // One member of the list the old #/single-videos tab saved (single_video_info_user).
            'bind' => ['option' => 'sby_videos_settings', 'key' => 'include', 'member' => 'user', 'default' => ['description', 'stats']],
        ]],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => 'video_detail_user', 'control' => [
            'type' => 'toggle',
            'key' => 'video_detail_views',
            'requires' => $sby_cpt,
            // released: Single Videos tab only with convert_videos_to_cpt in the license tier (Tabs.js:17)
            'label' => 'Views',
            'condition' => ['video_details' => [\true]],
            'kept' => \true,
            // old page setting, not in the mockup
            'plan' => 'pro',
            // One member of the list the old #/single-videos tab saved (single_video_info_views).
            'bind' => ['option' => 'sby_videos_settings', 'key' => 'include', 'member' => 'views', 'default' => ['description', 'stats']],
        ]],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => 'video_detail_views', 'control' => [
            'type' => 'toggle',
            'key' => 'video_detail_date',
            'requires' => $sby_cpt,
            // released: Single Videos tab only with convert_videos_to_cpt in the license tier (Tabs.js:17)
            'label' => 'Date',
            'condition' => ['video_details' => [\true]],
            'kept' => \true,
            // old page setting, not in the mockup
            'plan' => 'pro',
            // One member of the list the old #/single-videos tab saved (single_video_info_date).
            'bind' => ['option' => 'sby_videos_settings', 'key' => 'include', 'member' => 'date', 'default' => ['description', 'stats']],
        ]],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => 'video_detail_date', 'control' => [
            'type' => 'toggle',
            'key' => 'video_detail_countdown',
            'requires' => $sby_cpt,
            // released: Single Videos tab only with convert_videos_to_cpt in the license tier (Tabs.js:17)
            'label' => 'Live stream countdown',
            'condition' => ['video_details' => [\true]],
            'kept' => \true,
            // old page setting, not in the mockup
            'plan' => 'pro',
            // One member of the list the old #/single-videos tab saved (single_video_info_countdown).
            'bind' => ['option' => 'sby_videos_settings', 'key' => 'include', 'member' => 'countdown', 'default' => ['description', 'stats']],
        ]],
        ['section' => 'video-posts', 'tab' => 'advanced', 'after' => 'video_detail_countdown', 'control' => [
            'type' => 'toggle',
            'key' => 'video_detail_stats',
            'requires' => $sby_cpt,
            // released: Single Videos tab only with convert_videos_to_cpt in the license tier (Tabs.js:17)
            'label' => 'Stats',
            'condition' => ['video_details' => [\true]],
            'kept' => \true,
            // old page setting, not in the mockup
            'plan' => 'pro',
            // One member of the list the old #/single-videos tab saved (single_video_info_stats).
            'bind' => ['option' => 'sby_videos_settings', 'key' => 'include', 'member' => 'stats', 'default' => ['description', 'stats']],
        ]],
        [
            'section' => 'deprecated',
            // the design (youtube-settings.html, Advanced Deprecated card, data-plan=free) freezes it there; Lite still runs it (sby_maybe_clear_cache_using_cron)
            'tab' => 'advanced',
            'after' => null,
            'control' => ['type' => 'toggle', 'key' => 'cron_clear_cache', 'label' => 'Cron clear cache', 'help' => 'Use WordPress cron to clear feed caches if feeds won\'t update. Superseded by the Check for new posts schedule.', 'plan' => 'free', 'bind' => ['option' => 'sby_settings', 'key' => 'cronclear', 'on' => \true, 'off' => \false, 'fill' => null]],
        ],
    ],
    'rail' => ['logo' => 'yt-logo.svg', 'logo_size' => 36, 'kicker' => 'Grow views and subscribers', 'product' => 'YouTube Feed Pro', 'features' => ['Keep visitors watching with live stream feeds', 'Curate videos from playlists, favorites and search', 'Style your feed with gallery and carousel layouts', 'Boost SEO by turning videos into WordPress posts', 'Filter out the videos you don’t want shown', 'Send viewers anywhere with custom video end actions', 'Priority support'], 'more' => 'Plus 20+ more Pro features'],
];
