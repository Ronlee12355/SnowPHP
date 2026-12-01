<?php
if(version_compare(PHP_VERSION,'7.1','<')){
    die('PHP Version Should Not Be Lower Than 7.1');
}
if(PHP_OS == 'Win'){
    define('SnowPHP',str_replace('\\','/',__DIR__));
}else{
    define('SnowPHP',__DIR__);
}
define('CORE',SnowPHP.'/core');
define('APP',SnowPHP.'/app');
define('PUBLIC',SnowPHP.'/public');
define('RUNTIME',SnowPHP.'/Runtime');

$snowDebug=getenv('SNOW_DEBUG');
if($snowDebug === false || $snowDebug === ''){
    $snowDebug=false;
}else{
    $snowDebug=in_array(strtolower((string)$snowDebug),['1','on','true','yes'],true);
}
define('DEBUG',$snowDebug);
unset($snowDebug);

error_reporting(E_ALL);
ini_set('display_errors',DEBUG ? '1' : '0');
ini_set('log_errors','1');

require SnowPHP.'/vendor/autoload.php';

if(DEBUG){
    $whoops=new \Whoops\Run;
    $whoops->pushHandler(new \Whoops\Handler\PrettyPageHandler);
    $whoops->register();
}

require CORE.'/common/function.php';
require CORE.'/snow.php';
spl_autoload_register('\core\snow::loadAuto');

if(!DEBUG){
    set_exception_handler(function($e){
        try{
            \core\lib\log::init();
            \core\lib\log::writeLog([
                'type'=>get_class($e),
                'message'=>$e->getMessage(),
                'file'=>$e->getFile(),
                'line'=>$e->getLine()
            ],'error');
        }catch(\Throwable $ignore){
        }

        $code=$e->getCode();
        $status=($code >= 400 && $code < 600) ? intval($code) : 500;
        if(!headers_sent()){
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
        }
        if($status === 404){
            echo 'Not Found';
        }elseif($status === 400){
            echo 'Bad Request';
        }elseif($status === 403){
            echo 'Forbidden';
        }else{
            echo 'Internal Server Error';
        }
    });
}

\core\snow::run();
