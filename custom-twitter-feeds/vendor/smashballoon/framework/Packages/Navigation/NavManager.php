<?php

/**
 * Navigation Manager - one "Social Feeds" admin menu, a per-plugin tab bar,
 * the "Add a platform" modal and the Unified Support page, shared by every
 * Smash Balloon plugin.
 *
 * @package Navigation
 */
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Navigation;

use Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\AboutUs\AjaxHandler;
if (!defined('ABSPATH')) {
    exit;
}
/**
 * Every plugin bundles its own php-scoped copy of this class, so a static
 * property is not shared between plugins. Shared state lives in $GLOBALS
 * (registry + copy list) and hook names, which scoping does not touch.
 * Exactly one copy, the owner, builds the menu and prints the markup.
 */
class NavManager
{
    /**
     * Bump when the nav changes. The highest copy on the site owns the nav;
     * on a tie see owner(), the same whatever order the plugins load in.
     */
    const VERSION = 67;
    /**
     * Slug of the shared parent menu and of the Unified Support page.
     */
    const PARENT = 'sb-social-feeds';
    const SUPPORT = 'sb-support';
    /**
     * User meta flag: the one-time "your menus moved" pointer was shown.
     */
    const POINTER_META = 'sb_nav_pointer_shown';
    /**
     * Option: 'yes' when the site had feeds before the nav first ran, so its menus really moved. Set once.
     */
    const POINTER_SITE = 'sb_nav_pointer_site';
    /**
     * User meta: key of the last family plugin the user opened.
     */
    const LAST_META = 'sb_nav_last_plugin';
    /**
     * Plugins in the nav for this request. Only filled on the owner copy.
     *
     * @var array
     */
    private static $plugins = [];
    /**
     * Key of the plugin whose page is being viewed, or '' on any other screen.
     *
     * @var string|null
     */
    private static $current = null;
    /**
     * The family plugins, in the design's order. Lives here, not in each
     * plugin, so every family plugin folds in without any code of its own.
     *
     * files:  pro basename(s), then free. slugs: old top-level menu slugs.
     * tabs:   label => page query, the design's tab row. Other pages keep
     *         their URLs. support: the plugin's own Support page slug, which
     *         redirects to the Unified Support page. flush: zero #wpcontent
     *         padding (Social Wall's app does it after load).
     * header: the plugin's own header and Lite bar, hidden on nav screens.
     * bar:    brand row and Support only, no tab row.
     * temp:   prefix of the plugin's Temporary Login AJAX, if it has one.
     * info:   class whose get_system_info() builds the System Info report, or
     *         the list of callables whose output joined is the report (a
     *         callable array is this copy's own, so it is not unprefixed).
     *
     * @return array
     */
    public static function data()
    {
        static $data = null;
        if (null !== $data) {
            return $data;
        }
        $feeds = __('All Feeds', 'sb-common');
        $settings = __('Settings', 'sb-common');
        $doc = 'https://smashballoon.com/doc/';
        $data = ['instagram' => [
            'short' => __('Instagram', 'sb-common'),
            'name' => __('Instagram Feed', 'sb-common'),
            'icon' => 'insta-icon.svg',
            'files' => ['instagram-feed-pro/instagram-feed.php', 'instagram-feed/instagram-feed.php'],
            'zip' => 'https://downloads.wordpress.org/plugin/instagram-feed.zip',
            'slugs' => ['sb-instagram-feed'],
            'tabs' => [$feeds => 'sbi-feed-builder', __('oEmbeds', 'sb-common') => 'sbi-oembeds-manager', $settings => 'sbi-settings'],
            'support' => 'sbi-support',
            'about' => 'sbi-about-us',
            // retired About Us page: opens the shared Support page
            'header' => '#sbi-notice-bar, .sbi-fb-header',
            'offset' => '.sbi-fb-full-wrapper',
            'temp' => 'sbi',
            'info' => 'Smashballoon\TwitterFeed\Vendor\InstagramFeed\Admin\SBI_Support',
        ], 'facebook' => ['short' => __('Facebook', 'sb-common'), 'name' => __('Facebook Feed', 'sb-common'), 'icon' => 'fb-icon.svg', 'files' => ['custom-facebook-feed-pro/custom-facebook-feed.php', 'custom-facebook-feed/custom-facebook-feed.php'], 'zip' => 'https://downloads.wordpress.org/plugin/custom-facebook-feed.zip', 'slugs' => ['cff-top'], 'tabs' => [$feeds => 'cff-feed-builder', __('oEmbeds', 'sb-common') => 'cff-oembeds-manager', __('Extensions', 'sb-common') => 'cff-extensions-manager', $settings => 'cff-settings'], 'support' => 'cff-support', 'about' => 'cff-about-us', 'header' => '#cff-header-upgrade-notice, .cff-fb-header', 'offset' => '.cff-fb-full-wrapper', 'temp' => 'cff', 'info' => 'Smashballoon\TwitterFeed\Vendor\CustomFacebookFeed\Admin\CFF_Support'], 'twitter' => [
            'short' => __('X', 'sb-common'),
            'name' => __('X Feed', 'sb-common'),
            'long' => __('X Feed (Twitter)', 'sb-common'),
            // brand title, Our plugins and More Platforms rows, as the mockups
            'icon' => 'x-icon.svg',
            'files' => ['custom-twitter-feeds-pro/custom-twitter-feed.php', 'custom-twitter-feeds/custom-twitter-feed.php'],
            'zip' => 'https://downloads.wordpress.org/plugin/custom-twitter-feeds.zip',
            'slugs' => ['custom-twitter-feeds'],
            'tabs' => [$feeds => 'ctf-feed-builder', $settings => 'ctf-settings'],
            'support' => 'ctf-support',
            'about' => 'ctf-about-us',
            'header' => '.ctf-header-notice, .ctf-fb-header',
            'offset' => '.ctf-fb-full-wrapper',
            'temp' => '',
            'info' => 'TwitterFeed\Admin\CTF_Support',
        ], 'youtube' => ['short' => __('YouTube', 'sb-common'), 'name' => __('YouTube Feed', 'sb-common'), 'icon' => 'youtube-icon.svg', 'files' => ['youtube-feed-pro/youtube-feed-pro.php', 'youtube-feed-pro/youtube-feed.php', 'feeds-for-youtube/youtube-feed.php'], 'zip' => 'https://downloads.wordpress.org/plugin/feeds-for-youtube.zip', 'slugs' => ['sby-feed-builder', 'youtube-feed'], 'tabs' => [$feeds => 'sby-feed-builder', __('Single Videos', 'sb-common') => 'youtube-feed-single-videos', $settings => 'youtube-feed-settings'], 'support' => 'youtube-feed-support', 'about' => 'youtube-feed-about', 'header' => '#sbc-notice-bar, .sbc-yt-header, .sby-fb-header', 'offset' => '.sbc-yt-full-wrapper, .sby-fb-full-wrapper', 'temp' => '', 'info' => 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\YouTubeFeed\Services\Admin\Settings\HelpPage'], 'tiktok' => ['short' => __('TikTok', 'sb-common'), 'name' => __('TikTok Feeds', 'sb-common'), 'icon' => 'tiktok-icon.svg', 'files' => ['tiktok-feeds-pro/tiktok-feeds-pro.php', 'feeds-for-tiktok/feeds-for-tiktok.php'], 'zip' => 'https://downloads.wordpress.org/plugin/feeds-for-tiktok.zip', 'slugs' => ['sbtt'], 'tabs' => [$feeds => 'sbtt', $settings => 'sbtt-settings'], 'support' => 'sbtt-support', 'about' => 'sbtt-about', 'header' => '.sb-dashboard-header', 'temp' => '', 'info' => ['sbtt_get_site_n_server_info', 'sbtt_get_active_plugins_info', 'sbtt_get_global_settings_info', 'sbtt_get_sources_settings_info']], 'reviews' => [
            'short' => __('Reviews', 'sb-common'),
            'name' => __('Reviews Feed', 'sb-common'),
            'icon' => 'reviews-icon.svg',
            'files' => ['reviews-feed-pro/sb-reviews-pro.php', 'reviews-feed/sb-reviews.php'],
            'zip' => 'https://downloads.wordpress.org/plugin/reviews-feed.zip',
            'slugs' => ['sbr'],
            'tabs' => [$feeds => 'sbr', __('Collections', 'sb-common') => 'sbr-collections', __('Review Alerts', 'sb-common') => 'sbr-review-alerts', __('Trust Badges', 'sb-common') => 'sbr-trust-badges', __('Review Invitations', 'sb-common') => 'sbr-review-invitations', $settings => 'sbr-settings'],
            'support' => 'sbr-support',
            'about' => 'sbr-about',
            'header' => '.sb-dashboard-header',
            // Its own backend, as released (smash_sbr_support_role): only that user opens its Support API tool.
            'temp' => 'sbr',
            'info' => ['Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Util::get_site_n_server_info', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Util::get_active_plugins_info', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Util::get_global_settings_info', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Util::get_sources_settings_info', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Util::get_api_settings_info', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Util::get_feeds_settings_info', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Util::get_posts_table_info', 'Smashballoon\TwitterFeed\Vendor\SmashBalloon\Reviews\Common\Util::get_settings_page_errors'],
        ], 'threads' => [
            'short' => __('Threads', 'sb-common'),
            'name' => __('Threads Feed', 'sb-common'),
            'icon' => 'threads-icon.svg',
            'files' => ['threads-feed-pro/threads-feed-pro.php', 'threads-feed/threads-feed.php'],
            'zip' => '',
            'slugs' => ['threads-feed'],
            // An sb-framework React app that routes by hash, like Social Wall.
            'tabs' => [$feeds => 'threads-feed#/feeds', $settings => 'threads-feed#/settings'],
            'about' => 'threads-feed-about',
            'header' => '.sbf-shell-header, .sbf-shell-upgrade',
            // Temporary Login: sb-framework Threads TemporaryLoginService (sbtf_*_temp_user).
            'temp' => 'sbtf',
            // Built by sb-framework's SystemInfoReport via the sb_nav_system_info_threads filter.
            'info' => [],
        ], 'store' => [
            'short' => __('Store Feed', 'sb-common'),
            'name' => __('Store Feed', 'sb-common'),
            'icon' => 'store-icon.svg',
            'files' => ['store-feed-pro/store-feed-pro.php', 'store-feed/store-feed.php'],
            'zip' => '',
            'slugs' => ['store-feed'],
            // An sb-framework React app that routes by hash, like Threads Feed.
            'tabs' => [$feeds => 'store-feed#/feeds', $settings => 'store-feed#/settings'],
            'about' => 'store-feed-about',
            'header' => '.sbf-shell-header, .sbf-shell-upgrade',
            'temp' => \false,
            // false: no Temporary Login (SupportPage, TempLogin::create)
            // Built by sb-framework's SystemInfoReport via the sb_nav_system_info_store filter.
            'info' => [],
        ], 'social_wall' => [
            'short' => __('Social Wall', 'sb-common'),
            'name' => __('Social Wall', 'sb-common'),
            'icon' => 'social-wall-icon.svg',
            'files' => ['social-wall/social-wall.php'],
            'zip' => '',
            'slugs' => ['sbsw'],
            'support' => 'sbsw-support',
            // old Support page slug: opens the shared Support page
            'about' => 'sbsw-about-us',
            // Its app routes by hash. Customize opens the wall customizer, like the
            // other plugins' feed customizer (the app's #/customize picks the wall).
            'tabs' => [__('Configure Wall', 'sb-common') => 'sbsw#/', __('Customize', 'sb-common') => 'sbsw#/customize', $settings => 'sbsw#/settings/general'],
            // Tab => the Settings claim (Takeover::claim()) a build must have made to have that route. Released
            // Social Wall 2.5.0 has no #/customize route and no catch-all, so the tab would open a blank page.
            'needs' => ['sbsw#/customize' => 'social-wall'],
            'header' => '#sbsw-app main .sw-bg-white.sw-hidden:first-child, #sbsw-app .sw-mobile-header',
            'flush' => \true,
            'temp' => '',
            'info' => 'Smashballoon\TwitterFeed\Vendor\SB\SocialWall\Utility\Support_Info',
        ], 'feed_analytics' => [
            'short' => __('Analytics', 'sb-common'),
            'name' => __('Feed Analytics', 'sb-common'),
            'icon' => 'analytics-icon.svg',
            'files' => ['sb-analytics/sb-analytics-pro.php', 'sb-analytics/sb-analytics.php'],
            'zip' => '',
            'slugs' => ['sb-analytics-menu'],
            'tabs' => [__('All Platforms', 'sb-common') => 'sb-analytics-menu', $settings => 'sb-analytics-menu-settings'],
            // As designed: a brand row, no tab row competing with the page's own Platforms sidebar. That sidebar has no
            // Settings entry, so Settings is a header button beside Support (the other tabs after the first).
            'bar' => \true,
            'header' => '.sb-analytics-container > header',
            'temp' => '',
            'info' => [[SupportPage::class, 'feed_analytics_info']],
        ]];
        // Use X branding off (released menu kept the Twitter bird): Twitter name and bird, as AboutUs ContentProvider::x_brand.
        // Read from the stored option as ctf_should_rebrand_to_x() does (default on), not by calling it: data() runs before init,
        // and that function builds X's translated defaults, which loads the textdomain too early (WordPress 6.7 notice).
        if (!self::x_brand()) {
            $data['twitter'] = array_merge($data['twitter'], ['short' => __('Twitter', 'sb-common'), 'name' => __('Twitter Feed', 'sb-common'), 'long' => __('Twitter Feed', 'sb-common'), 'icon' => 'twitter-icon.svg']);
        }
        return $data;
    }
    /**
     * Copy for the modal and the Support page only, so other screens skip it.
     *
     * desc: modal line. fam: Support "Our plugins" line, desc when unset.
     * docs: Support doc index (title => URL). all: the plugin's docs hub.
     *
     * @return array
     */
    public static function details()
    {
        static $details = null;
        if (null !== $details) {
            return $details;
        }
        $doc = 'https://smashballoon.com/doc/';
        $details = ['instagram' => [
            'desc' => __('Display Instagram photos, reels and hashtag feeds.', 'sb-common'),
            'idle' => __('Installed, activate to start showing Instagram photos and reels.', 'sb-common'),
            // Our plugins card, as the mockup
            'fam' => __('Photos, reels, stories and hashtag feeds.', 'sb-common'),
            'docs' => [__('Creating your first Instagram feed', 'sb-common') => $doc . 'setting-up-the-instagram-feed-pro-wordpress-plugin/', __('Displaying hashtag feeds', 'sb-common') => $doc . 'displaying-an-instagram-hashtag-feed-on-your-website/', __('My feed stopped working or is empty', 'sb-common') => $doc . 'my-photos-wont-load/'],
            'all' => 'https://smashballoon.com/docs/instagram/',
        ], 'facebook' => [
            'desc' => __('Show Facebook posts, photos, albums and events.', 'sb-common'),
            'idle' => __('Installed, activate to start showing Facebook posts.', 'sb-common'),
            // Our plugins card, as the mockup
            'fam' => __('Posts, albums, events and videos from any page.', 'sb-common'),
            'docs' => [
                __('Creating your first Facebook feed', 'sb-common') => $doc . 'installing-and-configuring-the-custom-facebook-feed-wordpress-plugin/',
                __('Using feed templates and themes', 'sb-common') => $doc . 'using-facebook-feed-templates-and-themes/',
                // group feeds are gone from the Facebook API
                __('My feed stopped updating', 'sb-common') => $doc . 'facebook-feed-appears-stopped-updating-working/',
            ],
            'all' => 'https://smashballoon.com/docs/facebook/',
        ], 'twitter' => [
            'desc' => __('Display tweets, mentions and hashtag timelines.', 'sb-common'),
            'idle' => __('Installed, activate to start showing posts and timelines.', 'sb-common'),
            // Our plugins card, as the mockup
            'fam' => __('Timelines, hashtags and mentions from any account.', 'sb-common'),
            'docs' => [
                // Free: the released Free Support page's setup doc. The released theme template doc redirects to the setup doc, so it is not listed.
                self::x_brand() ? __('Getting started with X Feed', 'sb-common') : __('Getting started with Twitter Feed', 'sb-common') => $doc . (self::is_pro(self::data()['twitter']['files']) ? 'setting-up-the-custom-twitter-feeds-pro-wordpress-plugin/' : 'setting-up-the-free-custom-twitter-feeds-wordpress-plugin/'),
                self::x_brand() ? __('Using X feed templates', 'sb-common') : __('Using Twitter feed templates', 'sb-common') => $doc . 'custom-twitter-feeds-feed-templates/',
                // own X app is deprecated (Deprecated card), so it is not a starter doc
                __('My feed stopped working or shows an error', 'sb-common') => $doc . 'twitter-api-error-message-reference/',
            ],
            'all' => 'https://smashballoon.com/docs/twitter/',
        ], 'youtube' => [
            'desc' => __('Embed YouTube videos, playlists and live streams.', 'sb-common'),
            'idle' => __('Installed, activate to start showing YouTube videos.', 'sb-common'),
            // Our plugins card, as the mockup
            'fam' => __('Channel, playlist and live stream feeds.', 'sb-common'),
            'docs' => [__('Getting started with YouTube Feed', 'sb-common') => $doc . 'setting-up-the-feeds-for-youtube-pro-wordpress-plugin/', __('How to create a YouTube API key', 'sb-common') => $doc . 'youtube-api-key/', __('My feed stopped working or shows an error', 'sb-common') => $doc . 'youtube-feed-errors/'],
            'all' => 'https://smashballoon.com/docs/youtube/',
        ], 'tiktok' => [
            'desc' => __('Showcase TikTok videos from any account or hashtag.', 'sb-common'),
            'idle' => __('Installed, activate to start showing TikTok videos.', 'sb-common'),
            // Our plugins card, as the mockup
            'docs' => [
                // The released Support page's Getting started and Not updating docs, so the Setup and Feed not working chips find one.
                __('Getting started with TikTok Feeds', 'sb-common') => $doc . 'installing-the-tiktok-feeds-pro-wordpress-plugin/',
                __('Keeping my TikTok account connected', 'sb-common') => $doc . 'how-to-keep-my-account-connected/',
                __('My TikTok feed stopped updating', 'sb-common') => $doc . 'my-feed-is-not-updating/',
            ],
            'all' => 'https://smashballoon.com/docs/tiktok/',
        ], 'reviews' => [
            'desc' => __('Display reviews from Google, Yelp, Trustpilot and more.', 'sb-common'),
            'idle' => __('Installed, activate to start showing reviews.', 'sb-common'),
            // Our plugins card, as the mockup
            'fam' => __('Google, Yelp, Facebook and Trustpilot reviews.', 'sb-common'),
            'docs' => [
                // Free: the released Free Support page's Getting Started link.
                __('Getting started with Reviews Feed', 'sb-common') => self::is_pro(self::data()['reviews']['files']) ? $doc . 'installing-the-reviews-feed-pro-wordpress-plugin/' : 'https://smashballoon.com/docs/getting-started/?reviews',
                __('How to create a Google API key', 'sb-common') => $doc . 'creating-a-google-api-key/',
                __('Why do I only see a few reviews?', 'sb-common') => $doc . 'why-do-i-only-see-a-few-reviews/',
            ],
            'all' => 'https://smashballoon.com/docs/reviews/',
        ], 'threads' => [
            'desc' => __('Show Threads posts, replies and media.', 'sb-common'),
            'idle' => __('Installed, activate to start showing Threads posts.', 'sb-common'),
            // Our plugins card, as the mockup
            // The plugin's own Support page links every topic to its docs hub too.
            'docs' => [__('Connecting a Threads account', 'sb-common') => 'https://smashballoon.com/docs/', __("Why some posts don't appear", 'sb-common') => 'https://smashballoon.com/docs/', __('Threads and Instagram together', 'sb-common') => 'https://smashballoon.com/docs/'],
            'all' => 'https://smashballoon.com/docs/',
        ], 'store' => [
            'desc' => __('Show listings from Shopify, Etsy, eBay and more.', 'sb-common'),
            'idle' => __('Installed, activate to start showing store listings.', 'sb-common'),
            // No Store Feed docs exist yet, so these are the plugin-agnostic ones that apply.
            'docs' => [__('Getting your System Info for support', 'sb-common') => $doc . 'how-to-get-system-info/', __('Fixing a blank plugin screen', 'sb-common') => $doc . 'how-to-fix-a-blank-or-empty-plugin-interface/'],
            'all' => 'https://smashballoon.com/docs/',
        ], 'social_wall' => [
            'desc' => __('Combine all your social feeds into one wall.', 'sb-common'),
            'idle' => __('Installed, activate to start showing your social wall.', 'sb-common'),
            // Our plugins card, as the mockup
            'docs' => [
                __('Getting started with Social Wall', 'sb-common') => $doc . 'social-wall-setup/',
                // the old setting-up URL redirects here
                __('Creating a Social Wall feed', 'sb-common') => $doc . 'how-to-create-a-feed-using-the-social-wall-wordpress-plugin/',
                __('Filtering posts in a Social Wall', 'sb-common') => $doc . 'filtering-posts-in-your-social-wall-feed/',
            ],
            'all' => 'https://smashballoon.com/docs/social-wall/',
        ], 'feed_analytics' => ['desc' => __('In-depth analytics for all your social feeds.', 'sb-common'), 'idle' => __('Installed, activate to start tracking which feeds get clicked.', 'sb-common'), 'docs' => [__('Setting up Feed Analytics Pro', 'sb-common') => $doc . 'setting-up-the-feed-analytics-pro-plugin/'], 'all' => 'https://smashballoon.com/docs/feed-analytics/']];
        foreach ($details as $key => $row) {
            $details[$key] += ['fam' => $row['desc']];
        }
        return $details;
    }
    /**
     * A family plugin is being uninstalled and deletes its data (Preserve off): remove its Deprecated
     * backup. When it is the last family plugin, also remove what the nav and Temporary Login keep for
     * the whole family. Called from Navigation/uninstall.php. The family state stays while another
     * family plugin folder is still on disk.
     *
     * @param string $self Folder of the plugin being uninstalled.
     *
     * @return void
     */
    public static function uninstall($self)
    {
        foreach (self::data() as $k => $p) {
            // This plugin's own data, always: the shared Settings page's Deprecated reset backup
            // (Settings\SettingsPage::BACKUP . map id; the class may not load without the autoloader).
            if (in_array($self, array_map('dirname', $p['files']), \true)) {
                delete_option('sbc_deprecated_backup_' . ('twitter' === $k ? 'x' : str_replace('_', '-', $k)));
            }
        }
        foreach (self::data() as $p) {
            foreach ($p['files'] as $f) {
                // ponytail: known folder names only; a renamed copy of another family plugin is not seen.
                if (dirname($f) !== $self && file_exists(\WP_PLUGIN_DIR . '/' . $f)) {
                    return;
                }
            }
        }
        delete_metadata('user', 0, self::LAST_META, '', \true);
        delete_metadata('user', 0, self::POINTER_META, '', \true);
        delete_option(self::POINTER_SITE);
        TempLogin::purge();
    }
    /**
     * Join the nav without any plugin code. Called from Utilities/functions.php.
     *
     * @return void
     */
    public static function boot()
    {
        if (isset($GLOBALS['sb_nav_copies'][__CLASS__])) {
            return;
        }
        $GLOBALS['sb_nav_copies'][__CLASS__] = self::VERSION;
        // Late, so plugins that add their menu at 40 or 91 are already in.
        add_action('admin_menu', [__CLASS__, 'build_menu'], 9999);
        add_action('admin_menu', [__CLASS__, 'undo_social_wall_merge'], 11);
        // After build_menu, before WordPress denies a page no plugin registered.
        add_action('admin_menu', [__CLASS__, 'redirect_old_support'], \PHP_INT_MAX);
        add_filter('parent_file', [__CLASS__, 'parent_file']);
        add_filter('submenu_file', [__CLASS__, 'submenu_file']);
        add_filter('admin_body_class', [__CLASS__, 'body_class']);
        add_filter('sbc_consent_reprompt_allowed', [__CLASS__, 'consent_reprompt']);
        add_action('admin_head', [__CLASS__, 'sidebar_css']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_action('in_admin_header', [__CLASS__, 'render_header']);
        add_action('admin_footer', [__CLASS__, 'render_modal']);
        // Every nav copy (sb-common and sb-framework) hooks this action, and
        // system_info() exits with an error for a report this copy cannot build.
        // Answer only for reports this copy knows, so the copy that does (the
        // owner, or sb-framework's for Threads Feed) still gets to answer.
        // Priority 0: ahead of sb-framework's nav copy (priority 1), so every report
        // (Threads through its sb_nav_system_info_threads filter too) gets this
        // copy's secret masking and environment block.
        add_action('wp_ajax_sb_nav_system_info', function () {
            $key = isset($_POST['plugin']) ? sanitize_key(wp_unslash($_POST['plugin'])) : '';
            // phpcs:ignore WordPress.Security.NonceVerification -- checked in system_info().
            if (self::is_owner() && null !== self::info($key)) {
                SupportPage::system_info();
            }
        }, 0);
        // The modal installs and activates through the About Us handlers of the
        // owner copy. Their own actions may belong to an older bundled copy whose
        // allow-list predates the nav, hence actions of its own.
        add_action('wp_ajax_sb_nav_install_plugin', function () {
            self::is_owner() && AjaxHandler::install_plugin();
        });
        add_action('wp_ajax_sb_nav_activate_plugin', function () {
            self::is_owner() && AjaxHandler::activate_plugin();
        });
        TempLogin::boot();
    }
    /**
     * Whether a Pro edition is active. Free is the last basename. A Pro main
     * file with its own name (youtube-feed-pro.php, tiktok-feeds-pro.php,
     * sb-reviews-pro.php) also counts in any folder, so dev clones such as
     * tiktok-feeds/ or sb-reviews/ read as Pro. Instagram, Facebook and X Pro
     * share Free's file name, so they need their shipped folder.
     *
     * @param array $files Pro basename(s), then Free.
     *
     * @return bool
     */
    private static function is_pro(array $files)
    {
        static $active = null;
        if (null === $active) {
            $active = array_map('basename', array_merge((array) get_option('active_plugins', []), is_multisite() ? array_keys((array) get_site_option('active_sitewide_plugins', [])) : []));
        }
        $free = basename(end($files));
        foreach (array_slice($files, 0, -1) as $file) {
            if (is_plugin_active($file) || basename($file) !== $free && in_array(basename($file), $active, \true)) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * Whether this copy builds the nav.
     *
     * @return bool
     */
    private static function is_owner()
    {
        static $on = null;
        // One switch turns the nav off and leaves every plugin's own menus untouched.
        // Read once, at admin_menu: add_filter( 'sb_nav_enabled', '__return_false' )
        // must run before that, e.g. on plugins_loaded or init.
        if (null === $on) {
            $on = (bool) apply_filters('sb_nav_enabled', \true);
        }
        return $on && self::owner($GLOBALS['sb_nav_copies']) === __CLASS__;
    }
    /**
     * The copy that owns the nav: the highest VERSION. On a tie an sb-common
     * copy beats an sb-feed-framework one, then the lowest class name wins, so
     * plugin load order never decides. Framework copies use the same rule.
     *
     * @param array $copies Class name => VERSION.
     *
     * @return string
     */
    public static function owner(array $copies)
    {
        $top = array_keys($copies, max($copies), \true);
        usort($top, function ($a, $b) {
            $fa = \false !== strpos($a, 'FeedFramework\\');
            $fb = \false !== strpos($b, 'FeedFramework\\');
            return $fa === $fb ? strcmp($a, $b) : ($fa ? 1 : -1);
        });
        return $top[0];
    }
    /**
     * Social Wall 2.4.4 and older merge the family under its own menu at
     * admin_menu 10. The nav replaces that, so drop what it added: its links to
     * the other plugins (with their missing and inactive markers), its YouTube
     * CSS hide and its menu script. The menus it removed need no restore, the
     * nav folds them from $admin_page_hooks. With the nav off this never runs.
     *
     * @return void
     */
    public static function undo_social_wall_merge()
    {
        global $submenu, $wp_filter;
        if (!isset($submenu['sbsw'], $wp_filter['admin_menu']) || !self::is_owner()) {
            return;
        }
        $submenu['sbsw'] = array_values(array_filter($submenu['sbsw'], function ($item) {
            return 'sbsw' === $item[2];
        }));
        foreach ($wp_filter['admin_menu']->callbacks as $callbacks) {
            foreach ($callbacks as $cb) {
                // By the short class name: php-scoper prefixes an \SW_Admin literal, which then never matches Social Wall's class.
                if (is_array($cb['function']) && is_object($cb['function'][0]) && 'SW_Admin' === substr(strrchr('\\' . get_class($cb['function'][0]), '\\'), 1)) {
                    remove_action('admin_head', [$cb['function'][0], 'sbsw_hide_yt_menu']);
                    remove_action('admin_footer', [$cb['function'][0], 'sbsw_add_admin_js']);
                }
            }
        }
    }
    /**
     * Send each plugin's own Support page to the Unified Support page, and the
     * bare "Social Feeds" slug to its first item, before WordPress checks
     * access (a plugin may gate its page behind a licence, or not register it
     * at all).
     *
     * @return void
     */
    public static function redirect_old_support()
    {
        global $submenu;
        $page = self::page();
        // With the nav off there is no Unified Support page: a bookmark to it
        // opens the first family plugin's own Support page instead.
        if (self::SUPPORT === $page && !apply_filters('sb_nav_enabled', \true)) {
            foreach (array_column(self::data(), 'support') as $slug) {
                foreach ((array) $submenu as $items) {
                    if (in_array($slug, array_column($items, 2), \true)) {
                        wp_safe_redirect(self::url($slug));
                        exit;
                    }
                }
            }
        }
        if (!self::is_owner() || !self::$plugins) {
            return;
        }
        // "Social Feeds" itself has no page: WordPress dies on its bare slug, so
        // send it where the menu item points, the current plugin.
        if (self::PARENT === $page && !empty($submenu[self::PARENT][0][2])) {
            wp_safe_redirect($submenu[self::PARENT][0][2]);
            exit;
        }
        // An old top-level slug (cff-top, sb-instagram-feed, ...) lost its menu entry when the plugin
        // folded into Social Feeds, so WordPress would say "Cannot load". Open that plugin's first tab.
        foreach (array_keys(self::$plugins) as $key) {
            $data = self::data()[$key];
            if ($page && in_array($page, $data['slugs'], \true) && !empty($data['tabs']) && !in_array($page, array_map(function ($t) {
                return strtok($t, '#&');
            }, $data['tabs']), \true)) {
                wp_safe_redirect(self::url(reset($data['tabs'])));
                exit;
            }
        }
        // Every plugin's slug, not only the ones with a menu here: an unlicensed
        // plugin may register no menu at all, and its old link would 403.
        // The per-plugin About Us pages are retired in the shared nav: their old links (notices, builder
        // footers, bookmarks, the shared sb-about-us slug) open Support, whose "About Smash Balloon" card took their place.
        if ($page && in_array($page, array_merge(array_column(self::data(), 'support'), array_column(self::data(), 'about'), ['sb-about-us']), \true)) {
            wp_safe_redirect(self::url(self::SUPPORT));
            exit;
        }
    }
    /**
     * Build "Social Feeds" and fold every family plugin's top-level menu in.
     *
     * @return void
     */
    public static function build_menu()
    {
        global $admin_page_hooks, $submenu;
        if (!self::is_owner()) {
            return;
        }
        $plugins = [];
        foreach (self::data() as $key => $platform) {
            $slugs = array_values(array_filter($platform['slugs'], function ($slug) use ($admin_page_hooks) {
                return isset($admin_page_hooks[$slug]);
            }));
            if (!$slugs) {
                continue;
            }
            $tab_pro = [];
            $tab_hook = [];
            // Its own pages: everything under its old menu, and the menu itself.
            $items = isset($submenu[$slugs[0]]) ? $submenu[$slugs[0]] : [];
            $pages = array_merge($slugs, array_column($items, 2));
            // A page the licence tier gates is registered as an upsell link: keep its
            // tab, with a Pro badge, pointing at that link. Other missing pages
            // (e.g. Extensions on Free) drop out.
            $upsell = [];
            $pro = [];
            foreach ($items as $item) {
                if (preg_match('/sb-men-pro|-upsell/', $item[0])) {
                    $upsell[trim(wp_strip_all_tags($item[0]))] = $item[2];
                    // The plugin's own badge text (Reviews: PRO+ on Plus features, ELITE), PRO when it has none.
                    $badge = preg_match('/class="sb-men-pro[^"]*">([^<]+)</', $item[0], $b) ? trim($b[1]) : '';
                    // A Pro build (licence inactive) never badges its own Pro pages, as its released header; higher tiers (PRO+, ELITE) keep theirs.
                    if (!(self::is_pro($platform['files']) && in_array(strtoupper($badge), ['', 'PRO'], \true))) {
                        $pro[$item[2]] = '' !== $badge ? $badge : __('PRO', 'sb-common');
                    }
                    if (preg_match('/class="([\w-]*-upsell)"/', $item[0], $m)) {
                        $tab_hook[trim(wp_strip_all_tags($item[0]))] = $m[1];
                        // the plugin's upsell popup script binds to this class
                    }
                }
            }
            $tabs = [];
            foreach ($platform['tabs'] as $label => $query) {
                $page = strtok($query, '&#');
                // A hash route only the new build has: an older build gets no tab for it.
                if (isset($platform['needs'][$query]) && empty($GLOBALS['sb_settings_claims'][$platform['needs'][$query]])) {
                    continue;
                }
                if (in_array($page, $pages, \true)) {
                    $tabs[$label] = $query;
                    if (isset($pro[$page])) {
                        $tab_pro[$label] = $pro[$page];
                    }
                } elseif (isset($upsell[$label])) {
                    $tabs[$label] = $upsell[$label];
                    if (isset($pro[$upsell[$label]])) {
                        $tab_pro[$label] = $pro[$upsell[$label]];
                    }
                }
            }
            // A temporary support login opens only TempLogin::pages() (shared Settings, Support, the tools): no tab to a refused page.
            if (TempLogin::is_temp(wp_get_current_user())) {
                $tabs = array_filter($tabs, function ($query) {
                    return in_array($query, TempLogin::pages(), \true);
                });
            }
            $upgrade = '';
            foreach ($items as $item) {
                if (\false !== strpos($item[2], 'smashballoon.com') && \false !== stripos($item[2], 'upgrade')) {
                    $upgrade = $item[2];
                }
            }
            $plugins[$key] = [
                'menu_slug' => $slugs[0],
                'pages' => $pages,
                'tabs' => $tabs || TempLogin::is_temp(wp_get_current_user()) ? $tabs : [$platform['short'] => $slugs[0]],
                'tab_pro' => $tab_pro,
                'tab_hook' => $tab_hook,
                'capability' => $items ? $items[0][1] : 'manage_options',
                'upgrade_url' => $upgrade,
                // One file and no WordPress.org zip: Pro only (Social Wall).
                'pro' => self::is_pro($platform['files']) || 1 === count($platform['files']) && !$platform['zip'],
            ];
        }
        if (!$plugins) {
            return;
        }
        self::$plugins = $plugins;
        $current = self::current_key();
        // The sidebar only lists what this user may open; each plugin's own
        // capability decides, exactly as its old menu did.
        $plugins = array_filter($plugins, function ($plugin) {
            return current_user_can($plugin['capability']);
        });
        if (!$plugins) {
            if (self::SUPPORT === self::page()) {
                // No plugin this user may open, so no Support page: core's not-allowed answer, as every plugin page gives
                // (WordPress would otherwise say the page does not exist).
                wp_die(esc_html__('Sorry, you are not allowed to access this page.', 'default'), 403);
            }
            return;
        }
        // Off SB screens, "Social Feeds" opens the plugin the user was last in. On Support,
        // the plugin the user came from leads, so the sidebar matches where they were.
        $last = get_user_meta(get_current_user_id(), self::LAST_META, \true);
        $from = self::SUPPORT === self::page() ? self::came_from() : '';
        $last = isset($plugins[$from]) ? $from : $last;
        $main_key = isset($plugins[$current]) ? $current : (isset($plugins[$last]) ? $last : key($plugins));
        $main = $plugins[$main_key];
        $cap = $main['capability'];
        // The alert a plugin put on its own menu title (Instagram's "!" for a critical error, a notice
        // count) moves onto its entry here, and the parent sums them ("!" when any is an error flag).
        $alerts = [];
        foreach (array_keys($plugins) as $key) {
            $alerts[$key] = self::menu_alert(self::data()[$key]['slugs']);
        }
        $flags = array_filter($alerts, 'strlen');
        $total = in_array('!', $flags, \true) ? '!' : (string) array_sum(array_map('intval', $flags));
        // 'none' keeps WordPress from repainting the two-tone design icon.
        add_menu_page(__('Social Feeds', 'sb-common'), __('Social Feeds', 'sb-common') . self::bubble($flags ? $total : ''), $cap, self::PARENT, '', 'none');
        // Above the divider: the current plugin, then Support. WordPress links
        // "Social Feeds" itself to this first item.
        add_submenu_page(self::PARENT, self::data()[$main_key]['name'], esc_html(self::data()[$main_key]['short']) . self::bubble($alerts[$main_key]), $cap, self::link($main));
        foreach (array_keys(self::$plugins) as $key) {
            foreach (self::data()[$key]['slugs'] as $slug) {
                remove_menu_page($slug);
            }
        }
        // Feed Analytics is a bar-only reporting screen, never the home a later Support visit opens on.
        // A plugin's activation redirect is not a visit: the browser keeps the plugin screen as the referer
        // through it (a Settings link clicked on Plugins does not count either, the next click there does).
        $stored = get_user_meta(get_current_user_id(), self::LAST_META, \true);
        $keep = isset($plugins[$current]) ? $current : $from;
        $via = preg_match('#/(plugins|update|plugin-install)\.php$#', (string) wp_parse_url((string) wp_get_referer(), \PHP_URL_PATH));
        if (isset($plugins[$keep]) && $keep !== $stored && 'feed_analytics' !== $keep && !$via) {
            update_user_meta(get_current_user_id(), self::LAST_META, $keep);
        }
        // WordPress copies the parent in as the first item; it has no page.
        array_shift($submenu[self::PARENT]);
        add_submenu_page(self::PARENT, __('Help & Support', 'sb-common'), '<span class="sbn-support-item">' . esc_html__('Support', 'sb-common') . '</span>', $cap, self::SUPPORT, [SupportPage::class, 'render']);
        // Below the divider: every other active plugin this user may open, as a
        // direct link. Inactive and missing ones are only in the modal. No circle-plus: the design keeps that
        // "add a platform" glyph for platforms not on the site, and these already are.
        foreach (array_diff_key($plugins, [$main_key => 1]) as $key => $plugin) {
            add_submenu_page(self::PARENT, self::data()[$key]['name'], '<span class="sbn-add">' . esc_html(self::data()[$key]['short']) . '</span>' . self::bubble($alerts[$key]), $plugin['capability'], self::link($plugin));
        }
        // Pages other code added under a folded menu (an add-on, a plugin's Support API tool) keep their
        // link: the old parent is gone, so they move here. Only the current plugin's, as each sat under
        // its own plugin's menu before; three unnamed "Support API tool" rows told the user nothing.
        foreach ([$main] as $plugin) {
            $items = isset($submenu[$plugin['menu_slug']]) ? $submenu[$plugin['menu_slug']] : [];
            foreach ($items as $item) {
                // The Support API tool (smash_<x>_tool) is support's: an editor a capability filter lets in gets no bare row for it.
                $tool = preg_match('/^smash_[a-z]+_tool$/', $item[2]) && !TempLogin::is_temp(wp_get_current_user());
                if (!$tool && !preg_match('/^(https?:|admin\.php|edit\.php|post-new\.php|edit-tags\.php|sbi-|sb-instagram|cff-|ctf-|custom-twitter|sby-|youtube-feed|sbtt|sbr|sbsw|sb-analytics|threads-feed|store-feed)/', $item[2])) {
                    add_submenu_page(self::PARENT, isset($item[3]) ? $item[3] : $item[0], $item[0], $item[1], self::url($item[2]));
                }
            }
        }
        // Always there, also once every platform is active: the modal then lists them all as Active.
        add_submenu_page(self::PARENT, __('More Platforms', 'sb-common'), '<span class="sbn-add sbn-more-platforms">' . self::svg('more') . esc_html__('More Platforms', 'sb-common') . '</span>', $cap, self::platforms_url('more'));
        if (!$main['pro'] && $main['upgrade_url']) {
            add_submenu_page(self::PARENT, __('Upgrade to Pro', 'sb-common'), '<span class="sbn-upgrade">' . esc_html__('Upgrade to Pro', 'sb-common') . '</span>', $cap, esc_url_raw($main['upgrade_url']));
        }
    }
    /**
     * The alert text ("!" or a count) a plugin printed in its own top-level menu title, or ''.
     *
     * @param array $slugs The plugin's menu slugs.
     *
     * @return string
     */
    private static function menu_alert(array $slugs)
    {
        global $menu;
        foreach ((array) $menu as $item) {
            if (isset($item[0], $item[2]) && in_array($item[2], $slugs, \true) && preg_match('#<span class="[^"]*\b(?:update-plugins|awaiting-mod|[a-z]+-notice-alert)\b[^"]*">\s*<span[^>]*>\s*([^<]*?)\s*</span>#', $item[0], $m) && '' !== $m[1] && '0' !== $m[1]) {
                return $m[1];
            }
        }
        return '';
    }
    /**
     * WordPress's menu count bubble, or '' for no alert.
     *
     * @param string $text "!" or a count.
     *
     * @return string
     */
    private static function bubble($text)
    {
        return '' === $text || '0' === $text ? '' : ' <span class="update-plugins sbn-alert"><span class="plugin-count">' . esc_html($text) . '</span></span>';
    }
    /**
     * Highlight "Social Feeds" on any page of a folded-in plugin.
     *
     * @param string $parent_file Parent menu slug WordPress resolved.
     *
     * @return string
     */
    public static function parent_file($parent_file)
    {
        if (!self::is_owner() || !self::$plugins) {
            return $parent_file;
        }
        // Core recomputes the parent of a plugin page from $submenu right after
        // this filter. Mapping the old slugs here, once admin.php has resolved
        // the page hook, keeps hook names and screen ids exactly as they were.
        foreach (array_column(self::$plugins, 'menu_slug') as $slug) {
            $GLOBALS['_wp_real_parent_file'][$slug] = self::PARENT;
        }
        return self::current_key() || self::SUPPORT === self::page() ? self::PARENT : $parent_file;
    }
    /**
     * Bold the current plugin (or Support) inside "Social Feeds".
     *
     * @param string $submenu_file Submenu slug WordPress resolved.
     *
     * @return string
     */
    public static function submenu_file($submenu_file)
    {
        $key = self::is_owner() ? self::current_key() : '';
        // add_submenu_page() stored the slug through plugin_basename(), which trims
        // a trailing slash (Social Wall's '#/'), so compare the same form.
        return $key ? plugin_basename(self::link(self::$plugins[$key])) : $submenu_file;
    }
    /**
     * Mark nav screens so the old plugin header can be hidden there only.
     *
     * @param string $classes Body classes.
     *
     * @return string
     */
    public static function body_class($classes)
    {
        if (!self::screen()) {
            return $classes;
        }
        return $classes . (self::SUPPORT === self::page() ? ' sbn-screen sbn-on-support' : ' sbn-screen');
    }
    /**
     * Sidebar styles. Inline and tiny, because the menu is on every screen;
     * everything else loads on nav screens only.
     *
     * @return void
     */
    public static function sidebar_css()
    {
        // No menu for this user (editor, subscriber): no styles or script for it either.
        if (!self::is_owner() || !self::$plugins || empty($GLOBALS['submenu'][self::PARENT])) {
            return;
        }
        $m = '#toplevel_page_sb-social-feeds';
        $icon = rawurlencode(self::svg('menu'));
        echo '<style id="sbn-sidebar">' . $m . ' .wp-menu-image{background:url("data:image/svg+xml,' . $icon . '") no-repeat center/20px 20px}' . '#adminmenu ' . $m . ' .wp-submenu a{font-size:14px;line-height:19.6px;padding:5px 12px}' . '#adminmenu ' . $m . ' .wp-submenu li.current a{font-weight:600}' . '#adminmenu ' . $m . ' .wp-submenu a:focus{box-shadow:none;outline:2px solid currentColor;outline-offset:-2px}' . $m . '.wp-has-current-submenu .wp-submenu{padding-top:6px;padding-bottom:6px}' . $m . ' .sbn-add{display:inline-flex;align-items:center;gap:8px;vertical-align:middle}' . $m . ' .sbn-add svg{width:16px;height:16px;flex:none;fill:currentColor}' . $m . ' li:has(.sbn-support-item)::after{content:"";display:block;height:1px;margin:8px 0;background:rgba(128,128,128,.3)}' . $m . ' li:has(.sbn-upgrade){margin-top:8px}' . '#adminmenu ' . $m . ' .wp-submenu li:has(.sbn-upgrade) a{background:#0C7C40;color:#fff;font-weight:600}' . '#adminmenu ' . $m . ' .wp-submenu li:has(.sbn-upgrade) a:hover{background:#0A7038;color:#fff}' . '</style>' . '<script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll("#adminmenu a .sbn-upgrade").forEach(function(s){var a=s.closest("a");a.target="_blank";a.rel="noopener noreferrer";});});</script>';
    }
    /**
     * Assets, on nav screens only. The pointer is the one exception: it may
     * show once on whatever screen the user lands on after the update.
     *
     * @return void
     */
    public static function enqueue()
    {
        if (!self::is_owner() || !self::$plugins) {
            return;
        }
        // A user who can open no family plugin (subscriber, editor) gets no nav script, nonce or plugin list.
        if (!array_filter(self::$plugins, function ($plugin) {
            return current_user_can($plugin['capability']);
        })) {
            return;
        }
        $pointer = !get_user_meta(get_current_user_id(), self::POINTER_META, \true) && self::menus_moved();
        // Shown exactly once per user: the flag is set when it is printed, not on dismiss.
        if ($pointer) {
            update_user_meta(get_current_user_id(), self::POINTER_META, 1);
        }
        $deps = $pointer ? ['jquery', 'wp-a11y', 'wp-pointer'] : ['jquery', 'wp-a11y'];
        // The file time joins VERSION, so a cache (Cloudflare) never keeps an edited file under the same ?ver.
        wp_enqueue_style('sb-nav', plugins_url('assets/nav.css', __FILE__), $pointer ? ['wp-pointer'] : [], self::VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/nav.css'));
        // phpcs:ignore WordPress.PHP.NoSilencedErrors
        wp_enqueue_script('sb-nav', plugins_url('assets/nav.js', __FILE__), $deps, self::VERSION . '.' . (int) @filemtime(__DIR__ . '/assets/nav.js'), \true);
        // phpcs:ignore WordPress.PHP.NoSilencedErrors
        $current = self::current_key();
        if ($current) {
            $p = self::data()[$current];
            $css = 'body.sbn-screen :is(' . $p['header'] . '){display:none!important}';
            // Older builders pad their content for a fixed 63px header that is now hidden.
            if (!empty($p['offset'])) {
                $css .= 'body.sbn-screen :is(' . $p['offset'] . '){padding-top:19px}';
            }
            // Bleed the header over a padding the plugin's app zeroes after the inline script ran.
            if (!empty($p['flush'])) {
                $css .= 'body.sbn-screen #wpcontent{padding-left:0!important;padding-right:0!important}body.sbn-screen .sbn-header{margin-left:0!important;margin-right:0!important}';
            }
            wp_add_inline_style('sb-nav', $css);
        }
        // Sidebar items in the design's order, so a plugin added from the modal
        // joins the sidebar right away, as the next page load would show it.
        $menu = [];
        foreach (self::data() as $key => $platform) {
            $menu[$key] = ['short' => $platform['short'], 'link' => isset(self::$plugins[$key]) ? self::link(self::$plugins[$key]) : self::url(reset($platform['tabs']))];
        }
        $data = ['ajax_url' => admin_url('admin-ajax.php'), 'menu' => ['items' => $menu], 'nonce' => wp_create_nonce('sb_about_us_nonce'), 'pointer' => $pointer ? ['title' => __('Your Smash Balloon plugins moved', 'sb-common'), 'text' => __('All your feeds now live here, under Social Feeds.', 'sb-common')] : null, 'i18n' => ['more' => __('More', 'sb-common'), 'installing' => __('Installing…', 'sb-common'), 'activating' => __('Activating…', 'sb-common'), 'added' => __('%s is installed and active.', 'sb-common'), 'failed' => __('Could not add %s. Please try again.', 'sb-common'), 'retry' => __('Retry', 'sb-common'), 'activated' => __('Activated', 'sb-common')]];
        if (self::SUPPORT === self::page()) {
            $data['support'] = SupportPage::script_data();
        }
        wp_localize_script('sb-nav', 'sb_nav', $data);
    }
    /**
     * X's "Use X branding" option, read as ctf_should_rebrand_to_x() does (stored value, default on), without calling it:
     * data() runs before init, and that function builds X's translated defaults (textdomain loaded too early).
     *
     * @return bool
     */
    private static function x_brand()
    {
        $ctf = get_option('ctf_options');
        return !(is_array($ctf) && isset($ctf['rebranding']) && \true !== $ctf['rebranding']);
    }
    /**
     * Whether this site used Smash Balloon before the shared menu: decided on the
     * first nav screen and kept, so a new customer (no feed yet) never hears that
     * "your plugins moved", and a feed made later does not turn it on.
     *
     * @return bool
     */
    private static function menus_moved()
    {
        $moved = get_option(self::POINTER_SITE);
        if (\false === $moved) {
            global $wpdb;
            $moved = 'no';
            $suppress = $wpdb->suppress_errors();
            // a plugin that is not installed has no table
            foreach (['sbi_feeds', 'cff_feeds', 'ctf_feeds', 'sby_feeds', 'sbtt_feeds', 'sbr_feeds', 'sbtf_feeds', 'sbsf_feeds', 'sw_feeds'] as $table) {
                if ($wpdb->get_var("SELECT 1 FROM {$wpdb->prefix}{$table} LIMIT 1")) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
                    $moved = 'yes';
                    break;
                }
            }
            $wpdb->suppress_errors($suppress);
            update_option(self::POINTER_SITE, $moved, \false);
        }
        return 'yes' === $moved;
    }
    /**
     * Print the brand row and tab bar, or the Unified Support brand row.
     *
     * @return void
     */
    public static function render_header()
    {
        if (!self::screen()) {
            return;
        }
        if (self::SUPPORT === self::page()) {
            // The shared Support page shows no single plugin's nags (review requests, onboarding), like each plugin's own screens.
            remove_all_actions('admin_notices');
            remove_all_actions('all_admin_notices');
        }
        // Full bleed whatever padding the plugin gave #wpcontent (some 0, some 20px): nav.css bleeds the header by these two variables.
        // Set before the header exists, so its first paint is already in place (no layout shift). CSS alone cannot read a parent's padding.
        // Again once the page is parsed: a rule matching markup below the header (Instagram Pro's phone gutter) changes that padding later.
        echo '<script>(function(w,p){function f(){w.style.setProperty("--sbn-pad-l",p.paddingLeft);w.style.setProperty("--sbn-pad-r",p.paddingRight)}f();document.addEventListener("DOMContentLoaded",f);window.addEventListener("resize",f)})(document.getElementById("wpcontent"),getComputedStyle(document.getElementById("wpcontent")))</script>';
        self::header_markup();
    }
    /**
     * Header markup for the current screen.
     *
     * @return void
     */
    private static function header_markup()
    {
        $support = esc_url(add_query_arg('from', self::current_key(), self::url(self::SUPPORT)));
        if (self::SUPPORT === self::page()) {
            ?>
			<header class="sbn-header sbn-brand-only">
				<div class="sbn-hd-brand">
					<?php 
            echo self::svg('balloon');
            // phpcs:ignore WordPress.Security.EscapeOutput 
            ?>
					<span class="sbn-brand-title"><?php 
            esc_html_e('Smash Balloon Support', 'sb-common');
            ?></span>
					<a class="sbn-btn sbn-hd-btn sbn-hd-docs" href="https://smashballoon.com/docs/" target="_blank" rel="noopener"><span><?php 
            esc_html_e('Browse all docs', 'sb-common');
            ?></span><?php 
            echo self::svg('ext');
            // phpcs:ignore WordPress.Security.EscapeOutput 
            ?><span class="screen-reader-text"><?php 
            esc_html_e('(opens in a new tab)', 'sb-common');
            ?></span></a>
				</div>
			</header>
			<?php 
            return;
        }
        $key = self::current_key();
        $platform = self::data()[$key];
        $platform['name'] = isset($platform['long']) ? $platform['long'] : $platform['name'];
        // brand title and labels, as the mockup
        $name = esc_html($platform['name']);
        $brand = '<span class="sbn-brand-title">' . $name . ' <span class="sbn-brand-by">' . esc_html__('by Smash Balloon', 'sb-common') . '</span></span>';
        if (!empty($platform['bar'])) {
            ?>
			<header class="sbn-header sbn-brand-only" aria-label="<?php 
            echo esc_attr($platform['name']);
            ?>">
				<div class="sbn-hd-brand">
					<?php 
            echo self::svg('balloon') . $brand;
            // phpcs:ignore WordPress.Security.EscapeOutput
            $tabs = isset(self::$plugins[$key]['tabs']) ? self::$plugins[$key]['tabs'] : $platform['tabs'];
            $active = self::match_tab($tabs);
            foreach (array_slice($tabs, 1, null, \true) as $label => $query) {
                printf('<a class="sbn-btn sbn-hd-btn sbn-hd-docs" href="%s"%s><span>%s</span></a>', esc_url(self::url($query)), (string) $label === $active ? ' aria-current="page"' : '', esc_html($label));
            }
            ?>
					<a class="sbn-btn sbn-hd-btn<?php 
            echo count($tabs) > 1 ? '' : ' sbn-hd-docs';
            ?>" href="<?php 
            echo $support;
            // phpcs:ignore WordPress.Security.EscapeOutput 
            ?>"><?php 
            echo self::svg('help');
            // phpcs:ignore WordPress.Security.EscapeOutput 
            ?><span><?php 
            esc_html_e('Support', 'sb-common');
            ?></span></a>
				</div>
			</header>
			<?php 
            return;
        }
        $tabs = self::$plugins[$key]['tabs'];
        $active = self::match_tab($tabs);
        ?>
		<header class="sbn-header" aria-label="<?php 
        echo esc_attr($platform['name']);
        ?>">
			<div class="sbn-hd-brand">
				<?php 
        echo self::svg('balloon') . $brand;
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?>
			</div>
			<div class="sbn-hd-nav">
				<nav class="sbn-tabs" aria-label="<?php 
        echo esc_attr(sprintf(
            /* translators: %s: plugin name */
            __('%s sections', 'sb-common'),
            $platform['name']
        ));
        ?>">
					<?php 
        foreach ($tabs as $label => $query) {
            ?>
						<a href="<?php 
            echo esc_url(self::url($query));
            ?>" data-tab<?php 
            echo (string) $label === $active ? ' class="sbn-active" aria-current="page"' : '';
            ?>><?php 
            echo isset(self::$plugins[$key]['tab_hook'][$label]) ? '<span class="' . esc_attr(self::$plugins[$key]['tab_hook'][$label]) . '">' . esc_html($label) . '</span>' : esc_html($label);
            echo isset(self::$plugins[$key]['tab_pro'][$label]) ? ' <span class="sbn-tab-pro">' . esc_html(self::$plugins[$key]['tab_pro'][$label]) . '</span>' : '';
            ?></a>
					<?php 
        }
        ?>
					<span class="sbn-more">
						<button type="button" class="sbn-more-btn" aria-expanded="false" aria-controls="sbn-more-menu"><?php 
        esc_html_e('More', 'sb-common');
        ?>&nbsp;<span aria-hidden="true">&#9662;</span></button>
						<span class="sbn-more-menu" id="sbn-more-menu"></span>
					</span>
				</nav>
				<span class="sbn-hd-right">
					<a class="sbn-btn sbn-hd-btn" href="<?php 
        echo $support;
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?>"><?php 
        echo self::svg('help');
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?><span><?php 
        esc_html_e('Support', 'sb-common');
        ?></span></a>
				</span>
			</div>
		</header>
		<script>( function ( h ) { var b = h.querySelector( '.sbn-tabs' ); if ( b.scrollWidth > b.clientWidth ) { h.classList.add( 'sbn-pending' ); addEventListener( 'load', function () { h.classList.remove( 'sbn-pending' ); } ); } }( document.currentScript.previousElementSibling ) );</script><?php 
        // Tabs that overflow stay hidden until nav.js folds them into More, so the first paint never shows them spilling under Support. 
        ?>
		<?php 
    }
    /**
     * Print the "Add a platform" modal on nav screens. The sidebar "+" items and
     * More Platforms open it; on other screens they link to the plugin search.
     *
     * @return void
     */
    public static function render_modal()
    {
        global $submenu;
        // Wherever the sidebar shows More Platforms, not only on family screens.
        if (!self::is_owner() || !self::$plugins || empty($submenu[self::PARENT])) {
            return;
        }
        $groups = ['site' => [], 'free' => []];
        // Social Wall and Feed Analytics are absent by design (shell.js modalPlatforms): not free WordPress.org plugins.
        foreach (array_diff_key(self::platforms(), ['social_wall' => 1, 'feed_analytics' => 1]) as $row) {
            $groups['available' === $row['state'] ? 'free' : 'site'][] = $row;
        }
        // DISALLOW_FILE_MODS takes install_plugins from everyone but leaves activate_plugins: name the real reason.
        $files_off = !wp_is_file_mod_allowed('sb_nav_install');
        $can_act = current_user_can('activate_plugins');
        ?>
		<div class="sbn-modal-overlay<?php 
        echo current_user_can('install_plugins') ? '' : ' sbn-restricted';
        ?>" id="sbn-platforms" hidden>
			<div class="sbn-modal" role="dialog" aria-modal="true" aria-labelledby="sbn-platforms-title">
				<div class="sbn-modal-head">
					<h2 id="sbn-platforms-title"><?php 
        esc_html_e('Add a platform', 'sb-common');
        ?></h2>
					<button type="button" class="sbn-modal-close" data-close aria-label="<?php 
        esc_attr_e('Close', 'sb-common');
        ?>"><?php 
        echo self::svg('close');
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?></button>
				</div>
				<div class="sbn-modal-body">
					<div class="sbn-pl-notice">
						<?php 
        echo self::svg('lock');
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?>
						<div>
							<?php 
        if ($files_off) {
            ?>
								<b><?php 
            esc_html_e('Plugin installs are turned off on this site.', 'sb-common');
            ?></b>
								<span><?php 
            $can_act ? esc_html_e('File changes are disabled here, so nothing new can be installed. Platforms already on the site can still be activated.', 'sb-common') : esc_html_e('File changes are disabled here, so nothing new can be installed.', 'sb-common');
            ?></span>
							<?php 
        } elseif ($can_act) {
            ?>
								<b><?php 
            esc_html_e("Your role can't install plugins.", 'sb-common');
            ?></b>
								<span><?php 
            esc_html_e('Platforms already on the site can still be activated. Send the rest to a site administrator.', 'sb-common');
            ?></span>
							<?php 
        } else {
            ?>
								<b><?php 
            esc_html_e("Your role can't install or activate plugins.", 'sb-common');
            ?></b>
								<span><?php 
            esc_html_e("Browse what's available and send the list to a site administrator.", 'sb-common');
            ?></span>
							<?php 
        }
        ?>
						</div>
					</div>
					<?php 
        if ($groups['site']) {
            // only Feed Analytics or Social Wall active: nothing to list here 
            ?>
						<div class="sbn-pl3-group">
							<h3><?php 
            esc_html_e('Already on your site', 'sb-common');
            ?></h3>
							<?php 
            array_map([__CLASS__, 'render_row'], $groups['site']);
            ?>
						</div>
					<?php 
        }
        ?>
					<?php 
        if ($groups['free']) {
            ?>
						<div class="sbn-pl3-group">
							<h3><?php 
            esc_html_e('Free to add', 'sb-common');
            ?><span class="sbn-pl3-source"><?php 
            esc_html_e('Installs from WordPress.org', 'sb-common');
            ?></span></h3>
							<?php 
            array_map([__CLASS__, 'render_row'], $groups['free']);
            ?>
						</div>
					<?php 
        }
        ?>
				</div>
			</div>
		</div>
		<?php 
    }
    /**
     * One modal row.
     *
     * @param array $row Row from platforms().
     *
     * @return void
     */
    public static function render_row($row)
    {
        $active = '<span class="sbn-pl-active">' . self::svg('check') . esc_html__('Active', 'sb-common') . '</span>';
        ?>
		<div class="sbn-pl3-row" data-platform="<?php 
        echo esc_attr($row['key']);
        ?>">
			<img class="sbn-pl3-ico" src="<?php 
        echo esc_url(self::asset($row['icon']));
        ?>" alt="" aria-hidden="true">
			<div class="sbn-pl3-info"><b>
				<?php 
        if ('active' === $row['state'] && current_user_can(self::$plugins[$row['key']]['capability'])) {
            ?>
					<a href="<?php 
            echo esc_url(self::link(self::$plugins[$row['key']]));
            ?>"><?php 
            echo esc_html($row['name']);
            ?></a>
				<?php 
        } else {
            ?>
					<?php 
            echo esc_html($row['name']);
            ?>
				<?php 
        }
        ?>
			</b><span><?php 
        echo esc_html($row['desc']);
        ?></span></div>
			<div class="sbn-pl3-end">
				<?php 
        if ('active' === $row['state']) {
            ?>
					<?php 
            echo $active;
            // phpcs:ignore WordPress.Security.EscapeOutput 
            ?>
				<?php 
        } elseif (self::can_add($row)) {
            ?>
					<span class="sbn-act-normal">
						<span class="sbn-flow-idle"><?php 
            self::render_add_button($row, 'sbn-btn sbn-btn-blue sbn-pl-install-btn');
            ?></span>
						<span class="sbn-flow-done" hidden><?php 
            echo $active;
            // phpcs:ignore WordPress.Security.EscapeOutput 
            ?></span>
					</span>
				<?php 
        } else {
            ?>
					<span class="sbn-act-locked"><?php 
            echo self::svg('lock');
            // phpcs:ignore WordPress.Security.EscapeOutput 
            'available' === $row['state'] && !wp_is_file_mod_allowed('sb_nav_install') ? esc_html_e('Installs off', 'sb-common') : esc_html_e('Admin only', 'sb-common');
            ?></span>
				<?php 
        }
        ?>
			</div>
		</div>
		<?php 
    }
    /**
     * Install or Activate button, shared by the modal and the Support page.
     *
     * @param array  $row   Row from platforms().
     * @param string $class Button classes.
     * @param string $icon  Optional icon markup.
     *
     * @return void
     */
    public static function render_add_button($row, $class, $icon = '')
    {
        $fresh = 'available' === $row['state'];
        printf(
            '<button type="button" class="%s" data-state="%s" data-target="%s" data-name="%s">%s%s</button>',
            esc_attr($class),
            esc_attr($row['state']),
            esc_attr($fresh ? $row['zip'] : $row['file']),
            esc_attr($row['name']),
            $icon,
            // phpcs:ignore WordPress.Security.EscapeOutput
            $fresh ? esc_html__('Install', 'sb-common') : esc_html__('Activate', 'sb-common')
        );
    }
    /**
     * Platform rows, ordered active, inactive, available. Plugins that are not
     * on WordPress.org only show once installed. Stat calls only, no queries.
     *
     * @return array
     */
    public static function platforms()
    {
        static $rows = null;
        if (null !== $rows) {
            return $rows;
        }
        $rows = ['active' => [], 'inactive' => [], 'available' => []];
        $recent = (array) get_option('recently_activated', []);
        // A site running no Pro plugin is a Free site: an old Pro copy left on disk is not its edition.
        $pro_site = (bool) array_filter(array_column((array) self::$plugins, 'pro'));
        foreach (self::data() as $key => $platform) {
            $platform += self::details()[$key];
            $found = array_values(array_filter($platform['files'], function ($basename) {
                return file_exists(\WP_PLUGIN_DIR . '/' . $basename);
            }));
            // Several copies on disk: the one deactivated last, else the site's edition.
            $used = array_intersect_key($recent, array_flip($found));
            arsort($used);
            if ($used) {
                $file = key($used);
            } elseif ($found) {
                $file = $pro_site ? reset($found) : end($found);
            } else {
                $file = '';
            }
            $state = 'available';
            if (isset(self::$plugins[$key])) {
                $state = 'active';
            } elseif ($file) {
                $state = 'inactive';
            } elseif (!$platform['zip']) {
                continue;
            }
            $rows[$state][$key] = ['key' => $key, 'state' => $state, 'name' => isset($platform['long']) ? $platform['long'] : $platform['name'], 'desc' => $platform['desc'], 'fam' => $platform['fam'], 'idle' => isset($platform['idle']) ? $platform['idle'] : null, 'icon' => $platform['icon'], 'file' => $file, 'zip' => $platform['zip']];
        }
        $rows = $rows['active'] + $rows['inactive'] + $rows['available'];
        return $rows;
    }
    /**
     * Active family plugins: key => nav entry. For the Support page.
     *
     * @return array
     */
    public static function plugins()
    {
        return self::$plugins;
    }
    /**
     * Whether the user may add this platform: Install needs install_plugins (and activates after), Activate
     * only activate_plugins, which DISALLOW_FILE_MODS leaves in place.
     *
     * @param array $row Row from platforms().
     *
     * @return bool
     */
    public static function can_add($row)
    {
        return current_user_can('activate_plugins') && ('available' !== $row['state'] || current_user_can('install_plugins'));
    }
    /**
     * Whether this screen gets the shared chrome: a family plugin page (not its
     * setup wizard or full-screen feed customizer) or the Support page.
     *
     * @return bool
     */
    private static function screen()
    {
        if (!self::is_owner() || !self::$plugins) {
            return \false;
        }
        $page = self::page();
        $on = self::SUPPORT === $page || self::current_key() && !isset($_GET['feed_id']) && !preg_match('/setup$/', $page);
        // phpcs:ignore WordPress.Security.NonceVerification
        return $on;
    }
    /**
     * Key of the plugin whose page is being viewed, or ''.
     *
     * @return string
     */
    private static function current_key()
    {
        if (null === self::$current && self::$plugins) {
            self::$current = '';
            $page = self::page();
            // A setup wizard some plugins register outside their menu (cff-setup): it
            // belongs to the plugin whose pages share its stem.
            $stem = preg_match('/^(.+)-setup$/', $page, $m) ? $m[1] . '-' : '';
            foreach (self::$plugins as $key => $plugin) {
                if ('' !== $page && (in_array($page, $plugin['pages'], \true) || $stem && preg_grep('/^' . preg_quote($stem, '/') . '/', $plugin['pages']))) {
                    self::$current = $key;
                    break;
                }
            }
        }
        return (string) self::$current;
    }
    /**
     * Plugin the Support page was opened from: the `from` arg the header's Support
     * button adds, else the referring admin page (other nav copies, old links).
     *
     * @return string Plugin key or ''.
     */
    private static function came_from()
    {
        $from = isset($_GET['from']) ? sanitize_key(wp_unslash($_GET['from'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification
        if (isset(self::$plugins[$from])) {
            return $from;
        }
        parse_str((string) wp_parse_url((string) wp_get_referer(), \PHP_URL_QUERY), $args);
        $page = isset($args['page']) ? sanitize_key($args['page']) : '';
        foreach (self::$plugins as $key => $plugin) {
            if ('' !== $page && in_array($page, $plugin['pages'], \true)) {
                return $key;
            }
        }
        return '';
    }
    /**
     * The consent re-prompt stays closed on the Support page, so it never stacks on its dialogs.
     *
     * @param bool $show Whether the re-prompt opens.
     * @return bool
     */
    public static function consent_reprompt($show)
    {
        return $show && self::SUPPORT !== self::page();
    }
    /**
     * The requested admin page.
     *
     * @return string
     */
    private static function page()
    {
        return isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification
    }
    /**
     * Label of the tab matching the current request. A tab matches when all of
     * its query args are in the URL; the most specific match wins. With no
     * match, the first tab holds the plugin's bare page (Social Wall's
     * 'sbsw' is its Configure Wall tab).
     *
     * @param array $tabs Tab label => page query.
     *
     * @return string
     */
    private static function match_tab(array $tabs)
    {
        $best = '';
        $score = 0;
        foreach ($tabs as $label => $query) {
            parse_str('page=' . $query, $args);
            foreach ($args as $arg => $value) {
                if (!isset($_GET[$arg]) || wp_unslash($_GET[$arg]) !== $value) {
                    // phpcs:ignore WordPress.Security
                    continue 2;
                }
            }
            if (count($args) > $score) {
                $best = (string) $label;
                $score = count($args);
            }
        }
        if (!$score && $tabs && strtok(reset($tabs), '&#') === self::page() && !isset($_GET['tab'])) {
            // phpcs:ignore WordPress.Security.NonceVerification
            $best = (string) key($tabs);
        }
        return $best;
    }
    /**
     * Sidebar link of a plugin: its first tab.
     *
     * @param array $plugin Nav entry.
     *
     * @return string
     */
    private static function link(array $plugin)
    {
        return self::url($plugin['tabs'] ? reset($plugin['tabs']) : self::SUPPORT);
        // no tab: a support user's plugin without a shared Settings page
    }
    /**
     * Full URL of a page query. Items under "Social Feeds" must be full URLs:
     * WordPress prints a bare slug that belongs to another parent as a broken
     * relative link.
     *
     * @param string $query Page query, e.g. 'sbr-settings'.
     *
     * @return string
     */
    public static function url($query)
    {
        return admin_url(0 === strpos($query, 'admin.php') ? $query : 'admin.php?page=' . $query);
    }
    /**
     * The plugin's System Info report builder, or null when it has none.
     *
     * @param string $key Plugin key.
     *
     * @return callable|null
     */
    public static function info($key)
    {
        // A plugin that builds its report itself (sb-framework plugins such as
        // Threads Feed) hooks in here; the framework's nav copy reads the same filter.
        if (has_filter('sb_nav_system_info_' . $key)) {
            return function () use ($key) {
                return (string) apply_filters('sb_nav_system_info_' . $key, '');
            };
        }
        $info = isset(self::data()[$key]['info']) ? self::data()[$key]['info'] : '';
        if (is_string($info)) {
            $info = self::real($info);
            return $info && class_exists($info) ? function () use ($info) {
                return (new $info())->get_system_info();
            } : null;
        }
        $info = array_map(function ($f) {
            return is_string($f) ? self::real($f) : $f;
        }, $info);
        if (!$info || count(array_filter($info, 'is_callable')) !== count($info)) {
            return null;
        }
        return function () use ($info) {
            return implode('', array_map('call_user_func', $info));
        };
    }
    /**
     * A plugin class name as the plugin declares it. php-scoper prefixes the
     * names in this copy with its own plugin's vendor namespace; strip it.
     *
     * @param string $name Class, `Class::method` or function name.
     *
     * @return string
     */
    public static function real($name)
    {
        $at = strpos(__NAMESPACE__, 'Smashballoon' . '\\' . 'Framework');
        $prefix = $at ? substr(__NAMESPACE__, 0, $at) : '';
        $name = ltrim($name, '\\');
        return '' !== $prefix && 0 === strpos($name, $prefix) ? substr($name, strlen($prefix)) : $name;
    }
    /**
     * URL of a bundled asset.
     *
     * @param string $file File in assets/.
     *
     * @return string
     */
    public static function asset($file)
    {
        return plugins_url('assets/' . $file, __FILE__) . '?ver=' . self::VERSION;
        // a CDN refetches an icon this copy changed
    }
    /**
     * Link behind the "+" items and More Platforms. The script opens the modal
     * instead; without it the WordPress plugin search is a working fallback.
     *
     * @param string $key Platform key.
     *
     * @return string
     */
    private static function platforms_url($key)
    {
        return admin_url('plugin-install.php?tab=search&type=author&s=smashballoon&sb_platform=' . $key);
    }
    /**
     * Inline icons, copied from the design source.
     *
     * @param string $name Icon name.
     *
     * @return string
     */
    public static function svg($name)
    {
        $paths = ['menu' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path fill-rule="evenodd" clip-rule="evenodd" d="M17.2316 9.43059C17.2316 4.91313 14.2705 1.25098 10.6165 1.25098C6.96247 1.25098 4 4.91313 4 9.43059C4 13.7613 6.71346 17.2949 10.1496 17.5913L9.78419 18.7484L12.0754 18.5535L11.2715 17.571C14.617 17.165 17.2316 13.676 17.2316 9.43059ZM12.1931 4.12695L12.5115 7.41189L15.8102 7.50665L13.424 9.72536L15.3087 12.4513L12.1336 11.8545L11.171 15.0296L9.70953 12.1863L6.7585 13.5385L7.89371 10.4904L5.01562 9.03871L8.09655 8.04787L7.24639 5.0128L10.1611 6.67453L12.1931 4.12695Z" fill="white"/></svg>', 'balloon' => '<svg width="24" height="31" viewBox="0 0 24 31" fill="none" aria-hidden="true"><path fill-rule="evenodd" clip-rule="evenodd" d="M23.2316 14.3615C23.2316 6.42987 18.0326 0 11.617 0C5.2014 0 0 6.42987 0 14.3615C0 21.9652 4.76419 28.1693 10.7972 28.6897L10.1557 30.7213L14.1785 30.3791L12.7671 28.654C18.6409 27.9412 23.2316 21.8155 23.2316 14.3615Z" fill="#FE544F"/><path fill-rule="evenodd" clip-rule="evenodd" d="M14.3867 5.04907L14.9456 10.8166L20.7374 10.983L16.5477 14.8786L19.8568 19.6647L14.2821 18.6168L12.5921 24.1916L10.026 19.1994L4.84475 21.5735L6.83791 16.2217L1.78467 13.6729L7.19402 11.9333L5.70136 6.60442L10.819 9.52202L14.3867 5.04907Z" fill="white"/></svg>', 'help' => '<svg width="16" height="16" viewBox="0 0 18 18" fill="none" aria-hidden="true"><path d="M8.16797 14.0001H9.83464V12.3334H8.16797V14.0001ZM9.0013 0.666748C4.4013 0.666748 0.667969 4.40008 0.667969 9.00008C0.667969 13.6001 4.4013 17.3334 9.0013 17.3334C13.6013 17.3334 17.3346 13.6001 17.3346 9.00008C17.3346 4.40008 13.6013 0.666748 9.0013 0.666748ZM9.0013 15.6667C5.3263 15.6667 2.33464 12.6751 2.33464 9.00008C2.33464 5.32508 5.3263 2.33341 9.0013 2.33341C12.6763 2.33341 15.668 5.32508 15.668 9.00008C15.668 12.6751 12.6763 15.6667 9.0013 15.6667ZM9.0013 4.00008C7.15964 4.00008 5.66797 5.49175 5.66797 7.33342H7.33464C7.33464 6.41675 8.08464 5.66675 9.0013 5.66675C9.91797 5.66675 10.668 6.41675 10.668 7.33342C10.668 9.00008 8.16797 8.79175 8.16797 11.5001H9.83464C9.83464 9.62508 12.3346 9.41675 12.3346 7.33342C12.3346 5.49175 10.843 4.00008 9.0013 4.00008Z" fill="#141B38"/></svg>', 'ext' => '<svg width="15" height="15" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 14.78a.75.75 0 0 0 1.06 0l7.22-7.22v5.69a.75.75 0 0 0 1.5 0v-7.5a.75.75 0 0 0-.75-.75h-7.5a.75.75 0 0 0 0 1.5h5.69l-7.22 7.22a.75.75 0 0 0 0 1.06Z" clip-rule="evenodd"/></svg>', 'add' => '<svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="M10 1c-4.97 0-9 4.03-9 9s4.03 9 9 9 9-4.03 9-9-4.03-9-9-9zm5 10h-4v4H9v-4H5V9h4V5h2v4h4v2z"/></svg>', 'more' => '<svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path fill-rule="evenodd" clip-rule="evenodd" d="M10 1a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM6.9 7.4 10 10.5l3.1-3.1 1.5 1.5-4.6 4.6-4.6-4.6 1.5-1.5z"/></svg>', 'close' => '<svg viewBox="0 0 14 14" fill="currentColor" aria-hidden="true"><path d="M14 1.41 12.59 0 7 5.59 1.41 0 0 1.41 5.59 7 0 12.59 1.41 14 7 8.41 12.59 14 14 12.59 8.41 7 14 1.41Z"/></svg>', 'check' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 16.17 4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>', 'lock' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1s3.1 1.39 3.1 3.1v2z"/></svg>'];
        return $paths[$name];
    }
}
