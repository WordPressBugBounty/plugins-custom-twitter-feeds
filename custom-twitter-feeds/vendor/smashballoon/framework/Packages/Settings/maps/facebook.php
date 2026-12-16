<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * Facebook Feed settings map: binds the shared schema to the option keys the plugin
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
$cff_pro = 'cff_main_pro';
// Variable, not literal: php-scoper prefixes function_exists() literals.
// By variable: php-scoper rewrites a function_exists() literal (see Takeover::facebook_clear_cache).
$sb_cff_pro = 'cff_main_pro';
return [
    'name' => 'Facebook Feed',
    'platform' => 'Facebook',
    'items' => 'posts',
    'item' => 'post',
    'nonce' => ['free' => 'cff_admin_nonce', 'pro' => 'cff-admin'],
    // Lite handlers check cff_admin_nonce
    'nonce_field' => 'nonce',
    // Old page save actions, kept as aliases (SettingsPage::ajax_legacy_save): their payload names, as the old handlers read them.
    'legacy' => ['save' => ['cff_save_settings' => [
        'root' => 'model',
        'fields' => [
            'general.preserveSettings' => 'cff_preserve_settings',
            'feeds.selectedLocale' => 'cff_locale',
            'feeds.selectedTimezone' => 'cff_style_settings[cff_timezone]',
            'feeds.gdpr' => 'cff_style_settings[gdpr]',
            'feeds.cronInterval' => 'cff_cache_cron_interval',
            'feeds.cronTime' => 'cff_cache_cron_time',
            'feeds.cronAmPm' => 'cff_cache_cron_am_pm',
            'advanced.cff_ajax' => 'cff_ajax',
            'advanced.cff_disable_resize' => 'cff_style_settings[cff_disable_resize]',
            // the old screen sent the on/off it showed and stored the inverse
            'advanced.disable_admin_notice' => 'cff_style_settings[disable_admin_notice]',
            'advanced.swipeview_enabled' => 'cff_swipeview_enabled',
            'advanced.usage_tracking' => 'cff_usage_tracking[enabled]',
        ],
        'prefix' => ['translation.' => 'cff_style_settings', 'advanced.' => 'cff_style_settings'],
        'invert' => ['cff_disable_resize', 'disable_admin_notice'],
        // the old loop stored !$val for these two
        'raw' => [
            'feeds.cachingType' => ['cff_caching_type', null, 'text'],
            'feeds.cacheTime' => ['cff_cache_time', null, 'int', 'free'],
            // Free cache duration; the takeover then reschedules cff_cron_job
            'feeds.cacheTimeUnit' => ['cff_cache_time_unit', null, 'text', 'free'],
            'feeds.customCSS' => ['cff_style_settings', 'cff_custom_css', 'code'],
            'feeds.customJS' => ['cff_style_settings', 'cff_custom_js', 'code'],
            'advanced.cff_format_issue' => ['cff_style_settings', 'cff_format_issue', 'as_is'],
        ],
        'consent' => \true,
        // MCP write access: a model without the key stored false on both editions. Pro took the posted value as is, Lite reconciled
        // against the loaded marker (CFF_Global_Settings v4.16.0 Pro :205-216, Free :189-213).
        'absent_off' => ['advanced.cff_ai_write_enabled'],
        'ai_reconcile' => !\function_exists($sb_cff_pro),
        // What cff_save_settings did outside the model (v4.16.0 Pro :115-139, Free :129-153), plus the unread advanced copies its
        // loop also merged into cff_style_settings, as posted (Pro :198-207).
        'after' => static function (array $post) use ($sb_cff_pro) {
            if ('inactive' == \get_option('cff_license_status')) {
                // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- the released check.
                $key = \sanitize_text_field(isset($post['cff_license_key']) ? (string) $post['cff_license_key'] : '');
                '' === $key ? \delete_option('cff_license_key') : \update_option('cff_license_key', $key);
            }
            // Lite's extension loop never stored anything (it wrote an undefined variable), so only Pro applies these.
            $ext = \function_exists($sb_cff_pro) && isset($post['extensions_license_key']) ? \json_decode((string) $post['extensions_license_key'], \true) : null;
            foreach (\is_array($ext) ? $ext : [] as $name => $license) {
                // Extension slugs and key strings, as the released option names and values hold them.
                $name = \sanitize_text_field((string) $name);
                // as the released cff_activate_extension_license
                $license = \is_scalar($license) ? \sanitize_text_field((string) $license) : '';
                if ('' === $name) {
                    continue;
                }
                if ('valid' != \get_option('cff_license_status_' . $name)) {
                    // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- the released check.
                    empty($license) ? \delete_option('cff_license_key_' . $name) : \update_option('cff_license_key_' . $name, $license);
                }
            }
            $model = isset($post['model']) ? \json_decode((string) $post['model'], \true) : null;
            $adv = \is_array($model) && isset($model['advanced']) && \is_array($model['advanced']) ? $model['advanced'] : [];
            $copy = \array_intersect_key($adv, \array_flip(['cff_ajax', 'usage_tracking', 'swipeview_enabled']));
            if ($copy) {
                \update_option('cff_style_settings', $copy + (array) \get_option('cff_style_settings', []));
            }
        },
        'response' => ['cronNextCheck' => 'bare CustomFacebookFeed\Admin\CFF_Global_Settings->get_cron_next_check', 'aiWriteEnabled' => ['cff_style_settings', 'cff_ai_write_enabled']],
    ], 'cff_events_sync_save' => [
        'root' => 'model',
        'stored' => ['cff_events_sync_settings'],
        // Keys with no control of their own here, written as ajax_save did; the takeover then applies its whitelist.
        'raw' => ['sources' => ['cff_events_sync_settings', 'sources', 'list'], 'sc_calendar_term' => ['cff_events_sync_settings', 'sc_calendar_term', 'int'], 'tec_default_status' => ['cff_events_sync_settings', 'tec_default_status', 'text']],
        'response' => ['nextRun' => 'new CustomFacebookFeed\Events_Integration\Sync\Scheduler->next_run'],
    ]], 'notices_action' => ['cff_header_notices', 'cff_admin_notices']],
    'cron' => 'cff_cache_cron',
    'product' => 'Facebook Feed Pro',
    // the mockup's name
    'license' => [
        'status' => ['option' => 'cff_license_status'],
        'key' => ['option' => 'cff_license_key'],
        'data' => ['option' => 'cff_license_data'],
        'actions' => [
            'activate' => \function_exists($sb_cff_pro) ? 'cff_activate_license' : 'cff_maybe_upgrade_redirect',
            // Lite "Install Pro": the old page's one click upgrade
            'deactivate' => 'cff_deactivate_license',
            'test' => 'cff_test_connection',
            'recheck' => \function_exists($sb_cff_pro) ? 'cff_recheck_connection' : null,
        ],
        'args' => ['recheck' => ['option_name' => 'cff']],
        'install' => \true,
        // Lite: the one click upgrade, labelled Install Pro as in the mockup
        'msgs' => ['activate' => 'License Successfully Activated', 'activate_fail' => 'Couldn\'t Activate License'],
        // released
        // Emptied key + Save (CFF_Global_Settings save): only while the status is 'inactive', the key alone.
        'remove' => ['delete' => ['cff_license_key'], 'only' => 'inactive'],
        // The old page rechecked the license data every 90 days on view.
        'recheck' => ['stamp' => 'cff_license_last_check_timestamp', 'days' => 90, 'call' => 'bare CustomFacebookFeed\Admin\CFF_Global_Settings->get_license_data'],
        // Kept from the old page, not in the mockup: one license row per installed extension, own handlers.
        'extensions' => ['fn' => 'cff_main_pro()->cff_global_settings->get_extensions_license', 'prefix' => 'cff_license_', 'activate' => 'cff_activate_extension_license', 'deactivate' => 'cff_deactivate_extension_license'],
    ],
    // MCP abilities (Free and Pro, as the plugin's development branch ships them): the AI Agents card and its write
    // toggle, on the key the old page saved; Lite also lists what Pro adds.
    'ai' => ['write' => ['option' => 'cff_style_settings', 'key' => 'cff_ai_write_enabled', 'on' => \true, 'off' => \false, 'default' => \false], 'upsell' => ['features' => 'Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\Abilities\CFF_Pro_Upsell::banner_feature_names', 'url' => 'Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\Abilities\CFF_Pro_Upsell::upgrade_url']],
    'utm' => 'facebook-%s',
    // utm_campaign of the released settings screen links, %s = plan
    'urls' => ['upgrade' => 'https://smashballoon.com/custom-facebook-feed/pricing/', 'demo' => 'https://smashballoon.com/custom-facebook-feed/demo/', 'features' => 'https://smashballoon.com/custom-facebook-feed/features/', 'gdpr_doc' => 'https://smashballoon.com/doc/custom-facebook-feed-gdpr-compliance/'],
    'sources' => ['connect' => '&connect_source=1', 'shortcode' => 'custom-facebook-feed', 'table' => 'cff_sources', 'feeds' => 'cff_feeds', 'delete' => 'cff_feed_saver_manager_delete_source', 'page' => 'cff-feed-builder', 'columns' => [
        'types' => ['page' => 'Facebook page', 'group' => 'Facebook group'],
        // The old Manage Sources errors: CFF_Feed_Builder::get_source_list() and CFF_Source::needs_update().
        'status' => ['select' => ['error', 'access_token', 'info'], 'check' => static function (array $row) {
            $enc = \implode('\\', ['CustomFacebookFeed', 'SB_Facebook_Data_Encryption']);
            $err = \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Sources::token_error($row, $enc);
            if ('' !== $err || 'group' !== $row['account_type'] || !\class_exists($enc)) {
                return $err;
            }
            $info = '' !== $row['info'] ? \json_decode((new $enc())->decrypt($row['info'])) : null;
            return \version_compare(isset($info->connected_version) ? $info->connected_version : 0, '4.0.9', '<') ? \__('Update required', 'sb-common') : '';
        }],
        // The old Manage Sources picture: the Graph page picture, a group's stored avatar (general.php, CFF_Feed_Builder::get_source_list()).
        'card' => static function (array $row) {
            $enc = \implode('\\', ['CustomFacebookFeed', 'SB_Facebook_Data_Encryption']);
            $parse = \implode('\\', ['CustomFacebookFeed', 'CFF_Parse_Pro']);
            if ('group' === $row['account_type'] && '' !== $row['info'] && \class_exists($enc) && \is_callable([$parse, 'get_avatar'])) {
                $avatar = \call_user_func([$parse, 'get_avatar'], \json_decode((new $enc())->decrypt($row['info'])));
            }
            return ['avatar' => !empty($avatar) ? $avatar : 'https://graph.facebook.com/' . \rawurlencode($row['account_id']) . '/picture'];
        },
    ]],
    'cron_tz' => ['option' => 'cff_style_settings', 'key' => 'cff_timezone', 'default' => 'America/Chicago'],
    'feeds_table' => 'cff_feeds',
    'plan' => ['cache_interval' => 'pro', 'cache_duration' => 'free', 'image_optimization' => 'pro', 'reset_error_log' => 'pro', 'js_image_loading' => 'pro'],
    // Stored as typed, markup included, as cff_save_settings stored the translation model (v4.16.0 CFF_Global_Settings.php:214-217); the plugin escapes on output.
    'strings' => [['label' => 'Load more', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_load_more_text'], 'placeholder' => 'Load more']], 'help' => 'Button under the feed', 'plan' => 'pro'], ['label' => 'View on Facebook', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_facebook_link_text'], 'placeholder' => 'View on Facebook']], 'help' => 'Link on each post'], ['label' => 'hour / hours', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_hour'], 'placeholder' => 'hour'], ['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_hours'], 'placeholder' => 'hours']], 'help' => 'Timestamp unit'], ['label' => 'See More', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_see_more_text'], 'placeholder' => 'See More']], 'help' => 'Expands truncated post text'], ['label' => 'See Less', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_see_less_text'], 'placeholder' => 'See Less']], 'help' => 'Collapses expanded post text'], ['group' => 'Buttons & links', 'more' => \true], ['label' => 'Share', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_facebook_share_text'], 'placeholder' => 'Share']], 'help' => 'Button on each post', 'more' => \true], ['label' => 'View more comments', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_view_previous_comments_text'], 'placeholder' => 'View more comments']], 'help' => 'Inside the comments section', 'plan' => 'pro', 'more' => \true], ['group' => 'Media', 'more' => \true], ['label' => 'Photo', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_photo_text'], 'placeholder' => 'Photo']], 'help' => 'Link text on photo posts on Lite. Pro renders photos natively', 'plan' => 'free', 'more' => \true], ['label' => 'Video', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_video_text'], 'placeholder' => 'Video']], 'help' => 'Link text on video posts on Lite. Pro renders videos natively', 'plan' => 'free', 'more' => \true], ['label' => 'photos', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_photos_text'], 'placeholder' => 'photos']], 'help' => 'Appended to album names, e.g. “(6 photos)”', 'plan' => 'pro', 'more' => \true], ['group' => 'Call to action buttons', 'more' => \true], ['label' => 'Learn More', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_learn_more_text'], 'placeholder' => 'Learn More']], 'help' => 'Text for the “Learn More” CTA button', 'more' => \true], ['label' => 'Shop Now', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_shop_now_text'], 'placeholder' => 'Shop Now']], 'help' => 'Text for the “Shop Now” CTA button', 'more' => \true], ['label' => 'Message Page', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_message_page_text'], 'placeholder' => 'Message Page']], 'help' => 'Text for the “Message Page” CTA button', 'more' => \true], ['label' => 'Get Directions', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_get_directions_text'], 'placeholder' => 'Get Directions']], 'help' => 'Text for the “Get Directions” CTA button', 'more' => \true], ['group' => 'Events', 'more' => \true], ['label' => 'Map', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_map_text'], 'placeholder' => 'Map']], 'help' => 'Added after the address of an event', 'plan' => 'pro', 'more' => \true], ['label' => 'No upcoming events', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_no_events_text'], 'placeholder' => 'No upcoming events']], 'help' => 'Shown when there are no upcoming events to display', 'plan' => 'pro', 'more' => \true], ['label' => 'interested', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_interested_text'], 'placeholder' => 'interested']], 'help' => 'Count of people interested in an event', 'plan' => 'pro', 'more' => \true], ['label' => 'going', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_going_text'], 'placeholder' => 'going']], 'help' => 'Count of people going to an event', 'plan' => 'pro', 'more' => \true], ['label' => 'Buy tickets', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_buy_tickets_text'], 'placeholder' => 'Buy Tickets']], 'help' => 'Shown when an event has a ticket link', 'plan' => 'pro', 'more' => \true], ['group' => 'Reactions & comments', 'more' => \true], ['label' => 'Comment on Facebook', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_comment_on_facebook_text'], 'placeholder' => 'Comment on Facebook']], 'help' => 'Bottom of the comments section', 'plan' => 'pro', 'more' => \true], ['label' => 'like this', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_like_this_text'], 'placeholder' => 'like this']], 'help' => 'E.g. __ and __ like this', 'plan' => 'pro', 'more' => \true], ['label' => 'likes this', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_likes_this_text'], 'placeholder' => 'likes this']], 'help' => 'E.g. __ likes this', 'plan' => 'pro', 'more' => \true], ['label' => 'reacted to this', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_reacted_text'], 'placeholder' => 'reacted to this']], 'help' => 'E.g. __ reacted to this', 'plan' => 'pro', 'more' => \true], ['label' => 'and', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_and_text'], 'placeholder' => 'and']], 'help' => 'E.g. __ and __ like this', 'plan' => 'pro', 'more' => \true], ['label' => 'other', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_other_text'], 'placeholder' => 'other']], 'help' => 'E.g. __, __ and 1 other like this', 'plan' => 'pro', 'more' => \true], ['label' => 'others', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_others_text'], 'placeholder' => 'others']], 'help' => 'E.g. __, __ and 10 others like this', 'plan' => 'pro', 'more' => \true], ['label' => 'reply', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_reply_text'], 'placeholder' => 'Reply']], 'help' => 'E.g. 1 reply', 'plan' => 'pro', 'more' => \true], ['label' => 'replies', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_replies_text'], 'placeholder' => 'Replies']], 'help' => 'E.g. 5 replies', 'plan' => 'pro', 'more' => \true], ['group' => 'Messages', 'more' => \true], ['label' => 'No more posts', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_no_more_posts_text'], 'placeholder' => 'No more posts']], 'help' => 'Shown when there are no more posts to load', 'plan' => 'pro', 'more' => \true], ['label' => 'View all Reviews', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_reviews_link_text'], 'placeholder' => 'View all Reviews']], 'help' => 'Used in the View all reviews link', 'plan' => 'pro', 'more' => \true], ['group' => 'Timestamps', 'more' => \true], ['label' => 'second / seconds', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_second'], 'placeholder' => 'second'], ['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_seconds'], 'placeholder' => 'seconds']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'minute / minutes', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_minute'], 'placeholder' => 'minute'], ['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_minutes'], 'placeholder' => 'minutes']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'day / days', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_day'], 'placeholder' => 'day'], ['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_days'], 'placeholder' => 'days']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'week / weeks', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_week'], 'placeholder' => 'week'], ['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_weeks'], 'placeholder' => 'weeks']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'month / months', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_month'], 'placeholder' => 'month'], ['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_months'], 'placeholder' => 'months']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'year / years', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_year'], 'placeholder' => 'year'], ['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_years'], 'placeholder' => 'years']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'ago', 'fields' => [['field' => ['option' => 'cff_style_settings', 'raw' => \true, 'key' => 'cff_translate_ago'], 'placeholder' => 'ago']], 'help' => 'Timestamp suffix, e.g. “2 hours ago”', 'more' => \true]],
    // Every released save wrote [ enabled, last_send ] (CFF_Global_Settings.php v4.16.0:238-250): last_send kept or 0, and on a first save the
    // option is created with the edition default the page showed.
    // The released save also posted its whole model into cff_style_settings (v4.16.0 Pro :162-206, Free :178-207): every translation string of
    // the edition's page loaded (get_settings_data), each advanced key as posted (cff_ajax, usage_tracking and swipeview_enabled copies included, never read),
    // and on Lite the read-only custom CSS / JS copies ('' on a site without them). A first save writes the same keys with those values.
    'autoload_off' => ['cff_usage_tracking'],
    // the released save wrote it with autoload off (CFF_Global_Settings.php v4.16.0:267-273)
    'fill_keys' => ['cff_usage_tracking' => ['enabled' => \function_exists($cff_pro), 'last_send' => 0], 'cff_style_settings' => ['cff_timezone' => 'America/Chicago', 'gdpr' => 'auto', 'cff_buy_tickets_text' => 'Buy Tickets', 'cff_facebook_link_text' => 'View on Facebook', 'cff_facebook_share_text' => 'Share', 'cff_going_text' => 'going', 'cff_interested_text' => 'interested', 'cff_load_more_text' => 'Load more', 'cff_map_text' => 'Map', 'cff_no_events_text' => 'No upcoming events', 'cff_no_more_posts_text' => 'No more posts', 'cff_see_less_text' => 'See Less', 'cff_see_more_text' => 'See More', 'cff_translate_ago' => 'ago', 'cff_translate_and_text' => 'and', 'cff_translate_comment_on_facebook_text' => 'Comment on Facebook', 'cff_translate_day' => 'day', 'cff_translate_days' => 'days', 'cff_translate_get_directions_text' => 'Get Directions', 'cff_translate_hour' => 'hour', 'cff_translate_hours' => 'hours', 'cff_translate_learn_more_text' => 'Learn More', 'cff_translate_likes_this_text' => 'likes this', 'cff_translate_like_this_text' => 'like this', 'cff_translate_message_page_text' => 'Message Page', 'cff_translate_minute' => 'minute', 'cff_translate_minutes' => 'minutes', 'cff_translate_month' => 'month', 'cff_translate_months' => 'months', 'cff_translate_others_text' => 'others', 'cff_translate_other_text' => 'other', 'cff_translate_photos_text' => 'photos', 'cff_translate_reacted_text' => 'reacted to this', 'cff_translate_replies_text' => 'Replies', 'cff_translate_reply_text' => 'Reply', 'cff_translate_second' => 'second', 'cff_translate_seconds' => 'seconds', 'cff_translate_shop_now_text' => 'Shop Now', 'cff_translate_view_previous_comments_text' => 'View more comments', 'cff_translate_week' => 'week', 'cff_translate_weeks' => 'weeks', 'cff_translate_year' => 'year', 'cff_translate_years' => 'years'] + (\function_exists($cff_pro) ? ['cff_reviews_link_text' => 'View all Reviews', 'swipeview_enabled' => \false, 'enable_js_image_loading' => \false] : ['cff_translate_photo_text' => 'Photo', 'cff_translate_video_text' => 'Video', 'cff_custom_css' => '', 'cff_custom_js' => '']) + ['cff_disable_resize' => \false, 'usage_tracking' => \function_exists($cff_pro), 'cff_ajax' => \false, 'cff_show_credit' => \false, 'cff_ai_write_enabled' => \false, 'cff_format_issue' => \false, 'disable_admin_notice' => \false, 'enable_email_report' => 'on', 'email_notification' => 'monday', 'email_notification_addresses' => \get_option('admin_email')]],
    // Scalar options the released first save created (v4.16.0 Pro :179-183 and :280, Free :195-211): cff_ajax is sanitize_text_field( false ) = ''.
    // cff_preserve_settings and cff_swipeview_enabled stayed missing (update_option( false ) on a missing option adds nothing).
    'fill_options' => ['cff_locale' => 'en_US', 'cff_ajax' => ''] + (\function_exists($cff_pro) ? ['cff_cache_cron_interval' => '12hours', 'cff_cache_cron_time' => '1', 'cff_cache_cron_am_pm' => 'am'] : ['cff_cache_time' => 1, 'cff_cache_time_unit' => 'hours']),
    'bind' => [
        'import_feed' => ['ajax' => 'cff_import_settings_json'],
        'export_feed' => ['ajax' => 'cff_export_settings_json', 'nonce' => 'cff-admin', 'method' => 'get'],
        // checks cff-admin on Lite too
        'preserve_settings' => ['option' => 'cff_preserve_settings', 'on' => \true, 'off' => \false],
        'gdpr' => ['option' => 'cff_style_settings', 'key' => 'gdpr', 'default' => 'auto'],
        'usage_tracking' => ['option' => 'cff_usage_tracking', 'key' => 'enabled', 'on' => \true, 'off' => \false, 'default' => \function_exists($cff_pro)],
        // UsageTracking\Config::DEFAULT_ENABLED: true on Pro, false on Lite.
        'delete_platform_data' => ['ajax' => 'cff_dpa_reset'],
        'cache_interval' => ['option' => 'cff_cache_cron_interval', 'default' => '12hours', 'preserve_empty' => \true],
        'cache_time' => ['option' => 'cff_cache_cron_time', 'default' => '1', 'preserve_empty' => \true],
        'cache_ampm' => ['option' => 'cff_cache_cron_am_pm', 'default' => 'am', 'preserve_empty' => \true],
        'cache_duration' => ['option' => 'cff_cache_time', 'cast' => 'int', 'default' => '1'],
        'cache_duration_unit' => ['option' => 'cff_cache_time_unit', 'default' => 'hours'],
        'clear_cache' => ['ajax' => 'cff_clear_cache'],
        'reset_image_storage' => ['ajax' => 'cff_clear_image_resize_cache', 'no_reply' => 'fail'],
        // a bare return: the tables could not be rebuilt
        'image_optimization' => ['option' => 'cff_style_settings', 'key' => 'cff_disable_resize', 'on' => \false, 'off' => \true, 'locked_on_unless' => ['gdpr', 'no']],
        // Takeover::side_effects keeps it on unless GDPR is off.
        'show_credit' => ['option' => 'cff_style_settings', 'key' => 'cff_show_credit', 'on' => \true, 'off' => \false],
        'admin_error_notice' => ['option' => 'cff_style_settings', 'key' => 'disable_admin_notice', 'on' => \false, 'off' => \true],
        'email_reports' => ['option' => 'cff_style_settings', 'key' => 'enable_email_report', 'on' => \true, 'off' => \false, 'default' => 'on', 'fill' => 'on'],
        // the released first save stored the default text 'on'
        'email_day' => ['option' => 'cff_style_settings', 'key' => 'email_notification', 'default' => 'monday'],
        'email_addresses' => ['option' => 'cff_style_settings', 'key' => 'email_notification_addresses', 'default' => \get_option('admin_email')],
        // CFF_Global_Settings defaults, and where reports go when empty
        'reset_error_log' => ['ajax' => 'cff_clear_error_log'],
        'js_image_loading' => ['option' => 'cff_style_settings', 'key' => 'enable_js_image_loading', 'on' => \true, 'off' => \false],
        'ajax_theme' => ['option' => 'cff_ajax', 'on' => '1', 'off' => ''],
        // Frozen: Facebook 4.0 moved saved CSS into Appearance > Customize > Additional CSS (this is its copy) and stopped printing custom JS.
        // `keep`: no Remove, the CSS runs from Additional CSS, where it is edited or removed (the help links there).
        'custom_css' => ['copy' => ['option' => 'cff_style_settings', 'key' => 'cff_custom_css_read_only'], 'frozen' => \true, 'keep' => \true],
        'custom_js' => ['copy' => ['option' => 'cff_style_settings', 'key' => 'cff_custom_js'], 'frozen' => \true],
    ],
    'footer' => ['caching' => [['label' => 'Check for new posts in the background with {name} Pro{{icon:arrow}}', 'plan' => 'free', 'wpcode' => \false]]],
    'admin_links' => ['{additional_css}' => ['label' => 'Appearance > Customize > Additional CSS', 'url' => 'customize.php?autofocus[section]=custom_css']],
    'sections' => [
        'media' => ['description' => 'How images and video are stored and sized.'],
        // Pro only: Lite has no media setting, so the card is left out
        'sources' => ['description' => 'The {platform} pages your feeds pull from.'],
        'translations' => ['description' => 'The words feeds show.'],
    ],
    // The released GDPR help per option (admin/views/settings/tab/feeds.php, CFF_Global_Settings gdprBox and get_gdpr_auto_info()).
    'gdpr_notice' => ['domain' => 'custom-facebook-feed', 'yes' => 'No requests will be made to third-party websites. To accommodate this, some features of the plugin will be limited.', 'no' => 'The plugin will function as normal and load images and videos directly from Facebook', 'auto_none' => 'No GDPR consent plugin detected. Install a compatible {a}GDPR consent plugin{/a}, or manually enable the setting to display a GDPR compliant version of the feed to all visitors.', 'auto_none_link' => ['free' => ' href="https://smashballoon.com/doc/custom-facebook-feed-gdpr-compliance/?facebook&utm_campaign=facebook-free&utm_source=settings&utm_medium=docs" target="_blank"', 'pro' => ' href="https://smashballoon.com/doc/custom-facebook-feed-gdpr-compliance/?facebook&utm_campaign=facebook-pro&utm_source=settings&utm_medium=docs" target="_blank"'], 'detect' => 'Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\CFF_GDPR_Integrations::gdpr_plugins_active', 'auto_warning' => 'Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\CFF_GDPR_Integrations::cdn_fallback_warning', 'auto_active' => 'Some Facebook Feed features will be limited for visitors to ensure GDPR compliance, until they give consent.', 'limited_when_detected' => \true, 'limited' => ['headline' => 'Features that would be disabled or limited include: ', 'items' => ['Only local images (not directly from Facebook) will be displayed in the feed', 'Placeholder blank images will be displayed until images are available', 'The images in the Visual header will not be displayed', 'To play videos visitors will click a link to view the video in Facebook.', 'The “Load more” button will be disabled', 'The “Like Box” widget will be disabled', 'For album feeds, only the album cover image is available in lightbox', 'The maximum image resolution will be 700px wide in the lightbox. If your images are smaller, reset the “resized images” using the button in “Advanced” section.']]],
    'copy' => [
        'clear_cache' => ['help' => 'Pulls fresh {items} right away.'],
        // the Facebook mockup's wording
        'show_credit' => ['help' => 'Display a small "The Custom Facebook Feed plugin" link under feeds.'],
        // templates/credit.php link text
        'custom_css' => ['help' => 'CSS added to every feed page. It now runs from {additional_css}, where you can edit or remove it. For new styles, use WPCode snippets under Customization → Code.'],
        'usage_tracking' => ['help' => 'Share an anonymous weekly report of settings and stats to help us improve the plugin.'],
        'delete_platform_data' => ['help' => 'Permanently removes every post, image and access token this plugin has stored.'],
        'cache_interval' => ['help' => 'Runs in the background on this schedule.', 'options' => [['value' => '30mins', 'label' => 'Every 30 minutes'], ['value' => '1hour', 'label' => 'Every hour'], ['value' => '12hours', 'label' => 'Every 12 hours'], ['value' => '24hours', 'label' => 'Every 24 hours']]],
        'cache_time' => ['ariaLabel' => 'Start hour', 'options' => \array_map(function ($h) {
            return ['value' => (string) $h, 'label' => (string) $h];
        }, \range(1, 12))],
        'js_image_loading' => ['help' => 'Load images client-side with JS if your theme blocks them from rendering.'],
        'gdpr' => ['help' => 'Only load feed images and videos after visitors give consent. Automatic detects your consent plugin. While on, image optimization stays enabled.'],
        'image_optimization' => ['help' => 'Stores resized local copies of images so feeds load faster. Kept on automatically while GDPR is active.'],
    ],
    // The shared locale list is a sample; Facebook keeps every locale its own page offers (Traits/CFF_Settings::locales()).
    'omit' => ['cache_status', 'enqueue_js_in_head', 'custom_templates', 'locale'],
    'extra' => [
        // Kept from the old page, not in the mockup (Pro): the tier upgrade banner (general.php sb-propro-box), shown while the
        // upgrader has flagged an upgraded license (cff_islicence_upgraded). Update Plugin posts the old cff_maybe_upgrade_redirect (the plugin
        // uses its stored key) and follows the URL it answers with.
        ['section' => 'license', 'tab' => 'general', 'after' => 'license', 'control' => ['type' => 'action', 'key' => 'propro_upgrade', 'kept' => \true, 'plan' => 'pro', 'label' => 'Congratulations! You have upgraded to a higher Facebook Feed plan', 'help' => 'Please update the plugin by clicking the button on the right for changes to take effect.', 'buttonLabel' => 'Update Plugin', 'variant' => 'primary', 'when_stored_only' => ['option' => 'cff_islicence_upgraded'], 'bind' => ['ajax' => 'cff_maybe_upgrade_redirect']]],
        // Kept from the old page, not in the mockup (Pro): the Reels swipe viewer, off by default like the old page.
        ['section' => 'media', 'tab' => 'performance', 'after' => 'image_optimization', 'control' => ['type' => 'toggle', 'key' => 'swipeview', 'kept' => \true, 'plan' => 'pro', 'label' => 'Swipe view for Reels', 'help' => 'Opens Reels in a full-screen, swipeable player with sound, the caption and post links. Every other post keeps opening the lightbox.', 'bind' => ['option' => 'cff_swipeview_enabled', 'on' => \true, 'off' => \false, 'default' => \false]]],
        // Kept from the old page, not in the mockup: Events Sync, same option and license gate (Elite).
        ['section' => 'events-sync', 'tab' => 'advanced', 'after' => null, 'new_section' => ['id' => 'events-sync', 'label' => 'Events sync', 'description' => 'Automatically sync your Facebook events into your WordPress calendar plugin.', 'plan' => 'pro', 'gate' => \implode('\\', ['CustomFacebookFeed', 'Events_Integration', 'Config::license_allows']), 'after' => 'error-reporting'], 'control' => ['type' => 'toggle', 'key' => 'events_sync_enabled', 'kept' => \true, 'label' => 'Enable events sync', 'bind' => ['option' => 'cff_events_sync_settings', 'key' => 'enabled', 'on' => \true, 'off' => \false, 'default' => \false]]],
        ['section' => 'events-sync', 'tab' => 'advanced', 'after' => 'events_sync_enabled', 'control' => [
            'condition' => ['events_sync_enabled' => [\true]],
            // the old Events tab showed these only once sync was on
            'type' => 'toggle_list',
            'key' => 'events_sync_target',
            'kept' => \true,
            'label' => 'Calendar integrations',
            'help' => 'Push synced events into this calendar plugin.',
            'empty' => 'No calendar plugin detected. Events sync needs a calendar plugin to push your Facebook events into. We recommend Sugar Calendar, a lightweight, powerful events calendar for WordPress.',
            'items' => ['call' => \implode('\\', ['CustomFacebookFeed', 'Events_Integration', 'Admin', 'EventsSyncSettings::localized_data']), 'path' => 'targets', 'value' => 'key', 'label' => 'label'],
            // No calendar active: the old suggest box's one-click Sugar Calendar (Lite) install, through the plugin's cff_install_addon.
            'empty_action' => ['buttonLabel' => 'Install Sugar Calendar', 'ajax' => 'cff_install_addon', 'args' => ['plugin' => 'https://downloads.wordpress.org/plugin/sugar-calendar-lite.zip', 'type' => 'plugin'], 'cap' => 'install_plugins'],
            'bind' => ['option' => 'cff_events_sync_settings', 'key' => 'targets', 'on' => \true, 'off' => \false, 'default' => \false],
            // The old calendar cards each had Remove imported events, posting that calendar as `target` after its confirm dialog.
            'row_action' => [
                'buttonLabel' => 'Remove imported events',
                'ajax' => 'cff_events_sync_cleanup',
                'arg' => 'target',
                /* translators: %s: calendar plugin name */
                'confirm' => 'Remove imported events from %s? This will delete all calendar events imported from Facebook for this integration. Events you created yourself are not affected.',
            ],
        ]],
        ['section' => 'events-sync', 'tab' => 'advanced', 'after' => 'events_sync_target', 'control' => [
            'condition' => ['events_sync_enabled' => [\true]],
            // the old Events tab showed these only once sync was on
            'type' => 'toggle_list',
            'key' => 'events_sync_source',
            'mode' => 'member',
            'kept' => \true,
            'label' => 'Facebook event sources',
            'help' => 'Sync this source\'s events.',
            'empty' => 'You have no event source connected. Connect an events source in the Feed Builder first.',
            'items' => ['call' => \implode('\\', ['CustomFacebookFeed', 'Events_Integration', 'Admin', 'EventsSyncSettings::localized_data']), 'path' => 'sources', 'value' => 'account_id', 'label' => 'username'],
            'bind' => ['option' => 'cff_events_sync_settings', 'key' => 'sources'],
        ]],
        ['section' => 'events-sync', 'tab' => 'advanced', 'after' => 'events_sync_source', 'control' => [
            'condition' => ['events_sync_enabled' => [\true]],
            // the old Events tab showed these only once sync was on
            'type' => 'select',
            'key' => 'events_sync_interval',
            'kept' => \true,
            'label' => 'Sync schedule',
            'options' => [['value' => 'hourly', 'label' => 'Every hour'], ['value' => 'twicedaily', 'label' => 'Twice daily'], ['value' => 'daily', 'label' => 'Daily']],
            'bind' => ['option' => 'cff_events_sync_settings', 'key' => 'cron_interval', 'default' => 'twicedaily'],
        ]],
        ['section' => 'events-sync', 'tab' => 'advanced', 'after' => 'events_sync_interval', 'control' => [
            'condition' => ['events_sync_enabled' => [\true]],
            // the old Events tab showed these only once sync was on
            'type' => 'toggle',
            'key' => 'events_sync_images',
            'kept' => \true,
            'label' => 'Import event cover images',
            'bind' => ['option' => 'cff_events_sync_settings', 'key' => 'sideload_images', 'on' => \true, 'off' => \false, 'default' => \true],
        ]],
        ['section' => 'events-sync', 'tab' => 'advanced', 'after' => 'events_sync_images', 'control' => [
            'condition' => ['events_sync_enabled' => [\true]],
            // the old Events tab showed these only once sync was on
            'type' => 'group',
            'id' => 'events_sync_actions',
            'kept' => \true,
            'status_fn' => \implode('\\', ['CustomFacebookFeed', 'Events_Integration', 'Admin', 'EventsSyncSettings::last_sync_text']),
            // the old Recent syncs log, latest entry
            'label' => 'Sync now',
            'help' => 'Imported events are managed by the sync: changes on Facebook update the calendar event, and events deleted or canceled on Facebook are removed from the calendar.',
            'controls' => [['type' => 'action', 'key' => 'events_sync_now', 'buttonLabel' => 'Sync now', 'bind' => ['ajax' => 'cff_events_sync_now']], ['type' => 'action', 'key' => 'events_sync_clear_log', 'buttonLabel' => 'Clear log', 'variant' => 'quiet', 'confirm' => 'Clear the sync log?', 'bind' => ['ajax' => 'cff_events_sync_clear_log']]],
        ]],
        ['section' => 'language', 'tab' => 'customization', 'after' => null, 'control' => ['type' => 'select', 'options' => [['value' => 'af_ZA', 'label' => 'Afrikaans'], ['value' => 'az_AZ', 'label' => 'Azərbaycan'], ['value' => 'id_ID', 'label' => 'Bahasa Indonesia'], ['value' => 'ms_MY', 'label' => 'Bahasa Melayu'], ['value' => 'bs_BA', 'label' => 'Bosanski'], ['value' => 'ca_ES', 'label' => 'Català'], ['value' => 'cs_CZ', 'label' => 'Čeština'], ['value' => 'cy_GB', 'label' => 'Cymraeg'], ['value' => 'da_DK', 'label' => 'Dansk'], ['value' => 'de_DE', 'label' => 'Deutsch'], ['value' => 'et_EE', 'label' => 'Eesti'], ['value' => 'en_PI', 'label' => 'English (Pirate)'], ['value' => 'en_GB', 'label' => 'English (UK)'], ['value' => 'en_US', 'label' => 'English (US)'], ['value' => 'es_ES', 'label' => 'Español'], ['value' => 'es_LA', 'label' => 'Español (Latinoamérica)'], ['value' => 'eo_EO', 'label' => 'Esperanto'], ['value' => 'eu_ES', 'label' => 'Euskara'], ['value' => 'fo_FO', 'label' => 'Føroyskt'], ['value' => 'fr_FR', 'label' => 'Français'], ['value' => 'fr_CA', 'label' => 'Français du Canada'], ['value' => 'fy_NL', 'label' => 'Frysk'], ['value' => 'ga_IE', 'label' => 'Gaeilge'], ['value' => 'gl_ES', 'label' => 'Galego'], ['value' => 'hr_HR', 'label' => 'Hrvatski'], ['value' => 'is_IS', 'label' => 'Íslenska'], ['value' => 'it_IT', 'label' => 'Italiano'], ['value' => 'sw_KE', 'label' => 'Kiswahili'], ['value' => 'ku_TR', 'label' => 'Kurdî (kurmancî)'], ['value' => 'la_VA', 'label' => 'Latina'], ['value' => 'lv_LV', 'label' => 'Latviešu'], ['value' => 'fb_LT', 'label' => 'Leet Speak'], ['value' => 'lt_LT', 'label' => 'Lietuvių kalba'], ['value' => 'hu_HU', 'label' => 'Magyar'], ['value' => 'nl_NL', 'label' => 'Nederlands'], ['value' => 'nb_NO', 'label' => 'Norsk bokmål'], ['value' => 'nn_NO', 'label' => 'Norsk nynorsk'], ['value' => 'pl_PL', 'label' => 'Polski'], ['value' => 'pt_PT', 'label' => 'Português'], ['value' => 'pt_BR', 'label' => 'Português do Brasil'], ['value' => 'ro_RO', 'label' => 'Română'], ['value' => 'sq_AL', 'label' => 'Shqip'], ['value' => 'sk_SK', 'label' => 'Slovenčina'], ['value' => 'sl_SI', 'label' => 'Slovenščina'], ['value' => 'fi_FI', 'label' => 'Suomi'], ['value' => 'sv_SE', 'label' => 'Svenska'], ['value' => 'tl_PH', 'label' => 'Tagalog'], ['value' => 'vi_VN', 'label' => 'Tiếng Việt'], ['value' => 'tr_TR', 'label' => 'Türkçe'], ['value' => 'el_GR', 'label' => 'Ελληνικά'], ['value' => 'be_BY', 'label' => 'Беларуская'], ['value' => 'bg_BG', 'label' => 'Български'], ['value' => 'mk_MK', 'label' => 'Македонски јазик'], ['value' => 'ru_RU', 'label' => 'Русский'], ['value' => 'sr_RS', 'label' => 'Српски језик'], ['value' => 'uk_UA', 'label' => 'Українська'], ['value' => 'ka_GE', 'label' => 'ქართული'], ['value' => 'hy_AM', 'label' => 'Հայերեն'], ['value' => 'he_IL', 'label' => 'עִבְרִית'], ['value' => 'ar_AR', 'label' => 'العربية'], ['value' => 'ps_AF', 'label' => 'پښتو'], ['value' => 'fa_IR', 'label' => 'فارسی'], ['value' => 'ne_NP', 'label' => 'नेपाली'], ['value' => 'hi_IN', 'label' => 'हिन्दी'], ['value' => 'bn_IN', 'label' => 'বাংলা'], ['value' => 'pa_IN', 'label' => 'ਪੰਜਾਬੀ'], ['value' => 'ta_IN', 'label' => 'தமிழ்'], ['value' => 'te_IN', 'label' => 'తెలుగు'], ['value' => 'ml_IN', 'label' => 'മലയാളം'], ['value' => 'th_TH', 'label' => 'ไทย'], ['value' => 'km_KH', 'label' => 'ខ្មែរ'], ['value' => 'ko_KR', 'label' => '한국어'], ['value' => 'ja_JP', 'label' => '日本語'], ['value' => 'zh_CN', 'label' => '简体中文'], ['value' => 'zh_TW', 'label' => '繁體中文'], ['value' => 'zh_HK', 'label' => '香港中文']], 'key' => 'cff_locale', 'label' => 'Localization', 'help' => 'The language of text that comes from {platform}, like Like Box strings. Defaults to English (US).', 'bind' => ['option' => 'cff_locale', 'default' => 'en_US']]],
        ['section' => 'language', 'tab' => 'customization', 'after' => 'locale', 'control' => ['type' => 'select', 'options' => [['value' => 'Africa/Abidjan', 'label' => 'Africa/Abidjan'], ['value' => 'Africa/Addis_Ababa', 'label' => 'Africa/Addis_Ababa'], ['value' => 'Africa/Algiers', 'label' => 'Africa/Algiers'], ['value' => 'Africa/Blantyre', 'label' => 'Africa/Blantyre'], ['value' => 'Africa/Cairo', 'label' => 'Africa/Cairo'], ['value' => 'Africa/Windhoek', 'label' => 'Africa/Windhoek'], ['value' => 'America/Adak', 'label' => 'America/Adak'], ['value' => 'America/Anchorage', 'label' => 'America/Anchorage'], ['value' => 'America/Araguaina', 'label' => 'America/Araguaina'], ['value' => 'America/Argentina/Buenos_Aires', 'label' => 'America/Argentina/Buenos_Aires'], ['value' => 'America/Belize', 'label' => 'America/Belize'], ['value' => 'America/Bogota', 'label' => 'America/Bogota'], ['value' => 'America/Campo_Grande', 'label' => 'America/Campo_Grande'], ['value' => 'America/Cancun', 'label' => 'America/Cancun'], ['value' => 'America/Caracas', 'label' => 'America/Caracas'], ['value' => 'America/Chicago', 'label' => 'America/Chicago'], ['value' => 'America/Chihuahua', 'label' => 'America/Chihuahua'], ['value' => 'America/Dawson_Creek', 'label' => 'America/Dawson_Creek'], ['value' => 'America/Denver', 'label' => 'America/Denver'], ['value' => 'America/Ensenada', 'label' => 'America/Ensenada'], ['value' => 'America/Glace_Bay', 'label' => 'America/Glace_Bay'], ['value' => 'America/Godthab', 'label' => 'America/Godthab'], ['value' => 'America/Goose_Bay', 'label' => 'America/Goose_Bay'], ['value' => 'America/Havana', 'label' => 'America/Havana'], ['value' => 'America/La_Paz', 'label' => 'America/La_Paz'], ['value' => 'America/Los_Angeles', 'label' => 'America/Los_Angeles'], ['value' => 'America/Miquelon', 'label' => 'America/Miquelon'], ['value' => 'America/Montevideo', 'label' => 'America/Montevideo'], ['value' => 'America/New_York', 'label' => 'America/New_York'], ['value' => 'America/Noronha', 'label' => 'America/Noronha'], ['value' => 'America/Santiago', 'label' => 'America/Santiago'], ['value' => 'America/Sao_Paulo', 'label' => 'America/Sao_Paulo'], ['value' => 'America/St_Johns', 'label' => 'America/St_Johns'], ['value' => 'Asia/Anadyr', 'label' => 'Asia/Anadyr'], ['value' => 'Asia/Bangkok', 'label' => 'Asia/Bangkok'], ['value' => 'Asia/Beirut', 'label' => 'Asia/Beirut'], ['value' => 'Asia/Damascus', 'label' => 'Asia/Damascus'], ['value' => 'Asia/Dhaka', 'label' => 'Asia/Dhaka'], ['value' => 'Asia/Dubai', 'label' => 'Asia/Dubai'], ['value' => 'Asia/Gaza', 'label' => 'Asia/Gaza'], ['value' => 'Asia/Hong_Kong', 'label' => 'Asia/Hong_Kong'], ['value' => 'Asia/Irkutsk', 'label' => 'Asia/Irkutsk'], ['value' => 'Asia/Jerusalem', 'label' => 'Asia/Jerusalem'], ['value' => 'Asia/Kabul', 'label' => 'Asia/Kabul'], ['value' => 'Asia/Katmandu', 'label' => 'Asia/Katmandu'], ['value' => 'Asia/Kolkata', 'label' => 'Asia/Kolkata'], ['value' => 'Asia/Krasnoyarsk', 'label' => 'Asia/Krasnoyarsk'], ['value' => 'Asia/Magadan', 'label' => 'Asia/Magadan'], ['value' => 'Asia/Novosibirsk', 'label' => 'Asia/Novosibirsk'], ['value' => 'Asia/Rangoon', 'label' => 'Asia/Rangoon'], ['value' => 'Asia/Seoul', 'label' => 'Asia/Seoul'], ['value' => 'Asia/Tashkent', 'label' => 'Asia/Tashkent'], ['value' => 'Asia/Tehran', 'label' => 'Asia/Tehran'], ['value' => 'Asia/Tokyo', 'label' => 'Asia/Tokyo'], ['value' => 'Asia/Vladivostok', 'label' => 'Asia/Vladivostok'], ['value' => 'Asia/Yakutsk', 'label' => 'Asia/Yakutsk'], ['value' => 'Asia/Yekaterinburg', 'label' => 'Asia/Yekaterinburg'], ['value' => 'Asia/Yerevan', 'label' => 'Asia/Yerevan'], ['value' => 'Atlantic/Azores', 'label' => 'Atlantic/Azores'], ['value' => 'Atlantic/Cape_Verde', 'label' => 'Atlantic/Cape_Verde'], ['value' => 'Atlantic/Stanley', 'label' => 'Atlantic/Stanley'], ['value' => 'Australia/Adelaide', 'label' => 'Australia/Adelaide'], ['value' => 'Australia/Brisbane', 'label' => 'Australia/Brisbane'], ['value' => 'Australia/Darwin', 'label' => 'Australia/Darwin'], ['value' => 'Australia/Eucla', 'label' => 'Australia/Eucla'], ['value' => 'Australia/Hobart', 'label' => 'Australia/Hobart'], ['value' => 'Australia/Lord_Howe', 'label' => 'Australia/Lord_Howe'], ['value' => 'Australia/Perth', 'label' => 'Australia/Perth'], ['value' => 'Chile/EasterIsland', 'label' => 'Chile/EasterIsland'], ['value' => 'Etc/GMT+10', 'label' => 'Etc/GMT+10'], ['value' => 'Etc/GMT+8', 'label' => 'Etc/GMT+8'], ['value' => 'Etc/GMT-11', 'label' => 'Etc/GMT-11'], ['value' => 'Etc/GMT-12', 'label' => 'Etc/GMT-12'], ['value' => 'Europe/Amsterdam', 'label' => 'Europe/Amsterdam'], ['value' => 'Europe/Belfast', 'label' => 'Europe/Belfast'], ['value' => 'Europe/Belgrade', 'label' => 'Europe/Belgrade'], ['value' => 'Europe/Brussels', 'label' => 'Europe/Brussels'], ['value' => 'Europe/Dublin', 'label' => 'Europe/Dublin'], ['value' => 'Europe/Helsinki', 'label' => 'Europe/Helsinki'], ['value' => 'Europe/Lisbon', 'label' => 'Europe/Lisbon'], ['value' => 'Europe/London', 'label' => 'Europe/London'], ['value' => 'Europe/Minsk', 'label' => 'Europe/Minsk'], ['value' => 'Europe/Moscow', 'label' => 'Europe/Moscow'], ['value' => 'Pacific/Auckland', 'label' => 'Pacific/Auckland'], ['value' => 'Pacific/Chatham', 'label' => 'Pacific/Chatham'], ['value' => 'Pacific/Gambier', 'label' => 'Pacific/Gambier'], ['value' => 'Pacific/Kiritimati', 'label' => 'Pacific/Kiritimati'], ['value' => 'Pacific/Marquesas', 'label' => 'Pacific/Marquesas'], ['value' => 'Pacific/Midway', 'label' => 'Pacific/Midway'], ['value' => 'Pacific/Norfolk', 'label' => 'Pacific/Norfolk'], ['value' => 'Pacific/Tongatapu', 'label' => 'Pacific/Tongatapu']], 'key' => 'timezone', 'label' => 'Timezone', 'help' => 'Used for post dates and event times. Defaults to America/Chicago, not your WordPress timezone.', 'bind' => ['option' => 'cff_style_settings', 'key' => 'cff_timezone', 'default' => 'America/Chicago']]],
        ['section' => 'translations', 'tab' => 'customization', 'after' => 'translations', 'control' => ['type' => 'group', 'controls' => [], 'id' => 'note']],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => null, 'control' => ['type' => 'toggle', 'key' => 'cff_format_issue', 'disabled' => \true, 'label' => 'Text shortening fix', 'help' => 'Fix a text shortening issue caused by some themes.', 'bind' => ['option' => 'cff_style_settings', 'key' => 'cff_format_issue', 'on' => \true, 'off' => \false]]],
    ],
    'rail' => ['logo' => 'fb-circle.svg', 'logo_size' => 36, 'kicker' => 'Grow your Page and community', 'product' => 'Facebook Feed Pro', 'features' => ['Bring posts to life with photos and videos', 'Add social proof with likes, shares and comments', 'Showcase albums, events and video feeds', 'View photos and videos in a popup lightbox', 'Lay out your feed as a carousel', 'Hide unwanted posts with word and hashtag filters', 'Priority support'], 'more' => 'Plus 20+ more Pro features'],
];
