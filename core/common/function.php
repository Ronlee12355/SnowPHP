<?php

function showMsg($var){
    if(!defined('DEBUG') || DEBUG !== true){
        return;
    }
    if(is_bool($var)){
        var_dump($var);
    }elseif(is_null($var)){
        var_dump(null);
    }else{
        echo "<pre style='color:red;font-size:50px;'>".htmlspecialchars(print_r($var,true))."</pre>";
    }
}

function ajaxReturn(int $status,string $message,array $data){
    $result=[
        'status'=>$status,
        'message'=>$message,
        'data'=>$data
    ];
    return json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}

function trimData(string $data):string{
    $data=trim($data);
    $data=htmlspecialchars($data,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    return $data;
}

function inputValue($value,string $type='string'){
    if(is_array($value) || is_object($value)){
        throw new Exception('Array or object input is not allowed here');
    }

    $value=(string)$value;

    switch($type){
        case 'int':
            return intval(trim($value));
        case 'float':
            return (float)trim($value);
        case 'raw':
            return trim($value);
        case 'string':
        default:
            return trim(strip_tags($value));
    }
}

function post(string $name,string $type='string'){
    if(!isset($_POST[$name])){
        throw new Exception("No such value in the post");
    }
    return inputValue($_POST[$name],$type);
}

function get(string $name,string $type='string'){
    if(!isset($_GET[$name])){
        throw new Exception("No such value in the get");
    }
    return inputValue($_GET[$name],$type);
}

function jump(string $url,bool $allowExternal=false){
    $url=str_replace(["\r","\n"],'',$url);

    if($allowExternal === false){
        if(preg_match('/^[a-zA-Z][a-zA-Z0-9+.\-]*:/',$url) || strpos($url,'//') === 0){
            throw new Exception('External jump is not allowed');
        }
    }elseif(!preg_match('/^https?:\/\//i',$url) && strpos($url,'/') !== 0){
        throw new Exception('Invalid jump url');
    }

    header('Location: '.$url,true,302);
    exit();
}

function IS_AJAX(){
    if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'){
        return true;
    }
    return false;
}

function runCommand(array $command,bool $return=true){
    if(!is_callable('exec')){
        return false;
    }

    $command=array_map('escapeshellarg',array_map('strval',$command));
    $line=implode(' ',$command);

    if($return === true){
        return exec($line);
    }
    exec($line);
    return true;
}
