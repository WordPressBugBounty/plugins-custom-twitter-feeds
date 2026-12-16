<?php

/**
 * Temporary Login for every family plugin that has no backend of its own.
 *
 * One support user per plugin. Login looks the link token up by its HMAC. The token is also
 * kept encrypted (AES-256-GCM, key from the secure_auth salt), so the Support page can show
 * the link again to users who may manage these logins. Links made before that, or after the
 * salts changed, cannot be read back and stay "shown once". Every support user (this one, and the released
 * plugins' own smash_*_support_role users) can view only pages() and can change nothing, as the Temporary
 * Login FAQ says. It expires after 14 days.
 *
 * Fail closed, by allow-list: only the shared Support page, the shared Settings page of each plugin whose
 * build claimed it (view only, stored keys masked) and the released Support API tool pages. Feed builders,
 * All Feeds, customizers, the plugins' own (unclaimed) settings apps and the hash-routed apps (Social Wall,
 * Threads, Store Feed) print tokens and keys in their page source, so they are refused. Page loads are GET
 * (POST only to the released Support API tool pages, with the tool's own nonce, granted only while that page
 * renders), no REST, and AJAX only the actions in ALLOW. Granted on those: manage_options and the family's
 * own caps (CAPS), never users, plugins, themes, posts, unfiltered_html or network caps. It may not edit its
 * own account (password, email), anywhere.
 *
 * Known residual: on a Smash Balloon screen (a GET; the tool's POST is granted only in its render)
 * the grant also holds during other plugins' admin_menu and render hooks (current_screen, admin_notices, admin_footer) and their
 * filters inside an allowed AJAX call. init and admin_init get nothing.
 *
 * @package Smashballoon\Framework\Packages\Navigation
 */
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Navigation;

if (!defined('ABSPATH')) {
    exit;
}
class TempLogin
{
    const ROLE = 'sb_nav_support';
    const ARG = 'sb_nav_temp';
    const KEY = 'sb_nav_temp_key';
    const HASH = 'sb_nav_temp_hash';
    const EXP = 'sb_nav_temp_expires';
    const ENC = 'sb_nav_temp_enc';
    const NONCE = 'sb_nav-admin';
    /**
     * Screens every support user may reach besides the plugins' own: the shared Support page.
     */
    const SHARED = ['sb-support'];
    /**
     * The only AJAX actions a support user may call: System Info (Support page, its secrets masked) and the
     * released Support API tool's (Instagram's API calls). Never a feed list, export (they return tokens:
     * cff_export_settings_json has the Facebook token), save, builder update, duplicate, delete, import,
     * sync, cache clear, key, license or install.
     */
    const ALLOW = ['sb_nav_system_info', 'sbi_get_api_calls_handler'];
    /**
     * Visitor AJAX actions of the family outside its prefixes (Facebook's frontend feed calls), taken by the nopriv
     * shortcut in fence() like a prefixed one, so a support user sees the same frontend feed as a visitor.
     */
    const NOPRIV = ['get_meta', 'feed_locator'];
    /**
     * Page slugs and REST routes never open to a support user, even in a Smash Balloon namespace:
     * installs, (de)activations, license calls, Temporary Login itself, deletes, resets, imports,
     * uninstalls, the Deprecated card, settings saves and Zapier. AJAX needs no deny: only ALLOW passes.
     */
    const DENY = '/install|activate|licen|renew|temp_user|temporary|delete|reset|deprecated|import|uninstall|settings_save|save_settings|update_settings|update_global_settings|zapier/i';
    // i: WordPress matches REST routes case-insensitively
    /**
     * Query args of the family's connect returns, which store a token or source on a GET page load.
     * A support user never loads a page that carries one. From the released plugins:
     * sbi_access_token, cff_access_token, sby_access_token, sby_refresh_token, sbtt_access_token,
     * sbtt_refresh_token, sbtf_access_token, oauth_token, oauth_token_secret (Twitter) and
     * sbr_email_token (_token, _secret); the connect nonces sbi_con, cff_con, sbtt_con, sbtf_con
     * (_con); oEmbed transfer (copies the other plugin's token); the AI connect and delete links
     * (_abilities_connect, _abilities_state); Threads' OAuth code and state. No read page uses these.
     */
    const CONNECT = '/(_token|_secret|_con|_abilities_connect|_abilities_state)$|^(code|state|transfer)$/';
    /**
     * Query or posted args that dismiss a notice on a GET (cff_nag_ignore, ctf_dismiss, sbr_ignore_rating_notice_nag,
     * cff_ppca_check_notice_dismiss): a write, so a page that carries one is refused like a connect return.
     */
    const DISMISS = '/dismiss|ignore|_nag/i';
    /**
     * Plugins whose screens and notifications have <prefix>_settings_pages_capability and
     * <prefix>_admin_notifications_has_access filters.
     */
    const PAGE_CAPS = ['sbi', 'cff', 'ctf', 'sby', 'sbtt', 'sbr'];
    /**
     * The family's own capabilities, granted with manage_options on its screens.
     */
    const CAPS = ['manage_custom_facebook_feed_options', 'manage_instagram_feed_options', 'manage_custom_instagram_feed_options', 'manage_twitter_feed_options', 'manage_custom_twitter_feeds_options', 'manage_youtube_feed_options', 'manage_tiktok_feed_options', 'manage_reviews_feed_options', 'manage_custom_reviews_feed_options', 'manage_social_wall_options', 'manage_social_wall_feed_options', 'manage_sb_analytics', 'threads_feed_admin'];
    /**
     * Each plugin's own page and AJAX prefix. Explicit, so a generic tab word
     * (youtube, threads) never lets a support user into another plugin.
     */
    const SCOPE = ['instagram' => 'sbi', 'facebook' => 'cff', 'twitter' => 'ctf', 'youtube' => 'sby', 'tiktok' => 'sbtt', 'reviews' => 'sbr', 'threads' => 'sbtf', 'social_wall' => 'sbsw', 'feed_analytics' => 'sb_analytics'];
    /**
     * Whether caps() may grant now. Never during init or admin_init, so other plugins'
     * handlers there never see the support user as an admin.
     *
     * @var bool
     */
    private static $open = \false;
    /**
     * Whether this page request is one of the support user's own screens.
     *
     * @var bool
     */
    private static $scoped = \false;
    /**
     * Hooks. Every nav copy calls this; only the owner copy acts.
     *
     * @return void
     */
    public static function boot()
    {
        add_action('init', [__CLASS__, 'login'], 1);
        add_filter('wp_redirect', [__CLASS__, 'landing'], \PHP_INT_MAX);
        add_action('admin_init', [__CLASS__, 'fence'], 1);
        // Core denies a page the role lacks (plugins.php, options-general.php) before admin_init: send it to Support too.
        add_action('admin_page_access_denied', [__CLASS__, 'denied']);
        // WordPress builds the menu and checks page access before admin_init: grant from the
        // first admin_menu callback, withhold for the whole admin_init run, then grant again.
        add_action('admin_menu', [__CLASS__, 'early'], \PHP_INT_MIN);
        add_action('admin_init', [__CLASS__, 'hold'], \PHP_INT_MIN);
        add_action('admin_init', [__CLASS__, 'release'], \PHP_INT_MAX);
        add_filter('user_has_cap', [__CLASS__, 'caps'], 10, 4);
        add_filter('map_meta_cap', [__CLASS__, 'no_self_edit'], \PHP_INT_MAX, 4);
        add_action('admin_menu', [__CLASS__, 'menu'], \PHP_INT_MAX);
        add_action('wp_ajax_sb_nav_create_temp_user', [__CLASS__, 'create']);
        add_action('wp_ajax_sb_nav_delete_temp_user', [__CLASS__, 'delete']);
        // After the active list is written (deactivated_plugin runs before it is), so the check sees the new list.
        add_action('update_option_active_plugins', [__CLASS__, 'maybe_cleanup']);
        add_action('update_site_option_active_sitewide_plugins', [__CLASS__, 'network_cleanup'], 10, 3);
        add_action('deleted_plugin', [__CLASS__, 'deleted'], 10, 2);
        // The consent re-prompt asks the site owner: never a support user.
        add_filter('sbc_consent_reprompt_allowed', [__CLASS__, 'no_reprompt'], \PHP_INT_MAX);
        foreach (self::PAGE_CAPS as $prefix) {
            add_filter($prefix . '_settings_pages_capability', [__CLASS__, 'page_cap'], \PHP_INT_MAX);
            // Review requests and offers ask the site owner too.
            add_filter($prefix . '_admin_notifications_has_access', [__CLASS__, 'no_reprompt'], \PHP_INT_MAX);
        }
    }
    /**
     * A site may raise a plugin's screens to another capability (sbi_settings_pages_capability => edit_pages).
     * A support user's screens still check manage_options, which caps() grants on them; never that capability.
     * The released Support API tools pass their role cap (smash_cff_support_role) through the same filter: kept, as
     * their user holds it and the tool's POST has no grant in admin_menu.
     *
     * @param string $cap Capability the plugin checks.
     *
     * @return string
     */
    public static function page_cap($cap)
    {
        return self::support() && !preg_match('/^smash_[a-z]+_support_role$/', (string) $cap) ? 'manage_options' : $cap;
    }
    /**
     * Whether the current user is a support user (owner copy only).
     *
     * @return bool
     */
    private static function support()
    {
        return self::mine() && self::is_temp(wp_get_current_user());
    }
    /**
     * No consent re-prompt, review request or notification for a support user.
     *
     * @param bool $show Whether the re-prompt or notification may show.
     *
     * @return bool
     */
    public static function no_reprompt($show)
    {
        return $show && !self::support();
    }
    /**
     * Whether a support user's time is up. The released CFF and Reviews tools store the expiry in site
     * time (current_time), Instagram's, Threads' and the shared one in UTC (time()).
     *
     * @param \WP_User $user User.
     *
     * @return bool
     */
    private static function expired($user)
    {
        $exp = self::exp($user);
        return '' !== $exp && self::utc($exp, get_user_meta($user->ID, $exp, \true)) < time();
    }
    /**
     * A stored support expiry as a UTC timestamp.
     *
     * @param string $exp   Expiry meta key.
     * @param mixed  $value Stored expiry.
     *
     * @return int
     */
    public static function utc($exp, $value)
    {
        return (int) $value - (!in_array($exp, ['smash_cff_expires', 'smash_sbr_expires'], \true) ? 0 : (int) round((float) get_option('gmt_offset') * \HOUR_IN_SECONDS));
    }
    /**
     * A logged-in support user whose time is up: logged out, with the expired-link text.
     *
     * @return void
     */
    private static function end_expired()
    {
        if (self::expired(wp_get_current_user())) {
            wp_logout();
            wp_die(esc_html__('This temporary login link has expired. Ask the site owner for a new one.', 'sb-common'), esc_html__('Temporary login link expired', 'sb-common'), ['response' => 403]);
        }
    }
    /**
     * Whether this copy owns the nav (and so answers for the shared backend).
     *
     * @return bool
     */
    private static function mine()
    {
        return !empty($GLOBALS['sb_nav_copies']) && NavManager::owner($GLOBALS['sb_nav_copies']) === NavManager::class;
    }
    /**
     * Keyed hash of a link token.
     *
     * @param string $token Token from the link.
     *
     * @return string
     */
    private static function hash($token)
    {
        return hash_hmac('sha256', $token, wp_salt('auth'));
    }
    /**
     * Encrypt a link token for the ENC meta.
     *
     * @param string $token Link token.
     *
     * @return string base64 of IV, tag and ciphertext, or '' when OpenSSL is missing.
     */
    private static function encrypt($token)
    {
        if (!function_exists('openssl_encrypt')) {
            return '';
        }
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($token, 'aes-256-gcm', hash('sha256', wp_salt('secure_auth'), \true), \OPENSSL_RAW_DATA, $iv, $tag);
        return \false === $ct ? '' : base64_encode($iv . $tag . $ct);
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
    }
    /**
     * Decrypt a support user's ENC meta back to its token.
     *
     * @param int $id User ID.
     *
     * @return string The token, or '' when it is missing, tampered, or the salts changed.
     */
    private static function decrypt($id)
    {
        $enc = get_user_meta($id, self::ENC, \true);
        $raw = is_string($enc) ? base64_decode($enc, \true) : \false;
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
        if (!function_exists('openssl_decrypt') || !$raw || strlen($raw) < 29) {
            return '';
        }
        $token = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', wp_salt('secure_auth'), \true), \OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        // The token must still be the one login accepts.
        return is_string($token) && hash_equals((string) get_user_meta($id, self::HASH, \true), self::hash($token)) ? $token : '';
    }
    /**
     * The login link of a shared support user, for the Support page.
     *
     * @param int $id User ID.
     *
     * @return string The link, or '' when it cannot be read back (shown once).
     */
    public static function link($id)
    {
        $token = self::decrypt($id);
        return '' === $token ? '' : admin_url('/?' . self::ARG . '=' . $token);
    }
    /**
     * Shared support users, optionally for one plugin key.
     *
     * @param string $key Plugin key, or '' for all.
     *
     * @return \WP_User[]
     */
    public static function users($key = '')
    {
        $args = $key ? ['meta_key' => self::KEY, 'meta_value' => $key] : ['meta_key' => self::KEY, 'meta_compare' => 'EXISTS'];
        // phpcs:ignore WordPress.DB.SlowDBQuery
        return get_users($args);
    }
    /**
     * Every support user of this site: the shared ones and the released plugins' own
     * (smash_<temp>_support_role, only a cap of the user, so they list with no role).
     *
     * @param string $key     Plugin key, or '' for all.
     * @param bool   $network Also released-tool users with no role left on any site (purge only:
     *                        the expiry sweep cannot read their site clock, so it leaves them).
     *
     * @return \WP_User[]
     */
    private static function everyone($key = '', $network = \false)
    {
        $roles = [];
        $found = [];
        foreach (NavManager::data() as $k => $p) {
            $t = !empty($p['temp']) ? $p['temp'] : '';
            if ($t && ('' === $key || $k === $key)) {
                $roles[] = 'smash_' . $t . '_support_role';
                // A released-tool user that lost its site role (plugin deactivated on that site) keeps its
                // empty capabilities meta: find it by its token meta, only with the released login. This
                // site's only: another subsite's support user is not this site's to remove.
                foreach (!$network ? [] : get_users(['blog_id' => get_current_blog_id(), 'meta_key' => 'smash_' . $t . '_token', 'meta_compare' => 'EXISTS']) as $u) {
                    // phpcs:ignore WordPress.DB.SlowDBQuery
                    if (0 === stripos($u->user_login, 'smashballoon_')) {
                        // released logins: SmashBalloon_CFFSupport
                        $found[] = $u;
                    }
                }
            }
        }
        // role__in matches the capabilities meta, so it finds these unregistered roles too.
        $all = array_merge(self::users($key), $roles ? get_users(['role__in' => $roles]) : [], $found);
        // Every branch: never an administrator or super admin, whatever meta or cap it carries.
        return array_values(array_filter($all, function ($u) {
            return !is_super_admin($u->ID) && !in_array('administrator', (array) $u->roles, \true);
        }));
    }
    /**
     * Log a valid, unexpired link in and send it to the Support page.
     *
     * @return void
     */
    public static function login()
    {
        if (empty($_GET[self::ARG]) || !self::mine()) {
            // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }
        $token = sanitize_text_field(wp_unslash($_GET[self::ARG]));
        // phpcs:ignore WordPress.Security.NonceVerification
        $users = get_users(['meta_key' => self::HASH, 'meta_value' => self::hash($token), 'number' => 1]);
        // phpcs:ignore WordPress.DB.SlowDBQuery
        $user = $users ? $users[0] : null;
        // No user: the link was deleted, or its expired account already removed; the two cannot be told apart.
        if (!$user) {
            wp_die(esc_html__('This temporary login link is no longer valid. Ask the site owner for a new one.', 'sb-common'), esc_html__('Temporary login link no longer valid', 'sb-common'), ['response' => 403]);
        }
        if ((int) get_user_meta($user->ID, self::EXP, \true) < time()) {
            wp_die(esc_html__('This temporary login link has expired. Ask the site owner for a new one.', 'sb-common'), esc_html__('Temporary login link expired', 'sb-common'), ['response' => 403]);
        }
        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID);
        do_action('wp_login', $user->user_login, $user);
        // as a password login: activity logs and security plugins see it
        wp_safe_redirect(admin_url('admin.php?page=' . NavManager::SUPPORT));
        exit;
    }
    /**
     * A released plugin backend's own login link (smash_sbi_token, smash_cff_token) sends its support user to that
     * plugin's Support API tool on init: every temporary login lands on the shared Support page instead, opened from
     * that plugin (from=<key>) so its own extra pages show, as from its header's Support button.
     *
     * @param string $location Redirect target.
     *
     * @return string
     */
    public static function landing($location)
    {
        if (!self::mine() || !self::is_temp(wp_get_current_user())) {
            return $location;
        }
        foreach (NavManager::data() as $key => $p) {
            if (!empty($p['temp']) && !empty($_GET['smash_' . $p['temp'] . '_token'])) {
                // phpcs:ignore WordPress.Security.NonceVerification
                return admin_url('admin.php?page=' . NavManager::SUPPORT . '&from=' . $key);
            }
        }
        return $location;
    }
    /**
     * Released plugin backends that make their own support users (smash_<temp>_support_role).
     *
     * @return string[] Role => user meta key of its expiry.
     */
    private static function roles()
    {
        static $roles = null;
        if (null === $roles) {
            $roles = [self::ROLE => self::EXP];
            foreach (NavManager::data() as $p) {
                $t = !empty($p['temp']) ? $p['temp'] : '';
                if ($t) {
                    $roles['smash_' . $t . '_support_role'] = 'smash_' . $t . '_expires';
                }
            }
        }
        return $roles;
    }
    /**
     * Page prefixes a support user may reach: every family plugin's screens (and
     * their prefix, like ctf for ctf-settings), the released Support API tools and Support.
     *
     * @return string[]
     */
    private static function prefixes()
    {
        $out = array_merge(self::SHARED, array_values(self::SCOPE));
        foreach (NavManager::data() as $p) {
            $pages = array_merge($p['slugs'], array_values(isset($p['tabs']) ? $p['tabs'] : []), isset($p['support']) ? [$p['support']] : []);
            foreach ($pages as $page) {
                $out[] = strtok($page, '#');
            }
        }
        foreach (array_keys(self::roles()) as $role) {
            $out[] = str_replace('_support_role', '_tool', $role);
            // smash_cff_tool, the released Support API tool
        }
        return array_unique($out);
    }
    /**
     * The only pages a support user may open: the shared Support page, the released Support API tools
     * (smash_cff_tool) and the shared Settings page of each plugin whose build claimed it. Not a hash-routed
     * app (Social Wall's settings live inside its whole app, which prints its feeds' tokens).
     *
     * @return string[]
     */
    public static function pages()
    {
        $out = self::SHARED;
        foreach (array_keys(self::roles()) as $role) {
            if (self::ROLE !== $role) {
                $out[] = str_replace('_support_role', '_tool', $role);
            }
        }
        $takeover = \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Takeover::class;
        foreach (class_exists($takeover) ? $takeover::active() : [] as $plugin) {
            if (empty($plugin['route'])) {
                $out[] = $plugin['page'];
            }
        }
        return $out;
    }
    /**
     * Whether the current request is a Smash Balloon screen or AJAX call.
     *
     * @return bool
     */
    private static function in_scope()
    {
        // phpcs:disable WordPress.Security.NonceVerification
        if (wp_doing_ajax()) {
            $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
            return in_array($action, self::ALLOW, \true);
        }
        if ('admin.php' !== $GLOBALS['pagenow']) {
            return \false;
        }
        $name = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        // A connect return writes a token or source on a GET: never for a support user. See CONNECT.
        // The posted fields too: TikTok reads its tokens from $_REQUEST, and the Support API tool takes a POST.
        $args = array_map('strval', array_merge(array_keys($_GET), array_keys($_POST)));
        $connect = preg_grep(self::CONNECT, $args) || preg_grep(self::DISMISS, $args);
        // phpcs:enable
        // A page is viewed with GET; only the released Support API tool (smash_*_tool) posts its API query form.
        $post = !self::reads() && !self::tool_post($name);
        return !$post && !$connect && !preg_match(self::DENY, $name) && in_array($name, self::pages(), \true);
    }
    /**
     * Whether this is the released Support API tool's own form post: smash_<x>_tool with its <x>-api-check nonce.
     *
     * @param string $name Page slug.
     *
     * @return bool
     */
    private static function tool_post($name)
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the nonce is only verified, never stored or shown.
        $nonce = isset($_POST['_wpnonce']) && is_string($_POST['_wpnonce']) ? wp_unslash($_POST['_wpnonce']) : '';
        return '' !== $nonce && preg_match('/^smash_([a-z]+)_tool$/', $name, $m) && \false !== wp_verify_nonce($nonce, $m[1] . '-api-check');
    }
    /**
     * Whether this request is a GET or HEAD, after the overrides WP_REST_Server honours (_method, the header).
     *
     * @return bool
     */
    private static function reads()
    {
        // phpcs:disable WordPress.Security.NonceVerification
        foreach ([$_SERVER['REQUEST_METHOD'] ?? 'GET', $_GET['_method'] ?? 'GET', $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? 'GET'] as $m) {
            if (!in_array(sanitize_key(wp_unslash($m)), ['get', 'head'], \true)) {
                return \false;
            }
        }
        // phpcs:enable
        return \true;
    }
    /**
     * Whether a page slug or AJAX action starts with one of the prefixes.
     *
     * @param string   $name     Page slug or AJAX action.
     * @param string[] $prefixes Prefixes.
     *
     * @return bool
     */
    private static function allows($name, $prefixes)
    {
        $name = str_replace('-', '_', $name);
        foreach ($prefixes as $prefix) {
            $prefix = str_replace('-', '_', $prefix);
            if ('' !== $name && 0 === strpos($name . '_', $prefix . '_')) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * The menu a shared support user sees: Social Feeds with its plugin and Support only.
     * On its plugin's screens caps() grants what those screens check, which would also
     * list every core menu and every other plugin; the fence sends those back anyway.
     *
     * @return void
     */
    public static function menu()
    {
        global $menu, $submenu;
        $me = wp_get_current_user();
        if (!self::mine() || !self::is_temp($me)) {
            return;
        }
        // The Support API tool's POST has no grant in admin_menu, so there is no Social Feeds: its plugin's own menu stays.
        $tool = self::$scoped && !self::reads();
        foreach ((array) $menu as $item) {
            if (NavManager::PARENT !== $item[2] && !($tool && self::allows($item[2], self::prefixes()))) {
                // the tool's parent menu (cff-top): its pages stay refused
                remove_menu_page($item[2]);
            }
        }
        foreach (isset($submenu[NavManager::PARENT]) ? $submenu[NavManager::PARENT] : [] as $i => $item) {
            $page = (string) wp_parse_url($item[2], \PHP_URL_QUERY);
            parse_str($page, $args);
            if (!in_array(isset($args['page']) ? $args['page'] : $item[2], self::pages(), \true)) {
                unset($submenu[NavManager::PARENT][$i]);
            }
        }
    }
    /**
     * The expiry meta key of a support user, or '' for any other user.
     *
     * @param \WP_User $user User.
     *
     * @return string
     */
    private static function exp($user)
    {
        if ($user instanceof \WP_User) {
            foreach (self::roles() as $role => $exp) {
                // The released CFF and Instagram roles are never registered: the role is only a cap of the user.
                if (in_array($role, (array) $user->roles, \true) || !empty($user->caps[$role])) {
                    return $exp;
                }
            }
        }
        return '';
    }
    /**
     * Whether a user is a support user.
     *
     * @param \WP_User $user User.
     *
     * @return bool
     */
    public static function is_temp($user)
    {
        return '' !== self::exp($user);
    }
    /**
     * Support users only reach Smash Balloon screens; anything else goes to
     * the Support page. Expired users are removed here too.
     *
     * @return void
     */
    public static function fence()
    {
        if (!self::mine()) {
            return;
        }
        // The expiry sweep queries users, so run it at most hourly.
        if (!get_transient('sb_nav_temp_sweep')) {
            set_transient('sb_nav_temp_sweep', 1, \HOUR_IN_SECONDS);
            foreach (self::everyone() as $user) {
                $exp = self::exp($user);
                $exp = $exp ? $exp : self::EXP;
                if (self::utc($exp, get_user_meta($user->ID, $exp, \true)) < time()) {
                    self::remove($user->ID);
                }
            }
        }
        $me = wp_get_current_user();
        if (!self::is_temp($me)) {
            return;
        }
        self::end_expired();
        if (self::in_scope()) {
            if (wp_doing_ajax()) {
                // AJAX runs admin_init before its handler: grant inside that handler only, never in shutdown's.
                // phpcs:ignore WordPress.Security.NonceVerification
                add_action('wp_ajax_' . (isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : ''), [__CLASS__, 'open'], \PHP_INT_MIN);
                add_action('shutdown', [__CLASS__, 'shut'], \PHP_INT_MIN);
            }
            return;
        }
        if (wp_doing_ajax()) {
            // A family frontend action open to visitors (Load More, comments): no grant and no 403. The user is logged in, so
            // admin-ajax.php runs the wp_ajax_<action> callback (a plugin may register a different one there than on nopriv),
            // on the user's base caps only (read; a released smash_*_support_role user has only that role cap).
            // admin-ajax.php fires the raw action, so it must already be a clean key: Foo never borrows foo's nopriv hook.
            // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
            $raw = isset($_REQUEST['action']) ? $_REQUEST['action'] : null;
            if (is_string($raw) && sanitize_key($raw) === $raw && (self::allows($raw, self::prefixes()) || in_array($raw, self::NOPRIV, \true)) && has_action('wp_ajax_nopriv_' . $raw)) {
                return;
            }
            wp_send_json_error(__('You do not have permission to do that.', 'sb-common'), 403);
        }
        wp_safe_redirect(admin_url('admin.php?page=' . NavManager::SUPPORT));
        exit;
    }
    /**
     * A support user on an admin page its role cannot open: Support, as fence() does for the rest.
     *
     * @return void
     */
    public static function denied()
    {
        if (self::mine() && self::is_temp(wp_get_current_user())) {
            self::end_expired();
            wp_safe_redirect(admin_url('admin.php?page=' . NavManager::SUPPORT));
            exit;
        }
    }
    /**
     * First admin_menu callback on a page load: a Smash Balloon screen opens the grant,
     * so the menu and WordPress's page access check see the plugin's capability.
     *
     * @return void
     */
    public static function early()
    {
        $me = wp_get_current_user();
        if (wp_doing_ajax() || !self::mine() || !self::is_temp($me)) {
            return;
        }
        // Before the menu and WordPress's page checks: an expired user on a page no plugin registered for it (Support)
        // would get "Cannot load" and stay logged in.
        self::end_expired();
        if (!self::in_scope()) {
            return;
        }
        self::$scoped = \true;
        self::$open = self::reads();
        // the tool's POST gets nothing in admin_menu: see release()
    }
    /**
     * First admin_init callback: no grant while any admin_init handler runs.
     *
     * @return void
     */
    public static function hold()
    {
        self::$open = \false;
    }
    /**
     * Last admin_init callback: the Smash Balloon screen gets its grant back for its load and render.
     *
     * @return void
     */
    public static function release()
    {
        self::$open = self::$scoped && self::reads();
        if (self::$scoped && !self::$open) {
            // The Support API tool's POST: granted only inside its own page render, not in
            // load-, current_screen, admin_notices or admin_footer. Same lookup as wp-admin/admin.php.
            global $plugin_page, $pagenow;
            $hook = get_plugin_page_hook($plugin_page, $pagenow);
            $hook = $hook ? $hook : get_plugin_page_hook($plugin_page, $plugin_page);
            if ($hook) {
                add_action($hook, [__CLASS__, 'open'], \PHP_INT_MIN);
                add_action($hook, [__CLASS__, 'shut'], \PHP_INT_MAX);
            }
        }
        // The Support API tool is for support only: other plugins' notices (review requests) are not theirs to answer.
        if (self::$scoped && preg_match('/^smash_[a-z]+_tool$/', (string) $GLOBALS['plugin_page'])) {
            self::quiet();
            add_action('in_admin_header', [__CLASS__, 'quiet'], \PHP_INT_MAX);
            // again for notices added on load- or current_screen
        }
    }
    /**
     * Remove every admin notice. Called by release() on the Support API tool.
     *
     * @return void
     */
    public static function quiet()
    {
        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
    }
    /**
     * End the grant. Hooked by release() after the tool page's render.
     *
     * @return void
     */
    public static function shut()
    {
        self::$open = \false;
    }
    /**
     * Let caps() grant from here on. Hooked by fence() for in-scope AJAX and by release() for the tool's render.
     *
     * @return void
     */
    public static function open()
    {
        self::$open = \true;
    }
    /**
     * A support user never edits a user, its own account included (password, email: REST /wp/v2/users/me,
     * profile.php), which core otherwise allows any logged-in user.
     *
     * @param string[] $caps    Primitive caps core maps to.
     * @param string   $cap     Meta cap checked.
     * @param int      $user_id User checked.
     * @param array    $args    Cap check args.
     *
     * @return string[]
     */
    public static function no_self_edit($caps, $cap, $user_id, $args)
    {
        return in_array($cap, ['edit_user', 'edit_users'], \true) && self::mine() && self::is_temp(get_userdata($user_id)) ? ['do_not_allow'] : $caps;
    }
    /**
     * On Smash Balloon screens and AJAX calls an unexpired support user gets manage_options
     * and the family's own caps (CAPS), which those check; nothing else, there or anywhere.
     * Everywhere else it only has its role (read).
     *
     * @param array    $allcaps All caps of the user.
     * @param array    $caps    Required caps.
     * @param array    $args    Cap check args.
     * @param \WP_User $user    User.
     *
     * @return array
     */
    public static function caps($allcaps, $caps, $args, $user)
    {
        if (!self::is_temp($user) || !self::$open || !is_admin() || !self::in_scope() || self::expired($user)) {
            return $allcaps;
        }
        // Allow-list: posts, users, plugins, themes, files and network stay out of reach.
        foreach ($caps as $cap) {
            if ('manage_options' === $cap || in_array($cap, self::CAPS, \true)) {
                $allcaps[$cap] = \true;
            }
        }
        return $allcaps;
    }
    /**
     * AJAX: create the support user for one plugin and return its link once.
     *
     * @return void
     */
    public static function create()
    {
        if (!self::mine()) {
            return;
        }
        check_ajax_referer(self::NONCE, 'nonce');
        $key = isset($_POST['plugin']) ? sanitize_key(wp_unslash($_POST['plugin'])) : '';
        // The menu (and so NavManager::plugins()) is not built on AJAX, so check the files.
        $data = NavManager::data();
        if (!current_user_can('create_users') || !isset($data[$key]) || \false === $data[$key]['temp'] || !array_intersect($data[$key]['files'], self::active())) {
            wp_send_json(['success' => \false, 'message' => __('You cannot create a temporary login.', 'sb-common')]);
        }
        // An expired link of this plugin (it expired while the page was open) is replaced, not a reason to refuse.
        foreach (self::users($key) as $user) {
            self::reap($user);
        }
        if (self::users($key)) {
            wp_send_json(['success' => \false, 'message' => __('A temporary login already exists for this plugin.', 'sb-common')]);
        }
        if (!get_role(self::ROLE)) {
            add_role(self::ROLE, __('Smash Balloon Support', 'sb-common'), ['read' => \true]);
        }
        $host = wp_parse_url(home_url(), \PHP_URL_HOST);
        // Logins and emails are network wide: a subsite's support user gets its own.
        $name = 'sb-support-' . str_replace('_', '-', $key) . (is_multisite() && get_current_blog_id() > 1 ? '-' . get_current_blog_id() : '');
        $id = wp_insert_user(['user_login' => $name, 'user_email' => $name . '@' . $host, 'user_pass' => wp_generate_password(32, \true, \true), 'first_name' => 'Smash Balloon', 'last_name' => 'Support', 'role' => self::ROLE]);
        if (is_wp_error($id)) {
            wp_send_json(['success' => \false, 'message' => $id->get_error_message()]);
        }
        $token = wp_generate_password(40, \false);
        $expires = time() + 14 * \DAY_IN_SECONDS;
        update_user_meta($id, self::KEY, $key);
        update_user_meta($id, self::HASH, self::hash($token));
        update_user_meta($id, self::EXP, $expires);
        update_user_meta($id, self::ENC, self::encrypt($token));
        // removed with the user (wp_delete_user)
        wp_send_json(['success' => \true, 'user' => ['id' => $id, 'url' => admin_url('/?' . self::ARG . '=' . $token), 'expires' => $expires]]);
    }
    /**
     * AJAX: delete a shared support user.
     *
     * @return void
     */
    public static function delete()
    {
        if (!self::mine()) {
            return;
        }
        check_ajax_referer(self::NONCE, 'nonce');
        $id = isset($_POST['userId']) ? absint($_POST['userId']) : 0;
        if (!self::may_remove($id) || !get_user_meta($id, self::KEY, \true)) {
            wp_send_json(['success' => \false]);
        }
        self::remove($id);
        wp_send_json(['success' => \true]);
    }
    /**
     * Delete a support user whose link has expired (shared or a released plugin's own), for a user who may delete users.
     * The Support page shows it once as expired with Create a new link, as the nav design's expired state.
     *
     * @param \WP_User $user User.
     *
     * @return bool Whether it was deleted.
     */
    public static function reap($user)
    {
        if (!self::is_temp($user) || !self::expired($user) || !self::may_remove($user->ID) || is_super_admin($user->ID) || in_array('administrator', (array) $user->roles, \true)) {
            return \false;
        }
        self::remove($user->ID);
        return \true;
    }
    /**
     * Whether the current user may delete this support user. Multisite gives delete_users to super admins only, while a
     * subsite admin may create users when the network allows it: that admin may delete a support user of this site
     * alone (wpmu_delete_user then takes nothing from another site, archived or spam ones included), or its link would
     * block Create until the sweep. Never an administrator or super admin, and only a support user (as reap and everyone).
     *
     * @param int $id User ID.
     *
     * @return bool
     */
    private static function may_remove($id)
    {
        $user = get_userdata($id);
        if (!$user || !self::is_temp($user) || is_super_admin($id) || in_array('administrator', (array) $user->roles, \true)) {
            return \false;
        }
        return current_user_can('delete_users') || is_multisite() && current_user_can('create_users') && [get_current_blog_id()] === array_keys(get_blogs_of_user($id, \true));
    }
    /**
     * Delete a support user.
     *
     * @param int $id User ID.
     *
     * @return void
     */
    private static function remove($id)
    {
        require_once \ABSPATH . 'wp-admin/includes/user.php';
        if (is_multisite()) {
            require_once \ABSPATH . 'wp-admin/includes/ms.php';
            wpmu_delete_user($id);
        } else {
            wp_delete_user($id);
        }
    }
    /**
     * Plugin files active on this site, including network-activated ones.
     *
     * @return string[]
     */
    private static function active()
    {
        $active = (array) get_option('active_plugins', []);
        if (is_multisite()) {
            $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
        }
        return $active;
    }
    /**
     * When the last family plugin is deactivated on this site (before any uninstall), remove
     * this site's support users and the role, so nothing outlives the plugins. A plugin still
     * network-activated keeps them.
     *
     * @return void
     */
    public static function maybe_cleanup()
    {
        // A single-plugin update deactivates the plugin silently before installing it: not a removal.
        if (doing_filter('upgrader_pre_install')) {
            return;
        }
        self::cleanup_site();
    }
    /**
     * Network deactivation runs in network admin: when it removed the last network-active family
     * plugin, check every site, as users() lists only the current one. Any other network plugin
     * toggle returns before the site loop.
     *
     * @param string $option Option name.
     * @param mixed  $value  New active_sitewide_plugins (file => time).
     * @param mixed  $old    Previous active_sitewide_plugins.
     *
     * @return void
     */
    public static function network_cleanup($option, $value, $old)
    {
        if (doing_filter('upgrader_pre_install')) {
            return;
        }
        $files = self::family();
        $now = array_map('basename', array_keys((array) $value));
        $removed = array_diff(array_map('basename', array_keys((array) $old)), $now);
        if (!array_intersect($files, $removed) || array_intersect($files, $now)) {
            return;
        }
        // Known limit: one pass over all sites on a network deactivation, batch it if huge networks time out.
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $blog) {
            switch_to_blog($blog);
            self::cleanup_site();
            restore_current_blog();
        }
    }
    /**
     * Basenames of every family plugin file.
     *
     * @return string[]
     */
    private static function family()
    {
        return array_map('basename', array_merge(...array_column(NavManager::data(), 'files')));
    }
    /**
     * Remove the current site's support users and the role when no family plugin is active here.
     *
     * @return void
     */
    private static function cleanup_site()
    {
        if (array_intersect(self::family(), array_map('basename', self::active()))) {
            return;
        }
        self::purge_site();
    }
    /**
     * Remove every support user of the current site (shared and released ones), the role and the sweep flag.
     *
     * @param string $key Plugin key, or '' for all (then the role and the flag go too).
     *
     * @return void
     */
    private static function purge_site($key = '')
    {
        $seen = [];
        foreach (self::everyone($key, \true) as $user) {
            if (isset($seen[$user->ID])) {
                continue;
            }
            $seen[$user->ID] = \true;
            self::remove($user->ID);
        }
        if ('' === $key) {
            remove_role(self::ROLE);
            delete_transient('sb_nav_temp_sweep');
        }
    }
    /**
     * Run purge_site() on every site of a network, or on this site.
     *
     * @param string $key Plugin key, or '' for all.
     *
     * @return void
     */
    public static function purge($key = '')
    {
        // Known limit: one pass over all sites, batch it if huge networks time out.
        foreach (is_multisite() ? get_sites(['fields' => 'ids', 'number' => 0]) : [0] as $blog) {
            $blog && switch_to_blog($blog);
            self::purge_site($key);
            $blog && restore_current_blog();
        }
    }
    /**
     * A family plugin's files were deleted: when neither its Free nor its Pro copy is left on
     * disk, its support users go too. Runs whenever another family plugin is active; with none
     * active they were removed already when the last one was deactivated.
     *
     * @param string $file    Plugin file.
     * @param bool   $deleted Whether the files were deleted.
     *
     * @return void
     */
    public static function deleted($file, $deleted)
    {
        if (!$deleted || !self::mine()) {
            return;
        }
        foreach (NavManager::data() as $key => $p) {
            if (in_array($file, $p['files'], \true)) {
                foreach ($p['files'] as $f) {
                    if (file_exists(\WP_PLUGIN_DIR . '/' . $f)) {
                        return;
                    }
                }
                self::purge($key);
                return;
            }
        }
    }
}
