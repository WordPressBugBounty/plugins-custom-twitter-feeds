<?php

/**
 * The Settings Page
 *
 * @since 2.0
 */

namespace TwitterFeed\Admin;
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
use TwitterFeed\Admin\CTF_Response;
use TwitterFeed\Admin\CTF_Cache_Handler;
use TwitterFeed\Builder\CTF_Feed_Builder;
use TwitterFeed\Admin\CTF_HTTP_Request;
use TwitterFeed\Pro\CTF_Resizer;
use TwitterFeed\SB_Twitter_Cron_Updater;

class CTF_Global_Settings {
	//use CTF_Settings;
	/**
	 * Admin menu page slug.
	 *
	 * @since 2.0
	 *
	 * @var string
	 */
	const SLUG = 'ctf-settings';

	/**
	 * Initializing the class
	 *
	 * @since 2.0
	 */
	function __construct(){
		$this->init();
	}

	/**
	 * Determining if the user is viewing the our page, if so, party on.
	 *
	 * @since 2.0
	 */
	public function init() {
		if ( ! is_admin() ) {
			return;
		}

		// The shared sb-common Settings page replaces this plugin's own settings UI.
		if ( class_exists( '\Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Takeover' ) ) {
			\Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Settings\Takeover::claim( 'x' );
		}

		add_action('admin_menu', [$this, 'register_menu']);
		add_action('in_admin_header', [$this, 'maybe_remove_admin_footer']);

		add_action( 'wp_ajax_ctf_activate_license', [$this, 'ctf_activate_license'] );
		add_action( 'wp_ajax_ctf_deactivate_license', [$this, 'ctf_deactivate_license'] );
		add_action( 'wp_ajax_ctf_test_connection', [$this, 'ctf_test_connection'] );
		add_action( 'wp_ajax_ctf_recheck_connection', [$this, 'ctf_recheck_connection'] );
		add_action( 'wp_ajax_ctf_import_settings_json', [$this, 'ctf_import_settings_json'] );
		add_action( 'wp_ajax_ctf_export_settings_json', [$this, 'ctf_export_settings_json'] );
		add_action( 'wp_ajax_ctf_clear_cache_settings', [$this, 'ctf_clear_cache_settings'] );
		add_action( 'wp_ajax_ctf_clear_persistent_cache', [$this, 'ctf_clear_persistent_cache'] );
		add_action( 'wp_ajax_ctf_clear_twittercard_cache', [$this, 'ctf_clear_twittercard_cache'] );
		add_action( 'wp_ajax_ctf_clear_image_resize_cache', [$this, 'ctf_clear_image_resize_cache'] );
		add_action( 'wp_ajax_ctf_dpa_reset', [$this, 'ctf_dpa_reset'] );
	}

	/**
	 * SBI Activate License Key
	 *
	 * @since 2.0
	 *
	 * @return CTF_Response
	 */
	public function ctf_activate_license() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );

		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}

		// do the form validation to check if license_key is not empty
		if ( empty( $_POST[ 'license_key' ] ) ) {
			new CTF_Response( false, array(
				'message' => __( 'License key required!', 'custom-twitter-feeds' ),
			) );
		}
		$license_key = sanitize_text_field( $_POST[ 'license_key' ] );
		// make the remote api call and get license data
		$ctf_license_data = $this->get_license_data( $license_key, 'activate_license', CTF_PRODUCT_NAME );

		// update the license data
		if( !empty( $ctf_license_data ) ) {
			update_option( 'ctf_license_data', $ctf_license_data );
		}
		// update the licnese key only when the license status is activated
		update_option( 'ctf_license_key', $license_key );
		// update the license status
		update_option( 'ctf_license_status', $ctf_license_data['license'] );

		// Check if there is any error in the license key then handle it
		$ctf_license_data = $this->get_license_error_message( $ctf_license_data );


		// Send ajax response back to client end
		$data = array(
			'licenseStatus' => $ctf_license_data['license'],
			'licenseData' => $ctf_license_data
		);
		new CTF_Response( true, $data );
	}

	/**
	 * SBI Deactivate License Key
	 *
	 * @since 2.0
	 *
	 * @return CTF_Response
	 */
	public function ctf_deactivate_license() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );

		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}

		$license_key = trim( get_option( 'ctf_license_key' ) );
		$ctf_license_data = $this->get_license_data( $license_key, 'deactivate_license', CTF_PRODUCT_NAME );
		// update the license data
		if( !empty( $ctf_license_data ) ) {
			update_option( 'ctf_license_data', $ctf_license_data );
		}
		if ( ! $ctf_license_data['success'] ) {
			new CTF_Response( false, array() );
		}
		// remove the license keys and update license key status
		if( $ctf_license_data['license'] == 'deactivated' ) {
			update_option( 'ctf_license_status', 'inactive' );
			$data = array(
				'licenseStatus' => 'inactive'
			);
			new CTF_Response( true, $data );
		}
	}

	/**
	 * SBI Test Connection
	 *
	 * @since 2.0
	 *
	 * @return CTF_Response
	 */
	public function ctf_test_connection() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );

		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}

		$license_key = get_option( 'ctf_license_key' );
		$ctf_api_params = array(
			'edd_action'=> 'check_license',
			'license'   => $license_key,
			'item_name' => urlencode( CTF_PRODUCT_NAME ) // the name of our product in EDD
		);
		$url = add_query_arg( $ctf_api_params, CTF_LICENSE_URL );
		$args = array(
			'timeout' => 60,
			'sslverify' => false
		);
		// Make the remote API request
		$request = CTF_HTTP_Request::request( 'GET', $url, $args );
		if ( CTF_HTTP_Request::is_error( $request ) ) {
			new CTF_Response( false, array(
				'hasError' => true
			) );
		}

		new CTF_Response( true, array(
			'hasError' => false
		) );
	}

	/**
	 * SBI Re-Check License
	 *
	 * @since 2.0
	 *
	 * @return CTF_Response
	 */
	public function ctf_recheck_connection() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );

		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}

		// Do the form validation
		$license_key = isset( $_POST['license_key'] ) ? sanitize_text_field( $_POST['license_key'] ) : '';
		$item_name = isset( $_POST['item_name'] ) ? sanitize_text_field( $_POST['item_name'] ) : '';
		$option_name = isset( $_POST['option_name'] ) ? sanitize_text_field( $_POST['option_name'] ) : '';
		if ( empty( $license_key ) || empty( $item_name ) ) {
			new CTF_Response( false, array() );
		}

		// make the remote license check API call
		$ctf_license_data = $this->get_license_data( $license_key, 'check_license', $item_name );

		// update options data
		$license_changed = $this->update_recheck_license_data( $ctf_license_data, $item_name, $option_name );

		// send AJAX response back
		new CTF_Response( true, array(
			'license' => $ctf_license_data['license'],
			'licenseChanged' => $license_changed
		) );
	}

	/**
	 * Update License Data
	 *
	 * @since 2.0
	 *
	 * @param array $license_data
	 * @param string $item_name
	 * @param string $option_name
	 *
	 * @return bool $license_changed
	 */
	public function update_recheck_license_data( $license_data, $item_name, $option_name ) {
		$license_changed = false;
		// if we are updating plugin's license data
		if ( CTF_PRODUCT_NAME == $item_name ) {
			// compare the old stored license status with new license status
			if ( get_option( 'ctf_license_status' ) != $license_data['license'] ) {
				$license_changed = true;
			}
			update_option( 'ctf_license_data', $license_data );
			update_option( 'ctf_license_status', $license_data['license'] );
		}

		// If we are updating extensions license data
		if ( CTF_PRODUCT_NAME != $item_name ) {
			// compare the old stored license status with new license status
			if ( get_option( 'ctf_license_status_' . $option_name ) != $license_data['license'] ) {
				$license_changed = true;
			}
			update_option( 'ctf_license_status_' . $option_name, $license_data['license'] );
		}
		// if we are updating extensions license data and it's not valid
		// then remote the extensions license status
		if ( CTF_PRODUCT_NAME != $item_name && 'valid' != $license_data['license'] ) {
			delete_option( 'ctf_license_status_' . $option_name );
		}

		return $license_changed;
	}

	/**
	 * SBI Import Feed Settings JSON
	 *
	 * @since 2.0
	 *
	 * @return CTF_Response
	 */
	public function ctf_import_settings_json() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );

		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}

		$filename = $_FILES['file']['name'];
		$ext = pathinfo($filename, PATHINFO_EXTENSION);
		if ( 'json' !== $ext ) {
			new CTF_Response( false, [] );
		}
		$imported_settings = file_get_contents( $_FILES["file"]["tmp_name"] );
		// check if the file is empty
		if ( empty( $imported_settings ) ) {
			new CTF_Response( false, [] );
		}
		$feed_return = \TwitterFeed\Builder\CTF_Feed_Saver_Manager::import_feed( $imported_settings );
		// check if there's error while importing
		if ( ! $feed_return['success'] ) {
			new CTF_Response( false, array( 'message' => $feed_return['message'] ) );
		}
		// Once new feed has imported lets export all the feeds to update in front end
		$exported_feeds = \TwitterFeed\Builder\CTF_Db::feeds_query();
		$feeds = array();
		foreach( $exported_feeds as $feed_id => $feed ) {
			$feeds[] = array(
				'id' => $feed['id'],
				'name' => $feed['feed_name']
			);
		}

		new CTF_Response( true, array(
			'feeds' => $feeds
		) );
	}

	/**
	 * SBI Export Feed Settings JSON
	 *
	 * @since 2.0
	 *
	 * @return CTF_Response
	 */
	public function ctf_export_settings_json() {
		\TwitterFeed\Builder\CTF_Feed_Builder::check_privilege();
		if ( ! isset( $_GET['feed_id'] ) ) {
			return;
		}
		$feed_id = filter_var( $_GET['feed_id'], FILTER_SANITIZE_NUMBER_INT );
		$feed = \TwitterFeed\Builder\CTF_Feed_Saver_Manager::get_export_json( $feed_id );
		$feed_info = \TwitterFeed\Builder\CTF_Db::feeds_query( array('id' => $feed_id) );
		if (empty($feed_info) || !is_string($feed)) {
			wp_send_json_error(array('message' => __('Feed not found.', 'custom-twitter-feeds')), 404);
		}
		$feed_name = strtolower($feed_info[0]['feed_name']);
		$filename = sanitize_file_name('ctf-feed-' . $feed_name . '.json');
		// SMASH-2912: echo the JSON. Many hosts disable the PHP stream helpers (fpassthru, readfile) in
		// disable_functions, and calling one made every export a fatal error (HTTP 500).
		nocache_headers();
		header('Content-type: application/json');
		header('Content-disposition: attachment; filename="' . $filename . '"');
		echo $feed; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download body.
		exit;
	}

	/**
	 * SBI Clear Cache
	 *
	 * @since 2.0
	 */
	public function ctf_clear_cache_settings() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );

		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}

		// Get the updated cron schedule interval and time settings from user input and update the database
		$model = isset( $_POST[ 'model' ] ) ? sanitize_text_field( $_POST['model'] ) : null;
		if ( $model !== null ) {
			$model = (array) \json_decode( \stripslashes( $model ) );
			$feeds = (array) $model['feeds'];
			$ctf_options = wp_parse_args( get_option( 'ctf_options' ), $this->default_settings_options() );

			$cron_clear_cache = isset($ctf_options['cron_cache_clear']) ? $ctf_options['cron_cache_clear'] : 'no';
			ctf_clear_cache_sql();

			/*
			$cache_time = isset($feeds['cache_time']) ? (int)$feeds['cache_time'] : 1;
			$cache_time_unit = isset($feeds['cache_time_unit']) ? (int)$feeds['cache_time_unit'] : 3600;
			if ($cron_clear_cache == 'no') {
				wp_clear_scheduled_hook('ctf_cron_job');
			}
			elseif ($cron_clear_cache == 'yes') {
				//Clear the existing cron event
				wp_clear_scheduled_hook('ctf_cron_job');
				//Set the event schedule based on what the caching time is set to
				if ($cache_time_unit == 3600 && $cache_time > 5) {
					$ctf_cron_schedule = 'twicedaily';
				}
				elseif ($cache_time_unit == 86400) {
					$ctf_cron_schedule = 'daily';
				}
				else {
					$ctf_cron_schedule = 'hourly';
				}

				wp_schedule_event(time() , $ctf_cron_schedule, 'ctf_cron_job');
			}
			*/

			// Clear the stored caches.
			$cache_handler = new CTF_Cache_Handler();
			$cache_handler->clear_all_cache();

			$ctf_cache_cron_interval = $ctf_options['ctf_cache_cron_interval'];
			$ctf_cache_cron_time     = $ctf_options['ctf_cache_cron_time'];
			$ctf_cache_cron_am_pm    = $ctf_options['ctf_cache_cron_am_pm'];

			SB_Twitter_Cron_Updater::start_cron_job( $ctf_cache_cron_interval, $ctf_cache_cron_time, $ctf_cache_cron_am_pm );
		}



		new CTF_Response( true, array(
			'cronNextCheck' => $this->get_cron_next_check()
		) );
	}

	/**
	 * SBI Clear Image Resize Cache
	 *
	 * @since 2.0
	 */
	public function ctf_clear_image_resize_cache() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );
		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}
		// The resizer ships only in Pro; the Free build has no stored images to reset.
		if ( class_exists( CTF_Resizer::class ) ) {
			CTF_Resizer::delete_resizing_table_and_images( false );
		}

		new CTF_Response( true, [] );
	}

	/**
	 * CTF Clear Persistent Cache
	 *
	 * @since 2.0
	 */
	public function ctf_clear_persistent_cache() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );

		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}
		$cache = new CTF_Cache_Handler();

		$cache->clear_persistent_cache();
		new CTF_Response( true, [] );
	}

	/**
	 * CTF Clear Persistent Cache
	 *
	 * @since 2.0
	 */
	public function ctf_clear_twittercard_cache() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );

		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}

		$cache = new CTF_Cache_Handler();

		$cache->clear_twittercard_cache();

		new CTF_Response( true, [] );
	}


	/**
	 * SBI Clear Image Resize Cache
	 *
	 * @since 2.0
	 */
	public function ctf_dpa_reset() {
		check_ajax_referer( 'ctf_admin_nonce', 'nonce' );

		$cap = ctf_get_manage_options_cap();
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error(); // This auto-dies.
		}
		ctf_delete_all_platform_data();

		new CTF_Response( true, [] );
	}

	/**
	 * SBI Get License Data from our license API
	 *
	 * @since 2.0
	 *
	 * @param string $license_key
	 * @param string $license_action
	 *
	 * @return void|array $ctf_license_data
	 */
	public function get_license_data( $license_key, $license_action = 'check_license', $item_name = CTF_PRODUCT_NAME ) {
		$ctf_api_params = array(
			'edd_action'=> $license_action,
			'license'   => $license_key,
			'item_name' => urlencode( $item_name ) // the name of our product in EDD
		);
		$url = add_query_arg( $ctf_api_params, CTF_LICENSE_URL );
		$args = array(
			'timeout' => 60,
			'sslverify' => false
		);
		// Make the remote API request
		$request = CTF_HTTP_Request::request( 'GET', $url, $args );
		if ( CTF_HTTP_Request::is_error( $request ) ) {
			return;
		}
		$ctf_license_data = (array) CTF_HTTP_Request::data( $request );
		return $ctf_license_data;
	}

	/**
	 * Get license error message depending on license status
	 *
	 * @since 2.0
	 *
	 * @param array $ctf_license_data
	 *
	 * @return array $ctf_license_data
	 */
	public function get_license_error_message( $ctf_license_data ) {
		$license_key = null;
		if ( get_option('ctf_license_key') ) {
			$license_key = get_option('ctf_license_key');
		}

		$upgrade_url 	= sprintf('https://smashballoon.com/custom-twitter-feeds/twitter-lite-upgrade/?edd_license_key=%s&upgrade=true&utm_campaign=twitter-free&utm_source=settings&utm_medium=upgrade-license', $license_key);
		$renew_url 		= sprintf('https://smashballoon.com/checkout/?edd_license_key=%s&download_id=%s&utm_campaign=twitter-free&utm_source=settings&utm_medium=upgrade-license&utm_content=renew-license', $license_key, '');
		$learn_more_url = 'https://smashballoon.com/doc/my-license-key-wont-activate/?utm_campaign=twitter-free&utm_source=settings&utm_medium=license&utm_content=learn-more';

		// Check if the license key reached max site installations
		if ( isset( $ctf_license_data['error'] ) && 'no_activations_left' === $ctf_license_data['error'] )  {
			$ctf_license_data['errorMsg'] = sprintf(
				'%s (%s/%s). %s <a href="%s" target="_blank">%s</a> %s <a href="%s" target="_blank">%s</a>',
				__( 'You have reached the maximum number of sites available in your plan', 'custom-twitter-feeds' ),
				$ctf_license_data['site_count'],
				$ctf_license_data['max_sites'],
				__( 'Learn more about it', 'custom-twitter-feeds' ),
				$learn_more_url,
				'here',
				__( 'or upgrade your plan.', 'custom-twitter-feeds' ),
				$upgrade_url,
				__( 'Upgrade', 'custom-twitter-feeds' )
			);
		}
		// Check if the license key has expired
		if (
			( isset( $ctf_license_data['license'] ) && 'expired' === $ctf_license_data['license'] ) ||
			( isset( $ctf_license_data['error'] ) && 'expired' === $ctf_license_data['error'] )
		)  {
			$ctf_license_data['error'] = true;
			$expired_date = new \DateTime( $ctf_license_data['expires'] );
			$expired_date = $expired_date->format('F d, Y');
			$ctf_license_data['errorMsg'] = sprintf(
				'%s %s. %s <a href="%s" target="_blank">%s</a>',
				__( 'The license expired on ', 'custom-twitter-feeds' ),
				$expired_date,
				__( 'Please renew it and try again.', 'custom-twitter-feeds' ),
				$renew_url,
				__( 'Renew', 'custom-twitter-feeds' )
			);
		}
		return $ctf_license_data;
	}

	/**
	 * Conditionally remove admin footer on plugin pages only.
	 *
	 * @since 2.6
	 */
	public function maybe_remove_admin_footer() {
		static $plugin_pages = array(
			'custom-twitter-feeds',
			'ctf-feed-builder',
			'ctf-settings',
			'ctf-about-us',
			'ctf-support',
		);
		$current_page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
		if (in_array($current_page, $plugin_pages, true)) {
			add_filter('admin_footer_text', [$this, 'remove_admin_footer_text']);
			add_filter('update_footer', [$this, 'remove_admin_footer_text'], 11);
		}
	}

	public function remove_admin_footer_text() {
		return '';
	}

	/**
	 * Register Menu.
	 *
	 * @since 2.0
	 */
	function register_menu() {

		$cap = ctf_get_manage_options_cap();

		$notice = '';
		/*if ( \ctf_main_pro()->ctf_error_reporter->are_critical_errors() ) {
			$notice = ' <span class="update-plugins ctf-error-alert"><span>!</span></span>';
		}*/

		$global_settings = add_submenu_page(
			'custom-twitter-feeds',
			__( 'Settings', 'custom-twitter-feeds' ),
			__( 'Settings', 'custom-twitter-feeds' ) . $notice,
			$cap,
			'ctf-settings',
			array( $this, 'render_settings_unavailable' ), // The shared sb-common Settings page replaces this; it only renders if that did not happen.
			1
		);
		add_action( 'load-' . $global_settings, array( $this, 'connect_on_load' ) );
	}

	/**
	 * Fallback body for the Settings page when the shared sb-common page did not take it over.
	 *
	 * @return void
	 */
	public function render_settings_unavailable() {
		echo '<div class="wrap"><h1>' . esc_html__( 'Settings', 'custom-twitter-feeds' ) . '</h1>'
			. '<div class="notice notice-error inline"><p>'
			. ( ctf_should_rebrand_to_x() ? esc_html__( 'The Settings page could not be loaded. Please update X Feed and any other Smash Balloon plugins, or contact support.', 'custom-twitter-feeds' ) : esc_html__( 'The Settings page could not be loaded. Please update Twitter Feed and any other Smash Balloon plugins, or contact support.', 'custom-twitter-feeds' ) )
			. ' <a href="' . esc_url( 'https://smashballoon.com/custom-twitter-feeds/support/?utm_campaign=twitter-free&utm_source=settings&utm_medium=support' ) . '" target="_blank" rel="noopener">'
			. esc_html__( 'Get support', 'custom-twitter-feeds' )
			. '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'custom-twitter-feeds' ) . '</span></a>'
			. '</p></div></div>';
	}

	/**
	 * Settings page load: save the site token the OAuth round trip returns.
	 *
	 * The shared sb-common Settings page renders the page body; this load- hook
	 * only keeps the Connect/Refresh return working.
	 */
	public function connect_on_load() {
		CTF_Feed_Builder::connect_site_token( $_GET );
	}

	/**
	 * Determine WPVibe's install/activation status.
	 *
	 * Scans the installed-plugins list for a plugin whose folder is
	 * `vibe-ai/`, rather than assuming a specific main-file name -- a
	 * plugin's wp.org slug and its main file are not guaranteed to match.
	 *
	 * @return array{status: string, basename: string|null} status is one
	 *               of 'not_installed' | 'inactive' | 'active'.
	 * @since 2.10.1
	 */
	private function get_wpvibe_status() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$wpvibe_basename = null;
		foreach ( array_keys( get_plugins() ) as $plugin_file ) {
			if ( strtok( $plugin_file, '/' ) === 'vibe-ai' ) {
				$wpvibe_basename = $plugin_file;
				break;
			}
		}

		if ( null === $wpvibe_basename ) {
			return array(
				'status'   => 'not_installed',
				'basename' => null,
			);
		}

		return array(
			'status'   => is_plugin_active( $wpvibe_basename ) ? 'active' : 'inactive',
			'basename' => $wpvibe_basename,
		);
	}

	/**
	 * Return the default settings options for ctf_style_settings option
	 *
	 * @since 2.0
	 *
	 * @return array
	 */
	public function default_settings_options() {
		return [
			'preserve_settings' => '',
			 CTF_SITE_ACCESS_TOKEN_KEY  => '',
			'cache_time' => 1,
			'cache_time_unit' => '3600',
			'gdpr'      => 'auto',
			'ctf_caching_type'                  => 'background',
			'ctf_cache_cron_interval'           => '12hours',
			'ctf_cache_cron_time'               => '1',
			'ctf_cache_cron_am_pm'              => 'am',

			//Translation Goes Here

			//----------
			'rebranding' => true,
			'resizing' => true,
			'persistentcache' => true,
			'ajax_theme' => false,
			'headenqueue' => false,
			'customtemplates' => false,
			'creditctf' => false,
			'usagetracking' => true,
			'autores' => false,
			'disableintents' => false,
			'request_method' => 'auto',
			'cron_cache_clear' => 'unset',
			'sslonly' => false,
			'curlcards' => true,
			// AI write access (Abilities API, AgDR-0503) — off by default (fails CLOSED).
			'ctf_ai_write_enabled' => false,
			'retweetedtext' => 'Retweeted',
			'buttontext' => 'Load More',
			'inreplytotext' => 'In Reply To',
			'mtime' => 'm',
			'htime' => 'h',
			'nowtime' => 'now',

		];

	}

	/**
	 * SBI Get cron next check time
	 *
	 * @since 2.0
	 *
	 * @return string $output
	 */
	public function get_cron_next_check() {

		if ( CTF_DOING_SMASH_TWITTER ) {
			return __( 'Your feed will update every 3 days automatically.', 'custom-twitter-feeds' );
		}
		if ( wp_next_scheduled( 'ctf_feed_update' ) ) {
			$time_format = get_option( 'time_format' );
			if ( ! $time_format ) {
				$time_format = 'g:i a';
			}
			//
			$schedule = wp_get_schedule( 'ctf_feed_update' );
			if ( $schedule === '30mins' ) {
				$schedule = __( 'every 30 minutes', 'custom-twitter-feeds' );
			}
			if ( $schedule === 'twicedaily' ) {
				$schedule = __( 'every 12 hours', 'custom-twitter-feeds' );
			}
			$ctf_next_cron_event = wp_next_scheduled( 'ctf_feed_update' );
			$output              = '<strong>' . __( 'Next check', 'custom-twitter-feeds' ) . ': ' . date( $time_format, $ctf_next_cron_event + ctf_get_utc_offset() ) . ' (' . $schedule . ')</strong> - ' . __( 'Note: Clicking "Clear All Caches" will reset this schedule.', 'custom-twitter-feeds' );
		} else {
			$output = __( 'Nothing currently scheduled', 'custom-twitter-feeds' );
		}

		return $output;



	}

}
