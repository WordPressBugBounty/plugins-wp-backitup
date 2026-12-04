<?php

class WPBackItUp_Mutex {

	private $log_name= 'debug_mutex';
	private $writeablePath = '';
	private $lockName = '';
	private $fileHandle = null;

    public function __construct($lockName, $writeablePath = null){
        $this->lockName = preg_replace('/[^a-zA-Z0-9]/', '', $lockName);

	    if($writeablePath == null){
            $this->writeablePath = WPBACKITUP__PLUGIN_PATH . '/logs';
        } else {
            $this->writeablePath = $writeablePath;
        }
    }

	function __destruct() {
		if (null!=$this->fileHandle){
			$this->releaseLock();
		}
	}

	public function lock($wait = false, $maxTime = 10){
        $locked = false;
        $timeAsleep = 0;
        do{
            $locked = $this->attemptLock();
            if(!$locked && $wait){
                sleep(1);
                $timeAsleep +=1;
            }
        } while(!$locked && $wait && $timeAsleep <= $maxTime);

        return $locked;
    }

    private function attemptLock(){
        $lockFilePath = $this->getLockFilePath();
        WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin:' .$lockFilePath);
        if (PHP_OS == 'WINNT'){
            if(file_exists($lockFilePath)){
				wp_delete_file( $lockFilePath );
				$unlinked = ! file_exists( $lockFilePath );
                if(!$unlinked) return false; //locked
            }
        }

        $fileHandle = $this->getFileHandle();
	    WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'File Handle:' .var_export($fileHandle,true));

        if(!$fileHandle){
            return false;
        } else {
            return true;
        }
    }

    public function getFileHandle(){
        if(!$this->fileHandle){
            // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- flock() process lock; WP_Filesystem has no file locking.
            $this->fileHandle = @fopen($this->getLockFilePath(), 'a+');
            if($this->fileHandle){
                if (PHP_OS == 'WINNT'){
                    fwrite($this->fileHandle, "A");
                    if(flock($this->fileHandle, LOCK_SH)){
                        rewind($this->fileHandle);
                        $contents = fread($this->fileHandle, 2);
                        if($contents != 'A'){
                            flock($this->fileHandle, LOCK_UN);
                            fclose($this->fileHandle);
                            $this->fileHandle = null;
                            return false;
                        }
                    } else {
                        fclose($this->fileHandle);
                        return false;
                    }
                } else {
                    if(flock($this->fileHandle, LOCK_EX | LOCK_NB)){

                    } else {
                        fclose($this->fileHandle);
                        return false;
                    }
                }

            }
            // phpcs:enable
        }
        return $this->fileHandle;
    }

	/**
	 * release exclusive lock on file
	 *
	 * @return bool
	 */
	public function releaseLock(){
	    WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Begin');

        $close_rtn=true;

	    $fh = $this->fileHandle;
	    WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'File Handle:' .var_export($fh,true));

        if (null!=$fh && is_resource($fh) && get_resource_type($fh) === 'stream') {
            $flock_rtn = @flock($fh, LOCK_UN);
            WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Flock Unlock:' .var_export($flock_rtn,true));

            $close_rtn = @fclose($fh); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the flock() handle; result is returned.
            WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'Close File:' .var_export($close_rtn,true));
        } elseif (null!=$fh) {
            WPBackItUp_Logger::log_info($this->log_name,__METHOD__,'File Handle is invalid - skipping flock/fclose operations');
        }

	    //delete file & release reference
        $lock_file =$this->getLockFilePath();
        if (file_exists($lock_file)){
			wp_delete_file( $lock_file );
        }

	    $this->fileHandle = null;

        return $close_rtn;
    }

    public function getLockFilePath(){
        return $this->writeablePath . DIRECTORY_SEPARATOR . $this->lockName . '.lock';
    }

    public function isLocked(){
        $lock = $this->attemptLock();

        if($lock){
            $this->releaseLock();
            return false;
        }else{
            return true;
        }
    }
}