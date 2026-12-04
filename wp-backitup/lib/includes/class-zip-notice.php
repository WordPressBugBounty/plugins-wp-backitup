<?php
/**
 * WPBackItUp: admin notice when PHP's zip extension is missing (2.2.1).
 *
 * Backups and the Send/Download logs need ZipArchive. Without it a backup fails right
 * away, so the plugin's own pages say so before a backup is tried.
 *
 * @package WPBackItUp
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Missing zip extension notice.
 */
class WPBackItUp_Zip_Notice {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'maybe_show_notice' ) );
	}

	/**
	 * True on the plugin's Backup, Settings and Support pages.
	 *
	 * @return bool
	 */
	private static function on_plugin_page() {
		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page check.
		$pages = array(
			WPBACKITUP__NAMESPACE,
			WPBACKITUP__NAMESPACE . '-backup',
			WPBACKITUP__NAMESPACE . '-settings',
			WPBACKITUP__NAMESPACE . '-support',
		);
		return in_array( $page, $pages, true );
	}

	/**
	 * Show the notice to users who can manage the plugin when ZipArchive is not available.
	 */
	public static function maybe_show_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::on_plugin_page() ) {
			return;
		}
		if ( ! class_exists( 'WPBackItUp_Zip' ) ) {
			include_once __DIR__ . '/class-zip.php';
		}
		if ( WPBackItUp_Zip::zip_utility_exists() ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'WPBackItUp needs the PHP zip extension to create backups; please ask your host to enable it.', 'wp-backitup' )
		);
	}
}
