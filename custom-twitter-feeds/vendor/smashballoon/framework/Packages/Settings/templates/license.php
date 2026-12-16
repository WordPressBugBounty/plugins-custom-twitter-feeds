<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * License Key row: Lite, Active, Inactive and Expired, markup as in the SBR-83 mockups.
 *
 * Buttons and links post to the plugin's existing license AJAX actions, so
 * license storage and the EDD calls stay where they are today.
 *
 * @var array $row License item from the map: product, status (field),
 *                 data (field with EDD expiry), actions, urls, lrow (bool).
 *
 * @package Settings
 */
if (!\defined('ABSPATH')) {
    exit;
}
$sb_lid = 'sb-lic-' . \substr(\md5(\wp_json_encode($row['status'])), 0, 8);
// unique per license row
$sb_status = (string) \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\SettingsPage::stored($row['status']);
if ('data' === $row['state'] && !empty($row['data']) && 'inactive' !== $sb_status) {
    // The old page reads the state from the stored EDD data (Instagram), not the status option.
    // Deactivate sets the status to 'inactive' but can leave the data saying 'valid', so inactive wins.
    $sb_data = (array) \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\SettingsPage::stored($row['data']);
    $sb_status = isset($sb_data['license']) ? (string) $sb_data['license'] : $sb_status;
} elseif ('expires' === $row['state'] && !empty($row['data'])) {
    // The old page reads a past expiry date as expired without storing it (Feed Analytics).
    $sb_data = (array) \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\SettingsPage::stored($row['data']);
    $sb_time = isset($sb_data['expires']) ? \strtotime((string) $sb_data['expires']) : \false;
    $sb_status = $sb_time && $sb_time < \time() ? 'expired' : $sb_status;
}
// `lite_key`: the Lite page still showed a stored active key with Deactivate (YouTube), under the Lite copy.
$sb_free = 'free' === $page->plan();
if ($sb_free && !(!empty($row['lite_key']) && 'valid' === $sb_status)) {
    $sb_state = 'lite';
} elseif ('valid' === $sb_status) {
    $sb_state = 'active';
} elseif ('expired' === $sb_status) {
    $sb_state = 'expired';
} else {
    $sb_state = 'inactive';
}
$sb_actions = $row['actions'];
$sb_urls = \array_merge(['manage' => 'https://smashballoon.com/account/downloads/', 'upgrade' => '', 'renew' => ''], isset($row['urls']) ? $row['urls'] : []);
$sb_lrow = !isset($row['lrow']) || $row['lrow'];
// Feed Analytics is Pro only, so an inactive or expired license reads as on every Pro plugin (stored key masked, status line, Activate), never "Lite".
$sb_has_key = !empty($row['key']) && '' !== \trim((string) \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\SettingsPage::stored($row['key']));
$sb_bad_key = 'inactive' === $sb_state && $sb_has_key && \in_array($sb_status, ['invalid', 'disabled', 'revoked', 'site_inactive', 'item_name_mismatch', 'key_mismatch'], \true);
$sb_masked = \in_array($sb_state, ['active', 'expired'], \true);
$sb_exp_line = 'expired' === $sb_state && (!isset($row['expired_line']) || $row['expired_line']);
// TikTok, Reviews and Social Wall showed no expiry line
$sb_expires = $sb_exp_line && !empty($row['data']) ? \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Sources::expires($row['data']) : '';
$sb_renews = !empty($row['lite_badge']) && 'active' === $sb_state && !empty($sb_data['expires']) ? \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Sources::expires($row['data']) : '';
// Feed Analytics: "Renews on", the date formatted as the mockups ("August 02, 2026")
$sb_args = function ($action) use ($row) {
    return empty($row['args'][$action]) ? '' : ' data-sb-args="' . \esc_attr(\wp_json_encode($row['args'][$action])) . '"';
};
$sb_link = function ($action, $label) use ($sb_actions, $sb_args) {
    if (!empty($sb_actions[$action])) {
        \printf('<a href="#" role="button" data-sb-license="%s" data-sb-kind="%s"%s>%s</a>', \esc_attr($sb_actions[$action]), \esc_attr($action), $sb_args($action), \esc_html($label));
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $sb_args.
    }
};
// The released status line per plugin (map `status_text`, by stored status first, then by state).
$sb_status_text = \array_merge([
    /* translators: %s: product name */
    'active' => \__('Your %s license is Active!', 'sb-common'),
    /* translators: %s: product name */
    'inactive' => \__('Your %s license is Inactive!', 'sb-common'),
    /* translators: %s: product name */
    'expired' => \__('Your %s license is Expired!', 'sb-common'),
], isset($row['status_text']) ? (array) $row['status_text'] : []);
$sb_line = 'active' !== $sb_state && isset($sb_status_text[$sb_status]) ? $sb_status_text[$sb_status] : (isset($sb_status_text[$sb_state]) ? $sb_status_text[$sb_state] : '');
// Success and failure lines after a license action, as the released page showed them (settings.js license()).
$sb_msgs = isset($row['msgs']) ? (array) $row['msgs'] : [];
?>
<div class="lstate on" data-ls="<?php 
echo \esc_attr($sb_state);
?>" data-sb-lid="<?php 
echo \esc_attr($sb_lid);
?>"<?php 
echo $sb_msgs ? ' data-sb-msgs="' . \esc_attr(\wp_json_encode($sb_msgs)) . '"' : '';
?>>
	<?php 
if ($sb_free) {
    ?>
		<div class="lrow">
			<p class="status">
				<?php 
    \esc_html_e('You are using the Lite version of the plugin, no license needed. Enjoy! 🙂 To unlock more features, consider', 'sb-common');
    ?>
				<a href="<?php 
    echo \esc_url(!empty($sb_urls['upgrade_key']) ? $page->renew_url($sb_urls['upgrade'], 'license_key') : $sb_urls['upgrade']);
    ?>" target="_blank" rel="noopener"><?php 
    \esc_html_e('Upgrading to Pro', 'sb-common');
    ?></a>.
			</p>
			<p class="plan"><?php 
    \esc_html_e('As a valued user of our Lite plugin, you receive 50% OFF - automatically applied at checkout!', 'sb-common');
    ?></p>
		</div>
	<?php 
}
?>
	<?php 
echo $sb_lrow && 'inactive' !== $sb_state ? '<div class="lrow">' : '';
?>
		<?php 
if ($sb_free) {
    ?>
			<p class="acthint" id="<?php 
    echo \esc_attr($sb_lid);
    ?>-status">
				<?php 
    /* translators: %s: product name */
    echo \esc_html(\sprintf(\__('Already purchased? Simply enter your license key below to activate %s.', 'sb-common'), $row['product']));
    ?>
			</p>
			<?php 
    if ('lite' === $sb_state && !empty($row['install']) && \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\SettingsPage::is_dev_url()) {
        // one-click Install Pro cannot run on a local site (the plugin's upgrader is_dev_url) 
        ?>
				<p class="acthint devnote">
					<?php 
        \printf(
            /* translators: 1: product name, 2: link to the account downloads page */
            \esc_html__('One-click upgrade needs a live site. On a local site, download %1$s from %2$s and upload it.', 'sb-common'),
            \esc_html($row['product']),
            '<a href="' . \esc_url(\Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Schema::utm('https://smashballoon.com/account/downloads/', 'dev-site-download')) . '" target="_blank" rel="noopener">' . \esc_html__('your account', 'sb-common') . '</a>'
        );
        ?>
				</p>
			<?php 
    }
    ?>
		<?php 
} elseif (!empty($row['lite_badge']) && 'active' === $sb_state) {
    ?>
			<p class="status" id="<?php 
    echo \esc_attr($sb_lid);
    ?>-status"><span class="badge on"><?php 
    \esc_html_e('Active', 'sb-common');
    ?></span>
				<?php 
    if ($sb_renews) {
        ?>
					<span class="renews"><?php 
        \esc_html_e('Renews on', 'sb-common');
        ?> <b><?php 
        echo \esc_html($sb_renews);
        ?></b></span>
				<?php 
    }
    ?>
			</p>
		<?php 
} else {
    ?>
			<p class="status" id="<?php 
    echo \esc_attr($sb_lid);
    ?>-status"><?php 
    echo \wp_kses(\sprintf($sb_line, '<b>' . \esc_html($row['product']) . '</b>'), ['b' => []]);
    ?></p>
		<?php 
}
?>
		<div class="keyrow">
			<span class="keywrap">
				<?php 
if ($sb_masked) {
    ?>
					<input type="text" value="<?php 
    echo \esc_attr(\str_repeat('•', 20));
    ?>" readonly aria-label="<?php 
    \esc_attr_e('License key (masked)', 'sb-common');
    ?>" aria-describedby="<?php 
    echo \esc_attr($sb_lid . '-status' . ($sb_exp_line ? ' ' . $sb_lid . '-err' : ''));
    ?>"<?php 
    echo 'expired' === $sb_state ? ' aria-invalid="true"' : '';
    ?>>
					<span class="check<?php 
    echo 'expired' === $sb_state ? ' bad' : '';
    ?>" aria-hidden="true"><?php 
    echo 'expired' === $sb_state ? '✕' : '✓';
    ?></span>
				<?php 
} else {
    ?>
					<?php 
    // A stored key always shows, masked like the active row; typing replaces it, Activate with the mask uses the stored key. 
    ?>
					<input type="password" data-sb-license-key<?php 
    echo $sb_has_key ? ' data-sb-stored value="' . \esc_attr(\Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\SettingsPage::MASK) . '"' : '';
    echo 'lite' !== $sb_state && !empty($row['remove']) && \Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\SettingsPage::can_remove_license(['remove' => $row['remove'], 'status' => $row['status'], 'key' => $row['key']]) ? ' data-sb-remove="' . \esc_attr(isset($row['remove']['ext']) ? $row['remove']['ext'] : '') . '"' : '';
    // emptied + Save removes it, like the old Save; the value names a Facebook extension row 
    ?> placeholder="<?php 
    \esc_attr_e('Paste license key here', 'sb-common');
    ?>" aria-label="<?php 
    \esc_attr_e('License key', 'sb-common');
    ?>" aria-describedby="<?php 
    echo \esc_attr($sb_lid . '-status');
    ?>"<?php 
    echo $sb_bad_key ? ' aria-invalid="true"' : '';
    ?> autocomplete="new-password" spellcheck="false">
					<?php 
    // Show / Hide as on every other masked secret: hidden on the stored mask (the key never reaches the browser), shown once a key is typed (settings.js). 
    ?>
					<button type="button" class="btn quiet" data-sb-unmask hidden><?php 
    \esc_html_e('Show', 'sb-common');
    ?></button>
				<?php 
}
?>
			</span>
			<?php 
if ('active' === $sb_state) {
    ?>
				<button type="button" class="btn" data-sb-license="<?php 
    echo \esc_attr($sb_actions['deactivate']);
    ?>" data-sb-kind="deactivate"<?php 
    echo $sb_args('deactivate');
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
    ?>><?php 
    \esc_html_e('Deactivate', 'sb-common');
    ?></button>
			<?php 
} else {
    ?>
				<button type="button" class="btn primary" data-sb-license="<?php 
    echo \esc_attr($sb_actions['activate']);
    ?>" data-sb-kind="activate"<?php 
    echo $sb_args('activate');
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
    ?>><?php 
    'lite' === $sb_state && !empty($row['install']) ? \esc_html_e('Install Pro', 'sb-common') : \esc_html_e('Activate', 'sb-common');
    ?></button>
			<?php 
}
?>
		</div>
		<?php 
if ($sb_exp_line) {
    ?>
			<p class="err" id="<?php 
    echo \esc_attr($sb_lid);
    ?>-err">
				<?php 
    echo \esc_html($sb_expires ? \sprintf(\__('The license expired on %s. Please renew it and try again.', 'sb-common'), $sb_expires) : \__('The license has expired. Please renew it and try again.', 'sb-common'));
    ?>
				<a href="<?php 
    echo \esc_url($sb_urls['renew'] && $sb_has_key ? $page->renew_url($sb_urls['renew']) : $sb_urls['renew']);
    ?>" target="_blank" rel="noopener"><?php 
    \esc_html_e('Renew', 'sb-common');
    ?></a>
			</p>
		<?php 
}
?>
		<div class="meta">
			<?php 
// The same links on every plugin and every row, in the mockups' order: Manage license (Active only), Test connection, Recheck license, Upgrade.
if ('active' === $sb_state) {
    ?>
				<a href="<?php 
    echo \esc_url($sb_urls['manage']);
    ?>" target="_blank" rel="noopener"><?php 
    \esc_html_e('Manage License', 'sb-common');
    ?></a>
				<?php 
}
$sb_link('test', \__('Test Connection', 'sb-common'));
// always, as released; TikTok and Reviews Lite use the shared store check (SettingsPage::ajax_license, sb_settings_test_store)
// The Lite card has no Recheck license, as every mockup (recheck_always: Social Wall, YouTube Lite). With no stored key
// there is nothing to recheck: the link only answered "Enter a license key first". Nor after Deactivate: the store's
// answer for a key no longer active here is a url-less 'valid', which Recheck would store again (X re-activated the site).
if (($sb_has_key || empty($row['key'])) && ('lite' !== $sb_state || !empty($row['recheck_always'])) && !\in_array($sb_status, isset($row['inactive']) ? $row['inactive'] : ['inactive', 'deactivated'], \true)) {
    $sb_link('recheck', \__('Recheck license', 'sb-common'));
}
?>
			<?php 
if ($sb_urls['upgrade'] && !(!empty($row['upgrade_inactive']) && 'active' === $sb_state)) {
    // Feed Analytics: released showed Upgrade only without an active license 
    ?>
				<a class="up" href="<?php 
    echo \esc_url(!empty($sb_urls['upgrade_key']) ? $page->renew_url($sb_urls['upgrade'], 'license_key') : $sb_urls['upgrade']);
    ?>" target="_blank" rel="noopener"><?php 
    \esc_html_e('Upgrade', 'sb-common');
    ?></a>
			<?php 
}
?>
		</div>
	<?php 
echo $sb_lrow && 'inactive' !== $sb_state ? '</div>' : '';
?>
</div>
<?php 
