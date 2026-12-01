<?php
namespace core\drive\log;

use core\lib\config as config;

class file{
    public $path;
    private $filePath;

    public function __construct(){
        $this->path=config::getConfig('PATH','log');
        $this->getFilePath();
    }

    public function log($message,string $fileName='log'){
        if(!preg_match('/^[a-zA-Z0-9_\-]+$/',$fileName)){
            $fileName='log';
        }

        $file=$this->filePath.'/'.$fileName.'.txt';
        $message=date('Y-m-d H:i:s',time()).'  '.json_encode($message,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;
        return file_put_contents($file,$message,FILE_APPEND|LOCK_EX) !== false;
    }

    private function getFilePath(){
        $this->filePath=$this->path.'/'.date('Ymd',time());
        if(!is_dir($this->filePath)){
            mkdir($this->filePath,0750,true);
        }
    }
}
