<?php
/*
   只给本地开发用的路由脚本：
   php -S 127.0.0.1:8000 router.php

   内置服务器没有 .htaccess，这里手工模拟同样的规则：
   /public 下真实存在的文件直接返回，其余请求都交给 index.php。
*/
$path=parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/',PHP_URL_PATH);
$path=is_string($path) ? $path : '/';

if(strpos($path,'/public/') === 0){
    $file=__DIR__.$path;
    if(is_file($file)){
        return false;
    }
}

require __DIR__.'/index.php';
