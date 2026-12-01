<?php
    /*
       数据库配置：优先读环境变量，不把密码写进版本库。
       如果机器上不方便设环境变量，可以在 Runtime/config/database.php
       里写一个数组覆盖下面的值，那个文件已经在 .gitignore 里。
    */
    $database=[
        'database_type'=>'mysql',
        'database_name'=>getenv('SNOW_DB_NAME') ?: 'mySite',
        'server'=>getenv('SNOW_DB_SERVER') ?: '127.0.0.1',
        'port'=>getenv('SNOW_DB_PORT') ?: 3306,
        'username'=>getenv('SNOW_DB_USER') ?: 'root',
        'password'=>getenv('SNOW_DB_PASSWORD') ?: '',
        'charset'=>'utf8mb4',
        'option'=>[
            \PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_EMULATE_PREPARES=>false,
            \PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC
        ]
    ];

    if(is_file(RUNTIME.'/config/database.php')){
        $localConfig=require(RUNTIME.'/config/database.php');
        if(is_array($localConfig)){
            $database=array_merge($database,$localConfig);
        }
    }

    return $database;
