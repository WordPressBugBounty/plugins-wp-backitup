<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describes task processors
 */
class WPBackItUp_Processors
{
    const CLEANUP           = 'cleanup';
    const FILE_CLEANUP      = 'file_cleanup';
    const DIRECTORY_CLEANUP = 'directory_cleanup';
    const DB_CLEANUP        = 'db_cleanup';
}

// Old class name, kept so current Premium (Processors::DIRECTORY_CLEANUP) keeps working.
// Remove after the Premium pass updates Premium (Backlog).
if ( ! class_exists( 'Processors' ) ) {
	class_alias( 'WPBackItUp_Processors', 'Processors' );
}