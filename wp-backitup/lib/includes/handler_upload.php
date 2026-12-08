<?php if (!defined ('ABSPATH')) die('No direct access allowed (upload)');

/**
 * WP BackItUp  - Upload Handler
 *
 * @package WP BackItUp
 * @author  Chris Simmons <chris.simmons@wpbackitup.com>
 * @link    http://www.wpbackitup.com
 *
 */

    /*** Includes ***/


    /*** Globals ***/
$upload_logname     = 'debug_upload';
$backup_folder_root = WPBACKITUP__BACKUP_PATH . '/';

// Every request-derived value starts empty.
$chunk         = -1;
$chunks        = 0;
$zip_file_name = '';
$folder_name   = '';
$max_chunks    = 200000; // 100 GB (uploader max) at 512 KB chunks.

    //*****************//
    //*** MAIN CODE ***//
    //*****************//
WPBackItUp_Logger::log( $upload_logname, '***BEGIN UPLOAD***' );
// Do not log $_POST: it contains the nonce.


    //verify nonce
$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
if ( ! wp_verify_nonce( $nonce, WPBACKITUP__NAMESPACE . '-upload' ) ) {
	    WPBackItUp_Logger::log_error($upload_logname,__METHOD__,'Invalid Nonce');
        echo json_encode( array( 'error' => sprintf( __( 'Invalid Nonce','wp-backitup' ) ) ) );
        exit;

    }

// Validate every request value before anything is written.
$raw_name   = isset( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below by basename() and allowlist regex
$raw_chunk  = isset( $_POST['chunk'] ) ? wp_unslash( $_POST['chunk'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below by ctype_digit() and range check
$raw_chunks = isset( $_POST['chunks'] ) ? wp_unslash( $_POST['chunks'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below by ctype_digit() and range check

$upload_error = '';
$name_error   = false; // true when the file name is the problem (user gets rename guidance).
if ( ! isset( $_FILES['async-upload'] ) || ! is_array( $_FILES['async-upload'] ) ) {
	$upload_error = 'No upload file';
} elseif ( ! is_string( $raw_chunk ) || ! is_string( $raw_chunks )
	|| ! ctype_digit( $raw_chunk ) || ! ctype_digit( $raw_chunks ) ) {
	// Also rejects non-chunked uploads (no chunk/chunks).
	$upload_error = 'Invalid or missing chunk parameters';
} elseif ( ! is_string( $raw_name ) || '' === $raw_name ) {
	$upload_error = 'Missing file name';
	$name_error   = true;
} else {
	$chunk         = (int) $raw_chunk;
	$chunks        = (int) $raw_chunks;
	$zip_file_name = basename( $raw_name );

	if ( $chunks < 1 || $chunks > $max_chunks || $chunk >= $chunks ) {
		$upload_error = 'Chunk out of range';
	} elseif ( 1 !== preg_match(
		// No path separators or control characters, and no HTML characters (IR-12): the folder name becomes the job name.
		'/^([^\\\\\/\x00-\x1F<>"\'&\x60]+)-(main|plugins|themes|uploads|others|backupset)-(\d{10,14})\.zip$/D',
		$zip_file_name,
		$matches
	) ) {
		$upload_error = 'Invalid file name: ' . sanitize_file_name( $zip_file_name );
		$name_error   = true;
	} elseif ( '.' === $matches[1] || false !== strpos( $matches[1], '..' ) ) {
		// No '..' anywhere in the folder name: the download refuses such names (IR4-02).
		$upload_error = 'Invalid folder name';
		$name_error   = true;
	} else {
		$folder_name = $matches[1];
	}
}

if ( '' !== $upload_error ) {
	WPBackItUp_Logger::log_error( $upload_logname, __METHOD__, $upload_error );
	$user_message = $name_error
		? __( 'This file name is not a WPBackItUp backup name. Rename the file to its original backup name (for example, remove a " (1)" your browser added) and upload it again.', 'wp-backitup' )
		: __( 'Upload does not appear to be a WPBackItUp backup archive file.', 'wp-backitup' );
	echo wp_json_encode( array( 'error' => $user_message ) );
	exit;
}
WPBackItUp_Logger::log_info( $upload_logname, __METHOD__, sprintf( 'Upload chunk %d of %d: %s', $chunk + 1, $chunks, $zip_file_name ) );

// Store the incoming chunk under a server-chosen name, never the client's.
// Temporary names come from a server secret, not the archive name (IR-04 D): stable across
// the chunk requests of one upload, not guessable without the site's salts.
$upload_key                     = wp_hash( $zip_file_name . '|' . get_current_user_id(), 'nonce' );
$_FILES['async-upload']['name'] = $upload_key . '_' . $chunk . '.part';

    //Check upload folder
    $upload_path = WPBACKITUP__UPLOAD_PATH;
    if (  !is_dir( $upload_path ) ){
        if ( ! mkdir( $upload_path, 0755 )){ // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- the plugin's upload staging folder, created 0755 on purpose.
	        WPBackItUp_Logger::log_error($upload_logname,__METHOD__,'Upload directory is not writable, or does not exist.');
            echo json_encode( array( 'error' => sprintf( __( "Upload directory is not writable, or does not exist.", 'wp-backitup' ) ) ) );
            exit;
        }
    }

    add_filter( 'upload_dir', array( $this, 'upload_dir' ) );
    add_filter( 'sanitize_file_name', array( $this, 'sanitize_file_name' ) );

    $farray = array( 'test_form' => true, 'action' => WPBACKITUP__NAMESPACE . '_plupload_action' );

    $farray['test_type'] = false;
    $farray['ext']       = 'x-gzip';
    $farray['type']      = 'application/octet-stream';

    $status = wp_handle_upload(
        $_FILES['async-upload'],
        $farray
    );

    //remove filters
    remove_filter( 'upload_dir', array( $this, 'upload_dir' ) );
    remove_filter( 'sanitize_file_name', array( $this, 'sanitize_file_name' ) );

	if ( isset( $status['error'] ) ) {
		WPBackItUp_Logger::log_error( $upload_logname, __METHOD__, $status['error'] );
		echo wp_json_encode( array( 'error' => $status['error'] ) );
		exit;
	}

	$from_file_path = $status['file'];
	$to_file_path   = $upload_path . '/' . $upload_key . '_' . $chunk . '.zip.tmp';
        if ( ! rename( $from_file_path, $to_file_path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- same-folder rename of an uploaded chunk to its server-chosen name.
		wp_delete_file( $from_file_path );
	        WPBackItUp_Logger::log_error($upload_logname,__METHOD__,'Cant rename file.');
		echo wp_json_encode( array( 'error' => sprintf( /* translators: %s: error message */ __( 'Error: %s', 'wp-backitup' ), __( 'File could not be uploaded', 'wp-backitup' ) ) ) );
            exit;
        }

	// Combine all chunks when done.
	if ( $chunk === $chunks - 1 ) {
			$zip_file_path = $upload_path . '/' . $upload_key . '.zip';
            // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- joins upload chunks into one archive by streaming; WP_Filesystem has no append.
            if ( $zip_file_handle = fopen( $zip_file_path, 'wb' ) ) {
                //fetch chunks in order
			for ( $i = 0; $i < $chunks; $i++ ) {
					$chunk_file = $upload_path . '/' . $upload_key . '_' . $i . '.zip.tmp';
                    if ( $rh = fopen( $chunk_file, 'rb' ) ) {
                        while ( $line = fread( $rh, 32768 ) ) {
                            fwrite( $zip_file_handle, $line );
                        }
                        fclose( $rh );
					wp_delete_file( $chunk_file );
                    }
                }
                fclose( $zip_file_handle );
                // phpcs:enable

                $status['file'] = $zip_file_path;

                //File is finished uploading now move to backup project folder

			// $folder_name comes from the validated filename (validation block above).
			// The backup's existing folder, else a new <16 random>_<job name> folder (IR-04 B).
			if ( ! class_exists( 'WPBackItUp_Backup' ) ) {
				include_once WPBACKITUP__PLUGIN_PATH . 'lib/includes/class-backup.php';
			}
			$backup_archive_folder = WPBackItUp_Backup::import_folder_path( $folder_name );
                if ( ! is_dir( $backup_archive_folder ) ) {
                    if ( ! mkdir( $backup_archive_folder, 0755 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- the plugin's backup folder, created 0755 on purpose.
	                    WPBackItUp_Logger::log_error($upload_logname,__METHOD__,'Upload directory is not writable');
                        echo json_encode( array( 'error' => sprintf( __( "Upload directory is not writable, or does not exist.", 'wp-backitup' ) ) ) );
                        exit;
                    }
                }

			// The archive folder must be a direct child of the backup root.
			$real_folder = realpath( $backup_archive_folder );
			$real_root   = realpath( WPBACKITUP__BACKUP_PATH );
			if ( false === $real_folder || false === $real_root || dirname( $real_folder ) !== $real_root ) {
				WPBackItUp_Logger::log_error( $upload_logname, __METHOD__, 'Path validation failed: ' . sanitize_file_name( $folder_name ) );
				wp_delete_file( $zip_file_path );
				echo wp_json_encode( array( 'error' => __( 'Could not import file into WPBackItUp backup set.', 'wp-backitup' ) ) );
				exit;
			}

                //move the file to the archive folder
                //will overwrite if exists
			$target_file = $real_folder . '/' . $zip_file_name;
                if ( ! rename( $zip_file_path, $target_file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- moves the joined archive into its backup folder and must overwrite an earlier copy.
	                WPBackItUp_Logger::log_error($upload_logname,__METHOD__,'Cant move zip file to backup folder');
                    echo json_encode( array( 'error' => sprintf( __( "Could not import file into WPBackItUp backup set.",'wp-backitup' ) ) ) );
                    exit;
                } else {

                    WPBackItUp_Logger::log($upload_logname,'Import Backup To Post Table Started');
                    $folder_prefix = substr($folder_name,0,4);
                    $folder_name_parts = explode('_',$folder_name);

                    if ('TMP_'!= strtoupper($folder_prefix) && 'DLT_'!= strtoupper($folder_prefix)){
                        //Add to post table
                        $job_id = end($folder_name_parts);

                        //does job already exist
                        $job = false;
                        $jobs = WPBackItUp_Job::get_jobs_by_job_name(WPBackItUp_Job::BACKUP,$folder_name,WPBackItUp_Job::COMPLETE);

                        if ( false === $jobs ) {
                            WPBackItUp_Logger::log($upload_logname,'Import job');
                            $job_id=current_time('timestamp');//Create new job id just in case there are deleted job cnotrol records
                            $job = WPBackItUp_Job::import_completed_job( $folder_name, $job_id, WPBackItUp_Job::BACKUP, $job_id );

                        } else {
                            WPBackItUp_Logger::log($upload_logname,'Selecting Existing Post.');
                            $job = is_array($jobs) ? current($jobs) : false;
                        }

						WPBackItUp_Logger::log( $upload_logname, WPBackItUp_DataAccess::job_log_summary( $job ) ); // Never the job meta (089).


                        if ( false !== $job ) {
                            WPBackItUp_Logger::log($upload_logname,'### Update Zip Files ###');

                            $file_system = new WPBackItUp_FileSystem($upload_logname);
							$zip_files   = WPBackItUp_FileSystem::without_log_archives( $file_system->get_fileonly_list_with_filesize( $backup_archive_folder, 'zip' ) );

                            WPBackItUp_Logger::log($upload_logname,$zip_files);

                            $job->setJobMetaValue('backup_zip_files',$zip_files); //list of zip files

                            WPBackItUp_Logger::log_info($upload_logname,__METHOD__,'Job Imported:' .$folder_name);
                        }
                    }
                }
            }
        }

	WPBackItUp_Logger::log_info($upload_logname,__METHOD__,'End');

    // send the uploaded file url in response
    $response['success'] = $status['url'];
    echo json_encode( $response );
    exit;


    /******************/
    /*** Functions ***/
    /******************/
