<?php
/**
 * WPBackItUp: the last restore's outcome, kept after the restore and shown to administrators (P9-F1, 055).
 *
 * A restore replaces the database and files under the running page, so the Restore page often can't
 * show the result. The restore writes its outcome here when it ends (after the database import, so the
 * import can't overwrite it), and every admin page shows it until an administrator dismisses it.
 *
 * @package WPBackItUp
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Last restore outcome record and its admin notice.
 */
class WPBackItUp_Restore_Notice {

	const OPTION         = 'wp-backitup_last_restore';
	const DISMISS_ACTION = 'wpbackitup_dismiss_restore_notice';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_notice' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'dismiss' ) );
	}

	/**
	 * Store the outcome of a restore that has just ended.
	 *
	 * @param bool   $success     True when the restore completed.
	 * @param string $job_id      Restore job ID.
	 * @param string $backup_name Backup that was restored.
	 * @param string $code        Error code ('' on success).
	 * @param string $message     Error message ('' on success).
	 * @return bool
	 */
	public static function record( $success, $job_id, $backup_name, $code = '', $message = '' ) {
		$record = array(
			'status'      => $success ? 'complete' : 'error',
			'time'        => time(),
			'job_id'      => (string) $job_id,
			'backup_name' => (string) $backup_name,
			'code'        => (string) $code,
			'message'     => (string) $message,
			'dismissed'   => 0,
		);
		// The restore request still holds the options it cached before the database was swapped in.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( self::OPTION, 'options' );
		delete_option( self::OPTION );
		return add_option( self::OPTION, $record, '', false );
	}

	/**
	 * The stored outcome, or null.
	 *
	 * @return array|null
	 */
	public static function last() {
		$record = get_option( self::OPTION );
		return is_array( $record ) && isset( $record['status'], $record['time'] ) ? $record : null;
	}

	/**
	 * Show the last restore's outcome to administrators on every admin page until it is dismissed.
	 */
	public static function maybe_show_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$record = self::last();
		if ( null === $record || ! empty( $record['dismissed'] ) ) {
			return;
		}
		// get_date_from_gmt(), not wp_date() (WordPress 5.3): the plugin supports WordPress 5.0 (058).
		$when        = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', (int) $record['time'] ), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
		$ok          = 'complete' === $record['status'];
		?>
		<div class="notice <?php echo $ok ? 'notice-success' : 'notice-error'; ?>">
			<p><strong>
			<?php
			if ( $ok ) {
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'WPBackItUp: Last restore completed at %s.', 'wp-backitup' ), $when ) );
			} else {
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'WPBackItUp: Last restore failed at %s.', 'wp-backitup' ), $when ) );
			}
			?>
			</strong></p>
			<p>
			<?php
			/* translators: %s: backup name */
			echo esc_html( sprintf( __( 'Backup: %s', 'wp-backitup' ), $record['backup_name'] ) );
			if ( ! $ok && '' !== $record['code'] ) {
				echo '<br>';
				/* translators: 1: error code, 2: error message */
				echo esc_html( sprintf( __( 'Error %1$s: %2$s', 'wp-backitup' ), $record['code'], $record['message'] ) );
			}
			?>
			</p>
			<p><a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'wp-backitup' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Dismiss the notice (for every administrator).
	 */
	public static function dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wp-backitup' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::DISMISS_ACTION );
		$record = self::last();
		if ( null !== $record ) {
			$record['dismissed'] = 1;
			update_option( self::OPTION, $record, false );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
