<?php

namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Blocks;

class SB_Block_Utils
{
    const CATEGORY_SLUG = 'smashballoon';
    const CATEGORY_TITLE = 'Smash Balloon';
    /**
     * Render a feed shortcode by tag and feed ID.
     *
     * @param string $shortcode_tag The shortcode tag (e.g. 'instagram-feed').
     * @param int    $feed_id       The feed ID.
     *
     * @return string Rendered shortcode output, or empty string if no feed ID.
     */
    public static function render_feed_shortcode($shortcode_tag, $feed_id)
    {
        if (empty($feed_id)) {
            return '';
        }
        return do_shortcode(shortcode_unautop('[' . $shortcode_tag . ' feed=' . (int) $feed_id . ']'));
    }
    /**
     * X's "Use X branding" option, read as ctf_should_rebrand_to_x() does (stored value, default on), without
     * calling it: that builds X's translated defaults. Off means the released Twitter block title.
     *
     * @return bool
     */
    public static function x_brand()
    {
        $ctf = get_option('ctf_options');
        return !(is_array($ctf) && isset($ctf['rebranding']) && \true !== $ctf['rebranding']);
    }
    /**
     * The flag the block scripts read (window.sbXBrand), printed before the given script.
     *
     * @param string $handle Script handle.
     */
    public static function print_x_brand($handle)
    {
        wp_add_inline_script($handle, 'window.sbXBrand = ' . (self::x_brand() ? 'true' : 'false') . ';', 'before');
    }
    /**
     * Resolve the style directory path with RTL support.
     *
     * @param string $style_name    File basename (without extension).
     *
     * @return string Relative path including filename (without extension).
     */
    public static function get_style_path($style_name)
    {
        $rtl = is_rtl() ? '-rtl' : '';
        return 'dist/' . $style_name . $rtl;
    }
}
