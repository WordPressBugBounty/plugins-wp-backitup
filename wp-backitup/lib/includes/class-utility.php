<?php if (!defined ('ABSPATH')) die('No direct access allowed');

/**
 * WP BackItUp  - Utility Class
 *
 * @package WP BackItUp
 * @author  Chris Simmons <chris.simmons@wpbackitup.com>
 * @link    http://www.wpbackitup.com
 *
 */

class WPBackItUp_Utility {

	private $log_name;

	function __construct($log_name=null) {
		try {
			$this->log_name= 'debug_utility'; //default log name
			if (is_object($log_name)){
				$this->log_name = $log_name->getLogFileName();
			} else{
				if (is_string($log_name) && isset($log_name)){
					$this->log_name = $log_name;
				}
			}

		} catch(Exception $e) {
			error_log($e);
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Constructor Exception: ' .$e);
		}
   }

   function __destruct() {
   		
   }
   

	function send_email($to,$subject,$message,$attachments=array(),$reply_email=null)
	{
		try {
			//global $WPBackitup;
			if($to) {

				$from_email = get_bloginfo( 'admin_email' );
				$headers[] = 'Content-type: text/html';
				$headers[] = 'From: WPBackItUp <'. $from_email .'>';

				if (null!=$reply_email) {
					$headers[] = 'Reply-To: <'. $reply_email .'>';
				}

				$rtn_val = wp_mail( $to, $subject, nl2br( $message ), $headers, $attachments );
				// No addresses in the logs (IR-04 9.5).
				$this->log_mail_result( $to, $rtn_val );
			}

		} catch(Exception $e) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Send Email Exception:'.$e);
		}

	}

	/**
	 * Number of recipients in a wp_mail() "to" value (a comma-separated string or an array).
	 *
	 * @param string|array $to Recipients.
	 * @return int
	 */
	private static function recipient_count( $to ) {
		$list = is_array( $to ) ? $to : explode( ',', (string) $to );
		return count( array_filter( array_map( 'trim', $list ), 'strlen' ) );
	}

	/**
	 * Log the outcome of wp_mail(): the recipient count when it returned true, otherwise its return code.
	 * No addresses, headers or subject (IR-04 9.5).
	 *
	 * @param string|array $to      Recipients.
	 * @param mixed        $rtn_val wp_mail() return value.
	 */
	private function log_mail_result( $to, $rtn_val ) {
		if ( true === $rtn_val ) {
			WPBackItUp_Logger::log_info( $this->log_name, __METHOD__, 'EMail sent to ' . self::recipient_count( $to ) . ' recipient(s)' );
		} else {
			WPBackItUp_Logger::log_error( $this->log_name, __METHOD__, 'EMail not sent. Return Code:' . wp_json_encode( $rtn_val ) );
		}
	}

	function send_email_v2($to,$subject,$message,$attachments=array(),$from_name=null,$from_email=null,$reply_email=null)
	{
		try {

			if($to) {

				// No line breaks in the name or the addresses used in headers (sanitize_text_field() strips them) (101).
				$from_name = is_string( $from_name ) ? sanitize_text_field( $from_name ) : '';
				// No commas: wp_mail() splits Reply-To on them (IR4-03).
				$from_name = trim( preg_replace( '/\s*,+\s*/', ' ', $from_name ) );
				if ( '' === $from_name ) {
					$from_name = 'WPBackItUp';
				}

				$headers[] = 'Content-type: text/html';

				// From: an address only when the caller gives a valid one. Otherwise no From address,
				// so wp_mail() uses WordPress's own sender (which SMTP plugins set); no admin_email fallback (101).
				$from_email = is_string( $from_email ) ? sanitize_text_field( $from_email ) : '';
				if ( '' !== $from_email && is_email( $from_email ) ) {
					$headers[] = 'From: ' . $from_name . ' <' . $from_email . '>';
				}

				if ( null !== $reply_email ) {
					$reply_email = is_string( $reply_email ) ? sanitize_text_field( $reply_email ) : '';
					if ( '' !== $reply_email && is_email( $reply_email ) ) {
						$headers[] = 'Reply-To: ' . $from_name . ' <' . $reply_email . '>';
					} else {
						WPBackItUp_Logger::log_error( $this->log_name, __METHOD__, 'Reply-To left out: the address is not valid.' ); // No address (IR-04 9.5).
					}
				}

				// The From name applies only to this message: the filter is removed right after wp_mail().
				$from_name_filter = static function () use ( $from_name ) {
					return $from_name;
				};
				add_filter( 'wp_mail_from_name', $from_name_filter );
				try {
					$rtn_val = wp_mail( $to, $subject, nl2br( $message ), $headers, $attachments );
				} finally {
					remove_filter( 'wp_mail_from_name', $from_name_filter );
				}

				// No addresses or headers (they hold From and Reply-To) in the logs (IR-04 9.5).
				$this->log_mail_result( $to, $rtn_val );

				return $rtn_val;
			}

		} catch(Exception $e) {
			WPBackItUp_Logger::log_error($this->log_name,__METHOD__,'Send Email Exception:'.$e);
			return false;
		}

	}


    //Function for PHP version 5.2
    //Diff Approximation only
    function date_diff_days($date1,$date2 ){

        $date_diff_seconds = $this->date_diff_seconds($date1,$date2 );
        $days = round($date_diff_seconds/86400);
        return $days;
    }

    //Function for PHP version 5.2
    //Diff Approximation only
    function date_diff_seconds($date1,$date2 ){
        // the necessary way using PHP 5.2
        $date1_string = $date1->format('U');
        $date2_string = $date2->format('U');

        // get a difference represented as an int, number of seconds
        $date_diff_seconds = abs($date1_string - $date2_string);

        return $date_diff_seconds;
    }

	function timestamp_diff_seconds($timestamp1,$timestamp2 ){
		// get a difference represented as an int, number of seconds
		$timestamp_diff_seconds = abs($timestamp1 - $timestamp2);

		return $timestamp_diff_seconds;
	}

    function date_diff_array(DateTime $oDate1, DateTime $oDate2) {
        $aIntervals = array(
            'year'   => 0,
            'month'  => 0,
            'week'   => 0,
            'day'    => 0,
            'hour'   => 0,
            'minute' => 0,
            'second' => 0,
        );

        foreach($aIntervals as $sInterval => &$iInterval) {
            while($oDate1 <= $oDate2){
                $oDate1->modify('+1 ' . $sInterval);
                if ($oDate1 > $oDate2) {
                    $oDate1->modify('-1 ' . $sInterval);
                    break;
                } else {
                    $iInterval++;
                }
            }
        }

        return $aIntervals;
    }

	public static function encode_items(&$item, $key)
	{
		//If not string convert to one.
		//If this happens it could be an error on backup job.
		if (!is_string($item)){
			$item = var_export($item,true);
		}

		$item = mb_convert_encoding($item, 'UTF-8', 'ISO-8859-1');
	}

	public static function decode_items(&$item, $key)
	{
		$item = mb_convert_encoding($item, 'ISO-8859-1', 'UTF-8');
	}


	/**
	 * Compare major and minor versions
	 *
	 * @param      $version1
	 * @param      $version2
	 *
	 * @param bool $major_only check only major version
	 *
	 * @return bool  return true when versions are the same
	 */
	public static function is_same_version($version1, $version2,$major_only=false) {
		//Check major and minor versions only

		$version1_array = explode('.', $version1);
		$version2_array = explode('.', $version2);

		if ( isset ($version1_array[0]) && is_numeric($version1_array[0])
			&& isset ($version2_array[0]) && is_numeric($version2_array[0])
		    && isset ($version1_array[1]) && is_numeric($version1_array[1])
		    && isset ($version2_array[1]) && is_numeric($version2_array[1]) ){

			if ($major_only){
				//If major is different
				if ($version1_array[0] === $version2_array[0]) {
					return true;
				}
			} else {
				//If major  or minor version is different
				if ( $version1_array[0] === $version2_array[0] && $version1_array[1] === $version2_array[1] ) {
					return true;
				}
			}

		}

		return false;
	}


	/**
	 * Search an array for a value using offset as starting position.
	 * Method returns key of where value was found
	 *
	 * @param $search_value value to search for
	 * @param $search_array array to search
	 * @param int $offset starting position for search
	 *
	 * @return bool|int  false or key(element) where value was found
	 */
	public static function strposa($search_value, $search_array, $offset=0) {
		if(!is_array($search_array)) return false;

		foreach($search_array  as $key=>$query) {
			if (!empty($query)){
				$pos = strpos($query,$search_value,$offset);
				if ($pos!==false) return $key;
			}
		}

		return false;
	}

	/**
	 * Case in-sensitive array_search() with partial matches
	 *
	 * @param string $needle   The string to search for.
	 * @param array  $haystack The array to search in.
	 *
	 * @return bool|int
	 */
	public static function array_find($needle, array $haystack) {

		foreach ($haystack as $key => $value) {
			if (false !== stripos($needle, $value)) {
				return $key;
			}
		}
		return false;

	}

	/**
	 * Get WPBAckItUp Option Value
	 * - Prefix with namespace
	 *
	 * @param      $option_name
	 * @param bool $default Default Value: False
	 *
	 * @return mixed
	 */
	public static function get_option($option_name,$default=false){
		return  get_option( WPBACKITUP__NAMESPACE . '_' . $option_name,$default);
	}


	/**
	 *  Set option value
	 *    -- Prefix with namespace
	 *
	 * @param $option_name
	 * @param $value
	 *
	 * @return bool True on succes/False on Failure
	 */
	public static function set_option($option_name, $value) {
		$option_name = WPBACKITUP__NAMESPACE .'_' .$option_name;
		return update_option($option_name,$value);
	}

	/**
	 *  Delete option value
	 *    -- Prefix with namespace
	 *
	 * @param $option_name
	 *
	 * @return bool True on succes/False on Failure
	 */
	public static function delete_option($option_name) {
		$option_name = WPBACKITUP__NAMESPACE .'_' .$option_name;
		return delete_option($option_name);
	}

	//Pretty= Pretty version of anchor
	//Page = page to link to
	//content = Widget Name(where)
	//term = pinpoint where in widget
	public static function get_anchor_with_utm($pretty, $page, $content = null, $term = null,$domain=WPBACKITUP__SECURESITE_URL){

		$medium='plugin'; //Campaign Medium
		$source=WPBACKITUP__NAMESPACE;

		$campaign='lite';
		$wpbackitup_license= new WPBackItUp_License();
		if ($wpbackitup_license->is_license_active()) $campaign='premium';

		$utm_url = $domain .'/' .$page .'/?utm_medium=' .$medium . '&utm_source=' .$source .'&utm_campaign=' .$campaign;

		if (!empty($content)){
			$utm_url .= '&utm_content=' .$content;
		}

		if (!empty($term)){
			$utm_url .= '&utm_term=' .$term;
		}

		$anchor = sprintf('<a href="'.$utm_url .'" target="_blank">%s</a>',$pretty);
		return $anchor;

	}


	/**
	 * Header version of the Community plugin ("Version:" line), read once per request.
	 *
	 * @return string
	 */
	public static function header_version() {
		static $version = null;
		if ( null === $version ) {
			$data    = get_file_data( WPBACKITUP__PLUGIN_FILE_PATH, array( 'Version' => 'Version' ) );
			$version = isset( $data['Version'] ) ? (string) $data['Version'] : '';
		}
		return $version;
	}

	/**
	 * Asset version for wp_register_script()/wp_enqueue_style() (F2, 037).
	 *
	 * Between releases the header version ends in "-dev" and stays the same across dev deploys,
	 * so browsers keep stale assets. A "-dev" version uses the file's modification time instead;
	 * a release version returns $release_version unchanged.
	 *
	 * @param string      $file_path       Absolute path of the asset file.
	 * @param string      $release_version Version used for releases (and when the file is missing).
	 * @param string|null $header_version  Header version to test; null reads the Community header.
	 * @return string
	 */
	public static function asset_version( $file_path, $release_version, $header_version = null ) {
		if ( null === $header_version ) {
			$header_version = self::header_version();
		}
		if ( '-dev' !== substr( (string) $header_version, -4 ) ) {
			return $release_version;
		}
		$mtime = file_exists( $file_path ) ? filemtime( $file_path ) : false;
		return false === $mtime ? $release_version : (string) $mtime;
	}

	/**
	 * Is the premium plugin active
	 *
	 * @return bool
	 */
	public static function is_premim_active() {
		return is_plugin_active( 'wp-backitup-premium/wp-backitup-premium.php' );
	}

	/**
	 *  Is null or empty function
	 * @param $string
	 *
	 * @return bool
	 */
	public static function is_null_or_empty ($string){
		if (is_null($string) || empty($string)) return true;
		else false;
	}

	/**
	 * generate UUID using WP function if exists
	 *
	 * @return string
	 */
	public static function generate_uuid4() {
		if ( function_exists('wp_generate_uuid4')) {
			return wp_generate_uuid4();
		} else {
			return sprintf( '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
				wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ),
				wp_rand( 0, 0xffff ),
				wp_rand( 0, 0x0fff ) | 0x4000,
				wp_rand( 0, 0x3fff ) | 0x8000,
				wp_rand( 0, 0xffff ),
				wp_rand( 0, 0xffff ),
				wp_rand( 0, 0xffff )
			);
		}
	}

	/**
	 * is string valid json
	 *
	 * @param $string
	 *
	 * @return bool
	 */
	public static function isJSON($string){
		return is_string($string) && is_array(json_decode($string, true)) ? true : false;
	}
}

