<?php

use TwitterFeed\CTF_Feed;
use TwitterFeed\CtfFeed;
use TwitterFeed\CTF_Settings;
use TwitterFeed\CTF_GDPR_Integrations;
use TwitterFeed\Admin\CTF_Global_Settings;

function ctf_should_rebrand_to_x() {
	$ctf_settings = wp_parse_args(get_option('ctf_options'), (new CTF_Global_Settings)->default_settings_options());
	return isset( $ctf_settings['rebranding'] ) && $ctf_settings['rebranding'] === true;
}

/**
 * Reduces a user-supplied value to a whitespace-separated list of CSS class names.
 *
 * Characters that carry meaning in HTML markup are removed rather than encoded, so the
 * result is safe to concatenate into a class list. Characters that are legal in modern
 * class names -- ':' (variant prefixes), '/', '.', '-' and '_' -- are preserved so
 * utility-framework and namespaced class names survive unchanged.
 *
 * @param mixed $value Raw class list.
 *
 * @return string Sanitized, whitespace-normalized class list.
 *
 * @since 2.7.1
 */
function ctf_sanitize_css_class_list( $value ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}

	$value = wp_strip_all_tags( (string) $value );

	// Control characters become separators rather than being deleted, so that a newline
	// or tab between two class names cannot silently merge them into one.
	// Bails to an empty class list on malformed UTF-8.
	$stripped = preg_replace( '/[^\P{C}]/u', ' ', $value );
	if ( null === $stripped ) {
		return '';
	}

	$stripped = preg_replace( '/[<>"\'`=\\\\]/', '', $stripped );
	$stripped = preg_replace( '/\s+/', ' ', (string) $stripped );

	return trim( (string) $stripped );
}

/**
 * May include support for templates in theme folders in the future
 *
 * @return string full path to template
 *
 * @since 2.0 custom templates supported
 */
function ctf_get_feed_template_part( $part, $settings = array() ) {
	$options = get_option( 'ctf_options', array() );
	$file = '';
	$settings['customtemplates'] = isset( $options['customtemplates'] ) ? $options['customtemplates'] !== 'false' : false;

	$using_custom_templates_in_theme = apply_filters( 'ctf_use_theme_templates', $settings['customtemplates'] );
	$generic_path = trailingslashit( CTF_PLUGIN_DIR ) . 'templates/';

	if ( $using_custom_templates_in_theme == true ) {
		$custom_header_template 			= locate_template( 'ctf/header.php', false, false );
		$custom_header_generic_template 	= locate_template( 'ctf/header-generic.php', false, false );
		$custom_header_text_template    	= locate_template( 'ctf/header-text.php', false, false );
		$custom_item_template 				= locate_template( 'ctf/item.php', false, false );
		$custom_footer_template 			= locate_template( 'ctf/footer.php', false, false );
		$custom_feed_template 				= locate_template( 'ctf/feed.php', false, false );
		$custom_author_template 			= locate_template( 'ctf/author.php', false, false );
		$custom_linkbox_template 			= locate_template( 'ctf/linkbox.php', false, false );
		$custom_actions_template 			= locate_template( 'ctf/actions.php', false, false );
	} else {
		$custom_header_template         = false;
		$custom_header_generic_template = false;
		$custom_item_template           = false;
		$custom_footer_template         = false;
		$custom_feed_template           = false;
		$custom_author_template         = false;
		$custom_linkbox_template        = false;
		$custom_actions_template        = false;
	}

	if ( $part === 'header' ) {
		if ( $custom_header_template ) {
			$file = $custom_header_template;
		} else {
			$file = $generic_path . 'header.php';
		}
	} elseif ( $part === 'header-generic' ) {
		if ( $custom_header_generic_template ) {
			$file = $custom_header_generic_template;
		} else {
			$file = $generic_path . 'header-generic.php';
		}
	} if ( $part === 'header-text' ) {
		if ( $custom_header_generic_template ) {
			$file = $custom_header_text_template;
		} else {
			$file = $generic_path . 'header-text.php';
		}
	} elseif ( $part === 'item' ) {
		if ( $custom_item_template ) {
			$file = $custom_item_template;
		} else {
			$file = $generic_path . 'item.php';
		}
	} elseif ( $part === 'footer' ) {
		if ( $custom_footer_template ) {
			$file = $custom_footer_template;
		} else {
			$file = $generic_path . 'footer.php';
		}
	} elseif ( $part === 'feed' ) {
		if ( $custom_feed_template ) {
			$file = $custom_feed_template;
		} else {
			$file = $generic_path . 'feed.php';
		}
	} elseif ( $part === 'author' ) {
		if ( $custom_author_template ) {
			$file = $custom_author_template;
		} else {
			$file = $generic_path . 'author.php';
		}
	} elseif ( $part === 'linkbox' ) {
		if ( $custom_linkbox_template ) {
			$file = $custom_linkbox_template;
		} else {
			$file = $generic_path . 'linkbox.php';
		}
	} elseif ( $part === 'actions' ) {
		if ( $custom_actions_template ) {
			$file = $custom_actions_template;
		} else {
			$file = $generic_path . 'actions.php';
		}
	}

	return $file;
}

/**
 * Check if it's Customizer
 *
 * @since 2.0
*/
function ctf_doing_customizer( $settings ) {
	return !empty( $settings['customizer'] ) && $settings['customizer'] == true;
}

/**
 * @return int
 */
function ctf_get_utc_offset() {
	return get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS;
}


function ctf_current_user_can( $cap ) {
	if ( current_user_can( 'manage_twitter_feed_options' ) && 'manage_twitter_feed_options' === $cap ) {
		$cap = 'manage_twitter_feed_options';
	} elseif ( current_user_can( 'manage_custom_twitter_feeds_options' ) && 'manage_custom_twitter_feeds_options' === $cap ) {
		$cap = 'manage_custom_twitter_feeds_options';
	}

	$cap = apply_filters( 'ctf_settings_pages_capability', $cap );

	return current_user_can( $cap );
}

function ctf_get_manage_options_cap() {
	$cap = 'manage_options';
	if ( current_user_can( 'manage_twitter_feed_options' ) ) {
		$cap = 'manage_twitter_feed_options';
	} elseif ( current_user_can( 'manage_custom_twitter_feeds_options' ) ) {
		$cap = 'manage_custom_twitter_feeds_options';
	}
	$cap = apply_filters( 'ctf_settings_pages_capability', $cap );

	return $cap;
}


function ctf_clear_cache_sql() {
	global $wpdb;
	$table_name = $wpdb->prefix . 'options';
	$result     = $wpdb->query(
		"
		DELETE
		FROM $table_name
		WHERE `option_name` LIKE ('%\_transient\_ctf\_%')
		"
	);
	$wpdb->query(
		"
		DELETE
		FROM $table_name
		WHERE `option_name` LIKE ('%\_transient\_timeout\_ctf\_%')
		"
	);
}



/**
 * Whether a value is a feed ID the feed caches table can legitimately hold: a saved
 * feed's numeric ID or "legacy", optionally with the customizer suffix CtfCache adds
 * (Pro also writes "_CUSTOMIZER_MODMODE…", so a Pro-to-Free cleanup keeps those).
 *
 * @param mixed $feed_id
 *
 * @return bool
 */
function ctf_is_valid_feed_cache_id( $feed_id ) {
	if ( is_int( $feed_id ) ) {
		return $feed_id > 0;
	}

	return is_string( $feed_id ) && 1 === preg_match( '/^(?:[1-9][0-9]*|legacy)(?:_CUSTOMIZER(?:_MODMODE\w*)?)?\z/', $feed_id );
}

/**
 * Removes feed cache rows whose feed ID no request should have been able to create,
 * and the cron report that copied them, so sites injected before SMASH-2491 are clean.
 */
function ctf_remove_invalid_feed_caches() {
	global $wpdb;
	$cache_table_name = $wpdb->prefix . 'ctf_feed_caches';

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cache_table_name ) ) === $cache_table_name ) {
		// By primary key, not feed_id: the default collation ignores case and trailing
		// spaces, so "LEGACY" or "1 " would match the real feed's rows and survive
		// DISTINCT. The cron runs this on each batch it finds one in (SMASH-1707).
		$rows = $wpdb->get_results( "SELECT id, feed_id FROM $cache_table_name", ARRAY_A );
		foreach ( $rows as $row ) {
			if ( ! ctf_is_valid_feed_cache_id( $row['feed_id'] ) ) {
				$wpdb->delete( $cache_table_name, array( 'id' => $row['id'] ), array( '%d' ) );
			}
		}
	}

	// Rebuilt on the next cron run, so nothing of value is lost.
	delete_option( 'ctf_cron_report' );
}

function ctf_background_processing() {

	if ( ! isset( $_POST['feed_id'] ) ) {
		return;
	}
	$feed_id = sanitize_text_field( $_POST['feed_id'] );

	$atts_raw = isset( $_POST['atts'] ) ? json_decode( stripslashes( $_POST['atts'] ), true ) : array();
	if ( is_array( $atts_raw ) ) {
		$atts_raw = array_map( 'sanitize_text_field', $atts_raw );
	} else {
		$atts_raw = array();
	}
	$atts = $atts_raw; // now sanitized

	// This action is public and atts.feed becomes a feed cache ID, which the cron copies
	// into ctf_cron_report and the Support page renders. Only a real feed ID may get
	// that far (SMASH-2491).
	if ( isset( $atts['feed'] ) && '' !== $atts['feed'] && ! ctf_is_valid_feed_cache_id( $atts['feed'] ) ) {
		wp_die();
	}

	$location     = isset( $_POST['location'] ) && in_array( $_POST['location'], array( 'header', 'footer', 'sidebar', 'content' ), true ) ? sanitize_text_field( $_POST['location'] ) : 'unknown';
	$post_id      = isset( $_POST['post_id'] ) && $_POST['post_id'] !== 'unknown' ? (int) $_POST['post_id'] : 'unknown';
	$feed_details = array(
		'feed_id'  => $feed_id,
		'atts'     => $atts,
		'location' => array(
			'post_id' => $post_id,
			'html'    => $location,
		),
	);

	ctf_do_background_tasks( $feed_details );



	//$twitter_feed_settings = new CTF_Settings_Pro( $atts );
	//$twitter_feed_settings->set_feed_type_and_terms();
	//$tw_settings = $twitter_feed_settings->get_settings();
	$twitter_feed_object = CtfFeed::init( $atts, '', 0, array(), 0 );
	$tw_settings = $twitter_feed_object->feed_options;

	$twitter_feed = new CTF_Feed( $feed_id );
	$twitter_feed->set_cache( $tw_settings['cache_time'], $tw_settings );
	$posts = array();
	if ( $twitter_feed->regular_cache_exists() ) {
		$twitter_feed->set_post_data_from_cache();
		$posts = $twitter_feed->get_post_data();
	}

	$twitter_return['resizing'] = 'success';

	echo wp_json_encode( $twitter_return );

	wp_die();
}
add_action( 'wp_ajax_ctf_background_processing', 'ctf_background_processing' );
add_action( 'wp_ajax_nopriv_ctf_background_processing', 'ctf_background_processing' );



/**
 * Triggered by a cron event to update feeds
 *
 * @since 2.0
 */
function ctf_cron_updater() {
	$settings = ctf_get_database_settings();
	if ( ! empty( $settings['ctf_caching_type'] ) && $settings['ctf_caching_type'] === 'page' ) {
		return;
	}

	$cron_updater = new TwitterFeed\SB_Twitter_Cron_Updater();
	$cron_updater->do_feed_updates();
	ctf_do_background_tasks( array() );
}
add_action( 'ctf_feed_update', 'ctf_cron_updater' );


function ctf_maybe_ajax_theme_html( $twitter_feed, $feed_id ) {
	$options = ctf_get_database_settings();
	if ( $options['ajax_theme'] ) {
		echo TwitterFeed\CTF_Display_Elements::get_ajax_code( $options );
	}
}
add_action( 'ctf_before_feed_end', 'ctf_maybe_ajax_theme_html', 10, 2 );

/**
 * Debug report added at the end of the feed when sbi_debug query arg is added to a page
 * that has the feed on it.
 *
 * @param object $twitter_feed
 * @param string $feed_id
 */
function ctf_debug_report( $twitter_feed, $feed_id ) {

	if ( ! isset( $_GET['sbi_debug'] ) && ! isset( $_GET['sb_debug'] ) ) {
		return;
	}

	$settings_obj = new CTF_Settings( array(), array() );

	$settings = $twitter_feed->feed_options;

	$public_settings_keys = CTF_Settings::get_public_db_settings_keys();
	?>

	<p>Status</p>
	<ul>
		<li>Time: <?php echo esc_html( date( 'Y-m-d H:i:s', time() ) ); ?></li>

	</ul>
	<p>Settings</p>
	<ul>
		<?php
		foreach ( $public_settings_keys as $key ) :
			if ( isset( $settings[ $key ] ) ) :
				?>
				<li>
					<small><?php echo esc_html( $key ); ?>:</small>
					<?php
					if ( ! is_array( $settings[ $key ] ) ) :
						echo esc_html( $settings[ $key ] );
					else :
						?>
						<ul>
							<?php
							foreach ( $settings[ $key ] as $sub_key => $value ) {
								echo '<li><small>' . esc_html( $sub_key ) . ':</small> ' . esc_html( $value ) . '</li>';
							}
							?>
						</ul>
					<?php endif; ?>
				</li>

			<?php
			endif;
		endforeach;
		?>
	</ul>
	<p>GDPR</p>
	<ul>
		<?php
		$statuses = CTF_GDPR_Integrations::statuses();
		foreach ( $statuses as $status_key => $value ) :
			?>
			<li>
				<small><?php echo esc_html( $status_key ); ?>:</small>
				<?php
				if ( $value == 1 ) {
					echo 'success';
				} else {
					echo 'failed'; }
				?>
			</li>

		<?php endforeach; ?>
		<li>
			<small>Enabled:</small>
			<?php echo CTF_GDPR_Integrations::doing_gdpr( $settings ); ?>
		</li>
	</ul>
	<?php
}
add_action( 'ctf_before_feed_end', 'ctf_debug_report', 99, 2 );

function ctf_oauth_url( $page ) {
	$nonce = wp_create_nonce( 'ctf_con' );

	$admin_email = get_option( 'admin_email', '' );
	if ( is_user_logged_in() ) {
		$current_user = wp_get_current_user();
		$user_email = $current_user->user_email;
	}
	$user_email = isset( $user_email ) ? $user_email : $admin_email;
    $params = array(
        'state' => $page,
        'wordpress_user' => $user_email,
        'con_nonce' => $nonce,
        'vn' => CTF_VERSION
    );

    return add_query_arg( $params, OAUTH_PROCESSOR_URL );
}

/**
 * Summary of parse_json_data
 *
 * @param mixed $data
 *
 * @return array
 */
function parse_json_data($data)
{
	$json = json_decode($data, true);
	if (is_string($json)) {
		$json = json_decode($json, true);
	}
	return is_array($json) ? $json : [];
}

/**
 * Deletes any cache or stored data that may contain X platform data: cached and backup feeds,
 * stored link previews, resized images, cached videos and the connected account tokens.
 * Used by "Delete all platform data". Settings and feeds stay.
 */
function ctf_delete_all_platform_data() {
	global $wpdb;
	$options = get_option( 'ctf_options', array() );
	if ( is_array( $options ) ) {
		foreach ( array( 'access_token', 'access_token_secret', 'account_handle', 'account_avatar', 'site_access_token', CTF_SITE_ACCESS_TOKEN_KEY ) as $key ) {
			if ( isset( $options[ $key ] ) ) {
				$options[ $key ] = '';
			}
		}
		update_option( 'ctf_options', $options );
	}
	ctf_clear_cache_sql();
	$cache_table = $wpdb->prefix . 'ctf_feed_caches';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cache_table ) ) === $cache_table ) {
		$wpdb->query( "DELETE FROM $cache_table" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name.
	}
	if ( class_exists( '\TwitterFeed\Pro\CTF_Twitter_Card_Manager' ) ) {
		\TwitterFeed\Pro\CTF_Twitter_Card_Manager::clear_all_local();
	}
	if ( class_exists( '\TwitterFeed\Pro\CTF_Resizer' ) ) {
		\TwitterFeed\Pro\CTF_Resizer::delete_resizing_table_and_images( false );
	} else {
		// Free stores fetched posts in the same tables; Pro empties them through the resizer above.
		foreach ( array( CTF_POSTS_TABLE, CTF_FEEDS_POSTS_TABLE ) as $table ) {
			$table = $wpdb->prefix . $table;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				$wpdb->query( "TRUNCATE $table" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name.
			}
		}
	}
	delete_option( 'sb_ctf_cached_usernames' );
	if ( class_exists( '\TwitterFeed\Pro\CTF_Video_Proxy' ) ) {
		\TwitterFeed\Pro\CTF_Video_Proxy::delete_all_cached_videos();
	}
	if ( function_exists( 'ctf_clear_page_caches' ) ) {
		ctf_clear_page_caches();
	}
}
