<?php if (!defined ('ABSPATH')) die('No direct access allowed');

/**
 * WP BackItUp  - Admin Class
 *
 * @package WP BackItUp
 * @author  Chris Simmons <chris.simmons@wpbackitup.com>
 * @link    http://www.wpbackitup.com
 *
 */


class WPBackitup_Admin {

    public $namespace = WPBACKITUP__NAMESPACE;
    public $friendly_name = WPBACKITUP__FRIENDLY_NAME;
    public $version = WPBACKITUP__VERSION;

	const  DB_VERSION = WPBACKITUP__DB_VERSION;

    private static $instance = false;

    private $backup_retained_number; //Getter will load

	public $backup_type;

    /**
     * @var WPBackItUp_Cleanup_Processor
     */
    protected $cleanup_processor;

    /**
     * @var WPBackItUp_File_Cleanup_Processor
     */
    protected $file_cleanup_processor;

    /**
     * @var WPBackItUp_Directory_Cleanup_Processor
     */
    protected $dir_cleanup_processor;

    // Default plugin options
	/**
	 * Settings the Settings page saves through ajax_backup_set_settings() (S-2): exactly the
	 * fields its form posts. Anything else (license, version, counters, internal options) is ignored.
	 */
	const SETTINGS_KEYS = array(
		'notification_email',
		'backup_retained_number',
		'logging',
		'single_file_db',
		'single_file_backupset',
		'rversion_compare',
		'remove_supporting_zip_files',
		'backup_plugins_filter',
		'backup_themes_filter',
		'backup_uploads_filter',
		'backup_others_filter',
		'backup_dbtables_filter_list',
		'backup_dbtables_batch_size',
		'backup_sql_merge_batch_size',
		'backup_sql_batch_size',
		'backup_plugins_batch_size',
		'backup_themes_batch_size',
		'backup_uploads_batch_size',
		'backup_others_batch_size',
		'backup_zip_max_size',
		'backup_max_timeout',
		'delete_all',
		'safe_sync',
		'beta_updates',
		'event_logging_enabled',
	);

    public $defaults = array(
        'logging' => 0,
        'notification_email' => "",
        'backup_retained_number' => "3",
        'lite_backup_retained_number' => "1",
        'backup_count'=>0,
        'successful_backup_count'=>0,
        'stats_last_check_date'=> "1970-01-01 00:00:00",
        'backup_lastrun_date'=>"-2147483648",
        'cleanup_lastrun_date'=>"-2147483648",
        'delete_all' => 0,
        'safe_sync' => 0,
        'beta_updates' => 0,
        'rversion_compare' => 0,
        'backup_dbtables_batch_size'=> WPBACKITUP__DATABASE_BATCH_SIZE,
        'backup_sql_merge_batch_size' => WPBACKITUP__SQL_MERGE_BATCH_SIZE,
        'backup_sql_batch_size' => WPBACKITUP__SQL_BATCH_SIZE,
	    'backup_plugins_batch_size'=>WPBACKITUP__PLUGINS_BATCH_SIZE,
        'backup_themes_batch_size'=>WPBACKITUP__THEMES_BATCH_SIZE,
        'backup_uploads_batch_size'=>WPBACKITUP__UPLOADS_BATCH_SIZE,
        'backup_others_batch_size'=>WPBACKITUP__OTHERS_BATCH_SIZE,
        'backup_zip_max_size'=>WPBACKITUP__ZIP_MAX_FILE_SIZE,
        'backup_max_timeout'=>WPBACKITUP__TASK_TIMEOUT_SECONDS,
        'backup_plugins_filter'=> '',
        'backup_themes_filter' => '',
        'backup_uploads_filter' => '',
        'backup_others_filter' => '',
        'backup_dbtables_filter_list'=>'',
	    'support_email' => "",
        'single_file_backupset'=>0,
        'single_file_db'=>0,
        'encrypt_files'=>0,
        'remove_supporting_zip_files'=>0,
        'restore_count'=>0,
        'successful_restore_count'=>0,
        'event_logging_enabled'=>1,
    );


     /**
     * Retrieve the current WP backItUp instance.
     */
    public static function get_instance() {
        if ( ! self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Instantiation construction
     *
     */
    public function __construct() {

    	//Load Dependencies
	    $this->load_dependencies();

        // Add all action, filter and shortcode hooks
        $this->_add_hooks();

//      $this->load_constants();
//      $this->set_locale();

    }

	/**
	 * Load the required dependencies for this plugin.
	 * - This is new method that will be used as part of a
	 * larger refactor
	 *
	 */
	private function load_dependencies() {

		//Scheduler Class
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-job-scheduler.php';

		//Utility
		//require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-utility.php';

		//API Class
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-api.php';

		//License Class
		require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-license.php';

		// Logs folder exposure self-check (F2-5).
		require_once __DIR__ . '/class-exposure-check.php';
		require_once __DIR__ . '/class-restore-notice.php';
		require_once __DIR__ . '/class-zip-notice.php';

	}

    /**
     * Add in various hooks
     */
    private function _add_hooks() {

	    $ajax_prefix='wp_ajax_'.WPBACKITUP__NAMESPACE.'_';

        // Options page for configuration
        if( is_multisite() ) {
            add_action( 'network_admin_menu', array( &$this, 'admin_menu' ) );
        } else {
            add_action( 'admin_menu', array( &$this, 'admin_menu' ) );
        }

	    // Route requests for form processing
	    add_action( 'admin_init', array( &$this, 'maybe_update' ) );
	    add_action( 'admin_init', array( &$this, 'route' ) );

		// Daily check that the logs folder is not served by the web server (F2-5).
		WPBackItUp_Exposure_Check::init();
		WPBackItUp_Restore_Notice::init();
		WPBackItUp_Zip_Notice::init();

        // Add a settings link next to the "Deactivate" link on the plugin listing page
        add_filter( 'plugin_action_links', array( &$this, 'plugin_action_links' ), 10, 2 );

        //Load all the resources
        add_action( 'admin_enqueue_scripts', array( &$this, 'load_resources' ) );

        // Add build info to admin footer
        add_action( 'admin_footer', array( &$this, 'admin_footer_build_info' ) );

        // delete transient
        add_action($ajax_prefix .'delete_transient', array( &$this,'ajax_queue_delete_transient'));

        //Queue and run backup
        add_action($ajax_prefix . 'backup', array( &$this, 'ajax_queue_manual_backup' ));

        //Load the cancel backup action
        add_action($ajax_prefix .'cancel_backup', array( &$this, 'ajax_queue_cancel_backup' ));

        //Load the restore action
        add_action($ajax_prefix .'restore', array( &$this, 'ajax_queue_restore' ));

        //Load the upload action
        add_action($ajax_prefix .'plupload_action', array($this,'plupload_action'));

		//Status readers for UI
		add_action($ajax_prefix .'backup_status_reader', array( &$this,'ajax_get_backup_status'));
        add_action($ajax_prefix .'restore_status_reader', array( &$this,'ajax_get_restore_status'));

        //Run tasks using new background processing engine
        add_action('wp_ajax_nopriv_wp-backitup_run_task', array( &$this,'ajax_run_task'));
	    add_action($ajax_prefix .'run_task', array( &$this,'ajax_run_task'));

        add_action($ajax_prefix .'backup_response_reader', array( &$this,'ajax_backup_response_reader'));

        //Delete File Action
        add_action($ajax_prefix .'delete_file', array( &$this,'ajax_delete_backup'));

	    //Safe Upload Action

        //Single backup zip file list
        add_action($ajax_prefix .'backup_zip_filelist', array( &$this,'ajax_get_backup_zip_filelist'));

        //Get and Add note to backup
        add_action($ajax_prefix .'backup_get_note', array( &$this,'ajax_backup_get_note'));
        add_action($ajax_prefix .'backup_add_note', array( &$this,'ajax_backup_add_note'));

        // Get and Set all settings via Ajax
        add_action($ajax_prefix .'get_settings', array( &$this,'ajax_backup_get_settings'));
        add_action($ajax_prefix .'set_settings', array( &$this,'ajax_backup_set_settings'));

	    //Download Backup
	    add_action('admin_post_download_backup', array( &$this,'admin_download_backup'));

        //Create Daily backup action
        add_action( 'wpbackitup_queue_scheduled_jobs',  array( &$this,'wpbackitup_queue_scheduled_jobs'));

        //add scheduler actions
	    $job_scheduler = new WPBackItUp_Job_Scheduler();
	    add_action( 'wpbackitup_jobs_scheduled', array($job_scheduler, 'jobs_scheduled' ));
	    add_action( 'wpbackitup_save_schedule', array($job_scheduler, 'save_backup_schedule' ));

	    $api = new WPBackItUp_API();
	    add_action( $ajax_prefix. 'get_available_backups',array($api,'get_available_backups'));
	    add_action( $ajax_prefix. 'get_backup_schedule',array($api,'get_backup_schedule'));
	    add_action( $ajax_prefix. 'set_backup_schedule',array($api,'set_backup_schedule'));

	    //License action
	    $wpbackitup_license = new WPBackItUp_License();
	    add_action( 'wpbackitup_check_license', array($wpbackitup_license, 'check_license'));

    }

    /**
     *
     * Define the admin menu options for this plugin
     *
     */
    public  function admin_menu() {

	    add_menu_page( $this->friendly_name, $this->friendly_name, 'administrator', $this->namespace, array( &$this, 'admin_backup_page' ), 'dashicons-backup', 77);

        //Add Backup Menu Nav
        add_submenu_page( $this->namespace, __('Backup', 'wp-backitup'), __('Backup','wp-backitup'), 'administrator', $this->namespace.'-backup', array( &$this, 'admin_backup_page' ) );

	    //Add Support Menu Nav
	    add_submenu_page( $this->namespace, __('Support', 'wp-backitup'), __('Support','wp-backitup'), 'administrator', $this->namespace.'-support', array( &$this, 'admin_support_page' ) );

        //Add Settings Menu Nav
        add_submenu_page( $this->namespace, __('Settings', 'wp-backitup'), __('Settings','wp-backitup'), 'administrator', $this->namespace.'-settings', array( &$this, 'admin_settings_page' ) );

        // Add about Nav
        add_submenu_page( $this->namespace, __('About', 'wp-backitup'), __('About','wp-backitup'), 'administrator', $this->namespace.'-about', array( &$this, 'admin_about_page' ) );

	    // Add Get Premium
	    $wpb_license = new WPBackItUp_License();
	    if (! $wpb_license->is_license_active()) {
		  //add_submenu_page( $this->namespace, __('Premium', 'wp-backitup'), __('Get Premium <span class=\'dashicons dashicons-admin-network wpbackitup-get-premium\'></span>','wp-backitup'), 'administrator', $this->namespace.'-about&tab=premium', array( &$this, 'admin_about_page' ) );
	        add_submenu_page( $this->namespace, __('Premium', 'wp-backitup'), sprintf("%s <span class='dashicons dashicons-admin-network wpbackitup-get-premium'></span>",__('Get Premium','wp-backitup')), 'administrator', $this->namespace.'-about&tab=premium', array( &$this, 'admin_about_page' ) );
        }

        // remove duplicate submenu page. wp limitations //
        // http://wordpress.stackexchange.com/questions/16401/remove-duplicate-main-submenu-in-admin
        remove_submenu_page($this->namespace,$this->namespace);

    }

    public  function load_resources() {

		// Asset versions: the file's modification time on a -dev build, else the plugin version (F2, 037).
		$asset_ver = function ( $relative_path ) {
			return WPBackItUp_Utility::asset_version( WPBACKITUP__PLUGIN_PATH . $relative_path, $this->version );
		};

	    // Admin Stylesheet
		wp_register_style( "{$this->namespace}-admin", WPBACKITUP__PLUGIN_URL . 'css/wp-backitup-admin.min.css', array(), $asset_ver( 'css/wp-backitup-admin.min.css' ), 'screen' );
        
        // Use unminified JS when WPBACKITUP__DEBUG is true or WordPress SCRIPT_DEBUG is enabled
        $use_minified = !( (defined('WPBACKITUP__DEBUG') && WPBACKITUP__DEBUG) || (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) );
        $admin_js_file = $use_minified ? 'js/wp-backitup-admin.min.js' : 'js/wp-backitup-admin.js';
		wp_register_script( "{$this->namespace}-admin", WPBACKITUP__PLUGIN_URL . $admin_js_file, array( 'jquery' ), $asset_ver( $admin_js_file ), true );

        // Always localize script with nonces when registered
        $translation_array = array(
            'upload_file_size_exceed'  => __( 'The backup you have selected exceeds what your host allows you to upload.', 'wp-backitup' ),
            'warning' => __('Warning', 'wp-backitup'),
            'error' => __('Error', 'wp-backitup'),
            'response' => __('Response', 'wp-backitup'),
            'status' => __('Status', 'wp-backitup'),
            'download' => __('Download', 'wp-backitup'),
            'delete' => __('Delete', 'wp-backitup'),
            'restore' => __('Restore', 'wp-backitup'),
            'unexpected_err' => __('(JS997) Unexpected error', 'wp-backitup'),
            'unexpected_err2' => __('(JS998) Unexpected error', 'wp-backitup'),
            'restore_dropout' => __( "Your site is being replaced. Refresh this page in a minute; if you're asked to log in, the result is shown after you do.", 'wp-backitup' ), // phpcs:ignore Generic.WhiteSpace.DisallowSpaceIndent.SpacesUsed, WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned -- legacy array style.
            'unexpected_err3' => __('(JS999) An unexpected error has occurred', 'wp-backitup'),
            'scheduled_saved' => __('Scheduled has been saved.', 'wp-backitup'),
            'scheduled_not_saved' => __('Scheduled was not saved.', 'wp-backitup'),
            'confirm_restore' => __('Are you sure you want to restore your site?', 'wp-backitup'),
            'sure' => __('Are you sure ?', 'wp-backitup'),
            'file_not_del' => __('This file cannot be delete!', 'wp-backitup'),
            'new_backup' => __('New Backup!', 'wp-backitup'),
            'uploaded_backup' => __('Uploaded Backup', 'wp-backitup'),

            // Backup list
            'bl_backup_set' => __('WP BackItUp Backup Set:', 'wp-backitup'),
            'bl_note_save' => __('Save', 'wp-backitup'),
            'bl_note_saved_success' => __('Note Saved!', 'wp-backitup'),
            'bl_note_placeholder' => __('add notes here', 'wp-backitup'),
            'bl_backup_download_single' => __('Download a single zip file that contains all these files.', 'wp-backitup'),
            'bl_backup_download' => __('Below are the archive files included in this backup set. Click the link to download.', 'wp-backitup'),
            'bl_please_note' => __('* Please note that this is a ', 'wp-backitup'),
            'bl_may_timeout' => __(' file which may timeout on some hosts.', 'wp-backitup'),

            //Settings View
            'settings_save_awesome' => __('Awesome!', 'wp-backitup'),
            'settings_save_success_message' => __('Your settings has been successfully saved', 'wp-backitup'),
            'settings_save_oops' => __('Oops...', 'wp-backitup'),
            'settings_save_error_message' => __('Something went wrong', 'wp-backitup'),
            'settings_no_database_table_to_filter' => __('No database table to filter', 'wp-backitup'),
            'settings_select_database_table_to_filter' => __('Select Database table to filter', 'wp-backitup'),

            //Nonces
            'get_available_backups' => wp_create_nonce('get_available_backups'),
            'get_backup_schedule' => wp_create_nonce('get_backup_schedule'),
            'set_backup_schedule' => wp_create_nonce('set_backup_schedule'),
            'backup_nonce' => wp_create_nonce('wpbackitup-core-ajax-nonce'),
        );

		// Settings page messages (037: F1 load failure, F7 invalid email, F6 backups to keep).
		$translation_array['settings_load_error']              = __( 'Settings could not be loaded. Reload the page and try again.', 'wp-backitup' );
		$translation_array['settings_invalid_email']           = __( 'Please enter a valid email address.', 'wp-backitup' );
		$translation_array['settings_retained_number_invalid'] = __( 'Please enter a whole number of 1 or more.', 'wp-backitup' );

        wp_localize_script( "{$this->namespace}-admin", 'wpbackitup_local', $translation_array);

	    wp_enqueue_style( "{$this->namespace}-admin" );
	    
	    // Always enqueue the admin script when on admin pages
	    if (is_admin()) {
	        wp_enqueue_script( "{$this->namespace}-admin" );
	    }

	    //Only load the JS and CSS when plugin is active
	    $wpbackitup_page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the page parameter only decides which scripts, styles and footer text load; nothing changes.
	    if ( ! empty( $wpbackitup_page ) && substr( $wpbackitup_page, 0, 11 ) === 'wp-backitup' ) {

			// Update body class (global function, prefixed; guarded because it is declared inside a method).
			if ( ! function_exists( 'wpbackitup_add_admin_body_class' ) ) {
				/**
				 * Add the plugin's class to the admin body on its own pages.
				 *
				 * @param string $classes Space-separated body classes.
				 * @return string
				 */
				function wpbackitup_add_admin_body_class( $classes ) {
					$classes .= ' wpb-main';
					return $classes;
				}
			}

			add_filter( 'admin_body_class', 'wpbackitup_add_admin_body_class' );

            //Admin fonts - FontAwesome removed, now using WordPress Dashicons

		    //Leave these for premium <2.0 customers - FontAwesome removed

            // Jquery UI
            /// wp_register_style( "{$this->namespace}-jquery-ui-css", WPBACKITUP__PLUGIN_URL . "css/jquery-ui.min.css", array(), $this->version, 'screen' );
            // wp_enqueue_style( "{$this->namespace}-jquery-ui-css" );

            // Enqueue Style for Settings page
            // Todo:: Maybe Removes these file loadings from wpbackitup-safe
			wp_enqueue_style( $this->namespace . '_vue_tab', WPBACKITUP__PLUGIN_URL . 'css/vue-tabs.min.css', array(), $asset_ver( 'css/vue-tabs.min.css' ), false );
//          wp_enqueue_style( $this->namespace . '_sweetalert', WPBACKITUP__PLUGIN_URL . 'css/sweetalert.css', array(), $this->version, false);
			wp_enqueue_style( $this->namespace . '_vue_keen_ui', WPBACKITUP__PLUGIN_URL . 'css/keen-ui.min.css', array(), $asset_ver( 'css/keen-ui.min.css' ), false );
			wp_enqueue_style( $this->namespace . '_vue_pretty_checkbox_ui', WPBACKITUP__PLUGIN_URL . 'css/pretty-checkbox.min.css', array(), $asset_ver( 'css/pretty-checkbox.min.css' ), false );
			wp_enqueue_style( $this->namespace . '_vue_element_ui', WPBACKITUP__PLUGIN_URL . 'css/element-ui.min.css', array(), $asset_ver( 'css/element-ui.min.css' ), false );


            // Included all Jquery UI files.
            wp_enqueue_script( 'jquery-ui-core' );
            wp_enqueue_script( 'jquery-ui-widget' );
            wp_enqueue_script( 'jquery-ui-autocomplete' );
            wp_enqueue_script( 'jquery-ui-tabs' );
            wp_enqueue_script( 'jquery-ui-sortable' );
            wp_enqueue_script( 'jquery-ui-draggable' );
            wp_enqueue_script( 'jquery-ui-droppable' );

            // Loading new JS files for VueJS
            // Todo:: Maybe Removes these file loadings from wpbackitup-safe
			wp_enqueue_script( $this->namespace . '_vue', WPBACKITUP__PLUGIN_URL . 'js/vue.min.js', array(), $asset_ver( 'js/vue.min.js' ), false );
			wp_enqueue_script( $this->namespace . '_vue_tabs', WPBACKITUP__PLUGIN_URL . 'js/vue-tabs.min.js', array(), $asset_ver( 'js/vue-tabs.min.js' ), false );
			wp_enqueue_script( $this->namespace . '_jquery_sweetalert', WPBACKITUP__PLUGIN_URL . 'js/sweetalert.min.js', array( 'jquery' ), $asset_ver( 'js/sweetalert.min.js' ), false );
			wp_enqueue_script( $this->namespace . '_vue_keen_ui', WPBACKITUP__PLUGIN_URL . 'js/keen-ui.min.js', array(), $asset_ver( 'js/keen-ui.min.js' ), false );
			wp_enqueue_script( $this->namespace . '_vue_pretty_checkbox_ui', WPBACKITUP__PLUGIN_URL . 'js/pretty-checkbox-vue.min.js', array(), $asset_ver( 'js/pretty-checkbox-vue.min.js' ), false );
			wp_enqueue_script( $this->namespace . '_vue_pretty_element_ui', WPBACKITUP__PLUGIN_URL . 'js/element-ui.min.js', array(), $asset_ver( 'js/element-ui.min.js' ), false );
            
            // Use unminified components JS when in debug mode
            $components_js_file = $use_minified ? 'js/wp-backitup-components.min.js' : 'js/wp-backitup-components.js';
			wp_enqueue_script( $this->namespace . '_vue_components', WPBACKITUP__PLUGIN_URL . $components_js_file, array(), $asset_ver( $components_js_file ), false );

            // Loading tagit and core JS
            // Note: Main admin script now enqueued globally above


            //UPLOADS only
            if ( 'wp-backitup-restore' === $wpbackitup_page ) {
                wp_enqueue_media();
            }
	    }

    }

    /**
     * Display build metadata in admin footer
     * Only shows on WPBackItUp admin pages for administrators
     *
     * @since 2.1.0
     */
    public function admin_footer_build_info() {
        // Only show on WPBackItUp admin pages
        $wpbackitup_page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the page parameter only decides which scripts, styles and footer text load; nothing changes.
        if ( empty( $wpbackitup_page ) || substr( $wpbackitup_page, 0, 11 ) !== 'wp-backitup' ) {
            return;
        }

        // Only show to administrators
        if( !current_user_can( 'manage_options' ) ) {
            return;
        }

        // Get build metadata with fallback
        $timestamp = defined('WPBACKITUP__BUILD_TIMESTAMP') ? WPBACKITUP__BUILD_TIMESTAMP : 'not set';
        $commit = defined('WPBACKITUP__BUILD_COMMIT') ? WPBACKITUP__BUILD_COMMIT : 'not set';

        // Don't display if placeholders haven't been replaced
        if ($timestamp === '%%BUILD_TIMESTAMP%%' || $commit === '%%BUILD_COMMIT%%') {
            return;
        }

        // Get the version number
        $version = rtrim($this->version, '.0');

        // Build the footer HTML
        $build_info = '<div style="margin-top: 20px; padding: 10px; background: #f9f9f9; border-top: 1px solid #ddd; color: #666; font-size: 12px; text-align: center;">';
        $build_info .= sprintf(
			/* translators: 1: WPBackItUp version, 2: build date and time, 3: build commit */
			__( 'WPBackItUp Version %1$s (Build: %2$s | %3$s)', 'wp-backitup' ),
            esc_html($version),
            esc_html($timestamp),
            esc_html($commit)
        );
        $build_info .= '</div>';

        /**
         * Filter the admin footer build info HTML
         * Allows Premium Edition (or other extensions) to append their build info
         *
         * @since 2.1.0
         *
         * @param string $build_info The build info HTML
         * @param string $version The Community Edition version
         * @param string $timestamp The Community Edition build timestamp
         * @param string $commit The Community Edition git commit hash
         */
        $build_info = apply_filters('wpbackitup_admin_footer_build_info', $build_info, $version, $timestamp, $commit);

		echo wp_kses_post( $build_info );
    }

    /**
     * The admin section backup page rendering method
     *
     */
    public  function admin_backup_page()
    {
      if( !current_user_can( 'manage_options' ) ) {
          wp_die( 'You do not have sufficient permissions to access this page' );
      }

      include WPBACKITUP__PLUGIN_PATH . "/views/backup.php";
    }

    /**
     * The admin section settings page rendering method
     *
     */
    public  function admin_settings_page()
    {

      if( !current_user_can( 'manage_options' ) ) {
          wp_die( 'You do not have sufficient permissions to access this page.' );
      }

      include WPBACKITUP__PLUGIN_PATH . "/views/settings.php";
    }

	/**
	 * The admin section support page rendering method
	 *
	 */
	public  function admin_support_page()
	{
		include WPBACKITUP__PLUGIN_PATH . "/views/support.php";
	}

    /**
     * The admin section about page rendering method
     *
     */
    public  function admin_about_page()
    {
        include WPBACKITUP__PLUGIN_PATH . "/views/about.php";
    }


     /**
     * Route the user based off of environment conditions
     *
     * @uses WPBackitup::_admin_options_update()
     */
	public function route() {

		// Every routed action is admin-only (V3).
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

	    //check to see if this if wpbackitup was just activated
	    if ( get_transient( '_wpbackitup_activation_redirect' ) ){

		    // Delete the redirect transient
		    delete_transient( '_wpbackitup_activation_redirect' );

		    if ( ! is_network_admin() && !isset( $_GET['activate-multi'] ) ){
			    $upgrade = get_option( 'wp-backitup_new_install' );
	            if(  $upgrade == 1 ) { // First time install
		            delete_option( 'wp-backitup_new_install');
	                wp_safe_redirect( admin_url( add_query_arg( array( 'page' => 'wp-backitup-about'  ), 'admin.php' )));
	            } else { // Update
	                wp_safe_redirect( admin_url( add_query_arg( array( 'page' => 'wp-backitup-about'  ), 'admin.php' ))) ;
	            }

			    return; //dont do anything else
		    }
	    }

		// Routed actions are POST form submissions with a nonce.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method || ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) );

		if ( wp_verify_nonce( $nonce, "{$this->namespace}-update-options" )
			|| wp_verify_nonce( $nonce, "{$this->namespace}-register" )
			|| wp_verify_nonce( $nonce, "{$this->namespace}-register-ce" ) ) {
			WPBackItUp_Logger::log_info( 'wpb_debug', __METHOD__, 'Register Form Post' );
			$this->_admin_register();
		} elseif ( wp_verify_nonce( $nonce, "{$this->namespace}-support-form" ) ) {
			WPBackItUp_Logger::log_info( 'wpb_debug', __METHOD__, 'Support Form Post' );
			$this->_admin_send_support_request();
		}
	}

    public function initialize(){

        /**
         * These classes are responsible for async requests & background processing
         */

        require_once(WPBACKITUP__PLUGIN_PATH . '/lib/background-processing/class-async-request.php');
        require_once(WPBACKITUP__PLUGIN_PATH . '/lib/background-processing/class-background-process.php');
        require_once(WPBACKITUP__PLUGIN_PATH . '/lib/background-processing/class-processors.php');
        require_once(WPBACKITUP__PLUGIN_PATH . '/lib/background-processing/class-task-processor.php');
	    require_once(WPBACKITUP__PLUGIN_PATH . '/lib/background-processing/class-cleanup-processor.php');
        require_once(WPBACKITUP__PLUGIN_PATH . '/lib/background-processing/class-file-cleanup-processor.php');
        require_once(WPBACKITUP__PLUGIN_PATH . '/lib/background-processing/class-directory-cleanup-processor.php');

		require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-logger.php' );
		require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-loggerV2.php' );
		require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-job.php' );
		require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-job-task.php' );
        require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-job-item.php' );

//	    require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-license.php' );
        require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-cleanup.php' );

	    require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-cron.php' );

        // This class is used for showing a review nag
        require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-admin-notice.php' );
	    require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-admin-notices.php' );

	    //Settings Class
	    require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-settings.php' );


	    //Admin Bar
	    require_once( WPBACKITUP__PLUGIN_PATH . '/lib/includes/class-admin-bar.php' );

		// No load_plugin_textdomain(): WordPress loads WordPress.org translations itself (since 4.6).

	    //display any active notices
	    $notices = new WPBackitup_Admin_Notices();
	    $notices->run();//display any active notices

        //Create instance to service background tasks(ajax requests)
        $task_processor = new WPBackItUp_Task_Processor();

        // new refactor
        $this->cleanup_processor = new WPBackItUp_Cleanup_Processor();
        $this->file_cleanup_processor = new WPBackItUp_File_Cleanup_Processor();
        $this->dir_cleanup_processor = new WPBackItUp_Directory_Cleanup_Processor();

        $cleanup = new WPBackItUp_Cleanup();
        $cleanup->init();
    }

    /**
     *  Dispatch Async tasks
     *
     * @param $task_type
     * @param @task_list
     */
    public function dispatch_async_tasks($task_type, $task_list){
        $processor = $this->get_async_task_processor($task_type);

        if( !is_null($processor) ){
            foreach ( $task_list as $item ) {
                $processor->push_to_queue( $item );
            }
            $processor->save()->dispatch();
        }
    }


    /**
     * Get task processor object.
     *
     * @param $task_type
     * @return object| null
     */
    private function get_async_task_processor($task_type){

        switch ($task_type){
			case WPBackItUp_Processors::CLEANUP:
                return $this->cleanup_processor;
                break;
			case WPBackItUp_Processors::FILE_CLEANUP:
                return $this->file_cleanup_processor;
                break;
			case WPBackItUp_Processors::DIRECTORY_CLEANUP:
                return $this->dir_cleanup_processor;
                break;
			case WPBackItUp_Processors::DB_CLEANUP:
                return $this->db_cleanup_processor;
                break;
            default:
                WPBackItUp_Logger::log_info('sync_task_processor',__METHOD__,'No task processor found.');
                return null;
                break;
        }
    }


	/**
	 * Queue scheduled jobs
	 */
	public function wpbackitup_queue_scheduled_jobs(){
		$scheduled_jobs_logname = 'debug_scheduled_jobs';
		WPBackItUp_Logger::log_info($scheduled_jobs_logname,__METHOD__,'Begin');

		// Check permissions
		// Return, never exit: other plugins' cron events due in the same run must still run (IR-17).
		if ( ! self::is_authorized() ) {
			WPBackItUp_Logger::log_info( $scheduled_jobs_logname, __METHOD__, 'Access denied.' );
			return;
		}

		//Include Scheduler Class
		if( !class_exists( 'WPBackItUp_Scheduler' ) ) {
			include_once 'class-scheduler.php';
		}

		//Include Job class
		if( !class_exists( 'WPBackItUp_Job' ) ) {
			include_once 'class-job.php';
		}

		//Include Job class
		if( !class_exists( 'WPBackItUp_Backup' ) ) {
			include_once 'class-backup.php';
		}

		//If any restore jobs are queued or active then just exit

		//RESTORE
        $restore_job = WPBackItUp_Job::is_job_queued_active(WPBackItUp_Job::RESTORE);
		if (false!==$restore_job){
			WPBackItUp_Logger::log_info($scheduled_jobs_logname,__METHOD__,'Restore Job Queued:'. $restore_job->getJobId());
			return;
		}


        $scheduled_jobs=array();

        //Check Scheduler
        $scheduler = new WPBackItUp_Scheduler();
		$scheduler->check_queue_jobs_schedule(); //make sure schedule is set propery


		//BACKUP
        //If no backup queued or active & its time to run on then kick it off
        if (  ! WPBackItUp_Job::is_job_queued_active(WPBackItUp_Job::BACKUP) &&
              $scheduler->isJobScheduled(WPBackItUp_Job::BACKUP) ) {

	        $job_id=$this->generate_job_id();
			$job_name = self::create_backup_job_name($job_id);

			$backup_tasks = apply_filters_deprecated( 'wp-backitup_post_backup_tasks', array( WPBackItUp_Job::$BACKUP_TASKS ), '2.2.0', 'wpbackitup_post_backup_tasks' );
			$backup_tasks = apply_filters( 'wpbackitup_post_backup_tasks', $backup_tasks );
            $backup_job = WPBackItUp_Job::queue_job($job_name,$job_id, WPBackItUp_Job::BACKUP,WPBackItUp_Job::SCHEDULED, $backup_tasks);
	        if (false===$backup_job){
		        WPBackItUp_Logger::log_error($scheduled_jobs_logname,__METHOD__,'Scheduled backup could not be queued.');
	        }else {
                //run background processor
                $background_processor  = new WPBackItUp_Task_Processor();
                $background_processor->push_to_queue( $job_name);
                $background_processor->save()->dispatch();

                WPBackItUp_Logger::log_info($scheduled_jobs_logname,__METHOD__,'Backup scheduled to run.');
	        }

        }

        //if backup job is queued or active then exit
		$backup_job = WPBackItUp_Job::is_job_queued_active(WPBackItUp_Job::BACKUP);
		if (false!==$backup_job){
			WPBackItUp_Logger::log_info($scheduled_jobs_logname,__METHOD__,'Backup Job Queued:'. $backup_job->getJobId());
			return;
		}

        //CLEANUP
        //Run Cleanup every hour
        if ( $scheduler->isJobScheduled(WPBackItUp_Job::CLEANUP) ) {

        	//queue job
	        $cleanup_job = WPBackItUp_Cleanup::queue_job();
	        if (false===$cleanup_job) {
		        WPBackItUp_Logger::log_error( $scheduled_jobs_logname, __METHOD__, 'Cleanup could not be queued.' );
	        } else {
		        //dispatch tasks
		        $cleanup_tasks = WPBackItUp_Job_Task::get_job_tasks($cleanup_job->getJobId(),WPBackItUp_Job_Task::QUEUED);
		        if (false===$cleanup_tasks) {
			        WPBackItUp_Logger::log_error( $scheduled_jobs_logname, __METHOD__, 'Cleanup tasks could not dispatched.' );
		        }else {
					$processor = $this->get_async_task_processor( WPBackItUp_Processors::CLEANUP );
			        if( !is_null($processor) ){
				        foreach ( $cleanup_tasks as $task ) {
				        	//add tasks queue
					        $processor->push_to_queue( $task->getTaskId());
				        }
				        $processor->save()->dispatch();
			        }
		        }
	        }
        }

        //Are there any wpbackitup add ons that need to be kicked off?
        if(has_filter('wpbackitup_scheduled_jobs')) {
            $scheduled_jobs = apply_filters('wpbackitup_scheduled_jobs', $scheduled_jobs);
        }

        foreach ( $scheduled_jobs as $job_type =>$job_tasks ) {
	        $job_id=$this->generate_job_id();
            $job_name = sprintf('%s_%s',$job_type,$job_id);

            //queue Job
            $job = WPBackItUp_Job::queue_job($job_name,$job_id, $job_type, WPBackItUp_Job::SCHEDULED,$job_tasks);
	        if (false===$job){
		        WPBackItUp_Logger::log_error($scheduled_jobs_logname,__METHOD__,'Scheduled job could not be queued:'.$job_type );
	        } else {
                //run background processor
                $background_processor  = new WPBackItUp_Task_Processor();
                $background_processor->push_to_queue( $job_name);
                $background_processor->save()->dispatch();

                WPBackItUp_Logger::log_info($scheduled_jobs_logname,__METHOD__,sprintf('Job queued to run:%s',$job->getJobName()));
            }

        }

        WPBackItUp_Logger::log_info($scheduled_jobs_logname,__METHOD__,'End check scheduled jobs.');
		// Nothing more to schedule.
	}


	/**
	 * Generate job id
	 * @return string
	 *
	 */
	private  function generate_job_id(): string {
		$job_id_rnd = wp_rand( 1000, 9999 );
		if (PHP_INT_SIZE === 4) { // 32-bit
			$job_id_rnd = wp_rand( 10, 99 );
		}
		return current_time('timestamp') . $job_id_rnd;
	}
	/**
	 *  Queue backup job -  manual
	 *
	 */
	public  function ajax_queue_manual_backup() {
		// Check permissions
		if (! self::is_authorized()) exit('Access denied.');
		
		// Verify nonce for CSRF protection
		check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );

		$events_logname='debug_events';
		WPBackItUp_Logger::log_info($events_logname,__METHOD__,'Begin');

		//Include Job class
		if( !class_exists( 'WPBackItUp_Backup' ) ) {
			include_once 'class-backup.php';
		}

		$rtnData = new stdClass();
		//If no jobs queued or active then queue one -  dont want to run backup until others are done
        $jobs = WPBackItUp_Job::get_jobs_by_status(WPBackItUp_Job::BACKUP,array(WPBackItUp_Job::ACTIVE,WPBackItUp_Job::QUEUED));
        if (false===$jobs){
			$job_id=$this->generate_job_id();
			//error_log('JobId:' .$job_id);

            $job_name = self::create_backup_job_name($job_id);

			$backup_tasks = apply_filters_deprecated( 'wp-backitup_post_backup_tasks', array( WPBackItUp_Job::$BACKUP_TASKS ), '2.2.0', 'wpbackitup_post_backup_tasks' );
			$backup_tasks = apply_filters( 'wpbackitup_post_backup_tasks', $backup_tasks );
			if (WPBackItUp_Job::queue_job($job_name,$job_id, WPBackItUp_Job::BACKUP,WPBackItUp_Job::MANUAL, $backup_tasks)){
                $rtnData->job_id = $job_id;
                $rtnData->message = __('Backup Queued', 'wp-backitup');

                //run background processor
                $background_processor  = new WPBackItUp_Task_Processor();
                $background_processor->push_to_queue( $job_name);
                $background_processor->save()->dispatch();

			}else {
				//UI need to show this message
				$rtnData->message = __('Backup could not be queued', 'wp-backitup');
			}
		}else{
		    //Scheduled job is running already so convert to manual - background processor not needed
            $current_job = current($jobs);
            //set the job type to manual so the job tasks will no longer be scheduled to run
            if (WPBackItUp_Job::SCHEDULED==$current_job->getJobRunType()){
                //wp_clear_scheduled_hook( 'wpbackitup_run_backup_tasks', array($current_job->getJobId()));
                $current_job->setJobRunType(WPBackItUp_Job::MANUAL);
            }

            $rtnData->job_id = $current_job->getJobId();
            $rtnData->message = __('Job is already in queue.', 'wp-backitup');

            //run background processor
            $background_processor  = new WPBackItUp_Task_Processor();
            $background_processor->push_to_queue( $current_job->getJobName());
            $background_processor->save()->dispatch();

		}

		WPBackItUp_Logger::log_info($events_logname,__METHOD__,'RtnData:' .$rtnData->message);
		WPBackItUp_Logger::log_info($events_logname,__METHOD__,'End');
		echo json_encode($rtnData);
		exit;
	}

	/**
	 *  Queue restore job - manual
	 *
	 */
	public  function ajax_queue_restore() {
        $rtnData = new stdClass();

        // Check permissions
        if (! self::is_authorized()) exit('Access denied.');
        
        // Verify nonce for CSRF protection
        check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );

	    $events_logname='debug_events';
	    WPBackItUp_Logger::log_info($events_logname,__METHOD__,'Begin');

        //Include Job class
	    //Include Job class
	    if( !class_exists( 'WPBackItUp_Backup' ) ) {
		    include_once 'class-backup.php';
	    }

		$validation_error = false;
		$backup_file_name = '';
		$raw_selected     = isset( $_POST['selected_file'] ) ? wp_unslash( $_POST['selected_file'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below by is_valid_restore_backup_name()
		if ( ! is_string( $raw_selected ) || '' === $raw_selected ) {
			$rtnData->message = __( 'No backup file selected.', 'wp-backitup' );
			$validation_error = true;
		} elseif ( ! self::is_valid_restore_backup_name( $raw_selected ) ) {
			WPBackItUp_Logger::log_error( $events_logname, __METHOD__, 'Invalid restore selection: ' . sanitize_file_name( $raw_selected ) );
			$rtnData->message = __( 'No backup file selected.', 'wp-backitup' );
			$validation_error = true;
		} else {
			$backup_file_name = $raw_selected;
		}

		// Get user ID: must be an existing user.
		$user_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		if ( 0 === $user_id || false === get_userdata( $user_id ) ) {
			$rtnData->message = __( 'No user id found.', 'wp-backitup' );
			$validation_error = true;
		}

        //If no job queued already then queue one
        if (! $validation_error) {

	        //Cancel other jobs if already running
	        if (WPBackItUp_Job::is_any_job_queued_active()) {
		        WPBackItUp_Job::cancel_all_jobs( WPBackItUp_Job::BACKUP );
		        WPBackItUp_Job::cancel_all_jobs( WPBackItUp_Job::RESTORE );
				WPBackItUp_Job::clear_ended_restore_stashes(); // Cancelled restores keep no user stash (N14).
                WPBackItUp_Job::cancel_all_jobs( WPBackItUp_Job::CLEANUP );
	        }

	        //Check to see if restore queued
            $jobs = WPBackItUp_Job::get_jobs_by_status(WPBackItUp_Job::RESTORE,array(WPBackItUp_Job::ACTIVE,WPBackItUp_Job::QUEUED));
            if (false===$jobs){
		        $job_id   = current_time('timestamp');
		        $job_name = sprintf( 'Restore_%s', $job_id );
		        $job      = WPBackItUp_Job::queue_job( $job_name, $job_id, WPBackItUp_Job::RESTORE, WPBackItUp_Job::MANUAL,WPBackItUp_Job::$RESTORE_TASKS );
		        if ( false !== $job ) {
			        $job->setJobMetaValue( 'backup_name', $backup_file_name );
			        $job->setJobMetaValue( 'user_id', $user_id );

			        //  ** Restore Flags - DEVELOPMENT/TEST ONLY **
			        $job->setJobMetaValue( 'restore_import_snapshot', true );
			        $job->setJobMetaValue( 'restore_update_snapshot', true );
			        $job->setJobMetaValue( 'restore_database', true );

			        $job->setJobMetaValue( 'restore_plugins', true );
			        $job->setJobMetaValue( 'restore_themes', true );
			        $job->setJobMetaValue( 'restore_uploads', true );
			        $job->setJobMetaValue( 'restore_others', true );

			        $job->setJobMetaValue( 'restore_activate_plugins', true );
			        $job->setJobMetaValue( 'restore_update_permalinks', true );
			        //  **End Restore Flags **

			        $rtnData->message = __( 'Restore Queued', 'wp-backitup' );
                    $rtnData->job_id =$job_id;

                    //run background processor
                    $background_processor  = new WPBackItUp_Task_Processor();
                    $background_processor->push_to_queue( $job_name);
                    $background_processor->save()->dispatch();

		        } else {
			        $rtnData->message = __( 'Restore could not be queued', 'wp-backitup' );
                    $rtnData->job_id =0;
		        }

	        }else{
                $current_job = current($jobs);
		        $rtnData->message = __('Restore already in queue', 'wp-backitup');

                //run background processor
                $background_processor  = new WPBackItUp_Task_Processor();
                $background_processor->push_to_queue( $current_job->getJobName());
                $background_processor->save()->dispatch();
	        }
        }

	    WPBackItUp_Logger::log_info($events_logname,__METHOD__,'RtnData:' .$rtnData->message);
	    WPBackItUp_Logger::log_info($events_logname,__METHOD__,'End');
        echo json_encode($rtnData);
        exit;
    }

	//Run queue cancel backup backup
	public  function ajax_queue_cancel_backup() {

		// Check permissions
		if (! self::is_authorized()) exit('Access denied.');
		
		// Verify nonce for CSRF protection
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'wpbackitup-core-ajax-nonce' ) ) {
			wp_die( 'Security check failed' );
		}

		$process_id = uniqid();
		$job_type=WPBackItUp_Job::BACKUP;

		$events_logname=sprintf('debug_%s_tasks',$job_type); //Set Log name
		WPBackItUp_Logger::log_info($events_logname,$process_id, sprintf('(%s) Begin Cancel Backup',$job_type));

        $response = new stdClass();
        $response->success=false; //default to error

		$job_id = isset( $_POST['job_id'] ) && is_string( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		if ( ! self::is_valid_job_id( $job_id ) ) {
			$response->message = __( 'No job id posted', 'wp-backitup' );
		} else {
            $job = WPBackItUp_Job::get_job_by_id($job_id);
            if (false!==$job) {
				WPBackItUp_Logger::log_info( $events_logname, $process_id, 'Job found: ' . WPBackItUp_DataAccess::job_log_summary( $job ) ); // Never the job meta (089).
                $job->setStatus(WPBackItUp_Job::CANCELLED);

                $response->success=true;
                $response->message = __('Backup Cancelled', 'wp-backitup');
            } else{
                $response->message=__('Backup job not found', 'wp-backitup');
                WPBackItUp_Logger::log_info($events_logname,$process_id, sprintf('(%s) No jobs found.',$job_type));
            }
        }

        echo(json_encode($response));
        exit;
	}


    /**
     * Run backup tasks - from no_priv ajax call
     * - This function will run tasks but not returna  response
     *
     */
	public function ajax_run_task() {
		@session_write_close(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as before.

		// Server-to-server loopback from the task processor: authorized by the job's
		// secret token (N1), not by a user capability or nonce.
		$job_id = isset( $_POST['job_id'] ) && is_string( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- token checked below.
		$token  = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- token checked below.
		if ( 1 !== preg_match( '/^\d{10,14}$/D', $job_id ) || '' === $token ) {
			wp_die( '-1', '', array( 'response' => 403 ) );
		}

		$job = WPBackItUp_Job::get_job_by_id( $job_id );
		if ( false === $job
			|| ! in_array( $job->getJobStatus(), array( WPBackItUp_Job::QUEUED, WPBackItUp_Job::ACTIVE ), true ) ) {
			wp_die( '-1', '', array( 'response' => 403 ) );
		}
		$expected = $job->getJobMetaValue( 'run_task_token', '' );
		if ( ! is_string( $expected ) || '' === $expected || ! hash_equals( $expected, $token ) ) {
			wp_die( '-1', '', array( 'response' => 403 ) );
		}

		WPBackItUp_Logger::log_info( 'debug_events', __METHOD__, 'Ajax Run task Fired: ' . $job_id );
		$this->run_tasks( $job_id );
		wp_die( '', '', array( 'response' => 200 ) );
	}

    /**
     * Fetch backup status and return to UI
     *
     */
    public  function ajax_get_backup_status() {
        @session_write_close();
//		error_log('backup-status');
//	    error_log(print_r($_POST, true));

        // Check permissions
        if (! self::is_authorized()) exit('Access denied.');

		// Verify nonce for CSRF protection: this request can advance a queued job (N4).
		check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );

        $events_logname='debug_events';
        WPBackItUp_Logger::log_info($events_logname,__METHOD__, 'User Permissions: ' .current_user_can( 'manage_options' ));

        //Check permissions
        if ( current_user_can( 'manage_options' ) ) {

			$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
			if ( 1 !== preg_match( '/^\d{10,14}$/D', $job_id ) ) {
				WPBackItUp_Logger::log_error( $events_logname, __METHOD__, 'Invalid job_id: ' . substr( $job_id, 0, 50 ) );
				$job_id = '';
			}
            if (!empty ($job_id)){
                //Could fetch status from DB at this point
                //return status
	            $log_file_name='backup_status_' .$job_id. '.log';
                $log = WPBACKITUP__PLUGIN_PATH .'logs/'.$log_file_name;
                //error_log($log );
                if(file_exists($log) ) {
                    //Probably should use the database instead now.
                    readfile($log); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- outputs the plugin's own status file to an authorized, nonce-checked AJAX request.
                }

	            $this->run_tasks($job_id); //backup task runner for wp-remote get issue
            }
        }
    }

    /**
     * Run restore status and return to UI
     *
     */
    public  function ajax_get_restore_status() {
	    //@session_start();
	    @session_write_close();

        // Check permissions
        if (! self::is_authorized()) exit('Access denied.');
        
        // Verify nonce for CSRF protection
        check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );

	    $events_logname='debug_events';
	    WPBackItUp_Logger::log_info($events_logname,__METHOD__, 'User Permissions: ' .current_user_can( 'manage_options' ));

        //Check permissions
        if ( current_user_can( 'manage_options' ) ) {

			$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
			if ( 1 !== preg_match( '/^\d{10,14}$/D', $job_id ) ) {
				WPBackItUp_Logger::log_error( $events_logname, __METHOD__, 'Invalid job_id: ' . substr( $job_id, 0, 50 ) );
				$job_id = '';
			}
            if (!empty ($job_id)) {
	            $log_file_name='restore_status_' .$job_id. '.log';
                $log = WPBACKITUP__PLUGIN_PATH . 'logs/'.$log_file_name;
                if ( file_exists( $log ) ) {
                    //Probably should use the database instead now.
                    readfile( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- outputs the plugin's own status file to an authorized, nonce-checked AJAX request.
                }

	            $this->run_tasks($job_id); //restore task runner for wp-remote get issue
            }
        }

    }

    /*
    * Get single backup zip file list using job id
    */
	/**
	 * A posted text field, unslashed and sanitized; '' when absent or not a string (Q-6).
	 * Callers have checked the capability and nonce.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private static function posted_text( $name ) {
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify the nonce.
	}

	/**
	 * A job ID as the plugin creates them: 10 to 14 digits (S-3).
	 *
	 * @param mixed $job_id Value to check.
	 * @return bool
	 */
	public static function is_valid_job_id( $job_id ) {
		return is_string( $job_id ) && 1 === preg_match( '/^\d{10,14}$/D', $job_id );
	}

	/**
	 * The job named by $_POST['job_id'], or false if the ID is malformed or unknown (S-3).
	 * Callers have checked the capability and nonce.
	 *
	 * @return WPBackItUp_Job|false
	 */
	private static function posted_job( $field = 'job_id' ) {
		$job_id = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify the nonce.
		if ( ! self::is_valid_job_id( $job_id ) ) {
			return false;
		}
		return WPBackItUp_Job::get_job_by_id( $job_id );
	}

    public function ajax_get_backup_zip_filelist(){
        // Check permissions
        if (! self::is_authorized()) exit('Access denied.');
        
        // Verify nonce for CSRF protection
        check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );
        
        if( !class_exists( 'WPBackItUp_FileSystem' ) ) {
            include_once 'class-filesystem.php';
        }

		$current_job = self::posted_job();
		if ( false !== $current_job ) {
			$zip_files   = (array) $current_job->getJobMetaValue( 'backup_zip_files', array() );
            $backup_list = array();
            foreach ($zip_files as $key => $value) {
                array_push($backup_list,
                    array(
                        'name' => $key,
                        'size' => WPBackItUp_FileSystem::format_file_size_kb($value),
                        'file_exists'=>file_exists( $key )
                    )
                );
            }

            wp_send_json_success($backup_list);
        }else{
            wp_send_json_error('Invalid Job Id');
        }
    }

    /*
    * Get a backup note
    */
    public function ajax_backup_get_note() {
        // Check permissions
        if (! self::is_authorized()) exit('Access denied.');
        
        // Verify nonce for CSRF protection
        check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );
        
		$job = self::posted_job();
		if ( false === $job ) {
			wp_send_json_error( 'Invalid Job Id' );
		}
		$note = $job->getJobMetaValue( 'note' );
        if ($note){
            wp_send_json_success($note);
        } else {
            wp_send_json_error('');
        }
    }

    /*
    * Add note to backup
    */
    public function ajax_backup_add_note() {
        // Check permissions
        if (! self::is_authorized()) exit('Access denied.');
        
        // Verify nonce for CSRF protection
        check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );
        
		$job = self::posted_job();
		if ( false === $job ) {
			wp_send_json_error( 'Invalid Job Id' );
		}
		$note = isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$meta = $job->setJobMetaValue( 'note', $note );

        if( !class_exists( 'WPBackItUp_FileSystem' ) ) {
            include_once 'class-filesystem.php';
        }
		$zipfiles = $job->getJobMetaValue( 'backup_zip_files' );
		if ( ! is_array( $zipfiles ) || empty( $zipfiles ) ) {
			wp_send_json_error( 'Invalid Zip File' );
		}
        $zip = new ZipArchive;
        $res = $zip->open(key($zipfiles));
        if ($res === TRUE) {
			$zip->setArchiveComment( $note );
            $zip->close();
        } else {
            wp_send_json_error('Invalid Zip File');
        }
        if ($meta){
            wp_send_json_success($meta);
        } else {
            wp_send_json_error('Invalid Job Id');
        }
    }

    /*
    * Notification widget : delete
    */
    public function ajax_queue_delete_transient(){
        // Check permissions
        if (! self::is_authorized()) exit('Access denied.');
        
        // Verify nonce for CSRF protection
        check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );
        
        $admin_notices = get_transient( 'wpbackitup_admin_notices' );
        if( !(false === $admin_notices) ){
             array_shift($admin_notices);
             delete_transient( 'wpbackitup_admin_notices' );
             set_transient( 'wpbackitup_admin_notices', $admin_notices , DAY_IN_SECONDS);
            $admin_next_message = reset($admin_notices);
            wp_send_json($admin_next_message);
        }else{
            wp_send_json(false);
        }
    }

    public function plupload_action() {
        // Check permissions
		if ( ! self::is_authorized() ) {
			exit( 'Access denied.' );
		}

		// Verify the nonce Premium's uploader sends (wp-backitup-upload, in _wpnonce).
		check_ajax_referer( WPBACKITUP__NAMESPACE . '-upload', '_wpnonce' );

        include_once( WPBACKITUP__PLUGIN_PATH.'/lib/includes/class-filesystem.php' );
        include_once( WPBACKITUP__PLUGIN_PATH.'/lib/includes/handler_upload.php' );
    }

    public function upload_dir($uploads) {
        $upload_path = WPBACKITUP__UPLOAD_PATH;
        if ( wp_is_writable( $upload_path ) ) { $uploads['path'] = $upload_path; }
        return $uploads;
    }

    public function unique_filename_callback($dir, $name, $ext) {
        return $name.$ext;
    }


    public function sanitize_file_name($filename) {
        return $filename;
    }


    public  function ajax_backup_response_reader() {
	    // Check permissions
	    if (! self::is_authorized()) exit('Access denied.');

		// Verify nonce for CSRF protection (N4).
		check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );

		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		if ( 1 !== preg_match( '/^\d{10,14}$/D', $job_id ) ) {
			$rtn_data          = new stdClass();
			$rtn_data->message = __( 'No response log found.', 'wp-backitup' );
			echo wp_json_encode( $rtn_data );
			exit;
		}
		$log_file_name = 'backup_response_' . $job_id . '.log';
		$log           = WPBACKITUP__PLUGIN_PATH . 'logs/' . $log_file_name;
		//error_log('backupresponse' .$log);

        if(file_exists($log) ) {
            readfile($log); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- outputs the plugin's own status file to an authorized, nonce-checked AJAX request.
        }else{
            $rtnData = new stdClass();
            $rtnData->message = __('No response log found.', 'wp-backitup');
            echo json_encode($rtnData);
        }
        exit;
    }

    public  function ajax_delete_backup()
    {
	    // Check permissions
	    if (! self::is_authorized()) exit('Access denied.');
	    
	    // Verify nonce for CSRF protection
	    check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );

	    $delete_logname='debug_delete';

		// A validated job ID (no intval overflow), and only backup jobs can be deleted here (IR-08).
		$job = self::posted_job( 'post_id' );
		if ( false === $job || WPBackItUp_Job::BACKUP !== $job->getJobType() ) {
			WPBackItUp_Logger::log_error( $delete_logname, __METHOD__, 'Backup job not found.' );
			exit( 'Backup NOT deleted' );
		}

		// Resolve the folder before changing the status (IR2-03). A job with no archive list (a
		// failed backup) has no folder: it is marked deleted and nothing is renamed. The backup
		// root itself is never renamed.
		$root        = realpath( WPBACKITUP__BACKUP_PATH );
		$folder      = $job->getBackupFolderPath();
		$folder_name = is_string( $folder ) && '' !== $folder ? basename( untrailingslashit( $folder ) ) : '';
		$folder_path = WPBACKITUP__BACKUP_PATH . '/' . $folder_name;
		$real        = '' !== $folder_name ? realpath( $folder_path ) : false;
		if ( false !== $real && false !== $root && is_dir( $real ) && dirname( $real ) === $root ) {
			$dlt_path = WPBACKITUP__BACKUP_PATH . '/DLT_' . $folder_name . '_' . current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- the DLT_ name keeps its existing local-time suffix.
			WPBackItUp_Logger::log_info( $delete_logname, __METHOD__, 'From:' . $folder_path );
			WPBackItUp_Logger::log_info( $delete_logname, __METHOD__, 'To:' . $dlt_path );

			if ( ! class_exists( 'WPBackItUp_FileSystem' ) ) {
				include_once 'class-filesystem.php';
			}
			// Mark the folder deleted so cleanup will handle it.
			$file_system = new WPBackItUp_FileSystem( $delete_logname );
			if ( ! $file_system->rename_file( $real, $dlt_path ) ) {
				WPBackItUp_Logger::log_error( $delete_logname, __METHOD__, 'Folder was not renamed; job left as it was' );
				exit( 'Backup NOT deleted' );
			}
		} else {
			WPBackItUp_Logger::log_info( $delete_logname, __METHOD__, 'No backup folder for this job (no archives); the job is marked deleted' );
		}

		$job->setStatus( WPBackItUp_Job::DELETED );
		exit( 'deleted successfully' );
	}

	function admin_download_backup(){
		if (! self::is_authorized()) exit('Access denied.');

		include_once( WPBACKITUP__PLUGIN_PATH.'/lib/includes/handler_download.php' );
	}

    /**
     * Process update page form submissions and validate license key
     *
     */
//    public  function _admin_options_update() {
//        // Verify submission for processing using wp_nonce
//        if( wp_verify_nonce( $_REQUEST['_wpnonce'], "{$this->namespace}-update-options" ) ) {
//
//            /**
//             * Loop through each POSTed value and sanitize it to protect against malicious code. Please
//             * note that rich text (or full HTML fields) should not be processed by this function and
//             * dealt with directly.
//             */
//
//	        $debug_logname='wpb_debug';
//	        WPBackItUp_Logger::log_info($debug_logname,__METHOD__, 'Posted Fields');
//	        WPBackItUp_Logger::log($debug_logname, $_POST['data']); //License will not be in this array
//
//	        $wpbackitup_license = new WPBackItUp_License();
//            foreach( $_POST['data'] as $key => $val ) {
//            	error_log('here'. $val);
//
//                $posted_value = $this->_sanitize($val);
//                //If license updated then validate
//                if (!empty($key) && $key=='license_key') {
//	                WPBackItUp_Logger::log_info($debug_logname,__METHOD__, 'License Posted:' .$posted_value);
//	                $wpbackitup_license->update_license_options($posted_value);
//                }
//                else {
//                    $data[$key] =$posted_value;
//                }
//            }
//
//            //Could have just been a license update
//            if(!empty($data)) {
//
//                // Update the options value with the data submitted
//                foreach( $data as $key => $val ) {
//                    $this->set_option($key, $val);
//	                WPBackItUp_Logger::log_info($debug_logname,__METHOD__, 'Updated Option: ' .$key .':' .$val);
//                }
//            }
//
//            // Redirect back to the options page with the message flag to show the saved message
//            wp_safe_redirect( $_REQUEST['_wp_http_referer'] . '&update=1' );
//            exit;
//        }
//    }


    /***
     * Get all settings value
     */
    public function ajax_backup_get_settings(){
        // Check permissions
        if (! self::is_authorized()) exit('Access denied.');

		// Verify nonce for CSRF protection (S-8).
		check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );

        $settings = array(
            'logging' => $this->get_option('logging'),
            'notification_email' => $this->get_option('notification_email'),
            'backup_retained_number' => $this->get_option('backup_retained_number'),
            'delete_all' => $this->get_option('delete_all'),
            'safe_sync' => $this->get_option('safe_sync'),
            'beta_updates' => $this->get_option('beta_updates'),
            'rversion_compare' => $this->get_option('rversion_compare'),
            'backup_dbtables_batch_size'=> $this->get_option('backup_dbtables_batch_size', WPBACKITUP__DATABASE_BATCH_SIZE),
            'backup_sql_merge_batch_size' => $this->get_option('backup_sql_merge_batch_size', WPBACKITUP__SQL_MERGE_BATCH_SIZE),
            'backup_sql_batch_size' => $this->get_option('backup_sql_batch_size', WPBACKITUP__SQL_BATCH_SIZE),
            'backup_plugins_batch_size'=> $this->get_option('backup_plugins_batch_size', WPBACKITUP__PLUGINS_BATCH_SIZE),
            'backup_themes_batch_size'=> $this->get_option('backup_themes_batch_size', WPBACKITUP__THEMES_BATCH_SIZE),
            'backup_uploads_batch_size'=> $this->get_option('backup_uploads_batch_size', WPBACKITUP__UPLOADS_BATCH_SIZE),
            'backup_others_batch_size'=> $this->get_option('backup_others_batch_size', WPBACKITUP__OTHERS_BATCH_SIZE),
            'backup_zip_max_size'=> $this->get_option('backup_zip_max_size', WPBACKITUP__ZIP_MAX_FILE_SIZE),
            'backup_max_timeout'=> $this->get_option('backup_max_timeout', WPBACKITUP__TASK_TIMEOUT_SECONDS),
            'backup_plugins_filter'=> $this->get_option('backup_plugins_filter'),
            'backup_themes_filter' => $this->get_option('backup_themes_filter'),
            'backup_uploads_filter' => $this->get_option('backup_uploads_filter'),
            'backup_others_filter' => $this->get_option('backup_others_filter'),
            'backup_dbtables_filter_list'=> $this->get_option('backup_dbtables_filter_list'),
            'backup_dbtables_filterable' => $this->backup_dbtables_filterable(),
            'support_email' => $this->get_option('support_email'),
            'single_file_backupset'=> $this->get_option('single_file_backupset'),
            'single_file_db'=> $this->get_option('single_file_db'),
            'remove_supporting_zip_files'=> $this->get_option('remove_supporting_zip_files'),
            'event_logging_enabled'=> $this->get_option('event_logging_enabled', '1'),
            'event_stats'=> $this->get_option('event_logging_enabled', '1') === '1'
                ? WPBackItUp_Event_Database::get_event_stats()
                : array('total_events' => 0, 'updates_applied' => 0, 'content_changes' => 0, 'security_events' => 0, 'settings_changes' => 0, 'pending_updates' => 0),
        );

        wp_send_json_success($settings);
    }

    /**
     * Set all settings
     */
    public function ajax_backup_set_settings(){
        // Check permissions
        if (! self::is_authorized()) exit('Access denied.');
        
        check_ajax_referer( 'wpbackitup-core-ajax-nonce', 'security' );

		$debug_logname = 'wpb_debug';

		if ( ! isset( $_POST['data'] ) || ! is_array( $_POST['data'] ) ) {
			wp_send_json_error( array( 'data' => __( 'No settings were sent.', 'wp-backitup' ) ) );
		}

		$data     = array();
		$errors   = array();
		$rejected = array();
		/**
		 * Keep only the Settings page's own fields (S-2), and sanitize each value. Rich text
		 * (or full HTML fields) should not be processed by this function and dealt with directly.
		 */
		foreach ( $_POST['data'] as $key => $val ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- keys allowlisted; each value sanitized by _sanitize() below (unchanged, so saved values are unchanged).
			if ( ! in_array( $key, self::SETTINGS_KEYS, true ) ) {
				$rejected[] = sanitize_key( $key );
				continue;
			}
			$data[ $key ] = $this->_sanitize( $val );
		}
		// Field names only: a rejected field's value is never logged.
		WPBackItUp_Logger::log_info( $debug_logname, __METHOD__, 'Posted fields: ' . implode( ',', array_keys( $data ) ) );
		if ( $rejected ) {
			WPBackItUp_Logger::log_warning( $debug_logname, __METHOD__, 'Ignored fields (not settings): ' . implode( ',', $rejected ) );
		}

        //** VALIDATE notification_email **//
        if(!empty($data['notification_email'])){
            $notification_emails = explode(",",$data['notification_email']);
            $is_all_email_valid = true;
            foreach ($notification_emails as $email) {
                $is_all_email_valid = $is_all_email_valid && is_email($email);
            }

            if(!$is_all_email_valid){
                $data['notification_email'] = $this->defaults['notification_email'];
				$errors['notification_email'] = __( 'Please enter valid email', 'wp-backitup' );
                wp_send_json_error($errors);
            }
        }


		// VALIDATE backup_retained_number: a whole number of 1 or more (F6, 037). The retention purge
		// keeps this many backups, so 0, negatives and fractions are refused.
		$retained = isset( $data['backup_retained_number'] ) ? trim( (string) $data['backup_retained_number'] ) : '';
		if ( ! self::is_valid_retained_number( $retained ) ) {
			$errors['backup_retained_number'] = __( 'Please enter a whole number of 1 or more.', 'wp-backitup' );
			wp_send_json_error( $errors );
		}
		$data['backup_retained_number'] = (string) (int) $retained;


        //** VALIDATE backup_plugins_filter **//
        if(empty($data['backup_plugins_filter'])) {
            $data['backup_plugins_filter'] = $this->defaults['backup_plugins_filter'];
        }

        //** VALIDATE backup_themes_filter **//
        if(empty($data['backup_themes_filter'])){
            $data['backup_themes_filter'] = $this->defaults['backup_themes_filter'];
        }

        //** VALIDATE backup_uploads_filter **//
        if(empty($data['backup_uploads_filter'])){
            $data['backup_uploads_filter'] = $this->defaults['backup_uploads_filter'];
        }

        //** VALIDATE backup_others_filter **//
        if(empty($data['backup_others_filter'])){
            $data['backup_others_filter'] = $this->defaults['backup_others_filter'];
        }

        //** VALIDATE db_table_filter **//
        if(empty($data['backup_dbtables_filter_list'])){
            $data['backup_dbtables_filter_list'] = $this->defaults['backup_dbtables_filter_list'];
        }

        //** VALIDATE backup_dbtables_batch_size **//
        if(empty($data['backup_dbtables_batch_size']) || !is_numeric($data['backup_dbtables_batch_size']))
        {
            $data['backup_dbtables_batch_size'] = $this->defaults['backup_dbtables_batch_size'];
			$errors['backup_dbtables_batch_size'] = __( 'Please enter a number', 'wp-backitup' );
            wp_send_json_error($errors);
        }

        //** Validate backup_sql_merge_batch_size *//
        if(empty($data['backup_sql_merge_batch_size']) || !is_numeric($data['backup_sql_merge_batch_size']))
        {
            $data['backup_sql_merge_batch_size'] = $this->defaults['backup_sql_merge_batch_size'];
			$errors['backup_sql_merge_batch_size'] = __( 'Please enter a number', 'wp-backitup' );
            wp_send_json_error($errors);
        }

        //** Validate backup_sql_batch_size *//
        if(empty($data['backup_sql_batch_size']) || !is_numeric($data['backup_sql_batch_size']))
        {
            $data['backup_sql_batch_size'] = $this->defaults['backup_sql_batch_size'];
			$errors['backup_sql_batch_size'] = __( 'Please enter a number', 'wp-backitup' );
            wp_send_json_error($errors);
        }

        //** VALIDATE backup_plugins_batch_size **//
        if(empty($data['backup_plugins_batch_size']) || !is_numeric($data['backup_plugins_batch_size']))
        {
            $data['backup_plugins_batch_size'] = $this->defaults['backup_plugins_batch_size'];
			$errors['backup_plugins_batch_size'] = __( 'Please enter a number', 'wp-backitup' );
            wp_send_json_error($errors);
        }

        //** VALIDATE backup_themes_batch_size **//
        if(empty($data['backup_themes_batch_size']) || !is_numeric($data['backup_themes_batch_size']))
        {
            $data['backup_themes_batch_size'] = $this->defaults['backup_themes_batch_size'];
			$errors['backup_themes_batch_size'] = __( 'Please enter a number', 'wp-backitup' );
            wp_send_json_error($errors);
        }

        //** VALIDATE backup_uploads_batch_size **//
        if(empty($data['backup_uploads_batch_size']) || !is_numeric($data['backup_uploads_batch_size']))
        {
            $data['backup_uploads_batch_size'] = $this->defaults['backup_uploads_batch_size'];
			$errors['backup_uploads_batch_size'] = __( 'Please enter a number', 'wp-backitup' );
            wp_send_json_error($errors);
        }

        //** VALIDATE backup_others_batch_size **//
        if(empty($data['backup_others_batch_size']) || !is_numeric($data['backup_others_batch_size']))
        {
            $data['backup_others_batch_size'] = $this->defaults['backup_others_batch_size'];
			$errors['backup_others_batch_size'] = __( 'Please enter a number', 'wp-backitup' );
            wp_send_json_error($errors);
        }

        //** VALIDATE backup_dbtables_filter_list **//
        if(empty($data['backup_dbtables_filter_list']))
        {
            $data['backup_dbtables_filter_list'] = $this->defaults['backup_dbtables_filter_list'];
        }

        //** VALIDATE zip max size **//
        if(empty($data['backup_zip_max_size']))
        {
            $data['backup_zip_max_size'] = $this->defaults['backup_zip_max_size'];
        }

        //** VALIDATE max timeout **//
        if(empty($data['backup_max_timeout']))
        {
            $data['backup_max_timeout'] = $this->defaults['backup_max_timeout'];
        }

        //** VALIDATE logging setting **//
        $data['logging'] = $data['logging'] === 'true'? 1: 0;

        //** VALIDATE single file db **//
        $data['single_file_db'] = $data['single_file_db'] === 'true' ? 1: 0;

        //** VALIDATE single file backupset **//
        $data['single_file_backupset'] = $data['single_file_backupset'] === 'true' ? 1: 0;

        //** VALIDATE remove_supporting_zip_files **//
        $data['remove_supporting_zip_files'] = $data['remove_supporting_zip_files'] === 'true' ? 1: 0;

        //** VALIDATE rversion_compare **//
        $data['rversion_compare'] = $data['rversion_compare'] === 'true' ? 1: 0;

        //** VALIDATE delete_all  on uninstall **//
        $data['delete_all'] = $data['delete_all'] === 'true' ? 1: 0;

        //** Safe Sync ON/OFF **//
        $data['safe_sync'] = $data['safe_sync'] === 'true' ? 1: 0;

	    //** Beta Updates ON/OFF **//
	    $data['beta_updates'] = $data['beta_updates'] === 'true' ? 1: 0;

	    //** Event Logging ON/OFF (v2.1.0) **//
	    $data['event_logging_enabled'] = $data['event_logging_enabled'] === 'true' ? 1: 0;

        // Update the options value with the data submitted
        foreach( $data as $key => $val ) {
            $this->set_option($key, $val);
			// The name only for keys on the redact list (contact emails, IR-04 9.5).
			WPBackItUp_Logger::log_info( $debug_logname, __METHOD__, 'Updated Option: ' . $key . ( WPBackItUp_Logger::is_redacted_key( $key ) ? '' : ':' . $val ) );
        }

        wp_send_json_success();

    }

	/**
	 * Send support request Schedule
	 *
	 */
	public  function _admin_send_support_request() {
        global $wpdb;
		// Verify submission for processing using wp_nonce

		// IR-14: read the referer, nonce, email and ticket ID once, unslashed and sanitized.
		$referer           = isset( $_REQUEST['_wp_http_referer'] ) && is_string( $_REQUEST['_wp_http_referer'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wp_http_referer'] ) ) : '';
		$url               = str_replace( '&s=1', '', '' !== $referer ? $referer : admin_url( 'admin.php?page=wp-backitup-support' ) );
		$nonce             = isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		$support_email     = isset( $_POST['support_email'] ) && is_string( $_POST['support_email'] ) ? sanitize_text_field( wp_unslash( $_POST['support_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below before use.
		$support_ticket_id = isset( $_POST['support_ticket_id'] ) && is_string( $_POST['support_ticket_id'] ) ? sanitize_text_field( wp_unslash( $_POST['support_ticket_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below before use.
		$support_logname='debug_support';
		WPBackItUp_Logger::log_sysinfo($support_logname);
		WPBackItUp_Logger::log_info($support_logname,__METHOD__, 'Send Support Request');

		$error=false;
		if ( wp_verify_nonce( $nonce, "{$this->namespace}-support-form" ) ) {

			WPBackItUp_Logger::log_info($support_logname,__METHOD__, 'Send support request');
			// Do not log the request: it contains the nonce.

			// Save the form's own fields in transients (shown again if there is an error).
			$support_fields = array( 'support_email', 'support_ticket_id', 'support_body' );
			foreach ( $support_fields as $field ) {
				if ( isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ) {
					$value = 'support_body' === $field ? sanitize_textarea_field( wp_unslash( $_POST[ $field ] ) ) : sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
					set_transient( $field, $value, 60 );
				}
			}

			//validate form fields
			if ( '' === $support_email || ! is_email( $support_email ) ) {
				$error=true;
				set_transient( 'error-support-email', __( 'Please enter a valid email', 'wp-backitup' ), 60 );
			} else {
				// Saved only once it is a valid email (IR-14).
				$this->set_support_email( $support_email );
			}


			if ( '' === $support_ticket_id ) {
				$error = true;
				set_transient( 'error-support-ticket', __( 'Please enter your support ticket id', 'wp-backitup' ), 60 );
			} elseif ( ! is_numeric( $support_ticket_id ) ) {
				$error = true;
				set_transient( 'error-support-ticket', __( 'Please only enter numbers in this field', 'wp-backitup' ), 60 );
			}

//			if(empty($_POST['support_subject']))
//			{
//				$error=true;
			// set_transient('error-support-subject', __( 'Please enter a short description of your problem', 'wp-backitup' ), 60);
//			}

//			if(empty($_POST['support_body']))
//			{
//				$error=true;
			// set_transient('error-support-body', __( 'Please enter your problem description', 'wp-backitup' ), 60);
//			}

			$include_logs=true; //always send logs
//			if(!empty($_POST['support_include_logs']))
//			{
//				$include_logs=true;
//			}

			//Send if no errors
			if (!$error){

				if( !class_exists( 'WPBackItUp_Zip' ) ) {
					include_once 'class-zip.php';
				}

				if( !class_exists( 'WPBackItUp_Utility' ) ) {
					include_once 'class-utility.php';
				}

				if ( ! class_exists( 'WPBackItUp_FileSystem' ) ) {
					include_once 'class-filesystem.php';
				}

				$premium_installed=false;
                if( class_exists('WPBackitup_Premium') ) {
	                $premium_installed=true;
                }

				$support_request_id=current_time('timestamp');
				$logs_attachment = array(); //default to no logs
				if ($include_logs){
					$logs_path = WPBACKITUP__PLUGIN_PATH .'logs';

					// Recent plugin logs only, plus a debug.log tail inside the zip; no copy in logs/ (LH-3, F2-2).
					// The random suffix makes the archive name unguessable (F2-1).
					$zip_file_path = $logs_path . '/logs_' . $support_request_id . '_' . wp_generate_password( 16, false, false ) . '.zip';
					$zip = new WPBackItUp_Zip($support_logname,$zip_file_path);
					$zip->zip_log_files_filtered( self::support_log_files( $logs_path ), $support_request_id );

					$debuglog_bytes = self::support_debuglog_bytes( isset( $_POST['support_debuglog'] ) ? wp_unslash( $_POST['support_debuglog'] ) : null ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; value checked against an allowlist.
					WPBackItUp_Logger::log_info( $support_logname, __METHOD__, 'debug.log tail bytes: ' . $debuglog_bytes );
					if ( $debuglog_bytes > 0 ) {
						$tail = WPBackItUp_FileSystem::read_file_tail( WPBACKITUP__CONTENT_PATH . '/debug.log', $debuglog_bytes );
						if ( '' !== $tail ) {
							$zip->add_from_string( $support_request_id . '/wpdebug.log', $tail );
						}
					}
					$zip->close();

					$logs_attachment = array( $zip_file_path  );

				}

				//Get registration name
				$utility = new WPBackItUp_Utility($support_logname);
                $support_to_address = WPBACKITUP__SUPPORT_EMAIL;

                $wpbackitup_license = new WPBackItUp_License();
				$from_name=$wpbackitup_license->get_customer_name();
				$support_subject    = '[#' . trim( $support_ticket_id ) . ']';

				$site_info  = 'Customer email: ' . esc_html( $support_email ) . '<br/>'; // Also the Reply-To: the email is sent from the site's own sender (101).
				$site_info .= 'WordPress Site: <a href="' . home_url() . '" target="_blank">' . home_url() . '</a><br/>';
				$site_info .="WordPress Version: " . get_bloginfo( 'version') .' <br />';
                $site_info .="PHP Version: " . phpversion() .' <br />';
                $site_info .="MySQL Version: " . $wpdb->db_version() .' <br />';
				$site_info .="WPBackItUp License Type: " . $wpbackitup_license->get_license_type_description() .' <br />';
				$site_info .="WPBackItUp Version: " . $this->version .' <br />';

				if ($premium_installed) {
					$site_info .="Premium Installed: yes  <br />";
	                if(defined('WPBACKITUP_PREMIUM__VERSION')){
	                    $site_info .= "WPBackItUp Premium Version: " . WPBACKITUP_PREMIUM__VERSION . '<br />';
	                }
				}

				// The admin's message is plain text (S-5); send_email_v2() converts its line breaks.
				$customer_comments = isset( $_POST['support_body'] ) && is_string( $_POST['support_body'] ) ? esc_html( sanitize_textarea_field( wp_unslash( $_POST['support_body'] ) ) ) : '';
				$support_body      = $site_info . '<br/><br/><b>Customer Comments:</b><br/><br/>' . $customer_comments;

				// No From address: WordPress's own sender. Reply-To is the customer (101).
				if ( $utility->send_email_v2( $support_to_address, $support_subject, $support_body, $logs_attachment, $from_name, null, $support_email ) ) {
	                // get rid of the transients
					foreach ( $support_fields as $field ) {
						delete_transient( $field );
					}

					//send safe logs
					do_action('wpbackitup-premium_upload_logs_files');

					wp_safe_redirect($url . '&s=1');
                } else{

	                //send safe logs
	                do_action('wpbackitup-premium_upload_logs_files');

	                wp_safe_redirect($url . '&s=2');
                }

				exit;
			}
		}

		wp_safe_redirect($url);
		exit;

	}

    /**
     * Process registration page form submissions
     *
     */
    public  function _admin_register() {

        $registration_logname='debug_registration';
        WPBackItUp_Logger::log_info($registration_logname,__METHOD__, 'Register WPBackItUp');
		// Do not log the request: it contains the nonce and the license key.

        //First lets check the license
		// Q-6: each field may be absent; read with isset, unslash and sanitize.
		$license_key = self::posted_text( 'license_key' );
		$product_id  = self::posted_text( 'product_id' );

        $wpbackitup_license = new WPBackItUp_License();

        //activate the license if entered
        WPBackItUp_Logger::log_info($registration_logname,__METHOD__, 'Activate License');
        $wpbackitup_license->update_license_options($license_key,$product_id);

        //CE users only
        if ('-1' == $wpbackitup_license->get_license_type()) {

            WPBackItUp_Logger::log_info($registration_logname,__METHOD__, 'Register WPBackItUp LITE');

			$license_email = self::posted_text( 'license_email' );
            if ( ! empty( $license_email ) && filter_var( $license_email, FILTER_VALIDATE_EMAIL ) ) {
				$urlparts = wp_parse_url( site_url() );
                $domain   = $urlparts['host'];

				$license_name = self::posted_text( 'license_name' );

                //save options to DB
                $this->set_option( 'license_customer_email', $license_email );
                if ( ! empty( $license_name ) ) {
                    $this->set_option( 'license_customer_name', $license_name );
                }

                $form_data = array(
                    'email'     => $license_email,
                    'site'      => $domain,
                    'name'      => $license_name,
                    'time_zone' => get_option( 'timezone_string' ),
                );


                $registration_response = $wpbackitup_license->register_ce($form_data);
				if ( false === $registration_response ) {
					// No plain-HTTP retry (N10).
					WPBackItUp_Logger::log_error( $registration_logname, __METHOD__, 'Unable to register (HTTPS)' );
				}
            }
        }

        // Redirect back to the options page with the message flag to show the saved message
		$referer = wp_get_referer(); // IR-14.
		wp_safe_redirect( ( false !== $referer ? $referer : admin_url( 'admin.php?page=wp-backitup' ) ) . '&update=1' );
        exit;

    }


	/**
	 * Hook into plugin_action_links filter
	 *
	 * @param object $links An array of the links to show, this will be the modified variable
	 * @param string $file  The name of the file being processed in the filter
	 *
	 * @return object
	 */
    public  function plugin_action_links( $links, $file ) {

        // Add links to plugin
        if ( $file == plugin_basename( WPBACKITUP__PLUGIN_PATH . '/wp-backitup.php' ) ) {
            $settings_link = '<a href="' . esc_url( self::get_settings_page_url() ) . '">'.esc_html__( 'Settings' , 'wp-backitup').'</a>';
            array_unshift($links, $settings_link);
        }

        return $links;
    }

    /**
     * @deprecated From version 1.14.8
     */
    public function notification_email(){
      return $this->get('notification_email');
    }

    public function cleanup_lastrun_date(){
        return $this->get('cleanup_lastrun_date');
    }

    public function backup_dbtables_batch_size(){
        return $this->get('backup_dbtables_batch_size');
    }

    public function backup_sql_merge_batch_size(){
        return $this->get('backup_sql_merge_batch_size');
    }

    public function backup_sql_batch_size(){
        return $this->get('backup_sql_batch_size');
    }

	public function backup_plugins_batch_size(){
		return $this->get('backup_plugins_batch_size');
	}
    public function backup_themes_batch_size(){
        return $this->get('backup_themes_batch_size');
    }
    public function backup_uploads_batch_size(){
        return $this->get('backup_uploads_batch_size');
    }
    public function backup_others_batch_size(){
        return $this->get('backup_others_batch_size');
    }

    public function backup_plugins_filter(){
        return $this->get('backup_plugins_filter');
    }
    public function backup_themes_filter(){
        return $this->get('backup_themes_filter');
    }
    public function backup_uploads_filter(){
        return $this->get('backup_uploads_filter');
    }
    public function backup_others_filter(){
        return $this->get('backup_others_filter');
    }

    public function backup_dbtables_filter_list(){
        return $this->get('backup_dbtables_filter_list');
    }


    /**
    * Getter - Database tables filterable list
    */
    public function backup_dbtables_filterable(){
        if( !class_exists( 'WPBackItUp_DataAccess' ) ) {
            include_once 'class-database.php';
        }

        $db = new WPBackItUp_DataAccess();
        $all_tables_name = $db->get_tables();

        //remove the wordpress tables
        $wp_tables_name = $db->get_wp_tables();
        $table_list = array_diff($all_tables_name,$wp_tables_name);

        //remove the job tables from the list
        $job_tables_name = WPBackItUp_DataAccess::get_jobs_tables();
        $table_list = array_diff($table_list,$job_tables_name);

        return $table_list;

    }


	/**
	 * Whether a backup retention value is a whole number of 1 or more (F6, 037).
	 *
	 * @param mixed $value Posted or stored value.
	 * @return bool
	 */
	public static function is_valid_retained_number( $value ) {
		if ( is_int( $value ) ) {
			return $value >= 1;
		}
		return is_string( $value ) && '' !== $value && ctype_digit( $value ) && (int) $value >= 1;
	}

    /**
    * Getter - backup retained number - derived property
    */
    public function backup_retained_number(){
        if (empty($this->backup_retained_number)) {
            $this->backup_retained_number = $this->get_option('backup_retained_number');

			// A stored value that isn't a whole number of 1 or more (saved before 2.2.0 validated it)
			// falls back to the default below, so the purge never keeps fewer than one backup (F6, 037).
			$stored                       = is_string( $this->backup_retained_number ) ? trim( $this->backup_retained_number ) : $this->backup_retained_number;
			$this->backup_retained_number = self::is_valid_retained_number( $stored ) ? (int) $stored : null;

            //If not set then use the defaults
            if (empty($this->backup_retained_number)) {
            	$wpbackitup_license = new WPBackItUp_License();

                switch ($wpbackitup_license->get_license_type()) {
	                case -1: //CE
		                $this->backup_retained_number=1;
		                break;
                	case 0: //Lite
                        $this->backup_retained_number=1;
                        break;
                    case 1: //Personal
                        $this->backup_retained_number=3;
                        break;

                    case 2: //Business
                        $this->backup_retained_number=3;
                        break;

                    case 3: //Pro
                        $this->backup_retained_number=3;
                        break;
                }

                $this->set_option('backup_retained_number',$this->backup_retained_number);
            }

        }

        return $this->backup_retained_number;

    }

    function backup_count(){
       return $this->get('backup_count');
    }

    function successful_backup_count(){
        return $this->get('successful_backup_count');
    }

    function restore_count(){
        return $this->get('restore_count');
    }

    function successful_restore_count(){
        return $this->get('successful_restore_count');
    }

    /**
     * @deprecated From version 1.14.8
     */
	public function support_email(){
		return $this->get('support_email');
	}

    //getter
    public function single_file_backupset(){
        return (bool) $this->get_option('single_file_backupset');
    }

	//getter
	public function is_remove_supporting_zip_files(){
		return (bool) $this->get_option('remove_supporting_zip_files');
	}

    //setter
    public function set_single_file_backupset($value){
	    if (true===$value) $value=1;
	    if (false===$value) $value=0;
	    if (1 !== $value && 0 !== $value)  $value=0; //default to off if invalid value

        $this->set('single_file_backupset', $value);
    }

	//setter
	public function set_remove_supporting_zip_files($value){
		if (true===$value) $value=1;
		if (false===$value) $value=0;
		if (1 !== $value && 0 !== $value)  $value=0; //default to off if invalid value

		$this->set('remove_supporting_zip_files', $value);
	}


	//getter
	public function single_file_db(){
		return (bool) $this->get_option('single_file_db');
	}

	//setter
	public function set_single_file_db($value){
		if (true===$value) $value=1;
		if (false===$value) $value=0;
		if (1 !== $value && 0 !== $value)  $value=0; //default to off if invalid value

		$this->set('single_file_db', $value);
	}

	//getter
	public function encrypt_files(){

		return $this->get_option('encrypt_files') == 1 ? true: false;
	}

	//setter
	public function set_encrypt_files($value){
		if (true===$value) $value=1;
		if (false===$value) $value=0;
		if (1 !== $value && 0 !== $value)  $value=0; //default to off if invalid value

		$this->set('encrypt_files', $value);
	}


	/**
	 * Formatted Version getter
	 *
	 * @return string
	 */
	public function formatted_version(){

		return rtrim ($this->version,'.0');
	}

	/**
	 * Getter - Max Zip Size
	 */
	public function max_zip_size(){
		return $this->get('backup_zip_max_size');
	}

	//setter
	public function set_max_zip_size($value){

		$this->set('backup_zip_max_size', $value);
	}

    /**
     * Getter - Max timeout
     */
    public function max_timeout(){
        return $this->get('backup_max_timeout');
    }

    //setter
    public function set_max_timeout($value){

        $this->set('backup_max_timeout', $value);
    }


    //getter
    public function rversion_compare(){
        return (bool) $this->get('rversion_compare');
    }

    //setter
    public function set_rversion_compare($value){
        $this->set('rversion_compare', $value);
    }

    public function get_backup_list(){

        // get retention number set
        $number_retained_archives = $this->backup_retained_number();

        //Make sure backup folder exists
        $backup_dir = WPBACKITUP__CONTENT_PATH . '/' . WPBACKITUP__BACKUP_FOLDER;

        //Create the backup list
        $folder_list = glob($backup_dir . "/*",GLOB_ONLYDIR);
        $backup_list=array();
        $i=0;
        if (is_array($folder_list) && count($folder_list)>0) {
            foreach($folder_list as $folder) {
                $backup_name = basename($folder);
                $backup_prefix = substr($backup_name,0,4);

                //Dont include incomplete backups or deleted folders
                if (    $backup_prefix!='TMP_' &&
                        $backup_prefix!='DLT_' ) {

                    $i++;

                    $logs = glob($folder . "/*.log");
                    $log_exists=false;
                    if (is_array($logs) && count($logs)>0){
                        $log_exists=true;
                    }

                    //Only get the files with the backup prefix.
                    $zip_files = glob($folder . "/" .$backup_name ."*.zip");

                    array_push($backup_list,
                        array(
                            "backup_name" => $backup_name,
                            "log_exists"=>$log_exists,
                            "date_time" => filectime($folder),
                            "zip_files"=>$zip_files,
                        ));

                }
            }

            return array_reverse($backup_list);
        }

        return false;
    }

    /**---------- END GETTERS --------------- **/

    /**---------- SETTERS --------------- **/

	/**
	 * Store the logging setting as 1/0, as the Settings page does (IR-05).
	 *
	 * @param mixed $value Truthy or 'true' turns logging on.
	 */
	public function set_logging( $value ) {
		$this->set( 'logging', ( 'false' !== $value && $value ) ? 1 : 0 );
	}

    function set_backup_count($value){
        $this->set('backup_count', $value);
    }

    function set_successful_backup_count($value){
        $this->set('successful_backup_count', $value);
    }

    function set_restore_count($value){
        $this->set('restore_count', $value);
    }

    function set_successful_restore_count($value){
        $this->set('successful_restore_count', $value);
    }

    public function set_backup_lastrun_date($value){
        $this->set('backup_lastrun_date', $value);
    }

    public function set_cleanup_lastrun_date($value){
        $this->set('cleanup_lastrun_date', $value);
    }

    public function set_backup_dbtables_batch_size($value){
        $this->set('backup_dbtables_batch_size', $value);
    }

	public function set_backup_plugins_batch_size($value){
		$this->set('backup_plugins_batch_size', $value);
	}

    public function set_backup_themes_batch_size($value){
        $this->set('backup_themes_batch_size', $value);
    }

    public function set_backup_uploads_batch_size($value){
        $this->set('backup_uploads_batch_size', $value);
    }

    public function set_backup_others_batch_size($value){
        $this->set('backup_others_batch_size', $value);
    }

	function set_support_email($value){
		$this->set('support_email', $value);
	}

    public function set_delete_all($value){

        $this->set('delete_all', $value);
    }

    public function set_backup_plugins_filter($value){
        $this->set('backup_plugins_filter', $value);
    }
    public function set_backup_themes_filter($value){
        $this->set('backup_themes_filter', $value);
    }
    public function set_backup_uploads_filter($value){
        $this->set('backup_uploads_filter',$value);
    }
    public function set_backup_others_filter($value){
        $this->set('backup_others_filter',$value);
    }

    public function set_backup_dbtables_filter_list($value){
        $this->set('backup_dbtables_filter_list',$value);
    }

    /**---------- END SETTERS --------------- **/

	/**
	 * Generic Getter
	 */
	public  function get($property) {

		//fetch from options
		$property_value = $this->get_option($property);

		//If empty return default
		if (empty($property_value)) {
			$property_value=$this->defaults[$property];
		}

		return $property_value;

	}

    /**
     * Retrieve the stored plugin option or the default if no user specified value is defined
     *
     * @param string $option_name
     *
     * @uses get_option()
     *
     * @return mixed Returns the option value or false(boolean) if the option is not found
     */
    public function get_option( $option_name ) {

    	return WPBackItUp_Utility::get_option($option_name,$this->defaults[$option_name]);
    }



	/**
	 * Generic Setter
     *
     * @param $property
     * @param $value
     *
	 */
	private  function set($property,$value) {
		$this->set_option($property, $value);
	}

	/**
	 * Set option using WPBAckItUp Prefix
	 *
	 * @param $option_name
	 * @param $value
	 *
	 * @return mixed
	 */
	public function set_option($option_name, $value) {
	    return WPBackItUp_Utility::set_option($option_name,$value);
    }

    public function increment_backup_count(){
        $backup_count = $this->backup_count();
        $backup_count=$backup_count+1;
        $this->set_backup_count($backup_count);
    }

    public function increment_successful_backup_count(){
        $successful_backup_count = $this->successful_backup_count();
        $successful_backup_count=$successful_backup_count+1;
        $this->set_successful_backup_count($successful_backup_count);
    }

    public function increment_restore_count(){
        $restore_count = $this->restore_count();
        $restore_count = $restore_count+1;
        $this->set_restore_count($restore_count);
    }

    public function increment_successful_restore_count(){
        $successful_restore_count = $this->successful_restore_count();
        $successful_restore_count=$successful_restore_count+1;
        $this->set_successful_restore_count($successful_restore_count);
    }

     /**
     * Sanitize data
     *
     * @param mixed $str The data to be sanitized
     *
     * @uses wp_kses()
     *
     * @return mixed The sanitized version of the data
     */
    private function _sanitize( $str ) {
        if ( !function_exists( 'wp_kses' ) ) {
            include_once ABSPATH . 'wp-includes/kses.php';
        }
        global $allowedposttags;
        global $allowedprotocols;

        if ( is_string( $str ) ) {
            $str = wp_kses( $str, $allowedposttags, $allowedprotocols );
        } elseif( is_array( $str ) ) {
            $arr = array();
            foreach( (array) $str as $key => $val ) {
                $arr[$key] = $this->_sanitize( $val );
            }
            $str = $arr;
        }

        return $str;
    }


    /**STATIC FUNCTIONS**/

    /**
     * Create unique backup name based on user preferences &job ID
     *
     * @param $job_id
     *
     * @return string
     */
    public static function create_backup_job_name($job_id){

        $url = home_url();//fetch home URL -  "test-f�r-achtsamkeit.com"
        $url = remove_accents($url);//convert accented characters to ascii equivalent
        $url = str_replace('http://','',$url);//get rid of protocol
        $url = str_replace('https://','',$url);//get rid of protocol
        $url = str_replace('/','-',$url);//replace / with -

        $backup_job_name = sanitize_file_name(sprintf('%s_%s',$url,$job_id));

        return $backup_job_name;
    }

	/**
	 * Is $name a safe restore selection?
	 * It must be the exact job name of a completed backup job, a single path
	 * segment with no glob characters, and its folder (resolved the same way
	 * Premium resolves it) must be a direct child of the backup root.
	 *
	 * @param mixed $name Restore selection (job name).
	 * @return bool
	 */
	public static function is_valid_restore_backup_name( $name ) {
		if ( ! is_string( $name ) || basename( $name ) !== $name
			|| 1 !== preg_match( '/^[^\\\\\/\x00-\x1F*?\[\]]+_\d{10,14}$/D', $name ) ) {
			return false;
		}

		$jobs = WPBackItUp_Job::get_jobs_by_job_name( WPBackItUp_Job::BACKUP, $name, array( WPBackItUp_Job::COMPLETE ) );
		if ( false === $jobs ) {
			return false;
		}

		// Same resolution as WPBackItUp_Premium_Restore::__construct(): the folder of a completed
		// job that exists (049, F1), else the unprefixed folder of a pre-2.2.0 upload.
		$folder = WPBACKITUP__BACKUP_PATH . '/' . $name;
		if ( ! file_exists( $folder ) ) {
			$folder = WPBackItUp_Job::find_backup_folder( $name );
		}

		$real_folder = is_string( $folder ) ? realpath( $folder ) : false;
		$real_root   = realpath( WPBACKITUP__BACKUP_PATH );

		return false !== $real_folder && false !== $real_root && dirname( $real_folder ) === $real_root;
	}

	public static function is_authorized(){

		$permission_logname='debug_permissions';
		WPBackItUp_Logger::log_info($permission_logname,__METHOD__, 'Begin');

		WPBackItUp_Logger::log_info($permission_logname,__METHOD__, 'User Permissions: ' .current_user_can( 'manage_options' ));

		if (defined('DOING_CRON')) {
			WPBackItUp_Logger::log_info($permission_logname,__METHOD__, 'Doing CRON Constant: ' . DOING_CRON );
 		} else {
			WPBackItUp_Logger::log_info($permission_logname,__METHOD__, 'DOING_CRON - NOT defined');
		}

		if (defined('XMLRPC_REQUEST')) {
			WPBackItUp_Logger::log_info($permission_logname,__METHOD__, 'XMLRPC_REQUEST Constant: ' .XMLRPC_REQUEST );
		} else {
			WPBackItUp_Logger::log_info($permission_logname,__METHOD__, 'XMLRPC_REQUEST  - NOT defined ');
		}

		//Check User Permissions or CRON
		if (!current_user_can( 'manage_options' )
		    && (!defined('DOING_CRON') || !DOING_CRON)){
			WPBackItUp_Logger::log_info($permission_logname,__METHOD__, 'End - NOT AUTHORIZED');
			return false;
		}

		WPBackItUp_Logger::log_info($permission_logname,__METHOD__, 'End - SUCCESS');
		return true;
	}

    private static function get_settings_page_url( $page = 'config' ) {

        $args = array( 'page' => 'wp-backitup-settings' );
        $url = add_query_arg( $args, admin_url( 'admin.php' ));

        return $url;
    }


    /**
     * Activation action -  will run ONLY on activation
     */
    public static function activate() {
       try{

	       //tells wpbackitup to redirect to getting started
	       set_transient( '_wpbackitup_activation_redirect', true, 30 );

	       //add cron task for every 5 minutes
	       wp_clear_scheduled_hook( 'wpbackitup_queue_scheduled_jobs');
	       if(!wp_next_scheduled( 'wpbackitup_queue_scheduled_jobs' ) ){
		       wp_schedule_event( time()+300, 'every_5_minutes', 'wpbackitup_queue_scheduled_jobs');
	       }

	       require_once( WPBACKITUP__PLUGIN_PATH .'/lib/includes/class-filesystem.php' );
	       $file_system = new WPBackItUp_FileSystem();

	       //Check backup folder folders
	       $backup_dir = WPBACKITUP__CONTENT_PATH . '/' . WPBACKITUP__BACKUP_FOLDER;
	       $file_system->secure_folder( $backup_dir);


           //--Check restore folder folders
           $restore_dir = WPBACKITUP__CONTENT_PATH . '/' . WPBACKITUP__RESTORE_FOLDER;
	       $file_system->secure_folder( $restore_dir);

	       $logs_dir = WPBACKITUP__PLUGIN_PATH .'/logs/';
	       $file_system->secure_folder( $logs_dir);

			//Make sure they exist now
			if( !is_dir($backup_dir) || !is_dir($restore_dir)) {
			   exit ('WPBackItUp was not able to create the required backup and restore folders.');
			}

			// Event System WP-Cron Jobs (v2.1.0)
			// NOTE: Timing is approximate - WP-Cron depends on site traffic, not exact scheduling
			// "Daily at 2am/3am/4am" is aspirational based on typical site patterns

			// Hourly: Aggregate content changes (post/page edits)
			if (!wp_next_scheduled('wpbackitup_aggregate_content_changes')) {
				wp_schedule_event(time(), 'hourly', 'wpbackitup_aggregate_content_changes');
			}

			// Daily: Check for available plugin/theme/core updates
			if (!wp_next_scheduled('wpbackitup_check_updates')) {
				wp_schedule_event(time(), 'daily', 'wpbackitup_check_updates');
			}

			// Daily: Clean up events older than 7 days
			if (!wp_next_scheduled('wpbackitup_cleanup_old_events')) {
				wp_schedule_event(time(), 'daily', 'wpbackitup_cleanup_old_events');
			}

			// Daily: Aggregate security events (failed logins)
			if (!wp_next_scheduled('wpbackitup_aggregate_security')) {
				wp_schedule_event(time(), 'daily', 'wpbackitup_aggregate_security');
			}

       } catch (Exception $e) {
           exit( 'WPBackItUp encountered an error during activation.<br/>' . esc_html( $e->getMessage() ) );
       }
    }



	/**
     * Run update routines when DB or Plugin versions are not current
     *  -- Runs on plugin initialization
     *  -- note admin activation hook does NOT get called on plugin updates
     */
	/**
	 * Plugin logs for a Support request: modified after the 2.2.0 cut-off and in the last 7 days,
	 * newest first, at most 25 MB uncompressed (LH-3).
	 *
	 * @param string $logs_path Logs folder.
	 * @return array Full paths.
	 */
	public static function support_log_files( $logs_path ) {
		$since = max( (int) get_option( 'wp-backitup_logs_cutoff', time() ), time() - 7 * DAY_IN_SECONDS );
		$cap   = 25 * MB_IN_BYTES;
		$files = array();
		foreach ( (array) scandir( $logs_path ) as $file ) {
			$path = $logs_path . DIRECTORY_SEPARATOR . $file;
			if ( ! in_array( pathinfo( $file, PATHINFO_EXTENSION ), array( 'log', 'info', 'debug', 'error' ), true ) || ! is_file( $path ) ) {
				continue;
			}
			$mtime = filemtime( $path );
			if ( false !== $mtime && $mtime >= $since ) {
				$files[ $path ] = $mtime;
			}
		}
		arsort( $files );

		$selected = array();
		$total    = 0;
		foreach ( array_keys( $files ) as $path ) {
			$size = (int) filesize( $path );
			if ( $total + $size > $cap ) {
				continue; // Too big for what is left; smaller, older logs may still fit.
			}
			$total     += $size;
			$selected[] = $path;
		}
		return $selected;
	}

	/**
	 * Size of the debug.log tail for a Support request: one of the form's values, else the default.
	 *
	 * @param mixed $posted Posted support_debuglog value.
	 * @return int Bytes (0 = none).
	 */
	public static function support_debuglog_bytes( $posted ) {
		$allowed = array( 0, 262144, 1048576, 5242880 );
		if ( is_string( $posted ) && ctype_digit( $posted ) && in_array( (int) $posted, $allowed, true ) ) {
			return (int) $posted;
		}
		return (int) WPBACKITUP__SUPPORT_DEBUGLOG_BYTES;
	}

    public static function maybe_update() {

		// Logs written before this version are never sent with a Support request (LH-3). Set once.
		if ( false === get_option( 'wp-backitup_logs_cutoff' ) ) {
			add_option( 'wp-backitup_logs_cutoff', time(), '', false );
		}

		// Logging used to be stored as 'true'/'false' by set_logging() (IR-05): store 1/0.
		$logging = get_option( 'wp-backitup_logging' );
		if ( 'true' === $logging || 'false' === $logging ) {
			update_option( 'wp-backitup_logging', 'true' === $logging ? 1 : 0 );
		}

		// The weekly event had no handler (IR-10): remove it (runs until done).
		if ( wp_next_scheduled( 'wpbackitup_weekly_scheduled_events' ) ) {
			WPBackItUp_Cron::unschedule_events();
		}

		// Usage tracking was removed in 2.2.0: drop its options and cron event (runs until done).
		// Old consent is not kept on purpose: a future Premium feature must ask again.
		if ( false !== get_option( 'wp-backitup_allow_usage_tracking' ) || wp_next_scheduled( 'wpbackitup_daily_scheduled_events' ) ) {
			delete_option( 'wp-backitup_allow_usage_tracking' );
			delete_option( 'wp-backitup_tracking_notice' );
			delete_option( 'wp-backitup_ut_last_send' );
			wp_clear_scheduled_hook( 'wpbackitup_daily_scheduled_events' );
		}

		//if the plugin version is less than current, run the update
        $current_plugin_major_version = get_option( 'wp-backitup_major_version',0 );
        $current_plugin_minor_version = get_option( 'wp-backitup_minor_version',0 );

	    //If current version = 0 then this is an install
	    if ($current_plugin_major_version==0){
		    update_option( 'wp-backitup_new_install', true );
	    }

        $update_plugin=false; //default to false

        //If the major versions are different
        if ( $current_plugin_major_version < WPBACKITUP__MAJOR_VERSION) {
            $update_plugin=true;
        }elseif( ($current_plugin_major_version == WPBACKITUP__MAJOR_VERSION) &&
                 ($current_plugin_minor_version < WPBACKITUP__MINOR_VERSION)) {
                //If MAJOR versions are the same but the MINOR is less
                $update_plugin=true;
        }

        //run the plugin update for major + minor release updates
        if ($update_plugin) {
            update_option( 'wp-backitup_logging',1 );

            require_once( WPBACKITUP__PLUGIN_PATH .'/lib/includes/update_plugin.php' );
            wpbackitup_update_plugin();

            //turn off again
            update_option( 'wp-backitup_logging',0 );
		}

		//if the DB version is less than current, run the update
        $current_database_version = get_option( 'wp-backitup_db_version',0 );
		if ($current_database_version < self::DB_VERSION ) {
            update_option( 'wp-backitup_logging',1 );

			require_once(WPBACKITUP__PLUGIN_PATH .'/lib/includes/update_database.php' );
			wpbackitup_update_database();

            //turn off again
            update_option( 'wp-backitup_logging',0 );
		}


	}

    /**
     * Deactivation action
     */
    public static function deactivate() {
        // Do deactivation actions

        wp_clear_scheduled_hook( 'wpbackitup_queue_scheduled_jobs');

        // Event System WP-Cron cleanup (v2.1.0)
        // Remove all scheduled event system jobs to prevent orphaned cron tasks
        wp_clear_scheduled_hook('wpbackitup_aggregate_content_changes');
        wp_clear_scheduled_hook('wpbackitup_check_updates');
        wp_clear_scheduled_hook('wpbackitup_cleanup_old_events');
        wp_clear_scheduled_hook('wpbackitup_aggregate_security');

		// The old weekly event and the background processors' healthchecks (IR-10).
		wp_clear_scheduled_hook( 'wpbackitup_weekly_scheduled_events' );
		wp_clear_scheduled_hook( 'wpbackitup_background_process_cron' );
		wp_clear_scheduled_hook( 'wpbackitup_cleanup_process_cron' );
		wp_clear_scheduled_hook( 'wpbackitup_file_cleanup_process_cron' );
		wp_clear_scheduled_hook( 'wpbackitup_directory_cleanup_process_cron' );
	}

    /* ---------------------     PRIVATES      -----------------------------------------*/

    /**
     * Run tasks for a job type
     *  -  tasks are handled by include file like:
     *
     *  job_backup.php
     *  job_restore.php
     *
     * @param $job_id Job id
     */
	private function run_tasks($job_id){
		@session_write_close();

		global $current_job,$process_id,$events_logname;
		$process_id = uniqid();

		$events_logname=sprintf('debug_run_tasks_%s',$job_id); //Set Log name
        WPBackItUp_Logger::log_info($events_logname,$process_id, sprintf('(%s) Begin', 'DD'));

        $response = new stdClass();
        $response->success=false; //default to error

        if( ! empty($job_id)) {
            $current_job = WPBackItUp_Job::get_job_by_id($job_id);
			if ( false === $current_job ) { // Unknown job: never call methods on false (N12).
				WPBackItUp_Logger::log_info( $events_logname, $process_id, sprintf( '(%s) No job found.', $job_id ) );
				return;
			}
            $job_type= $current_job->getJobType();
            $job_run_type= $current_job->getJobRunType();
            WPBackItUp_Logger::log_info($events_logname,$process_id, sprintf('(%s) Begin:%s-%s',$job_id,$job_type,$job_run_type));

            if (false!==$current_job) {
				WPBackItUp_Logger::log_info( $events_logname, $process_id, 'Job found: ' . WPBackItUp_DataAccess::job_log_summary( $current_job ) ); // Never the job meta (089).

                //IF job is active or queued then proceed
                if (WPBackItUp_Job::ACTIVE ==$current_job->getJobStatus() || WPBackItUp_Job::QUEUED==$current_job->getJobStatus() ){

                    //if job lock acquired run tasks
                    if (true===$current_job->get_lock('job_lock')) {
                        WPBackItUp_Logger::log_info( $events_logname, $process_id, sprintf('(%s) Job Lock Acquired.',$job_type));

                        //Try Run Next Task in stack
                        $current_task = $current_job->get_next_task();
                        WPBackItUp_Logger::log_info( $events_logname, $process_id, sprintf( '(%s) TASK INFO:', $job_type ) );
                        WPBackItUp_Logger::log_info( $events_logname, $process_id, var_export( $current_task, true ) );
                        if ( null != $current_task && false !== $current_task ) {
                            WPBackItUp_Logger::log_info( $events_logname, $process_id, sprintf( '(%s) Available Task Found: %s', $job_type, $current_task->getTaskId() ) );

                            $current_task->increment_retry_count();

                            //Was there an error on the previous run
                            if ( WPBackItUp_Job::ERROR == $current_task->getStatus() ) {
                                //Log error but error handling should happen in include
                                WPBackItUp_Logger::log_error( $events_logname, $process_id, sprintf( '(%s) Error Found Previous run: %s', $job_type, $current_task->getTaskId() ) );
                            }

                            //Run the task
                            WPBackItUp_Logger::log_info( $events_logname, $process_id, sprintf( '(%s) Try Run Task: %s', $job_type, $current_task->getTaskId() ));

                            $this->backup_type = $job_run_type;
                            $job_include_path  = sprintf( WPBACKITUP__PLUGIN_PATH . '/lib/includes/job_%s.php', $job_type );

                            //error_log('run script');
                            require_once( $job_include_path ); //Run tasks from job file

                            WPBackItUp_Logger::log_info( $events_logname, $process_id, sprintf( '(%s) End Try Run Task:%s', $job_type, $current_task->getTaskId() ) );
                        } else {
                            WPBackItUp_Logger::log_info( $events_logname, $process_id, sprintf( '(%s)No available tasks found.', $job_type ));
                            return;
                        }

                        $current_job->release_lock();
                        WPBackItUp_Logger::log_info($events_logname,$process_id ,sprintf('(%s)Lock Released.',$job_type));

                    } else {
                        WPBackItUp_Logger::log_info($events_logname,$process_id, sprintf('(%s) Job Lock NOT Acquired.',$job_type));
                    }
                }else {
                    WPBackItUp_Logger::log_info($events_logname,$process_id, sprintf('(%s) Job not active or queued status:',$job_type));
                }

            } else {
                WPBackItUp_Logger::log_info($events_logname,$process_id, sprintf('(%s) No jobs found.',$job_type));
            }

        }

        // $job type could cause error if there is no $job_id
		WPBackItUp_Logger::log_info($events_logname,$process_id, sprintf('(%s) End',$job_type));
	}


    /* ---------------------   END PRIVATES   -----------------------------------------*/

}
