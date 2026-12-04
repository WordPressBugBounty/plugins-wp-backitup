<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * WPBackItUp Cron Class
 *
 * This class handles scheduled events
 *
 * @since 1.15.8
 */
class WPBackItUp_Cron {


	public function __construct() {
		add_filter( 'cron_schedules', array( $this, 'add_schedules'   ) );
	}

	/**
	 * Registers new cron schedules
	 *
	 * @param array $schedules
	 * @return array
	 */
	public function add_schedules( $schedules = array() ) {
		// Adds once weekly where core lacks it (core defines 'weekly' since WordPress 5.4; never overwrite core's entry).
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => 604800,
				'display'  => __( 'Once Weekly', 'wp-backitup' ),
			);
		}

		// Adds once daily where core lacks it (core defines 'daily'; never overwrite core's entry).
		if ( ! isset( $schedules['daily'] ) ) {
			$schedules['daily'] = array(
				'interval' => 86400,
				'display'  => __( 'Once Daily', 'wp-backitup' ),
			);
		}

		return $schedules;
	}

	/**
	 * Remove the events this class used to schedule. Nothing handled the weekly event,
	 * so it is no longer scheduled (IR-10); maybe_update() calls this while one is left.
	 */
	public static function unschedule_events() {
		wp_clear_scheduled_hook('wpbackitup_daily_scheduled_events');
		wp_clear_scheduled_hook('wpbackitup_weekly_scheduled_events');
	}


	/**
	 * Abstraction for WordPress cron checking, to avoid code duplication.
	 *
	 */
	static function doing_cron() {

		// Bail if not doing WordPress cron (>4.8.0)
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return true;

		// Bail if not doing WordPress cron (<4.8.0)
		} elseif ( defined( 'DOING_CRON' ) && ( true === DOING_CRON ) ) {
			return true;
		}

		// Default to false
		return false;
	}

}
$wpb_cron = new WPBackItUp_Cron();
