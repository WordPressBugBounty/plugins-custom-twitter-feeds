<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * Settings page: H1 + Save, the tab list, one panel per tab of section cards,
 * and the Lite upgrade rail. Markup mirrors the SBR-83 mockups so the ported
 * CSS applies unchanged.
 *
 * @var \Smashballoon\Framework\Packages\Settings\SettingsPage $page
 * @var array                                                  $map  Resolved map.
 * @var array                                                  $tabs Tab id => label.
 * @var string                                                 $legacy_notices Notices the plugin's old screen printed.
 *
 * @package Settings
 */
use Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\SettingsPage;
if (!\defined('ABSPATH')) {
    exit;
}
$sb_icons = require \dirname(__DIR__) . '/icons.php';
$sb_uid = 0;
$sb_kses = ['a' => ['href' => [], 'class' => [], 'target' => [], 'rel' => []], 'span' => ['class' => []], 'b' => [], 'br' => [], 'code' => []];
/**
 * Text with {{icon:name}} tokens, kses'd. Icons are static package SVG.
 */
$sb_html = function ($html) use ($sb_icons, $sb_kses) {
    $parts = \preg_split('/\{\{icon:([\w-]+)\}\}/', (string) $html, -1, \PREG_SPLIT_DELIM_CAPTURE);
    $out = '';
    foreach ($parts as $i => $part) {
        $out .= $i % 2 ? isset($sb_icons[$part]) ? $sb_icons[$part] : '' : \wp_kses($part, $sb_kses);
    }
    return $out;
};
$sb_attrs = function (array $attrs) {
    $out = '';
    foreach ($attrs as $name => $value) {
        if (null === $value || \false === $value) {
            continue;
        }
        $out .= \true === $value ? ' ' . $name : \sprintf(' %s="%s"', $name, \esc_attr($value));
    }
    return $out;
};
$sb_open = [];
$sb_control = function (array $c, array $ctx) use (&$sb_control, &$sb_open, $sb_html, $sb_attrs, $sb_icons) {
    $id = isset($c['field']) ? SettingsPage::field_id($c['field']) : null;
    $value = $id ? SettingsPage::display_value($c) : null;
    $aria = isset($c['label']) ? ['aria-label' => $c['label']] : ['aria-labelledby' => $ctx['label']];
    $aria['aria-describedby'] = $ctx['desc'];
    switch ($c['type']) {
        case 'switch':
            $reveal = isset($c['reveals']) ? $c['reveals'] : null;
            if (!empty($c['shown_off'])) {
                $value = \false;
                // `pro_only` on Free: locked off, as released (X image resizing), whatever is stored
            }
            if (isset($c['lock']) && (string) SettingsPage::display_value(['type' => 'select', 'field' => $c['lock'][0]]) !== $c['lock'][1]) {
                $c['readonly'] = \true;
                // locked on while the other setting is not at its unlock value
                $value = \true;
            }
            if ($reveal) {
                // A frozen (deprecated) switch can't be flipped, so its saved child values stay shown.
                $sb_open[$reveal] = (bool) $value || !empty($c['readonly']);
            }
            echo '<label class="switch"><input type="checkbox" role="switch"' . $sb_attrs($aria + [
                'data-sb-field' => $id,
                'checked' => (bool) $value,
                'aria-readonly' => !empty($c['readonly']) ? 'true' : null,
                'aria-disabled' => !empty($c['readonly']) ? 'true' : null,
                // screen readers announce it unavailable, as it acts
                'data-sb-readonly' => !empty($c['readonly']) ? '1' : null,
                'aria-expanded' => $reveal ? $sb_open[$reveal] ? 'true' : 'false' : null,
                'aria-controls' => $reveal,
                'data-sb-reveal' => $reveal,
                'data-sb-lock' => isset($c['lock']) ? SettingsPage::field_id($c['lock'][0]) . '=' . $c['lock'][1] : null,
                /* translators: %1$s: the other setting's name (Data sharing). Select source: %2$s its option that frees the switch (No). */
                'data-sb-lockwhy' => isset($c['lock']) ? isset($c['lock'][0]['on']) ? \__('On while %1$s is on.', 'sb-common') : \__('On unless %1$s is %2$s.', 'sb-common') : null,
                // settings.js says why the switch is locked
                'data-sb-changed-only' => !empty($c['changed_only']) ? '1' : null,
            ]) . '><span class="track"></span></label>';
            break;
        case 'select':
            $options = empty($c['feeds']) ? $c['options'] : \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Sources::feeds($c['feeds'], \__('Select feed', 'sb-common'));
            if (!empty($c['source'])) {
                $options = \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Sources::options($c['source'], $c['source_placeholder']);
            }
            // A legacy empty selection is displayed without adding a new value the control can save.
            $sb_empty = $id && '' === $value && !empty($c['field']['preserve_empty']) && '' === SettingsPage::stored($c['field']) && !\array_key_exists('', $options);
            if ($sb_empty) {
                $options = ['' => ''] + $options;
            }
            if ($id && '' !== $value && !\array_key_exists($value, $options)) {
                // A stored value the new UI does not list stays selectable, so an untouched save keeps it.
                // One that matches a label (YouTube's default '1:00') takes that option's place instead of a duplicate.
                $sb_match = \array_search($value, $options, \true);
                $sb_opts = \false === $sb_match ? [$value => $value] : [];
                foreach ($options as $opt => $label) {
                    $sb_opts[$opt === $sb_match ? $value : $opt] = $label;
                }
                $options = $sb_opts;
            }
            // An export picker with nothing to pick: say so and disable it (its Export button follows, settings.js).
            $sb_none = isset($c['param']) && 1 === \count($options) && isset($options['']);
            if ($sb_none) {
                $options = ['' => 'collection_id' === $c['param'] ? \__('No collections to export yet', 'sb-common') : \__('No feeds to export yet', 'sb-common')];
            }
            echo '<select' . $sb_attrs($aria + ['disabled' => $sb_none, 'class' => isset($c['class']) ? $c['class'] : null, 'data-sb-field' => $id, 'data-sb-times' => isset($c['times']) ? \implode(' ', $c['times']) : null, 'data-sb-param' => isset($c['param']) ? $c['param'] : null, 'aria-readonly' => !empty($c['readonly']) ? 'true' : null, 'aria-disabled' => !empty($c['readonly']) ? 'true' : null, 'data-sb-readonly' => !empty($c['readonly']) ? '1' : null]) . '>';
            foreach ($options as $opt => $label) {
                echo '<option' . $sb_attrs(['value' => (string) $opt, 'selected' => (string) $opt === $value, 'disabled' => $sb_empty && '' === (string) $opt]) . '>' . \esc_html($label) . '</option>';
            }
            echo '</select>';
            break;
        case 'input':
            if (isset($c['input']) && 'code' === $c['input']) {
                echo '<textarea' . $sb_attrs($aria + ['class' => 'code', 'rows' => 6, 'spellcheck' => 'false', 'data-sb-field' => $id, 'readonly' => !empty($c['readonly']), 'hidden' => !empty($c['readonly'])]) . '>' . \esc_textarea(\str_replace("\r\n", "\n", (string) $value)) . '</textarea>';
                // the browser posts LF; stored CRLF must not read as a change
                break;
            }
            $sb_shown = $id ? $value : (isset($c['shown']) ? $c['shown'] : null);
            // Stored secrets (bound or posted as a param) render as a mask; an unchanged mask is never saved (SettingsPage::MASK).
            $sb_mask = !empty($c['masked']) && '' !== (string) $sb_shown;
            if (!empty($c['masked'])) {
                echo '<span class="sb-mask">';
            }
            if ($sb_mask && isset($aria['aria-label'])) {
                /* translators: %s: field name */
                $aria['aria-label'] = \sprintf(\__('%s (masked)', 'sb-common'), $aria['aria-label']);
                // the designs' name for a stored secret
            }
            echo '<input' . $sb_attrs($aria + ['type' => isset($c['input']) ? $c['input'] : 'text', 'data-sb-field' => $id, 'data-sb-param' => isset($c['param']) ? $c['param'] : null, 'value' => $sb_mask ? SettingsPage::MASK : $sb_shown, 'placeholder' => isset($c['placeholder']) ? $c['placeholder'] : null, 'readonly' => !empty($c['readonly']), 'min' => isset($c['max']) ? 0 : null, 'max' => isset($c['max']) ? $c['max'] : null, 'autocomplete' => !empty($c['masked']) ? 'new-password' : null]) . '>';
            if (!empty($c['masked'])) {
                // Nothing to show yet (the mask, or an empty field); settings.js unhides it once a new value is typed.
                echo '<button type="button" class="btn quiet" data-sb-unmask hidden>' . \esc_html__('Show', 'sb-common') . '</button></span>';
            }
            break;
        case 'button':
            $class = 'btn' . (isset($c['style']) ? ' ' . $c['style'] : '');
            $sb_toggles = isset($c['reveals']) && empty($c['open']);
            // an open band's button is a plain link
            if (isset($c['reveals']) && empty($c['closed']) && (!empty($c['disabled']) || !empty($c['open']))) {
                $sb_open[$c['reveals']] = \true;
                // Deprecated card: the button is frozen or a link, so its saved values stay shown.
            }
            echo '<button type="button"' . $sb_attrs(['class' => $class, 'data-sb-action' => isset($c['ajax']) ? $c['ajax'] : null, 'data-sb-href' => isset($c['url']) ? \esc_url($c['url']) : null, 'data-sb-copy' => isset($c['copy']) ? SettingsPage::field_id($c['copy']) : null, 'data-sb-clear' => isset($c['clear']) ? SettingsPage::field_id($c['clear']) : null, 'data-sb-confirm' => isset($c['confirm']) ? $c['confirm'] : null, 'data-sb-done' => isset($c['done']) ? $c['done'] : null, 'data-sb-reload' => !empty($c['reload']) ? '1' : null, 'data-sb-fail' => isset($c['fail']) ? $c['fail'] : null, 'data-sb-args' => isset($c['args']) ? \wp_json_encode($c['args']) : null, 'data-sb-download' => !empty($c['download']) ? \is_string($c['download']) ? $c['download'] : '1' : null, 'data-sb-method' => isset($c['method']) ? $c['method'] : null, 'data-sb-unwrap' => isset($c['unwrap']) ? $c['unwrap'] : null, 'data-sb-upload' => isset($c['upload']) ? $c['upload'] : null, 'data-sb-noreply' => isset($c['noreply']) ? $c['noreply'] : null, 'data-sb-ok' => isset($c['ok']) ? $c['ok'] : null, 'data-sb-reveal' => $sb_toggles ? $c['reveals'] : null, 'disabled' => !empty($c['disabled']), 'aria-expanded' => $sb_toggles ? empty($sb_open[$c['reveals']]) ? 'false' : 'true' : null, 'aria-controls' => $sb_toggles ? $c['reveals'] : null, 'aria-describedby' => $ctx['desc']]) . '>' . (isset($c['icon']) ? $sb_icons[$c['icon']] : '') . \esc_html($c['text']) . '</button>';
            if (isset($c['copy'])) {
                echo '<textarea hidden' . $sb_attrs(['data-sb-copy-src' => SettingsPage::field_id($c['copy'])]) . '>' . \esc_textarea((string) SettingsPage::stored($c['copy'])) . '</textarea>';
            }
            break;
        case 'iconbutton':
            echo '<button type="button"' . $sb_attrs(['class' => 'iconbtn' . (isset($c['style']) ? ' ' . $c['style'] : ''), 'title' => $c['title'], 'aria-label' => $c['title'], 'data-sb-action' => isset($c['ajax']) ? $c['ajax'] : null, 'data-sb-args' => isset($c['args']) ? \wp_json_encode($c['args']) : null, 'data-sb-confirm' => isset($c['confirm']) ? $c['confirm'] : null, 'data-sb-confirm-ok' => isset($c['confirm_ok']) ? $c['confirm_ok'] : null, 'data-sb-noreply' => isset($c['noreply']) ? $c['noreply'] : null]) . '>' . $sb_icons[$c['icon']] . '</button>';
            break;
        case 'status':
            echo '<span class="st">' . $sb_html($c['text']) . '</span>';
            break;
        case 'group':
            echo '<span class="igroup"><span class="pre" aria-hidden="true">' . \esc_html($c['pre']) . '</span>';
            foreach ($c['controls'] as $child) {
                $sb_control($child, $ctx);
            }
            echo '</span>';
            break;
        case 'timeset':
            echo '<span class="timeset"' . ($ctx['hastime'] ? '' : ' hidden') . '>';
            foreach ($c['controls'] as $child) {
                $sb_control($child, $ctx);
            }
            echo '</span>';
            break;
    }
};
$sb_row = null;
$sb_row = function (array $row) use (&$sb_row, &$sb_uid, &$sb_open, $sb_control, $sb_html, $sb_icons, $sb_kses) {
    if (isset($row['type']) && 'reveal' === $row['type']) {
        $open = !empty($sb_open[$row['id']]);
        echo '<div class="reveal open" id="' . \esc_attr($row['id']) . '"' . ($open ? '' : ' hidden') . '><div class="rin"><div class="tintband">';
        foreach ($row['rows'] as $child) {
            $sb_row($child);
        }
        echo '</div></div></div>';
        return;
    }
    $sb_uid++;
    $ctx = ['label' => 'sb-l' . $sb_uid, 'desc' => 'sb-d' . $sb_uid, 'hastime' => \false];
    $controls = isset($row['controls']) ? $row['controls'] : [];
    foreach ($controls as $i => $c) {
        if (isset($c['times'])) {
            if (!empty($c['field']['preserve_empty'])) {
                $controls[$i]['times'][] = '';
                // the released page showed start time for a stored empty interval
            }
            $ctx['hastime'] = \in_array(SettingsPage::display_value($c), $controls[$i]['times'], \true);
        }
    }
    $class = 'row' . (isset($row['class']) ? ' ' . $row['class'] : '');
    echo '<div class="' . \esc_attr($class) . '">';
    if (isset($row['xicon'])) {
        echo '<span class="xicon" aria-hidden="true">' . $sb_icons[$row['xicon']] . '</span>';
    }
    if (isset($row['label'])) {
        echo '<span class="lbl" id="' . \esc_attr($ctx['label']) . '">' . \esc_html($row['label']);
        if (isset($row['badge'])) {
            echo '<span class="badge ' . \esc_attr($row['badge'][0]) . '">' . \esc_html($row['badge'][1]) . '</span>';
        }
        echo '</span>';
    }
    if (isset($row['desc'])) {
        echo '<span class="desc" id="' . \esc_attr($ctx['desc']) . '">';
        if (isset($row['gdpr'])) {
            // The released GDPR help, one line per option; settings.js shows the one matching the select.
            $sb_lim = $row['gdpr']['limited'];
            foreach (\array_diff_key($row['gdpr'], ['limited' => 1, 'value' => 1]) as $sb_opt => $sb_note) {
                echo '<span class="gdprnote" data-sb-gdpr="' . \esc_attr($sb_opt) . '"' . ((string) $sb_opt === $row['gdpr']['value'] ? '' : ' hidden') . '>';
                if (!empty($sb_note['detected'])) {
                    echo '<b class="gdprfound"><span aria-hidden="true">&#10003;</span> ' . \esc_html($sb_note['detected']) . '</b> ';
                }
                echo \wp_kses($sb_note['text'], $sb_kses);
                if (!empty($sb_note['limited']) && $sb_lim['items']) {
                    echo ' <details class="gdprlimited"><summary>' . \esc_html($sb_lim['label']) . '</summary>' . ('' === $sb_lim['headline'] ? '' : '<span class="gdprhead">' . \esc_html($sb_lim['headline']) . '</span>') . '<ul>';
                    foreach ($sb_lim['items'] as $sb_li) {
                        echo '<li>' . \esc_html($sb_li) . '</li>';
                    }
                    echo '</ul></details>';
                }
                echo '</span>';
            }
        }
        echo $sb_html($row['desc']);
        if (isset($row['nextcheck'])) {
            $next = \wp_next_scheduled($row['nextcheck']);
            $zone = null;
            if (!empty($row['cron_tz'])) {
                try {
                    $zone = new \DateTimeZone($row['cron_tz']);
                    // the plugin's own schedule timezone (Facebook)
                } catch (\Exception $e) {
                    $zone = null;
                }
            }
            /* translators: 1: time of the next scheduled check, 2: today or tomorrow */
            $sb_tpl = \__('Next check at %1$s %2$s', 'sb-common');
            $sb_attr = ' data-sb-tpl="' . \esc_attr($sb_tpl) . '" data-sb-off="' . (int) \wp_date('Z', null, $zone) . '" data-sb-fmt="' . \esc_attr(\get_option('time_format')) . '"' . ' data-sb-today="' . \esc_attr__('today', 'sb-common') . '" data-sb-tomorrow="' . \esc_attr__('tomorrow', 'sb-common') . '"';
            // the schedule selects preview the line (settings.js)
            if ($next) {
                $day = \wp_date('Ymd', $next, $zone) === \wp_date('Ymd', null, $zone) ? \__('today', 'sb-common') : \__('tomorrow', 'sb-common');
                // One shared line for every plugin, as the design. A past time still prints, WordPress runs the check on the next visit.
                $line = \sprintf($sb_tpl, \wp_date(\get_option('time_format'), $next, $zone), $day);
                echo '<span class="nextcheck"' . $sb_attr . '>' . $sb_icons['clock'] . ' ' . \esc_html($line) . '</span>';
            } else {
                echo '<span class="nextcheck"' . $sb_attr . '>' . $sb_icons['clock'] . ' ' . \esc_html__('Nothing currently scheduled', 'sb-common') . '</span>';
            }
        }
        echo '</span>';
    }
    if ($controls) {
        $ctl = 'ctl' . (isset($row['ctl']) ? ' ' . $row['ctl'] : '') . ($ctx['hastime'] ? ' hastime' : '');
        echo '<span class="' . \esc_attr($ctl) . '">';
        foreach ($controls as $c) {
            $sb_control($c, $ctx);
        }
        echo '</span>';
    }
    if (isset($row['rowstatus'])) {
        echo '<span class="rowstatus" role="status">' . $sb_html($row['rowstatus']) . '</span>';
    }
    echo '</div>';
};
$sb_item = function (array $item, array $card) use ($page, $sb_row, $sb_html, $sb_icons, $sb_attrs) {
    $type = isset($item['type']) ? $item['type'] : 'row';
    switch ($type) {
        case 'license':
            $row = $item;
            echo '<div class="row full license">';
            include __DIR__ . '/license.php';
            echo '</div>';
            break;
        case 'sources':
            $sources = isset($item['list']) ? $item['list'] : \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Sources::table($item['table'], $item['feeds'], $item['columns']);
            // `list`: accounts from an option (YouTube)
            echo '<div class="srcgrid">';
            echo '<button type="button" class="srcadd"' . $sb_attrs(['data-sb-href' => isset($item['add_url']) ? \esc_url($item['add_url']) : null]) . '>' . \esc_html__('＋ Add source', 'sb-common') . '</button>';
            foreach ($sources as $i => $src) {
                echo '<div class="srccard' . ($src['error'] ? ' haserr' : '') . '"><span class="av g' . ($i % 5 + 1) . '" aria-hidden="true">' . ('' !== $src['avatar'] ? '<img src="' . \esc_url($src['avatar']) . '" alt="" onerror="this.remove()">' : '') . \esc_html($src['initials']) . '</span>';
                $usedin = !empty($src['in']) && !empty($item['shortcode']) ? 'sb-usedin-' . (int) $i : '';
                if ($usedin) {
                    // Click "Used in N feeds": the feeds using this source with their shortcodes, as the old Manage Sources popup.
                    /* translators: %d: number of feeds */
                    $sb_used = '<button type="button" class="sb-linkbtn"' . $sb_attrs(['data-sb-dialog' => $usedin, 'aria-haspopup' => 'dialog']) . '>' . \esc_html(\sprintf(\_n('Used in %d feed', 'Used in %d feeds', (int) $src['used'], 'sb-common'), (int) $src['used'])) . '</button>';
                    echo '<span class="tx"><b title="' . \esc_attr($src['name']) . '">' . \esc_html($src['name']) . '</b><span>' . ('' !== $src['kind'] ? \esc_html($src['kind'] . ' · ') : '') . $sb_used . '</span>';
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
                } else {
                    echo '<span class="tx"><b title="' . \esc_attr($src['name']) . '">' . \esc_html($src['name']) . '</b><span>' . \esc_html($src['meta']) . '</span>';
                }
                if ($src['error']) {
                    // The old Manage Sources error line: label + Reconnect, which now opens the builder's connect flow.
                    echo '<span class="srcerr"><span class="badge err">' . \esc_html($src['error']) . '</span>';
                    if (!empty($item['add_url'])) {
                        /* translators: %s: source name */
                        echo ' <a href="' . \esc_url($item['add_url']) . '" aria-label="' . \esc_attr(\sprintf(\__('Reconnect %s', 'sb-common'), $src['name'])) . '">' . \esc_html__('Reconnect', 'sb-common') . '</a>';
                    }
                    echo '</span>';
                    if (!empty($src['cause'])) {
                        echo '<span class="srccause">' . \esc_html($src['cause']) . '</span>';
                    }
                }
                echo '</span><span class="acts">';
                if (!empty($item['delete_action'])) {
                    /* translators: %s: source name */
                    $title = \sprintf(\__('Remove %s', 'sb-common'), $src['name']);
                    $ask = empty($src['used']) ? \sprintf(\__('Remove %s? No feed uses it.', 'sb-common'), $src['name']) : \sprintf(\_n('Remove %1$s? The %2$d feed using it will stop updating.', 'Remove %1$s? The %2$d feeds using it will stop updating.', (int) $src['used'], 'sb-common'), $src['name'], (int) $src['used']);
                    echo '<button type="button" class="iconbtn del"' . $sb_attrs([
                        'title' => isset($item['remove_title']) ? $item['remove_title'] : \__('Remove source', 'sb-common'),
                        // the mockups' tooltip; the name stays in the label
                        'aria-label' => $title,
                        'data-sb-action' => $item['delete_action'],
                        'data-sb-args' => \wp_json_encode($src['args']),
                        'data-sb-confirm' => $ask,
                        'data-sb-confirm-ok' => \__('Remove', 'sb-common'),
                        'data-sb-done' => \__('Source removed.', 'sb-common'),
                    ]) . '>' . $sb_icons['del'] . '</button>';
                }
                // The old Manage Sources gear (general.php expandedFeedID): the source details in the "Used in" modal's look, so the card never changes height.
                $info = 'sb-srcinfo-' . (int) $i;
                /* translators: %s: source name */
                $title = \sprintf(\__('Source settings: %s', 'sb-common'), $src['name']);
                echo '<button type="button" class="iconbtn"' . $sb_attrs([
                    'title' => \__('Source details: reconnect, view token, feeds using it', 'sb-common'),
                    // the mockups' tooltip
                    'aria-label' => $title,
                    'aria-haspopup' => 'dialog',
                    'data-sb-dialog' => $info,
                ]) . '>' . $sb_icons['gear'] . '</button>';
                echo '</span>';
                echo '</div>';
                $dlg = !empty($item['personal_action']) && !empty($src['personal']) ? 'sb-personal-' . (int) $i : '';
                /* translators: %s: source name */
                $copy = \sprintf(\__('Copy account ID: %s', 'sb-common'), $src['name']);
                echo '<dialog class="sb-confirm sb-usedin sb-srcinfo" role="dialog" aria-modal="true" id="' . \esc_attr($info) . '" aria-labelledby="' . \esc_attr($info) . '-h">';
                echo '<button type="button" class="sb-confirm-x" data-sb-dialog-close aria-label="' . \esc_attr__('Close', 'sb-common') . '">&times;</button>';
                echo '<h3 id="' . \esc_attr($info) . '-h"><span class="av g' . ($i % 5 + 1) . '" aria-hidden="true">' . ('' !== $src['avatar'] ? '<img src="' . \esc_url($src['avatar']) . '" alt="" onerror="this.remove()">' : '') . \esc_html($src['initials']) . '</span><span class="tx"><b>' . \esc_html($src['name']) . '</b>' . ('' !== $src['meta'] ? '<span>' . \esc_html($src['meta']) . '</span>' : '') . '</span></h3>';
                echo '<p class="sb-srcid"><strong>' . \esc_html__('ID', 'sb-common') . '</strong> <code>' . \esc_html($src['id']) . '</code>';
                echo '<textarea hidden data-sb-copy-src="srcid-' . (int) $i . '">' . \esc_textarea($src['id']) . '</textarea>';
                echo '<button type="button" class="btn"' . $sb_attrs(['aria-label' => $copy, 'data-sb-copy' => 'srcid-' . $i]) . '>' . \esc_html__('Copy', 'sb-common') . '</button></p>';
                if ($src['error']) {
                    echo '<p class="srcerr"><span class="badge err">' . \esc_html($src['error']) . '</span>' . (!empty($src['cause']) ? ' ' . \esc_html($src['cause']) : '');
                    if (!empty($item['add_url'])) {
                        echo ' <a href="' . \esc_url($item['add_url']) . '">' . \esc_html__('Reconnect', 'sb-common') . '</a>';
                    }
                    echo '</p>';
                }
                echo '<div class="sb-confirm-act">';
                if ($dlg) {
                    // Personal accounts: the API has no picture or bio, so the old gear opened a modal to add your own (personal-account-popup.php).
                    echo '<button type="button" class="btn"' . $sb_attrs(['data-sb-dialog' => $dlg, 'aria-haspopup' => 'dialog']) . '>' . ($src['personal']['set'] ? \esc_html__('Update avatar and bio', 'sb-common') : \esc_html__('Add avatar and bio', 'sb-common')) . '</button>';
                }
                echo '<button type="button" class="btn" data-sb-dialog-close>' . \esc_html__('Close', 'sb-common') . '</button></div></dialog>';
                if ($usedin) {
                    echo '<dialog class="sb-confirm sb-usedin" role="dialog" aria-modal="true" id="' . \esc_attr($usedin) . '" aria-labelledby="' . \esc_attr($usedin) . '-h">';
                    echo '<button type="button" class="sb-confirm-x" data-sb-dialog-close aria-label="' . \esc_attr__('Close', 'sb-common') . '">&times;</button>';
                    /* translators: %s: source name */
                    echo '<h3 id="' . \esc_attr($usedin) . '-h">' . \esc_html(\sprintf(\__('Feeds using %s', 'sb-common'), $src['name'])) . '</h3>';
                    echo '<div class="tblwrap"><table><thead><tr><th scope="col">' . \esc_html__('Feed name', 'sb-common') . '</th><th scope="col">' . \esc_html__('ID', 'sb-common') . '</th><th scope="col">' . \esc_html__('Shortcode', 'sb-common') . '</th></tr></thead><tbody>';
                    foreach ($src['in'] as $feed) {
                        $sb_sc = '[' . $item['shortcode'] . ' feed=' . (int) $feed['id'] . ']';
                        $sb_cid = 'sc-' . (int) $i . '-' . (int) $feed['id'];
                        echo '<tr><td><a href="' . \esc_url($item['edit_url'] . (int) $feed['id']) . '">' . \esc_html('' !== $feed['name'] ? $feed['name'] : $sb_sc) . '</a></td><td>' . (int) $feed['id'] . '</td>';
                        /* translators: %s: feed name */
                        echo '<td><span class="sb-sc"><code>' . \esc_html($sb_sc) . '</code><textarea hidden data-sb-copy-src="' . \esc_attr($sb_cid) . '">' . \esc_textarea($sb_sc) . '</textarea><button type="button" class="btn quiet"' . $sb_attrs(['aria-label' => \sprintf(\__('Copy shortcode: %s', 'sb-common'), $feed['name']), 'data-sb-copy' => $sb_cid]) . '>' . \esc_html__('Copy', 'sb-common') . '</button></span></td></tr>';
                    }
                    echo '</tbody></table></div>';
                    echo '<div class="sb-confirm-act"><button type="button" class="btn" data-sb-dialog-close>' . \esc_html__('Close', 'sb-common') . '</button></div></dialog>';
                }
                if ($dlg) {
                    // Card, buttons and fields of the settings page: close X, picture preview with a styled picker, live bio count.
                    $sb_bio = (string) $src['personal']['bio'];
                    echo '<dialog class="sb-confirm sb-personal" role="dialog" aria-modal="true" id="' . \esc_attr($dlg) . '" aria-labelledby="' . \esc_attr($dlg) . '-h">';
                    echo '<button type="button" class="sb-confirm-x" data-sb-dialog-close aria-label="' . \esc_attr__('Close', 'sb-common') . '">&times;</button>';
                    echo '<h3 id="' . \esc_attr($dlg) . '-h">' . ($src['personal']['set'] ? \esc_html__('Update profile picture and bio', 'sb-common') : \esc_html__('Add profile picture and bio', 'sb-common')) . '</h3>';
                    echo '<div class="fld"><span id="' . \esc_attr($dlg) . '-pic">' . \esc_html__('Profile picture', 'sb-common') . '</span><span class="sb-upload"><span class="av g' . ($i % 5 + 1) . '" aria-hidden="true">' . ('' !== $src['avatar'] ? '<img src="' . \esc_url($src['avatar']) . '" alt="" onerror="this.remove()">' : '') . \esc_html($src['initials']) . '</span>';
                    echo '<label class="btn"><input type="file" class="sb-sr" accept="image/png, image/jpeg" aria-labelledby="' . \esc_attr($dlg) . '-pic" data-sb-avatar>' . \esc_html__('Choose image', 'sb-common') . '</label>';
                    echo '<span class="sb-upname" data-sb-upname>' . \esc_html__('PNG or JPG', 'sb-common') . '</span></span></div>';
                    echo '<label class="fld"><span class="sb-fldhead">' . \esc_html__('Bio', 'sb-common') . '<span class="sb-count" data-sb-count aria-live="polite">' . (int) \mb_strlen($sb_bio) . '/140</span></span><textarea maxlength="140" rows="4" placeholder="' . \esc_attr__('Add your profile bio here', 'sb-common') . '" data-sb-bio>' . \esc_textarea($sb_bio) . '</textarea></label>';
                    echo '<div class="sb-confirm-act"><button type="button" class="btn" data-sb-dialog-close>' . \esc_html__('Cancel', 'sb-common') . '</button><button type="button" class="btn primary"' . $sb_attrs(['data-sb-personal' => $item['personal_action'], 'data-sb-args' => \wp_json_encode(['id' => $src['id'], 'username' => isset($src['username']) ? $src['username'] : $src['name']]), 'data-sb-done' => \__('Personal account updated.', 'sb-common')]) . '>' . \esc_html__('Add', 'sb-common') . '</button></div></dialog>';
                }
            }
            echo '</div>';
            break;
        case 'translations':
            echo '<div class="tblwrap"><table class="trans"><thead><tr><th scope="col">' . \esc_html($item['head'][0]) . '</th><th scope="col">' . \esc_html($item['head'][1]) . '</th><th scope="col"><span class="sb-sr">' . \esc_html__('Reset', 'sb-common') . '</span></th></tr></thead>';
            $in_more = \false;
            echo '<tbody>';
            foreach ($item['rows'] as $tr) {
                if (!empty($tr['more']) && !$in_more) {
                    $in_more = \true;
                    echo '</tbody><tbody class="transmore" id="sb-transmore" hidden>';
                }
                if (isset($tr['group'])) {
                    echo '<tr class="tgroup"><td colspan="3">' . \esc_html($tr['group']) . '</td></tr>';
                    continue;
                }
                $set = \false;
                foreach ($tr['fields'] as $f) {
                    $v = (string) SettingsPage::stored($f['field']);
                    $set = $set || '' !== $v && $v !== $f['placeholder'] && (!isset($f['default']) || !\in_array($v, [$f['default'], (string) $f['field']['default']], \true));
                    // YouTube stores its defaults, an untranslated one too: those are not overrides
                }
                echo '<tr' . ($set ? ' class="ovr"' : '') . '><td><span class="tkey"><b>' . \esc_html($tr['label']) . '</b>' . (isset($tr['ctx']) ? '<span>' . \esc_html($tr['ctx']) . '</span>' : '') . '</span></td>';
                echo '<td class="tin">' . (\count($tr['fields']) > 1 ? '<span class="tpair">' : '');
                foreach ($tr['fields'] as $fi => $f) {
                    // The designs' names: a map's own (X "minutes unit"), a pair as singular / plural, else the row's label.
                    if (isset($f['aria'])) {
                        $label = $f['aria'];
                    } elseif (\count($tr['fields']) > 1) {
                        /* translators: %s: default text */
                        $label = \sprintf($fi ? \__('%s (plural)', 'sb-common') : \__('%s (singular)', 'sb-common'), $f['placeholder']);
                    } else {
                        /* translators: %s: row label */
                        $label = \sprintf(\__('Translation for “%s”', 'sb-common'), $tr['label']);
                    }
                    echo '<input' . $sb_attrs([
                        'type' => 'text',
                        'data-sb-field' => SettingsPage::field_id($f['field']),
                        'value' => (string) SettingsPage::stored($f['field']),
                        'placeholder' => $f['placeholder'],
                        // Reset to default puts back the map default where it differs from the placeholder (X "Retweeted").
                        'data-sb-default' => isset($f['default']) && $f['default'] !== $f['placeholder'] ? $f['default'] : null,
                        // The untranslated default, as stored before the site was translated: not an override either (settings.js).
                        'data-sb-default-raw' => isset($f['default']) && (string) $f['field']['default'] !== $f['default'] ? (string) $f['field']['default'] : null,
                        'aria-label' => $label,
                    ]) . '>';
                }
                /* translators: %s: default text */
                $reset = \sprintf(\__('Reset “%s” to default', 'sb-common'), $tr['label']);
                echo (\count($tr['fields']) > 1 ? '</span>' : '') . '</td><td><button type="button" class="iconbtn reset" data-sb-reset title="' . \esc_attr__('Reset to default', 'sb-common') . '" aria-label="' . \esc_attr($reset) . '">' . $sb_icons['reset'] . '</button></td></tr>';
            }
            echo '</tbody></table></div>';
            if ($in_more) {
                $total = 0;
                foreach ($item['rows'] as $tr) {
                    $total += isset($tr['group']) ? 0 : 1;
                }
                /* translators: %d: number of strings */
                echo '<div class="secfoot center"><button type="button" class="linkbtn transtoggle" aria-expanded="false" aria-controls="sb-transmore" data-sb-total="' . (int) $total . '"><span>' . \esc_html(\sprintf(\__('Show all %d strings', 'sb-common'), $total)) . '</span>' . $sb_icons['chevron'] . '</button></div>';
            }
            break;
        case 'ai_hero':
            echo '<div class="aistate on" data-ai="' . \esc_attr($item['state']) . '"><div class="aihero"><div class="aiapps" role="img" aria-label="' . \esc_attr__('Works with ChatGPT, Cursor and Claude', 'sb-common') . '">';
            foreach (['chatgpt' => 'ChatGPT', 'cursor' => 'Cursor', 'claude' => 'Claude'] as $app => $name) {
                echo '<span class="app ' . \esc_attr($app) . '" title="' . \esc_attr($name) . '">' . $sb_icons[$app] . '</span>';
            }
            echo '</div><span class="lbl">' . \esc_html($item['title']) . '</span><span class="desc">' . $sb_html($item['desc']) . '</span><div class="aiact">';
            $button = isset($item['button']) ? $item['button'] : null;
            // none where WPVibe cannot run (WP < 6.0)
            echo !$button ? '' : '<button type="button"' . $sb_attrs(['class' => 'btn' . (isset($button['style']) ? ' ' . $button['style'] : ''), 'data-sb-action' => isset($button['ajax']) ? $button['ajax'] : null, 'data-sb-args' => isset($button['args']) ? \wp_json_encode($button['args']) : null, 'data-sb-href' => isset($button['url']) ? \esc_url($button['url']) : null, 'data-sb-reload' => isset($button['ajax']) ? '1' : null]) . '>' . \esc_html($button['text']) . '</button>';
            echo '</div><p class="err" role="alert" hidden data-sb-error>' . $sb_html($item['error']) . '</p></div></div>';
            break;
        case 'upstrip':
            echo '<a class="upstrip" href="' . \esc_url($item['url']) . '"' . (0 === \strpos($item['url'], \admin_url()) ? '' : ' target="_blank" rel="noopener"') . '>' . $sb_html($item['text']) . '</a>';
            // wp-admin links stay in the tab
            break;
        default:
            $sb_row($item);
    }
};
?>
<div id="sb-settings" class="page" data-plugin="<?php 
echo \esc_attr($page->plugin());
?>" data-plan="<?php 
echo \esc_attr($page->plan());
?>" data-sb-nonce="<?php 
echo \esc_attr(\wp_create_nonce($map['nonce']['action']));
?>" data-sb-nonce-field="<?php 
echo \esc_attr($map['nonce']['field']);
?>"<?php 
echo empty($map['always']) ? '' : ' data-sb-always="1"';
// Save posts even unchanged: the old handler's effects ran on every save (X) 
?>>
	<?php 
/**
 * Slot above the settings content for the plugin header and nav (SMASH-2294).
 *
 * @param string $plugin Map id.
 */
\do_action('sb_settings_header', $page->plugin());
?>
	<?php 
if ('' !== $legacy_notices) {
    // full width above the title, where the released screens printed them 
    ?>
		<div class="sb-legacy-notices"><?php 
    echo $legacy_notices;
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's own notice markup (SettingsPage::render). 
    ?></div>
	<?php 
}
?>
	<div class="section-header">
		<h1><?php 
\esc_html_e('Settings', 'sb-common');
?></h1>
		<?php 
if ($page->fields()) {
    // nothing to save, no Save (Feed Analytics: license only, as its released page) 
    ?>
		<div class="hd-actions"><button type="button" class="btn primary" data-sb-save<?php 
    echo null !== $page->view_only() ? ' disabled' : '';
    ?>><?php 
    \esc_html_e('Save Changes', 'sb-common');
    ?></button></div>
		<?php 
}
?>
	</div>
	<?php 
if (null !== $page->view_only()) {
    // temporary support login: every save is refused, so say so before anything is changed 
    ?>
		<p class="sb-viewonly" role="note"><?php 
    \esc_html_e('You are signed in with a temporary support login. These settings are view only.', 'sb-common');
    ?></p>
	<?php 
}
?>
	<p class="sb-sr" role="status" aria-live="polite" data-sb-live></p>

	<div class="sb-tabs" role="tablist" aria-label="<?php 
\esc_attr_e('Settings pages', 'sb-common');
?>"<?php 
echo \count($tabs) < 2 ? ' hidden' : '';
// one tab is no navigation 
?>>
		<?php 
foreach ($tabs as $tab_id => $tab_label) {
    ?>
			<button type="button" class="tab" role="tab" id="sb-tab-<?php 
    echo \esc_attr($tab_id);
    ?>" aria-controls="view-<?php 
    echo \esc_attr($tab_id);
    ?>" aria-selected="false" tabindex="-1" data-sb-tab="<?php 
    echo \esc_attr($tab_id);
    ?>"><?php 
    echo \esc_html($tab_label);
    ?></button>
		<?php 
}
?>
	</div>

	<div class="pagegrid">
		<div class="pagemain">
			<?php 
foreach ($tabs as $tab_id => $tab_label) {
    ?>
				<section class="view" id="view-<?php 
    echo \esc_attr($tab_id);
    ?>" role="tabpanel" aria-labelledby="sb-tab-<?php 
    echo \esc_attr($tab_id);
    ?>" tabindex="0" hidden>
					<?php 
    foreach ($map['tabs'][$tab_id] as $card) {
        ?>
						<?php 
        if (isset($card['slot'])) {
            /**
             * Fills a card the shell does not render (AI Agents, on hold).
             *
             * @param string $plugin Map id.
             */
            \do_action('sb_settings_slot_' . $card['slot'], $page->plugin());
            continue;
        }
        ?>
						<div class="seccard<?php 
        echo isset($card['class']) ? ' ' . \esc_attr($card['class']) : '';
        ?>"<?php 
        echo isset($card['id']) ? ' id="' . \esc_attr($card['id']) . '"' : '';
        echo isset($card['sid']) ? ' data-sb-card="' . \esc_attr($card['sid']) . '"' : '';
        ?>>
							<?php 
        if (isset($card['title'])) {
            ?>
								<div class="sechead"><b><?php 
            echo \esc_html($card['title']);
            ?></b><?php 
            echo isset($card['desc']) ? '<span>' . $sb_html($card['desc']) . '</span>' : '';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses'd. 
            ?></div>
							<?php 
        }
        ?>
							<?php 
        foreach ($card['items'] as $item) {
            $sb_item($item, $card);
        }
        ?>
						</div>
					<?php 
    }
    ?>
				</section>
			<?php 
}
?>
			<?php 
// Show the tab named in the URL hash (else the first) right away: settings.js loads in the footer, and until it runs every view is hidden. 
?>
			<script>(function(r){var h=location.hash.replace(/^#\/?/,'').split('/').pop().replace(/[^a-z0-9_-]/gi,''),t=r.querySelector('[role=tab][data-sb-tab="'+h+'"]')||r.querySelector('[role=tab]'),v=t&&document.getElementById(t.getAttribute('aria-controls'));if(v){t.setAttribute('aria-selected','true');t.classList.add('active');v.hidden=false;v.classList.add('active');}})(document.getElementById('sb-settings'))</script>
		</div>
		<?php 
if ('free' === $page->plan() && !empty($map['rail'])) {
    ?>
			<aside class="rail" aria-label="<?php 
    \esc_attr_e('Upgrade to Pro', 'sb-common');
    ?>">
				<?php 
    include __DIR__ . '/rail.php';
    ?>
			</aside>
		<?php 
}
?>
	</div>
</div>
<?php 
