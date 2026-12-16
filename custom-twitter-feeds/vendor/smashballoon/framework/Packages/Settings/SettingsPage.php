<?php

/**
 * Settings Page - the shared SBR-83 settings layout for one plugin.
 *
 * The plugin keeps its own menu entry, option keys and AJAX actions. Its map in
 * `maps/<plugin>.php` lists tabs, cards, rows and controls, and every control
 * that stores a value points at the option (and array key) the plugin already
 * saves. Saving only writes registered values that changed, so everything else
 * stored in those options stays byte-identical.
 *
 * @package Settings
 */
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings;

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Renders and saves one plugin's settings page.
 */
class SettingsPage
{
    /**
     * Save result held back by ajax_legacy_save(): null when saving normally.
     *
     * @var array|null
     */
    private $deferred = null;
    /**
     * What a masked control shows instead of a stored secret.
     */
    const MASK = '••••••••••••••••••••';
    /** Option prefix of the one-level backup a Deprecated card reset keeps, per plugin. */
    const BACKUP = 'sbc_deprecated_backup_';
    /**
     * The fixed tab set from the SBR-83 spec, in order. A map lists only the tabs it has.
     */
    const TABS = ['general' => 'General & Account', 'privacy' => 'Privacy & Data', 'performance' => 'Performance', 'customization' => 'Customization', 'advanced' => 'Advanced'];
    /**
     * Configuration.
     *
     * @var array
     */
    private $config;
    /**
     * Feeds table (without prefix) for the export handler.
     *
     * @var string
     */
    private $feeds_table = '';
    /**
     * Resolved map (tabs, cards, rows), built on first use.
     *
     * @var array|null
     */
    private $map;
    /**
     * Text domain untranslated sb-common strings fall back to (fallback_domain()).
     *
     * @var string|null
     */
    private static $domain = null;
    /**
     * Constructor.
     *
     * @param array $config {
     *     @type string $plugin     Map id: instagram, facebook, x, youtube, tiktok, reviews, social-wall.
     *     @type bool   $pro        True on the Pro build.
     *     @type string $capability Capability needed to save. Default `manage_options`.
     *     @type string $version    Asset version for cache busting.
     *     @type array  $map        Optional plugin map override (tests), otherwise maps/<plugin>.php.
     *     @type array  $schema     Optional schema override (tests), otherwise schema-data.php.
     *     @type string $asset_url  Optional assets URL override.
     *     @type string $domain     The plugin's text domain: sb-common strings it has no translation for fall back to it.
     * }
     */
    public function __construct(array $config)
    {
        $this->config = array_merge(['pro' => \false, 'capability' => 'manage_options', 'version' => ''], $config);
        if (!empty($this->config['domain'])) {
            self::fallback_domain($this->config['domain']);
        }
    }
    /**
     * Strings are written for the 'sb-common' domain, which no plugin ships a translation for yet.
     * Until one exists, an untranslated sb-common string takes the plugin's own translation: the old
     * settings screens used the plugin domain, so their unchanged strings keep their .po entries.
     *
     * @param string $domain Plugin text domain.
     * @return void
     */
    private static function fallback_domain($domain)
    {
        if (null === self::$domain) {
            add_filter('gettext_sb-common', function ($translation, $text) {
                return $translation === $text ? translate($text, self::$domain) : $translation;
                // phpcs:ignore WordPress.WP.I18n -- looks up a string extracted under sb-common.
            }, 10, 2);
            add_filter('ngettext_sb-common', function ($translation, $single, $plural, $number) {
                return $translation === (1 === (int) $number ? $single : $plural) ? _n($single, $plural, $number, self::$domain) : $translation;
                // phpcs:ignore WordPress.WP.I18n -- as above.
            }, 10, 4);
        }
        self::$domain = $domain;
    }
    /**
     * Register the save endpoint. Cheap: one add_action, the map loads only when used.
     *
     * @return void
     */
    public function register()
    {
        add_action('wp_ajax_sb_settings_save_' . $this->config['plugin'], [$this, 'ajax_save']);
        add_action('wp_ajax_sb_settings_export_' . $this->config['plugin'], [$this, 'ajax_export']);
        add_action('wp_ajax_sb_settings_deprecated_' . $this->config['plugin'], [$this, 'ajax_deprecated']);
        add_action('wp_ajax_sb_settings_license_' . $this->config['plugin'], [$this, 'ajax_license']);
        add_action('wp_ajax_sb_settings_renew_' . $this->config['plugin'], [$this, 'ajax_renew']);
        if ('x' === $this->config['plugin']) {
            // Remove app (and the released Disconnect, which also empties them) runs the plugin's own handler: once it
            // has stored ctf_options without the app keys, the Deprecated backup drops its copy, so Restore can't bring them back.
            add_action('wp_ajax_ctf_feed_saver_manager_delete_account', function () {
                add_action('update_option_ctf_options', [__CLASS__, 'drop_x_app_backup'], 10, 2);
            }, 0);
        }
        $legacy = $this->map_file();
        foreach (isset($legacy['legacy']['save']) ? array_keys($legacy['legacy']['save']) : [] as $action) {
            if (!has_action('wp_ajax_' . $action)) {
                add_action('wp_ajax_' . $action, function () use ($action) {
                    $this->ajax_legacy_save($action);
                });
                // the old page's save action, for third-party callers
            }
        }
    }
    /**
     * The map file as written, before plan gating.
     *
     * @return array
     */
    private function map_file()
    {
        return isset($this->config['map']) ? $this->config['map'] : require __DIR__ . '/maps/' . basename($this->config['plugin']) . '.php';
    }
    /**
     * The old settings page's save action, kept as an alias onto save(). Same nonce action and field as
     * the old handler, the plugin's own capability. The map lists, per action, where the old payload sits
     * (`root`: a JSON param, or the plain POST), which options it wrote (`stored`: posted keys are those
     * options' stored keys and values), and `fields`: old payload paths (dotted) mapped to a field id,
     * whose values are UI values (on/off as the old screen showed them). `prefix` maps a path prefix to
     * an option for stored keys. `raw` writes paths that have no control (deprecated or moved settings)
     * straight to their stored key, `consent` forwards the old Debug tab toggles, and `response` adds
     * the data the old handler answered with. Keys that match nothing are listed in `skipped` and not saved.
     *
     * @param string $action Old AJAX action.
     * @return void
     */
    public function ajax_legacy_save($action)
    {
        $map = $this->map();
        $file = $this->map_file();
        $spec = $file['legacy']['save'][$action] + ['root' => null, 'fields' => [], 'stored' => [], 'prefix' => [], 'raw' => [], 'response' => []];
        $nonce = $map['nonce']['field'];
        check_ajax_referer($map['nonce']['action'], $nonce);
        if (!current_user_can($this->config['capability'])) {
            wp_send_json_error();
        }
        if ($spec['root']) {
            $raw = isset($_POST[$spec['root']]) ? wp_unslash($_POST[$spec['root']]) : null;
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized in save().
            $payload = is_string($raw) ? json_decode($raw, \true) : $raw;
            if (!is_array($payload)) {
                wp_send_json_error();
            }
        } else {
            $payload = wp_unslash($_POST);
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized in save().
            unset($payload['action'], $payload[$nonce]);
        }
        $paths = [];
        $flat = function ($node, $at) use (&$flat, &$paths) {
            foreach ((array) $node as $k => $v) {
                $path = '' === $at ? (string) $k : $at . '.' . $k;
                if (is_array($v) && $v && array_keys($v) !== range(0, count($v) - 1)) {
                    $flat($v, $path);
                    // an object: walk it; a list stays one value
                } else {
                    $paths[$path] = $v;
                }
            }
        };
        $flat($payload, '');
        // `absent_off`: paths the released handler read as off when the page did not post them (`! empty()` on a missing key).
        foreach (isset($spec['absent_off']) ? (array) $spec['absent_off'] : [] as $path) {
            if (!array_key_exists($path, $paths)) {
                $paths[$path] = \false;
            }
        }
        // Keys only the plugin itself writes: a posted copy (a stale page) never reaches the option, as the old handler dropped them.
        foreach (isset($spec['server_owned']) ? (array) $spec['server_owned'] : [] as $owned) {
            foreach (array_keys($paths) as $path) {
                if ($path === $owned || 0 === strpos($path, $owned . '.')) {
                    unset($paths[$path]);
                }
            }
        }
        // MCP write access (reconcile_ai_write_toggle in each plugin): a page posts the whole model it loaded, so ON is
        // taken only from a page that loaded it OFF; otherwise the stored value stays. OFF is always taken. The
        // *_loaded marker itself is never stored.
        // `ai_reconcile` => false: the released handler of this edition took the posted value as is (Instagram Pro).
        foreach (isset($spec['ai_reconcile']) && !$spec['ai_reconcile'] ? [] : array_keys($paths) as $path) {
            if (!preg_match('/ai_write_enabled$/', $path)) {
                continue;
            }
            $loaded = array_key_exists($path . '_loaded', $paths) ? filter_var($paths[$path . '_loaded'], \FILTER_VALIDATE_BOOLEAN) : null;
            if (filter_var($paths[$path], \FILTER_VALIDATE_BOOLEAN) && \false !== $loaded) {
                unset($paths[$path]);
            }
        }
        foreach (array_keys($paths) as $path) {
            if (preg_match('/ai_write_enabled_loaded$/', $path)) {
                unset($paths[$path]);
            }
        }
        $index = [];
        $controls = $this->fields();
        foreach ($controls as $id => $control) {
            if (!empty($control['clear_only'])) {
                continue;
                // frozen legacy code: the old payload writes it as before (raw), Remove is the page's own
            }
            $f = $control['field'];
            $index[$f['option'] . '|' . (isset($f['key']) ? $f['key'] : '') . (isset($f['member']) ? '|' . $f['member'] : '')] = $id;
        }
        $fields = [];
        $skipped = [];
        foreach ($paths as $path => $value) {
            $id = null;
            $ui = \false;
            if (isset($spec['fields'][$path])) {
                $id = $spec['fields'][$path];
                $ui = \true;
            } else {
                foreach ($spec['prefix'] as $pre => $option) {
                    if (0 === strpos($path, $pre) && isset($index[$option . '|' . substr($path, strlen($pre))])) {
                        $id = $index[$option . '|' . substr($path, strlen($pre))];
                    }
                }
                foreach ($spec['stored'] as $option) {
                    if (!$id && isset($index[$option . '|' . $path])) {
                        $id = $index[$option . '|' . $path];
                    }
                }
            }
            if (!$id || !isset($controls[$id])) {
                $skipped[] = $path;
                continue;
            }
            if ('switch' === $controls[$id]['type']) {
                $on = $ui ? in_array($value, [\true, 1, '1', 'on', 'true', 'yes'], \true) : self::is_on($value, $controls[$id]['field']);
                $value = $on ? 'on' : 'off';
            }
            if (is_scalar($value)) {
                $fields[$id] = (string) $value;
            } else {
                $skipped[] = $path;
            }
        }
        $this->deferred = [];
        // fire sb_settings_saved once, for the fields and the raw writes together
        $result = $this->save($fields);
        $saved = $this->deferred;
        $this->deferred = null;
        if (!$result['errors'] && isset($spec['after']) && is_callable($spec['after'])) {
            // `after`: what the released handler did with POST fields outside its model (license keys), map closure.
            call_user_func($spec['after'], wp_unslash($_POST));
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the map closure sanitizes as the released handler did.
        }
        if (!$result['errors']) {
            $rest = !empty($spec['rest']) && $spec['stored'] ? get_option($spec['stored'][0], []) : [];
            foreach (is_array($rest) ? $skipped : [] as $path) {
                // The old stored-key handlers merged every posted key into the option: keys it already has, as typed.
                // `defaults`: keys the old handler accepted even when the option did not have them yet.
                $known = array_key_exists($path, $rest) || in_array($path, isset($spec['defaults']) ? $spec['defaults'] : [], \true);
                if (\false === strpos($path, '.') && $known && is_scalar($paths[$path]) && !isset($spec['raw'][$path])) {
                    $spec['raw'][$path] = [$spec['stored'][0], $path, in_array($path, ['custom_css', 'custom_js'], \true) ? empty($spec['code']) ? 'code' : $spec['code'] : ('text' === $spec['rest'] ? 'posted' : 'stored')];
                }
            }
            // Prefix keys with no control for this plan (dead copies, Pro-only strings): the old handler still merged
            // every one into the option, so write them the way it did (map prefix_kind / invert give its casts).
            foreach ($skipped as $path) {
                foreach ($spec['prefix'] as $pre => $option) {
                    $key = substr($path, strlen($pre));
                    if (0 === strpos($path, $pre) && '' !== $key && \false === strpos($key, '.') && !isset($spec['raw'][$path]) && is_scalar($paths[$path])) {
                        $kind = isset($spec['prefix_kind'][$pre]) ? $spec['prefix_kind'][$pre] : 'as_is';
                        $spec['raw'][$path] = [$option, $key, in_array($key, isset($spec['invert']) ? (array) $spec['invert'] : [], \true) ? 'not' : $kind];
                    }
                }
            }
            // A fourth entry names the only plan the old handler wrote it on (Facebook's Free cache duration).
            $plan = $this->plan();
            $raw = self::legacy_raw(array_filter($spec['raw'], function ($to) use ($plan) {
                return !isset($to[3]) || $plan === $to[3];
            }), $paths, $skipped);
            if ($raw) {
                $saved = $saved ? [$saved[0] + $raw[0], array_merge($saved[1], $raw[1])] : $raw;
                // the earlier before wins, the later after wins
                $result['updated'] = array_values(array_unique(array_merge($result['updated'], array_keys($raw[1]))));
            }
            if ($saved) {
                do_action('sb_settings_saved', $this->config['plugin'], $saved[0], $saved[1]);
            }
            // `copy`: posted keys the old handler also stored in an option of their own (Social Wall's license key).
            foreach (isset($spec['copy']) ? $spec['copy'] : [] as $path => $option) {
                if (isset($paths[$path]) && is_scalar($paths[$path])) {
                    update_option($option, sanitize_text_field((string) $paths[$path]));
                }
            }
        }
        $consent = ['debug.sbc_data_sharing_consent', 'debug.sbc_in_plugin_notifications'];
        if (!$result['errors'] && !empty($spec['consent']) && isset($paths[$consent[0]]) && class_exists(\Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Consent\ConsentManager::class)) {
            \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Consent\ConsentManager::update(self::truthy($paths[$consent[0]]), !empty($paths[$consent[1]]) && self::truthy($paths[$consent[1]]));
            // the old Debug tab toggles
            $skipped = array_diff($skipped, $consent);
        }
        $result['skipped'] = array_values(array_diff($skipped, array_keys($spec['raw'])));
        if ($result['errors']) {
            wp_send_json_error($result);
        }
        $response = self::legacy_response($spec['response']);
        foreach (isset($spec['response_omit']) ? (array) $spec['response_omit'] : [] as $secret) {
            unset($response[$secret]);
            // a secret the old handler echoed back: never sent to the browser
        }
        wp_send_json_success($response + $result);
    }
    /**
     * Write the old payload's values that have no control on the new page (deprecated or moved
     * settings) straight onto their stored keys, cast the way the old handler cast them.
     * `raw` maps a payload path to [ option, key, kind ]: text (sanitized), code (unfiltered_html
     * only), textcode (code, sanitized as text: Social Wall's old handler), slashcode (code, stored slashed), bool, not (inverted bool), int, as_is (type kept, strings sanitized), stored (a posted stored key: 'true'/'false' as bools, text otherwise,
     * an unchanged or digit value keeping the stored type), or posted (like stored, always text: map `rest` => 'text').
     *
     * @param array $raw     Path => [ option, key, kind ].
     * @param array $paths   Flattened payload.
     * @param array $skipped Paths that matched no control.
     * @return array|null [ before, after ] per changed option, or null when nothing changed.
     */
    private static function legacy_raw(array $raw, array $paths, array $skipped)
    {
        $after = [];
        foreach ($raw as $path => $to) {
            if (!in_array($path, $skipped, \true) || in_array($to[2], ['code', 'slashcode', 'textcode'], \true) && !current_user_can('unfiltered_html')) {
                continue;
            }
            $v = $paths[$path];
            if (in_array($to[2], ['code', 'slashcode', 'textcode'], \true) && (!is_scalar($v) || '' !== trim((string) $v))) {
                continue;
                // legacy custom CSS/JS is remove-only: an old alias may empty it, never write code back
            }
            if ('bool' === $to[2] || 'not' === $to[2]) {
                $v = 'not' === $to[2] ? !self::truthy($v) : self::truthy($v);
            } elseif ('text' === $to[2] || 'textcode' === $to[2]) {
                $v = is_scalar($v) ? sanitize_text_field((string) $v) : '';
            } elseif ('as_is' === $to[2] && is_string($v)) {
                $v = sanitize_text_field($v);
                // keeps the posted type (bool, number), never markup
            } elseif ('slashcode' === $to[2]) {
                $v = wp_slash((string) $v);
                // the old handler stored $_POST as WordPress slashed it
            } elseif ('list' === $to[2]) {
                $v = array_values(array_map('sanitize_text_field', array_filter((array) $v, 'is_scalar')));
            } elseif ('int' === $to[2]) {
                $v = (int) (is_scalar($v) ? $v : 0);
            } elseif (('stored' === $to[2] || 'posted' === $to[2]) && !is_bool($v)) {
                $v = in_array($v, ['true', 'false'], \true) ? 'true' === $v : sanitize_text_field((string) $v);
            }
            if (null === $to[1]) {
                $after[$to[0]] = $v;
                // a standalone option
                continue;
            }
            if (!isset($after[$to[0]]) || !is_array($after[$to[0]])) {
                $after[$to[0]] = get_option($to[0], []);
                $after[$to[0]] = is_array($after[$to[0]]) ? $after[$to[0]] : [];
            }
            $cur = isset($after[$to[0]][$to[1]]) ? $after[$to[0]][$to[1]] : null;
            if ('stored' === $to[2] && (is_int($cur) && is_string($v) && ctype_digit($v) || is_scalar($cur) && (string) $cur === (string) $v && !is_bool($cur))) {
                $v = is_int($cur) ? (int) $v : $cur;
                // same value posted as text: keep the stored type
            }
            $after[$to[0]][$to[1]] = $v;
        }
        $before = [];
        foreach ($after as $name => $value) {
            $old = get_option($name, null);
            if ($old === $value) {
                unset($after[$name]);
                continue;
            }
            $before[$name] = $old;
            update_option($name, $value);
        }
        return $after ? [$before, $after] : null;
    }
    /**
     * The extra data the old handler answered with: key => a Schema::call() spec of the plugin's own
     * getter, or an option name whose stored value was the whole answer.
     *
     * @param array|string $spec Response spec.
     * @return array
     */
    private static function legacy_response($spec)
    {
        if (is_string($spec)) {
            $value = get_option($spec, []);
            return is_array($value) ? $value : [];
        }
        $data = [];
        foreach ((array) $spec as $key => $call) {
            if (is_array($call) && !isset($call[0])) {
                $data[$key] = self::legacy_response($call);
                // a nested object of the same kind
                continue;
            }
            if (is_array($call)) {
                // A stored value, as the old handler echoed it: [ option ] whole, or [ option, key ] as a bool.
                $value = get_option($call[0], []);
                $data[$key] = isset($call[1]) ? is_array($value) && !empty($value[$call[1]]) : $value;
                continue;
            }
            $data[$key] = Schema::call($call);
            // the plugin's own getter, scoper prefix stripped
        }
        return $data;
    }
    /**
     * Renew link: this page's redirect endpoint, which adds the stored key (see ajax_renew()).
     *
     * @param string $checkout Store URL without the key.
     * @param string $param    Query arg the store reads the key from.
     * @return string
     */
    public function renew_url($checkout, $param = 'edd_license_key')
    {
        return admin_url('admin-ajax.php') . '?' . http_build_query(['action' => 'sb_settings_renew_' . $this->config['plugin'], 'nonce' => $this->config['capability'] . ':' . wp_create_nonce($this->nonce_action()), 'to' => $checkout, 'key' => $param]);
    }
    /**
     * Renew and keyed Upgrade: redirect to the store with the stored key added here, so the key is never
     * printed in the page. Only an https smashballoon.com target is followed.
     *
     * @return void
     */
    public function ajax_renew()
    {
        $this->verify_nonce();
        if (!current_user_can($this->config['capability'])) {
            wp_die('-1', 403);
        }
        $to = isset($_GET['to']) ? esc_url_raw(wp_unslash($_GET['to'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification -- verified above.
        $plugin = $this->map_file();
        if (empty($plugin['license']['key'])) {
            wp_die('-1', 400);
        }
        $lic = $plugin['license'];
        $param = isset($_GET['key']) && 'license_key' === $_GET['key'] ? 'license_key' : 'edd_license_key';
        // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- verified above, compared to a fixed value.
        if ('smashballoon.com' !== wp_parse_url($to, \PHP_URL_HOST) || 'https' !== wp_parse_url($to, \PHP_URL_SCHEME)) {
            // the key never travels in plain text
            wp_die('-1', 400);
        }
        wp_redirect(add_query_arg($param, rawurlencode(trim((string) self::stored($lic['key']))), $to));
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- host checked above.
        exit;
    }
    /**
     * Run one of the plugin's own license actions (recheck, test, deactivate) with the stored key,
     * so the page never prints the key. Only actions listed in the map's license entry are allowed.
     *
     * @return void
     */
    public function ajax_license()
    {
        $this->verify_nonce();
        if (!current_user_can($this->config['capability'])) {
            wp_send_json_error(['reason' => 'capability'], 403);
        }
        $plugin = $this->map_file();
        if (empty($plugin['license'])) {
            wp_send_json_error(['reason' => 'license'], 400);
        }
        $lic = $plugin['license'];
        $target = isset($_POST['target']) ? sanitize_key(wp_unslash($_POST['target'])) : '';
        $ext = isset($_POST['extension_name']) ? sanitize_key(wp_unslash($_POST['extension_name'])) : '';
        $allowed = array_values($lic['actions']);
        $key = self::stored($lic['key']);
        if ('' !== $ext && !empty($lic['extensions'])) {
            // Facebook extension rows: their own handlers and key option.
            $allowed = [$lic['extensions']['activate'], $lic['extensions']['deactivate']];
            $key = get_option($lic['extensions']['prefix'] . 'key_' . $ext, '');
        }
        if ('remove' === $target && '' === $ext) {
            self::remove_license($lic);
        }
        if ('remove' === $target && !empty($lic['extensions']) && in_array($ext, array_map(function ($item) {
            return ((array) $item)['name'];
        }, (array) Schema::call($lic['extensions']['fn'])), \true)) {
            $pre = $lic['extensions']['prefix'];
            self::remove_license(['remove' => ['delete' => [$pre . 'key_' . $ext]], 'status' => ['option' => $pre . 'status_' . $ext], 'key' => ['option' => $pre . 'key_' . $ext]]);
        }
        if (!in_array($target, $allowed, \true)) {
            wp_send_json_error(['reason' => 'action'], 400);
        }
        $map = $this->map();
        $nonce = wp_create_nonce($map['nonce']['action']);
        // The plugin handler checks its own nonce and reads the key from the request, as its old page posted it.
        $_POST['license_key'] = $_REQUEST['license_key'] = trim((string) $key);
        // phpcs:ignore WordPress.Security.NonceVerification -- verified above.
        $_POST[$map['nonce']['field']] = $_REQUEST[$map['nonce']['field']] = $nonce;
        if (!empty($lic['edd_reason']) && '' === $ext) {
            self::edd_reason();
        }
        // A recheck handler of its own (TikTok, Reviews) has nothing to check without a stored key: say so, instead of TikTok's raw 401.
        // Social Wall's Recheck is its activate handler, which runs as released.
        $own_recheck = isset($lic['actions']['recheck']) && $target === $lic['actions']['recheck'] && 1 === count(array_keys($lic['actions'], $target, \true));
        if ('' === $ext && $own_recheck && '' === trim((string) $key)) {
            wp_send_json_error(['message' => __('Enter a license key first.', 'sb-common')]);
        }
        if ('sb_settings_recheck_store' === $target && '' === $ext) {
            self::recheck_store($lic, trim((string) $key));
        }
        // TikTok Pro's own test handler asks the relay to check the key, so with no key it always fails: test the store instead.
        $keyless_test = !empty($lic['test_needs_key']) && '' === $ext && '' === trim((string) $key) && isset($lic['actions']['test']) && $target === $lic['actions']['test'];
        if ('sb_settings_test_store' === $target || $keyless_test) {
            // Lite with no test handler of its own: the check Facebook Lite's cff_test_connection runs, can this site reach the store.
            $res = wp_remote_get(add_query_arg(['edd_action' => 'check_license', 'license' => rawurlencode(trim((string) $key)), 'item_name' => rawurlencode($plugin['product'])], 'https://smashballoon.com/'), ['timeout' => 60]);
            wp_send_json(['success' => !is_wp_error($res), 'data' => ['hasError' => is_wp_error($res)]]);
        }
        do_action('wp_ajax_' . $target);
        wp_die();
    }
    /**
     * Recheck license for plugins with no recheck handler (Reviews Pro): the store's check_license, as TikTok Pro's
     * sbtt_recheck_license asks it. Nothing is activated. When the store names a status that differs from the stored
     * one, the status and the store's answer are saved where the plugin's activate saves them (map `status`, `data`).
     *
     * @param array  $lic License map entry.
     * @param string $key Stored license key.
     * @return void
     */
    private static function recheck_store(array $lic, $key)
    {
        $res = wp_safe_remote_get(add_query_arg(['edd_action' => 'check_license', 'license' => rawurlencode($key), 'item_name' => rawurlencode($lic['item'])], 'https://smashballoon.com/'), ['timeout' => 60]);
        $edd = is_wp_error($res) ? null : json_decode((string) wp_remote_retrieve_body($res), \true);
        $said = is_array($edd) && isset($edd['license']) && is_string($edd['license']) ? sanitize_key($edd['license']) : '';
        if ('' === $said) {
            wp_send_json(['success' => \false]);
        }
        if ($said !== (string) self::stored($lic['status'])) {
            $edd = map_deep($edd, function ($v) {
                return is_string($v) ? sanitize_text_field($v) : $v;
                // remote input, shown on the Support page
            });
            foreach ([[$lic['status'], $said], [$lic['data'], $edd]] as $to) {
                $opt = get_option($to[0]['option'], []);
                if (is_array($opt)) {
                    $opt[$to[0]['key']] = $to[1];
                    update_option($to[0]['option'], $opt);
                }
            }
        }
        wp_send_json(['success' => \true, 'license' => $said, 'license_info' => array_intersect_key($edd, array_flip(['success', 'license', 'error', 'expires']))]);
    }
    /**
     * Handlers that answer a bare {success:false} (Social Wall): add the store's own answer as `license_info`,
     * so the page can say why (expired, invalid) instead of a generic failure. Nothing changes when the
     * handler names a reason itself, succeeds, or the store was not reached.
     *
     * @return void
     */
    private static function edd_reason()
    {
        $edd = null;
        $seen = function ($response, $args, $url) use (&$edd) {
            if (is_array($response) && \false !== strpos((string) $url, 'edd_action=')) {
                $body = json_decode((string) wp_remote_retrieve_body($response), \true);
                if (is_array($body) && isset($body['license'])) {
                    $edd = $body;
                }
            }
            return $response;
        };
        add_filter('http_response', $seen, 10, 3);
        add_filter('pre_http_request', $seen, \PHP_INT_MAX, 3);
        // an answer a filter short-circuited never reaches http_response
        ob_start();
        add_filter('wp_die_ajax_handler', function ($handler) use (&$edd) {
            return function ($message, $title = '', $args = []) use ($handler, &$edd) {
                $out = ob_get_clean();
                $res = json_decode((string) $out, \true);
                if (is_array($res) && isset($res['success']) && \false === $res['success'] && empty($res['data']) && $edd) {
                    $out = wp_json_encode($res + ['license_info' => array_intersect_key($edd, array_flip(['success', 'license', 'error', 'expires']))]);
                }
                echo $out;
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the handler's JSON answer.
                call_user_func($handler, $message, $title, $args);
            };
        });
    }
    /**
     * Whether an emptied key field + Save removes the stored key, as the plugin's old Save did. YouTube, TikTok,
     * Reviews and Feed Analytics never did (their old Save did not post the key), so their maps have no `remove`.
     *
     * @param array $lic Map license entry.
     * @return bool
     */
    public static function can_remove_license(array $lic)
    {
        $rm = isset($lic['remove']) ? $lic['remove'] : null;
        $status = (string) self::stored($lic['status']);
        return $rm && 'valid' !== $status && (empty($rm['only']) || in_array($status, (array) $rm['only'], \true)) && '' !== trim((string) self::stored($lic['key']));
    }
    /**
     * Whether a URL is a local or dev site, the released `is_dev_url()` every plugin's upgrader uses to send
     * one-click Install Pro to the install instructions instead (SBI_Upgrader, CFF_Upgrader, CTF_Upgrader, ...).
     *
     * @param string $url URL, home_url() by default.
     * @return bool
     */
    public static function is_dev_url($url = '')
    {
        $url = strtolower(trim('' === $url ? home_url() : $url));
        $host = wp_parse_url(\false === strpos($url, '://') ? 'http://' . $url : $url, \PHP_URL_HOST);
        if (!$host) {
            return \false;
        }
        if (\false !== ip2long($host)) {
            return !filter_var($host, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE);
        }
        if ('localhost' === $host) {
            return \true;
        }
        foreach (['.local', ':8888', ':8080', ':8081', '.invalid', '.example', '.test'] as $tld) {
            if (\false !== strpos($host, $tld)) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * Remove the stored license key the way the plugin's old Save did when the key field was emptied.
     *
     * @param array $lic Map license entry.
     * @return void
     */
    private static function remove_license(array $lic)
    {
        if (!self::can_remove_license($lic)) {
            wp_send_json_error(['reason' => 'remove'], 400);
        }
        $rm = $lic['remove'];
        if (!empty($rm['deactivate']) && 'inactive' !== (string) self::stored($lic['status'])) {
            Schema::call($rm['deactivate'], [trim((string) self::stored($lic['key'])), 'deactivate_license']);
            // the old Save told the store first
        }
        foreach (isset($rm['delete']) ? $rm['delete'] : [] as $option) {
            delete_option($option);
        }
        foreach (isset($rm['set']) ? $rm['set'] : [] as $to) {
            if (null === $to[1]) {
                update_option($to[0], '');
                continue;
            }
            $value = get_option($to[0], []);
            if (is_array($value)) {
                $value[$to[1]] = '';
                update_option($to[0], $value);
            }
        }
        wp_send_json_success(['removed' => \true]);
    }
    /**
     * Export one feed as JSON, for plugins whose old page built the file in the
     * browser (YouTube, TikTok, Reviews): `{ feedName, ...settings }`, the same
     * shape their Import reads.
     *
     * @return void
     */
    public function ajax_export()
    {
        $this->verify_nonce();
        if (!current_user_can($this->config['capability'])) {
            wp_die('', 403);
        }
        $this->map();
        global $wpdb;
        $id = isset($_REQUEST['feed_id']) ? absint($_REQUEST['feed_id']) : 0;
        $plugin = $this->map_file();
        $export = isset($plugin['export']) ? $plugin['export'] : [];
        if (isset($export['rows']) && is_callable(Schema::real($export['rows']))) {
            // The plugin's own feed list, exported as one item, the shape its Import reads (TikTok, Reviews).
            // By id: Reviews' list is its 20 most recent feeds without one; true skips its shortcode scan. TikTok takes no args.
            foreach ((array) call_user_func(Schema::real($export['rows']), ['id' => $id], \true) as $row) {
                $row = (array) $row;
                if (isset($row['id']) && (int) $row['id'] === $id) {
                    $this->send_json_file($export['prefix'] . '-feed-' . $id . '.json', $row);
                }
            }
            wp_die(esc_html__('Feed not found.', 'sb-common'), 404);
        }
        $feed = $this->feeds_table ? $wpdb->get_row($wpdb->prepare('SELECT feed_name, settings FROM ' . esc_sql($wpdb->prefix . $this->feeds_table) . ' WHERE id = %d', $id), \ARRAY_A) : null;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name from the map.
        if (!$feed) {
            wp_die(esc_html__('Feed not found.', 'sb-common'), 404);
        }
        $settings = json_decode($feed['settings'], \true);
        $prefix = isset($export['prefix']) ? $export['prefix'] : strtok($this->feeds_table, '_');
        $this->send_json_file($prefix . '-feed-' . $id . '.json', ['feedName' => $feed['feed_name']] + (is_array($settings) ? $settings : []));
    }
    /**
     * Send a JSON download and stop.
     *
     * @param string $name File name.
     * @param mixed  $data Data.
     * @return void
     */
    private function send_json_file($name, $data)
    {
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($name) . '"');
        echo wp_json_encode($data);
        exit;
    }
    /**
     * Enqueue page assets. Call it from the plugin's `load-{$hook}` action so
     * nothing loads outside the settings screen.
     *
     * @return void
     */
    public function enqueue()
    {
        $asset_url = $this->asset_url();
        // The file time joins the plugin version, so a cache (Cloudflare) never keeps an edited file under the same ?ver.
        wp_enqueue_style('sb-settings', $asset_url . 'settings.css', [], $this->config['version'] . '.' . (int) @filemtime(__DIR__ . '/assets/settings.css'));
        // phpcs:ignore WordPress.PHP.NoSilencedErrors
        wp_enqueue_script('sb-settings', $asset_url . 'settings.js', [], $this->config['version'] . '.' . (int) @filemtime(__DIR__ . '/assets/settings.js'), \true);
        // phpcs:ignore WordPress.PHP.NoSilencedErrors
        wp_localize_script('sb-settings', 'sb_settings', ['ajax_url' => admin_url('admin-ajax.php'), 'action' => 'sb_settings_save_' . $this->config['plugin'], 'nonce' => $this->config['capability'] . ':' . wp_create_nonce($this->nonce_action()), 'viewonly' => $this->view_only(), 'i18n' => [
            'dirty' => __('You have unsaved changes.', 'sb-common'),
            'saving' => __('Saving settings.', 'sb-common'),
            'saved' => __('Settings saved.', 'sb-common'),
            'unchanged' => __('No changes to save.', 'sb-common'),
            'failed' => __('Could not save settings. Please try again.', 'sb-common'),
            'expired' => __('Your session expired. Reload the page and try again.', 'sb-common'),
            'denied' => __('You do not have permission to do that.', 'sb-common'),
            'invalid' => __('Some settings need attention.', 'sb-common'),
            'busy' => __('Working.', 'sb-common'),
            'done' => __('Done.', 'sb-common'),
            'exported' => __('Export downloaded.', 'sb-common'),
            'imported' => __('Import complete.', 'sb-common'),
            'dismiss' => __('Dismiss', 'sb-common'),
            'saving' => __('Saving…', 'sb-common'),
            'activating' => __('Activating…', 'sb-common'),
            'deactivating' => __('Deactivating…', 'sb-common'),
            'testing' => __('Testing…', 'sb-common'),
            'checking' => __('Checking…', 'sb-common'),
            'exporting' => __('Exporting…', 'sb-common'),
            'importing' => __('Importing…', 'sb-common'),
            'refreshing' => __('Refreshing…', 'sb-common'),
            'resetting' => __('Resetting…', 'sb-common'),
            'working' => __('Working…', 'sb-common'),
            /* translators: %s: the action's button label in lower case, e.g. "reset storage" */
            'actionfailed' => __('Could not %s. Try again.', 'sb-common'),
            'licensechecking' => __('Still checking with the license server...', 'sb-common'),
            'licensekey' => __('Enter a license key first.', 'sb-common'),
            'apikey' => __('Paste an API key first.', 'sb-common'),
            /* translators: %s: the label of the button next to the API key field, "Add" or "Update" */
            'keypending' => __('Press %s next to the API key to store it, or clear the field. Save Changes does not store API keys.', 'sb-common'),
            'add' => __('Add', 'sb-common'),
            'keysaved' => __('API key saved.', 'sb-common'),
            'keyunverified' => __('API key saved, but the test request failed.', 'sb-common'),
            'keyremoved' => __('API key removed.', 'sb-common'),
            'update' => __('Update', 'sb-common'),
            'cancel' => __('Cancel', 'sb-common'),
            'close' => __('Close', 'sb-common'),
            'redirecting' => __('Redirecting to connect a source...', 'sb-common'),
            'confirm' => __('Continue', 'sb-common'),
            'licenseactive' => __('Your license is Active!', 'sb-common'),
            'licenseoff' => __('License Deactivated!', 'sb-common'),
            'licensestale' => __('This license was not active on this site, so there was nothing to deactivate. You can activate it again below.', 'sb-common'),
            'connected' => __('Connected to the license server.', 'sb-common'),
            'licenseinvalid' => __('That license key is not valid. Check it and try again.', 'sb-common'),
            'licenseproduct' => __('That license key is for a different product.', 'sb-common'),
            'licenseexpired' => __('This license has expired. Renew it and try again.', 'sb-common'),
            'licensedisabled' => __('This license key has been disabled.', 'sb-common'),
            'licenselimit' => __('This license key is active on its maximum number of sites. Upgrade or deactivate it on another site.', 'sb-common'),
            'licensesite' => __('This license is not active on this site.', 'sb-common'),
            'licenseremoved' => __('License key removed.', 'sb-common'),
            'licensereload' => __('The license changed on the server. Save or discard your changes, then reload the page.', 'sb-common'),
            'pick' => __('Choose what to export first.', 'sb-common'),
            'importfailed' => __('Could not import that file. Check it is a valid export and try again.', 'sb-common'),
            'copied' => __('Copied to clipboard.', 'sb-common'),
            'copyfail' => __('Copy failed. Select the text and press Ctrl+C.', 'sb-common'),
            'removed' => __('Removed. Save changes to apply.', 'sb-common'),
            'more' => __('Show all %d strings', 'sb-common'),
            'fewer' => __('Show fewer', 'sb-common'),
            'show' => __('Show', 'sb-common'),
            'hide' => __('Hide', 'sb-common'),
            'same' => __('Nothing to update.', 'sb-common'),
            // The released Update Plugin popup, in its words (their translations come from the plugin domain, fallback_domain()).
            'upgradeto' => __('The plugin will be updated to a newer version', 'sb-common'),
            'upgradebackup' => __('You might want to backup your website before updating the plugin', 'sb-common'),
            'upgradeanyway' => __('Update Anyway', 'sb-common'),
        ]]);
        $file = $this->map_file();
        if (!empty($file['legacy']['localize'])) {
            // The old settings screen passed its JS settings object through this filter; third-party
            // additions still reach the page under the old global name.
            list($global, $filter, $option) = $file['legacy']['localize'];
            // The base keys the old screen passed in, so callbacks that read or change them keep working.
            $data = apply_filters($filter, [
                'admin_url' => admin_url(),
                'ajax_handler' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce($this->map()['nonce']['action']),
                'settingsPageUrl' => admin_url('admin.php?page=' . (isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '')),
                // phpcs:ignore WordPress.Security.NonceVerification -- read only.
                'settings' => get_option($option, []),
            ]);
            if (is_array($data)) {
                // Secrets never reach the page source: the shared page never reads them, and the plugin's
                // filter adds the license key (also inside the upgrade link) and the stored API key.
                $data = self::strip_secrets($data);
            }
            if (is_array($data) && $data) {
                wp_add_inline_script('sb-settings', 'window.' . $global . ' = Object.assign( window.' . $global . ' || {}, ' . wp_json_encode($data) . ' );', 'before');
            }
        }
    }
    /**
     * Remove secrets from a payload printed into the page, at any depth: key and token fields,
     * and an edd_license_key / license_key query arg inside any URL string (upgrade and demo links).
     *
     * @param mixed $data Payload.
     * @return mixed
     */
    public static function strip_secrets($data)
    {
        if (is_string($data) && '{' === substr(ltrim($data), 0, 1) && is_array(json_decode($data, \true))) {
            return wp_json_encode(self::strip_secrets(json_decode($data, \true)));
            // a JSON string (YouTube feeds[].settings carries the api_key)
        }
        if (is_string($data)) {
            return preg_replace('/([?&])(edd_license_key|license_key)=[^&#"\s]*&?/i', '$1', $data);
        }
        if (!is_array($data)) {
            return $data;
        }
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match('/^(licen[cs]e_?key|api_?key|upgradeUrl|access_?token|refresh_?token|page_access_token|site_token|access_token_secret|(consumer|client)_?secret|secret)$/i', $k)) {
                // named keys only: nextPageToken and token labels stay
                unset($data[$k]);
                continue;
            }
            $data[$k] = self::strip_secrets($v);
        }
        return $data;
    }
    /**
     * URL of the package assets directory. Works wherever the package is vendored
     * (plugin vendor dir, scoped or not), same approach as the About Us package.
     *
     * @return string
     */
    public function asset_url()
    {
        if (isset($this->config['asset_url'])) {
            return $this->config['asset_url'];
        }
        $dir = wp_normalize_path(__DIR__ . '/assets/');
        $content = wp_normalize_path(\WP_CONTENT_DIR);
        return 0 === strpos($dir, $content) ? content_url(substr($dir, strlen($content))) : '';
    }
    /**
     * Render the page body. Call it from the plugin's existing menu callback.
     *
     * @return void
     */
    public function render()
    {
        $page = $this;
        $map = $this->map();
        $tabs = array_intersect_key(self::TABS, $map['tabs']);
        $file = $this->map_file();
        ob_start();
        // printed inside the content column by the template, where the shared notice styles apply
        foreach (isset($file['legacy']['notices_action']) ? (array) $file['legacy']['notices_action'] : [] as $action) {
            do_action($action);
            // the old settings screen fired these (critical errors, license notices)
        }
        if (!empty($file['legacy']['notices'])) {
            // The old settings screen ran this filter, or this getter (YouTube: Class->method), for the plugin's in-app notifications.
            $spec = $file['legacy']['notices'];
            $notices = \false !== strpos($spec, '->') ? Schema::call($spec) : apply_filters($spec, '');
            if (is_string($notices)) {
                echo $notices;
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's own notification markup, as its old screen printed it.
            }
        }
        $legacy_notices = trim(ob_get_clean());
        include __DIR__ . '/templates/page.php';
    }
    /**
     * The plugin map with plan-gated items removed.
     *
     * @return array
     */
    public function map()
    {
        if (null === $this->map) {
            $plan = $this->plan();
            $schema = isset($this->config['schema']) ? $this->config['schema'] : require __DIR__ . '/schema-data.php';
            $plugin = $this->map_file();
            $map = Schema::resolve($schema, $plugin, $plan, $this->config['plugin']);
            $this->feeds_table = isset($plugin['feeds_table']) ? $plugin['feeds_table'] : '';
            foreach ($map['tabs'] as $tab => $cards) {
                $map['tabs'][$tab] = self::filter_plan($cards, $plan);
            }
            $this->map = $map;
        }
        return $this->map;
    }
    /**
     * AJAX actions this user may run from the page, or null when the user can save.
     * A temporary support login opens the page but every save is refused (TempLogin::fence()), so the page is view
     * only: settings.js disables the fields, Save and every action outside this list (exports).
     *
     * @return string[]|null
     */
    public function view_only()
    {
        $login = \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Navigation\TempLogin::class;
        return class_exists($login) && $login::is_temp(wp_get_current_user()) ? $login::ALLOW : null;
    }
    /**
     * `pro` or `free`.
     *
     * @return string
     */
    public function plan()
    {
        return $this->config['pro'] ? 'pro' : 'free';
    }
    /**
     * Map id.
     *
     * @return string
     */
    public function plugin()
    {
        return $this->config['plugin'];
    }
    /**
     * Drop items whose `plan` does not match (`elite` counts as Pro) and pick
     * per-plan copy.
     *
     * @param array  $items Cards, items, rows or controls.
     * @param string $plan  `pro` or `free`.
     * @return array
     */
    private static function filter_plan(array $items, $plan)
    {
        $out = [];
        foreach ($items as $item) {
            if (is_array($item) && isset($item['plan']) && ('free' === $item['plan']) !== ('free' === $plan)) {
                continue;
            }
            if (is_array($item)) {
                if (isset($item['desc']) && is_array($item['desc'])) {
                    $item['desc'] = $item['desc'][$plan];
                }
                foreach (['items', 'rows', 'controls'] as $child) {
                    if (isset($item[$child]) && is_array($item[$child])) {
                        $item[$child] = self::filter_plan($item[$child], $plan);
                    }
                }
            }
            $out[] = $item;
        }
        return $out;
    }
    /**
     * Every editable control that stores a value, keyed by field id. Read-only
     * (deprecated) controls are left out, so a save can never touch them.
     *
     * @return array
     */
    public function fields()
    {
        $fields = [];
        $walk = function ($node) use (&$walk, &$fields) {
            if (!is_array($node)) {
                return;
            }
            if (isset($node['field'], $node['input']) && 'code' === $node['input'] && !empty($node['readonly'])) {
                // Deprecated legacy code: frozen, but Remove may empty it (save() takes nothing else).
                $fields[self::field_id($node['field'])] = ['clear_only' => \true] + $node;
            } elseif (isset($node['field']) && empty($node['readonly'])) {
                // Translation cells carry only `field` and `placeholder`: plain text inputs.
                $fields[self::field_id($node['field'])] = $node + ['type' => 'input'];
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($this->map()['tabs']);
        return $fields;
    }
    /**
     * Form field id: `option` or `option[key]` (dots in `key` address nested arrays).
     *
     * @param array $field Field config (`option`, optional `key`).
     * @return string
     */
    public static function field_id(array $field)
    {
        $id = isset($field['key']) ? $field['option'] . '[' . $field['key'] . ']' : $field['option'];
        return isset($field['member']) ? $id . '[' . $field['member'] . ']' : $id;
    }
    /**
     * The value stored today, read from its existing option.
     *
     * @param array $field Field config.
     * @return mixed Null when nothing is stored.
     */
    public static function stored(array $field)
    {
        $value = get_option($field['option'], null);
        if (!isset($field['key'])) {
            return $value;
        }
        foreach (explode('.', $field['key']) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return null;
            }
            $value = $value[$part];
        }
        // `slashed`: the plugin stores this with slashes and strips them on output (YouTube custom code).
        return !empty($field['slashed']) && is_string($value) ? stripslashes($value) : $value;
    }
    /**
     * Whether a stored switch value reads as on: its truthiness matches the
     * field's `on` value. PHP truthiness is how the plugins test these keys, so
     * legacy shapes ('1', 'on', 1) read correctly; 'off', 'false' and 'no'
     * count as false. Inverted keys (`on` => false) need no special case.
     *
     * @param mixed $value Stored value.
     * @param array $field Field config.
     * @return bool
     */
    public static function is_on($value, array $field = [])
    {
        if (null === $value && array_key_exists('default', $field)) {
            $value = $field['default'];
        }
        if (isset($field['member'])) {
            // A list option (YouTube video details): on when the member is in the list.
            return in_array($field['member'], (array) $value, \true);
        }
        $on = self::pick($field, 'on', \true);
        $off = self::pick($field, 'off', \false);
        // Exact stored shapes first: some keys store two truthy strings ('page' / 'background').
        if ($value === $on || is_scalar($value) && !is_bool($on) && (string) $value === (string) $on) {
            return \true;
        }
        if ($value === $off || is_scalar($value) && !is_bool($off) && (string) $value === (string) $off) {
            return \false;
        }
        return self::truthy($value) === self::truthy($on);
    }
    /**
     * PHP truthiness, except the off strings some plugins store.
     *
     * @param mixed $value Value.
     * @return bool
     */
    private static function truthy($value)
    {
        if (is_string($value) && in_array(strtolower($value), ['off', 'false', 'no'], \true)) {
            return \false;
        }
        return (bool) $value;
    }
    /**
     * The value a control shows.
     *
     * @param array $control Control config.
     * @return mixed Bool for switches, string otherwise.
     */
    public static function display_value(array $control)
    {
        $value = self::stored($control['field']);
        if ('switch' === $control['type']) {
            return self::is_on($value, $control['field']);
        }
        if (null === $value && isset($control['field']['default'])) {
            $value = $control['field']['default'];
        }
        return is_scalar($value) ? (string) $value : '';
    }
    /**
     * Save submitted fields onto the plugin's existing options.
     *
     * Only registered fields are read, only changed values are written, and
     * every other key in an array option is left exactly as stored.
     *
     * @param array $submitted Field id => raw submitted value (unslashed).
     * @return array { @type array $updated Option names written. @type array $errors Field id => message. }
     */
    public function save(array $submitted)
    {
        $options = [];
        $errors = [];
        foreach ($this->fields() as $id => $control) {
            if (!array_key_exists($id, $submitted) || !is_scalar($submitted[$id])) {
                continue;
            }
            $field = $control['field'];
            $raw = (string) $submitted[$id];
            if (!empty($control['clear_only']) && '' !== $raw) {
                continue;
                // frozen legacy code: only Remove (an empty value) is taken
            }
            if (!empty($control['explicit']) && (!isset($submitted[$id . '@loaded']) || (string) $submitted[$id . '@loaded'] === $raw)) {
                continue;
                // consent: taken only when the user changed it on this page (the page sends the value it loaded)
            }
            if (!empty($control['masked']) && \false !== strpos($raw, mb_substr(self::MASK, 0, 1))) {
                continue;
                // the stored secret was shown masked and left as is, or typed onto the mask; never store bullets
            }
            $stored = self::stored($field);
            if (null === $stored && array_key_exists('default', $field) && 'switch' !== $control['type']) {
                $stored = $field['default'];
                // shown as the default, so an untouched save must not write it
            }
            if ('switch' === $control['type'] && isset($field['member'])) {
                // Work on the list as already changed in this save, so several members combine.
                $list = isset($options[$field['option']]) ? self::dig($options[$field['option']], $field['key']) : $stored;
                if (null === $list && array_key_exists('default', $field)) {
                    $list = $field['default'];
                    // nothing stored yet: start from the plugin default the toggles show
                }
                $list = array_values((array) $list);
                $on = 'on' === $raw;
                if (in_array($field['member'], $list, \true) === $on) {
                    continue;
                }
                $value = $on ? array_merge($list, [$field['member']]) : array_values(array_diff($list, [$field['member']]));
            } elseif ('switch' === $control['type']) {
                $on = 'on' === $raw;
                if (self::is_on($stored, $field) === $on) {
                    continue;
                }
                $value = $on ? self::pick($field, 'on', \true) : self::pick($field, 'off', \false);
            } elseif ('select' === $control['type']) {
                if ((is_scalar($stored) ? (string) $stored : null) === $raw) {
                    continue;
                }
                if (!array_key_exists($raw, $control['options'])) {
                    continue;
                }
                $value = $raw;
            } else {
                // Line endings never count as a change: browsers post LF, older saves may have stored CRLF.
                if (str_replace("\r\n", "\n", is_scalar($stored) ? (string) $stored : '') === str_replace("\r\n", "\n", $raw)) {
                    continue;
                }
                $value = self::sanitize($control, $raw, $error);
                if (null !== $error) {
                    if (empty($submitted[$id . '@hidden'])) {
                        $errors[$id] = $error;
                        // a field its parent switch hides keeps its stored value instead: nobody can see the error
                    }
                    continue;
                }
            }
            if (isset($field['cast'])) {
                settype($value, $field['cast']);
            }
            $name = $field['option'];
            if (!isset($field['key'])) {
                $options[$name] = $value;
                continue;
            }
            if (!array_key_exists($name, $options)) {
                $options[$name] = get_option($name, []);
                $options[$name] = is_array($options[$name]) ? $options[$name] : [];
            }
            $ref =& $options[$name];
            $parts = explode('.', $field['key']);
            $last = array_pop($parts);
            foreach ($parts as $part) {
                if (!isset($ref[$part]) || !is_array($ref[$part])) {
                    $ref[$part] = [];
                }
                $ref =& $ref[$part];
            }
            $ref[$last] = $value;
            unset($ref);
        }
        // The page sends only changed fields, and the released saves wrote every key they posted: a key the written
        // option lacks gets the value the page showed for it, so plugins that read keys unguarded (YouTube's
        // activation reads cache_cron_*) find them after a first save. Stored keys are never touched.
        foreach ($this->fields() as $control) {
            $field = $control['field'];
            if (!isset($field['key'], $options[$field['option']]) || !is_array($options[$field['option']]) || !empty($control['explicit']) || null !== self::dig($options[$field['option']], $field['key'])) {
                continue;
            }
            if (array_key_exists('fill', $field)) {
                // What the released first save stored for this key: its own default text ('', 'on', '1:00'), or null when it never wrote the key.
                if (null === $field['fill']) {
                    continue;
                }
                $value = $field['fill'];
            } elseif (isset($field['member'])) {
                $value = array_values((array) self::pick($field, 'default', []));
            } elseif ('switch' === $control['type']) {
                $value = self::is_on(null, $field) ? self::pick($field, 'on', \true) : self::pick($field, 'off', \false);
            } else {
                // A translation cell (no `input`) shows the plugin's default text as its placeholder: a stored '' would
                // override that default (sbr_recursive_parse_args keeps it), so the feed would print blank words.
                $value = self::pick($field, 'default', isset($control['input']) || !isset($control['placeholder']) ? '' : (string) $control['placeholder']);
            }
            if (isset($field['cast'])) {
                settype($value, $field['cast']);
            }
            $ref =& $options[$field['option']];
            foreach (explode('.', $field['key']) as $part) {
                if (!is_array($ref)) {
                    $ref = [];
                }
                $ref =& $ref[$part];
            }
            $ref = $value;
            unset($ref);
        }
        // Map `fill_keys`: keys the released save also wrote with no control here (option => key => value), e.g.
        // sbi_usage_tracking last_send 0. They go into an option this save writes, or one never stored yet (the
        // released first save posted its whole model). A value [ 'option' => o, 'key' => k ] copies that stored
        // value, as the released model did. Stored keys are never touched; an untouched save still writes nothing.
        $file = $this->map_file();
        foreach ($options && isset($file['fill_keys']) ? $file['fill_keys'] : [] as $name => $keys) {
            if (!isset($options[$name])) {
                if (\false !== get_option($name, \false)) {
                    continue;
                }
                $options[$name] = [];
            }
            if (!is_array($options[$name])) {
                continue;
            }
            foreach ($keys as $k => $v) {
                if (!array_key_exists($k, $options[$name])) {
                    $options[$name][$k] = is_array($v) && isset($v['option']) ? self::stored($v) : $v;
                }
            }
        }
        // Map `refresh_keys` (option => key => value, same value forms as fill_keys): copies the released save rewrote
        // with the current value every time it wrote that option (Social Wall's license_key / license_status inside sbsw_settings).
        foreach (isset($file['refresh_keys']) ? $file['refresh_keys'] : [] as $name => $keys) {
            if (isset($options[$name]) && is_array($options[$name])) {
                foreach ($keys as $k => $v) {
                    $options[$name][$k] = is_array($v) && isset($v['option']) ? self::stored($v) : $v;
                }
            }
        }
        // Map `fill_options`: whole scalar options the released first save created from its model (option => value),
        // written only when this save wrote something and the option was never stored (cff_locale 'en_US').
        foreach ($options && isset($file['fill_options']) ? $file['fill_options'] : [] as $name => $value) {
            if (!array_key_exists($name, $options) && \false === get_option($name, \false)) {
                $options[$name] = $value;
            }
        }
        $before = [];
        if (!$errors) {
            foreach ($options as $name => $value) {
                $before[$name] = get_option($name, null);
                // Map `autoload_off`: options the released save wrote with autoload off (update_option( ..., false )).
                update_option($name, $value, in_array($name, isset($file['autoload_off']) ? $file['autoload_off'] : [], \true) ? \false : null);
            }
        }
        // `always_effects`: the old handler restarted its cron and cleared caches on every save, changed or not (X).
        $file = $this->map_file();
        if (!$errors && ($options || !empty($file['always_effects']))) {
            /**
             * After the shared page saved changed values onto the plugin's options.
             * The takeover runs each plugin's own save side effects from here.
             *
             * @param string $plugin  Map id.
             * @param array  $before  Option name => value before the save.
             * @param array  $after   Option name => value written.
             */
            if (is_array($this->deferred)) {
                $this->deferred = [$before, $options];
                // ajax_legacy_save fires it with its raw writes
            } else {
                do_action('sb_settings_saved', $this->config['plugin'], $before, $options);
            }
        }
        return ['updated' => $errors ? [] : array_keys($options), 'errors' => $errors];
    }
    /**
     * Sanitize a text control.
     *
     * @param array       $control Control config.
     * @param string      $raw     Submitted value.
     * @param string|null $error   Set to a message when invalid.
     * @return string|int
     */
    private static function sanitize(array $control, $raw, &$error)
    {
        $error = null;
        $type = isset($control['input']) ? $control['input'] : 'text';
        if ('email' === $type) {
            $list = array_filter(array_map('trim', explode(',', $raw)), 'strlen');
            $bad = array_values(array_filter($list, function ($email) {
                return !is_email($email);
            }));
            if ($bad) {
                // Every bad address, not only the first, so one fix-and-save is enough.
                $error = 1 === count($bad) ? sprintf(__('%s is not a valid email address.', 'sb-common'), $bad[0]) : sprintf(__('These are not valid email addresses: %s.', 'sb-common'), implode(', ', $bad));
                return '';
            }
            return sanitize_text_field($raw);
            // valid, so stored as typed, like the released saves (readers strip the spaces)
        }
        if ('code' === $type) {
            if (!current_user_can('unfiltered_html')) {
                $error = __('You are not allowed to save custom code.', 'sb-common');
                return '';
            }
            // CSS / JS, stored as typed like the old page; the plugin escapes it on output. A `plain` binding
            // is one whose old save ran sanitize_text_field (Social Wall): keep that, it is what stops a
            // </style><script> in the CSS reaching the page.
            if (!empty($control['field']['slashed'])) {
                return wp_slash($raw);
                // stored slashed like the old save, so its frontend stripslashes() gives back what was typed
            }
            return empty($control['plain']) ? $raw : sanitize_text_field($raw);
        }
        if ('number' === $type) {
            if ('' === $raw || !ctype_digit($raw)) {
                $error = __('Enter a whole number of 0 or more.', 'sb-common');
                return '';
            }
            if (isset($control['max']) && (int) $raw > (int) $control['max']) {
                /* translators: %d: the largest number the field takes */
                $error = sprintf(__('Enter a whole number from 0 to %d.', 'sb-common'), (int) $control['max']);
                return '';
            }
            return (int) $raw;
        }
        if (!empty($control['field']['slashed'])) {
            return wp_slash(sanitize_text_field($raw));
            // the released save ran sanitize_text_field on $_POST without wp_unslash (YouTube)
        }
        if (!empty($control['field']['raw'])) {
            return $raw;
            // stored as typed, as the released save did (X translations); the plugin escapes it where it prints it
        }
        return sanitize_text_field($raw);
    }
    /**
     * Nonce action, bound to the capability this page was opened with. The nonce is sent as
     * "<capability>:<nonce>" so the AJAX side knows which capability to check; a swapped capability fails it.
     *
     * @return string
     */
    private function nonce_action()
    {
        return 'sb_settings_' . $this->config['plugin'] . '|' . $this->config['capability'];
    }
    /**
     * Die like check_ajax_referer() unless the request carries this page's nonce.
     *
     * @return void
     */
    private function verify_nonce()
    {
        $prefix = $this->config['capability'] . ':';
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        if (0 !== strpos($nonce, $prefix) || !wp_verify_nonce(substr($nonce, strlen($prefix)), $this->nonce_action())) {
            wp_die('-1', 403);
        }
    }
    /**
     * AJAX save handler.
     *
     * @return void
     */
    public function ajax_save()
    {
        $this->verify_nonce();
        if (!current_user_can($this->config['capability'])) {
            wp_send_json_error(['reason' => 'capability'], 403);
        }
        $fields = isset($_POST['fields']) ? json_decode(wp_unslash($_POST['fields']), \true) : null;
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized in save().
        if (!is_array($fields)) {
            wp_send_json_error(['reason' => 'fields'], 400);
        }
        $result = $this->save($fields);
        if ($result['errors']) {
            wp_send_json_error($result, 422);
        }
        // What each sent field shows on a reload (sanitized, or kept as stored), so the page shows it without one.
        $result['values'] = [];
        foreach (array_intersect_key($this->fields(), $fields) as $id => $control) {
            if (empty($control['masked'])) {
                // a secret is never echoed back: it keeps what was typed
                $shown = self::display_value($control);
                $result['values'][$id] = 'switch' === $control['type'] ? $shown ? 'on' : 'off' : str_replace("\r\n", "\n", $shown);
            }
        }
        wp_send_json_success($result);
    }
    /**
     * Deprecated card values a reset puts back: field id => field, row label, default, whether it is a switch.
     * The default is the binding's own, else a switch's off value, else empty (X own app keys, legacy code).
     *
     * @param array  $items Card items, walked to any depth (reveal bands, groups).
     * @param string $label Label of the row being walked.
     * @return array
     */
    public static function deprecated_fields(array $items, $label = '')
    {
        $out = [];
        foreach ($items as $node) {
            if (!is_array($node)) {
                continue;
            }
            $here = isset($node['label']) && is_string($node['label']) ? $node['label'] : $label;
            if (isset($node['type'], $node['field']['option'], $node['field']['key']) && !isset($node['field']['member'])) {
                $f = $node['field'];
                $switch = 'switch' === $node['type'];
                $out[self::field_id($f)] = ['field' => $f, 'label' => $here, 'default' => array_key_exists('default', $f) ? $f['default'] : ($switch ? self::pick($f, 'off', \false) : ''), 'switch' => $switch];
            }
            $out += self::deprecated_fields($node, $here);
        }
        return $out;
    }
    /**
     * Whether a deprecated value is stored and differs from its default. A missing key reads as the default.
     *
     * @param array $d One deprecated_fields() entry.
     * @return bool
     */
    public static function differs(array $d)
    {
        list($set, $value) = self::raw($d['field']);
        if (!$set) {
            return \false;
        }
        if ($d['switch']) {
            return self::is_on($value, $d['field']) !== self::is_on($d['default'], $d['field']);
        }
        return !is_scalar($value) || (string) $value !== (string) $d['default'];
    }
    /**
     * Stored value exactly as saved (no stripslashes, no default).
     *
     * @param array $field Field config with `option` and `key`.
     * @return array { bool whether the key exists, mixed value }
     */
    private static function raw(array $field)
    {
        $value = get_option($field['option'], null);
        foreach (explode('.', $field['key']) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return [\false, null];
            }
            $value = $value[$part];
        }
        return [\true, $value];
    }
    /**
     * Every deprecated field on this page (the Deprecated cards of all tabs).
     *
     * @return array
     */
    private function deprecated()
    {
        $out = [];
        foreach ($this->map()['tabs'] as $cards) {
            foreach ($cards as $card) {
                if (isset($card['class'], $card['items']) && 'dep' === $card['class']) {
                    $out += self::deprecated_fields($card['items']);
                }
            }
        }
        return $out;
    }
    /**
     * Deprecated card: `reset` backs up every value that differs from its default (one level, a new reset
     * replaces it) and writes the defaults; `restore` writes the backup back exactly, then deletes it.
     * Nothing else in the options changes. Same nonce and capability as the save.
     *
     * @return void
     */
    public function ajax_deprecated()
    {
        $this->verify_nonce();
        if (!current_user_can($this->config['capability'])) {
            wp_send_json_error(['reason' => 'capability'], 403);
        }
        $op = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
        $name = self::BACKUP . $this->config['plugin'];
        $writes = [];
        // option => [ field, key exists, value ]
        if ('reset' === $op) {
            $backup = [];
            foreach ($this->deprecated() as $id => $d) {
                if (self::differs($d)) {
                    list($set, $value) = self::raw($d['field']);
                    $backup[$id] = ['field' => $d['field'], 'set' => $set, 'value' => $value];
                    $writes[] = [$d['field'], \true, $d['default']];
                }
            }
            if (!$backup) {
                wp_send_json_error(['message' => __('Nothing to reset.', 'sb-common')], 400);
            }
            update_option($name, ['time' => time(), 'values' => $backup], \false);
            $message = __('Deprecated settings reset.', 'sb-common');
        } elseif ('restore' === $op) {
            $backup = get_option($name);
            if (!is_array($backup) || empty($backup['values'])) {
                wp_send_json_error(['message' => __('There is nothing to restore.', 'sb-common')], 400);
            }
            foreach ($backup['values'] as $b) {
                $writes[] = [$b['field'], $b['set'], $b['value']];
            }
            $message = __('Deprecated settings restored.', 'sb-common');
        } else {
            wp_send_json_error(['reason' => 'op'], 400);
        }
        $after = [];
        foreach ($writes as $w) {
            list($field, $set, $value) = $w;
            if (!isset($after[$field['option']])) {
                $after[$field['option']] = (array) get_option($field['option'], []);
            }
            $ref =& $after[$field['option']];
            $parts = explode('.', $field['key']);
            $last = array_pop($parts);
            foreach ($parts as $part) {
                if (!isset($ref[$part]) || !is_array($ref[$part])) {
                    $ref[$part] = [];
                }
                $ref =& $ref[$part];
            }
            if ($set) {
                $ref[$last] = $value;
            } else {
                unset($ref[$last]);
                // the key was not stored before the reset
            }
            unset($ref);
        }
        $before = [];
        foreach ($after as $option => $value) {
            $before[$option] = get_option($option, null);
            update_option($option, $value);
        }
        if ('restore' === $op) {
            delete_option($name);
        }
        /** This action is documented in save(). */
        do_action('sb_settings_saved', $this->config['plugin'], $before, $after);
        wp_send_json_success(['message' => $message]);
    }
    /**
     * The X app keys were removed from ctf_options: drop them from the Deprecated backup too (the whole backup
     * when nothing else is left in it).
     *
     * @param mixed $old   Previous ctf_options.
     * @param mixed $value New ctf_options.
     * @return void
     */
    public static function drop_x_app_backup($old, $value)
    {
        $name = self::BACKUP . 'x';
        $backup = get_option($name);
        if (!empty($value['consumer_key']) || !is_array($backup) || empty($backup['values'])) {
            return;
        }
        foreach ($backup['values'] as $id => $b) {
            if ('ctf_options' === $b['field']['option'] && in_array($b['field']['key'], ['consumer_key', 'consumer_secret', 'access_token', 'access_token_secret'], \true)) {
                unset($backup['values'][$id]);
            }
        }
        $backup['values'] ? update_option($name, $backup, \false) : delete_option($name);
    }
    /**
     * Value at a dotted key path inside an array.
     *
     * @param mixed  $value Array.
     * @param string $path  Dotted path.
     * @return mixed Null when missing.
     */
    private static function dig($value, $path)
    {
        foreach (explode('.', $path) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return null;
            }
            $value = $value[$part];
        }
        return $value;
    }
    /**
     * Field config value with a fallback.
     *
     * @param array  $field    Field config.
     * @param string $key      Config key.
     * @param mixed  $fallback Fallback value.
     * @return mixed
     */
    private static function pick(array $field, $key, $fallback)
    {
        return array_key_exists($key, $field) ? $field[$key] : $fallback;
    }
}
