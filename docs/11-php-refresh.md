# PHP 速查（结合本项目）

忘了 PHP 怎么写的日子看这一页。每一条都配本项目的真实写法，可以直接照抄。

## 文件长什么样

```php
<?php
namespace core\lib;                 // 命名空间：和目录路径一一对应

use core\lib\config as config;     // 引入别的类，可以起别名

class log{                         // 类名小写（框架层），应用层用 CamelCase
    static private $_log;          // 属性：先写访问修饰符

    static public function init(){ // 方法：static public / static private
        // ...
    }
}
```

- 文件里**不要**写 `?>`（纯 PHP 文件），避免末尾多出空白字符被输出。
- 一个文件一个类，文件名和类名对应（`core/lib/log.php` ↔ `core\lib\log`）。
- 缩进 4 空格，`if(...){`、`}else{`、`foreach(...){` 不带空格。
- 字符串优先单引号（不解析变量、转义更少），需要插值时才用双引号。

## 变量、数组

```php
$name='Snow';                  // 不需要声明类型
$list=[];                      // 空数组（PHP 5.4+ 的短语法）
$list=['id'=>1,'title'=>'a'];  // 关联数组
$list[]='b';                   // 追加
$count=count($list);

foreach($list as $key=>$value){ ... }
in_array('b',$list,true);      // 第三个参数 true = 严格比较
array_key_exists('id',$list);
$flat=array_merge($a,$b);      // 注意：字符串键会互相覆盖
```

未定义的变量/键会触发 warning（`$list['nope']` → 未定义索引）。取可能不存在的键用：

```php
$v=$arr['k'] ?? '默认值';       // PHP 7 的空合并，不报错
```

## 判断与循环

```php
if($a === 1){                  // === 严格比较（类型也一致），本项目一律用 ===
    // ...
}elseif($a === 2){
    // ...
}else{
    // ...
}

$i=0;
while($i < 10){ $i++; }

for($i=0;$i<$this->_num_of_code;$i++){
    $code.=$this->_code[mt_rand(0,strlen($this->_code)-1)];
}

switch($type){
    case 'file':
        break;
    default:
        break;
}
```

`==` 会做类型转换（`'0' == false` 为真），**在判断用户输入时永远用 `===`**。

## 函数

```php
function inputValue($value,string $type='string'){   // 标量类型声明 + 默认值
    if(!is_string($value)){
        return null;
    }
    return $value;
}
```

- PHP 7 支持参数类型声明（`string`、`int`、`array`、`bool`、`float`）和返回类型（`): string`）。
- 类型不匹配时：弱模式下会尝试转换（`int 1` 传 `'1'` 可以）；本项目没开 `strict_types`，所以转换是宽松的。
- 可变参数 `...$args`、返回引用 `&`、默认值必须放最后。

## 类与对象

```php
class model extends \Medoo\Medoo{          // 继承
    public $pdo;                           // 公开：外部能访问
    protected $table='ms_essay';           // 保护：子类能访问
    private $_config=[];                   // 私有：只在本类

    public function __construct(){         // 构造
        parent::__construct($db);          // 调父类构造
    }

    public function __destruct(){ }        // 析构，脚本结束时跑

    public function get(): array{          // 返回类型
        return [];
    }

    static public function check($code){   // 静态方法：用类名调，没有 $this
        return true;
    }

    private function helper(){ }
}
```

- `$this` 只能在非静态方法里用；静态方法里用 `self::` 或 `static::`。
- `new \app\home\model\mySiteModel()` —— 带命名空间时前面的反斜杠表示「从根开始」。
- 魔术方法：`__construct`、`__destruct`、`__get/__set`（本项目没用）、`__toString`。
- 访问修饰符顺序无所谓（`static public` 和 `public static` 等价），但**跟着项目写 `static public`**。

## 命名空间

```php
namespace app\home\controller;             // 声明

use core\lib\log as log;                   // 引入 + 别名
use core\lib\config as config;

new log();                                 // 用别名
new \core\lib\route();                     // 或写全名（根命名空间以反斜杠开头）
```

**坑**：命名空间和文件路径必须对得上，否则自动加载找不到。本项目是手写的 PSR-4（`core\snow::loadAuto`），把 `\` 换成 `/` 拼路径。

## 常量与超全局

```php
define('APP',$root.'/app');       // 定义常量
APP.'/home/view'                  // 使用（不要加 $）

$_SERVER['REQUEST_URI']           // 请求路径+查询串
$_SERVER['SCRIPT_NAME']           // 入口脚本路径（子目录部署时用来剥前缀）
$_POST / $_GET / $_FILES / $_SESSION / $_COOKIE / $_REQUEST
$_FILES['file']['tmp_name']       // 上传的临时文件
$_FILES['file']['error']          // 0 表示成功，其余是错误码
```

超全局在函数里也能直接用，不用 `global`。

## 包含文件

```php
require 'vendor/autoload.php';       // 失败是致命错误
require_once 'x.php';                // 只包含一次
include 'view.html';                 // 失败只是警告
```

`require`/`include` 在**当前作用域**展开，所以 `render()` 里 `extract()` 出来的变量能被模板直接看到。

## 异常

```php
throw new \Exception('Cannot find the action '.$action,404);   // 第二个参数是 code

try{
    $x=1/0;
}catch(\PDOException $e){          // 只捕获特定类型
    // ...
}catch(\Throwable $e){             // 兜底：Error 和 Exception 的共同父接口（PHP 7）
    // ...
}finally{
    // 一定执行
}
```

- 不 catch 的异常冒到 `set_exception_handler`（生产）或 Whoops（调试）。
- `\Throwable` 能同时接住 `Exception` 和 `Error`（比如调用不存在的方法），用来兜底最省事。

## 类型与转换

```php
(int)$str        // 转整数（'abc' → 0）
(string)$num
(bool)$x         // 注意：'0'、0、''、[]、null 为 false
intval($v)
is_array($v) / is_string($v) / is_object($v) / is_numeric($v)
```

## 常用函数（本项目真的在用的）

```php
htmlspecialchars($s,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8')   // 输出转义
json_encode($arr,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)
preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/',$s)                 // 返回 1/0
preg_replace('/[^a-z]/','',$s)
str_replace('\\','/',$path)
strstr($path,'..')                                         // 找到返回字符串，否则 false
explode('/','a/b/c')                                       // → ['a','b','c']
implode('/',['a','b'])                                     // → 'a/b'
trim($s) / ltrim / rtrim
parse_url($url,PHP_URL_PATH)                               // 只取路径
rawurldecode($s)                                           // 解码 %E4%B8%AD
dirname('/a/b/c.php')                                      // → '/a/b'
is_file($f) / is_dir($d) / file_exists($f)
mkdir($dir,0750,true)                                      // 第三个参数 true = 递归
file_put_contents($f,$data,FILE_APPEND | LOCK_EX)
file_get_contents($f)
date('Y-m-d H:i:s') / time()
mt_rand(0,9)
ob_start() / ob_get_clean()                                // 缓冲输出
is_uploaded_file($tmp) / move_uploaded_file($tmp,$dest)
finfo_open(FILEINFO_MIME_TYPE) / (new finfo(FILEINFO_MIME_TYPE))->file($f)
hash_equals($a,$b)                                         // 恒定时间比较，校验 token
password_hash($p,PASSWORD_DEFAULT) / password_verify($p,$hash)
```

## PDO 与 Medoo

```php
$pdo=new PDO($dsn,$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$stmt=$pdo->prepare('SELECT * FROM t WHERE id=:id');
$stmt->execute([':id'=>1]);
$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);

// 本项目的日常：不写 SQL，用 Medoo
$this->select('ms_essay','*',['id'=>1]);
```

## 最容易踩的五个坑

1. **`==` 与 `===`**：用户输入比较一律 `===`。
2. **数组下标没判断**：`$arr['k']` 不存在会 warning，用 `??`。
3. **命名空间和路径不一致**：自动加载直接失败，报 `Class not found`。
4. **`echo` 之前有输出**：`header()` 会失败（本项目验证码用 `ob_start` 绕开）。
5. **字符串拼接 SQL**：永远用参数绑定，或者 Medoo 的数组写法。
