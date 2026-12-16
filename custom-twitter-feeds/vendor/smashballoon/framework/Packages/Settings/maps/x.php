<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * X Feed settings map: binds the shared schema to the option keys the plugin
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
// X's own global, called by name so php-scoper neither prefixes it nor adds a global alias (see AboutUs ContentProvider::x_brand).
// Released default_settings_options(): Pro reads the stored rebranding (v2.12.1 CTF_Global_Settings.php:776, 804), Free is always 'Retweeted'.
$ctf_stored = \function_exists('get_option') ? \get_option('ctf_options') : \false;
$ctf_reposts = \defined('CTF_PRODUCT_ID') && \is_array($ctf_stored) && isset($ctf_stored['rebranding']) && \true === $ctf_stored['rebranding'];
// Use X branding off: the Twitter name, as the released settings page (v2.12.1 "Your Twitter Feed Pro license is Active!", "Use Twitter Feed with ...") and the nav.
// Read as ctf_should_rebrand_to_x() does (stored value, default on) without building X's translated defaults.
$ctf_x = !\is_array($ctf_stored) || !isset($ctf_stored['rebranding']) || \true === $ctf_stored['rebranding'];
return [
    'name' => $ctf_x ? 'X Feed' : 'Twitter Feed',
    'platform' => $ctf_x ? 'X' : 'Twitter',
    // released 2.12.x said Twitter in this copy
    'items' => 'tweets',
    'item' => 'tweet',
    'always_effects' => \true,
    // ctf_save_settings restarted the cron and cleared stored caches on every save
    'nonce' => ['free' => 'ctf_admin_nonce', 'pro' => 'ctf-admin'],
    // Lite handlers check ctf_admin_nonce
    'nonce_field' => 'nonce',
    // Old page save action, kept as an alias (SettingsPage::ajax_legacy_save): its payload names, as ctf_save_settings read them.
    'legacy' => ['save' => ['ctf_save_settings' => [
        'root' => 'model',
        'fields' => ['general.preserveSettings' => 'ctf_options[preserve_settings]', 'feeds.gdpr' => 'ctf_options[gdpr]', 'feeds.cronInterval' => 'ctf_options[ctf_cache_cron_interval]', 'feeds.cronTime' => 'ctf_options[ctf_cache_cron_time]', 'feeds.cronAmPm' => 'ctf_options[ctf_cache_cron_am_pm]', 'advanced.enableintents' => 'ctf_options[disableintents]', 'advanced.ai_write_enabled' => 'ctf_options[ctf_ai_write_enabled]', 'advanced.usage_tracking' => 'ctf_usage_tracking[enabled]'],
        'prefix' => ['translation.' => 'ctf_options', 'advanced.' => 'ctf_options'],
        // The old handler cast each advanced key with (bool) and stored each translation key as posted (its foreach,
        // CTF_Global_Settings.php v2.12.1:190-192): 'typed' is no cast kind, so legacy_raw keeps the posted value.
        'prefix_kind' => ['advanced.' => 'bool', 'translation.' => 'typed'],
        // ctf_save_settings read each of these as (bool) $advanced[...], so a key the page did not post stored false
        // (enableintents: disableintents true). v2.12.1:206-225, v2.12.0:173-191.
        'absent_off' => \array_merge(['advanced.rebranding', 'advanced.resizing', 'advanced.persistentcache', 'advanced.ajax_theme', 'advanced.headenqueue', 'advanced.customtemplates', 'advanced.creditctf', 'advanced.autores', 'advanced.enableintents', 'advanced.sslonly', 'advanced.curlcards', 'advanced.ai_write_enabled'], \defined('CTF_PRODUCT_ID') ? ['advanced.video_caching'] : []),
        // Pro v2.12.1:228 took the posted MCP write value as is; Free v2.12.0:191 ran reconcile_ai_write_toggle (the shared guard).
        'ai_reconcile' => !\defined('CTF_PRODUCT_ID'),
        // ctf_license_key sits outside the model: what ctf_save_settings did with it (v2.12.1:140-162, v2.12.0:94-116).
        'after' => static function (array $post) {
            $key = \sanitize_text_field(isset($post['ctf_license_key']) ? (string) $post['ctf_license_key'] : '');
            if ('inactive' == \get_option('ctf_license_status')) {
                // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- the released check.
                if ('' === $key) {
                    \delete_option('ctf_license_key');
                    \delete_option('ctf_license_data');
                    \delete_option('ctf_license_status');
                } else {
                    \update_option('ctf_license_key', $key);
                }
                return;
            }
            $stored = \trim((string) \get_option('ctf_license_key'));
            if ('' === $key && '' !== $stored) {
                \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Schema::call('bare TwitterFeed\Admin\CTF_Global_Settings->get_license_data', \defined('CTF_PRODUCT_NAME') ? [$stored, 'deactivate_license', \CTF_PRODUCT_NAME] : [$stored, 'deactivate_license']);
                \delete_option('ctf_license_key');
                \delete_option('ctf_license_data');
                \delete_option('ctf_license_status');
            }
        },
        // No control on the new page (custom code moved, deprecated rows read only): written as the old handler did.
        'raw' => [
            'feeds.customCSS' => ['ctf_options', 'custom_css', 'code'],
            'feeds.customJS' => ['ctf_options', 'custom_js', 'code'],
            'feeds.cachingType' => ['ctf_options', 'ctf_caching_type', 'text'],
            'feeds.cronAmPm' => ['ctf_options', 'ctf_cache_cron_am_pm', 'text'],
            // Free has no am/pm control; the old save wrote it
            'feeds.cronInterval' => ['ctf_options', 'ctf_cache_cron_interval', 'text'],
            // Free: no schedule control, the old save wrote it
            'feeds.cronTime' => ['ctf_options', 'ctf_cache_cron_time', 'text'],
            'general.siteKey' => ['ctf_options', 'site_access_token_free', 'text'],
            // CTF_SITE_ACCESS_TOKEN_KEY
            'feeds.cacheTime' => ['ctf_options', 'cache_time', 'text'],
            'feeds.cacheTimeUnit' => ['ctf_options', 'cache_time_unit', 'text'],
            'advanced.request_method' => ['ctf_options', 'request_method', 'text'],
            'advanced.cron_cache_clear' => ['ctf_options', 'cron_cache_clear', 'text'],
            'advanced.sslonly' => ['ctf_options', 'sslonly', 'bool'],
            'advanced.curlcards' => ['ctf_options', 'curlcards', 'bool'],
            // No AI card (WordPress before 6.9): the old handler still stored ctf_ai_write_enabled, never ai_write_enabled.
            'advanced.ai_write_enabled' => ['ctf_options', 'ctf_ai_write_enabled', 'bool'],
        ],
        // The old model posts advanced.usagetracking (read for display only); ctf_save_settings never stored it.
        'server_owned' => ['advanced.usagetracking'],
        'consent' => \true,
        'response' => ['cronNextCheck' => 'bare TwitterFeed\Admin\CTF_Global_Settings->get_cron_next_check', 'aiWriteEnabled' => ['ctf_options', 'ctf_ai_write_enabled']],
    ]], 'notices_action' => ['ctf_header_notices', 'ctf_admin_header_notices', 'ctf_admin_notices']],
    'cron' => 'ctf_smash_twitter_feed_update',
    'product' => $ctf_x ? 'X Feed Pro' : 'Twitter Feed Pro',
    // the mockup's name (x-settings.html licname note); Twitter while X branding is off
    'license' => [
        'status' => ['option' => 'ctf_license_status'],
        'install' => \true,
        // Lite: the one click upgrade, labelled Install Pro as in the mockup
        'key' => ['option' => 'ctf_license_key'],
        'data' => ['option' => 'ctf_license_data'],
        'args' => ['recheck' => ['option_name' => 'ctf']],
        // what the old page's Recheck posts with the key
        'msgs' => ['activate' => 'License Successfully Activated', 'deactivate' => 'License deactivated successfully.', 'activate_fail' => 'Couldn\'t Activate License', 'test_fail' => 'Connection failed'],
        // released
        // Emptied key + Save (CTF_Global_Settings save): as Instagram.
        'remove' => ['delete' => ['ctf_license_key', 'ctf_license_data', 'ctf_license_status'], 'deactivate' => 'bare TwitterFeed\Admin\CTF_Global_Settings->get_license_data'],
        // The old page rechecked the license data every 90 days on view.
        'recheck' => ['stamp' => 'ctf_license_last_check_timestamp', 'days' => 90, 'call' => 'bare TwitterFeed\Admin\CTF_Global_Settings->get_license_data'],
        'actions' => [
            'activate' => \defined('CTF_PRODUCT_ID') ? 'ctf_activate_license' : 'ctf_maybe_upgrade_redirect',
            // Lite "Install Pro": the old page's one click upgrade
            'deactivate' => 'ctf_deactivate_license',
            'test' => 'ctf_test_connection',
            'recheck' => 'ctf_recheck_connection',
        ],
    ],
    // MCP abilities (Free and Pro since development #317): the AI Agents card and its write toggle, on the key the
    // old page saved; Lite also lists what Pro adds.
    'ai' => ['write' => ['option' => 'ctf_options', 'key' => 'ctf_ai_write_enabled', 'on' => \true, 'off' => \false, 'default' => \false], 'upsell' => ['features' => 'TwitterFeed\Abilities\CTF_Pro_Upsell::banner_feature_names', 'url' => 'TwitterFeed\Abilities\CTF_Pro_Upsell::upgrade_url']],
    'utm' => 'twitter-%s',
    // utm_campaign of the released settings screen links, %s = plan
    'urls' => ['upgrade' => 'https://smashballoon.com/custom-twitter-feeds/pricing/', 'demo' => 'https://smashballoon.com/custom-twitter-feeds/demo/', 'features' => 'https://smashballoon.com/custom-twitter-feeds/features/', 'gdpr_doc' => 'https://smashballoon.com/doc/custom-twitter-feeds-gdpr-compliance/'],
    'feeds_table' => 'ctf_feeds',
    'plan' => ['cache_status' => 'free', 'cache_interval' => 'pro', 'scripts' => 'pro'],
    'strings' => [
        ['label' => 'Load More', 'fields' => [['field' => ['option' => 'ctf_options', 'key' => 'buttontext', 'raw' => \true], 'placeholder' => 'Load More']], 'help' => 'Button under the feed'],
        // default: what the released first save wrote (default_settings_options: Pro 'Reposts' while a stored rebranding is true), not the placeholder.
        ['label' => 'Reposts', 'fields' => [['field' => ['option' => 'ctf_options', 'key' => 'retweetedtext', 'raw' => \true, 'default' => $ctf_reposts ? 'Reposts' : 'Retweeted'], 'placeholder' => 'Reposts']], 'help' => 'Label on reposted tweets (“Retweeted” with legacy branding)'],
        ['label' => 'In Reply To', 'fields' => [['field' => ['option' => 'ctf_options', 'key' => 'inreplytotext', 'raw' => \true], 'placeholder' => 'In Reply To']], 'help' => 'Label on reply tweets', 'plan' => 'pro'],
        ['label' => 'm / h', 'fields' => [['field' => ['option' => 'ctf_options', 'key' => 'mtime', 'raw' => \true], 'placeholder' => 'm', 'aria' => 'minutes unit'], ['field' => ['option' => 'ctf_options', 'key' => 'htime', 'raw' => \true], 'placeholder' => 'h', 'aria' => 'hours unit']], 'help' => 'Timestamp units, e.g. “12m”, “5h”'],
        ['label' => 'now', 'fields' => [['field' => ['option' => 'ctf_options', 'key' => 'nowtime', 'raw' => \true], 'placeholder' => 'now']], 'help' => 'Timestamp for just-posted tweets'],
        ['group' => 'Thread text', 'more' => \true],
        ['label' => 'Show Thread', 'fields' => [['field' => ['option' => 'ctf_options', 'key' => 'showThread', 'raw' => \true], 'placeholder' => 'Show Thread']], 'help' => 'Expands a tweet thread', 'plan' => 'pro', 'more' => \true],
        ['label' => 'Hide Thread', 'fields' => [['field' => ['option' => 'ctf_options', 'key' => 'hideThread', 'raw' => \true], 'placeholder' => 'Hide Thread']], 'help' => 'Collapses an expanded thread', 'plan' => 'pro', 'more' => \true],
    ],
    // Every released save wrote [ enabled, last_send ] (CTF_Global_Settings.php v2.12.1:241-253): last_send kept or 0, and on a first save the
    // option is created with the edition default the page showed.
    // ctf_options: keys with no control the released first save also wrote, from get_settings_data() through ctf_save_settings
    // (v2.12.1 CTF_Global_Settings.php:198-228 and 1500-1589; v2.12.0:147-191 and 1397-1490), with their released types.
    'autoload_off' => ['ctf_usage_tracking'],
    // the released save wrote it with autoload off (CTF_Global_Settings.php v2.12.0:204-210)
    'fill_keys' => ['ctf_usage_tracking' => ['enabled' => \defined('CTF_PRODUCT_ID'), 'last_send' => 0], 'ctf_options' => \array_merge(
        [
            'cache_time' => '1',
            // default 1, through sanitize_text_field
            'cache_time_unit' => '3600',
            'request_method' => 'auto',
            'cron_cache_clear' => 'unset',
            'ctf_ai_write_enabled' => \false,
        ],
        // Posted only for users with unfiltered_html, as '' when nothing is stored.
        \function_exists('current_user_can') && \current_user_can('unfiltered_html') ? ['custom_css' => '', 'custom_js' => ''] : [],
        // Free has no control for these, but its model posted them (cron selects hidden, Pro-only boxes still in the model).
        \defined('CTF_PRODUCT_ID') ? [] : ['ctf_cache_cron_interval' => '12hours', 'ctf_cache_cron_time' => '1', 'ctf_cache_cron_am_pm' => 'am', 'resizing' => \true, 'headenqueue' => \false, 'autores' => \false, 'sslonly' => \false, 'curlcards' => \true, 'inreplytotext' => 'In Reply To']
    )],
    'bind' => [
        'import_feed' => ['ajax' => 'ctf_import_settings_json'],
        'export_feed' => ['ajax' => 'ctf_export_settings_json', 'method' => 'get', 'cap' => ['manage_twitter_feed_options', 'ctf_settings_pages_capability']],
        // the handler's check_privilege(), not the menu's manage_custom_twitter_feeds_options too
        'preserve_settings' => ['option' => 'ctf_options', 'key' => 'preserve_settings', 'on' => \true, 'off' => \false, 'fill' => ''],
        // default_settings_options() '': the released first save posted it untouched
        'gdpr' => ['option' => 'ctf_options', 'key' => 'gdpr', 'default' => 'auto'],
        'usage_tracking' => ['option' => 'ctf_usage_tracking', 'key' => 'enabled', 'on' => \true, 'off' => \false, 'default' => \defined('CTF_PRODUCT_ID')],
        // UsageTracking\Config::DEFAULT_ENABLED: true on Pro, false on Lite.
        'delete_platform_data' => ['ajax' => 'ctf_dpa_reset'],
        'cache_status_text' => ['text' => 'Every 3 days'],
        'cache_interval' => [
            'option' => 'ctf_options',
            'key' => 'ctf_cache_cron_interval',
            'default' => '12hours',
            // X stores 2hour, 12hours, 24hours (CTF_Global_Settings): no 30 minutes, and 2hour takes the 1 hour slot.
            'values' => ['30mins' => null, '1hour' => '2hour'],
            'options' => [['value' => '2hour', 'label' => 'Every 2 hours'], ['value' => '12hours', 'label' => 'Every 12 hours'], ['value' => '24hours', 'label' => 'Every 24 hours']],
        ],
        'cache_time' => ['option' => 'ctf_options', 'key' => 'ctf_cache_cron_time', 'default' => '1'],
        'cache_ampm' => ['option' => 'ctf_options', 'key' => 'ctf_cache_cron_am_pm', 'default' => 'am'],
        // The handler clears and restarts the cron only when a `model` is posted (the old page always sends one).
        'clear_cache' => ['ajax' => 'ctf_clear_cache_settings', 'args' => ['model' => '{"feeds":{}}']],
        'reset_image_storage' => ['ajax' => 'ctf_clear_image_resize_cache', 'pro_only' => \true],
        // released Free disabled the button with the switch
        'image_optimization' => ['option' => 'ctf_options', 'key' => 'resizing', 'on' => \true, 'off' => \false, 'default' => \true, 'pro_only' => \true, 'locked_on_unless' => ['gdpr', 'no']],
        // Pro keeps resizing on unless GDPR is "no" (ctf_image_resizing_disabled, custom-twitter-feeds-pro#793), as Facebook.
        'enqueue_js_in_head' => ['option' => 'ctf_options', 'key' => 'headenqueue', 'on' => \true, 'off' => \false],
        'custom_templates' => ['option' => 'ctf_options', 'key' => 'customtemplates', 'on' => \true, 'off' => \false],
        'show_credit' => ['option' => 'ctf_options', 'key' => 'creditctf', 'on' => \true, 'off' => \false],
        'ajax_theme' => ['option' => 'ctf_options', 'key' => 'ajax_theme', 'on' => \true, 'off' => \false],
        'custom_css' => ['copy' => ['option' => 'ctf_options', 'key' => 'custom_css']],
        'custom_js' => ['copy' => ['option' => 'ctf_options', 'key' => 'custom_js']],
    ],
    'footer' => [
        'caching' => [['label' => 'Check for new posts more often with {name} Pro{{icon:arrow}}', 'plan' => 'free', 'wpcode' => \false]],
        // Released Free (admin/views/settings/tab/advanced.php) linked the locked Image optimization row to this demo.
        'media' => [['label' => 'Optimize images with {name} Pro{{icon:arrow}}', 'plan' => 'free', 'wpcode' => \false, 'url' => 'https://smashballoon.com/custom-twitter-feeds/demo/?utm_campaign=twitter-free&utm_source=settings&utm_medium=optimize-images']],
    ],
    'sections' => ['caching' => ['description' => 'How often feeds pull new {items} from {platform}, and what that costs.'], 'media' => ['description' => 'How images and video are stored and sized.']],
    // The released GDPR help per option (admin/views/settings/tab/feeds.php, CTF_Global_Settings gdprBox and get_gdpr_auto_info()).
    // A detected consent plugin shows its name and the list toggle; the released 'someFacebook' line resolved to nothing here.
    'gdpr_notice' => ['domain' => 'custom-twitter-feeds', 'yes' => 'No requests will be made to third-party websites. To accommodate this, some features of the plugin will be limited.', 'no' => 'The plugin will function as normal and load images and videos directly from Twitter', 'auto_none' => ['free' => 'No GDPR consent plugin detected. Install a compatible %sGDPR consent plugin%s, or manually enable the setting to display a GDPR compliant version of the feed to all visitors.', 'pro' => 'No GDPR consent plugin detected. Install a compatible {a}GDPR consent plugin{/a}, or manually enable the setting to display a GDPR compliant version of the feed to all visitors.'], 'auto_none_args' => ['free' => ['{a}', '{/a}'], 'pro' => []], 'auto_none_link' => ' href="https://smashballoon.com/doc/custom-twitter-feeds-gdpr-compliance/?twitter&utm_campaign=twitter-free&utm_source=settings&utm_medium=docs" target="_blank" rel="nofollow noopener"', 'detect' => 'TwitterFeed\CTF_GDPR_Integrations::gdpr_plugins_active', 'limited_when_detected' => \true, 'limited' => ['headline' => 'Features that would be disabled or limited include: ', 'items' => ['free' => ['Only local images (not from Twitter\'s CDN) will be displayed in the feed.', 'Users will leave your site in order to reply, share, or like a tweet in your feed.'], 'pro' => ['Only local images (not from Twitter\'s CDN) will be displayed in the feed.', 'Placeholder blank images will be displayed until images are available.', 'To view videos, visitors will click a link to view the video on Twitter.', 'Carousel posts will only show the first image in the lightbox.', 'The maximum image resolution will be 640 pixels wide in the lightbox.']]]],
    'copy' => [
        'cache_time' => ['ariaLabel' => 'Hour of day'],
        'cache_ampm' => ['ariaLabel' => 'AM or PM'],
        'show_credit' => ['help' => 'Display a small "Custom Twitter Feeds Plugin" link under feeds.'],
        // templates/footer.php link text
        'image_optimization' => [
            // Free never resizes (pro_only, shown off and locked), so only Pro says it stays on under GDPR (SMASH-2973).
            'help' => ['free' => 'Stores local copies of images in several sizes so feeds load the smallest one that fits.', 'pro' => 'Stores local copies of images in several sizes so feeds load the smallest one that fits. Kept on automatically while GDPR is active.'],
        ],
        'gdpr' => ['help' => 'Only load images and videos from {platform}\'s servers after visitors give consent. Automatic detects your consent plugin.'],
        // Released Free (CTF_Global_Settings cachingBox noticeText and manageAccount description, SMASH-2914): every 3 days, with its doc.
        'cache_status' => ['help' => 'Due to {platform} API changes, we have to limit feed updates to once every 3 days.', 'link' => ['label' => 'Read more about the {platform} API changes', 'href' => 'https://smashballoon.com/doc/smash-balloon-twitter-changes/?twitter&utm_campaign=twitter-free&utm_source=settings&utm_medium=docs#free-version']],
        'cache_interval' => ['help' => 'Each check spends one daily update per source.', 'nextcheck' => \false, 'status_fn' => 'x_api_meter'],
        'clear_cache' => ['help' => ['pro' => 'Pulls fresh {items} right away. Spends one daily update per source.', 'free' => 'Pulls fresh {items} right away.']],
    ],
    'omit' => ['sources', 'cache_duration', 'locale', 'admin_error_notice', 'email_reports', 'email_day', 'email_addresses', 'reset_error_log', 'js_image_loading'],
    'extra' => [
        // Kept from the old page, not in the mockup (Pro): the tier upgrade banner (general.php sb-propro-box), shown while the
        // upgrader has flagged an upgraded license (ctf_islicence_upgraded). Update Plugin posts the old ctf_maybe_upgrade_redirect (the plugin
        // uses its stored key) and follows the URL it answers with.
        ['section' => 'license', 'tab' => 'general', 'after' => 'license', 'control' => ['type' => 'action', 'key' => 'propro_upgrade', 'kept' => \true, 'plan' => 'pro', 'label' => 'Congratulations! You have upgraded to a higher {name} plan', 'help' => 'Please update the plugin by clicking the button on the right for changes to take effect.', 'buttonLabel' => 'Update Plugin', 'variant' => 'primary', 'when_stored_only' => ['option' => 'ctf_islicence_upgraded'], 'bind' => ['ajax' => 'ctf_maybe_upgrade_redirect']]],
        ['section' => 'connections', 'tab' => 'general', 'after' => null, 'control' => ['type' => 'group', 'controls' => [
            [
                'type' => 'text',
                'key' => 'site_access_token',
                'ariaLabel' => 'Site key',
                'masked' => \true,
                'placeholder' => 'Paste a site key, or use Connect',
                // editable as on the old page, which saved a pasted key
                'bind' => ['option' => 'ctf_options', 'key' => 'site_access_token_free'],
            ],
            [
                'type' => 'action',
                'buttonLabel' => 'Connect',
                'variant' => 'primary',
                'key' => 'site_access_token_action',
                // The plugin's own OAuth round trip; its settings page load saves the returned ctf_site_token.
                'bind' => ['href_fn' => ['ctf_oauth_url', 'admin.php?page=ctf-settings']],
            ],
            // The mockup shows Connect and Refresh side by side; Refresh is the same round trip, offered once a key is stored.
            ['type' => 'action', 'buttonLabel' => 'Refresh', 'key' => 'site_access_token_refresh', 'when_stored_only' => ['option' => 'ctf_options', 'key' => 'site_access_token_free'], 'bind' => ['href_fn' => ['ctf_oauth_url', 'admin.php?page=ctf-settings']]],
        ], 'label' => 'Site Key', 'help' => 'Feeds fetch {items} through the shared Smash Balloon app using this key. Refresh it if feeds stop updating.', 'plan' => 'free', 'id' => 'site_access_token'], 'new_section' => ['id' => 'connections', 'label' => 'Connections', 'description' => 'How this plugin talks to {platform}.', 'after' => 'ai-agents']],
        [
            // The old Settings "Manage Account" box (general.php, Free and Pro). Pro: Connect/Change is the plugin's own OAuth relay
            // round trip; CTF_Global_Settings::connect_on_load saves the returned account into ctf_options as before. Free has no
            // relay save, so it shows a stored account with Disconnect only, as its old trash icon. Disconnect posts the old
            // ctf_feed_saver_manager_delete_account after a confirm (account keys emptied, own app kept).
            'section' => 'connections',
            'tab' => 'general',
            'after' => 'site_access_token',
            'control' => [
                'type' => 'custom',
                'component' => 'option_accounts',
                'key' => 'x_account',
                'label' => '{platform} account',
                'help' => 'Connected as {account}.',
                // D-01: feeds fetch through the shared app (site key) unless your own app is set, not this account
                'help_empty' => 'Optional. Your feeds are automatically updated several times per day without a connected account.',
                // D-01: released Pro "Twitter Integration" wording; never implies feeds are disconnected
                'buttonLabel' => 'Change',
                'removeLabel' => 'Disconnect account',
                'connectLabel' => 'Connect',
                'confirm' => 'Disconnect %s? New {items} can no longer be retrieved in your feeds.',
                'kept' => \true,
                // old page setting, not in the mockup
                'bind' => [
                    'single' => \true,
                    'connect_plan' => 'pro',
                    // Free: the row shows only while an account is stored, with Disconnect only
                    'option' => 'ctf_options',
                    'id' => 'access_token',
                    'name' => 'account_handle',
                    'remove' => 'ctf_feed_saver_manager_delete_account',
                    // As the released Disconnect posted it (settings.js deleteAccount(false)): the handler reads the string 'false' as
                    // true, so the released Disconnect also emptied the app keys. Kept so the same click stores the same data.
                    'args' => ['deleteApp' => 'false'],
                    'connect_base' => 'OAUTH_PROCESSOR_URL',
                    'connect_page' => 'admin.php?page=ctf-settings',
                ],
                'id' => 'x_account',
            ],
        ],
        [
            // The old "Connect your Own App (V2)" button (Pro), live here (the Deprecated card copy is read only): opens the
            // builder's app credentials popup, the released ctf_feed_saver_manager_connect_manual_account form.
            // Remove app (Free and Pro, while app keys are stored): the old Delete App trash icon, after its confirm, through the
            // same ctf_feed_saver_manager_delete_account with deleteApp, so feeds go back to the shared app (CTF_DOING_SMASH_TWITTER).
            'section' => 'connections',
            'tab' => 'general',
            'after' => 'x_account',
            'control' => [
                'type' => 'group',
                'id' => 'x_own_app',
                'label' => 'Own {platform} app',
                'help' => 'Fetch with your own {platform} developer app (V2) instead of the shared Smash Balloon app.',
                'kept' => \true,
                // old page setting, not in the mockup
                'controls' => [['type' => 'action', 'buttonLabel' => 'Connect your own app', 'key' => 'x_own_app_connect', 'plan' => 'pro', 'bind' => ['page' => 'ctf-feed-builder&connect_app=1']], ['type' => 'action', 'buttonLabel' => 'Remove app', 'key' => 'x_own_app_remove', 'variant' => 'quiet', 'reload' => \true, 'when_stored_only' => ['option' => 'ctf_options', 'key' => 'consumer_key'], 'confirm' => 'Delete app? Feeds stop using your own app and go back to the shared Smash Balloon app.', 'bind' => ['ajax' => 'ctf_feed_saver_manager_delete_account', 'args' => ['deleteApp' => 'true']]]],
            ],
        ],
        ['section' => 'stored-data', 'tab' => 'performance', 'after' => null, 'control' => ['type' => 'group', 'controls' => [['type' => 'action', 'buttonLabel' => 'Clear stored tweets', 'variant' => 'quiet', 'confirm' => 'Clear stored tweets?', 'key' => 'persistentcache_action', 'bind' => ['ajax' => 'ctf_clear_persistent_cache']], ['type' => 'toggle', 'key' => 'persistentcache', 'bind' => ['option' => 'ctf_options', 'key' => 'persistentcache', 'on' => \true, 'off' => \false, 'default' => \true]]], 'label' => 'Keep search & hashtag tweets past 7 days', 'help' => '{platform} only returns 7 days of search results. Keeps up to 150 tweets per feed so older ones stay visible. Repost and like counts stop updating.', 'id' => 'persistentcache'], 'new_section' => ['id' => 'stored-data', 'label' => 'Stored data', 'description' => 'What the plugin keeps in your database between checks.', 'after' => 'caching']],
        ['section' => 'stored-data', 'tab' => 'performance', 'after' => 'persistentcache', 'control' => ['type' => 'action', 'buttonLabel' => 'Refresh previews', 'key' => 'twitter_card_cache', 'label' => 'Link previews', 'help' => 'The rich preview shown under links in tweets. Refresh if they look stale or wrong.', 'plan' => 'pro', 'bind' => ['ajax' => 'ctf_clear_twittercard_cache']], 'new_section' => ['id' => 'stored-data', 'label' => 'Stored data', 'description' => 'What the plugin keeps in your database between checks.', 'after' => 'caching']],
        ['section' => 'media', 'tab' => 'performance', 'after' => 'image_optimization', 'control' => [
            'type' => 'toggle',
            'key' => 'autores',
            'label' => 'Auto-detect image resolution',
            'help' => 'Pick the image size that matches how large it renders on the page. When off, images load at full resolution.',
            // Both plans, as the design (x-settings.html:991-995). Only Pro reads it (CTF_Display_Elements_Pro); Free stores it as released (bool).
            'bind' => ['option' => 'ctf_options', 'key' => 'autores', 'on' => \true, 'off' => \false],
        ]],
        ['section' => 'media', 'tab' => 'performance', 'after' => 'autores', 'control' => ['type' => 'group', 'controls' => [['type' => 'action', 'buttonLabel' => 'Reset', 'variant' => 'quiet', 'confirm' => 'Reset cached videos?', 'key' => 'video_caching_action', 'bind' => ['ajax' => 'ctf_clear_video_cache']], ['type' => 'toggle', 'key' => 'video_caching', 'bind' => ['option' => 'ctf_options', 'key' => 'video_caching', 'on' => \true, 'off' => \false, 'default' => \true]]], 'label' => 'Cache videos locally', 'help' => 'Download videos and serve them from your server instead of streaming from {platform}.', 'plan' => 'pro', 'id' => 'video_caching']],
        ['section' => 'appearance', 'tab' => 'customization', 'after' => null, 'control' => [
            'type' => 'toggle',
            'key' => 'rebranding',
            'label' => 'Use X branding',
            // literal: {platform} reads Twitter while this is off
            'help' => 'Show the X logo and wording across the plugin and your feeds. Turn off to keep the legacy Twitter bird and names.',
            'bind' => ['option' => 'ctf_options', 'key' => 'rebranding', 'on' => \true, 'off' => \false, 'default' => \true],
        ]],
        ['section' => 'interactions', 'tab' => 'customization', 'after' => null, 'control' => ['type' => 'toggle', 'key' => 'disableintents', 'label' => 'Reply, repost and like buttons', 'help' => 'Uses {platform}\'s intent JavaScript so visitors can reply to, repost and like tweets without leaving your site.', 'bind' => ['option' => 'ctf_options', 'key' => 'disableintents', 'on' => \false, 'off' => \true]], 'new_section' => ['id' => 'interactions', 'label' => 'Interactions', 'description' => 'What visitors can do without leaving the page.', 'after' => 'appearance']],
        ['section' => 'translations', 'tab' => 'customization', 'after' => 'translations', 'control' => ['type' => 'group', 'controls' => [], 'id' => 'note']],
        [
            // Read only by the own app path (CtfOauthConnect::performRequest), whose keys sit in this card too; a stored value keeps working.
            'section' => 'deprecated',
            'tab' => 'advanced',
            'after' => null,
            'control' => ['type' => 'select', 'options' => [['value' => 'auto', 'label' => 'Auto'], ['value' => 'curl', 'label' => 'cURL'], ['value' => 'file_get_contents', 'label' => 'file_get_contents'], ['value' => 'wp_http', 'label' => 'WP_Http']], 'key' => 'request_method', 'label' => 'Request method', 'help' => 'How the plugin makes HTTP requests. Only change this if it can\'t connect to the {platform} API.', 'bind' => ['option' => 'ctf_options', 'key' => 'request_method', 'default' => 'auto']],
        ],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'request_method', 'control' => ['type' => 'toggle', 'key' => 'ctf_caching_type', 'reveals' => 'rev-pageload', 'label' => 'Check for new tweets on page load', 'help' => 'The old page-load caching mode. Background updates replaced it; kept for feeds that still depend on it.', 'bind' => ['option' => 'ctf_options', 'key' => 'ctf_caching_type', 'on' => 'page', 'off' => 'background', 'default' => 'background']]],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'ctf_caching_type', 'control' => ['type' => 'group', 'controls' => [['type' => 'group', 'prefix' => 'for', 'controls' => [[
            'type' => 'number',
            'key' => 'cache_time cache_time_unit',
            'ariaLabel' => 'Cache time',
            'readonly' => \true,
            // Nested two groups deep, below the reach of the Deprecated card's read-only pass.
            'bind' => ['option' => 'ctf_options', 'key' => 'cache_time', 'default' => '1'],
        ]]], ['type' => 'select', 'options' => [['value' => '60', 'label' => 'Minutes'], ['value' => '3600', 'label' => 'Hours'], ['value' => '86400', 'label' => 'Days']], 'key' => 'cache_time cache_time_unit_2', 'ariaLabel' => 'Cache time unit', 'bind' => ['option' => 'ctf_options', 'key' => 'cache_time_unit', 'default' => '3600']]], 'label' => 'Cache duration', 'help' => 'How long cached tweets are reused before the next page-load check.', 'condition' => ['ctf_caching_type' => [\true]], 'id' => 'cache_time cache_time_unit']],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'cache_time cache_time_unit', 'control' => ['type' => 'toggle', 'key' => 'sslonly', 'label' => 'HTTPS images only', 'help' => 'Fixes mixed-content warnings when link previews point at non-HTTPS images. Refresh link previews after enabling.', 'plan' => 'pro', 'bind' => ['option' => 'ctf_options', 'key' => 'sslonly', 'on' => \true, 'off' => \false]]],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'sslonly', 'control' => ['type' => 'toggle', 'key' => 'curlcards', 'label' => 'Use cURL for card retrieval', 'help' => 'Force cURL when fetching Twitter Card data if the default transport fails.', 'plan' => 'pro', 'bind' => ['option' => 'ctf_options', 'key' => 'curlcards', 'on' => \true, 'off' => \false, 'default' => \true]]],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'curlcards', 'control' => [
            'type' => 'toggle',
            'key' => 'cron_cache_clear',
            'label' => 'Force cache to clear on schedule',
            'help' => 'Clears feed caches on a recurring schedule if your server keeps serving stale data.',
            // Design x-settings.html:1148-1152 (both plans). Read nowhere at PR head, so the stored value changes nothing; read-only.
            // Default 'unset' (CTF_Global_Settings model), which the released checkbox showed as on.
            'bind' => ['option' => 'ctf_options', 'key' => 'cron_cache_clear', 'on' => '1', 'off' => '', 'default' => 'unset'],
        ]],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'cron_cache_clear', 'control' => [
            'type' => 'action',
            'buttonLabel' => 'Use your own app',
            'key' => 'x_app',
            'label' => '{platform} app',
            // Free has no Connect button in General > Connections (Pro only), so its line does not point there.
            'help' => ['pro' => 'Connect your own {platform} developer app (V2) to fetch directly from the {platform} API instead of the shared app. Manage your own app in General > Connections.', 'free' => 'Connect your own {platform} developer app (V2) to fetch directly from the {platform} API instead of the shared app.'],
            'bind' => ['page' => 'ctf-feed-builder&connect_app=1'],
        ]],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'x_app', 'control' => [
            'type' => 'text',
            'key' => 'consumer_key',
            'masked' => \true,
            // same field as the other three app keys, so the four line up
            'ariaLabel' => 'API Key',
            'placeholder' => 'API Key',
            'label' => 'API Key',
            'help' => 'From your app\'s Keys and tokens page in the {platform} developer portal.',
            'condition' => ['x_app' => [\true]],
            'bind' => ['option' => 'ctf_options', 'key' => 'consumer_key'],
        ]],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'consumer_key', 'control' => ['type' => 'text', 'key' => 'consumer_secret', 'masked' => \true, 'ariaLabel' => 'API Key Secret', 'placeholder' => 'API Key Secret', 'label' => 'API Key Secret', 'condition' => ['x_app' => [\true]], 'bind' => ['option' => 'ctf_options', 'key' => 'consumer_secret']]],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'consumer_secret', 'control' => ['type' => 'text', 'key' => 'access_token', 'masked' => \true, 'ariaLabel' => 'Access Token', 'placeholder' => 'Access Token', 'label' => 'Access Token', 'condition' => ['x_app' => [\true]], 'bind' => ['option' => 'ctf_options', 'key' => 'access_token']]],
        ['section' => 'deprecated', 'tab' => 'advanced', 'after' => 'access_token', 'control' => ['type' => 'text', 'key' => 'access_token_secret', 'masked' => \true, 'ariaLabel' => 'Access Token Secret', 'placeholder' => 'Access Token Secret', 'label' => 'Access Token Secret', 'condition' => ['x_app' => [\true]], 'bind' => ['option' => 'ctf_options', 'key' => 'access_token_secret']]],
    ],
    // Deprecated card Reset to defaults: an extra confirm line when the own app keys are part of it.
    'reset_note' => ['fields' => ['ctf_options[consumer_key]', 'ctf_options[consumer_secret]', 'ctf_options[access_token]', 'ctf_options[access_token_secret]'], 'text' => 'Feeds will use the shared Smash Balloon app. If this site is not connected to it, feeds stop updating until you restore.'],
    'rail' => ['logo' => $ctf_x ? 'x-logo.svg' : 'twitter-logo.svg', 'logo_size' => 28, 'kicker' => 'Turn tweets into social proof', 'product' => $ctf_x ? 'X Feed Pro' : 'Twitter Feed Pro', 'features' => ['Add social proof with hashtag and search feeds', 'Show photos, videos and GIFs in a popup lightbox', 'Style your feed with carousel and masonry layouts', 'Combine several accounts into a single feed', 'Filter out the tweets you don’t want shown', 'Show likes, retweets and replies', 'Priority support'], 'more' => 'Plus 20+ more Pro features'],
];
