<?php
namespace core\lib;

class config{
    static private $_config=[];

    static public function getConfig(string $name,string $file='config'){
        $config=self::getAllConfig($file);

        if(!array_key_exists($name,$config)){
            throw new \Exception('No Such Config Name In This File');
        }
        return $config[$name];
    }

    static public function getAllConfig(string $file='log'){
        if(isset(self::$_config[$file])){
            return self::$_config[$file];
        }

        if(!preg_match('/^[a-zA-Z0-9_]+$/',$file)){
            throw new \Exception('Invalid config file name');
        }

        $fileName=CORE.'/common/config/'.$file.'.php';
        if(!is_file($fileName)){
            throw new \Exception('No Such File');
        }

        $config=require($fileName);
        if(!is_array($config)){
            throw new \Exception('Config file should return an array');
        }

        self::$_config[$file]=$config;
        return $config;
    }
}
