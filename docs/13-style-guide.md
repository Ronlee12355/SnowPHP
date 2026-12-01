# 代码风格

改动这个项目时保持一致的写法，比「哪种更好」更重要。下面这些是从现有代码里总结出来的实际规则。

## 排版

| 项 | 规则 | 例子 |
| --- | --- | --- |
| 缩进 | 4 空格，不用 Tab | |
| 左括号 | 跟在关键字后面，不换行 | `if($a === 1){`、`class snow{`、`foreach($list as $v){` |
| `else` | 紧跟右括号 | `}else{`、`}elseif(...){` |
| 控制语句 | 关键词和括号间**不加空格** | `if(...)`、`while(...)`、`foreach(...)` |
| 字符串 | 优先单引号 | `'Cannot find the action'` |
| 数组 | 短语法 `[]`，多行时 `=>` 对齐 | 见下 |
| 文件结尾 | 纯 PHP 文件不写 `?>` | |
| 行尾 | 不留空格，LF 换行 | |

多行数组对齐示例（配置、`$_map` 都这么写）：

```php
        $logMeg=[
            'module'=>self::$_module,
            'control'=>self::$_control,
            'action'=>self::$_action
        ];

    static private $_map=[
        'component\\Upload'=>'component/upload.class.php',
        'component\\Verify'=>'component/verificate.class.php'
    ];
```

注意末尾不留逗号（PHP 7.3 起才允许函数调用里留尾逗号，数组里一直都行，但项目统一不写）。

## 命名

| 类型 | 规则 | 例子 |
| --- | --- | --- |
| 类名（框架层） | 全小写，和目录一致 | `snow`、`route`、`config`、`log`、`file`、`model` |
| 类名（应用层） | CamelCase + 后缀 | `indexController`、`mySiteModel`、`Upload`、`Verify` |
| 方法/函数 | 小驼峰 | `getConfig`、`writeLog`、`checkAction`、`uploadFile` |
| 普通变量 | 小驼峰 | `$controlFile`、`$storeType`、`$logMeg`（历史拼写，保留） |
| 私有属性/方法 | `$_` 前缀 | `$_config`、`$_loaded`、`$_num_of_code` |
| 配置键 | 全大写 | `MODULE`、`TIME_ZONE`、`SNOW_DB_NAME`、`TYPE`、`PATH` |
| 常量 | 全大写 | `SnowPHP`、`CORE`、`APP`、`DEBUG` |
| 文件名 | 类名对应；组件用 `xxx.class.php` | `core/lib/route.php`、`component/upload.class.php` |

修饰符顺序：`static public function`、`static private function`（不是 `public static`）。

## 类结构顺序

```php
class x{
    static private $_a;      // 1. 静态私有属性
    private $_b;             // 2. 私有属性
    public $c;               // 3. 公开属性

    static public function __construct(){ }   // 4. 构造
    static public function init(){ }
    static public function run(){ }           // 5. 公开静态方法
    public function method(){ }               // 6. 公开实例方法
    static private function helper(){ }       // 7. 私有方法（静态在前）
    private function helper2(){ }
    public function __destruct(){ }           // 8. 析构放最后
}
```

## 注释

- 只在「为什么」不明显的地方写单行注释，不写「是什么」的废话。
- 段落级说明用 `#` 或 `//`，不用大块 `/** */`（项目里没有 docblock 传统，除非你确实要给 IDE 用）。
- 中文注释可以，但代码里的字符串错误信息保持英文（现有代码全是英文，别混）。

## 错误处理约定

| 场景 | 做法 |
| --- | --- |
| 参数/路径非法 | `throw new \Exception('消息', 400)` |
| 找不到资源 | `throw new \Exception('消息', 404)` |
| 内部失败（配置错、驱动不对） | `throw new \Exception('消息', 500)` |
| 需要给用户看的提示 | `showMsg()`（页面）或 `ajaxReturn()`（接口），**不要 `die()`** |
| 可选的诊断信息 | `\core\lib\log::writeLog([...],'error')`，外面套 `try/catch(\Throwable)` 吞掉 |

异常 code 会被统一处理器映射成 HTTP 状态码（400–599 之间原样用，其余当 500），所以**别乱填 code**。

## 输入输出

```php
// 输入
$id=post('id','int');        // 类型化：int / float / raw / string(默认)
$kw=get('kw');               // 默认 string

// 输出（模板里）
<?php echo htmlspecialchars((string)$value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); ?>

// JSON
$this->ajaxReturn(['code'=>0,'msg'=>'ok','data'=>$data]);
```

## 禁止清单

| 禁止 | 原因 | 替代 |
| --- | --- | --- |
| `addslashes()` / 手工转义 SQL | 不是防注入手段 | 参数绑定、Medoo 数组 |
| 字符串拼接 SQL | 注入 | `:name` 绑定或 Medoo |
| `eval()` | 任意代码执行 | 没有理由用它 |
| `die()`/`exit` 输出错误信息 | 泄漏、不可控 | 抛异常 / `showMsg()` |
| 直接 `echo $row['content']` | XSS | `htmlspecialchars()` |
| 相对路径引静态资源 | 深层路由下失效 | `/public/...` |
| 在 `public/` 存用户上传文件 | 可被当静态资源分发 | `Runtime/upload/` + 控制器代理 |
| `$_POST['x']` 直接用 | 未定义索引、类型不可控 | `post('x','int')` |
| `==` 比较用户输入 | 类型转换陷阱 | `===` |

## 加功能时的自检

- [ ] 新文件路径和 `namespace` 对得上，类名和后缀符合上面的表
- [ ] 路由可达的动作是 `public` 非 `static`，声明在当前控制器类里
- [ ] 所有输出点都转义了
- [ ] 所有外部输入都做了类型化或白名单
- [ ] 失败路径抛异常（带合适 code），没有静默 `return false` 让上层猜
- [ ] 改了 `core/` 的行为，就同步更新 [01 架构](01-architecture.md) 里的设计取舍，别让下一个人以为是原生行为
