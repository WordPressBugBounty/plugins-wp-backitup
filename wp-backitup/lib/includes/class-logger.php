<?php if (!defined ('ABSPATH')) die('No direct access allowed (logger)');

if( !class_exists( 'Logger' ) ) {
    require_once( WPBACKITUP__PLUGIN_PATH .'/vendor/KLogger/Logger.php' );
}

if( !class_exists( 'LogLevel' ) ) {
    require_once( WPBACKITUP__PLUGIN_PATH .'/vendor/KLogger/LogLevel.php' );
}

/**
 * WP BackItUp  - Logger System Class
 *
 * @package WP BackItUp
 * @author  Chris Simmons <chris.simmons@wpbackitup.com>
 * @link    http://www.wpbackitup.com
 *
 */

class WPBackItUp_Logger {

    /**
     * logger
     * @var mixed
     */
	private static $logger;

	/**
	 * Log names that could not be opened or written this request (N6): skip them, never retry.
	 *
	 * @var array
	 */
	private static $unavailable = array();

	/**
	 * Keys whose values must never reach a log (Final Sweep LH-1, N14): array keys,
	 * request fields, usermeta keys (meta_key) and option names whose values are
	 * secret or personal data (option_name, IR-03).
	 * REVIEW RULE (CLAUDE.md): any new secret stored in job meta, options or requests
	 * must be added here.
	 *
	 * @var string[]
	 */
	private static $redact_keys = array(
		'user_pass',
		'user_activation_key',
		'session_tokens',
		'run_task_token',
		'folder_secret',
		'license',
		'license_key',
		'wpbackitup_license_key',
		'_wpnonce',
		'security',
		'nonce',
		'token',
		'customer_name',
		'customer_email',
		'license_customer_name',
		'license_customer_email',
		'license_name',
		'license_email',
		'user_email',
		'notification_email',
		'support_email',
		'wp-backitup_license_key',
		'wp-backitup_license_customer_email',
		'wp-backitup_license_customer_name',
		'wp-backitup_notification_email',
		'wp-backitup_support_email',
	);

	/**
	 * True when $key is on the redact list: callers that log "key: value" text log the name only (IR-04 9.5).
	 *
	 * @param string $key Array key, option name or setting name.
	 * @return bool
	 */
	public static function is_redacted_key( $key ) {
		return in_array( (string) $key, self::$redact_keys, true )
			|| in_array( WPBACKITUP__NAMESPACE . '_' . (string) $key, self::$redact_keys, true );
	}

	/**
	 * Remove the values of sensitive keys from a log message before it is written.
	 * Handles var_export/print_r, serialized (also SQL-escaped), JSON and query-string
	 * shapes, scalar or nested values, and usermeta and options rows
	 * (meta_key/meta_value, option_name/option_value).
	 * Messages without any listed key are returned unchanged.
	 *
	 * @param mixed $message Message (only strings are changed).
	 * @return mixed
	 */
	private static function redact( $message ) {
		if ( ! is_string( $message ) || '' === $message ) {
			return $message;
		}
		$found = false;
		foreach ( self::$redact_keys as $k ) {
			if ( false !== strpos( $message, $k ) ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			return $message;
		}
		try {
			$quoted = array();
			foreach ( self::$redact_keys as $k ) {
				$quoted[] = preg_quote( $k, '/' );
			}
			$keys = implode( '|', $quoted );
			$q    = '\\\\{0,3}[\'"]'; // A quote, optionally backslash-escaped (SQL logs).

			// usermeta and options rows: the secret is in the value column next to a sensitive name column.
			$pairs = array(
				'meta_key'    => 'meta_value', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- column names, not a query.
				'option_name' => 'option_value',
			);
			foreach ( $pairs as $name_col => $value_col ) {
				$message = preg_replace_callback(
					'/(' . $q . $name_col . $q . '\s*(?:=>|:)\s*' . $q . '(?:' . $keys . ')' . $q . '\s*,?\s*' . $q . $value_col . $q . '\s*(?:=>|:)\s*)/',
					function ( $m ) {
						return $m[1] . '__WPB_REDACT_NEXT__';
					},
					$message
				);
				$message = preg_replace_callback(
					'/(s:' . strlen( $name_col ) . ':' . $q . $name_col . $q . ';s:\d+:' . $q . '(?:' . $keys . ')' . $q . ';s:' . strlen( $value_col ) . ':' . $q . $value_col . $q . ';)/',
					function ( $m ) {
						return $m[1] . '__WPB_REDACT_NEXT__';
					},
					$message
				);
			}

			// key => value / "key": value (var_export, print_r, JSON). Mark the value start.
			$message = preg_replace(
				'/((?<![A-Za-z0-9_])' . $q . '(?:' . $keys . ')' . $q . '\s*(?:=>|:)\s*)/',
				'$1__WPB_REDACT_NEXT__',
				$message
			);
			// print_r usermeta and options rows: [meta_key] => session_tokens, then [meta_value] => ... on the next line.
			$message = preg_replace( '/(\[(?:meta_key|option_name)\] => (?:' . $keys . ')\s*\n\s*\[(?:meta_value|option_value)\] => )/', '$1__WPB_REDACT_LINE__', $message );
			// print_r: [key] => value (to the end of the line, or a nested Array/Object block).
			$message = preg_replace( '/(\[(?:' . $keys . ')\] => )/', '$1__WPB_REDACT_LINE__', $message );
			// Serialized: s:N:"key"; then the value.
			$message = preg_replace(
				'/(s:\d+:' . $q . '(?:' . $keys . ')' . $q . ';)/',
				'$1__WPB_REDACT_NEXT__',
				$message
			);
			$message = self::redact_marked_values( $message );

			// Query strings: key=value up to & or whitespace or a quote; nested keys too (key[a][b]=, key%5Ba%5D=).
			$message = preg_replace( '/((?:^|[?&\s])(?:' . $keys . ')(?:(?:\[|%5B)[^=&\s]*)?=)[^&\s\'"]*/i', '$1[redacted]', $message );
		} catch ( Throwable $e ) {
			return '[log message withheld: redaction failed]';
		}
		return $message;
	}

	/**
	 * Replace the value that follows each __WPB_REDACT_NEXT__ marker with [redacted].
	 * A value is a quoted string (escapes honoured), a serialized scalar or array
	 * (lengths honoured), a balanced array/object (var_export or JSON), or a bare token.
	 *
	 * @param string $s Message with markers.
	 * @return string
	 */
	private static function redact_marked_values( $s ) {
		$out = '';
		$pos = 0;
		while ( preg_match( '/__WPB_REDACT_(NEXT|LINE)__/', $s, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
			$i     = $m[0][1];
			$out  .= substr( $s, $pos, $i - $pos );
			$start = $i + strlen( $m[0][0] );
			$end   = 'LINE' === $m[1][0] ? self::line_value_end( $s, $start ) : self::value_end( $s, $start );
			$out  .= 'LINE' === $m[1][0] ? '[redacted]' : self::redacted_like( substr( $s, $start, $end - $start ) );
			$pos   = $end;
		}
		return $out . substr( $s, $pos );
	}

	/**
	 * End of a print_r value: a nested "Array (" / "… Object (" block, or the rest of the line.
	 *
	 * @param string $s Message.
	 * @param int    $p Start offset.
	 * @return int
	 */
	private static function line_value_end( $s, $p ) {
		if ( preg_match( '/\G(?:Array|[A-Za-z_\\\\]+ Object)\s*\(/', $s, $m, 0, $p ) ) {
			return self::balanced_end( $s, $p + strlen( $m[0] ) - 1, '(', ')' );
		}
		$eol = strpos( $s, "\n", $p );
		return false === $eol ? strlen( $s ) : $eol;
	}

	/**
	 * Placeholder that keeps the value's outer shape (quotes / serialized prefix).
	 *
	 * @param string $v Original value text.
	 * @return string
	 */
	private static function redacted_like( $v ) {
		if ( preg_match( '/^(s:)\d+(:(\\\\{0,3})")/', $v, $m ) ) {
			return 's:10:' . $m[3] . '"[redacted]' . $m[3] . '"';
		}
		if ( preg_match( '/^(\\\\{0,3})([\'"])/', $v, $m ) ) {
			return $m[1] . $m[2] . '[redacted]' . $m[1] . $m[2];
		}
		return '[redacted]';
	}

	/**
	 * Offset just past the value that starts at $p in $s.
	 *
	 * @param string $s Message.
	 * @param int    $p Start offset.
	 * @return int
	 */
	private static function value_end( $s, $p ) {
		$n = strlen( $s );
		// Serialized string s:N:"...": use the declared length, falling back to the next unescaped quote.
		if ( preg_match( '/\Gs:(\d+):(\\\\{0,3})"/', $s, $m, 0, $p ) ) {
			$open = $p + strlen( $m[0] );
			$tail = $m[2] . '";';
			// Walk N bytes of the original string; in escaped text (SQL logs) "\x" is one byte.
			$i    = $open;
			$left = (int) $m[1];
			while ( $left > 0 && $i < $n ) {
				$i += ( '' !== $m[2] && '\\' === $s[ $i ] ) ? 2 : 1;
				--$left;
			}
			if ( substr( $s, $i, strlen( $tail ) ) === $tail ) {
				return $i + strlen( $tail ) - 1; // Keep the trailing ';'.
			}
			$close = strpos( $s, $tail, $open );
			return false === $close ? $n : $close + strlen( $tail ) - 1;
		}
		// Serialized array a:N:{...} or object O:..:{...}: balanced braces, skipping serialized strings.
		if ( preg_match( '/\G(?:a|O):[^{]*\{/', $s, $m, 0, $p ) ) {
			return self::balanced_end( $s, $p + strlen( $m[0] ) - 1, '{', '}' );
		}
		// Quoted string with backslash escapes ('...' or "..." or \"...\").
		if ( preg_match( '/\G(\\\\{0,3})([\'"])/', $s, $m, 0, $p ) ) {
			$quote = $m[1] . $m[2];
			$i     = $p + strlen( $quote );
			while ( $i < $n ) {
				if ( '' === $m[1] && '\\' === $s[ $i ] ) {
					$i += 2;
					continue;
				}
				if ( substr( $s, $i, strlen( $quote ) ) === $quote ) {
					return $i + strlen( $quote );
				}
				++$i;
			}
			return $n;
		}
		// var_export / print_r array or object, JSON object/array: balanced brackets.
		if ( preg_match( '/\G(?:\\\\?[A-Za-z_\\\\]+::__set_state\(|\(object\)\s*)?array\s*\(/', $s, $m, 0, $p ) ) {
			$end = self::balanced_end( $s, $p + strlen( $m[0] ) - 1, '(', ')' );
			return ( '(' === substr( $m[0], -1 ) && false !== strpos( $m[0], '__set_state(' ) ) ? min( $n, $end + 1 ) : $end;
		}
		if ( $p < $n && ( '{' === $s[ $p ] || '[' === $s[ $p ] ) ) {
			return self::balanced_end( $s, $p, $s[ $p ], '{' === $s[ $p ] ? '}' : ']' );
		}
		// Bare token (numbers, true/false/NULL, unquoted print_r values) up to a delimiter.
		if ( preg_match( '/\G[^,;\n\r)}\]]*/', $s, $m, 0, $p ) ) {
			return $p + strlen( $m[0] );
		}
		return $p;
	}

	/**
	 * Offset just past the bracket that closes the one at $open, ignoring brackets
	 * inside quoted strings.
	 *
	 * @param string $s     Message.
	 * @param int    $open  Offset of the opening bracket.
	 * @param string $left  Opening bracket.
	 * @param string $right Closing bracket.
	 * @return int
	 */
	private static function balanced_end( $s, $open, $left, $right ) {
		$n     = strlen( $s );
		$depth = 0;
		$quote = '';
		for ( $i = $open; $i < $n; $i++ ) {
			$c = $s[ $i ];
			if ( '' !== $quote ) {
				if ( '\\' === $c ) {
					++$i;
					continue;
				}
				if ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '\'' === $c || '"' === $c ) {
				$quote = $c;
			} elseif ( $c === $left ) {
				++$depth;
			} elseif ( $c === $right ) {
				--$depth;
				if ( 0 === $depth ) {
					return $i + 1;
				}
			}
		}
		return $n;
	}

	/**
	 * Mark a log as unavailable for this request and report it at most once per hour per log name.
	 * Logging must never take the site down (N6).
	 *
	 * @param string    $log_name Log name (without the hash).
	 * @param Throwable $e        The failure.
	 */
	private static function mark_unavailable( $log_name, $e ) {
		if ( isset( self::$unavailable[ $log_name ] ) ) {
			return;
		}
		self::$unavailable[ $log_name ] = true;
		try {
			$key = 'wpbackitup_log_fail_' . md5( $log_name );
			if ( function_exists( 'get_transient' ) && false === get_transient( $key ) ) {
				set_transient( $key, 1, HOUR_IN_SECONDS );
				error_log( 'WPBackItUp: plugin log unavailable (' . $log_name . '); logging to it is skipped, next report in an hour: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- one line per log name per hour.
			}
		} catch ( Throwable $t ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- reporting must never fail the request.
		}
	}

	/**
	 * A log value as text, so KLogger never gets an object or array (a TypeError on PHP 8 that turned the
	 * log off for an hour) and redact() sees it (056 F4). Null and strings are unchanged.
	 *
	 * @param mixed $value Value to log.
	 * @return string|null
	 */
	private static function to_text( $value ) {
		if ( null === $value || is_string( $value ) ) {
			return $value;
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			$text = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- fallback before WordPress loads.
			return false === $text ? print_r( $value, true ) : $text; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- log text.
		}
		return (string) $value;
	}

	/**
	 *  Write messages to the log
	 *
	 * @param      $log_name Log Name
	 * @param      $message  Log Message (Array or object)
	 */
	public static function log($log_name,$message) {
		try {
            if(self::is_logging() === true) {
				$message = self::to_text( $message );
				self::write(
					$log_name,
					function ( $logger ) use ( $message ) {
						$logger->log( LogLevel::DEBUG, self::redact( $message ) );
					}
				);
            }
		} catch ( Throwable $e ) {
			self::mark_unavailable( $log_name, $e );
		}
	}

	/**
	 *  Write informational messages to the log
	 *
	 * @param $log_name Log Name
	 * @param $function Name of calling function(__METHOD__)
	 * @param $message Log Message (Array or object)
	 * @param null $additional_message  (string or array - arrays will be JSON encoded)
	 */
	public static function log_info($log_name, $function, $message, $additional_message = null ) {

		try {
            if(self::is_logging() === true) {
				// Every value reaches KLogger (and redaction) as a string (056 F4).
				$message            = self::to_text( $message );
				$additional_message = self::to_text( $additional_message );
				self::write(
					$log_name,
					function ( $logger ) use ( $function, $message, $additional_message ) {
						$logger->log_info( $function, self::redact( $message ), self::redact( $additional_message ) );
					}
				);
            }

		} catch ( Throwable $e ) {
			self::mark_unavailable( $log_name, $e );
		}
	}

	/**
	 *  Write error messages to the log
	 *
	 * @param string $log_name Log Name
	 * @param string $function Name of calling function(__METHOD__)
	 * @param string $message Log Message (Array or object)
	 * @param string $additional_message  (string or array - arrays will be JSON encoded)
	 */
	public static function log_error($log_name, $function,$message,$additional_message=null) {

		try {
            if(self::is_logging() === true) {
				// Every value reaches KLogger (and redaction) as a string (056 F4).
				$message            = self::to_text( $message );
				$additional_message = self::to_text( $additional_message );
				self::write(
					$log_name,
					function ( $logger ) use ( $function, $message, $additional_message ) {
						$logger->log_error( $function, self::redact( $message ), self::redact( $additional_message ) );
					}
				);
            }
		} catch ( Throwable $e ) {
			self::mark_unavailable( $log_name, $e );
		}
	}

	/**
	 *  Write warning messages to the log
	 *
	 * @param $log_name Log Name
	 * @param $function Name of calling function(__METHOD__)
	 * @param $message Log Message (Array or object)
	 * @param null $additional_message  (string or array - arrays will be JSON encoded)
	 */
	public static function log_warning($log_name, $function,$message,$additional_message=null) {

		try {
            if(self::is_logging() === true) {
				// Every value reaches KLogger (and redaction) as a string (056 F4).
				$message            = self::to_text( $message );
				$additional_message = self::to_text( $additional_message );
				self::write(
					$log_name,
					function ( $logger ) use ( $function, $message, $additional_message ) {
						$logger->log_warning( $function, self::redact( $message ), self::redact( $additional_message ) );
					}
				);
            }

		} catch ( Throwable $e ) {
			self::mark_unavailable( $log_name, $e );
		}
	}

    /**
     *  Write system information to the log
     *
     * @param $log_name
     *
     */
    public static function log_sysinfo($log_name) {
        global $wpdb;

        try{
                if(self::is_logging() === true) {
                    $wpbackitup_license = new WPBackItUp_License();

                    // get the logger
                    $logger = self::getLogger($log_name);
				if ( null === $logger ) {
					return null;
				}

                    $logger->log(LogLevel::DEBUG, "\n**SYSTEM INFO**");

                    $logger->log(LogLevel::DEBUG, "\n--WPBackItUp Info--");

                    $logger->log(LogLevel::DEBUG, "WPBACKITUP License Active: " . ($wpbackitup_license->is_license_active() ? 'true' : 'false'));
                    $prefix = 'WPBACKITUP';
                    foreach (get_defined_constants() as $key => $value) {
                        if (substr($key, 0, strlen($prefix)) == $prefix) {
                            $logger->log(LogLevel::DEBUG, $key . ':' . $value);
                        }
                    }

                    $logger->log(LogLevel::DEBUG, "\n--Site Info--");
                    $logger->log(LogLevel::DEBUG, 'Site URL:' . site_url());
                    $logger->log(LogLevel::DEBUG, 'Home URL:' . home_url());
                    $logger->log(LogLevel::DEBUG, 'Multisite:' . (is_multisite() ? 'Yes' : 'No'));

                    $logger->log(LogLevel::DEBUG, "\n--Wordpress Info--");
                    $logger->log(LogLevel::DEBUG, "Wordpress Version:" . get_bloginfo('version'));
                    $logger->log(LogLevel::DEBUG, 'Language:' . (defined('WPLANG') && WPLANG ? WPLANG : 'en_US'));
                    $logger->log(LogLevel::DEBUG, 'DB_HOST:' . DB_HOST);
                    $logger->log(LogLevel::DEBUG, 'Table Prefix:' . 'Length: ' . strlen($wpdb->prefix) . '   Status: ' . (strlen($wpdb->prefix) > 16 ? 'ERROR: Too long' : 'Acceptable'));
                    $logger->log(LogLevel::DEBUG, 'WP_DEBUG:' . (defined('WP_DEBUG') ? WP_DEBUG ? 'Enabled' : 'Disabled' : 'Not set'));
                    $logger->log(LogLevel::DEBUG, 'Memory Limit:' . WP_MEMORY_LIMIT);

                    $logger->log(LogLevel::DEBUG, "\n--WordPress Active Plugins--");
                    // Check if get_plugins() function exists. This is required on the front end of the
                    // site, since it is in a file that is normally only loaded in the admin.
                    if (!function_exists('get_plugins')) {
                        require_once ABSPATH . 'wp-admin/includes/plugin.php';
                    }

                    $plugins = get_plugins();
                    $active_plugins = get_option('active_plugins', array());
                    foreach ($plugins as $plugin_path => $plugin) {
                        if (!in_array($plugin_path, $active_plugins)) continue;

                        $logger->log(LogLevel::DEBUG, $plugin['Name'] . ': ' . $plugin['Version']);
                    }

                    // WordPress inactive plugins
                    $logger->log(LogLevel::DEBUG, "\n" . '--WordPress Inactive Plugins--');

                    foreach ($plugins as $plugin_path => $plugin) {
                        if (in_array($plugin_path, $active_plugins))
                            continue;

                        $logger->log(LogLevel::DEBUG, $plugin['Name'] . ': ' . $plugin['Version']);
                    }

                    $logger->log(LogLevel::DEBUG, "\n--Server Info--");
                    $logger->log(LogLevel::DEBUG, 'PHP Version:' . PHP_VERSION);
                    $logger->log( LogLevel::DEBUG, 'Webserver Info:' . ( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '' ) );
                    $logger->log(LogLevel::DEBUG, 'MySQL Version:' . $wpdb->db_version());

                    $logger->log(LogLevel::DEBUG, "\n--PHP Info--");
                    $logger->log(LogLevel::DEBUG, "PHP Info:" . phpversion());
                    $logger->log(LogLevel::DEBUG, "Operating System:" . php_uname());

                    if (@ini_get('safe_mode') || strtolower(@ini_get('safe_mode')) == 'on') {
                        $logger->log(LogLevel::DEBUG, "PHP Safe Mode: On");
                    } else {
                        $logger->log(LogLevel::DEBUG, "PHP Safe Mode: Off");
                    }

                    if (@ini_get('sql.safe_mode') || strtolower(@ini_get('sql.safe_mode')) == 'on') {
                        $logger->log(LogLevel::DEBUG, "SQL Safe Mode: On");
                    } else {
                        $logger->log(LogLevel::DEBUG, "SQL Safe Mode: Off");
                    }
                    $logger->log(LogLevel::DEBUG, "Script Max Execution Time:" . ini_get('max_execution_time'));
                    $logger->log(LogLevel::DEBUG, 'Memory Limit:' . ini_get('memory_limit'));
                    $logger->log(LogLevel::DEBUG, 'Upload Max Size:' . ini_get('upload_max_filesize'));
                    $logger->log(LogLevel::DEBUG, 'Post Max Size:' . ini_get('post_max_size'));
                    $logger->log(LogLevel::DEBUG, 'Upload Max Filesize:' . ini_get('upload_max_filesize'));
                    $logger->log(LogLevel::DEBUG, 'Max Input Vars:' . ini_get('max_input_vars'));
                    $logger->log(LogLevel::DEBUG, 'Display Errors:' . (ini_get('display_errors') ? 'On (' . ini_get('display_errors') . ')' : 'N/A'));
                    $logger->log(LogLevel::DEBUG, 'Curl Installed:' . (function_exists('curl_version') ? 'True' : 'False'));

                    $logger->log(LogLevel::DEBUG, "\n**END SYSTEM INFO**");
                }
		} catch ( Throwable $e ) {
			self::mark_unavailable( $log_name, $e );
        }
    }

    /**
     * Write memory information to the log.
     *
     * @param $log_name
     *
     */
    private static function log_memory_info($log_name){
        try{
            if(self::is_logging() === true) {
                $memory_usage = memory_get_usage();
                $memory_peak_usage = memory_get_peak_usage();
                $memory_limit = ini_get('memory_limit');

                // get the logger
                $logger = self::getLogger($log_name);
				if ( null === $logger ) {
					return null;
				}

                $logger->log(LogLevel::DEBUG, "\n**MEMORY USAGE INFO**");
                $logger->log(LogLevel::DEBUG, 'Memory in use: ' . $memory_usage . ' (' . $memory_usage / 1024 / 1024 . ' Mb)');
                $logger->log(LogLevel::DEBUG, 'Peak usage: ' . $memory_peak_usage . ' (' . $memory_peak_usage / 1024 / 1024 . ' Mb)');
                $logger->log(LogLevel::DEBUG, 'Memory limit: ' . $memory_limit . ' (' . $memory_limit / 1024 / 1024 . ' Mb)');
                $logger->log(LogLevel::DEBUG, "\n**END MEMORY USAGE INFO**");
            }
		} catch ( Throwable $e ) {
			self::mark_unavailable( $log_name, $e );
        }
    }


	/**
	 * File name (and cache key) for a log name: "<log name>_<hash>", the hash changing every hour.
	 *
	 * @param string $log_name Log name (without the hash).
	 * @return string
	 */
	private static function cache_key( $log_name ) {
		$log_hash_transient_key = 'log_hash_key';
		$log_hash_value         = get_transient( $log_hash_transient_key );
		if ( false === $log_hash_value ) {
			$log_hash_value = wp_generate_password( 32, false, false ); // CSPRNG, not md5( time . wp_rand() ) (static analysis, 051).

			// Expire hash every hour.
			set_transient( $log_hash_transient_key, $log_hash_value, HOUR_IN_SECONDS );
		}

		// Trim long log name just in case.
		return mb_substr( $log_name . '_' . $log_hash_value, 0, 250 );
	}

	/**
	 * Drop the cached logger, open a new one and write once more (closed-handle retry).
	 *
	 * @param string   $log_name Log name.
	 * @param callable $write    Receives the logger.
	 */
	private static function reopen_and_write( $log_name, $write ) {
		unset( self::$logger[ self::cache_key( $log_name ) ] );
		$logger = self::getLogger( $log_name );
		if ( null !== $logger ) {
			$write( $logger );
		}
	}

	/**
	 * Is the logger's file handle still open? At the end of a request PHP may already have closed it (see write()).
	 * KLogger keeps the handle private, so it is read through reflection; if that fails, assume it is open.
	 *
	 * @param Logger $logger KLogger instance.
	 * @return bool
	 */
	private static function handle_open( $logger ) {
		static $prop = null;
		try {
			if ( null === $prop ) {
				$prop = new ReflectionProperty( get_class( $logger ), 'fileHandle' );
				$prop->setAccessible( true );
			}
			$h = $prop->getValue( $logger );
			return is_resource( $h ) && 'stream' === get_resource_type( $h );
		} catch ( Throwable $e ) {
			return true;
		}
	}

	/**
	 * Write through the cached logger, reopening it once if its file handle was closed (F8, 037).
	 *
	 * A cached logger's handle can be closed while the logger is still cached: at the end of a request
	 * PHP runs object destructors in creation order, so a logger created early is closed before a later
	 * object's destructor logs (WPBackItUp_Job::__destruct() releasing its lock writes to debug_job).
	 * PHP 8 then throws "fwrite(): supplied resource is not a valid stream resource".
	 *
	 * @param string   $log_name Log name (without the hash).
	 * @param callable $write    Receives the Logger.
	 * @throws TypeError Any other TypeError (the caller reports it and skips the log).
	 */
	private static function write( $log_name, $write ) {
		$logger = self::getLogger( $log_name );
		if ( null === $logger ) {
			return;
		}
		// Closed already (end-of-request destructors): reopen before writing, so PHP 7.4 never warns (059).
		if ( ! self::handle_open( $logger ) ) {
			self::reopen_and_write( $log_name, $write );
			return;
		}
		try {
			$write( $logger );
		} catch ( TypeError $e ) {
			// PHP 8: fwrite() on a handle closed earlier in the request throws a TypeError (F8, 037).
			if ( false === strpos( $e->getMessage(), 'stream resource' ) ) {
				throw $e;
			}
			self::reopen_and_write( $log_name, $write );
		} catch ( RuntimeException $e ) {
			// PHP 7.4: fwrite() on a closed handle only warns and returns false, and KLogger throws this instead (059).
			// One retry with a fresh handle; a file that really can't be written fails again and is reported as before.
			if ( false === strpos( $e->getMessage(), 'could not be written' ) ) {
				throw $e;
			}
			self::reopen_and_write( $log_name, $write );
		}
	}

	/**
	 *  Get Logger instance
	 *
	 * @param $log_name
     * @param $log_level
	 *
	 * @return mixed
	 */
	private static function getLogger($log_name, $log_level = LogLevel::DEBUG) {
		if ( isset( self::$unavailable[ $log_name ] ) ) {
			return null;
		}
		$base_name = $log_name;
        $path = WPBACKITUP__PLUGIN_PATH .'/logs';

		$log_name = self::cache_key( $base_name );
        $options = array (
            'extension'      => 'log',
            'dateFormat'     => 'Y-m-d G:i:s.u',
            'filename'       => $log_name,
            'flushFrequency' => false,
            'prefix'         => 'log_',
            'logFormat'      => false,
            'appendContext'  => true,
        );

		try{

			if (! isset( self::$logger[$log_name])) {
				self::$logger[$log_name] = $logger = new Logger($path, $log_level, $options);
			}

			return self::$logger[$log_name];

		} catch ( Throwable $e ) {
			self::mark_unavailable( $base_name, $e );
			return null;
		}
	}

    /**
     *  Check if logging is enabled or not
     *
     * @return boolean
     */
	public static function is_logging() {
		// A stored 'false' is off (IR-05; set_logging() stored 'true'/'false' before 2.2.0).
		return in_array( WPBackItUp_Utility::get_option( 'logging', 0 ), array( 1, '1', true, 'true' ), true );
	}

	/**                             PUBLIC METHODS                              	**/

	/**
	 *  close Log file name
	 *
	 * @param $log_name
	 *
	 * @return mixed
	 */
	public static function close($log_name) {
		try{
            if(self::is_logging() === true) {
                $logger = self::getLogger($log_name);
				if ( null === $logger ) {
					return null;
				}
                $logger->close();
				// The cache is keyed by "<log name>_<hash>"; unsetting the bare name left the closed logger cached (F8, 037).
				unset( self::$logger[ self::cache_key( $log_name ) ] );
            }

		} catch ( Throwable $e ) {
			self::mark_unavailable( $log_name, $e );
		}
	}


	/**
	 *  Get Log file name
	 *
	 * @param $log_name
	 *
	 * @return mixed
	 */
	public static function getLogFileName($log_name) {
		try{
            if(self::is_logging() === true) {
                $logger = self::getLogger($log_name);
				if ( null === $logger ) {
					return null;
				}
                return $logger->getLogFileName();
            }

		} catch ( Throwable $e ) {
			self::mark_unavailable( $log_name, $e );
		}
	}

	/**
	 *  Get Logger instance
	 *
	 * @param $log_name
	 *
	 * @return mixed
	 */
	public static function getLogFilePath($log_name) {
		try{
            if(self::is_logging() === true) {
                $logger = self::getLogger($log_name);
				if ( null === $logger ) {
					return null;
				}
                return $logger->getLogFilePath();
            }

		} catch ( Throwable $e ) {
			self::mark_unavailable( $log_name, $e );
		}
	}
}