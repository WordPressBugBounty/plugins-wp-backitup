<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed (download)' );
}

// Checking safe mode is on/off and set time limit
if( ini_get('safe_mode') ){
   @ini_set('max_execution_time', WPBACKITUP__SCRIPT_TIMEOUT_SECONDS);
}else{
   @set_time_limit(WPBACKITUP__SCRIPT_TIMEOUT_SECONDS);
}

/**
 * WP BackItUp  - Download handler
 *
 * @package WP BackItUp
 * @author  Chris Simmons <chris.simmons@wpbackitup.com>
 * @link    http://www.wpbackitup.com
 *
 */

//Turn off output buffering if it was on.
while (@ob_end_clean());

// required for IE, otherwise Content-disposition is ignored
//@apache_setenv('no-gzip', 1); //Causes failure on siteground...research
@ini_set('zlib.output_compression', 'Off');
$download_logname='debug_download';

// Do not log the full request (contains nonce token).

$backup_filename = '';
$log_filename    = '';
$backup_path     = '';

$nonce         = isset( $_REQUEST['_wpnonce'] )
	? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
$raw_file      = isset( $_REQUEST['backup_file'] )
	? wp_unslash( $_REQUEST['backup_file'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below by basename(), allowlist regex, and realpath() containment
$download_logs = isset( $_REQUEST['download_logs'] )
	? sanitize_text_field( wp_unslash( $_REQUEST['download_logs'] ) ) : '';

if ( ! empty( $nonce ) && is_string( $raw_file ) && '' !== $raw_file ) {

	// Refuse any value that is not a bare filename (WordPress.org recommendation, CVE-2026-18386).
	// Backslashes are refused too: on Linux basename() splits only on '/', so this makes the refusal the same on every server.
	// A value containing '..' anywhere is refused as well.
	// basename(), the allowlists and realpath() containment below stay as defence in depth.
	if ( basename( $raw_file ) !== $raw_file || false !== strpos( $raw_file, '\\' ) || false !== strpos( $raw_file, '..' ) ) {
		WPBackItUp_Logger::log_error( $download_logname, __METHOD__, 'Rejected backup_file: contains a path' );
	} elseif ( wp_verify_nonce( $nonce, WPBACKITUP__NAMESPACE . '-download_backup' ) ) {
		WPBackItUp_Logger::log_info( $download_logname, __METHOD__, 'Nonce verified.' );

		// Sanitize: reduce to a bare filename — strips directory traversal.
		$backup_file = basename( $raw_file );

		if ( '1' === $download_logs ) {

			// --- Log zip download ---
			if ( 1 !== preg_match( '/^logs_\d{10,14}(?:_[A-Za-z0-9]{16})?\.zip$/D', $backup_file ) ) {
				WPBackItUp_Logger::log_error( $download_logname, __METHOD__, 'Invalid log filename: ' . $backup_file );
			} else {
				$log_filename = $backup_file;
				$backup_path  = WPBACKITUP__LOGS_PATH . '/' . $log_filename;
				WPBackItUp_Logger::log_info( $download_logname, __METHOD__, 'Log file path: ' . $backup_path );
			}
		} elseif ( 1 !== preg_match(
			'/^(.+)-(main|plugins|themes|uploads|others|backupset)-(\d{10,14})\.zip$/D',
			$backup_file,
			$matches
		) ) {
			// --- Backup zip download: invalid filename ---
			WPBackItUp_Logger::log_error( $download_logname, __METHOD__, 'Invalid backup filename: ' . $backup_file );
		} else {
			// --- Backup zip download ---
			$folder_name     = $matches[1];
			$backup_filename = $backup_file;
			$backup_path     = WPBACKITUP__BACKUP_PATH . '/' . $folder_name . '/' . $backup_filename;
			WPBackItUp_Logger::log_info( $download_logname, __METHOD__, 'Backup file path: ' . $backup_path );
		}

		// If file doesn't exist, look for secure path via job lookup.
		if ( ! empty( $backup_filename ) && '' !== $backup_path && ! file_exists( $backup_path ) ) {
			$file_name = basename( $backup_path );
			$job_name  = basename( dirname( $backup_path ) );
			// The job whose folder holds this file; never a deleted job (049, F1).
			$secure_folder = WPBackItUp_Job::find_backup_folder( $job_name, $file_name, array( WPBackItUp_Job::COMPLETE, WPBackItUp_Job::ERROR ) );
			if ( false !== $secure_folder ) {
				$backup_path = $secure_folder . '/' . $file_name;
			}
		}

		// Final path validation: confirm the resolved path is inside the expected root.
		if ( ( ! empty( $backup_filename ) || ! empty( $log_filename ) ) && '' !== $backup_path && file_exists( $backup_path ) ) {
			$real_path    = realpath( $backup_path );
			$allowed_root = ! empty( $log_filename )
				? realpath( WPBACKITUP__LOGS_PATH )
				: realpath( WPBACKITUP__BACKUP_PATH );

			if ( false === $real_path || false === $allowed_root
				|| 0 !== strpos( $real_path, $allowed_root . DIRECTORY_SEPARATOR ) ) {
				WPBackItUp_Logger::log_error(
					$download_logname,
					__METHOD__,
					'Path validation failed: ' . $backup_path
				);
				// Clear variables so we fall through to the empty-file response.
				$backup_filename = '';
				$log_filename    = '';
			} else {
				$backup_path = $real_path;
			}
		}

	    //error_log(var_export($backup_path,true));
        if ( (!empty($backup_filename) || !empty($log_filename) ) && file_exists( $backup_path ) ) {
            $file_name=basename( $backup_path );
            $file_size = filesize($backup_path);
            $chunksize = 1024*1024; // how many bytes per chunk
            $buffer = '';
            $cnt =0;
            $handle = fopen($backup_path, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streams a validated backup or log zip (realpath-checked above) to an authorized admin.
            if ($handle !== false) {
                //Have the headers already been sent for some reason
                if (headers_sent()) {
                    WPBackItUp_Logger::log_error($download_logname,__METHOD__,'Headers already sent.' );
                }

                //Output Headers
                header("Pragma: public");
                header("Expires: -1");
                header("Cache-Control: public, must-revalidate, post-check=0, pre-check=0");

                header("Content-Disposition: attachment; filename=\"".urlencode($file_name)."\"");
//              header("Content-Disposition: attachment; filename=\"$file_name\"");
                header("Content-type: application/zip");
                header("Content-Length: ".$file_size);



                while (!feof($handle) &&  (connection_status()==0) ) {
                    $buffer = fread($handle, $chunksize); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- 1 MB chunks so multi-GB archives don't load into memory.
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary file data must not be escaped
                    echo $buffer;
                    @ob_flush();
                    @flush();
                }

                fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the download stream.
                WPBackItUp_Logger::log_info($download_logname,__METHOD__,'Download complete' );
                exit();

            } else {
	            WPBackItUp_Logger::log_error($download_logname,__METHOD__,'File Not found' );
            }
        } else {
	        WPBackItUp_Logger::log_error($download_logname,__METHOD__,'Backup file doesnt exist:' . $backup_path );
        }
    } else {
	    WPBackItUp_Logger::log_error($download_logname,__METHOD__,'Bad Nonce');
    }
} else {
	WPBackItUp_Logger::log_error($download_logname,__METHOD__,'Form data missing');
}

// Return empty file.
$empty_body = 'No backup file found.' . PHP_EOL;
header( 'Content-type: octet/stream' );
header( 'Content-Disposition: attachment; filename=empty.log' );
header( 'Content-Length: ' . strlen( $empty_body ) );
ob_get_clean();
echo esc_html( $empty_body );
if ( ob_get_level() > 1 ) {
	ob_end_flush();
}
