<?php

/**
 * Read-only lookups the settings maps need from the plugins' own tables and
 * options. Only called while the settings page renders.
 *
 * @package Settings
 */
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings;

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Sources, feeds and license expiry.
 */
class Sources
{
    /**
     * Connected sources from a plugin's `{prefix}<table>`, with how many feeds use each.
     * Two queries: the sources and the feed settings.
     *
     * @param string $table       Sources table without prefix, e.g. `sbi_sources`.
     * @param string $feeds_table Feeds table without prefix, e.g. `sbi_feeds`.
     * @param array  $columns     The plugin's column names for id, type and name (type may be empty),
     *                            plus `status`: { select: extra columns, check: fn( row ) => error label or '' }
     *                            and `card`: fn( row ) => { avatar: picture URL, type: type label } (both optional).
     * @return array[] { id, name, initials, avatar, meta, error, args }
     */
    public static function table($table, $feeds_table, array $columns = [])
    {
        global $wpdb;
        $c = array_merge(['id' => 'account_id', 'type' => 'account_type', 'name' => 'username', 'args' => null, 'types' => [], 'status' => null, 'card' => null], $columns);
        $type = $c['type'] ? esc_sql($c['type']) : "''";
        $extra = '';
        foreach ($c['status'] ? $c['status']['select'] : [] as $col) {
            $extra .= ', ' . esc_sql($col);
        }
        $rows = $wpdb->get_results('SELECT id AS row_id, ' . esc_sql($c['id']) . ' AS account_id, ' . $type . ' AS account_type, ' . esc_sql($c['name']) . ' AS username' . $extra . ' FROM ' . esc_sql($wpdb->prefix . $table) . ' ORDER BY id', \ARRAY_A);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- fixed table and column names from the map.
        if (!$rows) {
            return [];
        }
        $feeds = (array) $wpdb->get_results('SELECT id, feed_name, settings FROM ' . esc_sql($wpdb->prefix . $feeds_table) . ' ORDER BY id', \ARRAY_A);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- fixed table name.
        $out = [];
        foreach ($rows as $row) {
            $in = [];
            // the feeds using it, for the "Used in" list (the old Manage Sources popup)
            foreach ($feeds as $feed) {
                if (\false !== strpos((string) $feed['settings'], '"' . $row['account_id'] . '"')) {
                    $in[] = ['id' => (int) $feed['id'], 'name' => (string) $feed['feed_name']];
                }
            }
            $used = count($in);
            $name = '' !== $row['username'] ? $row['username'] : $row['account_id'];
            $card = $c['card'] ? (array) call_user_func($c['card'], $row) : [];
            $label = isset($card['type']) ? $card['type'] : (isset($c['types'][$row['account_type']]) ? $c['types'][$row['account_type']] : ucfirst($row['account_type']));
            $out[] = [
                'id' => $row['account_id'],
                'name' => isset($card['name']) ? (string) $card['name'] : $name,
                // e.g. the @handle, as the mockups
                'username' => $name,
                // the stored name, for plugin actions
                'initials' => self::initials($name),
                'avatar' => isset($card['avatar']) ? (string) $card['avatar'] : '',
                'personal' => isset($card['personal']) ? $card['personal'] : null,
                'meta' => ('' !== $label ? $label . ' · ' : '') . ($used ? sprintf(_n('Used in %d feed', 'Used in %d feeds', $used, 'sb-common'), $used) : __('Not used in any feed', 'sb-common')),
                'used' => $used,
                'in' => $in,
                'kind' => $label,
                'error' => $error = $c['status'] ? (string) call_user_func($c['status']['check'], $row) : '',
                'cause' => '' !== $error ? self::cause($row, $error) : '',
                'args' => self::delete_args($row, $c['args']),
            ];
        }
        return $out;
    }
    /**
     * Accounts kept in an array option (YouTube sby_settings connected_accounts) as source cards, with how many feeds use each.
     *
     * @param array  $accounts    Stored accounts, keyed as stored.
     * @param string $feeds_table Feeds table without prefix.
     * @param array  $b           Map bind: `id`, `name`, `avatar` keys of an account.
     * @return array[] Same shape as table(); `args` is what the plugin's remove handler expects (account_id).
     */
    public static function accounts(array $accounts, $feeds_table, array $b)
    {
        global $wpdb;
        $feeds = $accounts ? (array) $wpdb->get_results('SELECT id, feed_name, settings FROM ' . esc_sql($wpdb->prefix . $feeds_table) . ' ORDER BY id', \ARRAY_A) : [];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- fixed table name.
        $out = [];
        foreach ($accounts as $key => $a) {
            $id = isset($a[$b['id']]) ? (string) $a[$b['id']] : (string) $key;
            $name = isset($a[$b['name']]) && '' !== (string) $a[$b['name']] ? (string) $a[$b['name']] : $id;
            $in = [];
            foreach ($feeds as $feed) {
                if ('' !== $id && isset($feed['settings']) && \false !== strpos((string) $feed['settings'], '"' . $id . '"')) {
                    $in[] = ['id' => (int) $feed['id'], 'name' => (string) $feed['feed_name']];
                }
            }
            $used = count($in);
            $out[] = ['id' => $id, 'name' => $name, 'username' => $name, 'initials' => self::initials($name), 'avatar' => isset($b['avatar'], $a[$b['avatar']]) ? (string) $a[$b['avatar']] : '', 'personal' => null, 'meta' => $used ? sprintf(_n('Used in %d feed', 'Used in %d feeds', $used, 'sb-common'), $used) : __('Not used in any feed', 'sb-common'), 'used' => $used, 'in' => $in, 'kind' => '', 'error' => '', 'cause' => '', 'args' => ['account_id' => (string) $key]];
        }
        return $out;
    }
    /**
     * One line under the error badge: why the source fails (the stored API message, as the old lists showed it),
     * else what to do about it.
     *
     * @param array  $row   Source row.
     * @param string $label The badge label.
     * @return string
     */
    private static function cause(array $row, $label)
    {
        $raw = isset($row['error']) ? trim((string) $row['error']) : '';
        if ('' !== $raw) {
            $json = json_decode($raw, \true);
            if (is_array($json)) {
                $raw = isset($json['error']['message']) ? $json['error']['message'] : (isset($json['message']) ? $json['message'] : '');
            }
            $raw = trim(strip_tags((string) $raw));
            // plain API text; esc_html on output
        }
        if ('' === $raw && __('Encryption error', 'sb-common') === $label) {
            $raw = __('This server can no longer decrypt the stored token.', 'sb-common');
        }
        if (mb_strlen($raw) > 140) {
            // Cut at the last word break, never inside a word (a long single word is cut where it is).
            $cut = mb_substr($raw, 0, 139);
            // Bytes: a space never sits inside a multibyte character. WordPress polyfills no multibyte strrpos (no mbstring: fatal).
            $sp = strrpos($cut, ' ');
            $raw = rtrim(\false !== $sp && $sp > 0 ? substr($cut, 0, $sp) : $cut, ' ,;:') . '…';
        }
        /* translators: %s: why the source fails, e.g. "Session has expired." */
        return '' !== $raw ? sprintf(__('%s Reconnect to keep feeds updating.', 'sb-common'), rtrim($raw, '.') . '.') : __('Reconnect to keep feeds updating.', 'sb-common');
    }
    /**
     * The error label the old Facebook and Instagram source lists showed: the
     * stored API error, else a token the plugin can no longer decrypt.
     *
     * @param array  $row        Row with `error` and `access_token`.
     * @param string $encryption The plugin's data encryption class.
     * @return string Empty when the source is healthy.
     */
    public static function token_error(array $row, $encryption)
    {
        if ('' !== (string) $row['error']) {
            return __('Source invalid', 'sb-common');
        }
        $token = (string) $row['access_token'];
        if (class_exists($encryption) && \false === strpos($token, 'IG') && \false === strpos($token, 'EA') && !(new $encryption())->decrypt($token)) {
            return __('Encryption error', 'sb-common');
        }
        return '';
    }
    /**
     * What the plugin's delete-source handler expects. The map names each POST
     * field after a column alias (row_id, account_id, account_type, username),
     * `is:<type>` for a 1/'' flag, or a literal. Default: source_id (the row id
     * Instagram and Facebook delete by) + username.
     *
     * @param array      $row  Row with the aliases.
     * @param array|null $args Param => alias.
     * @return array
     */
    private static function delete_args(array $row, $args)
    {
        if (!$args) {
            return ['source_id' => $row['row_id'], 'username' => $row['username']];
        }
        $out = [];
        foreach ($args as $param => $alias) {
            if (0 === strpos($alias, 'is:')) {
                $out[$param] = substr($alias, 3) === $row['account_type'] ? '1' : '';
            } else {
                $out[$param] = array_key_exists($alias, $row) ? $row[$alias] : $alias;
            }
        }
        return $out;
    }
    /**
     * Rows of a plugin table as select options (Reviews collections).
     *
     * @param array  $spec        { table, where (column => value), value, label }.
     * @param string $placeholder First option label.
     * @return array
     */
    public static function options(array $spec, $placeholder)
    {
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb, 'prepare')) {
            return ['' => $placeholder];
        }
        $where = [];
        foreach (isset($spec['where']) ? $spec['where'] : [] as $column => $value) {
            $where[] = $wpdb->prepare(esc_sql($column) . ' = %s', $value);
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders,WordPress.DB.PreparedSQL.NotPrepared -- column name from the map.
        }
        $rows = $wpdb->get_results('SELECT ' . esc_sql($spec['value']) . ' AS v, ' . esc_sql($spec['label']) . ' AS l FROM ' . esc_sql($wpdb->prefix . $spec['table']) . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id', \ARRAY_A);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- table and columns from the map.
        $out = ['' => $placeholder];
        foreach ((array) $rows as $row) {
            $out[$row['v']] = $row['l'];
        }
        return $out;
    }
    /**
     * Feeds for the export picker.
     *
     * @param string $feeds_table Feeds table without prefix.
     * @param string $placeholder First option label.
     * @return array Feed id => name.
     */
    public static function feeds($feeds_table, $placeholder)
    {
        global $wpdb;
        $rows = $wpdb->get_results('SELECT id, feed_name FROM ' . esc_sql($wpdb->prefix . $feeds_table) . ' ORDER BY id', \ARRAY_A);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- fixed table name.
        $out = ['' => $placeholder];
        foreach ((array) $rows as $row) {
            $out[$row['id']] = sprintf('%s (#%d)', $row['feed_name'], $row['id']);
            // E-02: the design's "Latest Videos (#1)"
        }
        return $out;
    }
    /**
     * License expiry date from the EDD data the plugin stores, as "August 02, 2026".
     *
     * @param array $field Field holding the license data array.
     * @return string
     */
    public static function expires(array $field)
    {
        $data = SettingsPage::stored($field);
        $data = is_object($data) ? (array) $data : $data;
        if (!is_array($data) || empty($data['expires']) || 'lifetime' === $data['expires']) {
            return '';
        }
        $time = strtotime($data['expires']);
        return $time ? date_i18n('F d, Y', $time) : '';
    }
    /**
     * X Pro daily updates left, from the plugin's own API stats (as its old page showed).
     *
     * @return string|null Null when the plugin has no stats yet.
     */
    public static function x_api_meter()
    {
        $statuses = get_option('ctf_statuses', []);
        $stats = isset($statuses['smash_twitter']['apistats']) ? $statuses['smash_twitter']['apistats'] : [];
        if (!isset($stats['remaining_api_counts'])) {
            return null;
        }
        $left = (int) $stats['remaining_api_counts'];
        $ts = isset($stats['next_reset_time']) ? (int) $stats['next_reset_time'] : 0;
        /* translators: %d: updates left. The API reports no daily total, so the mockup's "N of M used" cannot be shown. */
        $line = sprintf(_n('%d daily update left', '%d daily updates left', $left, 'sb-common'), $left);
        if ($ts) {
            // The mockup's 12-hour site time ("resets 12:00 am"), with the date only when it is not today.
            $when = wp_date('Y-m-d', $ts) === wp_date('Y-m-d') ? wp_date('g:i a', $ts) : wp_date('j M Y, g:i a', $ts);
            /* translators: %s: reset time */
            $line .= ' · ' . sprintf(__('resets %s', 'sb-common'), $when);
        }
        return esc_html($line);
    }
    /**
     * Avatar initials: first letters of the first two words, ignoring @.
     *
     * @param string $name Source name.
     * @return string
     */
    public static function initials($name)
    {
        $words = preg_split('/[\s._-]+/', ltrim($name, '@'), -1, \PREG_SPLIT_NO_EMPTY);
        $out = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $out .= function_exists('mb_substr') ? mb_substr($word, 0, 1) : substr($word, 0, 1);
        }
        return strtoupper($out);
    }
}
