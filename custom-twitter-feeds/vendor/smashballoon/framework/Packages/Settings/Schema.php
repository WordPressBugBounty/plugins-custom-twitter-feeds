<?php

/**
 * Joins the shared schema (schema-data.php) with one plugin map (maps/<plugin>.php)
 * into the cards and rows the page template renders.
 *
 * Schema: tabs > sections > controls, sb-framework vocabulary. Map: `bind`
 * (control key => stored field, or ajax/page/copy/text for non-stored
 * controls), `omit` (shared keys the plugin lacks), `extra` (plugin-only
 * controls with their position) and plugin facts (name, nonce, license...).
 *
 * @package Settings
 */
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings;

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Schema resolver.
 */
class Schema
{
    /**
     * Copy tokens for the current plugin.
     *
     * @var array
     */
    private static $tokens = [];
    /**
     * Map id being resolved.
     *
     * @var string
     */
    private static $plugin = '';
    /**
     * Plan being resolved.
     *
     * @var string
     */
    private static $plan = 'pro';
    /**
     * UTM campaign of the plugin's released settings screen, `%s` = plan (map `utm`).
     *
     * @var string
     */
    private static $utm = '';
    /**
     * Tag a smashballoon.com link with the UTM values the plugin's released settings screen used.
     *
     * @param string $url     Link.
     * @param string $medium  utm_medium (docs, upgrade, upgrade-license, ...).
     * @param string $content utm_content.
     * @return string
     */
    public static function utm($url, $medium, $content = '')
    {
        if (!self::$utm || 'smashballoon.com' !== wp_parse_url($url, \PHP_URL_HOST) || \false !== strpos($url, 'utm_campaign=')) {
            return $url;
        }
        $query = ['utm_campaign' => sprintf(self::$utm, self::$plan), 'utm_source' => 'settings', 'utm_medium' => $medium, 'utm_content' => $content];
        return $url . (\false === strpos($url, '?') ? '?' : '&') . http_build_query(array_filter($query));
    }
    /**
     * Resolve schema + map for a plan.
     *
     * @param array  $schema Shared schema.
     * @param array  $map    Plugin map.
     * @param string $plan   `pro` or `free`.
     * @param string $plugin Map id.
     * @return array { tabs: tab id => cards }
     */
    public static function resolve(array $schema, array $map, $plan, $plugin = '')
    {
        self::$plugin = $plugin;
        self::$plan = $plan;
        self::$utm = isset($map['utm']) ? $map['utm'] : '';
        self::$tokens = [
            '{platform}' => $map['platform'],
            '{name}' => $map['name'],
            '{items}' => isset($map['items']) ? $map['items'] : 'posts',
            // what the plugin pulls, plural: videos, tweets, reviews
            '{item}' => isset($map['item']) ? $map['item'] : 'post',
            'href="#"' => 'href="' . self::utm($map['urls']['gdpr_doc'], 'docs') . '" target="_blank" rel="noopener"',
        ];
        foreach (isset($map['admin_links']) ? $map['admin_links'] : [] as $token => $link) {
            // A plain-text token in the copy becomes a link to a plugin admin screen, or just its label while that post type is not registered.
            $live = empty($link['post_type']) || post_type_exists($link['post_type']);
            self::$tokens[$token] = $live ? '<a href="' . esc_url(admin_url($link['url'])) . '">' . esc_html($link['label']) . '</a>' : esc_html($link['label']);
        }
        $schema = self::add_extras($schema, isset($map['extra']) ? $map['extra'] : []);
        $omit = array_flip(isset($map['omit']) ? $map['omit'] : []);
        $tabs = [];
        foreach ($schema['tabs'] as $tab) {
            $cards = [];
            foreach ($tab['sections'] as $section) {
                if (isset($section['component']) && 'ai_agents' === $section['component']) {
                    // Only plugins with MCP abilities (map `ai`) show the card. It shows on every WP version, as the
                    // released pages did; the plugin guards the ability registration itself.
                    $cards[] = isset($map['ai']) && self::on_plan($map['ai'], $map, $plan) ? self::ai_card($map, $plan) : ['slot' => 'ai_agents'];
                    continue;
                }
                $card = self::section($section, $map, $omit, $plan);
                if ($card) {
                    $cards[] = $card + (isset($section['id']) ? ['sid' => $section['id']] : []);
                    // old deep links scroll to it
                }
            }
            if ($cards && array_filter($cards, function ($c) {
                return !isset($c['slot']);
            })) {
                $tabs[$tab['id']] = $cards;
            }
        }
        return [
            'tabs' => $tabs,
            'nonce' => [
                'action' => self::plan_text($map['nonce'], $plan),
                // some Lite builds check a different nonce
                'field' => $map['nonce_field'],
            ],
            'always' => !empty($map['always_effects']),
            // Save posts even unchanged (settings.js)
            'rail' => isset($map['rail']) ? $map['rail'] + ['urls' => ['upgrade' => self::utm($map['urls']['upgrade'], 'upgrade'), 'demo' => self::utm($map['urls']['demo'], 'footer-banner', 'try-demo'), 'features' => self::utm($map['urls']['features'], 'footer-banner', 'features')]] : null,
        ];
    }
    /**
     * Every control key in the schema (for the map check).
     *
     * @param array $schema Shared schema.
     * @return string[]
     */
    public static function keys(array $schema)
    {
        $keys = [];
        $walk = function (array $controls) use (&$walk, &$keys) {
            foreach ($controls as $c) {
                $keys[] = isset($c['key']) ? $c['key'] : (isset($c['id']) ? $c['id'] : '');
                if (isset($c['controls'])) {
                    $walk($c['controls']);
                }
            }
        };
        foreach ($schema['tabs'] as $tab) {
            foreach ($tab['sections'] as $section) {
                $keys[] = $section['id'];
                $walk(isset($section['controls']) ? $section['controls'] : []);
            }
        }
        return array_values(array_filter(array_unique($keys)));
    }
    /**
     * Insert the map's plugin-only controls (and new sections) into the schema.
     *
     * @param array $schema Schema.
     * @param array $extras Map `extra` entries.
     * @return array
     */
    private static function add_extras(array $schema, array $extras)
    {
        foreach ($extras as $extra) {
            foreach ($schema['tabs'] as &$tab) {
                if ($tab['id'] !== $extra['tab']) {
                    continue;
                }
                $found = \false;
                foreach ($tab['sections'] as &$section) {
                    if ($section['id'] === $extra['section']) {
                        $section['controls'] = self::insert_after(isset($section['controls']) ? $section['controls'] : [], $extra['after'], $extra['control']);
                        $found = \true;
                    }
                }
                unset($section);
                if (!$found) {
                    $new = isset($extra['new_section']) ? $extra['new_section'] : ['id' => $extra['section']];
                    $new['controls'] = [$extra['control']];
                    $after = isset($new['after']) ? $new['after'] : null;
                    unset($new['after']);
                    $tab['sections'] = self::insert_after($tab['sections'], $after, $new);
                }
            }
            unset($tab);
        }
        return $schema;
    }
    /**
     * Insert a control after the one with key/id $after (null: first).
     *
     * @param array       $controls Controls.
     * @param string|null $after    Key.
     * @param array       $control  Control.
     * @return array
     */
    private static function insert_after(array $controls, $after, array $control)
    {
        if (null === $after) {
            array_unshift($controls, $control);
            return $controls;
        }
        foreach ($controls as $i => $c) {
            if (self::key($c) === $after) {
                array_splice($controls, $i + 1, 0, [$control]);
                return $controls;
            }
        }
        $controls[] = $control;
        return $controls;
    }
    /**
     * Control key or group id.
     *
     * @param array $c Control.
     * @return string
     */
    private static function key(array $c)
    {
        return isset($c['key']) ? $c['key'] : (isset($c['id']) ? $c['id'] : '');
    }
    /**
     * Copy with tokens filled, through the sb-common text domain.
     *
     * @param string $text Schema copy.
     * @return string
     */
    private static function t($text)
    {
        return strtr(__($text, 'sb-common'), self::$tokens);
        // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- schema copy, see README.md.
    }
    /**
     * Whether an item shows on this plan.
     *
     * @param array  $item Schema item.
     * @param array  $map  Map.
     * @param string $plan Plan.
     * @return bool
     */
    private static function on_plan(array $item, array $map, $plan)
    {
        if (isset($item['requires']) && !self::requires_met($item['requires'])) {
            return \false;
            // a license tier feature the released page checked (YouTube Single Videos: convert_videos_to_cpt)
        }
        $need = isset($item['plan']) ? $item['plan'] : null;
        $key = self::key($item);
        if (isset($map['plan'][$key])) {
            $need = $map['plan'][$key];
        }
        if (null === $need) {
            return \true;
        }
        return ('free' === $need) === ('free' === $plan);
    }
    /**
     * Whether a plugin call answers a list holding the needed value: [ 'call' => spec, 'has' => value ].
     *
     * @param array $req Requirement.
     * @return bool
     */
    public static function requires_met(array $req)
    {
        return in_array($req['has'], (array) self::call($req['call']), \true);
    }
    /**
     * Copy that may differ per plan.
     *
     * @param string|array $text Text or plan => text.
     * @param string       $plan Plan.
     * @return string
     */
    private static function plan_text($text, $plan)
    {
        return is_array($text) ? $text[$plan] : $text;
    }
    /**
     * Section => card.
     *
     * @param array  $section Section.
     * @param array  $map     Map.
     * @param array  $omit    Omitted keys (flipped).
     * @param string $plan    Plan.
     * @return array|null
     */
    private static function section(array $section, array $map, array $omit, $plan)
    {
        if (!self::on_plan($section, $map, $plan)) {
            return null;
        }
        if (isset($section['gate']) && !self::call($section['gate'])) {
            return null;
            // the plugin's own license gate (Facebook Events Sync)
        }
        $card = ['items' => []];
        if (isset($map['sections'][$section['id']])) {
            $section = $map['sections'][$section['id']] + $section;
            // the plugin's own mockup copy
        }
        if (isset($section['label'])) {
            $card['title'] = self::t($section['label']);
        }
        if (isset($section['description'])) {
            $card['desc'] = self::t($section['description']);
        }
        if (isset($section['variant']) && 'deprecated' === $section['variant']) {
            $card['class'] = 'dep';
        }
        $controls = isset($section['controls']) ? $section['controls'] : [];
        $reveal = null;
        $readonly = isset($card['class']) && 'dep' === $card['class'];
        foreach ($controls as $control) {
            $key = self::key($control);
            if (isset($omit[$key]) || !self::on_plan($control, $map, $plan)) {
                continue;
            }
            if ($readonly) {
                $control['readonly'] = \true;
                // display only; saved values, custom code included, keep their frontend effect
            }
            $item = self::item($control, $map, $plan);
            if (!$item) {
                continue;
            }
            $parent = isset($control['condition']) ? key($control['condition']) : null;
            if (isset($item['__rows']) && !$parent) {
                foreach ($item['__rows'] as $sub) {
                    $card['items'][] = $sub;
                }
                continue;
            }
            if ($parent && $reveal && $reveal['parent'] === $parent) {
                // A conditional row list (Facebook calendar integrations) joins the open band too.
                $rows = isset($item['__rows']) ? $item['__rows'] : [$item];
                $card['items'][$reveal['index']]['rows'] = array_merge($card['items'][$reveal['index']]['rows'], $rows);
                continue;
            }
            if ($parent) {
                // Revealer: the parent switch opens a tinted band of children.
                foreach ($card['items'] as &$prev) {
                    foreach (isset($prev['controls']) ? $prev['controls'] : [] as $ci => $c) {
                        if (in_array($c['type'], ['switch', 'button'], \true) && isset($c['key']) && $c['key'] === $parent) {
                            $prev['controls'][$ci]['reveals'] = 'sb-rev-' . $parent;
                        }
                    }
                }
                unset($prev);
                $card['items'][] = ['type' => 'reveal', 'id' => 'sb-rev-' . $parent, 'rows' => isset($item['__rows']) ? $item['__rows'] : [$item]];
                $reveal = ['parent' => $parent, 'index' => count($card['items']) - 1];
                continue;
            }
            $reveal = null;
            $card['items'][] = $item;
        }
        if ($readonly) {
            // Deprecated card: an item shows only while its stored value differs from the released default
            // (rows with no stored field stay). The card shows while any item does, or a reset backup exists,
            // and then always carries the Reset/Restore row.
            $all = $card['items'];
            $kept = [];
            $shown = \false;
            foreach ($all as $it) {
                $f = SettingsPage::deprecated_fields([$it]);
                if (!$f) {
                    $kept[] = $it;
                    // a link row (X app): shown with the card, never keeps it alone
                } elseif (array_filter($f, [SettingsPage::class, 'differs'])) {
                    $kept[] = $it;
                    $shown = \true;
                }
            }
            $reset = self::reset_row($all, $map, $shown);
            $card['items'] = $reset ? array_merge($kept, [$reset]) : [];
        }
        if (!$card['items']) {
            return null;
            // A heading or a footer strip alone is not a card.
        }
        $footers = array_merge(isset($section['footer']) ? $section['footer'] : [], isset($map['footer'][$section['id']]) ? $map['footer'][$section['id']] : []);
        foreach ($footers as $footer) {
            // Annotation: the WPCode strip shows only while WPCode is missing.
            if (!self::on_plan($footer, $map, $plan) || !empty($footer['wpcode']) && self::wpcode_active()) {
                continue;
            }
            $card['items'][] = ['type' => 'upstrip', 'text' => self::t($footer['label']), 'url' => isset($footer['url']) ? $footer['url'] : (empty($footer['wpcode']) ? self::utm($map['urls']['upgrade'], 'upgrade') : admin_url('plugin-install.php?s=wpcode&tab=search&type=term'))];
        }
        return $card;
    }
    /**
     * Deprecated card: Reset to defaults while a value differs from its default, Restore while a backup exists.
     *
     * @param array $items Card items.
     * @param array $map   Map (`reset_note`: an extra confirm line when one of its fields is reset).
     * @param bool  $shown Whether the card shows any item.
     * @return array|null Row (a button that does not apply is shown disabled), or null when there is no card.
     */
    private static function reset_row(array $items, array $map, $shown = \false)
    {
        $changed = array_filter(SettingsPage::deprecated_fields($items), [SettingsPage::class, 'differs']);
        $backup = get_option(SettingsPage::BACKUP . self::$plugin);
        if (!$shown && !$changed && empty($backup['values'])) {
            return null;
            // no item shown and nothing to restore: no card
        }
        $action = 'sb_settings_deprecated_' . self::$plugin;
        $buttons = [];
        $notes = [];
        if ($changed) {
            /* translators: %s: comma separated setting names */
            $ask = sprintf(__('Reset these deprecated settings to their defaults? %s. A backup is kept, so you can restore them.', 'sb-common'), implode(', ', array_unique(array_filter(array_column($changed, 'label')))));
            if (isset($map['reset_note']) && array_intersect(array_keys($changed), $map['reset_note']['fields'])) {
                $ask .= ' ' . self::t($map['reset_note']['text']);
            }
            $buttons[] = ['type' => 'button', 'text' => __('Reset to defaults', 'sb-common'), 'style' => 'quiet', 'ajax' => $action, 'args' => ['op' => 'reset'], 'confirm' => $ask, 'done' => __('Deprecated settings reset.', 'sb-common'), 'reload' => \true];
        } else {
            // Always shown, so the user can find it: frozen until a setting leaves its default.
            $buttons[] = ['type' => 'button', 'text' => __('Reset to defaults', 'sb-common'), 'style' => 'quiet', 'disabled' => \true];
            $notes[] = __('All deprecated settings are at their defaults.', 'sb-common');
        }
        if (is_array($backup) && !empty($backup['values'])) {
            /* translators: %s: date and time of the reset */
            $ask = sprintf(__('Restore the deprecated settings as they were before the reset on %s?', 'sb-common'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $backup['time']));
            $buttons[] = ['type' => 'button', 'text' => __('Restore', 'sb-common'), 'style' => 'quiet', 'ajax' => $action, 'args' => ['op' => 'restore'], 'confirm' => $ask, 'done' => __('Deprecated settings restored.', 'sb-common'), 'reload' => \true];
        } else {
            $buttons[] = ['type' => 'button', 'text' => __('Restore', 'sb-common'), 'style' => 'quiet', 'disabled' => \true];
            $notes[] = __('Nothing to restore yet.', 'sb-common');
        }
        return ['label' => __('Reset deprecated settings', 'sb-common'), 'desc' => implode(' ', array_merge([__('Puts the settings in this card back to their defaults. Restore brings back the values from before the last reset.', 'sb-common')], $notes)), 'controls' => $buttons];
    }
    /**
     * Row-level control => render item.
     *
     * @param array  $control Control.
     * @param array  $map     Map.
     * @param string $plan    Plan.
     * @return array|null
     */
    private static function item(array $control, array $map, $plan)
    {
        if ('custom' === $control['type']) {
            return self::component($control, $map);
        }
        if ('toggle_list' === $control['type']) {
            return self::toggle_list($control);
        }
        if (isset($map['copy'][self::key($control)])) {
            $control = $map['copy'][self::key($control)] + $control;
            // the plugin's own mockup copy
        }
        // Annotation: the WPConsent row shows only while no consent plugin is detected.
        if ('install_wpconsent' === self::key($control) && self::consent_detected()) {
            return null;
        }
        // No library snippets exist for this plugin and plan (no map 'wpcode' tag): the row does not promise any.
        if ('install_wpcode' === self::key($control) && isset($control['help']) && '' === self::wpcode_tag($map, $plan)) {
            $control['help'] = str_replace(' Ready-made Smash Balloon snippets appear here once WPCode is active.', '', $control['help']);
        }
        // Annotation: once WPCode is active the row says so and lists the plugin's library snippets, as the old Code Snippets tab did.
        if ('install_wpcode' === self::key($control) && self::wpcode_active() && empty($control['snippets_done'])) {
            $main = self::item(['label' => 'WPCode snippets', 'help' => 'Add custom CSS and JavaScript for your feeds as managed snippets.', 'snippets_done' => \true] + $control, $map, $plan);
            $rows = $main ? [$main] : [];
            foreach (self::wpcode_snippets($map, $plan) as $snippet) {
                $rows[] = ['label' => (string) $snippet['title'], 'desc' => esc_html(isset($snippet['note']) ? (string) $snippet['note'] : ''), 'controls' => [['type' => 'button', 'key' => 'wpcode_snippet', 'text' => empty($snippet['installed']) ? __('Use snippet', 'sb-common') : __('Edit snippet', 'sb-common'), 'url' => html_entity_decode((string) $snippet['install'])]]];
            }
            return ['__rows' => $rows];
        }
        $row = [];
        if (isset($control['label'])) {
            $row['label'] = self::t($control['label']);
        }
        if (isset($control['help'])) {
            $row['desc'] = self::t(self::plan_text($control['help'], $plan));
        }
        if ('clear_cache' === self::key($control) && isset($row['desc'])) {
            $row['desc'] .= ' <span class="was">' . esc_html__('Formerly “Clear All Caches.”', 'sb-common') . '</span>';
            // every mockup names the old button
        }
        if (isset($control['link'])) {
            // Doc link after the sub copy; maps and schema hold plain text, markup is built here.
            // The plugin name never breaks mid-name: its spaces are non-breaking, so it wraps whole with the arrow.
            $href = self::utm('gdpr_doc' === $control['link']['href'] ? $map['urls']['gdpr_doc'] : $control['link']['href'], 'docs');
            $row['desc'] = (isset($row['desc']) ? $row['desc'] . ' ' : '') . '<a class="doclink' . (empty($control['link']['newline']) ? '' : ' nl') . '" href="' . esc_url($href) . '" target="_blank" rel="noopener">' . self::nowrap_tail(str_replace(esc_html($map['name']), str_replace(' ', '&nbsp;', esc_html($map['name'])), esc_html(self::t($control['link']['label']))), '{{icon:arrow}}') . '</a>';
        }
        if ('gdpr' === self::key($control) && isset($map['gdpr_notice'], $map['bind']['gdpr'])) {
            // The released per-option GDPR help: the text under the select follows the chosen value (settings.js).
            $row['gdpr'] = self::gdpr_notice($map['gdpr_notice'], $plan);
            $gv = SettingsPage::display_value(['type' => 'select', 'field' => $map['bind']['gdpr']]);
            $flip = isset($map['bind']['gdpr']['values']) ? array_flip($map['bind']['gdpr']['values']) : [];
            $row['gdpr']['value'] = isset($flip[$gv]) ? (string) $flip[$gv] : $gv;
            // Social Wall stores 'automatic' for the 'auto' option
            $row['desc'] = substr($row['desc'], strpos($row['desc'], '<a class="doclink'));
            // the per-option text replaces the static help, the doc link stays
        }
        if (isset($control['badge'])) {
            $row['badge'] = [$control['badge']['variant'], self::t($control['badge']['label'])];
        }
        if (!empty($control['nextcheck']) && isset($map['cron'])) {
            $row['nextcheck'] = $map['cron'];
            if (isset($map['cron_tz'])) {
                $tz = SettingsPage::stored($map['cron_tz']);
                $row['cron_tz'] = $tz ? $tz : (isset($map['cron_tz']['default']) ? $map['cron_tz']['default'] : '');
            }
            $row['desc'] = isset($row['desc']) ? $row['desc'] : '';
        }
        if (isset($control['status'])) {
            $row['rowstatus'] = self::t($control['status']);
        }
        if (isset($control['status_fn'])) {
            // Live status line: a Sources helper by method name (scoping-safe) or a plugin callable spec.
            $status = is_callable([Sources::class, $control['status_fn']]) ? call_user_func([Sources::class, $control['status_fn']]) : self::call($control['status_fn']);
            if (null !== $status && '' !== $status) {
                $row['rowstatus'] = esc_html((string) $status);
            }
        }
        $classes = [];
        if (isset($control['variant']) && 'xsell' === $control['variant']) {
            $classes[] = 'xsell';
            $row['xicon'] = $control['icon'];
        }
        if (!empty($control['full']) && !(!empty($control['code']) && !empty($control['readonly']))) {
            $classes[] = 'full';
            // frozen legacy code shows no box, so its buttons sit on the right as the mockups
        }
        if ('note' === $control['type']) {
            $classes[] = 'note';
        }
        if ($classes) {
            $row['class'] = implode(' ', $classes);
        }
        if ('note' !== $control['type']) {
            $parts = 'group' === $control['type'] ? $control['controls'] : [$control];
            if (!empty($control['readonly'])) {
                $parts = self::readonly_all($parts);
            }
            $row['controls'] = self::controls($parts, $map, $plan, isset($row['xicon']) ? $row['xicon'] : null);
            if (!$row['controls']) {
                return null;
            }
            if (self::has_timeset($control)) {
                $row['ctl'] = 'sched';
            }
        }
        return $row;
    }
    /**
     * Mark controls read-only, nested groups included.
     *
     * @param array $controls Controls.
     * @return array
     */
    private static function readonly_all(array $controls)
    {
        foreach ($controls as &$c) {
            $c['readonly'] = \true;
            if (isset($c['controls'])) {
                $c['controls'] = self::readonly_all($c['controls']);
            }
        }
        unset($c);
        return $controls;
    }
    /**
     * Whether a group holds the schedule time picker.
     *
     * @param array $control Control.
     * @return bool
     */
    private static function has_timeset(array $control)
    {
        foreach (isset($control['controls']) ? $control['controls'] : [] as $c) {
            if (isset($c['variant']) && 'timeset' === $c['variant']) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * Inline controls of a row.
     *
     * @param array       $controls Schema controls.
     * @param array       $map      Map.
     * @param string      $plan     Plan.
     * @param string|null $xsell    Cross-sell icon (wpconsent|wpcode) when the row installs a plugin.
     * @return array
     */
    private static function controls(array $controls, array $map, $plan, $xsell = null)
    {
        $out = [];
        foreach ($controls as $c) {
            if (!self::on_plan($c, $map, $plan)) {
                continue;
            }
            $key = self::key($c);
            if (isset($map['copy'][$key]) && 'group' !== $c['type']) {
                $c = $map['copy'][$key] + $c;
                // the plugin's own mockup copy, nested controls too
            }
            $bind = isset($c['bind']) ? $c['bind'] : (isset($map['bind'][$key]) ? $map['bind'][$key] : null);
            $aria = isset($c['ariaLabel']) ? ['label' => self::t($c['ariaLabel'])] : [];
            switch ($c['type']) {
                case 'group':
                    $kids = self::controls($c['controls'], $map, $plan, $xsell);
                    if (!$kids) {
                        break;
                    }
                    if (isset($c['variant']) && 'timeset' === $c['variant']) {
                        $out[] = ['type' => 'timeset', 'controls' => $kids];
                        // The interval select shows the time picker for these stored values.
                        foreach ($out as &$prev) {
                            if ('select' === $prev['type'] && isset($c['condition'][$prev['key']])) {
                                $prev['times'] = self::stored_values($c['condition'][$prev['key']], $prev['values']);
                            }
                        }
                        unset($prev);
                    } else {
                        $out[] = ['type' => 'group', 'pre' => self::t($c['prefix']), 'controls' => $kids];
                    }
                    break;
                case 'toggle':
                    if (isset($bind['option'])) {
                        // `pro_only`: the Free build never reads it (X image resizing), so Free shows it locked, as the old page did.
                        // No `locked_on_unless` there either: Free has no resizing to keep on.
                        $free_lock = !empty($bind['pro_only']) && 'free' === $plan;
                        // Released Free had no model on that checkbox, so it showed off whatever is stored (an old save default
                        // can hold true). Display only: a read-only switch is never in the save set, so the stored value stays.
                        $out[] = ['type' => 'switch', 'key' => $key, 'field' => $free_lock ? ['default' => \false] + $bind : $bind, 'readonly' => !empty($c['readonly']) || $free_lock, 'shown_off' => $free_lock] + $aria + (isset($bind['locked_on_unless']) && !$free_lock ? ['lock' => [$map['bind'][$bind['locked_on_unless'][0]], $bind['locked_on_unless'][1]]] : []);
                    }
                    break;
                case 'select':
                    if (isset($c['param'])) {
                        $out[] = ['type' => 'select', 'param' => $c['param'], 'options' => 'feeds' === $c['options'] || isset($c['options']['source']) ? [] : self::option_list($c['options'], []), 'feeds' => 'feeds' === $c['options'] ? $map['feeds_table'] : null, 'source' => isset($c['options']['source']) ? $c['options']['source'] : null, 'source_placeholder' => isset($c['options']['placeholder']) ? self::t($c['options']['placeholder']) : ''] + $aria;
                        break;
                    }
                    if (isset($bind['option'])) {
                        $values = isset($bind['values']) ? $bind['values'] : [];
                        $out[] = [
                            'type' => 'select',
                            'key' => $key,
                            'field' => $bind,
                            // The map can add options only this plugin stores (X: every 2 hours).
                            'options' => self::option_list(array_merge(isset($c['options']) ? $c['options'] : [], isset($bind['options']) ? $bind['options'] : []), $values),
                            'values' => $values,
                            'class' => isset($c['class']) ? $c['class'] : ('am' === (isset($c['options'][0]['value']) ? $c['options'][0]['value'] : '') ? 'ampm' : null),
                            'readonly' => !empty($c['readonly']),
                        ] + $aria;
                    }
                    break;
                case 'text':
                case 'number':
                case 'email':
                case 'textarea':
                    if (isset($c['param'])) {
                        // Posted with the row's action through the plugin's own AJAX, never saved directly.
                        $out[] = ['type' => 'input', 'input' => !empty($c['masked']) ? 'password' : 'text', 'masked' => !empty($c['masked']), 'param' => $c['param'], 'shown' => isset($c['value']) ? (string) SettingsPage::stored($c['value']) : '', 'placeholder' => isset($c['placeholder']) ? self::t($c['placeholder']) : null] + $aria;
                        break;
                    }
                    if (isset($bind['option'])) {
                        $out[] = ['type' => 'input', 'input' => !empty($c['masked']) ? 'password' : ('textarea' === $c['type'] ? 'text' : $c['type']), 'masked' => !empty($c['masked']), 'field' => $bind, 'placeholder' => isset($c['placeholder']) ? self::t($c['placeholder']) : null, 'readonly' => !empty($c['readonly']), 'max' => isset($c['max']) ? (int) $c['max'] : null] + $aria;
                    }
                    break;
                case 'status':
                    if (isset($bind['text'])) {
                        $text = is_array($bind['text']) ? isset($bind['text'][$plan]) ? $bind['text'][$plan] : reset($bind['text']) : $bind['text'];
                        $out[] = ['type' => 'status', 'text' => self::t($text)];
                    }
                    break;
                case 'action':
                    $button = self::action($c, $bind, $xsell);
                    if ($button && !empty($bind['pro_only']) && 'free' === $plan) {
                        $button['disabled'] = \true;
                        // as the `pro_only` switch: X Free Reset storage, locked as released
                    }
                    if ($button && isset($bind['cap']) && !current_user_can(apply_filters($bind['cap'][1], current_user_can($bind['cap'][0]) ? $bind['cap'][0] : 'manage_options'))) {
                        // The handler would refuse this user (it checks another capability than the menu): never an Export that fails.
                        $button['disabled'] = \true;
                        $out[] = ['type' => 'status', 'text' => self::t('Admins only.')];
                    }
                    if ($button && !empty($c['code']) && isset($bind['copy'])) {
                        // Legacy custom code: shown in full, read-only (the deprecated card), and it still runs.
                        $out[] = ['type' => 'input', 'input' => 'code', 'field' => $bind['copy'], 'readonly' => !empty($c['readonly']) || !empty($bind['frozen']) || !current_user_can('unfiltered_html'), 'plain' => !empty($bind['plain'])] + $aria;
                    }
                    if ($button) {
                        $out[] = $button;
                    }
                    if ($button && !empty($c['code']) && isset($bind['copy']) && empty($bind['keep']) && !empty($c['readonly']) && current_user_can('unfiltered_html') && '' !== trim((string) SettingsPage::stored($bind['copy']))) {
                        // Legacy code can leave: Remove empties it on Save, and the frozen row cannot take new code.
                        $out[] = ['type' => 'button', 'text' => self::t('Remove'), 'style' => 'quiet', 'clear' => $bind['copy'], 'confirm' => self::t('Remove this code? It stops loading on your feeds after you save, and it cannot be added back here.')];
                    }
                    break;
            }
        }
        return $out;
    }
    /**
     * Action control => button.
     *
     * @param array       $c     Control.
     * @param array|null  $bind  Binding.
     * @param string|null $xsell Cross-sell plugin.
     * @return array|null
     */
    private static function action(array $c, $bind, $xsell)
    {
        if (isset($c['when_stored_only']) && '' === trim((string) SettingsPage::stored($c['when_stored_only']))) {
            return null;
            // shown only once its value is stored (X Refresh beside Connect, YouTube Remove beside Update)
        }
        if (isset($c['when_stored']) && '' !== trim((string) SettingsPage::stored($c['when_stored']['value']))) {
            // One row, two states: e.g. Reviews API keys show Remove when a key is stored, Add when not.
            $c = $c['when_stored'] + $c;
            if (isset($c['args'])) {
                $bind = array_merge((array) $bind, ['args' => $c['args']]);
            }
        }
        $label = self::t($c['buttonLabel']);
        if (isset($c['variant']) && 'icon' === $c['variant']) {
            if (empty($bind['ajax'])) {
                return null;
            }
            return ['type' => 'iconbutton', 'icon' => $c['icon'], 'title' => $label, 'style' => 'del' === $c['icon'] ? 'del' : null, 'ajax' => $bind['ajax']];
        }
        $button = ['type' => 'button', 'key' => self::key($c), 'text' => $label];
        foreach (['variant' => 'style', 'icon' => 'icon', 'upload' => 'upload', 'download' => 'download'] as $from => $to) {
            // On a cross-sell row the icon and variant belong to the row, not the button.
            if (isset($c[$from]) && !($xsell && in_array($from, ['variant', 'icon'], \true))) {
                $button[$to] = $c[$from];
            }
        }
        if (isset($c['confirm'])) {
            $button['confirm'] = self::t($c['confirm']);
        }
        if (isset($c['done'])) {
            $button['done'] = self::t($c['done']);
            // what the success line says instead of "Done."
        }
        if (!empty($c['reload'])) {
            $button['reload'] = \true;
            // the page state changes (X Remove app)
        }
        if ($xsell) {
            if ('wpcode' === $xsell && self::wpcode_active()) {
                // Annotation: once WPCode is active the button becomes Open WPCode.
                $button['text'] = __('Open WPCode', 'sb-common');
                $button['url'] = admin_url('admin.php?page=wpcode');
            } else {
                // Installs or activates in place, like the old Instagram code-snippets card, then reloads.
                $basename = self::xsell_basename($xsell);
                $action = $basename ? $bind['activate_ajax'][$basename] ?? null : $bind['install_ajax'] ?? null;
                $button['ajax'] = $action ?? ($basename ? 'sb_settings_activate_plugin' : 'sb_settings_install_plugin');
                if (null === $action) {
                    $button['args'] = ['plugin' => $basename ? $basename : self::XSELL[$xsell][1], 'nonce' => wp_create_nonce('sb_about_us_nonce')];
                } elseif (isset($bind['install_url'])) {
                    $button['args'] = ['plugin' => $basename ? $basename : $bind['install_url']];
                }
                $button['reload'] = \true;
                if ('wpconsent' === $xsell) {
                    $button['done'] = __('WPConsent installed and activated.', 'sb-common');
                    // toasted after the reload, the row then hides
                }
                $button['fail'] = __('Could not install it here. Install it from the Plugins screen instead.', 'sb-common');
                if ($basename) {
                    $button['text'] = 'wpcode' === $xsell ? __('Activate WPCode', 'sb-common') : __('Activate WPConsent', 'sb-common');
                }
            }
        } elseif (isset($bind['copy'])) {
            // Annotation: legacy code rows render only while legacy code exists. Copy code stays live.
            if ('' === trim((string) SettingsPage::stored($bind['copy']))) {
                return null;
            }
            $button['copy'] = $bind['copy'];
        } elseif (isset($bind['ajax'])) {
            $button['ajax'] = $bind['ajax'];
            if (isset($bind['args'])) {
                $button['args'] = $bind['args'];
            }
            if (isset($bind['nonce'])) {
                // A handler that checks another nonce than the rest of the plugin (Facebook Lite export).
                $button['args'] = (isset($button['args']) ? $button['args'] : []) + ['nonce' => wp_create_nonce(self::plan_text($bind['nonce'], self::$plan))];
            }
            if (isset($bind['filename'])) {
                $button['download'] = $bind['filename'];
                // e.g. sbr-{collection_id}.json
            }
            if (isset($bind['method'])) {
                $button['method'] = $bind['method'];
                // 'get' for handlers that read $_GET
            }
            if (isset($bind['unwrap'])) {
                $button['unwrap'] = $bind['unwrap'];
                // save this key of the JSON answer, like the old page
            }
            foreach (['no_reply' => 'noreply', 'ok' => 'ok'] as $from => $to) {
                if (isset($bind[$from])) {
                    $button[$to] = $bind[$from];
                    // what a bare "0" means, the answer key that says it worked (settings.js run())
                }
            }
        } elseif (isset($bind['href_fn']) && is_callable(self::real($bind['href_fn'][0]))) {
            // A URL the plugin builds with a fresh nonce (X Site Key connect).
            $button['url'] = call_user_func(self::real($bind['href_fn'][0]), admin_url($bind['href_fn'][1]));
        } elseif (isset($bind['export'])) {
            $button['ajax'] = 'sb_settings_export_' . self::$plugin;
            $button['download'] = \true;
            // the script adds the page nonce
        } elseif (isset($bind['page'])) {
            $button['url'] = admin_url('admin.php?page=' . $bind['page']);
        } elseif (empty($c['reveals'])) {
            return null;
        }
        if (!empty($c['readonly']) && isset($bind['page'])) {
            // Deprecated card, X "Use your own app": frozen and its band of saved keys stays collapsed, as the mockup.
            // The keys are not on the page, so a save never touches them; the builder popup still edits them.
            $button['disabled'] = \true;
            $button['closed'] = \true;
        } elseif (!empty($c['readonly']) && !isset($bind['copy'])) {
            $button['disabled'] = \true;
            // Deprecated card: only Copy code and links stay active.
        }
        if (!empty($c['reveals'])) {
            $button['reveals'] = $c['reveals'];
        }
        return $button;
    }
    /**
     * Schema options => stored value => label, through the map's value mapping.
     * A null mapping drops the option (the plugin has no stored value for it).
     *
     * @param array $options Schema options.
     * @param array $values  Canonical value => stored value.
     * @return array
     */
    private static function option_list(array $options, array $values)
    {
        $out = [];
        foreach ($options as $o) {
            $stored = array_key_exists($o['value'], $values) ? $values[$o['value']] : $o['value'];
            if (null !== $stored) {
                $out[(string) $stored] = self::t($o['label']);
            }
        }
        return $out;
    }
    /**
     * Canonical values => stored values.
     *
     * @param array $canonical Canonical values.
     * @param array $values    Mapping.
     * @return array
     */
    private static function stored_values(array $canonical, array $values)
    {
        $out = [];
        foreach ($canonical as $v) {
            $out[] = (string) (array_key_exists($v, $values) ? $values[$v] : $v);
        }
        return $out;
    }
    /**
     * A plugin class or callable named in a map, without this copy's php-scoper prefix.
     *
     * php-scoper prefixes every namespaced string literal in a scoped vendor, so the copy that owns the
     * shared page would look for `Vendor\\TwitterFeed\\...` instead of the plugin's real class and
     * silently skip the call. The pieces are concatenated so the scoper leaves this lookup alone.
     *
     * @param mixed $name Class, `Class::method` or function name.
     * @return mixed
     */
    public static function real($name)
    {
        static $prefix = null;
        if (null === $prefix) {
            $at = strpos(__NAMESPACE__, 'Smashballoon' . '\\' . 'Framework');
            $prefix = $at ? substr(__NAMESPACE__, 0, $at) : '';
        }
        if (!is_string($name) || '' === $prefix) {
            return $name;
        }
        $name = ltrim($name, '\\');
        return 0 === strpos($name, $prefix) ? substr($name, strlen($prefix)) : $name;
    }
    /**
     * Call a plugin callable named in a map: `fn`, `Class::method`, `fn()->prop->method` or
     * `$global->method` for a method on an object the plugin exposes. Returns null when any step is missing.
     *
     * @param string $spec Callable spec.
     * @param array  $args Arguments.
     * @return mixed
     */
    public static function call($spec, array $args = [])
    {
        $spec = self::real($spec);
        if (\false === strpos($spec, '->')) {
            return is_callable($spec) ? call_user_func_array($spec, $args) : null;
        }
        $parts = explode('->', $spec);
        $method = array_pop($parts);
        $root = array_shift($parts);
        if (0 === strpos($root, 'bare ')) {
            // An instance without running its constructor, for a stateless public method on a class whose
            // constructor registers hooks (Instagram's SBI_Global_Settings::get_license_data).
            $class = self::real(substr($root, 5));
            $object = class_exists($class) ? (new \ReflectionClass($class))->newInstanceWithoutConstructor() : null;
        } elseif (0 === strpos($root, 'new ')) {
            $class = self::real(substr($root, 4));
            $object = class_exists($class) ? new $class() : null;
            // e.g. new Scheduler()->reschedule
        } elseif ('$' === $root[0]) {
            $object = isset($GLOBALS[substr($root, 1)]) ? $GLOBALS[substr($root, 1)] : null;
            // a plugin global, e.g. $sb_instagram_posts_manager
        } else {
            $object = '()' === substr($root, -2) && function_exists(substr($root, 0, -2)) ? call_user_func(substr($root, 0, -2)) : null;
        }
        foreach ($parts as $prop) {
            $object = is_object($object) && isset($object->{$prop}) ? $object->{$prop} : null;
        }
        return is_object($object) && method_exists($object, $method) ? call_user_func_array([$object, $method], $args) : null;
    }
    /**
     * One toggle per item of a plugin list (Facebook Events Sync calendars and sources).
     * `items`: [ call, path, value, label ]; `bind`: option + key; `mode` assoc (key.<value> => bool)
     * or member (value in a list).
     *
     * @param array $control Control.
     * @return array|null `__rows`.
     */
    private static function toggle_list(array $control)
    {
        $spec = $control['items'];
        $data = self::call($spec['call']);
        $list = is_array($data) && isset($data[$spec['path']]) ? (array) $data[$spec['path']] : [];
        $rows = [];
        foreach ($list as $k => $item) {
            $item = (array) $item;
            $value = 'key' === $spec['value'] ? (string) $k : (string) $item[$spec['value']];
            $field = $control['bind'];
            if (isset($control['mode']) && 'member' === $control['mode']) {
                $field['member'] = $value;
            } else {
                $field['key'] .= '.' . $value;
            }
            $controls = [['type' => 'switch', 'key' => $control['key'] . '_' . $value, 'field' => $field]];
            if (isset($control['row_action'])) {
                // One button per item, posting its value (Facebook: Remove imported events per calendar, as the old cards).
                $a = $control['row_action'];
                $controls[] = ['type' => 'button', 'style' => 'quiet', 'text' => self::t($a['buttonLabel']), 'ajax' => $a['ajax'], 'args' => [$a['arg'] => $value], 'confirm' => sprintf(self::t($a['confirm']), (string) $item[$spec['label']]), 'confirm_ok' => self::t($a['buttonLabel'])];
            }
            $rows[] = ['label' => (string) $item[$spec['label']], 'desc' => isset($control['help']) ? self::t($control['help']) : null, 'controls' => $controls];
        }
        if (!$rows && isset($control['empty'])) {
            $rows[] = ['label' => self::t($control['label']), 'desc' => self::t($control['empty']), 'class' => 'note empty'];
            $a = isset($control['empty_action']) ? $control['empty_action'] : null;
            if ($a && current_user_can($a['cap'])) {
                $rows[0]['class'] = 'empty';
                $rows[0]['controls'] = [['type' => 'button', 'text' => self::t($a['buttonLabel']), 'ajax' => $a['ajax'], 'args' => $a['args'], 'reload' => \true]];
            }
        }
        return ['__rows' => $rows];
    }
    /**
     * Background license recheck on view, as some old pages do (Instagram: every 90 days, store the
     * EDD answer and the timestamp). Map `license.recheck`: stamp option, days, `call` spec returning
     * the license data for a key.
     *
     * @param array $lic License map entry.
     * @return void
     */
    private static function license_recheck(array $lic)
    {
        if (empty($lic['recheck']) || empty($lic['data']) || function_exists('wp_doing_ajax') && wp_doing_ajax()) {
            return;
            // the released page rechecked when the screen was viewed, never during a save (AJAX)
        }
        $r = $lic['recheck'];
        $key = trim((string) SettingsPage::stored($lic['key']));
        if ('' === $key || (int) get_option($r['stamp']) > time() - \DAY_IN_SECONDS * (int) $r['days']) {
            return;
        }
        $data = self::call($r['call'], [$key]);
        if (!empty($data) && empty($lic['data']['key'])) {
            update_option($lic['data']['option'], $data);
        }
        update_option($r['stamp'], time());
    }
    /**
     * WPVibe plugin basename (folder vibe-ai), or null when not installed.
     *
     * @return string|null
     */
    /**
     * Cross-sell plugins the settings page installs in place: [ plugin folders, WordPress.org download ].
     */
    const XSELL = ['wpcode' => [['wpcode-premium', 'insert-headers-and-footers'], 'https://downloads.wordpress.org/plugin/insert-headers-and-footers.zip'], 'wpconsent' => [['wpconsent-premium', 'wpconsent-cookies-banner-privacy-suite'], 'https://downloads.wordpress.org/plugin/wpconsent-cookies-banner-privacy-suite.zip']];
    /**
     * Basename of an installed cross-sell plugin (premium first), or null.
     *
     * @param string $xsell wpcode|wpconsent.
     * @return string|null
     */
    public static function xsell_basename($xsell)
    {
        if (!function_exists('get_plugins')) {
            require_once \ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $files = array_keys(get_plugins());
        foreach (self::XSELL[$xsell][0] as $folder) {
            foreach ($files as $file) {
                if (strtok($file, '/') === $folder) {
                    return $file;
                }
            }
        }
        return null;
    }
    /**
     * Escaped text with its last word and a trailing icon kept on one line (the chevron never wraps alone).
     *
     * @param string $text Escaped text.
     * @param string $icon Icon token.
     * @return string
     */
    private static function nowrap_tail($text, $icon)
    {
        $at = strrpos($text, ' ');
        return \false === $at ? '<span class="nw">' . $text . $icon . '</span>' : substr($text, 0, $at + 1) . '<span class="nw">' . substr($text, $at + 1) . $icon . '</span>';
    }
    public static function wpvibe_basename()
    {
        if (!function_exists('get_plugins')) {
            require_once \ABSPATH . 'wp-admin/includes/plugin.php';
        }
        foreach (array_keys(get_plugins()) as $file) {
            if ('vibe-ai' === strtok($file, '/')) {
                return $file;
            }
        }
        return null;
    }
    /**
     * AI Agents card: WPVibe hero (not installed / installed / connected) and MCP Write Access bound to
     * the plugin's own key. Install and activate go through the About Us installer endpoints.
     *
     * @param array $map Map.
     * @return array Card.
     */
    private static function ai_card(array $map, $plan = 'pro')
    {
        $basename = self::wpvibe_basename();
        $state = !$basename ? 'none' : (is_plugin_active($basename) ? 'active' : 'inactive');
        $works = sprintf(
            /* translators: 1: plugin name, 2: WPVibe link */
            __('Manage %1$s from your favorite AI agent.<br>Works through %2$s, a free plugin you install once.', 'sb-common'),
            esc_html($map['name']),
            '<a href="https://wordpress.org/plugins/vibe-ai/" target="_blank" rel="noopener">WPVibe</a>'
        );
        $hero = [
            'type' => 'ai_hero',
            'state' => $state,
            /* translators: %s: plugin name */
            'title' => 'active' === $state ? sprintf(__('WPVibe is connected to %s.', 'sb-common'), $map['name']) : sprintf(__('Use %s with Claude, ChatGPT and more.', 'sb-common'), $map['name']),
            /* translators: %s: plugin name */
            'desc' => 'active' === $state ? sprintf(__('Manage %s from your favorite AI agent.<br>Connect Claude, ChatGPT, Cursor or any MCP client in WPVibe.', 'sb-common'), esc_html($map['name'])) : $works,
            /* translators: %s: Plugins screen URL */
            'error' => sprintf(__('Couldn’t install WPVibe. <a href="%s">Install it from the Plugins screen</a> instead.', 'sb-common'), esc_url(admin_url('plugins.php'))),
        ];
        if ('active' === $state) {
            $hero['button'] = ['type' => 'button', 'text' => __('Open WPVibe', 'sb-common'), 'url' => admin_url('admin.php?page=vibe-ai')];
        } elseif (version_compare(get_bloginfo('version'), '6.0', '<')) {
            // WPVibe (vibe-ai) requires WordPress 6.0 (wordpress.org "Requires at least"): it would install but never activate.
            $hero['desc'] .= '<br>' . esc_html__('WPVibe needs WordPress 6.0 or newer.', 'sb-common');
        } else {
            $hero['button'] = ['type' => 'button', 'style' => 'primary aiinstall', 'text' => 'none' === $state ? __('Install WPVibe for free', 'sb-common') : __('Activate WPVibe', 'sb-common'), 'ajax' => 'none' === $state ? 'sb_settings_install_plugin' : 'sb_settings_activate_plugin', 'args' => ['plugin' => 'none' === $state ? 'https://downloads.wordpress.org/plugin/vibe-ai.zip' : $basename, 'nonce' => wp_create_nonce('sb_about_us_nonce')]];
        }
        $items = [$hero];
        if (isset($map['ai']['write'])) {
            $items[] = [
                'label' => __('MCP Write Access', 'sb-common'),
                /* translators: %s: plugin name */
                'desc' => sprintf(__('This will allow your AI agent to make changes to %s.', 'sb-common'), esc_html($map['name'])),
                'class' => 'aiwrite',
                // Sent only when flipped here, so a stale tab cannot switch back on access another tab turned off.
                'controls' => [['type' => 'switch', 'key' => 'ai_write', 'field' => $map['ai']['write'], 'changed_only' => \true]],
            ];
        }
        // No Pro upsell strip on the Lite card: not in the mockups (user decision, 2026-11-25).
        return ['title' => __('AI Agents', 'sb-common'), 'class' => 'aicard', 'items' => $items];
    }
    /**
     * Whether the WordPress Abilities API is available.
     *
     * @return bool
     */
    public static function abilities_api()
    {
        $fn = 'wp_register_ability';
        // Variable, not literal: php-scoper prefixes function_exists() literals.
        return function_exists($fn);
    }
    /**
     * Whether WPCode is active.
     *
     * @return bool
     */
    private static function wpcode_active()
    {
        $fn = 'wpcode';
        // Variable, not literal: php-scoper prefixes function_exists() literals.
        return function_exists($fn);
    }
    /**
     * WPCode library tag of this plugin's snippets on this plan, '' when it has none.
     *
     * @param array  $map  Map. 'wpcode' is the library tag, or [ tag, the only plan that listed them ].
     * @param string $plan Plan.
     * @return string
     */
    private static function wpcode_tag(array $map, $plan)
    {
        $tag = empty($map['wpcode']) ? [] : (array) $map['wpcode'];
        return !$tag || isset($tag[1]) && $plan !== $tag[1] ? '' : (string) $tag[0];
    }
    /**
     * Smash Balloon library snippets WPCode offers for this plugin (map 'wpcode' tag), as the old Code Snippets tab listed them.
     *
     * @param array  $map  Map. 'wpcode' is the library tag, or [ tag, the only plan that listed them ].
     * @param string $plan Plan.
     * @return array[]
     */
    private static function wpcode_snippets(array $map, $plan)
    {
        $fn = 'wpcode_get_library_snippets_by_username';
        // Variable, not literal: php-scoper prefixes function_exists() literals.
        $tag = self::wpcode_tag($map, $plan);
        if ('' === $tag || !function_exists($fn)) {
            return [];
        }
        return array_values(array_filter((array) $fn('smashballoon'), static function ($snippet) use ($tag) {
            return isset($snippet['tags'], $snippet['title'], $snippet['install']) && is_array($snippet['tags']) && in_array($tag, $snippet['tags'], \true);
        }));
    }
    /**
     * The released GDPR help per option, in the plugin's own text domain and words (map 'gdpr_notice').
     *
     * @param array  $n    Map gdpr_notice: domain, yes, no, auto_none (+ auto_none_args, auto_none_link), detect, auto_active, limited, none_everywhere, limited_when_detected.
     * @param string $plan Plan.
     * @return array value => [ text (html), detected (plugin name), limited (bool) ], plus limited => [ label, headline, items ].
     */
    private static function gdpr_notice(array $n, $plan)
    {
        $d = $n['domain'];
        $pick = function ($v) use ($plan) {
            return is_array($v) && isset($v['free']) ? $v['free' === $plan ? 'free' : 'pro'] : $v;
            // every paid tier has the Pro copy
        };
        $tr = function ($text) use ($d, $pick) {
            return translate($pick($text), $d);
            // phpcs:ignore WordPress.WP.I18n -- the plugin's released strings and domain.
        };
        // Maps hold no markup: {a} and {/a} rebuild the released msgid's link, so its translation still matches.
        $link = ['{a}' => '<a' . $pick($n['auto_none_link']) . '>', '{/a}' => '</a>'];
        $none = translate(strtr($pick($n['auto_none']), $link), $d);
        // phpcs:ignore WordPress.WP.I18n -- as above.
        $none = isset($n['auto_none_args']) ? vsprintf($none, array_map(function ($a) use ($link) {
            return strtr($a, $link);
        }, $pick($n['auto_none_args']))) : $none;
        $active = isset($n['detect']) ? self::call($n['detect']) : \false;
        $auto = $active ? ['detected' => (string) $active, 'text' => isset($n['auto_active']) ? esc_html($tr($n['auto_active'])) : '', 'limited' => !empty($n['limited_when_detected'])] : ['text' => $none];
        if ($active && isset($n['auto_warning'])) {
            $auto['text'] .= (string) self::call($n['auto_warning']);
            // plugin HTML: the released 'images load before consent' warning
        }
        $out = ['auto' => $auto, 'yes' => ['text' => esc_html($tr($n['yes'])), 'limited' => \true], 'no' => ['text' => esc_html($tr($n['no']))], 'limited' => [
            'label' => $tr('What will be limited?'),
            'headline' => '' === $n['limited']['headline'] ? '' : $tr($n['limited']['headline']),
            // YouTube's list has no headline
            'items' => array_map($tr, $pick($n['limited']['items'])),
        ]];
        if (!$active && !empty($n['none_everywhere'])) {
            $out['yes'] = $out['no'] = $auto;
            // Social Wall: without a consent plugin every option shows the no-plugin text
        }
        return $out;
    }
    /**
     * Whether a consent plugin is active: WPConsent, CookieYes, Complianz, Cookiebot, Borlabs, Real Cookie Banner, Cookie Notice.
     *
     * @return bool
     */
    private static function consent_detected()
    {
        $cookiebot = 'Cookiebot_WP';
        // Variables, not literals: php-scoper prefixes class_exists() literals, so neither was ever found.
        $notice = 'Cookie_Notice';
        return defined('WPCONSENT_VERSION') || defined('CLI_VERSION') || defined('CKY_APP_ASSETS_URL') || defined('cmplz_plugin') || class_exists($cookiebot) || defined('BORLABS_COOKIE_VERSION') || defined('RCB_FILE') || class_exists($notice);
    }
    /**
     * Custom components.
     *
     * @param array $control Control.
     * @param array $map     Map.
     * @return array|null
     */
    private static function component(array $control, array $map)
    {
        switch ($control['component']) {
            case 'data_sharing':
                // Pro builds lock data sharing on; the old pages showed this read-only notice (kept, not in the mockup).
                $consent = \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Consent\ConsentManager::class;
                if (!class_exists($consent)) {
                    return null;
                }
                $slug = isset($map['consent_slug']) ? $map['consent_slug'] : self::$plugin;
                $link = function ($type, $text) use ($consent, $slug) {
                    return '<a class="doclink" href="' . esc_url($consent::link_url('settings', $type, $slug)) . '" target="_blank" rel="noopener">' . esc_html($text) . '</a>';
                };
                $links = '<span class="desclinks">' . $link('permissions', __('What data is collected?', 'sb-common')) . ' · ' . $link('terms', __('Terms and conditions', 'sb-common')) . ' · ' . $link('privacy', __('Privacy', 'sb-common')) . '</span>';
                if (!$consent::is_locked_by_pro()) {
                    // Lite: the two toggles the old Debug tab had, on the shared sb-common consent options.
                    // Notifications follow data sharing (on and fixed while data sharing is on), as before. A `lock`, not a
                    // load-time readonly: turning data sharing off frees the switch at once, and one save can carry both.
                    // `explicit`: only a change the user made on this page is saved; a stale page never rewrites consent (the released saves never carried it).
                    $dsc = (bool) get_option($consent::OPT_DSC, \false);
                    return ['__rows' => [[
                        'label' => __('Data sharing', 'sb-common'),
                        'desc' => esc_html(__('Lets this plugin contact Smash Balloon, for example to fetch in-plugin notices, and share limited, non-sensitive usage data. Separate from the weekly Usage tracking report. We never collect your feed content or your visitors’ personal information.', 'sb-common')) . $links,
                        // D-04: says what it does, unlike Usage tracking
                        'controls' => [['type' => 'switch', 'key' => 'consent_dsc', 'changed_only' => \true, 'explicit' => \true, 'field' => ['option' => $consent::OPT_DSC, 'on' => '1', 'off' => '']]],
                    ], ['label' => __('In-plugin notifications', 'sb-common'), 'desc' => esc_html(__('We send you in-plugin notifications about updates, fixes, and new features.', 'sb-common')), 'controls' => [['type' => 'switch', 'key' => 'consent_notif', 'lock' => [['option' => $consent::OPT_DSC, 'on' => '1', 'off' => ''], ''], 'changed_only' => \true, 'explicit' => \true, 'field' => ['option' => $consent::OPT_NOTIF, 'on' => '1', 'off' => '', 'default' => $dsc ? '1' : '']]]]]];
                }
                return ['label' => __('Data sharing', 'sb-common'), 'desc' => esc_html(__('To keep your Smash Balloon plugins secure and up to date, we collect limited, anonymised usage data. We never collect your feed content or your visitors’ personal information. We’ll also send you occasional in-plugin notifications about updates, fixes, and new features.', 'sb-common')) . $links, 'class' => 'note'];
            case 'option_accounts':
                // Accounts kept in an array option (YouTube connected_accounts): live name, remove one, connect.
                $b = $control['bind'];
                // `single`: one account kept as flat keys of the option (X Pro ctf_options), connected while its `id` key is set.
                $accounts = empty($b['single']) ? array_filter((array) SettingsPage::stored(['option' => $b['option'], 'key' => $b['key']]), 'is_array') : array_filter([(array) SettingsPage::stored(['option' => $b['option']])], function ($a) use ($b) {
                    return !empty($a[$b['id']]);
                });
                $connect = isset($b['connect_fn']) && is_callable(self::real($b['connect_fn'][0])) ? call_user_func(self::real($b['connect_fn'][0]), admin_url($b['connect_fn'][1])) : '';
                if (isset($b['connect_base']) && defined($b['connect_base'])) {
                    $connect = constant($b['connect_base']) . admin_url($b['connect_page']);
                    // X Pro: the relay URL + this page, as its old Connect built it
                }
                if (empty($b['single'])) {
                    // Every stored account as a source card, as the old Sources list showed them (YouTube SourcesSection.js), each removable.
                    return ['__rows' => [['label' => self::t($control['label']), 'desc' => self::t($control['help_empty'])], ['type' => 'sources', 'list' => Sources::accounts($accounts, $map['feeds_table'], $b), 'feeds' => $map['feeds_table'], 'delete_action' => $b['remove'], 'shortcode' => isset($b['shortcode']) ? $b['shortcode'] : null, 'edit_url' => isset($b['builder']) ? admin_url('admin.php?page=' . $b['builder'] . '&feed_id=') : '', 'add_url' => $connect]]];
                }
                $account = reset($accounts);
                $row = ['label' => self::t($control['label'])];
                $can = !isset($b['connect_plan']) || self::$plan === $b['connect_plan'];
                // X Free: no Connect/Change there
                if (!$account && !$can) {
                    return null;
                }
                if ($account) {
                    $row['desc'] = strtr(self::t($control['help']), ['{account}' => esc_html(isset($account[$b['name']]) ? $account[$b['name']] : '')]);
                    $row['controls'] = [['type' => 'button', 'text' => self::t($control['buttonLabel']), 'url' => $connect], ['type' => 'iconbutton', 'icon' => 'del', 'style' => 'del', 'title' => self::t($control['removeLabel']), 'ajax' => $b['remove'], 'args' => !empty($b['single']) ? isset($b['args']) ? $b['args'] : [] : ['account_id' => isset($account[$b['id']]) ? $account[$b['id']] : key($accounts)], 'confirm' => sprintf(isset($control['confirm']) ? self::t($control['confirm']) : __('Disconnect %s? Channel feeds stop using this account.', 'sb-common'), isset($account[$b['name']]) ? $account[$b['name']] : ''), 'confirm_ok' => self::t($control['removeLabel']), 'noreply' => isset($b['no_reply']) ? $b['no_reply'] : null]];
                    if (!$can) {
                        array_shift($row['controls']);
                    }
                } else {
                    $row['desc'] = self::t($control['help_empty']);
                    $row['controls'] = [['type' => 'button', 'text' => self::t($control['connectLabel']), 'url' => $connect]];
                }
                return $row;
            case 'license':
                $lic = $map['license'];
                self::license_recheck($lic);
                $main = ['type' => 'license', 'product' => $map['product'], 'status' => $lic['status'], 'key' => $lic['key'], 'state' => isset($lic['state']) ? $lic['state'] : null, 'data' => isset($lic['data']) ? $lic['data'] : null, 'actions' => $lic['actions'], 'args' => isset($lic['args']) ? $lic['args'] : [], 'remove' => isset($lic['remove']) ? $lic['remove'] : null, 'lrow' => !isset($lic['lrow']) || $lic['lrow'], 'lite_key' => !empty($lic['lite_key']), 'install' => !empty($lic['install']), 'lite_badge' => !empty($lic['lite_badge']), 'recheck_always' => !empty($lic['recheck_always']), 'inactive' => isset($lic['inactive']) ? $lic['inactive'] : null, 'upgrade_inactive' => !empty($lic['upgrade_inactive']), 'status_text' => isset($lic['status_text']) ? array_map([__CLASS__, 't'], $lic['status_text']) : [], 'msgs' => isset($lic['msgs']) ? array_map(function ($m) {
                    return is_string($m) ? self::t($m) : $m;
                }, $lic['msgs']) : [], 'expired_line' => !isset($lic['expired_line']) || $lic['expired_line'], 'urls' => [
                    // Shown on every plugin: the license tier is not stored in a shape every plugin shares, so an active top tier cannot hide it.
                    // The released page sends the stored key so the store prices the upgrade from this license (map urls.upgrade_license).
                    // The key itself is added server side (SettingsPage::ajax_renew()), never printed in the page.
                    'upgrade' => isset($lic['upgrade']) && \false === $lic['upgrade'] ? '' : self::utm(isset($map['urls']['upgrade_license']) && '' !== (string) SettingsPage::stored($lic['key']) ? $map['urls']['upgrade_license'] : $map['urls']['upgrade'], 'upgrade-license'),
                    'upgrade_key' => isset($map['urls']['upgrade_license']) && '' !== (string) SettingsPage::stored($lic['key']),
                    // No key in the page: the Renew link goes through SettingsPage::ajax_renew(), which adds the stored key server side.
                    'renew' => self::utm('https://smashballoon.com/checkout/', 'upgrade-license', 'renew-license'),
                    'manage' => self::utm(isset($map['urls']['manage']) ? $map['urls']['manage'] : 'https://smashballoon.com/account/downloads/', 'manage-license'),
                ]];
                if (empty($lic['extensions']) || 'free' === self::$plan) {
                    return $main;
                }
                // One license row per installed extension, through the extension's own license handlers (Facebook).
                $rows = [$main];
                $ext = $lic['extensions'];
                foreach ((array) self::call($ext['fn']) as $item) {
                    $item = (array) $item;
                    $name = $item['name'];
                    // The extension's own name, as the old page's status line bolded it ("Your <b>Date Range</b> license ...").
                    $label = preg_match('#<b>(.*?)</b>#', isset($item['statusText']) ? (string) $item['statusText'] : '', $m) ? wp_strip_all_tags($m[1]) : ucwords(str_replace(['ext_', '_'], ['', ' '], $name));
                    $rows[] = [
                        'type' => 'license',
                        'product' => $label,
                        // the old page's wording: "Your <b>Multifeed</b> license is ..."
                        'status' => ['option' => $ext['prefix'] . 'status_' . $name],
                        'key' => ['option' => $ext['prefix'] . 'key_' . $name],
                        'state' => null,
                        'data' => null,
                        // No Test connection, as the released row and the mockups. There is no extension recheck
                        // handler, so Recheck license activates the stored extension key again, which asks EDD afresh.
                        'actions' => ['activate' => $ext['activate'], 'deactivate' => $ext['deactivate'], 'recheck' => $ext['activate']],
                        'args' => ['activate' => ['extension_name' => $name, 'extension_item_name' => $item['itemName']], 'deactivate' => ['extension_name' => $name, 'extension_item_name' => $item['itemName']], 'recheck' => ['extension_name' => $name, 'extension_item_name' => $item['itemName']]],
                        // The old Save deleted an emptied extension key unless that extension was active (CFF_Global_Settings::cff_save_settings).
                        'remove' => ['delete' => [$ext['prefix'] . 'key_' . $name], 'ext' => $name],
                        'lrow' => \true,
                        'msgs' => $main['msgs'],
                        // the released extension rows said "License Successfully Activated" too
                        'urls' => ['upgrade' => !empty($item['upgradeUrl']) ? $item['upgradeUrl'] : self::utm($map['urls']['upgrade'], 'upgrade-license'), 'renew' => '', 'manage' => self::utm('https://smashballoon.com/account/downloads/', 'manage-license')],
                    ];
                }
                return ['__rows' => $rows];
            case 'sources':
                if (empty($map['sources'])) {
                    return null;
                }
                return [
                    'type' => 'sources',
                    'table' => $map['sources']['table'],
                    'feeds' => $map['sources']['feeds'],
                    'columns' => isset($map['sources']['columns']) ? $map['sources']['columns'] : [],
                    'delete_action' => $map['sources']['delete'],
                    'personal_action' => isset($map['sources']['personal']) ? $map['sources']['personal'] : null,
                    'remove_title' => isset($map['sources']['remove_title']) ? self::t($map['sources']['remove_title']) : null,
                    // the plugin prototype's Remove tooltip, when it differs
                    'shortcode' => isset($map['sources']['shortcode']) ? $map['sources']['shortcode'] : null,
                    'edit_url' => admin_url('admin.php?page=' . $map['sources']['page'] . '&feed_id='),
                    // + feed id: the builder's edit screen
                    // The builder's own query that opens its connect popup on load, where it has one (Facebook connect_source=1).
                    'add_url' => admin_url('admin.php?page=' . $map['sources']['page'] . (isset($map['sources']['connect']) ? $map['sources']['connect'] : '')),
                ];
            case 'translations':
                if (empty($map['strings'])) {
                    return null;
                }
                $rows = [];
                foreach ($map['strings'] as $s) {
                    if (!self::on_plan($s, $map, self::$plan)) {
                        continue;
                    }
                    $row = $s;
                    if (isset($s['label'])) {
                        $row['label'] = self::t($s['label']);
                        $row['ctx'] = isset($s['help']) ? self::t($s['help']) : null;
                        foreach ($row['fields'] as &$f) {
                            $f['placeholder'] = self::t($f['placeholder']);
                            if (isset($f['field']['default'])) {
                                $f['default'] = self::t((string) $f['field']['default']);
                                // in the site language, as the placeholder: Reset writes it
                            }
                            if (isset($f['aria'])) {
                                $f['aria'] = self::t($f['aria']);
                            }
                        }
                        unset($f);
                    } else {
                        $row['group'] = self::t($s['group']);
                    }
                    $rows[] = $row;
                }
                // A group heading with no string under it on this plan goes (Facebook Lite Events, Reactions & comments, Messages;
                // X Lite Thread text): the Lite mockups print those headings alone, with no row and no hint, which reads as broken.
                $rows = array_values(array_filter($rows, function ($row, $i) use ($rows) {
                    return !isset($row['group']) || isset($rows[$i + 1]) && !isset($rows[$i + 1]['group']);
                }, \ARRAY_FILTER_USE_BOTH));
                return ['type' => 'translations', 'head' => [self::t($control['head'][0]), self::t($control['head'][1])], 'rows' => $rows];
        }
        return null;
    }
}
