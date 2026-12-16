<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * Reviews Feed settings map: binds the shared schema to the option keys the plugin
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
// The released Language select used Util::get_translation_languages(), which also adds
// 'wpml' on Pro with WPML active. Implode, not a class literal: php-scoper prefixes those.
$sbr_util = \implode('\\', ['SmashBalloon', 'Reviews', 'Common', 'Util']);
$sbr_langs = \is_callable([$sbr_util, 'get_translation_languages']) ? (array) \call_user_func([$sbr_util, 'get_translation_languages']) : null;
if ($sbr_langs && isset($sbr_langs[''])) {
    $sbr_langs[''] = 'No translation';
    // the mockup's sentence case; the saved value stays ''
}
// The released first save stored the plugin's own (translated) default words: sbr_plugin_settings_defaults()['translations']
// (class/sbr-functions.php). `fill` writes them as released; the boxes stay empty as in the design (empty = default,
// FeedDisplay::get_translations). English when the plugin is not loaded.
$sbr_tr = 'sbr_plugin_settings_defaults';
// Variable, not literal: php-scoper prefixes function_exists() literals, so the check never found it.
$sbr_tr = \function_exists($sbr_tr) ? (array) $sbr_tr()['translations'] : [];
$sbr_tr = function ($key, $en) use ($sbr_tr) {
    return isset($sbr_tr[$key]) && \is_string($sbr_tr[$key]) ? $sbr_tr[$key] : $en;
};
// Elite (license tier 3, or the All Access Bundle) checks twice daily and sees no Elite upsell, as Util::sbr_is_pro_plus().
$sbr_status = \get_option('sbr_statuses', []);
$sbr_elite = \is_array($sbr_status) && (3 === (int) (isset($sbr_status['license_tier']) ? $sbr_status['license_tier'] : 0) || isset($sbr_status['license_info']['item_name']) && 'All Access Bundle - All Plugins Unlimited' === $sbr_status['license_info']['item_name']);
return [
    'name' => 'Reviews Feed',
    'platform' => 'review sites',
    'items' => 'reviews',
    'item' => 'review',
    'nonce' => 'sbr-admin',
    'nonce_field' => 'nonce',
    // Old page: save action kept as an alias (stored keys in the settings JSON), and its notifications filter still runs on the page.
    // The released page posted sbr_recursive_parse_args(stored, sbr_plugin_settings_defaults()) on every save
    // (SBR_Settings_Builder custom_settings_data, SettingsManagerService::ajax_update_settings), so its first save also
    // stored these defaults, which have no control here (class/sbr-functions.php:282-283, the ai_write_enabled default).
    'fill_keys' => ['sbr_settings' => ['admin_error_notices' => \true, 'feed_issue_reports' => \true, 'ai_write_enabled' => \false]],
    'legacy' => [
        'save' => ['sbr_update_settings' => ['root' => 'settings', 'stored' => ['sbr_settings'], 'rest' => \true, 'defaults' => ['admin_error_notices', 'feed_issue_reports', 'ai_write_enabled'], 'server_owned' => ['variant_mismatch'], 'response' => ['settings' => ['ai_write_enabled' => ['sbr_settings', 'ai_write_enabled'], 'ai_write_enabled_loaded' => ['sbr_settings', 'ai_write_enabled']]]]],
        // defaults: keys of sbr_plugin_settings_defaults() with no control, which the released page posted and stored even on a fresh site; server_owned: the released handler dropped it (SMASH-1402); response: only the MCP write state, as released (never the license key)
        'notices' => 'sbr_admin_notices_filter',
    ],
    'cron' => \defined('SBR_PRO') && \SBR_PRO ? 'sbr_external_reviews_refresh' : 'sbr_feed_update',
    // Free refreshes on its feed update event
    'product' => 'Reviews Feed Pro',
    'license' => [
        'status_text' => ['active' => 'Your %s license is Active!', 'inactive' => 'Your %s license is Inactive!', 'expired' => 'Your %s license is Expired!'],
        // the mockup's casing
        'msgs' => ['activate' => 'License Activated!', 'deactivate' => 'License Deactivated!', 'test_fail' => \false],
        // released; its test said nothing on failure (the plugin text blamed authentication when the server was down)
        'install' => \true,
        // the released Lite button said "Install Pro"; the others said "Activate"
        'upgrade_inactive' => $sbr_elite,
        // released 2.20.0 hid Upgrade on an Elite license (pluginStatus.license_tier === 3, SMASH-2872)
        'status' => ['option' => 'sbr_settings', 'key' => 'license_status'],
        'key' => ['option' => 'sbr_settings', 'key' => 'license_key'],
        'data' => ['option' => 'sbr_settings', 'key' => 'license_info'],
        'remove' => ['set' => [['sbr_settings', 'license_key']], 'only' => ['inactive', '']],
        // emptied on the inactive card + Save: only the key goes, as on the other plugins
        'inactive' => ['inactive', 'deactivated', ''],
        // Deactivate stores license_status '' and keeps the key (LicenseManagerService::clear_local_license_state), so '' with a key is the deactivated card: no Recheck
        'actions' => [
            // Lite "Install Pro" goes through SBR_Upgrader::maybe_upgrade_redirect, as on the old page.
            'activate' => \defined('SBR_PRO') && \SBR_PRO ? 'sbr_activate_license' : 'sbr_maybe_upgrade_redirect',
            'deactivate' => 'sbr_deactivate_license',
            'test' => \defined('SBR_PRO') && \SBR_PRO ? 'sbr_test_connection' : 'sb_settings_test_store',
            // Pro's own handler; Lite: the store check Facebook Lite runs
            'recheck' => \defined('SBR_PRO') && \SBR_PRO ? 'sb_settings_recheck_store' : null,
        ],
        'item' => \defined('SBR_PLUGIN_NAME') ? \SBR_PLUGIN_NAME : 'Reviews Feed Pro',
    ],
    // MCP abilities (Free and Pro, as SBR_General_Tab on development shows them): the AI Agents card and its write
    // toggle, on the key SBR_Write_Gate reads; Lite also lists what Pro adds.
    'ai' => ['write' => ['option' => 'sbr_settings', 'key' => 'ai_write_enabled', 'on' => \true, 'off' => \false, 'default' => \false], 'upsell' => ['features' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Abilities\SBR_Pro_Upsell::banner_feature_names', 'url' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Abilities\SBR_Pro_Upsell::upgrade_url']],
    'utm' => 'reviews-%s',
    // utm_campaign of the released settings screen links, %s = plan
    'urls' => [
        'manage' => 'https://smashballoon.com/account/?reviews&utm_campaign=reviews-pro&utm_source=settings&utm_medium=license&utm_content=Manage',
        // released ManageLicenseKey.js
        'upgrade' => 'https://smashballoon.com/reviews-feed/pricing/',
        'demo' => 'https://smashballoon.com/reviews-feed/demo/',
        'features' => 'https://smashballoon.com/reviews-feed/features/',
        'gdpr_doc' => 'https://smashballoon.com/doc/reviews-feed-gdpr-compliance/',
    ],
    'sources' => [
        'shortcode' => 'reviews-feed',
        // the "Used in" list shows each feed's shortcode
        'connect' => '&connect_source=1',
        // sb-reviews 181bb1e opens its source modal
        'table' => 'sbr_sources',
        'feeds' => 'sbr_feeds',
        'delete' => 'sbr_feed_saver_manager_delete_source',
        'page' => 'sbr',
        'columns' => [
            'id' => 'account_id',
            'type' => 'provider',
            'name' => 'name',
            // Card type labels, as the mockup; providers it does not show keep their own name.
            'types' => ['google' => 'Google business profile', 'yelp' => 'Yelp', 'facebook' => 'Facebook page reviews', 'trustpilot' => 'Trustpilot', 'wordpress.org' => 'WordPress.org plugin', 'tripadvisor' => 'Tripadvisor', 'airbnb' => 'Airbnb', 'booking' => 'Booking.com', 'aliexpress' => 'AliExpress', 'collection' => 'Collection'],
            // sbr_feed_saver_manager_delete_source reads these POST fields.
            'args' => ['sourceID' => 'row_id', 'sourceAccountID' => 'account_id', 'sourceProvider' => 'account_type', 'isCollection' => 'is:collection'],
        ],
    ],
    'feeds_table' => 'sbr_feeds',
    // Export a feed: one item of the plugin's own feed list, the shape its Import reads (old page parity).
    'export' => ['prefix' => 'sbr', 'rows' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Customizer\DB::get_feeds_list'],
    'strings' => [['label' => 'Write a Review', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.writeReview', 'fill' => $sbr_tr('writeReview', 'Write a Review')], 'placeholder' => 'Write a Review']], 'help' => 'Header button'], ['label' => 'Over %s Reviews', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.reviewsHeader', 'fill' => $sbr_tr('reviewsHeader', 'Over %s Reviews')], 'placeholder' => 'Over %s Reviews']], 'help' => 'Header count. %s becomes the number'], ['label' => 'hour / hours', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.hour', 'fill' => $sbr_tr('hour', 'hour')], 'placeholder' => 'hour'], ['field' => ['option' => 'sbr_settings', 'key' => 'translations.hours', 'default' => $sbr_tr('hours', 'hours')], 'placeholder' => 'hours']], 'help' => 'Timestamp unit'], ['label' => 'ago', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.ago', 'fill' => $sbr_tr('ago', 'ago')], 'placeholder' => 'ago']], 'help' => 'Timestamp suffix, e.g. “2 hours ago”'], ['group' => 'Timestamps', 'more' => \true], ['label' => 'second / seconds', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.second', 'fill' => $sbr_tr('second', 'second')], 'placeholder' => 'second'], ['field' => ['option' => 'sbr_settings', 'key' => 'translations.seconds', 'default' => $sbr_tr('seconds', 'seconds')], 'placeholder' => 'seconds']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'minute / minutes', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.minute', 'fill' => $sbr_tr('minute', 'minute')], 'placeholder' => 'minute'], ['field' => ['option' => 'sbr_settings', 'key' => 'translations.minutes', 'default' => $sbr_tr('minutes', 'minutes')], 'placeholder' => 'minutes']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'day / days', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.day', 'fill' => $sbr_tr('day', 'day')], 'placeholder' => 'day'], ['field' => ['option' => 'sbr_settings', 'key' => 'translations.days', 'default' => $sbr_tr('days', 'days')], 'placeholder' => 'days']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'week / weeks', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.week', 'fill' => $sbr_tr('week', 'week')], 'placeholder' => 'week'], ['field' => ['option' => 'sbr_settings', 'key' => 'translations.weeks', 'default' => $sbr_tr('weeks', 'weeks')], 'placeholder' => 'weeks']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'month / months', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.month', 'fill' => $sbr_tr('month', 'month')], 'placeholder' => 'month'], ['field' => ['option' => 'sbr_settings', 'key' => 'translations.months', 'default' => $sbr_tr('months', 'months')], 'placeholder' => 'months']], 'help' => 'Timestamp unit', 'more' => \true], ['label' => 'year / years', 'fields' => [['field' => ['option' => 'sbr_settings', 'key' => 'translations.year', 'fill' => $sbr_tr('year', 'year')], 'placeholder' => 'year'], ['field' => ['option' => 'sbr_settings', 'key' => 'translations.years', 'default' => $sbr_tr('years', 'years')], 'placeholder' => 'years']], 'help' => 'Timestamp unit', 'more' => \true]],
    'bind' => [
        'import_feed' => ['ajax' => 'sbr_import_feed_settings'],
        'export_feed' => ['export' => \true],
        'preserve_settings' => ['option' => 'sbr_settings', 'key' => 'preserve_settings', 'on' => \true, 'off' => \false, 'fill' => null],
        // not in the released defaults: its first save never wrote it
        'gdpr' => ['option' => 'sbr_settings', 'key' => 'gdpr', 'default' => 'auto', 'fill' => null],
        'usage_tracking' => ['option' => 'sbr_settings', 'key' => 'usagetracking', 'on' => \true, 'off' => \false, 'default' => \defined('SBR_PRO') && \true === \SBR_PRO],
        // Util::sbr_is_pro(), what UsageTracking\Config::is_enabled() falls back to.
        'cache_status_text' => ['text' => $sbr_elite ? 'Twice daily' : 'Daily'],
        'clear_cache' => ['ajax' => 'sbr_clear_all_caches'],
        'reset_image_storage' => ['ajax' => 'sbr_reset_local_images'],
        'image_optimization' => ['option' => 'sbr_settings', 'key' => 'optimize_images', 'on' => \true, 'off' => \false, 'default' => \true],
        // sbr_plugin_settings_defaults(), what Util::optimize_images_enabled() falls back to
        'enqueue_js_in_head' => ['option' => 'sbr_settings', 'key' => 'enqueue_js_in_header', 'on' => \true, 'off' => \false],
        'locale' => [
            'option' => 'sbr_settings',
            'key' => 'localization',
            'default' => '',
            // sbr_plugin_settings_defaults(); 'default' is the per-feed "use the global setting" value
            // The shared list is Facebook's WordPress locales; Reviews stores Google language codes.
            'values' => ['de_DE' => null, 'Deutsch (Schweiz, Du)' => null, 'English (South Africa)' => null, 'en_US' => null, 'Español de Puerto Rico' => null, 'Español de República Dominicana' => null, 'fr_FR' => null, 'nb_NO' => null, 'Português do Brasil' => null, 'हिन्दी' => null, '中文（简体）' => null],
            // The plugin's own list when loaded, else the released page's list (Google language codes);
            // a stored code it does not list stays selectable.
            'options' => $sbr_langs ? \array_map(function ($value, $label) {
                return ['value' => (string) $value, 'label' => $label];
            }, \array_keys($sbr_langs), $sbr_langs) : [['value' => '', 'label' => 'No translation'], ['value' => 'en', 'label' => 'English'], ['value' => 'af', 'label' => 'Afrikaans'], ['value' => 'am', 'label' => 'Amharic'], ['value' => 'ar', 'label' => 'Arabic'], ['value' => 'az', 'label' => 'Azerbaijani'], ['value' => 'be', 'label' => 'Belarusian'], ['value' => 'bg', 'label' => 'Bulgarian'], ['value' => 'bn', 'label' => 'Bengali'], ['value' => 'bs', 'label' => 'Bosnian'], ['value' => 'ca', 'label' => 'Catalan'], ['value' => 'cs', 'label' => 'Czech'], ['value' => 'da', 'label' => 'Danish'], ['value' => 'de', 'label' => 'German'], ['value' => 'el', 'label' => 'Greek'], ['value' => 'en-AU', 'label' => 'English (Australian)'], ['value' => 'en-GB', 'label' => 'English (Great Britain)'], ['value' => 'es', 'label' => 'Spanish'], ['value' => 'es-419', 'label' => 'Spanish (Latin America)'], ['value' => 'et', 'label' => 'Estonian'], ['value' => 'eu', 'label' => 'Basque'], ['value' => 'fa', 'label' => 'Farsi'], ['value' => 'fi', 'label' => 'Finnish'], ['value' => 'fil', 'label' => 'Filipino'], ['value' => 'fr', 'label' => 'French'], ['value' => 'fr-CA', 'label' => 'French (Canada)'], ['value' => 'gl', 'label' => 'Galician'], ['value' => 'gu', 'label' => 'Gujarati'], ['value' => 'hi', 'label' => 'Hindi'], ['value' => 'hr', 'label' => 'Croatian'], ['value' => 'hu', 'label' => 'Hungarian'], ['value' => 'hy', 'label' => 'Armenian'], ['value' => 'id', 'label' => 'Indonesian'], ['value' => 'is', 'label' => 'Icelandic'], ['value' => 'it', 'label' => 'Italian'], ['value' => 'iw', 'label' => 'Hebrew'], ['value' => 'ja', 'label' => 'Japanese'], ['value' => 'ka', 'label' => 'Georgian'], ['value' => 'kk', 'label' => 'Kazakh'], ['value' => 'km', 'label' => 'Khmer'], ['value' => 'kn', 'label' => 'Kannada'], ['value' => 'ko', 'label' => 'Korean'], ['value' => 'ky', 'label' => 'Kyrgyz'], ['value' => 'lo', 'label' => 'Lao'], ['value' => 'lt', 'label' => 'Lithuanian'], ['value' => 'lv', 'label' => 'Latvian'], ['value' => 'mk', 'label' => 'Macedonian'], ['value' => 'ml', 'label' => 'Malayalam'], ['value' => 'mn', 'label' => 'Mongolian'], ['value' => 'mr', 'label' => 'Marathi'], ['value' => 'ms', 'label' => 'Malay'], ['value' => 'my', 'label' => 'Burmese'], ['value' => 'ne', 'label' => 'Nepali'], ['value' => 'nl', 'label' => 'Dutch'], ['value' => 'no', 'label' => 'Norwegian'], ['value' => 'pa', 'label' => 'Punjabi'], ['value' => 'pl', 'label' => 'Polish'], ['value' => 'pt', 'label' => 'Portuguese'], ['value' => 'pt-BR', 'label' => 'Portuguese (Brazil)'], ['value' => 'pt-PT', 'label' => 'Portuguese (Portugal)'], ['value' => 'ro', 'label' => 'Romanian'], ['value' => 'ru', 'label' => 'Russian'], ['value' => 'si', 'label' => 'Sinhalese'], ['value' => 'sk', 'label' => 'Slovak'], ['value' => 'sl', 'label' => 'Slovenian'], ['value' => 'sq', 'label' => 'Albanian'], ['value' => 'sr', 'label' => 'Serbian'], ['value' => 'sv', 'label' => 'Swedish'], ['value' => 'sw', 'label' => 'Swahili'], ['value' => 'ta', 'label' => 'Tamil'], ['value' => 'te', 'label' => 'Telugu'], ['value' => 'th', 'label' => 'Thai'], ['value' => 'tr', 'label' => 'Turkish'], ['value' => 'uk', 'label' => 'Ukrainian'], ['value' => 'ur', 'label' => 'Urdu'], ['value' => 'uz', 'label' => 'Uzbek'], ['value' => 'vi', 'label' => 'Vietnamese'], ['value' => 'zh', 'label' => 'Chinese'], ['value' => 'zh-CN', 'label' => 'Chinese (Simplified)'], ['value' => 'zh-HK', 'label' => 'Chinese (Hong Kong)'], ['value' => 'zh-TW', 'label' => 'Chinese (Traditional)'], ['value' => 'zu', 'label' => 'Zulu']],
        ],
    ],
    'footer' => ['caching' => $sbr_elite ? [] : [['label' => 'Check external review sources twice daily with Elite{{icon:arrow}}', 'plan' => null, 'wpcode' => \false]]],
    'sections' => ['sources' => ['description' => 'The review platforms your feeds pull reviews from.'], 'import-export' => ['description' => 'Move feeds and collections between sites as JSON files.'], 'caching' => ['label' => 'Review updates', 'description' => 'How often your sources are checked for new reviews.'], 'media' => ['description' => 'How review images are stored and sized.'], 'language' => ['label' => 'Language', 'description' => 'The language reviews are translated into.']],
    'copy' => [
        // sbr_import_feed_settings reads $_FILES['feedFile'].
        'import_feed' => ['upload' => 'feedFile'],
        'preserve_settings' => ['help' => 'Keep all of your feeds, collections and settings even if the plugin is uninstalled.'],
        'gdpr' => ['help' => 'Only load review content and assets after visitors give consent. Automatic detects your consent plugin.'],
        'cache_status' => ['label' => 'Check for new reviews'],
        // Review updates: the object differs (inconsistencies.html)
        'clear_cache' => ['label' => 'Refresh reviews now', 'help' => 'Pulls fresh reviews right away with a full resync from every source.'],
        'image_optimization' => ['help' => 'Stores local copies of reviewer photos in multiple sizes and serves the smallest one that fits, so feeds load faster.'],
        'usage_tracking' => ['help' => 'Send an anonymous weekly report about your settings to help us prevent plugin and theme conflicts. No access tokens, emails or user info is sent.'],
        'locale' => ['label' => 'Review language', 'help' => 'Translates the reviews shown in all feeds. Override this per feed in the feed editor. Only Google supports translated reviews. Other platforms show reviews in their original language.'],
    ],
    'omit' => ['delete_platform_data', 'cache_interval', 'cache_duration', 'custom_templates', 'show_credit', 'admin_error_notice', 'email_reports', 'email_day', 'email_addresses', 'reset_error_log', 'js_image_loading', 'ajax_theme', 'custom_css', 'custom_js'],
    'extra' => [
        // Kept from the old page, not in the mockup: schema.org rich snippets (default on, missing key reads as on).
        ['section' => 'seo', 'tab' => 'customization', 'after' => null, 'new_section' => ['id' => 'seo', 'label' => 'Search', 'description' => 'How feeds show up in search results.', 'after' => 'translations'], 'control' => ['type' => 'toggle', 'key' => 'enable_schema', 'kept' => \true, 'label' => 'Rich snippets (SEO schema)', 'help' => 'Add schema.org markup (star ratings and reviews) so your feeds can appear as rich snippets in Google search results. When All in One SEO is active the markup is merged into its schema. Turn this off if another plugin or your theme already outputs review schema for the page.', 'bind' => ['option' => 'sbr_settings', 'key' => 'enableSchema', 'on' => \true, 'off' => \false, 'default' => \true]]],
        ['section' => 'api-keys', 'tab' => 'general', 'after' => null, 'control' => [
            'type' => 'group',
            'controls' => [['type' => 'text', 'key' => 'google_api_key_value', 'ariaLabel' => 'Google API key', 'masked' => \true, 'placeholder' => 'Paste API key', 'param' => 'apiKey', 'value' => ['option' => 'sbr_apikeys', 'key' => 'google']], [
                'type' => 'action',
                'buttonLabel' => 'Add',
                'key' => 'google_api_key_save',
                'bind' => ['ajax' => 'sbr_feed_saver_manager_update_api_key', 'args' => ['provider' => 'google'], 'ok' => 'apikey=valid'],
                // A stored key shows the quiet Remove, as in the mockup.
                'when_stored' => ['value' => ['option' => 'sbr_apikeys', 'key' => 'google'], 'buttonLabel' => 'Remove', 'variant' => 'quiet', 'confirm' => \defined('SBR_PRO') && \SBR_PRO ? 'Remove the Google API key? Google sources then refresh through the Smash Balloon service once a week.' : 'Remove the Google API key? Google sources stop getting new reviews until you add a key again.', 'args' => ['provider' => 'google', 'removeApiKey' => 'true']],
            ]],
            'label' => 'Google API key',
            // Keyless Google: Pro refetches once a week (Pro\Utils\FreeRetriever already_fetched_week), Free once per source until Clear All Caches (Common\Utils\FreeRetriever already_fetched).
            'help' => \defined('SBR_PRO') && \SBR_PRO ? 'Without a key, Google reviews refresh through the Smash Balloon service once a week. Add your own key to fetch new reviews as they arrive.' : 'Without a key, Google reviews are fetched once when you add a source. Add your own key to keep getting new reviews.',
            'id' => 'google_api_key',
        ], 'new_section' => ['id' => 'api-keys', 'label' => 'API keys', 'description' => 'Per-platform keys used to fetch reviews. Trustpilot, WordPress.org and Facebook sources don\'t need one.', 'after' => 'sources']],
        ['section' => 'api-keys', 'tab' => 'general', 'after' => 'google_api_key', 'control' => ['type' => 'group', 'controls' => [['type' => 'text', 'key' => 'yelp_api_key_value', 'ariaLabel' => 'Yelp API key', 'masked' => \true, 'placeholder' => 'Paste API key', 'param' => 'apiKey', 'value' => ['option' => 'sbr_apikeys', 'key' => 'yelp']], [
            'type' => 'action',
            'buttonLabel' => 'Add',
            'key' => 'yelp_api_key_save',
            'bind' => ['ajax' => 'sbr_feed_saver_manager_update_api_key', 'args' => ['provider' => 'yelp'], 'ok' => 'apikey=valid'],
            // A stored key shows the quiet Remove, as in the mockup.
            'when_stored' => ['value' => ['option' => 'sbr_apikeys', 'key' => 'yelp'], 'buttonLabel' => 'Remove', 'variant' => 'quiet', 'confirm' => \defined('SBR_PRO') && \SBR_PRO ? 'Remove the Yelp API key? Yelp sources then refresh through the Smash Balloon service once a week.' : 'Remove the Yelp API key? Yelp sources stop getting new reviews until you add a key again.', 'args' => ['provider' => 'yelp', 'removeApiKey' => 'true']],
        ]], 'label' => 'Yelp API key', 'help' => 'Optional. Add your own key if new Yelp reviews stop showing due to API limits.', 'id' => 'yelp_api_key'], 'new_section' => ['id' => 'api-keys', 'label' => 'API keys', 'description' => 'Per-platform keys used to fetch reviews. Trustpilot, WordPress.org and Facebook sources don\'t need one.', 'after' => 'sources']],
        ['section' => 'api-keys', 'tab' => 'general', 'after' => 'yelp_api_key', 'control' => [
            'type' => 'group',
            'controls' => [['type' => 'text', 'key' => 'tripadvisor_api_key_value', 'ariaLabel' => 'TripAdvisor API key', 'masked' => \true, 'placeholder' => 'Paste API key', 'param' => 'apiKey', 'value' => ['option' => 'sbr_apikeys', 'key' => 'tripadvisor']], [
                'type' => 'action',
                'buttonLabel' => 'Add',
                'key' => 'tripadvisor_api_key_save',
                'bind' => ['ajax' => 'sbr_feed_saver_manager_update_api_key', 'args' => ['provider' => 'tripadvisor'], 'ok' => 'apikey=valid'],
                // A stored key shows the quiet Remove, as in the mockup.
                'when_stored' => ['value' => ['option' => 'sbr_apikeys', 'key' => 'tripadvisor'], 'buttonLabel' => 'Remove', 'variant' => 'quiet', 'confirm' => 'Remove the TripAdvisor API key? TripAdvisor sources stop getting new reviews until you add a key again.', 'args' => ['provider' => 'tripadvisor', 'removeApiKey' => 'true']],
            ]],
            'label' => 'TripAdvisor API key',
            'help' => 'Required. TripAdvisor sources can\'t fetch reviews without a key.',
            // the design's copy (reviews-settings.html). Released Util::all_providers says the relay falls back to a shared key: copy only, flagged
            'badge' => ['variant' => 'elite', 'label' => 'ELITE'],
            'plan' => 'elite',
            'id' => 'tripadvisor_api_key',
        ], 'new_section' => ['id' => 'api-keys', 'label' => 'API keys', 'description' => 'Per-platform keys used to fetch reviews. Trustpilot, WordPress.org and Facebook sources don\'t need one.', 'after' => 'sources']],
        ['section' => 'import-export', 'tab' => 'general', 'after' => 'export_feed', 'control' => [
            'type' => 'action',
            'buttonLabel' => 'Import',
            'icon' => 'import',
            'upload' => 'feedFile',
            // sbr_import_full_collection reads $_FILES['feedFile'].
            'key' => 'import_collection',
            'label' => 'Import a collection',
            'help' => 'Add a collection, including its curated reviews, from a file exported on another site.',
            'bind' => ['ajax' => 'sbr_import_full_collection'],
        ]],
        ['section' => 'import-export', 'tab' => 'general', 'after' => 'import_collection', 'control' => ['type' => 'group', 'controls' => [['type' => 'select', 'key' => 'export_collection_id', 'param' => 'collection_id', 'ariaLabel' => 'Select collection to export', 'options' => ['source' => ['table' => 'sbr_sources', 'where' => ['provider' => 'collection'], 'value' => 'account_id', 'label' => 'name'], 'placeholder' => 'Select collection']], ['type' => 'action', 'buttonLabel' => 'Export', 'icon' => 'export', 'download' => \true, 'key' => 'export_collection_action', 'bind' => ['ajax' => 'sbr_feed_saver_manager_export_collection', 'unwrap' => 'collection', 'filename' => 'sbr-{collection_id}.json']]], 'label' => 'Export a collection', 'help' => 'Download a collection to import on another site.', 'id' => 'export_collection']],
        ['section' => 'translations', 'tab' => 'customization', 'after' => 'translations', 'control' => ['type' => 'group', 'controls' => [], 'id' => 'note']],
    ],
    'rail' => ['logo' => 'reviews-logo.svg', 'logo_size' => 36, 'kicker' => 'Turn reviews into new customers', 'product' => 'Reviews Feed Pro', 'features' => ['Add reviews from Facebook, Trustpilot and more', 'Boost search results with review rich snippets', 'Turn heads with review notification popups', 'Style your reviews with carousel and masonry layouts', 'Show only your best reviews with rating filters', 'Pick which reviews appear with visual moderation', 'Priority support'], 'more' => 'Plus 20+ more Pro features'],
];
