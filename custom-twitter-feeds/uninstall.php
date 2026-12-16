<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}

// Free and Pro share every ctf_ option, table, transient and cron hook. While the other X edition
// is still installed (active or not), keep the shared data so it does not lose its settings and feeds.
if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$ctf_current_plugin          = plugin_basename( __DIR__ . '/custom-twitter-feed.php' );
$ctf_other_edition_installed = false;
foreach ( array_keys( get_plugins() ) as $ctf_plugin ) {
	if ( $ctf_plugin !== $ctf_current_plugin
		&& basename( $ctf_plugin ) === 'custom-twitter-feed.php'
		&& is_file( WP_PLUGIN_DIR . '/' . $ctf_plugin )
	) {
		$ctf_other_edition_installed = true;
		break;
	}
}

if ( ! $ctf_other_edition_installed ) {
	// Ability state tokens + single-pending slots (sb_abilities_ctf_state_*). They are
	// deliberately outside the ctf_ cache-wipe namespace, so remove them explicitly.
	// Runs even when settings are preserved: these are 15-minute secrets, not settings.
	global $wpdb;
	$ctf_options_table = $wpdb->prefix . 'options';
	$wpdb->query( "
	        DELETE
	        FROM $ctf_options_table
	        WHERE `option_name` LIKE ('\_transient\_sb\_abilities\_ctf\_state\_%')
	        " );
	$wpdb->query( "
	        DELETE
	        FROM $ctf_options_table
	        WHERE `option_name` LIKE ('\_transient\_timeout\_sb\_abilities\_ctf\_state\_%')
	        " );
}

//If the user is preserving the settings then don't delete them
$options = get_option( 'ctf_options' );
$ctf_preserve_settings = isset( $options['preserve_settings'] ) ? $options['preserve_settings'] : false;

// allow the user to preserve their settings in case they are upgrading
if ( ! $ctf_preserve_settings && ! $ctf_other_edition_installed ) {
	// Last Smash Balloon plugin: remove the family's shared nav state and support users (sb-common).
	$sb_nav = __DIR__ . '/vendor/smashballoon/framework/Packages/Navigation/uninstall.php';
	file_exists( $sb_nav ) && include $sb_nav;
	// clean up options from the database
	delete_option( 'ctf_options' );
	delete_option( 'ctf_configure' );
	delete_option( 'ctf_customize' );
	delete_option( 'ctf_style' );
	delete_option( 'ctf_statuses' );

	delete_option( 'ctf_rating_notice' );
	delete_option( 'ctf_notifications' );
	delete_option( 'ctf_local_avatars' );
	delete_option( 'ctf_cron_start_jitter' );

	// delete tweet cache in transients
	global $wpdb;
	$table_name = $wpdb->prefix . "options";
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%\_transient\_ctf\_%')
        " );
	$wpdb->query( "
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%\_transient\_timeout\_ctf\_%')
        " );

	//Delete all persistent caches (start with ctf_!)
	global $wpdb;
	$table_name = $wpdb->prefix . "options";
	$result = $wpdb->query("
        DELETE
        FROM $table_name
        WHERE `option_name` LIKE ('%ctf\_\!%')
        ");
	delete_option( 'ctf_cache_list' );

	// remove any scheduled cron jobs
	wp_clear_scheduled_hook( 'ctf_cron_job' );

	delete_option( 'ctf_usage_tracking_config' );
	// Usage-tracking consent, site token and telemetry are shared with the Pro plugin. Only remove
	// them when Pro is not active, otherwise deleting the free plugin would reset Pro's consent.
	$ctf_network_active = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
	$ctf_pro_active = in_array( 'custom-twitter-feeds-pro/custom-twitter-feed.php', (array) get_option( 'active_plugins', array() ), true )
		|| isset( $ctf_network_active['custom-twitter-feeds-pro/custom-twitter-feed.php'] );
	if ( ! $ctf_pro_active ) {
		delete_option( 'ctf_usage_tracking' );
		delete_option( 'ctf_smash_usage_tracking' );
		delete_option( 'ctf_smash_usage_tracking_site_token' );
		delete_option( 'ctf_smash_usage_tracking_schedule' );
		delete_option( 'ctf_smash_usage_events' );
		delete_option( 'ctf_smash_usage_active_dates' );
		delete_option( 'ctf_smash_usage_session_durations' );
	}

	wp_clear_scheduled_hook( 'ctf_usage_tracking_cron' );
	wp_clear_scheduled_hook( 'ctf_free_smash_usage_tracking_cron' );
	wp_clear_scheduled_hook( 'ctf_feed_update' );

	delete_option( 'ctf_db_version' );
	delete_option( 'ctf_ver' );
	delete_option( 'ctf_welcome_seen' );
	delete_option( 'ctf_rating_notice' );
	delete_option( 'ctf_notifications' );
	delete_option( 'ctf_newuser_notifications' );
	delete_option( 'ctf_statuses' );
	delete_option( 'ctf_cron_report' );
	delete_option( 'ctf_legacy_feed_settings' );
	delete_option( 'ctf_check_license_api_when_expires' );
	delete_option( 'ctf_license_last_check_timestamp' );
	delete_option( 'ctf_license_data' );
	delete_option( 'ctf_license_key' );
	delete_option( 'ctf_license_status' );
	delete_option( 'ctf_api_call_log' );
	delete_option( 'ctf_errors' );
	delete_option( 'ctf_one_click_upgrade' );
	delete_option( 'ctf_review_consent' );
	delete_option( 'ctf_theme_styles' );
	delete_option( 'ctf_twitter_cards' );
	delete_option( 'ctf_version' );
	delete_option( 'sb_ctf_cached_usernames' );
	delete_option( 'sbc_deprecated_backup_x' );
	delete_transient( 'custom_twitter_feeds_rating_notice_waiting' );
	delete_transient( 'twitter_feed_dismiss_lite' );
	wp_clear_scheduled_hook( 'ctf_cron_additional_batch' );
	wp_clear_scheduled_hook( 'ctf_smash_twitter_feed_update' );

	global $wpdb;

	$locator_table_name = $wpdb->prefix . 'ctf_feed_locator';
	$wpdb->query( "DROP TABLE IF EXISTS $locator_table_name" );

	$feed_caches_table_name = $wpdb->prefix . 'ctf_feed_caches';
	$wpdb->query( "DROP TABLE IF EXISTS $feed_caches_table_name" );

	$feeds_table_name = $wpdb->prefix . 'ctf_feeds';
	$wpdb->query( "DROP TABLE IF EXISTS $feeds_table_name" );

	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ctf_posts" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ctf_feeds_posts" );
}


// Gate epoch (sb_abilities_ctf_gate_epoch). Removed even when settings are preserved, and deliberately AFTER the
// ctf_options delete above: deleting ctf_options fires the epoch-recording hook when the plugin
// is loaded, which would re-create this option. (uninstall.php runs without the plugin loaded,
// so that is not expected here, but the ordering keeps it correct either way.)
if ( ! $ctf_other_edition_installed ) {
	delete_option( 'sb_abilities_ctf_gate_epoch' );
}
