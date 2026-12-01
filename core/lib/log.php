<?php
namespace core\lib;

use core\lib\config as config;

class log{
    static private $_log;

    static public function init(){
        $storeType=config::getConfig('TYPE','log');

        if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/',$storeType)){
            throw new \Exception('Invalid log driver');
        }

        $logClass='\core\drive\log\\'.$storeType;
        self::$_log=new $logClass();
    }

    static public function writeLog($message,string $fileName='log'){
        if(!is_object(self::$_log)){
            self::init();
        }
        if(!method_exists(self::$_log,'log')){
            throw new \Exception('Invalid log driver');
        }
        return self::$_log->log($message,$fileName);
    }
}
