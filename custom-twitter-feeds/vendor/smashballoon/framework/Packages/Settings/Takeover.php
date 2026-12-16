<?php

/**
 * Replaces each family plugin's Settings page body with the shared settings
 * page, without any plugin code. Booted from Utilities/functions.php.
 *
 * Same page slug and URL, so old links and bookmarks resolve. The plugin's
 * menu entry, AJAX actions, nonces and capabilities stay registered and are
 * reused. Nothing is stored by the shared page beyond the plugin's own options.
 *
 * A plugin build opts in with Takeover::claim( '<map id>' ) from its own
 * bundled copy. Builds that never claim (older releases, which still ship
 * their own settings UI) are never touched, whatever copy owns the takeover.
 *
 * @package Settings
 */
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings;

use Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\AboutUs\AjaxHandler;
use Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Navigation\NavManager;
if (!defined('ABSPATH')) {
    exit;
}
/**
 * Every plugin bundles its own php-scoped copy of sb-common, so shared state
 * lives in $GLOBALS and hook names. The highest VERSION owns the takeover.
 */
class Takeover
{
    /**
     * Bump when the shared page changes.
     */
    const VERSION = 79;
    /**
     * Map id => the capability WordPress registered for that plugin's Settings menu entry, read on
     * admin_menu. Page load and save both use it, so neither can disagree with the menu.
     *
     * @var array
     */
    private static $caps = [];
    /**
     * Plugins the shared page knows. Only claimed ones are taken over.
     *
     * page:    settings page slug. domain: the plugin's text domain (I18n::fallback).
     * version: constant holding the plugin version. pro: constant or function only the Pro build has.
     * dequeue: the plugin's own settings app assets, not needed under the shared page.
     * route:   [ hash route, app element ] when the settings page is a hash route of an app that owns the
     *          whole page (Social Wall's sbsw#/settings). The app keeps rendering and is hidden while that
     *          route is open; the shared page shows instead.
     */
    const PLUGINS = ['instagram' => [
        'page' => 'sbi-settings',
        'domain' => 'instagram-feed',
        'cap' => ['manage_instagram_feed_options', 'sbi_settings_pages_capability'],
        // the old page's capability and its filter, used when the menu entry is not found
        'version' => 'SBIVER',
        'pro' => 'SBI_TAGGED_PREFIX',
        'dequeue' => ['settings-app', 'settings-style', 'sbi-popup-focus-trap'],
    ], 'facebook' => [
        'page' => 'cff-settings',
        'domain' => 'custom-facebook-feed',
        'cap' => ['manage_custom_facebook_feed_options', 'cff_settings_pages_capability'],
        // the old page's capability and its filter, used when the menu entry is not found
        'version' => 'CFFVER',
        'pro' => 'cff_main_pro()',
        'dequeue' => ['settings-app', 'settings-style'],
    ], 'x' => [
        'page' => 'ctf-settings',
        'domain' => 'custom-twitter-feeds',
        'cap' => [['manage_twitter_feed_options', 'manage_custom_twitter_feeds_options'], 'ctf_settings_pages_capability'],
        // the old page's capability and its filter, used when the menu entry is not found
        'version' => 'CTF_VERSION',
        'pro' => 'CTF_PRODUCT_ID',
        'dequeue' => ['settings-app', 'settings-style'],
    ], 'youtube' => [
        'page' => 'youtube-feed-settings',
        'domain' => 'feeds-for-youtube',
        'cap' => ['manage_options', ''],
        // the old page's capability and its filter, used when the menu entry is not found
        'version' => 'SBYVER',
        'pro' => 'SBY_PRO',
        'dequeue' => ['sby-global-style', 'sby-settings-style', 'sby-settings'],
    ], 'tiktok' => [
        'page' => 'sbtt-settings',
        'domain' => 'feeds-for-tiktok',
        'cap' => ['manage_tiktok_feed_options', 'sbtt_settings_pages_capability'],
        // the old page's capability and its filter, used when the menu entry is not found
        'version' => 'SBTTVER',
        'pro' => 'SBTT_PRO',
        // The Pro AI Agents card script depends on sb-customizer-app and would pull the app back in (React #299).
        'dequeue' => ['sb-customizer-style', 'sb-customizer-app', 'sbtt-ai-agents-card'],
    ], 'reviews' => [
        'page' => 'sbr-settings',
        'domain' => 'reviews-feed',
        'cap' => ['manage_reviews_feed_options', 'sbr_settings_pages_capability'],
        // the old page's capability and its filter, used when the menu entry is not found
        'version' => 'SBRVER',
        'pro' => 'SBR_PRO',
        'dequeue' => ['sb-customizer-style', 'sb-customizer-app'],
    ], 'social-wall' => [
        'page' => 'sbsw',
        'domain' => 'social-wall',
        'cap' => ['manage_social_wall_options', ''],
        // the old page's capability and its filter, used when the menu entry is not found
        'version' => 'SWVER',
        'pro' => 'SWVER',
        // Social Wall has no Lite build
        'dequeue' => [],
        'route' => ['/settings', '#sbsw-app'],
    ], 'feed-analytics' => [
        'page' => 'sb-analytics-menu-settings',
        'domain' => 'sb-analytics',
        'cap' => ['manage_options', ''],
        // the old page's capability and its filter, used when the menu entry is not found
        'version' => 'SB_ANALYTICS_VERSION',
        'pro' => 'SB_ANALYTICS_EDD_ITEM_ID',
        // only the Pro build defines it
        'dequeue' => ['sb-analytics-admin-reporting', 'sb-analytics-admin'],
    ]];
    /**
     * Join. Cheap: three hooks, no queries.
     *
     * @return void
     */
    public static function boot()
    {
        if (isset($GLOBALS['sb_settings_copies'][__CLASS__])) {
            return;
        }
        $GLOBALS['sb_settings_copies'][__CLASS__] = self::VERSION;
        add_action('admin_menu', [__CLASS__, 'take_over'], \PHP_INT_MAX);
        add_action('admin_init', [__CLASS__, 'register_ajax']);
        add_action('sb_settings_saved', [__CLASS__, 'side_effects'], 10, 3);
        // The AI Agents card installs and activates WPVibe through the About Us installer (register_ajax).
        add_filter('sbc_about_us_allowed_targets', [__CLASS__, 'allow_wpvibe']);
        add_action('activated_plugin', [__CLASS__, 'quiet_onboarding']);
    }
    /**
     * The settings page installs WPConsent and WPVibe in place: skip their onboarding redirects, like
     * the released YouTube handlers. WPConsent redirects on its first admin load when wpconsent_activated
     * has no install time, so seed that too. WPVibe sets a 30 s transient on activation. WPCode has no
     * activation redirect.
     *
     * @param string $plugin Activated plugin basename.
     */
    public static function quiet_onboarding($plugin)
    {
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification -- the AJAX handler checked it
        if (!wp_doing_ajax() || !in_array($action, ['sb_settings_install_plugin', 'sb_settings_activate_plugin', 'sb_about_install_plugin', 'sb_about_activate_plugin', 'sby_install_wpconsent', 'sby_activate_wpconsent', 'sbtt_install_plugin', 'sbtt_activate_plugin', 'threads_feed_cross_sell_install', 'threads_feed_cross_sell_activate'], \true)) {
            return;
        }
        $file = basename($plugin);
        if ('vibe-ai.php' === $file) {
            delete_transient('wpvibe_activation_redirect');
        }
        if ('wpconsent.php' !== $file) {
            return;
        }
        delete_transient('wpconsent_onboarding_redirect');
        $activated = (array) get_option('wpconsent_activated', []);
        if (empty($activated['wpconsent'])) {
            update_option('wpconsent_activated', ['wpconsent' => time(), 'version' => '0'] + $activated);
        }
    }
    /**
     * Let the installer offer WPVibe (download URL and, once installed, its basename).
     *
     * @param array $targets Allowed targets.
     * @return array
     */
    public static function allow_wpvibe($targets)
    {
        if (!self::is_owner()) {
            return $targets;
            // one copy adds the targets, so mixed builds never list them twice or from an older list
        }
        $targets = (array) $targets;
        $targets[] = 'https://downloads.wordpress.org/plugin/vibe-ai.zip';
        $basename = Schema::wpvibe_basename();
        if ($basename) {
            $targets[] = $basename;
        }
        // WPCode and WPConsent cards install in place too.
        foreach (Schema::XSELL as $xsell => $plugin) {
            $targets[] = $plugin[1];
            $installed = Schema::xsell_basename($xsell);
            if ($installed) {
                $targets[] = $installed;
            }
        }
        return $targets;
    }
    /**
     * What each plugin's own save handler does beyond writing options, run after
     * the shared page writes a change. The old handlers did these on every
     * save; here they run when something was written (an untouched save writes
     * nothing, so it stays a no-op).
     *
     * tracking: option, key, scheduler class (schedule / unschedule on change), and the
     *           plugin's opt-out purge if its own handler has one (Reviews deletes collected data).
     * cron:     updater::start_cron_job candidates (Pro first, then Lite) and the option + keys it takes.
     * clear:    cache-clearing callables, called with no arguments.
     * unhook:   cron hooks cleared so the plugin reschedules them on next load.
     * calls:    other things the old handler did, as [ callable spec, args, only-when-option-written ].
     * No weekly report reschedule: the released IG and FB saves never moved the feed issue email cron, which keeps the day it was scheduled on.
     */
    const EFFECTS = [
        'instagram' => ['tracking' => ['sbi_usage_tracking', 'enabled', 'Smashballoon\TwitterFeed\Vendor\InstagramFeed\UsageTracking\Core\Scheduler'], 'cron' => [['SB_Instagram_Cron_Updater::start_cron_job'], 'sb_instagram_settings', ['sbi_cache_cron_interval', 'sbi_cache_cron_time', 'sbi_cache_cron_am_pm']], 'clear' => ['sbi_clear_all_feed_caches'], 'delete' => ['sbi_cron_report'], 'calls' => [['$sb_instagram_posts_manager->add_action_log', ['Saved settings on the configure tab.']], ['$sb_instagram_posts_manager->clear_api_request_delays', []]]],
        'facebook' => ['tracking' => ['cff_usage_tracking', 'enabled', 'Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\UsageTracking\Core\Scheduler']],
        'x' => ['tracking' => ['ctf_usage_tracking', 'enabled', 'TwitterFeed\UsageTracking\Core\Scheduler'], 'cron' => [['TwitterFeed\SB_Twitter_Cron_Updater_Pro::start_cron_job', 'TwitterFeed\SB_Twitter_Cron_Updater::start_cron_job'], 'ctf_options', ['ctf_cache_cron_interval', 'ctf_cache_cron_time', 'ctf_cache_cron_am_pm']], 'clear' => ['TwitterFeed\Admin\CTF_Cache_Handler->clear_persistent_cache']],
        'youtube' => ['tracking' => ['sby_settings', 'usagetracking', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\YouTubeFeed\UsageTracking\Core\Scheduler'], 'unhook' => ['sby_feed_update'], 'calls' => [['Smashballoon\TwitterFeed\Vendor\SmashBalloon\YouTubeFeed\UsageTracking\EventRecorder::record', ['settings_saved']]]],
        'tiktok' => ['tracking' => ['sbtt_global_settings', 'usagetracking', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\TikTokFeeds\Common\UsageTracking\Core\Scheduler'], 'calls' => [['Smashballoon\TwitterFeed\Vendor\SmashBalloon\TikTokFeeds\Common\UsageTracking\EventRecorder::record', ['settings_saved']]]],
        'reviews' => ['tracking' => ['sbr_settings', 'usagetracking', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\UsageTracking\Core\Scheduler', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\UsageTracking\SmashUsageTracking::purge_stored_data']],
        // Settings::handle_cron_update: sbsw_reset_cron only when the interval changed.
        'social-wall' => ['cron' => [['SW_Cron_Updater::start_cron_job'], 'sbsw_settings', ['cache_cron_interval', 'cache_cron_time', 'cache_cron_am_pm'], 'cache_cron_interval'], 'delete' => ['sbsw_cron_report']],
    ];
    /**
     * Whether the page showed an absent switch key as on: its map default, as SettingsPage::save() fills it.
     *
     * @param string $plugin Map id.
     * @param string $option Option name.
     * @param string $key    Key in the option.
     * @return bool
     */
    private static function shown($plugin, $option, $key)
    {
        $field = self::field($plugin, $option, $key);
        return $field ? SettingsPage::is_on(null, $field) : \true;
        // not in the map: the plugin's Pro default, as before
    }
    /**
     * The map field bound to an option key, or null.
     *
     * @param string $plugin Map id.
     * @param string $option Option name.
     * @param string $key    Key in the option.
     * @return array|null
     */
    private static function field($plugin, $option, $key)
    {
        $map = require __DIR__ . '/maps/' . basename($plugin) . '.php';
        foreach (isset($map['bind']) ? $map['bind'] : [] as $field) {
            if (is_array($field) && isset($field['option'], $field['key']) && $option === $field['option'] && $key === $field['key']) {
                return $field;
            }
        }
        return null;
    }
    /**
     * The released cff_save_settings merged every advanced model key into cff_style_settings as posted, so the AJAX theme fix
     * and usage tracking switches (and on Pro swipe view) also landed there as booleans (CFF_Global_Settings v4.16.0 Free
     * :228-236 with the model at :1881-1882, Pro :192-200 with the model at :1958-1964). Nothing reads these copies; they are kept so the stored data matches the released save.
     *
     * @param array $after Option => new value, as the shared save wrote them.
     * @return void
     */
    private static function facebook_style_copies(array $after)
    {
        $copies = ['cff_ajax' => 'cff_ajax', 'cff_usage_tracking' => 'usage_tracking'];
        $pro = 'cff_main_pro';
        // through a variable, see facebook_clear_cache()
        if (function_exists($pro)) {
            // Pro only: its model posted swipeview_enabled as (bool) (Pro v4.16.0 :1958) and its loop copied it (:192-200).
            // Free 4.16.0 has no swipe view key at all.
            $copies['cff_swipeview_enabled'] = 'swipeview_enabled';
        }
        $style = get_option('cff_style_settings', []);
        if (!is_array($style) || !array_intersect_key($copies, $after)) {
            return;
            // only when one of them was written, as the old model posted them
        }
        $was = $style;
        foreach (array_intersect_key($copies, $after) as $option => $copy) {
            $value = 'cff_usage_tracking' === $option ? isset($after[$option]['enabled']) ? $after[$option]['enabled'] : \false : $after[$option];
            $style[$copy] = filter_var($value, \FILTER_VALIDATE_BOOLEAN);
        }
        if ($style !== $was) {
            update_option('cff_style_settings', $style);
        }
    }
    /**
     * Run a plugin's save side effects.
     *
     * @param string $key    Map id.
     * @param array  $before Option => old value.
     * @param array  $after  Option => new value.
     * @return void
     */
    public static function side_effects($key, array $before, array $after)
    {
        if (!self::is_owner()) {
            return;
        }
        $consent = \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Consent\ConsentManager::class;
        if (class_exists($consent) && (isset($after[$consent::OPT_DSC]) || isset($after[$consent::OPT_NOTIF]))) {
            // Same write path the old Debug tab used: coupling, cron reconcile and the consent action.
            $consent::update('1' === (string) get_option($consent::OPT_DSC), '1' === (string) get_option($consent::OPT_NOTIF));
        }
        if (!isset(self::EFFECTS[$key])) {
            return;
        }
        $e = self::EFFECTS[$key];
        if (isset($e['tracking']) && isset($after[$e['tracking'][0]]) && array_key_exists($e['tracking'][1], (array) $after[$e['tracking'][0]])) {
            list($option, $sub, $class) = $e['tracking'];
            $class = Schema::real($class);
            $stored = isset($before[$option][$sub]) ? $before[$option][$sub] : null;
            $new = isset($after[$option][$sub]) ? $after[$option][$sub] : null;
            // A key never saved reads as what the page showed for it (the map default, the value the first-save
            // fill writes): on for Pro, off for Free, so a first unrelated save on Free never unschedules or purges.
            $old = null === $stored ? self::shown($key, $option, $sub) : $stored;
            // A stored off always clears the weekly report again, as every released save did.
            if (((bool) $old !== (bool) $new || !$new && null !== $stored) && class_exists($class)) {
                $scheduler = new $class();
                $new ? $scheduler->schedule() : $scheduler->unschedule();
                if (!$new && (bool) $old && isset($e['tracking'][3]) && is_callable(Schema::real($e['tracking'][3]))) {
                    call_user_func(Schema::real($e['tracking'][3]));
                    // opting out purges collected data, as the plugin's own handler does
                }
            }
        } elseif ($after && in_array($key, ['instagram', 'facebook', 'x'], \true)) {
            // Their released forms posted the separate tracking option on every save.
            list($option, $sub, $class) = $e['tracking'];
            $tracking = get_option($option, []);
            $class = Schema::real($class);
            if (isset($tracking[$sub]) && !$tracking[$sub] && class_exists($class)) {
                (new $class())->unschedule();
            }
        }
        if (isset($e['cron'][3])) {
            // Gated on one key: cron and its report reset run only when that key changed.
            $option = $e['cron'][1];
            $gate = $e['cron'][3];
            $old = isset($before[$option][$gate]) ? $before[$option][$gate] : null;
            $new = isset($after[$option][$gate]) ? $after[$option][$gate] : null;
            if (null === $old) {
                // Never saved: the released save compared with the stored-or-default value (Settings::get), so a first
                // unrelated save that only fills the default interval does not reset the cron.
                $field = self::field($key, $option, $gate);
                $old = isset($field['default']) ? $field['default'] : null;
            }
            if (!isset($after[$option]) || $old === $new) {
                unset($e['cron'], $e['delete']);
            }
        }
        if (isset($e['cron'])) {
            list($callables, $option, $keys) = $e['cron'];
            $settings = (array) get_option($option, []);
            $gated = isset($e['cron'][3]) ? $e['cron'][3] : null;
            $args = array_map(function ($k) use ($settings, $key, $option, $gated) {
                if (null !== $gated && $k !== $gated) {
                    return '';
                    // Social Wall: sbsw_reset_cron got the posted settings, which never carried the time or AM/PM
                }
                if (isset($settings[$k])) {
                    return $settings[$k];
                }
                // Never saved: the schedule the page showed (map default), as the released save wrote it. '' made X restart hourly.
                $field = self::field($key, $option, $k);
                return isset($field['default']) ? $field['default'] : '';
            }, $keys);
            foreach ((array) $callables as $callable) {
                list($class, $method) = explode('::', Schema::real($callable));
                if (is_callable([$class, $method])) {
                    call_user_func_array([$class, $method], $args);
                    break;
                }
            }
        }
        foreach (isset($e['clear']) ? $e['clear'] : [] as $callable) {
            if (\false !== strpos($callable, '->')) {
                list($class, $method) = explode('->', Schema::real($callable));
                if (class_exists($class)) {
                    (new $class())->{$method}();
                }
            } elseif (function_exists($callable)) {
                $callable();
            }
        }
        foreach (isset($e['calls']) ? $e['calls'] : [] as $call) {
            if (isset($call[2]) && !isset($after[$call[2]])) {
                continue;
                // only when that option was written
            }
            Schema::call($call[0], $call[1]);
            // what the old handler also did: action log, API back-off reset, telemetry event
        }
        foreach (isset($e['delete']) ? $e['delete'] : [] as $option) {
            delete_option($option);
        }
        foreach (isset($e['unhook']) ? $e['unhook'] : [] as $hook) {
            wp_clear_scheduled_hook($hook);
        }
        if ('youtube' === $key) {
            self::youtube_released_save($before, $after);
        }
        // Not on the Deprecated card's Reset/Restore: Restore must put back the stored value exactly (Reset writes 'background').
        if ('x' === $key && isset($after['ctf_options']) && !doing_action('wp_ajax_sb_settings_deprecated_x')) {
            // ctf_save_settings wrote ctf_caching_type from its model: Free always 'background' (get_settings_data), Pro the
            // stored value or its 'background' default. Without it the feed reads page caching (CtfFeed.php, 1 hour cache).
            $ctf = (array) get_option('ctf_options', []);
            if ((!defined('CTF_PRODUCT_ID') || !isset($ctf['ctf_caching_type'])) && (isset($ctf['ctf_caching_type']) ? $ctf['ctf_caching_type'] : null) !== 'background') {
                $ctf['ctf_caching_type'] = 'background';
                update_option('ctf_options', $ctf);
            }
        }
        if ('facebook' === $key && !doing_action('wp_ajax_sb_settings_deprecated_facebook') && !doing_action('wp_ajax_cff_save_settings')) {
            self::facebook_style_copies($after);
            // the old cff_save_settings alias copies them as posted (map legacy `after`)
        }
        if ('facebook' === $key && isset($after['cff_events_sync_settings'])) {
            self::facebook_events_sync((array) $after['cff_events_sync_settings']);
        }
        $pro = 'cff_main_pro';
        // through a variable, see facebook_clear_cache()
        // The Events sync card saved through its own handler (EventsSyncSettings::ajax_save), which cleared no cache and recorded no event.
        $events_only = ['cff_events_sync_settings'] === array_keys($after);
        if ('facebook' === $key && !$events_only) {
            self::facebook_clear_cache();
        }
        if ('facebook' === $key && !$events_only && function_exists($pro) && !doing_action('wp_ajax_sb_settings_deprecated_facebook')) {
            // Pro's cff_save_settings recorded setting_changed, then default_settings_kept when the five style keys it checks hold their defaults.
            Schema::call('Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\UsageTracking\EventRecorder::record', ['setting_changed']);
            $defaults = (array) Schema::call('cff_main_pro()->cff_global_settings->default_settings_options');
            $style = (array) get_option('cff_style_settings', []);
            $kept = \true;
            foreach (['cff_show_credit', 'cff_format_issue', 'enable_js_image_loading', 'cff_disable_resize', 'disable_admin_notice'] as $k) {
                // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- loose, as the released check ('1' vs 1).
                $kept = $kept && (isset($style[$k]) ? $style[$k] : null) == (isset($defaults[$k]) ? $defaults[$k] : null);
            }
            if ($kept) {
                Schema::call('Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\UsageTracking\EventRecorder::record', ['default_settings_kept']);
            }
        }
        if ('facebook' === $key && !function_exists($pro)) {
            update_option('cff_caching_type', 'page');
            // the Free save always wrote 'page', whatever it was sent
        }
        // Facebook Pro's own save keeps image resizing on unless GDPR is off (Free stores what it is sent).
        if ('facebook' === $key && function_exists($pro) && isset($after['cff_style_settings'])) {
            $style = (array) get_option('cff_style_settings', []);
            // as stored: keeps the copies facebook_style_copies() just wrote
            if (isset($style['gdpr']) && 'no' !== $style['gdpr'] && !empty($style['cff_disable_resize'])) {
                $style['cff_disable_resize'] = \false;
                update_option('cff_style_settings', $style);
            }
        }
    }
    /**
     * What every released YouTube save also stored (SettingsPage::handle_settings_update): caching_type
     * 'background' from its full settings model, and the video post details rebuilt from the six toggles it
     * posted, so 'description' dropped out and Store videos off reset them to none, as a draft.
     *
     * @param array $before Options before the changed fields were saved.
     * @param array $after  Options written by those fields.
     * @return void
     */
    private static function youtube_released_save(array $before, array $after)
    {
        $stored = (array) get_option('sby_settings', []);
        $settings = $stored;
        $settings['caching_type'] = 'background';
        $videos = (array) get_option('sby_videos_settings', []);
        $next = ['include' => [], 'post_status' => 'draft'];
        // Free, and a Pro tier without convert_videos_to_cpt, had no Single Videos tab: the released save posted no
        // toggles and always stored none, as a draft.
        $tier = ['call' => 'new ' . implode('\\', ['Smashballoon', 'Customizer', 'YouTube_License_Tier']) . '->tier_features', 'has' => 'convert_videos_to_cpt'];
        if (empty($settings['disable_wp_posts']) && defined('SBY_PRO') && Schema::requires_met($tier)) {
            $details = ['title', 'user', 'views', 'date', 'countdown', 'stats'];
            $shown = isset($videos['include']) ? (array) $videos['include'] : ['description', 'stats'];
            // the map's default
            $next = ['include' => array_values(array_intersect($shown, $details)), 'post_status' => isset($videos['post_status']) ? $videos['post_status'] : 'draft'];
            // The released Single Videos form also kept a flat copy of each edited field in sby_settings.
            if (isset($after['sby_videos_settings'])) {
                $old = (array) ($before['sby_videos_settings'] ?? []);
                $new = $after['sby_videos_settings'];
                $old_include = (array) ($old['include'] ?? ['description', 'stats']);
                $new_include = (array) ($new['include'] ?? ['description', 'stats']);
                foreach ($details as $detail) {
                    $was_on = in_array($detail, $old_include, \true);
                    $is_on = in_array($detail, $new_include, \true);
                    if ($was_on !== $is_on) {
                        $settings['single_video_info_' . $detail] = $is_on;
                    }
                }
                if (isset($new['post_status']) && ($old['post_status'] ?? 'draft') !== $new['post_status']) {
                    $settings['single_video_info_post_status'] = $new['post_status'];
                }
                $settings['action'] = 'sby_update_settings';
            }
        }
        if ($stored !== $settings) {
            update_option('sby_settings', $settings);
        }
        if ($next !== $videos) {
            update_option('sby_videos_settings', $next);
        }
    }
    /**
     * Whether this copy owns the takeover.
     *
     * @return bool
     */
    private static function is_owner()
    {
        // Same tie-break as the nav, so equal versions never leave two owners or none.
        return NavManager::owner($GLOBALS['sb_settings_copies']) === __CLASS__;
    }
    /**
     * Opt in: the plugin build calling this has dropped its own settings UI.
     * Call it on every admin load, AJAX included (admin_menu does not run there).
     *
     * @param string $key Map id.
     * @return void
     */
    public static function claim($key)
    {
        $GLOBALS['sb_settings_claims'][$key] = \true;
    }
    /**
     * Plugins that are active and claimed by their build.
     *
     * @return array Map id => config.
     */
    public static function active()
    {
        $claims = isset($GLOBALS['sb_settings_claims']) ? $GLOBALS['sb_settings_claims'] : [];
        return array_filter(array_intersect_key(self::PLUGINS, $claims), function ($plugin) {
            return defined($plugin['version']);
        });
    }
    /**
     * The shared page for one plugin.
     *
     * @param string $key Map id.
     * @return SettingsPage
     */
    public static function page($key)
    {
        $plugin = self::PLUGINS[$key];
        $pro = '()' === substr($plugin['pro'], -2) ? function_exists(substr($plugin['pro'], 0, -2)) : defined($plugin['pro']);
        return new SettingsPage(['plugin' => $key, 'pro' => $pro, 'capability' => self::capability($key), 'version' => constant($plugin['version']), 'domain' => $plugin['domain']]);
    }
    /**
     * The menu's capability on page loads. On AJAX (no menu there) the one the page attested in its
     * nonce, which SettingsPage verifies against that same capability, so it cannot be swapped.
     *
     * @param string $key Map id.
     * @return string
     */
    private static function capability($key)
    {
        if (isset(self::$caps[$key])) {
            return self::$caps[$key];
        }
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification -- verified in SettingsPage.
        if (\false !== strpos($nonce, ':')) {
            return sanitize_key(strstr($nonce, ':', \true));
        }
        // A plain plugin nonce (old save actions, third-party callers): the plugin's own capability, as its old handlers checked.
        return self::plugin_cap(self::PLUGINS[$key]['cap']);
    }
    /**
     * The old page's capability: the first of its capabilities the user has (else manage_options),
     * through its filter, as ctf_get_manage_options_cap() and the other plugins' helpers.
     *
     * @param array $spec [ capability or capabilities, filter or null ].
     * @return string
     */
    private static function plugin_cap(array $spec)
    {
        list($caps, $filter) = $spec;
        $cap = 'manage_options';
        foreach ((array) $caps as $one) {
            if (current_user_can($one)) {
                $cap = $one;
                break;
            }
        }
        $cap = $filter ? apply_filters($filter, $cap) : $cap;
        return current_user_can($cap) ? $cap : 'manage_options';
    }
    /**
     * The capability WordPress registered for a page slug, from its submenu entry, else its top-level one.
     *
     * @param string $slug Page slug.
     * @return string
     */
    private static function menu_cap($slug)
    {
        global $menu, $submenu;
        foreach (array_merge(array_merge([], ...array_values((array) $submenu)), (array) $menu) as $item) {
            if (isset($item[2], $item[1]) && $slug === $item[2]) {
                return $item[1];
            }
        }
        // No menu entry (hidden or removed): the capability the old page checked, through its filter.
        foreach (self::PLUGINS as $plugin) {
            if ($slug === $plugin['page']) {
                return self::plugin_cap($plugin['cap']);
            }
        }
        return 'manage_options';
    }
    /**
     * Swap the render callback on every registered hook of each plugin's
     * settings page. Nothing else of the plugin is unhooked.
     *
     * @return void
     */
    public static function take_over()
    {
        global $_registered_pages;
        if (!self::is_owner() || empty($_registered_pages)) {
            return;
        }
        foreach (self::active() as $key => $plugin) {
            self::$caps[$key] = self::menu_cap($plugin['page']);
            foreach (array_keys($_registered_pages) as $hook) {
                if (substr($hook, -strlen('_page_' . $plugin['page'])) !== '_page_' . $plugin['page']) {
                    continue;
                }
                // Only the render callback is replaced. The plugin's load- hooks stay: they save OAuth
                // returns (X site token), show notices and redirect; their app assets are dequeued below.
                // A hash-route page keeps the plugin's app and adds the shared page next to it.
                if (empty($plugin['route'])) {
                    remove_all_actions($hook);
                }
                add_action($hook, function () use ($key, $plugin) {
                    if (empty($plugin['route'])) {
                        self::page($key)->render();
                        return;
                    }
                    echo '<div data-sb-route="' . esc_attr($plugin['route'][0]) . '" data-sb-app="' . esc_attr($plugin['route'][1]) . '" hidden>';
                    self::page($key)->render();
                    echo '</div>';
                }, 20);
                add_action('load-' . $hook, function () use ($key, $plugin) {
                    add_action('admin_enqueue_scripts', function () use ($key, $plugin) {
                        foreach ($plugin['dequeue'] as $handle) {
                            wp_dequeue_script($handle);
                            wp_dequeue_style($handle);
                        }
                        self::page($key)->enqueue();
                    }, \PHP_INT_MAX);
                });
            }
        }
    }
    /**
     * What EventsSyncSettings::ajax_save does after the shared page wrote cff_events_sync_settings:
     * the same whitelist and defaults, saved through Config::update_settings() so its static cache
     * is reset, then Scheduler->reschedule() so a new interval or on/off takes effect now.
     *
     * @param array $settings Stored events sync settings.
     * @return void
     */
    private static function facebook_events_sync(array $settings)
    {
        $config = Schema::real('Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\Events_Integration\Config');
        $adapters = Schema::real('Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\Events_Integration\EventsIntegration::adapters');
        $targets = isset($settings['targets']) ? (array) $settings['targets'] : [];
        $ids = is_callable($adapters) ? array_keys((array) call_user_func($adapters)) : ['sugar_calendar', 'tec'];
        $clean = [];
        foreach ($ids as $id) {
            $clean[$id] = !empty($targets[$id]);
        }
        $interval = isset($settings['cron_interval']) ? $settings['cron_interval'] : 'twicedaily';
        $settings = ['enabled' => !empty($settings['enabled']), 'targets' => $clean, 'sources' => isset($settings['sources']) ? array_map('sanitize_text_field', (array) $settings['sources']) : [], 'cron_interval' => in_array($interval, ['hourly', 'twicedaily', 'daily'], \true) ? $interval : 'twicedaily', 'sideload_images' => array_key_exists('sideload_images', $settings) ? !empty($settings['sideload_images']) : \true, 'sc_calendar_term' => isset($settings['sc_calendar_term']) ? (int) $settings['sc_calendar_term'] : 0, 'tec_default_status' => isset($settings['tec_default_status']) && 'draft' === $settings['tec_default_status'] ? 'draft' : 'publish'];
        if (class_exists($config) && method_exists($config, 'update_settings')) {
            call_user_func([$config, 'update_settings'], $settings);
        } else {
            update_option('cff_events_sync_settings', $settings, \false);
        }
        Schema::call('new CustomFacebookFeed\Events_Integration\Sync\Scheduler->reschedule');
    }
    /**
     * What Facebook's own save ends with (CFF_Global_Settings::cff_clear_cache()): clear the stored
     * caches and reschedule the update cron (cff_cache_cron on Pro, cff_cron_job on Lite), using the
     * plugin's own clear_stored_caches() and the same schedule rules.
     *
     * @return void
     */
    private static function facebook_clear_cache()
    {
        // Names go through variables: php-scoper prefixes a function_exists() literal and aliases it globally in every scoped vendor, which fatals the real plugin on activation.
        $pro = 'cff_main_pro';
        $lite = 'cff_main';
        $main = function_exists($pro) ? cff_main_pro() : (function_exists($lite) ? cff_main() : null);
        $gs = $main && isset($main->cff_global_settings) ? $main->cff_global_settings : null;
        if ($gs && method_exists($gs, 'clear_stored_caches')) {
            // It checks its own nonce; the shared save already verified ours and the capability.
            $nonce = isset($_REQUEST['nonce']) ? $_REQUEST['nonce'] : null;
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- restored untouched below.
            $_REQUEST['nonce'] = wp_create_nonce(function_exists($pro) ? 'cff-admin' : 'cff_admin_nonce');
            $gs->clear_stored_caches();
            if (null === $nonce) {
                unset($_REQUEST['nonce']);
            } else {
                $_REQUEST['nonce'] = $nonce;
            }
        }
        if (function_exists($pro) ? 'background' !== get_option('cff_caching_type') && !doing_action('wp_ajax_sb_settings_deprecated_facebook') : \false === get_option('cff_caching_type')) {
            // The old save always wrote it, Pro from a model that always said 'background' (CFF_Global_Settings :1897); Pro feeds read it.
            update_option('cff_caching_type', function_exists($pro) ? 'background' : 'page');
        }
        $style = (array) get_option('cff_style_settings', []);
        if (function_exists($pro)) {
            $interval = get_option('cff_cache_cron_interval', '12hours');
            $schedule = ['30mins' => '30mins', '1hour' => 'hourly', '12hours' => 'twicedaily'];
            $schedule = isset($schedule[$interval]) ? $schedule[$interval] : 'daily';
            $timezone = !empty($style['cff_timezone']) ? $style['cff_timezone'] : 'America/Chicago';
            $when = in_array($interval, ['30mins', '1hour'], \true) ? time() : strtotime(get_option('cff_cache_cron_time', '1') . get_option('cff_cache_cron_am_pm', 'am') . ' ' . $timezone);
            wp_clear_scheduled_hook('cff_cache_cron');
            $groups = Schema::real('Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\CFF_Group_Posts');
            if (class_exists($groups)) {
                call_user_func([$groups, 'group_reschedule_event'], $when, $schedule);
                // by name: a class reference here would be scoped too
            }
            wp_schedule_event($when, $schedule, 'cff_cache_cron');
            return;
        }
        $time = (int) get_option('cff_cache_time', 1);
        $unit = get_option('cff_cache_time_unit', 'hours');
        $schedule = 'days' === $unit ? 'daily' : ('hours' === $unit && $time > 5 ? 'twicedaily' : 'hourly');
        wp_clear_scheduled_hook('cff_cron_job');
        wp_schedule_event(time(), $schedule, 'cff_cron_job');
    }
    /**
     * Save endpoints, one per active plugin.
     *
     * @return void
     */
    public static function register_ajax()
    {
        if (!wp_doing_ajax() || !self::is_owner()) {
            return;
        }
        // The AI Agents, WPCode and WPConsent buttons install through the owner copy's About Us handlers
        // under actions of their own: a released plugin's older copy may own sb_about_install_plugin, and its
        // allow-list predates these targets. Same nonce, capabilities and wordpress.org-only rule.
        if (class_exists(AjaxHandler::class)) {
            // a build without the About Us package
            add_action('wp_ajax_sb_settings_install_plugin', [AjaxHandler::class, 'install_plugin']);
            add_action('wp_ajax_sb_settings_activate_plugin', [AjaxHandler::class, 'activate_plugin']);
        }
        foreach (array_keys(self::active()) as $key) {
            self::page($key)->register();
        }
    }
}
