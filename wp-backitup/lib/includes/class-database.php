<?php if (!defined ('ABSPATH')) die('No direct access allowed');

/**
 * Class for Database access
 *
 * @package     WPBackItUp Database Class
 * @copyright   Copyright (c) 2015, Chris Simmons
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 *
 */

class WPBackItUp_DataAccess {

	private $log_name;

	function __construct() {
		$this->log_name='debug_database';

		try {

			self::get_jobs_tables();

		} catch(Exception $e) {
			error_log($e);
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Constructor Exception: ' .$e);
		}
	}

	/**
	 * get all the jobs tables that should be excluded
	 *
	 * @return array
	 */
	static public function get_excluded_jobs_tables(){
		global $table_prefix;

		$old_job_table= $table_prefix . 'wpbackitup_job';
		$exclude_tables = self::get_jobs_tables();
		$exclude_tables[]=$old_job_table;

		return  $exclude_tables;
	}

	/**
	 * Adds tables to wpdb class AND returns array of tables
	 *
	 * @return array
	 */
	static public function get_jobs_tables(){
		global $wpdb,$table_prefix;

		$wpdb->wpbackitup_job_control = $table_prefix . 'wpbackitup_job_control';
		$wpdb->wpbackitup_job_task = $table_prefix . 'wpbackitup_job_tasks';
		$wpdb->wpbackitup_job_item = $table_prefix . 'wpbackitup_job_items';

		return  array($wpdb->wpbackitup_job_control,$wpdb->wpbackitup_job_task,$wpdb->wpbackitup_job_item);
	}

	/**
	 * Save Batch of SQL values to inventory table
	 * @param $sql_values
	 *
	 * @return bool
	 */
	public function insert_job_items($sql_values) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql_insert = "INSERT INTO $wpdb->wpbackitup_job_item
        (job_id, group_id, item, size_kb, create_date)
         VALUES " ;

		//Get rid of last comma and replace with  semicolon
		$sql = $sql_insert . substr_replace($sql_values, ";",-1);

		//If inserts return false
		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ||  $sql_rtn==0 ) return false;
		else return true;

	}

	/**
	 * Insert a job item
	 *
	 * @param $job_id
	 * @param $group_id
	 * @param $batch_id
	 * @param $item
	 * @param $size_kb
	 *
	 * @return bool
	 */
	public function insert_job_item($job_id, $group_id, $batch_id, $item, $size_kb) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"INSERT INTO $wpdb->wpbackitup_job_item
				(job_id,
				 group_id,
				 batch_id,
				 item,
				 size_kb,
				 create_date
		 		)
		 		VALUES
		 		(%d,%s,%s,%s,%d,%s)"
			,
			$job_id,
			$group_id,
			$batch_id,
			$item,
			$size_kb,
			current_time('mysql')
		);

		//If inserts return false
		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ||  $sql_rtn==0 ) return false;
		else
			//return the PK
			$sql = "SELECT * FROM  $wpdb->wpbackitup_job_item where item_id = LAST_INSERT_ID()";
			$query_result=$this->get_row($sql);
			WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Results:'.var_export($query_result,true));
			return $query_result;
	}

	/**
	 * Save Batch of SQL values to inventory table with offset
	 * @param $sql_values
	 *
	 * @return bool
	 */
	public function insert_job_items_with_offset($sql_values) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql_insert = "INSERT INTO $wpdb->wpbackitup_job_item
        (job_id, group_id, item, size_kb, `offset`, create_date)
         VALUES " ;

		//Get rid of last comma and replace with  semicolon
		$sql = $sql_insert . substr_replace($sql_values, ";",-1);

		//If inserts return false
		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ||  $sql_rtn==0 ) return false;
		else return true;

	}


	/**
	 * Get count of active and queued jobs for all types passed into job_type array
	 *
	 * @param $job_types Job Types to count
	 *
	 * @return int
	 */
	public function get_queued_active_job_count( $job_types ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$job_types_list = self::get_delimited_list($job_types);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IN list from get_delimited_list(): each value passes esc_sql() and is quoted there; placeholders would mean building the query across lines.
		$sql = $wpdb->prepare(
			"SELECT count(*) as job_count
				FROM  $wpdb->wpbackitup_job_control
				WHERE
				  job_type  IN ( {$job_types_list})
				  AND job_status IN (%s, %s)
		    ",WPBackItUp_Job::ACTIVE,WPBackItUp_Job::QUEUED);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$result = $this->get_row($sql);

		return (int) $result->job_count;

	}


	/**
	 * Get jobs by status
	 *
	 * @param $job_type
	 * @param $job_status_array
	 * @param int $limit
	 *
	 * @return mixed
	 */
	public function get_jobs_by_status( $job_type,$job_status_array, $limit=100 ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$job_status_list = self::get_delimited_list($job_status_array);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IN list from get_delimited_list(): each value passes esc_sql() and is quoted there; placeholders would mean building the query across lines.
		$sql = $wpdb->prepare(
			"SELECT *
				FROM  $wpdb->wpbackitup_job_control
				WHERE
				  job_type = %s
				  AND job_status IN ( {$job_status_list})
				ORDER BY job_id DESC
				LIMIT %d
		    ",$job_type, $limit);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$query_result=$this->get_rows($sql);
		// Job rows hold job meta (the restore's stashed user row and usermeta): log IDs, statuses and meta keys only (089).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . self::job_log_summary( $query_result ) );

		return $query_result;
	}

	/**
	 * Get job by job name
	 *
	 * @param $job_type
	 * @param $job_name
	 * @param $job_status_array
	 *
	 * @return mixed
	 */
	public function get_jobs_by_name( $job_type, $job_name,$job_status_array=null ) {
		global $wpdb;
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Begin' );

		if ( ! empty( $job_status_array ) ) {

			$job_status_list = self::get_delimited_list( $job_status_array );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IN list from get_delimited_list(): each value passes esc_sql() and is quoted there; placeholders would mean building the query across lines.
			$sql = $wpdb->prepare(
				"SELECT *
					FROM  $wpdb->wpbackitup_job_control
					WHERE
					  job_type = %s
					  AND job_name = %s
					  AND job_status IN ( {$job_status_list})
					ORDER BY job_id DESC
			    ", $job_type, $job_name );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}else{

			$sql = $wpdb->prepare(
				"SELECT *
				FROM  $wpdb->wpbackitup_job_control
				WHERE
				  job_type = %s
				  AND job_name = %s
				ORDER BY job_id DESC
		    ", $job_type, $job_name );

		}

		$query_result=$this->get_rows($sql);
		// Job rows hold job meta (the restore's stashed user row and usermeta): log IDs, statuses and meta keys only (089).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . self::job_log_summary( $query_result ) );

		return $query_result;
	}

	/**
	 * Create job
	 *
	 * @param $job_id Job Id
	 * @param $job_type Job Type
	 * @param $job_run_type Job Run Type
	 * @param $job_name Job Name
	 * @param $job_status Job Status
	 *
	 * @return bool true on success/ false on error
	 */
	public function create_job($job_id,$job_type,$job_run_type,$job_name,$job_status) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"INSERT  $wpdb->wpbackitup_job_control
				(job_id, job_type,job_run_type,job_name,job_status,create_date)
		        VALUES(%d,%s,%s,%s,%s,%s)"
			,$job_id,$job_type,$job_run_type,$job_name,$job_status,current_time('mysql'));

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ||  $sql_rtn==0 ) return false;
		else return true;
	}


	/**
	 * Fetch job by id
	 *
	 * @param $job_id
	 *
	 * @return mixed
	 */
	public function get_job_by_id( $job_id ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"SELECT *
			 FROM $wpdb->wpbackitup_job_control
		     WHERE
				  job_id=%d
		    ",$job_id);

		$query_result=$this->get_row($sql);
		// Job rows hold job meta (the restore's stashed user row and usermeta): log IDs, statuses and meta keys only (089).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . self::job_log_summary( $query_result ) );

		return $query_result;
	}


	/**
	 * Update Job status
	 *
	 * @param $job_id
	 * @param $job_status
	 *
	 * @return bool
	 */
	public function update_job_status( $job_id, $job_status ) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_control
				SET job_status=%s,
					update_date = %s
			 WHERE  job_id=%d"
			,$job_status,current_time('mysql'),$job_id);


		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn) return false;
		else return true;

	}

	/**
	 * Update job run type
	 *
	 * @param $job_id
	 * @param $job_run_type
	 *
	 * @return bool
	 */
	public function update_job_run_type( $job_id, $job_run_type ) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_control
				SET job_run_type=%s,
					update_date = %s
			 WHERE  job_id=%d"
			,$job_run_type,current_time('mysql'),$job_id);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn) return false;
		else return true;

	}

	/**
	 * Update the job_meta value
	 *
	 * @param $job_id
	 * @param $job_meta
	 *
	 * @return bool
	 */
	public function update_job_meta( $job_id, $job_meta ) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_control
				SET job_meta=%s,
					update_date = %s
			 WHERE  job_id=%d
			 ",
				maybe_serialize($job_meta),
				current_time('mysql'),
				$job_id);

		// The SQL holds the serialized job meta (the restore's stashed user row and usermeta): log the job ID and top-level keys only (088, as IR3-04).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Job meta: ' . $job_id . ' keys: ' . ( is_array( $job_meta ) ? implode( ', ', array_keys( $job_meta ) ) : gettype( $job_meta ) ) );
		$sql_rtn = $this->query( $sql, false );
		if (false=== $sql_rtn) return false;
		else return true;

	}

	/**
	 *  Create Job Task
	 *
	 * @param $job_id  Job Id
	 * @param $task_name Name of task
	 *
	 * @return bool|int ID on success/ false on error
	 */
	public function create_task( $job_id, $task_name) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"INSERT  $wpdb->wpbackitup_job_task
				(job_id,task_name,task_status, create_date)
		        VALUES(%d,%s,%s,%s)"
			,$job_id,$task_name,WPBackItUp_Job::QUEUED,current_time('mysql'));

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ||  $sql_rtn==0 ) return false;
		else return  $wpdb->insert_id;

	}

	/**
	 * Get all tasks for job by status
	 *
	 * @param $job_id Job Id
	 * @param $status_array Array of statuses to be included
	 *
	 * @return mixed
	 */
	public function get_job_tasks( $job_id, $status_array ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$status_list = self::get_delimited_list($status_array);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IN list from get_delimited_list(): each value passes esc_sql() and is quoted there; placeholders would mean building the query across lines.
		$sql = $wpdb->prepare(
			"SELECT *
				FROM  $wpdb->wpbackitup_job_task
				WHERE
				  job_id=%d
				  AND task_status IN ( {$status_list})
				ORDER BY task_id
		    ",$job_id);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$query_result=$this->get_rows($sql);
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Results:'.var_export($query_result,true));

		return $query_result;


	}


	/**
	 *  Allocate task
	 *
	 * @param $task_id
	 *
	 * @return bool true on allocated, false on not allocated,
	 */
	public function allocate_task( $task_id ) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$allocation_id = current_time('timestamp');

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_task
				SET allocation_id=%d,
					update_date = %s
			 WHERE  task_id=%d"
			,$allocation_id,current_time('mysql'),$task_id);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn) return false;

		//make sure it was allocated
		$sql = $wpdb->prepare(
			"SELECT *
				FROM  $wpdb->wpbackitup_job_task
				WHERE
				  task_id=%d
				  AND allocation_id=%d
		    ",$task_id, $allocation_id);

		$query_result=$this->get_row($sql);
		if (empty($query_result)) return false;
		else return true;

	}

	/**
	 *  Get task by task id
	 * @param $task_id
	 *
	 * @return mixed
	 */
	public function get_task_by_id( $task_id ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"SELECT *
				FROM  $wpdb->wpbackitup_job_task
				WHERE
				  task_id=%d
		    ",$task_id);

		$query_result=$this->get_row($sql);
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Results:'.var_export($query_result,true));

		return $query_result;
	}


	/**
	 * Update task with property values
	 *
	 * @param $task
	 *
	 * @return bool true on success, false on failure
	 */
	public function update_task( $task ) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_task
				SET
					task_meta=%s,
					retry_count=%d,
					task_start = %s,
					task_end = %s,
					update_date =%s,
					task_status=%s,
					error=%d
			 WHERE  task_id=%d
			",
			maybe_serialize($task->getTaskMeta()),
			$task->getRetryCount(),
			$task->getTaskStart(),
			$task->getTaskEnd(),
			current_time('mysql'),
			$task->getStatus(),
			$task->getError(),
			$task->getTaskId()
		);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn) return false;
		else return true;
	}

//    public function update_task_functional($meta, $retry_count, $task_start, $task_end, $task_status, $task_err, $task_id ) {
//        WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
//        global $wpdb;
//
//        $sql = $wpdb->prepare(
//            "UPDATE  $wpdb->wpbackitup_job_task
//				SET
//					task_meta=%s,
//					retry_count=%d,
//					task_start = %s,
//					task_end = %s,
//					update_date =%s,
//					task_status=%s,
//					error=%d
//			 WHERE  task_id=%d
//			",
//            maybe_serialize($meta),
//            $retry_count,
//            $task_start,
//            $task_end,
//            current_time('mysql'),
//            $task_status,
//            $task_err,
//            $task_id
//        );
//
//        $sql_rtn = $this->query($sql);
//        if (false=== $sql_rtn) return false;
//        else return true;
//    }


	/**
	 * Fetch a distinct list of job_ids from the job_item table
	 *
	 * @return mixed
	 */
	public function get_job_item_job_list(){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		$sql_select = "SELECT DISTINCT job_id FROM $wpdb->wpbackitup_job_item";
		return $this->get_rows($sql_select);
	}

	/**
	 *
	 * Get all open items (status 0 or -1) and mark them with batch id
	 *  -  order by ITEM ID is extremely important because we will update partial batches by LIMIT
	 *
	 * @param $batch_id
	 * @param $batch_size
	 * @param $job_id
	 * @param $group_id
	 *
	 * @return mixed
	 */
	function get_batch_open_items($batch_id,$batch_size,$job_id,$group_id){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$item_status_list = self::get_delimited_list(array(WPBackItUp_Job_Item::OPEN,WPBackItUp_Job_Item::QUEUED,WPBackItUp_Job_Item::ERROR));

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IN list from get_delimited_list(): each value passes esc_sql() and is quoted there; placeholders would mean building the query across lines.
		$sql_update = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_item
				set batch_id=%d
				 ,item_status=%s
				 ,retry_count=retry_count + 1
		         ,update_date=%s
		     WHERE
		     	  record_type=%s
				  && job_id=%d
				  && group_id=%s
				  && retry_count <= 3
				  && item_status IN ( {$item_status_list})
			  ORDER BY item_id
			  LIMIT %d
		    ",$batch_id,WPBackItUp_Job_Item::QUEUED,current_time('mysql'),WPBackItUp_Job_Item::JOB_ITEM_RECORD,$job_id,$group_id,$batch_size);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		//If no updates return false else # updated
		$sql_rtn = $this->query($sql_update);
		if (false=== $sql_rtn) return $sql_rtn;

		$sql_select = $wpdb->prepare(
			"SELECT * FROM $wpdb->wpbackitup_job_item
			          WHERE
						  record_type=%s
			              && batch_id=%d
			              && item_status=%s
					  ORDER BY item_id
					  LIMIT %d
					  ",WPBackItUp_Job_Item::JOB_ITEM_RECORD,$batch_id,WPBackItUp_Job_Item::QUEUED,$batch_size);

		return $this->get_rows($sql_select);
	}


	/**
	 *  Get open items(OPEN,QUEUED) for group list
	 *
	 * @param string|array $groups list of groups
	 *
	 * @param int          $batch_size
	 *
	 * @return mixed
	 */
	function get_open_items_by_group($groups,$batch_size=50){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		//Group List
		$group_delimited_list = self::get_delimited_list($groups);

		//Status List
		//$item_status_list = self::get_delimited_list(array(WPBackItUp_Job_Item::OPEN,WPBackItUp_Job_Item::QUEUED,WPBackItUp_Job_Item::ERROR));

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IN list from get_delimited_list(): each value passes esc_sql() and is quoted there; placeholders would mean building the query across lines.
		$sql_select =$wpdb->prepare(
			"SELECT * FROM $wpdb->wpbackitup_job_item
			          WHERE
						  group_id IN ( {$group_delimited_list})	
						  ORDER BY  item_id desc 
					  LIMIT %d
					  ",$batch_size);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		//ORDER BY FIELD(item_status,'queued','', 'error','complete'), group_id desc

		return $this->get_rows($sql_select);
	}

	/**
	 *  Get open items(OPEN,QUEUED) for group
	 *  Also get other items for group list since yesterday
	 *
	 * @param string|array $groups list of groups
	 *
	 * @return mixed
	 */
	function get_open_items_by_group_last_day   ($groups){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		//Group List
		$group_delimited_list = self::get_delimited_list($groups);
		$status_delimited_list = self::get_delimited_list(array(WPBackItUp_Job_Item::OPEN, WPBackItUp_Job_Item::QUEUED));

		$sql_select = "SELECT * FROM $wpdb->wpbackitup_job_item
			          WHERE
						  (group_id IN ( {$group_delimited_list}) &&						  
						  create_date >= NOW() - INTERVAL 1 DAY) ||
						  (group_id IN ( {$group_delimited_list}) &&
						  item_status IN ( {$status_delimited_list}))						  
						  ORDER BY group_id desc,item_id desc 	
					  ";

		return $this->get_rows($sql_select);
	}


	/**
	 * Get all completed items by job, group and batch ID
	 *
	 * @param $job_id
	 * @param $group_id
	 * @param $batch_id
	 *
	 * @return mixed
	 */
	function get_completed_items_by_batch_id($job_id,$group_id,$batch_id){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql_select = $wpdb->prepare(
			"SELECT * FROM $wpdb->wpbackitup_job_item
			          WHERE
		              	record_type=%s
			          	&& job_id=%d
			          	&& group_id=%s
						&& item_status=%s
						&& batch_id=%d
					  ORDER BY item_id
					  ",WPBackItUp_Job_Item::JOB_ITEM_RECORD,$job_id,$group_id,WPBackItUp_Job_Item::COMPLETE,$batch_id);

		return $this->get_rows($sql_select);
	}

	/**
	 * Get array of batch ids for a job and group
	 * Group example; Plugin, Theme, Upload
	 *
	 * @param $job_id
	 * @param $group_id
	 *
	 * @return mixed
	 */
	function get_item_batch_ids($job_id,$group_id) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql_select = $wpdb->prepare(
			"SELECT DISTINCT batch_id FROM $wpdb->wpbackitup_job_item
			          WHERE
		              	record_type=%s
			          	&& job_id=%d
			          	&& group_id=%s
						&& item_status=%s
						&& batch_id != ''
					  ORDER BY batch_id
					  ",WPBackItUp_Job_Item::JOB_ITEM_RECORD,$job_id,$group_id,WPBackItUp_Job_Item::COMPLETE);

		// get_col Returns an empty array if no result is found.
		return $this->get_col($sql_select);

	}

	/**
	 * Fetch item by id
	 *
	 * @param $item_id
	 *
	 * @return mixed
	 */
	public function get_item_by_id( $item_id ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"SELECT *
			 FROM $wpdb->wpbackitup_job_item
		     WHERE
				  item_id=%d
		    ",$item_id);

		$query_result=$this->get_row($sql);
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Results:'.var_export($query_result,true));

		return $query_result;
	}

	/**
	 * Get all items for job by status
	 *
	 * @param $job_id Job Id
	 * @param $status_array Array of statuses to be included
	 *
	 * @return mixed
	 */
	public function get_job_items( $job_id, $status_array ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$status_list = self::get_delimited_list($status_array);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IN list from get_delimited_list(): each value passes esc_sql() and is quoted there; placeholders would mean building the query across lines.
		$sql = $wpdb->prepare(
			"SELECT *
				FROM  $wpdb->wpbackitup_job_item
				WHERE
				  job_id=%d
				  AND item_status IN ( {$status_list})
				ORDER BY item_id
		    ",$job_id);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$query_result=$this->get_rows($sql);
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Results:'.var_export($query_result,true));

		return $query_result;


	}


	/**
	 * Delete job by job id
	 *
	 * @param $job_id
	 *
	 * @return bool|mixed
	 */
	public function delete_job_by_id( $job_id ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql_update = $wpdb->prepare(
			"DELETE FROM $wpdb->wpbackitup_job_control
		     WHERE
				job_id=%d
		    ",$job_id);

		//If no deletes return false else # updated
		$sql_rtn = $this->query($sql_update);
		if (false=== $sql_rtn ||  $sql_rtn==0 ) return false;
		else return $sql_rtn;


	}


	/**
	 * Delete all tasks for a job
	 *
	 * @param $job_id
	 *
	 * @param int $limit limit the purge to this number
	 *
	 * @return bool|mixed
	 */
	public function delete_job_tasks( $job_id,$limit=9999999 ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"DELETE FROM $wpdb->wpbackitup_job_task
		     WHERE
				job_id=%d
			LIMIT %d
		    ",$job_id,$limit);

		//If no deletes return false else # updated
		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ||  $sql_rtn==0 ) return false;
		else return $sql_rtn;

	}

	/**
	 *
	 * delete all job records by job id
	 *
	 * @param $job_id
	 *
	 * @param $limit limit the purge to this number
	 *
	 * @return mixed - return false on none or error, count on success
	 */
	function delete_job_items($job_id, $limit=9999999){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"DELETE FROM $wpdb->wpbackitup_job_item
		     WHERE
				job_id=%d
			LIMIT %d
		    ",$job_id,$limit);

		//If no deletes return false else # updated
		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ||  $sql_rtn==0 ) return false;
		else return $sql_rtn;

	}

	/**
	 * Get count of open items with retry < 3
	 *
	 * @param $job_id
	 * @param $group_id
	 *
	 * @return mixed
	 */
	function get_open_item_count($job_id,$group_id){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$item_status_list = self::get_delimited_list(array(WPBackItUp_Job_Item::OPEN,WPBackItUp_Job_Item::QUEUED,WPBackItUp_Job_Item::ERROR));

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IN list from get_delimited_list(): each value passes esc_sql() and is quoted there; placeholders would mean building the query across lines.
		$sql = $wpdb->prepare(
			"SELECT count(*) as item_count
 			 FROM $wpdb->wpbackitup_job_item
		     WHERE
		     	  record_type=%s
				  && job_id=%d
				  && group_id=%s
				  && retry_count <= 3
				  && item_status IN ( {$item_status_list})
		    ",WPBackItUp_Job_Item::JOB_ITEM_RECORD,$job_id,$group_id);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$row=$this->get_row($sql);
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Results:'.var_export($row,true));

		return $row->item_count;
	}

	/**
	 * Get a count of all items by status
	 *
	 * @param      $job_id
	 *
	 * @param null $item_status_list
	 *
	 * @return mixed
	 * @internal param $status
	 *
	 */
	function get_item_status_count($job_id,$item_status_list=null){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		//If null get all statuses
		if (null ==$item_status_list) {
			$item_status_list = array(WPBackItUp_Job_Item::OPEN,WPBackItUp_Job_Item::QUEUED,WPBackItUp_Job_Item::COMPLETE,WPBackItUp_Job_Item::ERROR);
		}

		//create delimited list of array
		$item_status_list = self::get_delimited_list($item_status_list);

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IN list from get_delimited_list(): each value passes esc_sql() and is quoted there; placeholders would mean building the query across lines.
		$sql = $wpdb->prepare(
			"SELECT count(*) as item_count 
 			 FROM $wpdb->wpbackitup_job_item
		     WHERE
				  job_id=%d
				  && item_status IN ( {$item_status_list})				  
		    ",$job_id);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$row=$this->get_row($sql);
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Results:'.var_export($row,true));

		return $row->item_count;
	}

	/**
	 * Get count of items not marked completed
	 * - these are assumed in error
	 *
	 * @param $job_id
	 * @param $group_id
	 *
	 * @return mixed
	 */
	function get_error_item_count($job_id,$group_id){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"SELECT count(*) as item_count FROM $wpdb->wpbackitup_job_item
		     WHERE
		     	  record_type=%s
				  && job_id=%d
				  && group_id=%s
				  && (item_status!=%s)
		    ",WPBackItUp_Job_Item::JOB_ITEM_RECORD,$job_id,$group_id,WPBackItUp_Job_Item::COMPLETE);

		$row=$this->get_row($sql);
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Results:'.var_export($row,true));

		return $row->item_count;
	}

	/**
	 * Set Job batch to success
	 *
	 * @param $job_id
	 * @param $batch_id
	 * @param $file_count - Number of files added
	 *
	 * @return bool
	 */
	function update_item_batch_complete($job_id,$batch_id,$file_count){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_item
                set item_status=%s
                ,update_date=%s
                where
                job_id=%d
                && batch_id=%d
            ORDER BY item_id
            LIMIT %d
		    ",WPBackItUp_Job_Item::COMPLETE,current_time('mysql'),$job_id,$batch_id, $file_count);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn) return false;
		else return true;
	}

	/**
	 * Update item status
	 *
	 * @param $item_id
	 * @param $item_status
	 *
	 * @return bool
	 */
	public function update_item_status( $item_id, $item_status ) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_item
				SET item_status=%s,
					update_date = %s
			 WHERE  item_id=%d"
			,$item_status,current_time('mysql'),$item_id);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn) return false;
		else return true;

	}


	/**
	 * Update item offset
	 *
	 * @param $item_id
	 * @param $offset
	 *
	 * @return bool
	 */
	public function update_item_offset( $item_id, $offset ) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_item
				SET offset=%d,
					retry_count = retry_count + 1 ,
					update_date = %s
			 WHERE  item_id=%d"
			,$offset,current_time('mysql'),$item_id);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn) return false;
		else return true;

	}

	/**
	 *  Update job start time
	 *
	 * @param $job_id
	 * @param $job_start_time
	 *
	 * @return bool
	 */
	public function update_job_start_time( $job_id, $job_start_time ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_control
                set job_start=%s
                ,update_date=%s
                where
                job_id=%d
		    ",$job_start_time,current_time('mysql'),$job_id);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn) return false;
		else return true;

	}

	/**
	 * Update job end time
	 * @param $job_id
	 * @param $job_end_time
	 *
	 * @return bool
	 */
	public function update_job_end_time( $job_id, $job_end_time ) {
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');
		global $wpdb;

		$sql = $wpdb->prepare(
			"UPDATE  $wpdb->wpbackitup_job_control
				SET job_end=%s,
					update_date = %s
			 WHERE  job_id=%d"
			,$job_end_time,current_time('mysql'),$job_id);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn) return false;
		else return true;

	}


	/**
	 * Fetch user by login
	 *
	 * @param $user_login
	 *
	 * @return mixed
	 */
	public function get_user_by_login( $user_login,$table_prefix=null ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin.');

		$users_table = $wpdb->users;
		if (!is_null( $table_prefix )){
			$users_table = str_replace($wpdb->base_prefix,$table_prefix , $users_table );
		}

		$sql = $wpdb->prepare(
			'SELECT *
			 FROM %i
		     WHERE
				  user_login=%s
		    ',
			$users_table,
			$user_login
		);

		$query_result=$this->get_row($sql);
		// Users rows: log the count and user IDs only, never column values (089).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . self::user_log_summary( $query_result ) );

		return $query_result;
	}

	/**
	 * @param $user_id
	 *
	 * @return mixed
	 */
	public function get_user_by_id( $user_id ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"SELECT *
			 FROM $wpdb->users
		     WHERE
				  ID=%d
		    ",$user_id);

		$query_result=$this->get_row($sql);
		// Users rows: log the count and user IDs only, never column values (089).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . self::user_log_summary( $query_result ) );

		return $query_result;
	}


	/**
	 * Find duplicate profiles
	 *
	 * @param $user_id
	 * @param $user_login
	 *
	 * @return mixed
	 */
	public function get_duplicate_users( $user_id, $user_login ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"SELECT *
			 FROM $wpdb->users
		     WHERE
		     	  ID != %d AND
				  user_login=%s
		    ",$user_id,$user_login);

		$query_result=$this->get_rows($sql);
		// Users rows: log the count and user IDs only, never column values (089).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . self::user_log_summary( $query_result ) );

		return $query_result;
	}


	/**
	 * Add current user to snapshot tables
	 *
	 * @param $current_user
	 * @param $table_prefix
	 *
	 * @return bool
	 */
	public function update_snapshot_currentuser( $current_user, $table_prefix) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		if ( empty( $current_user )) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__, 'User login is not valid:' . var_export( $current_user,true));
			return false;
		}

		$users_table = $wpdb->users;
		$snapshot_users_table = str_replace($wpdb->base_prefix,$table_prefix , $users_table );

		$usermeta_table = $wpdb->usermeta;
		$snapshot_usermeta_table = str_replace($wpdb->base_prefix,$table_prefix , $usermeta_table );

		//does the current user exist in the snapshot DB
		$sql = $wpdb->prepare(
			'SELECT ID FROM %i
 				WHERE  user_login = %s',
			$snapshot_users_table,
			$current_user->user_login
		);

		$snapshot_user_id = $this->get_scalar($sql);
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Snapshot User Id (null means doesnt exist):'. var_export( $snapshot_user_id,true));

		//Delete user and user meta if exists in snapshot DB
		if (! empty($snapshot_user_id)) {

			//Delete the user Meta in the snapshot DB
			$sql = $wpdb->prepare(
				'DELETE FROM %i
	                WHERE  user_id = %d',
				$snapshot_usermeta_table,
				$snapshot_user_id
			);


			$sql_rtn = $this->query($sql);
			if (false=== $sql_rtn ) {
				WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Could not delete usermeta from snapshot table.');
				return false;
			}


			//DELETE user IF already exists in snapshot
			$sql = $wpdb->prepare(
				'DELETE FROM %i
			  		WHERE  id = %d
            ',
				$snapshot_users_table,
				$snapshot_user_id
			);

			$sql_rtn = $this->query($sql);
			if (false=== $sql_rtn ) {
				WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Could not delete users from snapshot table.');
				return false;
			}

		} //End delete

		//INSERT current user into snapshot table
		//multisite may have spam and deleted columns so exclude from select and insert - they are not needed for this user
		$sql = $wpdb->prepare(
			'INSERT INTO %i
			(
				user_login,
				user_pass,
				user_nicename,
				user_email,
				user_url,
				user_registered,
				user_activation_key,
				user_status,
				display_name 
            )                
			 SELECT 
				user_login,
				user_pass,
				user_nicename,
				user_email,
				user_url,
				user_registered,
				user_activation_key,
				user_status,
				display_name 			  
			  FROM %i WHERE ID=%d',
			$snapshot_users_table,
			$users_table,
			$current_user->ID
		);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Could not add users into snapshot table.');
			return false;
		}

		//Fetch new User ID
		$sql = $wpdb->prepare(
			'SELECT ID FROM %i
 				WHERE  user_login = %s',
			$snapshot_users_table,
			$current_user->user_login
		);

		$snapshot_user_id = $this->get_scalar($sql);
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Snapshot User Id (null means doesnt exist):'. var_export( $snapshot_user_id,true));

		//Delete user and user meta if exists in snapshot DB
		if ( empty($snapshot_user_id)) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Could not find new user ID in snapshot table.');
			return false;
		}



		//INSERT current user meta into snapshot table
		$sql = $wpdb->prepare(
			'INSERT INTO %i
			 ( 
			   user_id,
			   meta_key,
			   meta_value				
			 )
			 SELECT 
			  %d,
			  meta_key,
			  meta_value
			 FROM %i WHERE user_id=%d',
			$snapshot_usermeta_table,
			$snapshot_user_id,
			$usermeta_table,
			$current_user->ID
		);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Could add user meta  into snapshot table.');
			return false;
		}


		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Current user added to snapshot table.');
		return true;

	}

	/**
	 * updates settings in the options and usermeta tables to use new prefix
	 * --settings in thes two tables use the table prefix name in them
	 *
	 * @param $snapshot_prefix
	 * @param $backup_table_prefix
	 *
	 * @return bool
	 */
	public function update_snapshot_table_prefix( $snapshot_prefix, $backup_table_prefix) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		if ( empty( $snapshot_prefix )) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__, 'Snapshot prefix is not valid:' . var_export( $snapshot_prefix,true));
			return false;
		}

		if ( empty( $backup_table_prefix )) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__, 'Backup table prefix is not valid:' . var_export( $backup_table_prefix,true));
			return false;
		}

		$options_table = $wpdb->options;
		$snapshot_options_table = str_replace($wpdb->base_prefix,$snapshot_prefix , $options_table );

		//update the option settings to use the new table prefix
		$sql = $wpdb->prepare(
			'UPDATE %i
				SET option_name = REPLACE(option_name,  %s, %s)
				where option_name like %s
			 ',
			$snapshot_options_table,
			$backup_table_prefix,
			$wpdb->base_prefix,
			$backup_table_prefix . '%'
		);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Could update table prefix in options snapshot table.');
			return false;
		}


		$usermeta_table = $wpdb->usermeta;
		$snapshot_usermeta_table = str_replace($wpdb->base_prefix,$snapshot_prefix , $usermeta_table );

		//update the usermeta settings to use the new table prefix
		$sql = $wpdb->prepare(
			'UPDATE %i
				SET meta_key = REPLACE(meta_key,  %s, %s)
				where meta_key like %s
			 ',
			$snapshot_usermeta_table,
			$backup_table_prefix,
			$wpdb->base_prefix,
			$backup_table_prefix . '%'
		);

		$sql_rtn = $this->query($sql);
		if (false=== $sql_rtn ) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Could not delete users from snapshot table.');
			return false;
		}


		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Current user added to snapshot table.');
		return true;

	}


	/**
	 * Create or Update user by login
	 *  -  Lookup the user by their login and then either update or create
	 *
	 * @param $db_user
	 *
	 * @return bool
	 */
	public function update_create_user_by_login( $db_user, $table_prefix=null) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$users_table = $wpdb->users;
		if (!is_null( $table_prefix )){
			$users_table = str_replace($wpdb->base_prefix,$table_prefix , $users_table );
		}

		//fetch user
		$user = $this->get_user_by_login($db_user->user_login,$table_prefix );

		//If NOT found then create a new user
		if ( empty($user) ) {
			$sql = $wpdb->prepare(
				'INSERT INTO %i
				(
					 user_login,
					 user_pass,
					 user_nicename,
					 user_email,
					 user_url,
					 user_registered,
					 user_activation_key,
					 user_status,
					 display_name
		 		)
		 		VALUES
		 		(%s,%s,%s,%s,%s,%s,%s,%d,%s)',
				$users_table,
				$db_user->user_login,
				$db_user->user_pass,
				$db_user->user_nicename,
				$db_user->user_email,
				$db_user->user_url,
				$db_user->user_registered,
				$db_user->user_activation_key,
				$db_user->user_status,
				$db_user->display_name
			);

		} else {

			$sql = $wpdb->prepare(
				'UPDATE %i
				SET
					 user_pass = %s,
					 user_nicename = %s,
					 user_email = %s,
					 user_url = %s,
					 user_registered = %s,
					 user_activation_key = %s,
					 user_status = %d,
					 display_name = %s
			 WHERE
			 	user_login=%s',
				$users_table,
				$db_user->user_pass,
				$db_user->user_nicename,
				$db_user->user_email,
				$db_user->user_url,
				$db_user->user_registered,
				$db_user->user_activation_key,
				$db_user->user_status,
				$db_user->display_name,
				$db_user->user_login
			);


		}

		// The SQL holds the password hash and email: log the user login only (IR3-04, as update_option()).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'User ' . ( empty( $user ) ? 'created' : 'updated' ) . ': ' . $db_user->user_login );
		$sql_rtn = $this->query( $sql, false );
		if (false=== $sql_rtn ) return false;
		else return true;

	}

	/**
	 * Create  user
	 * @param $db_user
	 *
	 * @return bool
	 */
	public function create_user( $db_user ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"INSERT INTO $wpdb->users
				(
					 user_login,
					 user_pass,
					 user_nicename,
					 user_email,
					 user_url,
					 user_registered,
					 user_activation_key,
					 user_status,
					 display_name
		 		)
		 		VALUES
		 		(%s,%s,%s,%s,%s,%s,%s,%d,%s)"
			,
			$db_user->user_login,
			$db_user->user_pass,
			$db_user->user_nicename,
			$db_user->user_email,
			$db_user->user_url,
			$db_user->user_registered,
			$db_user->user_activation_key,
			$db_user->user_status,
			$db_user->display_name
		);

		// The SQL holds the password hash and email: log the user login only (IR3-04, as update_option()).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'User created: ' . $db_user->user_login );
		$sql_rtn = $this->query( $sql, false );
		if (false=== $sql_rtn ||  $sql_rtn==0 ) return false;
		else return true;

	}

	/**
	 * Delete all users except user id passed
	 *
	 * @param $id
	 * @param int $limit
	 *
	 * @return mixed false on error, count of records deleted
	 */
	public function delete_users_except( $id, $limit=5000 ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"DELETE FROM $wpdb->users
		     WHERE
				ID != %d
			 LIMIT %d
		    ",$id,$limit);

		//If no deletes return false else # updated
		$sql_rtn = $this->query($sql);
		return $sql_rtn;

	}


	/**
	 * Get count of users in user table
	 *
	 * @return int
	 */
	public function get_user_count() {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = "SELECT count(*) as user_count FROM  $wpdb->users";
		$result = $this->get_row($sql);

		return (int) $result->user_count;
	}

	/**
	 * Get count of users in usermeta table
	 *
	 * @return int
	 */
	public function get_usermeta_count() {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = "SELECT count(distinct user_id) as user_count FROM  $wpdb->usermeta";
		$result = $this->get_row($sql);

		return (int) $result->user_count;
	}


	/**
	 * Delete all user meta except id
	 * @param $id
	 * @param int $limit
	 *
	 * @return mixed
	 */
	public function delete_usermeta_except( $id, $limit=5000 ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"DELETE FROM $wpdb->usermeta
		     WHERE
				user_id != %d
			 LIMIT %d
		    ",$id,$limit);

		//If error return false else # updated 0 for none to update
		$sql_rtn = $this->query($sql);
		return $sql_rtn;
	}


	public function get_options_wpbackitup() {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql ="SELECT * FROM $wpdb->options WHERE option_name LIKE 'wp-backitup%' ";

		$query_result=$this->get_rows($sql);
		// Options rows: log the count and option names only, never option values (089).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . self::option_log_summary( $query_result ) );

		return $query_result;

	}


	public function update_create_option($option_name,$option_value,$autoload,$table_prefix=null) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		//does option already exist
		$option = $this->get_option_by_name($option_name,$table_prefix);

		//replace the table prefix with the job_id
		$options_table = $wpdb->options;
		if (!is_null( $table_prefix )){
			$options_table = str_replace($wpdb->base_prefix,$table_prefix , $options_table );
		}

		if (empty($option)){
			//Create Meta
			$sql = $wpdb->prepare(
				'INSERT INTO %i
				(
					 option_name,
					 option_value,
					 autoload
		        )
		        VALUES
		        (%s,%s,%s)
			    ',
				$options_table,
				$option_name,
				$option_value,
				$autoload
			);

		} else {
			//Update Meta
			$sql = $wpdb->prepare(
				'UPDATE %i
					SET
					 	 option_value=%s,
					     autoload = %s
				 WHERE
				        option_name=%s
				 ',
				$options_table,
				$option_value,
				$autoload,
				$option_name
			);

		}

		// The SQL holds the option value (license key, emails): log the option name only (IR-03).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Option written: ' . $option_name );
		$sql_rtn = $this->query( $sql, false );
		if (false=== $sql_rtn ) return false;
		else return true;

	}

	/**
	 * Update option value IF exists
	 *
	 * @param      $option_name
	 * @param      $option_value
	 * @param      $autoload
	 * @param null $table_prefix
	 *
	 * @return bool
	 */
	public function update_option($option_name,$option_value,$table_prefix=null) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		//does option already exist
		$option = $this->get_option_by_name($option_name,$table_prefix);

		//replace the table prefix with the job_id
		$options_table = $wpdb->options;
		if (!is_null( $table_prefix )){
			$options_table = str_replace($wpdb->base_prefix,$table_prefix , $options_table );
		}

		//if option doesnt exist then return true because no update was needed.
		if (empty($option)) return true;

		//Update Meta
		$sql = $wpdb->prepare(
			'UPDATE %i
				SET
				     option_value=%s
			 WHERE
			        option_name=%s
			 ',
			$options_table,
			$option_value,
			$option_name
		);

		// The SQL holds the option value: log the option name only (IR2-04, as update_create_option()).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Option updated: ' . $option_name );
		$sql_rtn = $this->query( $sql, false );
		if (false=== $sql_rtn ) return false;
		else return true;

	}

	public function get_option_by_name( $option_name,$table_prefix=null ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		//replace the table prefix with the job_id
		$options_table = $wpdb->options;
		if (!is_null( $table_prefix )){
			$options_table = str_replace($wpdb->base_prefix,$table_prefix , $options_table );
		}


		$sql = $wpdb->prepare(
			'SELECT *
			 FROM %i
		     WHERE
				  option_name=%s
		    ',
			$options_table,
			$option_name
		);

		$query_result=$this->get_rows($sql);
		// Options rows: log the count and option names only, never option values (089).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . self::option_log_summary( $query_result ) );

		return $query_result;
	}

	/**
	 * Fetch option from DB
	 *
	 * @param $option_name
	 *
	 * @return bool
	 */
	function get_option_value($option_name,$table_prefix=null){
		global $wpdb;

		$options_table = $wpdb->options;
		if (!is_null( $table_prefix )){
			$options_table = str_replace($wpdb->base_prefix,$table_prefix , $options_table );
		}

		$sql = $wpdb->prepare(
			'SELECT option_value 
			    FROM %i 
				WHERE option_name =%s',
			$options_table,
			$option_name
		);

		$value = $this->get_scalar($sql);
		if (empty($value)) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Option not found:'. $option_name);
		}

		return $value;
	}

	/**
	 * Fetch user meta by id
	 *
	 * @param $user_id
	 *
	 * @return mixed
	 */
	public function get_usermeta_by_id( $user_id ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"SELECT *
			 FROM $wpdb->usermeta
		     WHERE
				  user_id=%d
		    ",$user_id);

		$query_result=$this->get_rows($sql);
		// Rows hold usermeta values (application passwords, tokens, IP addresses): log the count and meta keys only (088).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . ( is_array( $query_result ) ? count( $query_result ) . ' rows, meta keys: ' . implode( ', ', wp_list_pluck( $query_result, 'meta_key' ) ) : 'NULL' ) );

		return $query_result;
	}

	public function get_usermeta_by_id_metakey( $user_id,$meta_key ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		$sql = $wpdb->prepare(
			"SELECT *
			 FROM $wpdb->usermeta
		     WHERE
				  user_id=%d AND
				  meta_key=%s
		    ",$user_id,$meta_key);

		$query_result=$this->get_row($sql);
		// The row holds the meta value: log the count and meta key only (088).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'Results: ' . ( is_object( $query_result ) ? '1 row, meta key: ' . $query_result->meta_key : 'NULL' ) );

		return $query_result;
	}

	/**
	 * Update or create meta for this user
	 *
	 * @param $user_id
	 * @param $meta_key
	 * @param $meta_value
	 *
	 * @return bool
	 */
	public function update_create_usermeta($user_id,$meta_key,$meta_value) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		//does usermeta already exist
		$user_meta = $this->get_usermeta_by_id_metakey($user_id,$meta_key);

		if (empty($user_meta)){
			//Create Meta
			$sql = $wpdb->prepare(
				"INSERT INTO $wpdb->usermeta
				(
					 user_id,
					 meta_key,
					 meta_value
		        )
		        VALUES
		        (%d,%s,%s)
			    ",
				$user_id,
				$meta_key,
				$meta_value
			);

		} else {
			//Update Meta
			$sql = $wpdb->prepare(
				"UPDATE $wpdb->usermeta
					SET
						 meta_value = %s
				 WHERE
				        user_id=%d AND
				        meta_key=%s
				 "
				,
					$meta_value,
					$user_id,
					$meta_key
			);

		}

		// The SQL holds the meta value (session tokens and others): log the user ID and meta key only (IR3-04, as update_option()).
		WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'User meta ' . ( empty( $user_meta ) ? 'created' : 'updated' ) . ': ' . $user_id . ' ' . $meta_key );
		$sql_rtn = $this->query( $sql, false );
		if (false=== $sql_rtn ) return false;
		else return true;

	}

	/**
	 * Get array of all tables
	 * @return array
	 */
	function get_tables($table_prefix=null){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		// Database backup operations require direct access to the table list.
		if ( is_null( $table_prefix ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table metadata must be read live for an accurate backup.
			$table_list = $wpdb->get_results( 'SHOW TABLES', ARRAY_N );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table metadata must be read live for an accurate backup.
			$table_list = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_prefix ) . '%' ), ARRAY_N );
		}
        $all_tables_name = array();
        foreach ($table_list as $key => $value) {
            $all_tables_name[$key] = $value[0];
        }

        return $all_tables_name;
	}


	/**
	 * Get array of wordpress tables
	 * @return array
	 */
	function get_wp_tables(){
		global $wpdb;
        return array_values($wpdb->tables());
	}

	public function drop_table($table_name) {
		global $wpdb;
		// Backup cleanup operations require direct table dropping capability
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin drops its own job table.
		return $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table_name ) );
	}

	public function get_table_rows() {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		// Database backup operations require direct access to INFORMATION_SCHEMA for table statistics.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table statistics must be read live for accurate backup sizing.
		$table_list = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT
				TABLE_NAME AS table_name,
				TABLE_ROWS AS table_rows,
				round(((data_length + index_length) / 1024), 2) AS table_size_kb
				FROM INFORMATION_SCHEMA.TABLES
				WHERE TABLE_SCHEMA = %s
				ORDER BY TABLE_ROWS DESC;',
				DB_NAME
			),
			ARRAY_N
		);

		// Cycle through "$result" and put content into an array
		$tables = array();
		foreach ($table_list as $table) {
			//	echo var_export( $row );
			//	echo '</br/>';
			$tables[] = array('table_name' => $table[0], 'table_rows' => $table[1], 'table_size_kb'=>$table[2]) ;
		}


		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Results:'.var_export($table_list,true));
		return $tables;

	}

	/**
	 * Get path to mySQL install
	 *
	 * @return bool|string
	 */
	public function get_mysql_path(){
		$base_directory= $this->get_scalar('select @@basedir');

		if (!empty($base_directory)){
			$base_directory = rtrim($base_directory, '/') . '/bin/';
			WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'MySQL install path found:' .$base_directory);
			return $base_directory;
		}
		WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'MySQL install path NOT found');
		return false;
	}


	/**
	 *
	 *   PRIVATES
	 *
	 */


	/**
	 * Query (Update/Insert Sql statements)
	 *
	 * @param string $sql     SQL statement.
	 * @param bool   $log_sql Log the statement and the database error text (false when the SQL holds a secret value, IR-03).
	 * @return mixed
	 *
	 */
	public function query( $sql, $log_sql = true ) {
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		if ( $log_sql ) {
			WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, $sql );
		}
		// Generic database query method for backup/restore operations
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Generic wrapper: the SQL is built by the calling method of this class.
		$wpdb_result = $wpdb->query($sql);
		//$last_query = $wpdb->last_query;
		$last_error = $wpdb->last_error;

		//WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Last Query:' .var_export( $last_query,true ) );
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Query Result: ' .($wpdb_result=== FALSE?'Query Error': $wpdb_result));

		if ($wpdb_result === FALSE && !empty($last_error)) {
			// The database error can quote part of the statement: withhold it when the SQL is not logged.
			WPBackItUp_Logger::log_error( $this->log_name, __METHOD__, 'Last Error:' . ( $log_sql ? var_export( $last_error, true ) : '[withheld: statement not logged]' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- log text, as before.
		}

		return $wpdb_result;
	}

	/**
	 * Get single row
	 *
	 * @param $sql
	 * @return mixed object|null returned on query
	 */
	public function get_row($sql){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,$sql);
		// Database row retrieval for backup/restore operations
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Generic wrapper: the SQL is built by the calling method of this class.
		$wpdb_result = $wpdb->get_row($sql);
		$last_query = $wpdb->last_query;
		$last_error = $wpdb->last_error;

		//WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Last Query:' .var_export( $last_query,true ));
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Query Result: ' .($wpdb_result==null?'NULL': $wpdb->num_rows));

		if (null == $wpdb_result && !empty($last_error)) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Last Error:' .var_export( $last_query,true ));
		}

		return $wpdb_result;

	}

	/**
 * Get multiple rows
 *
 * @param $sql
 * @return mixed
 */
	public function get_rows($sql,$output=OBJECT){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,$sql);
		// Database results retrieval for backup/restore operations
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Generic wrapper: the SQL is built by the calling method of this class.
		$wpdb_result = $wpdb->get_results($sql,$output);
		//$last_query = $wpdb->last_query;
		$last_error = $wpdb->last_error;

		//WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Last Query:' .var_export( $last_query,true ));
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Query Result: ' .($wpdb_result==null?'NULL': $wpdb->num_rows));

		if (null == $wpdb_result && ! empty($last_error)) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Last Error:' .var_export( $last_error,true ));
		}

		return $wpdb_result;

	}

	/**
	 * Retrieve rows for one column from the database.
	 *
	 * @param $sql
	 * @return mixed
	 */
	private function get_col($sql,$column_index=0){
		global $wpdb;
		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,$sql);
		// Database column retrieval for backup/restore operations
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Generic wrapper: the SQL is built by the calling method of this class.
		$wpdb_result = $wpdb->get_col($sql,$column_index);
		$last_error = $wpdb->last_error;

		WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Query Result: ' .($wpdb_result==null?'NULL': $wpdb->num_rows));

		if (null == $wpdb_result && ! empty($last_error)) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Last Error:' .var_export( $last_error,true ));
		}

		return $wpdb_result;

	}


	/**
	 * Get Scalar value from SQL Statement
	 *
	 * @param $sql
	 *
	 * @return bool|mixed false on failure
	 */
	private function get_scalar($sql){
		$result_array= $this->get_col($sql);

		if (!empty($result_array) && is_array($result_array )){
			return current($result_array);
		}

		return null;

	}

	/**
	 * Describe jobs for a log line (089): ID, type, run type, name, status, dates and the top-level
	 * job meta keys, never meta values (job meta holds the restore's stashed user row and usermeta).
	 *
	 * @param mixed $jobs A WPBackItUp_Job, a job_control row, or an array of them.
	 * @return string
	 */
	public static function job_log_summary( $jobs ) {
		if ( is_array( $jobs ) && ! array_key_exists( 'job_id', $jobs ) ) {
			$parts = array();
			foreach ( $jobs as $job ) {
				$parts[] = self::job_log_summary( $job );
			}
			return count( $jobs ) . ' job(s)' . ( $parts ? ': ' . implode( '; ', $parts ) : '' );
		}
		if ( $jobs instanceof WPBackItUp_Job ) {
			$f    = array( $jobs->getJobId(), $jobs->getJobType(), $jobs->getJobRunType(), $jobs->getJobName(), $jobs->getJobStatus(), $jobs->getJobStartTime(), $jobs->getJobEndTime() );
			$meta = $jobs->getJobMeta();
		} elseif ( is_object( $jobs ) || is_array( $jobs ) ) {
			$row = (object) $jobs;
			$f   = array();
			foreach ( array( 'job_id', 'job_type', 'job_run_type', 'job_name', 'job_status', 'job_start', 'job_end' ) as $col ) {
				$f[] = isset( $row->$col ) ? $row->$col : null;
			}
			$meta = isset( $row->job_meta ) ? maybe_unserialize( $row->job_meta ) : array();
		} else {
			return null === $jobs ? 'NULL' : ( is_bool( $jobs ) ? ( $jobs ? 'true' : 'false' ) : gettype( $jobs ) );
		}
		foreach ( $f as $i => $v ) {
			$f[ $i ] = is_scalar( $v ) && '' !== (string) $v ? (string) $v : '-';
		}
		return sprintf( 'job %s (%s/%s, %s, status %s, start %s, end %s), meta keys: %s', $f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6], is_array( $meta ) ? ( $meta ? implode( ', ', array_keys( $meta ) ) : '-' ) : gettype( $meta ) );
	}

	/**
	 * Describe users rows for a log line (089): count and user IDs, never column values.
	 *
	 * @param mixed $rows A users row, an array of them, or NULL.
	 * @return string
	 */
	public static function user_log_summary( $rows ) {
		if ( is_object( $rows ) ) {
			return '1 row, user ID: ' . ( isset( $rows->ID ) ? $rows->ID : '-' );
		}
		if ( is_array( $rows ) ) {
			return count( $rows ) . ' row(s)' . ( $rows ? ', user IDs: ' . implode( ', ', wp_list_pluck( $rows, 'ID' ) ) : '' );
		}
		return null === $rows ? 'NULL' : gettype( $rows );
	}

	/**
	 * Describe options rows for a log line (089): count and option names, never option values.
	 *
	 * @param mixed $rows An array of options rows, or NULL.
	 * @return string
	 */
	public static function option_log_summary( $rows ) {
		if ( is_array( $rows ) ) {
			return count( $rows ) . ' row(s)' . ( $rows ? ', options: ' . implode( ', ', wp_list_pluck( $rows, 'option_name' ) ) : '' );
		}
		return null === $rows ? 'NULL' : gettype( $rows );
	}

	/**
	 * Convert an array to a delimited list with quotes around each values
	 * @param $array_list
	 *
	 * @return string
	 */
	private function get_delimited_list($array_list){

		if (! is_array($array_list))
			$array_list = array($array_list);

		// Escape each value (S-6): callers pass internal values today, but this builds SQL.
		$delimted_list = "'" . implode( "', '", array_map( 'esc_sql', $array_list ) ) . "'";
		return $delimted_list;
	}
}
