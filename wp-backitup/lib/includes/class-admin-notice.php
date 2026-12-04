<?php  if (!defined ('ABSPATH')) die('No direct access allowed');

/**
 * WP BackItUp -  Admin Review Nag Class
 *
 * @since   1.14.2
 * @package WP BackItUp
 * @author  Chris Simmons <chris.simmons@wpbackitup.com>
 * @link    http://www.wpbackitup.com
 *
 */

if ( ! class_exists( 'WPBackitup_Admin_Notice' ) ) {
//TODO: Refactor class and file name
	class WPBackitup_Admin_Notice {


		/**
		 * Minimum required version of PHP.
		 *
		 */
		public $php_version_required = '5.2';

		/**
		 * Minimum version of WordPress required to use the library
		 *
		 */
		public $wordpress_version_required = '3.8';

		public $is_wpbackitup_page; //Check whether admin is in backitup pages.

		/**
		 * @var array Holds all our registered notices
		 * 
		 */
		private $notices;

		private $id;
		private $days;				// days after the notice should display
		private $temp_days;			// days after the temporary dismissed notice should display
		private $notice_type;
		private $type;
		private $message;

		private $link_1;
		private $link_2;
		private $link_3;

		private $link_label_1;
		private $link_label_2;
		private $link_label_3;
		private $rating;
		private $slug;
		private $cap;
		private $scope;
		private $initial_time_key;
		private $link_id_1;
		private $link_id_2;
		private $link_id_3;

		
		public function __construct($args){

			$args 			  = wp_parse_args( $args, $this->default_args() );

			$this->id 		  = $args['id'];
			$this->days 	  = $args['days_after'];         //Show the notice after these days
			$this->temp_days  = $args['temp_days_after'];    //Show the notice again after these days after temporary dismiss
			$this->notice_type= $args['notice_type'];       //review,promo
			$this->type       = $args['type'];
			$this->message    = $args['message'];

			$this->link_1 = $args['link_1'];
			$this->link_2 = $args['link_2'];
			$this->link_3 = $args['link_3'];

			$this->link_label_1 = $args['link_label_1'];
			$this->link_label_2 = $args['link_label_2'];
			$this->link_label_3 = $args['link_label_3'];

			$this->rating 	  = $args['rating'];
			$this->slug       = $args['slug'];
			$this->cap        = $args['cap'];
			$this->scope      = $args['scope'];

			$this->initial_time_key = 'wp-backitup_notice_' . substr( md5( plugin_basename( __FILE__ ) ), 0, 20 );
			$this->link_id_1        = 'wp-backitup-notice-link1-' . $this->initial_time_key;
			$this->link_id_2        = 'wp-backitup-notice-link2-' . $this->initial_time_key;
			$this->link_id_3        = 'wp-backitup-notice-link3-' . $this->initial_time_key;

			//Register a new notice on instantiate
			$this->register_notice($args);

			$this->init();
		}



		/**
		 * Get the default arguments for a notice
		 *
		 * @since 1.0
		 * @return array
		 */
		private function default_args() {

			$slug = 'wp-backitup';
			$rating =5;

			$link = 'https://wordpress.org/support/plugin/';
			$link .= $slug . '/reviews/';
			$link = add_query_arg( '?filter', $rating, $link );
			$link = esc_url( $link . '#new-post' );

			$defaults = array(
				'id'                => 'wpbackitup_initial_id',
				'days_after'        => 10,
				'temp_days_after'   => 3,
				'notice_type'       => 'review',
				'type'              => '',
				'message'           => sprintf( "%s<p>%s<p>%s",
										esc_html__( "You've been using WPBackItUp for some time now and we truly hope it's made backing up your WordPress site simple.", "wp-backitup"),
										esc_html__( "You might not realize this, but user reviews are an essential part of the WordPress community.  They provide a tremendous benefit to both plugin developers and the WordPress community but unfortunately less than 1 percent of people take the time to leave reviews.  And with more than 50,000 plugins in the WordPress directory, reviews are the only way great people like you can find high quality, supported plugins.", "wp-backitup" ),
										esc_html__( "We would be extremely grateful if you would take just a few minutes to leave a review on WordPress.org. It really does help the entire community.  Many thanks in advance :)", "wp-backitup" )
									),

				'link_1'            => $link,
				'link_2'            => '#',
				'link_3'            => '#',

				'link_label_1'        => esc_html__( 'Ok, you deserve it', 'wp-backitup' ),
				'link_label_2'        => esc_html__( 'Nope, maybe later', 'wp-backitup' ),
				'link_label_3'        => esc_html__( 'I already did', 'wp-backitup' ),

				'rating'            => $rating,
				'slug'	            => $slug,

				// Parameters used in WP Dismissible Notices Handler
				'cap'               => 'administrator',
				'scope'             => 'global',
				'class'		        => '',
			);

			$defaults = apply_filters_deprecated( 'wp-backitup_default_args', array( $defaults ), '2.2.0', 'wpbackitup_default_args' );
			return apply_filters( 'wpbackitup_default_args', $defaults );
		}


		/**
		 * Initialize the library
		 *
		 * @return void
		 */
		private function init() {

			// Make sure WordPress is compatible
			if ( ! $this->is_wp_compatible() ) {
				$this->spit_error(
					sprintf(
						/* translators: %s: required WordPress version */
						esc_html__( 'WPBackItUp can not be used on your site because it requires WordPress Version %s or later.', 'wp-backitup' ),
						$this->wordpress_version_required
					)
				);

				return;
			}

			// Make sure PHP is compatible
			if ( ! $this->is_php_compatible() ) {
				$this->spit_error(
					sprintf(
						/* translators: %s: required php version */
						esc_html__( 'WPBackItUp can not be used on your site because it requires PHP Version %s or later.', 'wp-backitup' ),
						$this->php_version_required
					)
				);

				return;
			}

			// The dismiss AJAX endpoint and its script were removed (V4a, 2026-11-15): no notice
			// uses them. A future notice needs a new, nonce-protected dismiss endpoint.
			add_action( 'admin_notices', array( $this, 'display' ) );
		}

		/**
		 * Check if the current WordPress version fits the requirements
		 *
		 * @return boolean
		 */
		private function is_wp_compatible() {

			if ( version_compare( get_bloginfo( 'version' ), $this->wordpress_version_required, '<' ) ) {
				return false;
			}

			return true;

		}

		/**
		 * Check if the version of PHP is compatible with this class
		 *
		 * @return boolean
		 */
		private function is_php_compatible() {

			if ( version_compare( phpversion(), $this->php_version_required, '<' ) ) {
				return false;
			}

			return true;

		}

		/**
		 * Display all the registered notices
		 *
		 * @return void
		 */
		public function display() {

			if ( is_null( $this->notices ) || empty( $this->notices ) ) {
				return;
			}

			//Display messages on plugins AND wp-backitup only
			
			if( $this->is_notice_pages() ){

				foreach ( $this->notices as $id => $notice ) {

					$id = $this->get_id( $id );

					//Check if the time is right for  new or temporary or permanently dimissed notice
					if(!$this->is_time( $id )){
						continue;
					}

					// Check if the current user has required capability
					if ( ! empty( $notice['cap'] ) && ! current_user_can( $notice['cap'] ) ) {
						continue;
					}

					$class = array(
						'wpbackitup-notice',
						'notice',
						$notice['type'],
						'is-dismissible',
						$notice['class'],
					);

					WPBackItUp_Admin_Bar::set_notices_on();
					printf( '<div id="%3$s" class="%1$s"><p>%2$s</p></div>', 
						esc_attr( trim( implode( ' ', $class ) ) ), 
						wp_kses_post( $notice['content'] ), 
						esc_attr( "wpbackitup-$id" ) 
					);

				}
			}

		}

		/**
		 * Spits an error message at the top of the admin screen
		 *
		 * @param string $error Error message to spit
		 *
		 * @return void
		 */
		protected function spit_error( $error ) {

			if( $this->is_notice_pages() ){
				printf(
					'<div class="notice notice-error is-dismissible"><p><strong>%1$s</strong> %2$s</pre></p></div>',
					esc_html__( 'WPBackitUp Error:', 'wp-backitup' ),
					wp_kses_post( $error )
				);
			}
		}

		/**
		*  Checks whether this is plugins page or wpbackitup pages 
		* 
		* @return boolean
		*
		*/
		public function is_notice_pages(){
			global $pagenow;

			if ( isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the page parameter only decides whether the notices show; nothing changes.
				if ( false !== strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'wp-backitup-backup' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the page parameter only decides whether the notices show; nothing changes.
					$this->is_wpbackitup_page = true;
				}
			}

			//if( $pagenow == 'plugins.php' || $this->is_wpbackitup_page != false ){
			if( $this->is_wpbackitup_page != false ){
				return true;
			}

			return false;
		}

		/**
		 * Sanitize a notice ID and return it
		 *
		 * @param string $id
		 *
		 * @return string
		 */
		public function get_id( $id ) {
			return sanitize_key( $id );
		}

		/**
		 * Get available notice types
		 *
		 * @return array
		 */
		public function get_types() {

			$types = array(
				'error',
				'updated',
			);

			$types = apply_filters_deprecated( 'wp-backitup_notice_types', array( $types ), '2.2.0', 'wpbackitup_notice_types' );
			return apply_filters( 'wpbackitup_notice_types', $types );

		}


		/**
		 * Register a new notice
		 *
		 * @param string $id      Notice ID, used to identify it
		 * @param string $type    Type of notice to display
		 * @param string $content Notice content
		 * @param array  $args    Additional parameters
		 *
		 * @return bool
		 */
		public function register_notice( $args = array() ) {

			if ( is_null( $this->notices ) ) {
				$this->notices = array();
			}

			$id      = $this->get_id( $args['id'] );
			$type    = in_array( $t = sanitize_text_field( $args['type'] ), $this->get_types() ) ? $t : 'updated';
			$content = $this->get_message();
			$args    = wp_parse_args( $args, $this->default_args() );

			if ( array_key_exists( $id, $this->notices ) ) {

				$this->spit_error(
					sprintf(
						/* translators: %s: notice id */
						esc_html__( 'A notice with the ID %s has already been registered.', 'wp-backitup' ),
						"<code>$id</code>"
					)
				);

				return false;
			}

			$notice = array(
				'type'    => $type,
				'content' => $content,
			);

			$notice = array_merge( $notice, $args );

			$this->notices[ $id ] = $notice;

			return true;

		}

		/**
		 * Check if it is time to ask for a review
		 *	
		 * @param $id of the Notice ID 
		 *
		 * @return boolean
		 */
		public function is_time( $id ) {
			$installed = (int) get_option( $this->initial_time_key);
			if ( $installed == false || $installed == null ) {
				$this->setup_date();
				$installed = time();
			}

			//Check if the notice is permanently dismissed already
			if( $this->is_permanent_dismissed( $id ) ){
				return false;
			}

			//Check if the notice is temporarily dismissed
			if( $this->is_temp_dismissed( $id )){
				$notice = $this->get_dismissed_notice( $id );
				if( $notice['updated_at'] + ( $this->temp_days * 86400 ) >= time() ){
					return false;
				}

			}

			//installed datetime + N days >= now
			if ( $installed + ( $this->days * 86400 ) >= time() ) {
				return false;//dont display
			}

			return true;
		}


		/**
		 * Save the current date as the installation date
		 *
		 */
		
		protected function setup_date() {
			update_option( $this->initial_time_key, time() );
		}

 
		/**
		 * Get the review prompt message
		 *
		 * @return string
		 */
		protected function get_message() {
			$message = $this->message;
			$link    = $this->get_link_tag();
			$message = $message . ' ' . $link;
			return wp_kses_post( $message );
		}

		 
		/**
		 * Get the complete link tag
		 *
		 * @return string
		 */
		protected function get_link_tag() {

			$review_link_tag_1 = "<div><a href='$this->link_1' target='_blank' id='$this->link_id_1'>$this->link_label_1</a></div>";
			$review_link_tag_2 = "<div><a href='$this->link_2' id='wpb-temporary-hide'>$this->link_label_2</a></div>";
			$review_link_tag_3 = "<div><a href='$this->link_3' id='wpb-permanent-hide'>$this->link_label_3</a></div>";

			//$later_review_link_tag = "<a href='#' id='wpb-temporary-hide'>" . esc_html__('Nope, maybe later','wp-backitup'). "</a>";
			//$completed_review_link_tag = "<p><a href='#' id='wpb-permanent-hide'>" . esc_html__('I already did','wp-backitup') . "</a></p>";

			//need to check for values here

			$review_links = '<p>' .$review_link_tag_1 . ' ' . $review_link_tag_2 . ' ' . $review_link_tag_3 . '</p>';

			return $review_links;
		}

		/**
		 * Get the review link
		 *
		 * @return string
		 */
		 
//		protected function get_review_link_1() {
//			$link = 'https://wordpress.org/support/plugin/';
//			//$link .= $this->slug . '/reviews/';
//
//
//			$link .= $this->slug . '/reviews/';
//			$link = add_query_arg( '?filter', 5, $link );
//			$link = esc_url( $link . '#new-post' );
//			return $link;
//		}

		/**
		 * Get all permanent dismissed notices
		 *
		 * This includes notices dismissed globally or per user.
		 *
		 * @return array
		 */
		public function dismissed_notices() {

			$user   = $this->dismissed_user();
			$global = $this->dismissed_global();

			return array_merge( $user, $global );

		}


		/**
		 * Get user dismissed notices
		 *
		 * @return array
		 */
		private function dismissed_user() {

			$dismissed = get_user_meta( get_current_user_id(), 'wp-backitup_dismissed_notices', true );

			if ( '' === $dismissed ) {
				$dismissed = array();
			}

			return $dismissed;

		}


		/**
		 * Get globally dismissed notices
		 *
		 * @return array
		 */
		private function dismissed_global() {
			return get_option( 'wp-backitup_dismissed_notices', array() );
		}

		/**
		 * Check if a notice has been dismissed
		 *
		 * @param string $id Notice ID
		 *
		 * @return bool
		 */
		public function is_permanent_dismissed( $id ) {

			$dismissed = $this->dismissed_notices();

			foreach( $dismissed as $array ){

				if( $array['id'] == $id && $array['temp_dismiss'] == 0 ){
 					return true;
				}else{
					continue;
				}
			}

			return false;

		}

		/**
		* Check if a notice has been temporarily dismissed.
		* 
		* @param string $id of the Notice ID
		*
		* @return bool
		**/
		public function is_temp_dismissed( $id ){
			$dismissed = $this->dismissed_notices();

			foreach( $dismissed as $array ){

				if( $array['id'] == $id && $array['temp_dismiss'] == 1 ){
 					return true;
				}else{
					continue;
				}
			}

			return false;
		}


		/**
		 * Get all the registered notices
		 *
		 * @return array|null
		 */
		public function get_notices() {
			return $this->notices;
		}

		/**
		 * Return a specific notice from notice instance
		 *
		 * @param string $id Notice ID
		 *
		 * @return array|false
		 */
		public function get_notice( $id ) {

			$id = $this->get_id( $id );

			if ( ! is_array( $this->notices ) || ! array_key_exists( $id, $this->notices ) ) {
				return false;
			}

			return $this->notices[ $id ];

		}

		/**
		* Return a specific dismissed notice instant from database
		* 
		* @param string $id Notice ID
		* @return array|false
		*/
		public function get_dismissed_notice( $id ){
			$notices = $this->dismissed_notices();
			if(!empty($notices)){
				foreach ( array_reverse($notices) as $notice ) {
					if($notice['id'] == $id ){
						return $notice;
					}
				}
			}
		}

	}

}

