<?php

/**
 * Unified Support page: one doc search, one ticket and one set of
 * troubleshooting tools for every active Smash Balloon plugin.
 *
 * @package Navigation
 */
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Navigation;

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Renders admin.php?page=sb-support. Owned by NavManager.
 */
class SupportPage
{
    /**
     * Page body. The brand row comes from NavManager::render_header().
     *
     * @return void
     */
    public static function render()
    {
        $data = array_merge_recursive(NavManager::data(), NavManager::details());
        $plugins = NavManager::plugins();
        $last = get_user_meta(get_current_user_id(), NavManager::LAST_META, \true);
        $svg = ['search' => '<svg width="18" height="18" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M5.9 .5a5.4 5.4 0 0 1 4.1 8.9l.2.3h.7L15 13.8 13.8 15l-4.1-4.2v-.6l-.3-.2A5.4 5.4 0 1 1 5.9.5Zm0 1.7a3.75 3.75 0 1 0 0 7.5 3.75 3.75 0 0 0 0-7.5Z" fill="#646A7C"/></svg>', 'monitor' => '<svg viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M2 4.25A2.25 2.25 0 0 1 4.25 2h11.5A2.25 2.25 0 0 1 18 4.25v8.5A2.25 2.25 0 0 1 15.75 15h-3.105a3.501 3.501 0 0 0 1.1 1.677A.75.75 0 0 1 13.26 18H6.74a.75.75 0 0 1-.484-1.323A3.501 3.501 0 0 0 7.355 15H4.25A2.25 2.25 0 0 1 2 12.75v-8.5Zm1.5 0a.75.75 0 0 1 .75-.75h11.5a.75.75 0 0 1 .75.75v7.5a.75.75 0 0 1-.75.75H4.25a.75.75 0 0 1-.75-.75v-7.5Z" clip-rule="evenodd"/></svg>', 'key' => '<svg viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M8 7a5 5 0 1 1 3.61 4.804l-1.903 1.903A1 1 0 0 1 9 14H8v1a1 1 0 0 1-1 1H6v1a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1v-2a1 1 0 0 1 .293-.707L8.196 8.39A5.002 5.002 0 0 1 8 7Zm5-3a.75.75 0 0 0 0 1.5A1.5 1.5 0 0 1 14.5 7 .75.75 0 0 0 16 7a3 3 0 0 0-3-3Z" clip-rule="evenodd"/></svg>', 'copy' => '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M5.6 1.9h6.9a1.6 1.6 0 0 1 1.6 1.6v6.9M2.2 5.3h6.6a1.4 1.4 0 0 1 1.4 1.4v6.6a1.4 1.4 0 0 1-1.4 1.4H2.2a1.4 1.4 0 0 1-1.4-1.4V6.7a1.4 1.4 0 0 1 1.4-1.4Z" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>', 'caret' => '<svg class="sbn-tb-caret" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 6.2 8 10l4-3.8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>', 'balloon' => '<svg width="34" height="44" viewBox="0 0 24 31" fill="none" aria-hidden="true"><path fill-rule="evenodd" clip-rule="evenodd" d="M23.2316 14.3615C23.2316 6.42987 18.0326 0 11.617 0C5.2014 0 0 6.42987 0 14.3615C0 21.9652 4.76419 28.1693 10.7972 28.6897L10.1557 30.7213L14.1785 30.3791L12.7671 28.654C18.6409 27.9412 23.2316 21.8155 23.2316 14.3615Z" fill="#FE544F"/><path fill-rule="evenodd" clip-rule="evenodd" d="M14.3867 5.04907L14.9456 10.8166L20.7374 10.983L16.5477 14.8786L19.8568 19.6647L14.2821 18.6168L12.5921 24.1916L10.026 19.1994L4.84475 21.5735L6.83791 16.2217L1.78467 13.6729L7.19402 11.9333L5.70136 6.60442L10.819 9.52202L14.3867 5.04907Z" fill="white"/></svg>', 'power' => '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1.6v6.2M4.3 3.7a5.2 5.2 0 1 0 7.4 0" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>', 'install' => '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1.6v7.6M4.6 6.2 8 9.6l3.4-3.4M2.4 13.4h11.2" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>', 'done' => '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M13.5 4.5 6.2 12 2.5 8.3" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>', 'close' => '<svg viewBox="0 0 14 14" aria-hidden="true"><path d="M14 1.41 12.59 0 7 5.59 1.41 0 0 1.41 5.59 7 0 12.59 1.41 14 7 8.41 12.59 14 14 12.59 8.41 7 14 1.41Z"/></svg>', 'dismiss' => '<svg viewBox="0 0 10 10" aria-hidden="true"><path d="M9.66671 1.27325L8.72671 0.333252L5.00004 4.05992L1.27337 0.333252L0.333374 1.27325L4.06004 4.99992L0.333374 8.72659L1.27337 9.66659L5.00004 5.93992L8.72671 9.66659L9.66671 8.72659L5.94004 4.99992L9.66671 1.27325Z"/></svg>'];
        $topics = [__('Setup', 'sb-common') => 'getting started first setting', __('Accounts & sources', 'sb-common') => 'account connect key group hashtag', __('Feed not working', 'sb-common') => 'stopped working only updating', __('License & billing', 'sb-common') => 'license'];
        $utm = '?utm_campaign=social-feeds&utm_source=support-page&utm_medium=docs';
        ?>
		<div class="sbn-support">
			<div class="sbn-page">
				<div class="sbn-ub-hero">
					<h1><?php 
        esc_html_e('Help & Support', 'sb-common');
        ?></h1>
					<p><?php 
        esc_html_e('One search across every Smash Balloon plugin’s docs.', 'sb-common');
        ?></p>
					<div class="sbn-ub-searchwrap">
						<div class="sbn-ub-search">
							<?php 
        echo $svg['search'];
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?>
							<label for="sbn-q" class="screen-reader-text"><?php 
        esc_html_e('Search all documentation', 'sb-common');
        ?></label>
							<input type="search" id="sbn-q" role="combobox" aria-autocomplete="list" aria-expanded="false" placeholder="<?php 
        esc_attr_e('Search all documentation…', 'sb-common');
        ?>" autocomplete="off" aria-controls="sbn-results" aria-describedby="sbn-results-count">
						</div>
						<div class="sbn-ub-results" id="sbn-results" role="listbox" aria-label="<?php 
        esc_attr_e('Documentation results', 'sb-common');
        ?>"></div>
						<span class="screen-reader-text" id="sbn-results-count" aria-live="polite"></span>
					</div>
					<div class="sbn-ub-topics">
						<?php 
        foreach ($topics as $label => $terms) {
            ?>
							<button type="button" aria-pressed="false" data-q="<?php 
            echo esc_attr($terms);
            ?>"><?php 
            echo esc_html($label);
            ?></button>
						<?php 
        }
        ?>
					</div>
				</div>

				<div class="sbn-ub-main">
					<div class="sbn-ub-content">
						<?php 
        foreach (isset($plugins[$last]) ? [$last => $plugins[$last]] + $plugins : $plugins as $key => $plugin) {
            // the plugin you came from first, as the mockup 
            ?>
							<section class="sbn-ub-rail" aria-labelledby="sbn-rail-<?php 
            echo esc_attr($key);
            ?>">
								<div class="sbn-hd">
									<span class="sbn-name">
										<img class="sbn-bico" src="<?php 
            echo esc_url(NavManager::asset($data[$key]['icon']));
            ?>" alt="">
										<h2 id="sbn-rail-<?php 
            echo esc_attr($key);
            ?>"><?php 
            echo esc_html($data[$key]['name']);
            ?></h2>
									</span>
									<span class="sbn-lic"><?php 
            echo $plugin['pro'] ? esc_html__('Pro', 'sb-common') : esc_html__('Free', 'sb-common');
            ?></span>
								</div>
								<ul>
									<?php 
            foreach ($data[$key]['docs'] as $title => $url) {
                ?>
										<li><a href="<?php 
                echo esc_url($url . (\false === strpos($url, '?') ? $utm : '&' . substr($utm, 1)));
                ?>" target="_blank" rel="noopener"><?php 
                echo esc_html($title);
                ?></a></li>
									<?php 
            }
            ?>
									<li class="sbn-more"><a href="<?php 
            echo esc_url($data[$key]['all'] . $utm);
            ?>" target="_blank" rel="noopener"><?php 
            echo esc_html(sprintf(
                /* translators: %s: plugin name */
                __('All %s docs', 'sb-common'),
                $data[$key]['name']
            ));
            ?></a></li>
								</ul>
							</section>
						<?php 
        }
        ?>
					</div>
					<div class="sbn-ub-side">
						<div class="sbn-ub-card">
							<img class="sbn-members" src="<?php 
        echo esc_url(NavManager::asset('support-members.png'));
        ?>" alt="<?php 
        esc_attr_e('Smash Balloon support team members', 'sb-common');
        ?>">
							<h2><?php 
        esc_html_e('Talk to a human', 'sb-common');
        ?></h2>
							<p><?php 
        esc_html_e('One ticket covers every Smash Balloon plugin on this site.', 'sb-common');
        ?></p>
							<a class="sbn-btn sbn-btn-blue" href="https://smashballoon.com/support/?utm_campaign=social-feeds&amp;utm_source=support-page&amp;utm_medium=ticket" target="_blank" rel="noopener"><?php 
        esc_html_e('Submit a Support Ticket', 'sb-common');
        ?><span class="screen-reader-text"><?php 
        esc_html_e('(opens in a new tab)', 'sb-common');
        ?></span></a>
							<div class="sbn-meta"><?php 
        esc_html_e('Typically replies in 24 hours', 'sb-common');
        ?></div>
						</div>
					</div>
				</div>

				<section class="sbn-tb" aria-labelledby="sbn-tb-title">
					<div class="sbn-tb-hd">
						<h2 id="sbn-tb-title"><?php 
        esc_html_e('Troubleshooting tools', 'sb-common');
        ?></h2>
						<span><?php 
        esc_html_e('Everything our support team might ask you for, in one place.', 'sb-common');
        ?></span>
					</div>
					<ul>
						<li>
							<div class="sbn-tb-row">
								<span class="sbn-tb-ico"><?php 
        echo $svg['monitor'];
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?></span>
								<div class="sbn-tb-txt">
									<div class="sbn-tb-nm"><?php 
        esc_html_e('System Info', 'sb-common');
        ?></div>
									<div class="sbn-tb-sub"><?php 
        esc_html_e('Server, WordPress and plugin settings, ready to paste into a ticket.', 'sb-common');
        ?></div>
								</div>
								<div class="sbn-tb-act">
									<div class="sbn-tb-drop">
										<button type="button" class="sbn-btn sbn-btn-sm" aria-expanded="false" aria-controls="sbn-sys-menu"><?php 
        echo $svg['copy'];
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?><span><?php 
        esc_html_e('Copy', 'sb-common');
        ?></span><?php 
        echo $svg['caret'];
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?></button>
										<div class="sbn-tb-menu" id="sbn-sys-menu"></div>
									</div>
								</div>
							</div>
						</li>
						<li id="sbn-tl">
							<div class="sbn-tb-row">
								<span class="sbn-tb-ico"><?php 
        echo $svg['key'];
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?></span>
								<div class="sbn-tb-txt">
									<div class="sbn-tb-nm"><?php 
        esc_html_e('Temporary Login', 'sb-common');
        ?></div>
									<div class="sbn-tb-sub"><?php 
        esc_html_e('View-only support access, so we can look without your password.', 'sb-common');
        ?></div>
								</div>
								<div class="sbn-tb-act" id="sbn-tl-act"></div>
							</div>
							<div class="sbn-tb-panel" id="sbn-tl-panel" hidden></div>
						</li>
					</ul>
				</section>

				<section class="sbn-ub-about" aria-labelledby="sbn-about-title">
					<div class="sbn-intro">
						<span class="sbn-balloon"><?php 
        echo $svg['balloon'];
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?></span>
						<div class="sbn-txt">
							<h2 id="sbn-about-title"><?php 
        esc_html_e('About Smash Balloon', 'sb-common');
        ?></h2>
							<p><?php 
        esc_html_e('Social media feeds for WordPress, trusted by over 1.75 million sites.', 'sb-common');
        ?></p>
						</div>
						<div class="sbn-links">
							<a href="https://smashballoon.com/about/?utm_campaign=social-feeds&amp;utm_source=support-page" target="_blank" rel="noopener"><?php 
        esc_html_e('Meet the team', 'sb-common');
        ?> <span aria-hidden="true">&rsaquo;</span><span class="screen-reader-text"><?php 
        esc_html_e('(opens in a new tab)', 'sb-common');
        ?></span></a>
						</div>
					</div>
					<div class="sbn-ub-fam" id="sb-pluginlist-ctn">
						<div class="sbn-fam-hd">
							<h3><?php 
        esc_html_e('Our plugins', 'sb-common');
        ?></h3>
							<span><?php 
        esc_html_e('Every plugin below is covered by the same support team and licence.', 'sb-common');
        ?></span>
						</div>
						<ul>
							<?php 
        foreach (self::family() as $row) {
            ?>
								<li data-platform="<?php 
            echo esc_attr($row['key']);
            ?>">
									<div class="sbn-top">
										<img class="sbn-bico" src="<?php 
            echo esc_url(NavManager::asset($row['icon']));
            ?>" alt="">
										<span class="sbn-nm"><?php 
            echo esc_html($row['name']);
            ?></span>
									</div>
									<div class="sbn-sub" data-done="<?php 
            echo esc_attr($row['fam']);
            ?>"><?php 
            echo esc_html('inactive' === $row['state'] ? isset($row['idle']) ? $row['idle'] : sprintf(
                /* translators: %s: plugin name */
                __('Installed, activate to start showing %s.', 'sb-common'),
                $row['name']
            ) : $row['fam']);
            ?></div>
									<div class="sbn-act">
										<?php 
            if ('active' === $row['state']) {
                ?>
											<button type="button" class="sbn-btn sbn-btn-sm sbn-is-done" disabled><?php 
                echo $svg['done'];
                // phpcs:ignore WordPress.Security.EscapeOutput 
                esc_html_e('Activated', 'sb-common');
                ?></button>
										<?php 
            } elseif (NavManager::can_add($row)) {
                ?>
											<?php 
                NavManager::render_add_button($row, 'sbn-btn sbn-btn-sm', 'inactive' === $row['state'] ? $svg['power'] : $svg['install']);
                ?>
										<?php 
            }
            ?>
									</div>
								</li>
							<?php 
        }
        ?>
						</ul>
					</div>
				</section>
			</div>
		</div>

		<div class="sbn-tb-overlay" id="sbn-tl-about" role="dialog" aria-modal="true" aria-labelledby="sbn-tl-about-title" hidden>
			<div class="sbn-tb-modal">
				<button type="button" class="sbn-tb-modal-cls" data-close aria-label="<?php 
        esc_attr_e('Close', 'sb-common');
        ?>"><?php 
        echo $svg['close'];
        // phpcs:ignore WordPress.Security.EscapeOutput 
        ?></button>
				<h2 id="sbn-tl-about-title"><?php 
        esc_html_e('Temporary Login Links', 'sb-common');
        ?></h2>
				<div class="sbn-tb-keyband"><svg viewBox="0 0 30 30" aria-hidden="true"><path d="M8.75 18.75c1.04 0 1.93-.36 2.66-1.09.73-.73 1.09-1.62 1.09-2.66 0-1.04-.36-1.93-1.09-2.66-.73-.73-1.62-1.09-2.66-1.09-1.04 0-1.93.36-2.66 1.09C5.36 13.07 5 13.96 5 15c0 1.04.36 1.93 1.09 2.66.73.73 1.62 1.09 2.66 1.09Zm0 3.75c-2.08 0-3.85-.73-5.31-2.19C1.98 18.85 1.25 17.08 1.25 15c0-2.08.73-3.85 2.19-5.31C4.9 8.23 6.67 7.5 8.75 7.5c1.69 0 3.16.48 4.42 1.44 1.26.96 2.14 2.14 2.64 3.56h9.94c.17 0 .33.03.48.09.16.06.29.15.39.25l1.22 1.22c.12.12.22.27.28.42.06.16.09.32.09.49 0 .17-.03.32-.08.47-.05.15-.14.28-.27.41l-3.25 3.25c-.12.12-.26.22-.41.28-.15.06-.3.09-.47.09-.17 0-.32-.03-.47-.08-.15-.05-.28-.14-.41-.27l-1.62-1.62-1.63 1.62c-.12.13-.26.22-.4.27-.15.05-.31.08-.47.08-.17 0-.32-.03-.47-.08-.15-.05-.28-.14-.41-.27L16.25 17.5h-.44c-.52 1.5-1.43 2.71-2.72 3.63-1.29.91-2.74 1.37-4.34 1.37Z"/></svg></div>
				<div class="sbn-tb-qa">
					<?php 
        $qa = [__('What are they used for?', 'sb-common') => __('Solving an issue in your plugin might sometime require testing API access but with your setup. We do not want to expose your API keys over support messages and hence we use a temporary login link system to securely access it.', 'sb-common'), __('What can a support executive access?', 'sb-common') => __('A support team member can only access Smash Balloon plugin to make API requests. They can NOT access any other plugins, create posts or in any way modify your WordPress website.', 'sb-common'), __('Can I disable or delete the temporary login link?', 'sb-common') => __('The login link is auto-destroyed in 14 days. You can also manually delete it any time you want.', 'sb-common')];
        $n = 0;
        foreach ($qa as $q => $a) {
            ?>
						<div class="sbn-tb-qa-item">
							<span class="sbn-tb-qa-num" aria-hidden="true"><?php 
            echo (int) ++$n;
            ?></span>
							<div><strong><?php 
            echo esc_html($q);
            ?></strong><p><?php 
            echo esc_html($a);
            ?></p></div>
						</div>
					<?php 
        }
        ?>
				</div>
				<div class="sbn-tb-modal-foot">
					<button type="button" class="sbn-btn sbn-btn-blue" data-close><?php 
        echo $svg['dismiss'];
        // phpcs:ignore WordPress.Security.EscapeOutput 
        esc_html_e('Dismiss', 'sb-common');
        ?></button>
				</div>
			</div>
		</div>
		<?php 
    }
    /**
     * "Our plugins": inactive first, then available, then active, as designed.
     *
     * @return array
     */
    private static function family()
    {
        $rows = NavManager::platforms();
        $order = ['inactive' => 0, 'available' => 1, 'active' => 2];
        uasort($rows, function ($a, $b) use ($order) {
            return $order[$a['state']] - $order[$b['state']];
        });
        return $rows;
    }
    /**
     * A listed link whose time is up: its support account is deleted now and the row says so once, with Create a new
     * link for the same plugin (nav design, Temporary Login "Expired"). The hourly sweep alone left it listed and blocking.
     *
     * @param \WP_User $user Support user.
     * @param array    $link Row for nav.js.
     *
     * @return array
     */
    private static function expired_link($user, $link)
    {
        if ($link['exp'] < time() && TempLogin::reap($user)) {
            // as TempLogin::expired()
            $link['gone'] = \true;
            $link['url'] = '';
        }
        return $link;
    }
    /**
     * Data for the page script: doc index, the plugins each tool can act on,
     * and the Temporary Login links that exist now. Support page only.
     *
     * @return array
     */
    public static function script_data()
    {
        $data = NavManager::data();
        $copy = NavManager::details();
        $tools = [];
        $links = [];
        $docs = [];
        foreach (NavManager::plugins() as $key => $plugin) {
            $p = $data[$key];
            foreach ($copy[$key]['docs'] as $title => $url) {
                $docs[] = [$title, $url, NavManager::asset($p['icon'])];
            }
            $tools[$key] = [
                'name' => $p['name'],
                'icon' => NavManager::asset($p['icon']),
                // The report is admin only (see system_info()), so others get no menu.
                'info' => current_user_can('manage_options') && null !== NavManager::info($key),
                // The plugin's own backend, else the shared one (TempLogin).
                'temp' => current_user_can('create_users') && \false !== $p['temp'] ? $p['temp'] ? $p['temp'] : 'sb_nav' : '',
                'tnon' => '',
                // Seconds to add to the expiry its create answer sends (CFF and Reviews store site time), so nav.js shows UTC as listed.
                'utc' => $p['temp'] ? TempLogin::utc('smash_' . $p['temp'] . '_expires', 0) : 0,
            ];
            if ($tools[$key]['temp']) {
                // Only for users who may use the tool: the AJAX checks it again.
                $tools[$key]['tnon'] = wp_create_nonce($tools[$key]['temp'] . '-admin');
            }
            // Shared support users (TempLogin) of every plugin, whatever its backend now: a link made on the shared
            // backend before the plugin had its own (Reviews) stays listed and revocable there (temp, tnon).
            // '' (shown once) for links made before the token was kept encrypted.
            foreach (current_user_can('create_users') ? TempLogin::users($key) : [] as $user) {
                $links[] = self::expired_link($user, ['key' => $key, 'id' => $user->ID, 'url' => TempLogin::link($user->ID), 'exp' => (int) get_user_meta($user->ID, TempLogin::EXP, \true), 'temp' => 'sb_nav', 'tnon' => wp_create_nonce(TempLogin::NONCE)]);
            }
            if (!$tools[$key]['temp'] || !$p['temp']) {
                continue;
                // none of its own: the shared backend, or no Temporary Login
            }
            $meta = 'smash_' . $p['temp'];
            foreach (get_users(['meta_key' => $meta . '_token', 'meta_compare' => 'EXISTS']) as $user) {
                $links[] = self::expired_link($user, ['key' => $key, 'id' => $user->ID, 'url' => admin_url('/?' . $meta . '_token=' . get_user_meta($user->ID, $meta . '_token', \true)), 'exp' => TempLogin::utc($meta . '_expires', get_user_meta($user->ID, $meta . '_expires', \true))]);
            }
        }
        // Licences cover the whole family, so their docs are in the index once.
        $brand = 'data:image/svg+xml,' . rawurlencode(str_replace('<svg ', '<svg xmlns="http://www.w3.org/2000/svg" ', NavManager::svg('balloon')));
        foreach ([__('Licenses explained', 'sb-common') => 'licenses-explained/', __('License renewals', 'sb-common') => 'license-renewals/', __('License upgrades', 'sb-common') => 'license-upgrades/', __("My license key won't activate", 'sb-common') => 'my-license-key-wont-activate/'] as $title => $slug) {
            $docs[] = [$title, 'https://smashballoon.com/doc/' . $slug, $brand];
        }
        return [
            'nonce' => wp_create_nonce('sb_nav'),
            'docs' => $docs,
            'find' => 'https://smashballoon.com/?post_type=doc&utm_campaign=social-feeds&utm_source=support-page&utm_medium=docs-search&s=',
            // smashballoon.com doc search, the words appended
            'tools' => $tools,
            'links' => $links,
            'admin' => current_user_can('manage_options'),
            // System Info is admins only
            'i18n' => [
                'result' => __('1 doc found.', 'sb-common'),
                'results' => __('%d docs found.', 'sb-common'),
                'none' => __('No docs match. Try the topics below, or submit a ticket.', 'sb-common'),
                /* translators: %s: the search words */
                'all' => __('Search all docs for "%s"', 'sb-common'),
                'newtab' => __('(opens in a new tab)', 'sb-common'),
                'copying' => __('Copying…', 'sb-common'),
                'copied' => __('Copied', 'sb-common'),
                'sysok' => __('System info for %s copied to the clipboard.', 'sb-common'),
                'create' => __('Create', 'sb-common'),
                'creating' => __('Creating a temporary login link.', 'sb-common'),
                'created' => __('Temporary login link created for %s.', 'sb-common'),
                'deleted' => __('Temporary login link deleted.', 'sb-common'),
                'linkon' => __('link active', 'sb-common'),
                'learn' => __('Learn more', 'sb-common'),
                'plugin' => __('Plugin', 'sb-common'),
                'link' => __('Link', 'sb-common'),
                'expires' => __('Expires', 'sb-common'),
                'actions' => __('Actions', 'sb-common'),
                'copylink' => __('Copy link', 'sb-common'),
                'delete' => __('Delete', 'sb-common'),
                'days' => __('in %d days', 'sb-common'),
                'hidden' => __('Shown once, when created. Delete and create a new one to copy it again.', 'sb-common'),
                'tomorrow' => __('tomorrow', 'sb-common'),
                'today' => __('today', 'sb-common'),
                'expired' => __('Expired', 'sb-common'),
                'reaped' => __('Expired, support account deleted', 'sb-common'),
                'recreate' => __('Create a new link', 'sb-common'),
                'dead' => __('This link no longer signs anyone in.', 'sb-common'),
                'error' => __('Something went wrong. Please try again.', 'sb-common'),
                /* translators: %s: plugin name */
                'delask' => __('Delete the %s temporary login? Our support team loses access right away.', 'sb-common'),
                'nocopy' => __('Copy failed. Select the text and press Ctrl+C.', 'sb-common'),
                'copyfail' => __('Copy failed', 'sb-common'),
                'cancel' => __('Cancel', 'sb-common'),
                'close' => __('Close', 'sb-common'),
                'adminsonly' => __('Admins only', 'sb-common'),
            ],
        ];
    }
    /**
     * Feed Analytics' System Info report. Its old pages had none, so it is built
     * here, in the sections and layout of the other plugins' reports.
     *
     * @return string
     */
    public static function feed_analytics_info()
    {
        global $wpdb;
        $row = function ($label, $value) {
            return str_pad($label . ':', 26) . $value . "\n";
        };
        $yes = function ($on) {
            return $on ? 'Yes' : 'No';
        };
        $out = "## SITE/SERVER INFO: ##\n";
        $out .= $row('Plugin Version', 'Feed Analytics ' . (defined('SB_ANALYTICS_VERSION') ? SB_ANALYTICS_VERSION : ''));
        $out .= $row('Site URL', site_url());
        $out .= $row('Home URL', home_url());
        $out .= $row('WordPress Version', get_bloginfo('version'));
        $out .= $row('PHP Version', \PHP_VERSION);
        $out .= $row('Web Server Info', isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : '');
        $out .= $row('PHP allow_url_fopen', $yes(ini_get('allow_url_fopen')));
        $out .= $row('PHP cURL', $yes(is_callable('curl_init')));
        $out .= $row('JSON', $yes(function_exists('json_decode')));
        $out .= $row('SSL Stream', $yes(in_array('https', stream_get_wrappers(), \true)));
        if (!function_exists('get_plugins')) {
            require_once \ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $out .= "\n## ACTIVE PLUGINS: ##\n";
        foreach (get_plugins() as $file => $plugin) {
            if (is_plugin_active($file)) {
                $out .= $plugin['Name'] . ': ' . $plugin['Version'] . "\n";
            }
        }
        $license = (array) get_option('sb_analytics_license_info', []);
        $out .= "\n## GLOBAL SETTINGS: ##\n";
        $out .= 'License key: ' . (empty($license['key']) ? 'Not added' : $license['key']) . "\n";
        $out .= 'License status: ' . (empty($license['status']) ? 'Inactive' : sanitize_key($license['status'])) . "\n";
        $out .= 'License expires: ' . (empty($license['expires']) ? 'Not set' : $license['expires']) . "\n";
        $out .= "\n## DATABASE: ##\n";
        $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'sb_analytics_') . '%'));
        foreach ($tables as $table) {
            $out .= $table . ': ' . (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`") . ' rows, version ' . get_option('sb_analytics_table_version_' . $table, '-') . "\n";
            // phpcs:ignore WordPress.DB
        }
        if (!$tables) {
            $out .= "No Feed Analytics tables\n";
        }
        return $out;
    }
    /**
     * AJAX: one plugin's System Info report, built by the plugin's own class.
     *
     * @return void
     */
    public static function system_info()
    {
        check_ajax_referer('sb_nav', 'nonce');
        $key = isset($_POST['plugin']) ? sanitize_key(wp_unslash($_POST['plugin'])) : '';
        $info = current_user_can('manage_options') ? NavManager::info($key) : null;
        if (!$info) {
            wp_send_json_error();
        }
        // Reports end lines with <br> / </br> (the old pages rendered them), X's cron line with <\br>; copy them as lines.
        $text = preg_replace('#<\s*[/\\\\]?\s*br\s*[/\\\\]?\s*>#i', "\n", $info());
        $text = html_entity_decode(wp_strip_all_tags($text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        wp_send_json_success(self::mask_secrets(rtrim($text) . "\n\n" . self::environment($key)));
    }
    /**
     * The server and WordPress values support asks for that the plugin reports leave out.
     *
     * @param string $key Plugin key: its own cron events only (another plugin's are not this report's).
     *
     * @return string
     */
    public static function environment($key = '')
    {
        global $wpdb;
        $yes = function ($v) {
            return $v ? 'Yes' : 'No';
        };
        $theme = wp_get_theme();
        $rows = ['Database' => (\false !== stripos((string) $wpdb->db_server_info(), 'mariadb') ? 'MariaDB ' : 'MySQL ') . $wpdb->db_version(), 'PHP memory limit' => ini_get('memory_limit'), 'WP memory limit' => defined('WP_MEMORY_LIMIT') ? \WP_MEMORY_LIMIT : '', 'Max execution time' => ini_get('max_execution_time') . 's', 'Max upload size' => size_format(wp_max_upload_size()), 'Active theme' => $theme->get('Name') . ' ' . $theme->get('Version') . (is_child_theme() ? ' (child of ' . $theme->parent()->get('Name') . ')' : ''), 'Multisite' => $yes(is_multisite()), 'WP_DEBUG' => $yes(defined('WP_DEBUG') && \WP_DEBUG), 'WP_DEBUG_LOG' => $yes(defined('WP_DEBUG_LOG') && \WP_DEBUG_LOG), 'WP_DEBUG_DISPLAY' => $yes(defined('WP_DEBUG_DISPLAY') ? \WP_DEBUG_DISPLAY : \true), 'WP cron' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'Disabled (DISABLE_WP_CRON)' : 'Enabled'];
        $out = "## ENVIRONMENT: ##\n";
        foreach ($rows as $label => $value) {
            $out .= str_pad($label . ':', 22) . $value . "\n";
        }
        // Next run of each of the plugin's events, soonest first (an unlisted plugin: every Smash Balloon event).
        $own = ['instagram' => 'sbi_|sb_instagram_', 'facebook' => 'cff_', 'twitter' => 'ctf_', 'youtube' => 'sby_', 'tiktok' => 'sbtt_', 'reviews' => 'sbr_', 'social_wall' => 'sbsw_', 'feed_analytics' => 'sb_analytics_'];
        $prefix = isset($own[$key]) ? $own[$key] : 'sb|sbi|cff|ctf|sby|sbr|sbtt|sbsw|smash|threads|instagram|facebook|twitter|youtube';
        $events = [];
        foreach ((array) _get_cron_array() as $time => $hooks) {
            foreach (array_keys((array) $hooks) as $hook) {
                if (preg_match('/^(' . $prefix . ')/i', $hook) && !isset($events[$hook])) {
                    $events[$hook] = $time;
                }
            }
        }
        asort($events);
        $out .= "\n## SMASH BALLOON CRON EVENTS: ##\n";
        foreach ($events as $hook => $time) {
            $out .= str_pad($hook . ':', 40) . wp_date('Y-m-d H:i:s', $time) . ($time < time() ? ' (overdue)' : '') . "\n";
        }
        return $events ? $out : $out . "None scheduled\n";
    }
    /**
     * Hides secrets in a System Info report the way the YouTube report shows its API key: stars and the last 4
     * characters. Covers "<label with key, token, secret or password>: value" lines, every line of an
     * "## API KEYS: ##" section ("Yelp => value") and key or token parameters inside URLs.
     *
     * @param string $text Report text.
     *
     * @return string
     */
    public static function mask_secrets($text)
    {
        $mask = function ($v) {
            return strlen($v) > 4 ? str_repeat('*', strlen($v) - 4) . substr($v, -4) : $v;
        };
        // A value is a secret when it is one word of 12+ characters (not "No", "Not added", an already masked key).
        $secret = '([A-Za-z0-9_\-\.:\/+=]{12,})';
        $text = preg_replace_callback('/^(\s*[^\n:=]*(?:key|token|secret|password)[^\n:=]*(?::|=>)\s*)' . $secret . '[ \t]*$/mi', function ($m) use ($mask) {
            return $m[1] . $mask($m[2]);
        }, $text);
        $text = preg_replace_callback('/(##\s*API KEYS:\s*##[^\n]*\n)((?:[^\n#][^\n]*\n?)*)/i', function ($m) use ($mask, $secret) {
            return $m[1] . preg_replace_callback('/^(\s*[^\n]*?(?::|=>)\s*)' . $secret . '[ \t]*$/m', function ($n) use ($mask) {
                return $n[1] . $mask($n[2]);
            }, $m[2]);
        }, $text);
        return preg_replace_callback('/([?&](?:access_token|api_key|apikey|key|token|secret)=)([^&\s"\\\\]{8,})/i', function ($m) use ($mask) {
            return $m[1] . ('REDACTED' === $m[2] ? $m[2] : $mask($m[2]));
        }, $text);
    }
}
