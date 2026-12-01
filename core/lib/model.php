<?php
namespace core\lib;

use core\lib\config as config;
use core\lib\log as log;

class model extends \Medoo\Medoo{
    public function __construct(){
        $db=config::getAllConfig('database');

        try{
            parent::__construct($db);
        }catch(\Throwable $e){
            $this->reportError($e);

            $message='Database connection failed';
            if(defined('DEBUG') && DEBUG === true){
                $message=$message.': '.$e->getMessage();
            }
            throw new \Exception($message,500);
        }
    }

    private function reportError(\Throwable $e){
        try{
            log::init();
            log::writeLog([
                'type'=>'database',
                'message'=>$e->getMessage(),
                'file'=>$e->getFile(),
                'line'=>$e->getLine()
            ],'error');
        }catch(\Throwable $ignore){
        }
    }
}
