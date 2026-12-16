<?php

/**
 * ConsentAssets — enqueues the modal CSS/JS and renders the modal template
 * in admin_footer for any registered active plugin's screens.
 *
 * Screen scope: any admin page where at least one registered plugin is
 * active. A consumer plugin's init([]) call is the explicit opt-in. The
 * modal itself only `data-active`s itself if `showRepromptModal` is true,
 * so over-broad eligibility is harmless — render it everywhere, gate the
 * actual display via the localized config.
 *
 * @package Smashballoon\Framework\Packages\Consent
 */
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Consent;

if (!defined('ABSPATH')) {
    exit;
}
class ConsentAssets
{
    const ASSET_HANDLE = 'sbc-consent';
    const ASSET_VERSION = '1.0.12';
    /**
     * @var bool
     */
    private static $registered = \false;
    /**
     * Idempotent registration. Safe to call from multiple bootstraps.
     */
    public static function register()
    {
        if (self::$registered) {
            return;
        }
        self::$registered = \true;
        // Every active plugin ships its own copy of this class: remember the newest, which alone prints the template.
        if (empty($GLOBALS['sbc_consent_template_version']) || version_compare(self::ASSET_VERSION, $GLOBALS['sbc_consent_template_version'], '>')) {
            $GLOBALS['sbc_consent_template_version'] = self::ASSET_VERSION;
        }
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue'));
        add_action('admin_footer', array(__CLASS__, 'render_modal_template'));
    }
    /**
     * Compute the URL for an asset under the package directory. The package
     * lives under `vendor/smashballoon/framework/Packages/Consent/` in each
     * consumer plugin — so we map __DIR__ back to a public URL via the
     * abspath-relative trick.
     *
     * @param string $relative_path  e.g. 'assets/css/consent.css'
     * @return string
     */
    private static function asset_url($relative_path)
    {
        $abspath = wp_normalize_path(\ABSPATH);
        $dir = wp_normalize_path(__DIR__);
        if (strpos($dir, $abspath) === 0) {
            $relative = ltrim(substr($dir, strlen($abspath)), '/');
            return site_url('/' . $relative . '/' . ltrim($relative_path, '/'));
        }
        // Fallback: plugins_url against the consuming plugin's vendor copy.
        // This works when the package is loaded from inside a plugin's
        // vendor/ directory (the typical case).
        return plugins_url(ltrim($relative_path, '/'), __FILE__);
    }
    /**
     * Enqueue CSS + JS and localize the sbcConsent global.
     */
    public static function enqueue()
    {
        if (!ConsentManager::has_active_instance()) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }
        // Every active Smash Balloon plugin ships its own copy of this package
        // and the first one to enqueue owns the shared handle. Replace an older
        // copy's assets so the newest JS and CSS run whatever the load order.
        $script = wp_scripts()->query(self::ASSET_HANDLE);
        if (\false !== $script && \true === version_compare((string) $script->ver, (string) self::ASSET_VERSION, '<')) {
            wp_deregister_script(self::ASSET_HANDLE);
        }
        $style = wp_styles()->query(self::ASSET_HANDLE);
        if (\false !== $style && \true === version_compare((string) $style->ver, (string) self::ASSET_VERSION, '<')) {
            wp_deregister_style(self::ASSET_HANDLE);
        }
        wp_enqueue_style(self::ASSET_HANDLE, self::asset_url('assets/css/consent.css'), array(), self::ASSET_VERSION);
        wp_enqueue_script(self::ASSET_HANDLE, self::asset_url('assets/js/consent.js'), array(), self::ASSET_VERSION, \true);
        $show_modal = self::should_show_reprompt_modal();
        // Localize on the first registered slug (consent is shared, so any
        // slug is fine for the diagnostic field).
        $slugs = ConsentManager::get_registered_slugs();
        $plugin_slug = !empty($slugs) ? reset($slugs) : '';
        wp_localize_script(self::ASSET_HANDLE, 'sbcConsent', array(
            // Relative, like core's own ajaxurl, so the save stays same-origin
            // (cookies sent, no CORS) when wp-admin is opened on a host other
            // than siteurl, e.g. www vs non-www.
            'ajaxUrl' => admin_url('admin-ajax.php', 'relative'),
            'fallbackUrl' => admin_url('index.php', 'relative'),
            'nonce' => wp_create_nonce(ConsentManager::NONCE_ACTION),
            'showRepromptModal' => $show_modal,
            // Lets the JS drop a stale pending Skip once nothing is pending.
            'consentResolved' => ConsentManager::is_modal_dismissed() || ConsentManager::is_dsc_enabled(),
            // Consent is on only from the legacy opt-in migration, so a Skip
            // still pending in this browser is sent, not dropped (SMASH-2686).
            'consentMigrated' => ConsentManager::is_consent_migrated(),
            'plugin_slug' => $plugin_slug,
            'restRoot' => esc_url_raw(rest_url('sbc/v1/')),
            'restNonce' => wp_create_nonce('wp_rest'),
            'isPro' => ConsentManager::is_pro(),
        ));
    }
    /**
     * The re-prompt modal targets EXISTING users who upgraded into the
     * consent feature: never opted in (DSC=off), and never explicitly
     * dismissed the prompt.
     *
     * @return bool
     */
    public static function should_show_reprompt_modal()
    {
        if (ConsentManager::is_pro()) {
            return \false;
        }
        if (ConsentManager::is_modal_dismissed()) {
            return \false;
        }
        if (ConsentManager::is_dsc_enabled()) {
            return \false;
        }
        // The shared Settings page carries the same data sharing switch (Privacy & Data), so a modal
        // over it would only block the page the user opened to change it.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ('' !== $page && class_exists(\Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Takeover::class) && in_array($page, array_column(\Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Takeover::active(), 'page'), \true)) {
            return \false;
        }
        // A plugin's own gate (show_reprompt_modal) decides here; screens that must never show it
        // (the shared Support page, an open nav dialog) answer the second filter, which no gate overrides.
        return apply_filters('sbc_consent_show_reprompt_modal', \true) && apply_filters('sbc_consent_reprompt_allowed', \true);
    }
    /**
     * admin_footer renderer for the re-prompt modal template. Always
     * outputs the markup with `data-active="false"` so the JS can show
     * it on demand without a second DOM round-trip.
     */
    public static function render_modal_template()
    {
        if (!ConsentManager::has_active_instance()) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }
        // Pro builds skip the reprompt modal entirely (per plan step 3).
        if (ConsentManager::is_pro()) {
            return;
        }
        // One modal per page, from the newest copy (the JS and CSS are already deduplicated by handle).
        if (self::ASSET_VERSION !== $GLOBALS['sbc_consent_template_version'] || did_action('sbc_consent_template_rendered')) {
            return;
        }
        do_action('sbc_consent_template_rendered');
        $template = __DIR__ . '/templates/consent-reprompt-popup.php';
        if (is_readable($template)) {
            include $template;
        }
    }
}
