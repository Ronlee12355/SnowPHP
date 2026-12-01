<?php
namespace core\lib;

use core\lib\config as config;

class route{
    public $module;
    public $control;
    public $action;
    private $_segments=[];

    /*
       /home/index/index?id=5&pid=6
       /index.php/home/index/index
       /snow/home/index/index    (部署在子目录时)
    */
    public function __construct(){
        $this->_segments=$this->parsePath();
        $this->module=$this->segment(0,config::getConfig('MODULE'));
        $this->control=$this->segment(1,config::getConfig('CONTROL'));
        $this->action=$this->segment(2,config::getConfig('ACTION'));
    }

    private function parsePath(){
        $uri=isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/';
        $path=parse_url($uri,PHP_URL_PATH);
        if(!is_string($path)){
            $path='/';
        }

        $path=rawurldecode($path);
        $path=trim($path,'/');

        $scriptName=isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\','/',(string)$_SERVER['SCRIPT_NAME']) : '';
        $base=trim(dirname($scriptName),'/');
        if($base !== '' && $base !== '.'){
            if($path === $base){
                $path='';
            }elseif(strpos($path,$base.'/') === 0){
                $path=substr($path,strlen($base)+1);
            }
        }

        if($path === ''){
            return [];
        }

        $segments=explode('/',$path);
        if(isset($segments[0]) && strtolower($segments[0]) === 'index.php'){
            array_shift($segments);
        }
        return $segments;
    }

    private function segment(int $index,string $default){
        if(!isset($this->_segments[$index]) || $this->_segments[$index] === ''){
            return $default;
        }

        $value=$this->_segments[$index];
        if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/',$value)){
            throw new \Exception('Cannot find the route segment '.$value,404);
        }
        return $value;
    }
}
