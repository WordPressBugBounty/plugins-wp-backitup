<?php
/**
 * WPBackItUp: daily self-check for web access to the logs and backup folders (F2-5, IR-07).
 *
 * Apache honours the plugin's .htaccess files; nginx ignores them, so on nginx the backup
 * and log folders are served to anyone who knows a file name. Once a day, on WPBackItUp
 * admin pages, this writes a probe file to logs/ and to the backup folder, requests each
 * from the site's own URL (not an external service), deletes it, and shows administrators
 * a dismissible notice with the nginx rule (built from the site's own paths) if either
 * probe was served.
 *
 * @package WPBackItUp
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Logs folder exposure self-check and admin notice.
 */
class WPBackItUp_Exposure_Check {

	const RESULT_TRANSIENT = 'wpbackitup_logs_exposure';
	const DISMISS_META     = 'wpbackitup_exposure_notice_dismissed';
	const DISMISS_ACTION   = 'wpbackitup_dismiss_exposure_notice';
	const DISMISS_DAYS     = 30;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_notice' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'dismiss' ) );
	}

	/**
	 * True on WPBackItUp admin pages.
	 *
	 * @return bool
	 */
	private static function on_plugin_page() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page check.
		return 0 === strpos( $page, 'wp-backitup' );
	}

	/**
	 * Cached result of the daily check: 'yes' (exposed) or 'no'. Runs the probe when the cache is empty.
	 *
	 * @return string
	 */
	public static function result() {
		$result = get_transient( self::RESULT_TRANSIENT );
		if ( 'yes' !== $result && 'no' !== $result ) {
			$result = self::probe() ? 'yes' : 'no';
			set_transient( self::RESULT_TRANSIENT, $result, DAY_IN_SECONDS );
		}
		return $result;
	}

	/**
	 * Probe logs/ and the backup folder (IR-07).
	 *
	 * @return bool True if either probe file was served.
	 */
	public static function probe() {
		$logs    = self::probe_folder( WPBACKITUP__PLUGIN_PATH . 'logs', WPBACKITUP__PLUGIN_URL . 'logs' );
		$backups = self::probe_folder( WPBACKITUP__BACKUP_PATH, WPBACKITUP__BACKUP_URL );
		return $logs || $backups;
	}

	/**
	 * Write a probe file to a folder, request it from the site's own URL, delete it.
	 * Only a wpb-probe-*.txt file is written, never a folder.
	 *
	 * @param string $dir Folder path (no trailing slash).
	 * @param string $url Folder URL (no trailing slash).
	 * @return bool True if the probe file was served.
	 */
	private static function probe_folder( $dir, $url ) {
		$name    = 'wpb-probe-' . wp_generate_password( 12, false, false ) . '.txt';
		$content = 'wpbackitup-probe-' . wp_generate_password( 20, false, false );
		$path    = $dir . '/' . $name;

		if ( ! is_dir( $dir ) || false === @file_put_contents( $path, $content ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return false;
		}

		$response = wp_remote_get(
			$url . '/' . $name,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter for requests to the site itself.
			)
		);
		wp_delete_file( $path );

		return ! is_wp_error( $response )
			&& 200 === (int) wp_remote_retrieve_response_code( $response )
			&& false !== strpos( (string) wp_remote_retrieve_body( $response ), $content );
	}

	/**
	 * The nginx rule for this site's paths (IR-07): the backup and restore folders under the
	 * content URL, and the plugin's logs folder. The default install gives the readme's rule.
	 *
	 * @return string
	 */
	public static function nginx_rule() {
		$quote   = function ( $p ) {
			return str_replace( '\\-', '-', preg_quote( $p, '#' ) ); // A hyphen needs no escape outside a class.
		};
		$content = untrailingslashit( (string) wp_parse_url( content_url(), PHP_URL_PATH ) );
		$logs    = untrailingslashit( (string) wp_parse_url( WPBACKITUP__PLUGIN_URL, PHP_URL_PATH ) ) . '/logs';
		$folders = array( WPBACKITUP__BACKUP_FOLDER, WPBACKITUP__RESTORE_FOLDER );
		if ( 0 === strpos( $logs, $content . '/' ) ) {
			$folders[] = substr( $logs, strlen( $content ) + 1 );
			$pattern   = '^' . $quote( $content ) . '/(' . implode( '|', array_map( $quote, $folders ) ) . ')/';
		} else {
			$paths   = array( $content . '/' . $folders[0], $content . '/' . $folders[1], $logs );
			$pattern = '^(' . implode( '|', array_map( $quote, $paths ) ) . ')/';
		}
		return 'location ~* ' . $pattern . ' { deny all; }';
	}

	/**
	 * Show the notice to administrators on WPBackItUp pages when the logs or backup folder is served.
	 */
	public static function maybe_show_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::on_plugin_page() ) {
			return;
		}
		$dismissed = (int) get_user_meta( get_current_user_id(), self::DISMISS_META, true );
		if ( $dismissed > 0 && ( time() - $dismissed ) < self::DISMISS_DAYS * DAY_IN_SECONDS ) {
			return;
		}
		if ( 'yes' !== self::result() ) {
			return;
		}

		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
		?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e( 'WPBackItUp: your backup and log folders can be downloaded from the web.', 'wp-backitup' ); ?></strong></p>
			<p><?php esc_html_e( 'Your web server does not apply the protection files WPBackItUp places in these folders (this is usual on nginx). Ask your host to add this rule to the site configuration, then reload the web server:', 'wp-backitup' ); ?></p>
			<p><code><?php echo esc_html( self::nginx_rule() ); ?></code></p>
			<p><a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss for 30 days', 'wp-backitup' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Dismiss the notice for the current user, and re-check on the next page view.
	 */
	public static function dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wp-backitup' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::DISMISS_ACTION );
		update_user_meta( get_current_user_id(), self::DISMISS_META, time() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
