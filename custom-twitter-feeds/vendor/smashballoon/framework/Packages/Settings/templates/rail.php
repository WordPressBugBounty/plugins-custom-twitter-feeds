<?php

namespace Smashballoon\TwitterFeed\Vendor;

/**
 * Lite upgrade rail from the SBR-83 mockups.
 *
 * @var array  $map       Resolved map; `rail` holds logo, logo_size, kicker, product, features, urls.
 * @var string $asset_url URL of the package assets directory (set by SettingsPage::render()).
 *
 * @package Settings
 */
if (!\defined('ABSPATH')) {
    exit;
}
$sb_rail = $map['rail'];
$sb_img = $page->asset_url() . 'img/';
?>
<div class="railcard">
	<div class="railhead">
		<img src="<?php 
echo \esc_url($sb_img . $sb_rail['logo']);
?>" width="<?php 
echo (int) $sb_rail['logo_size'];
?>" height="<?php 
echo (int) $sb_rail['logo_size'];
?>" alt="">
		<span class="ttl">
			<span class="kicker"><?php 
echo \esc_html($sb_rail['kicker']);
?></span>
			<b><?php 
echo \esc_html($sb_rail['product']);
?></b>
		</span>
	</div>
	<div class="railtag">
		<img src="<?php 
echo \esc_url($sb_img . 'tag-outline.svg');
?>" width="16" height="16" alt="">
		<span><b><?php 
\esc_html_e('Lite users get 50% OFF', 'sb-common');
?></b><small><?php 
\esc_html_e('Auto-applied at checkout', 'sb-common');
?></small></span>
	</div>
	<ul class="railfeat">
		<?php 
foreach ($sb_rail['features'] as $sb_feature) {
    ?>
			<li><?php 
    echo \esc_html($sb_feature);
    ?></li>
		<?php 
}
?>
		<li class="more"><a class="railmore" href="<?php 
echo \esc_url($sb_rail['urls']['features']);
?>" target="_blank" rel="noopener"><?php 
echo \esc_html($sb_rail['more']);
?></a></li>
	</ul>
	<a class="btn primary railcta" href="<?php 
echo \esc_url($sb_rail['urls']['upgrade']);
?>" target="_blank" rel="noopener"><?php 
\esc_html_e('Upgrade to Pro', 'sb-common');
?><img src="<?php 
echo \esc_url($sb_img . 'icon-right.svg');
?>" width="16" height="16" alt=""></a>
	<a class="raildemo" href="<?php 
echo \esc_url($sb_rail['urls']['demo']);
?>" target="_blank" rel="noopener"><?php 
echo \esc_html(isset($sb_rail['demo_label']) ? $sb_rail['demo_label'] : \__('Try the live demo', 'sb-common'));
?></a>
	<div class="railtrust">
		<img src="<?php 
echo \esc_url($sb_img . 'check-shield.svg');
?>" width="16" height="16" alt="">
		<span><?php 
\esc_html_e('14-day money-back guarantee', 'sb-common');
// source: smashballoon.com refund policy and the settings design, 14 days 
?></span>
	</div>
</div>
<?php 
