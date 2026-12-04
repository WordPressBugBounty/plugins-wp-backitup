<?php
/**
 * Uninstall WP BackItUp
 *
 * @package     WP BackItUp
 * @subpackage  Uninstall
 * @copyright   Copyright (c) 2015, Chris Simmmons
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

// Exit if accessed directly
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

include_once( 'wp-backitup.php' );

global $wpdb, $wp_roles;

$delete_all = (bool) get_option(WPBACKITUP__NAMESPACE .'_delete_all');

/** Cleanup Cron Events: every hook the plugin schedules, whether or not the data is kept (IR-10). */
foreach ( array(
	'wpbackitup_queue_scheduled_jobs',
	'wpbackitup_aggregate_content_changes',
	'wpbackitup_check_updates',
	'wpbackitup_cleanup_old_events',
	'wpbackitup_aggregate_security',
	'wpbackitup_weekly_scheduled_events',
	'wpbackitup_background_process_cron',
	'wpbackitup_cleanup_process_cron',
	'wpbackitup_file_cleanup_process_cron',
	'wpbackitup_directory_cleanup_process_cron',
) as $wpbackitup_cron_hook ) {
	wp_clear_scheduled_hook( $wpbackitup_cron_hook );
}
wp_clear_scheduled_hook( 'wpbackitup_daily_scheduled_events' ); // Usage tracking, removed in 2.2.0.

if ( true === $delete_all ) {


	/** Delete All the Custom Post Types */
	$wpbackitup_post_types = array(
		WPBACKITUP__NAMESPACE.'_backup',
		WPBACKITUP__NAMESPACE.'_restore',
		WPBACKITUP__NAMESPACE.'_cleanup'
	);

	error_log('wp-backitup remove custom post types.');
	foreach ( $wpbackitup_post_types as $post_type ) {

		$items = get_posts( array( 'post_type' => $post_type, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );

		if ( $items ) {
			foreach ( $items as $item ) {
				wp_delete_post( $item, true);
			}
		}
	}


	/** Delete all the Plugin Options */
	error_log('wp-backitup remove all settings');
	// Plugin uninstall requires direct database access to remove all plugin settings
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall removes the plugin's own options; must run immediately.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, WPBACKITUP__NAMESPACE . '_%' ) );

	/** Remove all customer database tables **/
	error_log('wp-backitup remove custom tables.');
	// Plugin uninstall requires direct database access to remove all plugin tables
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own tables directly and immediately; nothing to cache.
	$wpdb->query( "DROP TABLE IF EXISTS " . $wpdb->prefix . "wpbackitup_job" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own tables directly and immediately; nothing to cache.
	$wpdb->query( "DROP TABLE IF EXISTS " . $wpdb->prefix . "wpbackitup_job_control" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own tables directly and immediately; nothing to cache.
	$wpdb->query( "DROP TABLE IF EXISTS " . $wpdb->prefix . "wpbackitup_job_tasks" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own tables directly and immediately; nothing to cache.
	$wpdb->query( "DROP TABLE IF EXISTS " . $wpdb->prefix . "wpbackitup_job_items" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own tables directly and immediately; nothing to cache.
	$wpdb->query( "DROP TABLE IF EXISTS " . $wpdb->prefix . "wpbackitup_events" );

	error_log('wp-backitup uninstall end');
}
