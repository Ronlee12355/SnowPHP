<?php
namespace core;

use core\lib\route as route;
use core\lib\config as config;
use core\lib\log as log;

class snow{
    static private $_module;
    static private $_action;
    static private $_control;
    static private $_loaded=[];
    static private $_map=[
        'component\\Upload'=>'component/upload.class.php',
        'component\\Verify'=>'component/verificate.class.php'
    ];
    public $assign=[];

    static public function loadAuto(string $class){
        if(isset(self::$_loaded[$class])){
            return true;
        }

        if(!preg_match('/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff\\\\]*$/',$class)){
            return false;
        }

        if(isset(self::$_map[$class])){
            $file=SnowPHP.'/'.self::$_map[$class];
        }else{
            $file=SnowPHP.'/'.str_replace('\\','/',$class).'.php';
        }

        if(!is_file($file)){
            return false;
        }

        require $file;
        self::$_loaded[$class]=true;
        return true;
    }

    static public function run(){
        date_default_timezone_set(config::getConfig('TIME_ZONE'));
        $route=new route();
        self::$_module=$route->module;
        self::$_control=$route->control;
        self::$_action=$route->action;
        $action=self::$_action;
        $controlFile=APP.'/'.self::$_module.'/controller/'.self::$_control.'Controller.php';

        log::init();

        $logMeg=[
            'module'=>self::$_module,
            'control'=>self::$_control,
            'action'=>self::$_action
        ];

        if(!is_file($controlFile)){
            $logMeg['status']='fail';
            log::writeLog($logMeg);
            throw new \Exception('Cannot find the controller file '.self::$_control,404);
        }

        $ctlClass='\\app\\'.self::$_module.'\\controller\\'.self::$_control.'Controller';
        $ctl=new $ctlClass();

        if(!self::checkAction($ctl,$action)){
            $logMeg['status']='fail';
            log::writeLog($logMeg);
            throw new \Exception('Cannot find the action '.$action,404);
        }

        $logMeg['status']='success';
        log::writeLog($logMeg);
        $ctl->$action();
    }

    static private function checkAction($ctl,string $action){
        if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/',$action)){
            return false;
        }
        if(!method_exists($ctl,$action)){
            return false;
        }

        try{
            $method=new \ReflectionMethod($ctl,$action);
        }catch(\ReflectionException $e){
            return false;
        }

        if(!$method->isPublic() || $method->isStatic() || $method->isConstructor()){
            return false;
        }
        if($method->getDeclaringClass()->getName() !== get_class($ctl)){
            return false;
        }

        return true;
    }

    public function assign($name,$value){
        $this->assign[$name]=$value;
    }

    public function render($viewFile=''){
        if($viewFile !== '' && (!preg_match('/^[a-zA-Z0-9_\/\-]+$/',$viewFile) || strstr($viewFile,'..'))){
            throw new \Exception('Invalid view file',400);
        }

        if($viewFile !== '' && strstr($viewFile,'/')){
            $viewFile=APP.'/'.self::$_module.'/view/'.$viewFile.'.html';
        }elseif($viewFile !== ''){
            $viewFile=APP.'/'.self::$_module.'/view/'.self::$_control.'/'.$viewFile.'.html';
        }else{
            $viewFile=APP.'/'.self::$_module.'/view/'.self::$_control.'/'.self::$_action.'.html';
        }

        if(!is_file($viewFile)){
            throw new \Exception('No such file',404);
        }

        extract($this->assign);
        include $viewFile;
    }
}
