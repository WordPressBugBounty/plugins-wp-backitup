<?php if (!defined ('ABSPATH')) die('No direct access allowed');

/* include library file for WP tables */
if( ! class_exists( 'WPBackitup_WP_List_Table' ) ) {
    include_once( WPBACKITUP__PLUGIN_PATH .'vendor/WordPress/class-wp-list-table.php');
}
if( !class_exists( 'WPBackItUp_Filesystem' ) ) {
    include_once 'class-filesystem.php';
}
/**
 * WP BackItUp  - Download Logs class
 *
 * @package WP BackItUp
 * @author  Chris Simmons <chris.simmons@wpbackitup.com>
 * @link    http://www.wpbackitup.com
 * @since   1.13.6
 *
 */
class WPBackitup_Download_Logs extends WPBackitup_WP_List_Table {
	/**
	 * Constructor.
	 *
	 * The child class should call this constructor from its own constructor to override
	 * the default $args.
	 *
	 * @since 1.13.6
	 * @access public
	 *
	 * @param array|string $args {
	 *     Array or string of arguments.
	 *
	 *     @type string $plural   Plural value used for labels and the objects being listed.
	 *                            This affects things such as CSS class-names and nonces used
	 *                            in the list table, e.g. 'posts'. Default empty.
	 *     @type string $singular Singular label for an object being listed, e.g. 'post'.
	 *                            Default empty
	 *     @type bool   $ajax     Whether the list table supports Ajax. This includes loading
	 *                            and sorting data, for example. If true, the class will call
	 *                            the _js_vars() method in the footer to provide variables
	 *                            to any scripts handling Ajax events. Default false.
	 *     @type string $screen   String containing the hook name used to determine the current
	 *                            screen. If left null, the current screen will be automatically set.
	 *                            Default null.
	 * }
	 */
	function __construct(){
		global $page;

		parent::__construct( array(
			'singular'  => 'download_log',  
			'plural'    => 'download_logs',
			'ajax'      => false      
		 ));
		 
	}

	/**
	 *
	 * @param object $item
	 * @param string $column_name
	 *
	 * @return mixed|void
	 */
	function column_default($item, $column_name){
		switch($column_name){
			case 'create_date':
			case 'job_name':
			case 'job_size':
				return esc_html( $item[ $column_name ] ); // IR-16.
			default:
				return esc_html( print_r( $item, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- unknown column fallback.
		}
	}
	
	/**
	* download logs file
	*/
	function admin_download_backup(){
		
		include_once( WPBACKITUP__PLUGIN_PATH.'/lib/includes/handler_download.php' );
	}

	/**
	 *
	 * @param object $item
	 *
	 * @return string
	 */
	function column_job_name($item){

		// Every part escaped for its context (IR-16).
		$delete_url = add_query_arg(
			array(
				'page'       => 'wp-backitup-support',
				'tab'        => 'download-logs',
				'action'     => 'delete',
				'delete_log' => rawurlencode( $item['job_name'] ),
				's'          => wp_create_nonce( 'wp-backitup-delete_log' ),
			),
			admin_url( 'admin.php' )
		);
		$actions    = array(
			'delete'   => sprintf(
				'<a href="%s" onclick="return confirm(\'%s\')">%s</a>',
				esc_url( $delete_url ),
				esc_js( __( 'Are you sure?', 'wp-backitup' ) ),
				esc_html__( 'Delete', 'wp-backitup' )
			),
			'download' => sprintf(
				'<a href="%s" class="logs_backup">%s</a>',
				esc_attr( $item['job_name'] ),
				esc_html__( 'Download', 'wp-backitup' )
			),
		);

		//Return the title contents
		return sprintf( '%1$s %2$s', esc_html( $item['job_name'] ), $this->row_actions( $actions ) );
	}

	/**
	 *
	 * @param object $item
	 *
	 * @return string|void
	 */
	function column_cb($item){
		return sprintf(
			'<input type="checkbox" name="%1$s[]" value="%2$s" />',
			esc_attr( $this->_args['singular'] ),
			esc_attr( $item['job_name'] )
		);
	}

	/**
	 * Get a list of columns. The format is:
	 * 'internal-name' => 'Title'
	 *
	 * @since 3.1.0
	 * @access public
	 * @abstract
	 *
	 * @return array
	 */
	function get_columns(){
		$columns = array(
			'cb'        	=>'<input type="checkbox" />', 
			'create_date'	=>__('Time','wp-backitup'),
			'job_name'		=>__('Log File','wp-backitup'),
			'job_size'		=>__('Size','wp-backitup')
		 
		);
		return $columns;
	}
	
	/**
	 * Get a list of sortable columns. The format is:
	 * 'internal-name' => 'orderby'
	 * or
	 * 'internal-name' => array( 'orderby', true )
	 *
	 * The second format will make the initial sorting order be descending
	 *
	 * @since 1.13.6
	 * @access public
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		$sortable_columns = array(
			'create_date' => array('create_date',false),
			'job_name'    => array('job_name',false),
			'job_size'	  =>array('job_size',true),
			
		);
		return $sortable_columns;
	}
	
	/**
	 * Get an associative array ( option_name => option_title ) with the list
	 * of bulk actions available on this table.
	 *
	 * @since 1.13.6
	 * @access public
	 *
	 * @return array
	 */
	public function get_bulk_actions() {
		$actions = array('delete' => 'Delete');
		return $actions;
	}

	/**
	 * Get an associative array ( option_name => option_title ) with the list
	 * of bulk actions available on this table.
	 *
	 * @since 1.13.6
	 * @access public
	 *
	 * @return array
	 */
	public function process_bulk_action() {

		$nonce  = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		$action = 'bulk-' . $this->_args['plural'];
		if ( false !== wp_verify_nonce( $nonce, $action ) ) {
			if( 'delete'===$this->current_action() ) {
				$download_logs = isset( $_POST['download_log'] ) && is_array( $_POST['download_log'] ) ? array_map( 'sanitize_file_name', wp_unslash( $_POST['download_log'] ) ) : array();
				foreach ( $download_logs as $single_val ) {
					$path = WPBACKITUP__LOGS_PATH.'/'.basename(sanitize_file_name($single_val));
					wp_delete_file( $path );
				}

				$redirect = get_admin_url(null,'admin.php?page=wp-backitup-support&tab=download-logs' );
	            wp_safe_redirect($redirect);
			}
		}
	}

	/**
	 * Prepares the list of items for displaying.
	 * @uses WP_List_Table::set_pagination_args()
	 *
	 * @since 1.13.6
	 * @access public
	 * @abstract
	 */
	function prepare_items() {

		$per_page 				= 15;
		$columns 				= $this->get_columns();
		$hidden 				= array();
		$sortable 				= $this->get_sortable_columns();
		$this->_column_headers 	= array($columns, $hidden, $sortable);        
		$this->process_bulk_action();
		$path = WPBACKITUP__LOGS_PATH;
		$extensions = "zip";
		$fileSystem = new WPBackItUp_FileSystem($this->log_name);
		$file_list  = $fileSystem->get_fileonly_list($path, $extensions);

		$data = array();
		foreach($file_list as $file){
			$create_date = $fileSystem->get_filetime_with_filename($file);
			$job_name    = basename( $file ); // IR-16.
			$job_size    = $fileSystem->format_file_size_kb(ceil(filesize($file) /1024));
			$data[]      = array('create_date' => $create_date , 'job_name' =>$job_name , 'job_size'=>$job_size);
		}
		
		usort( $data, array( __CLASS__, 'usort_reorder' ) );
		$this->screen = get_current_screen();
		$current_page = $this->get_pagenum();        
		$total_items  = count($data);
		$data = array_slice($data,(($current_page-1)*$per_page),$per_page); 
		$this->items = $data;
		$this->set_pagination_args( array(
			'total_items' => $total_items,
			'per_page'    => $per_page,
			'total_pages' => ceil($total_items/$per_page)
		) );
	}

	/**
	 * Sort callback for prepare_items() (was a nested global function `usort_reorder`).
	 *
	 * @param array $a Row.
	 * @param array $b Row.
	 * @return int
	 */
	private static function usort_reorder( $a, $b ) {
		// Sort key and direction from the list table's links: allowlisted (S-7).
		$orderby = isset( $_REQUEST['orderby'] ) && in_array( $_REQUEST['orderby'], array( 'create_date', 'job_name', 'job_size' ), true ) ? $_REQUEST['orderby'] : 'create_date'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput -- read-only sort, allowlisted.
		$order   = isset( $_REQUEST['order'] ) && 'asc' === $_REQUEST['order'] ? 'asc' : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only sort.
		$result  = strcmp( $a[ $orderby ], $b[ $orderby ] );
		return ( 'asc' === $order ) ? $result : -$result;
	}
} //end class
