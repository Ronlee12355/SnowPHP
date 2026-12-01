# 日志

## 日志落在哪

```
Runtime/log/
└── 20261201/           ← 按天分目录（date('Ymd')）
    ├── log.txt         ← 访问日志
    └── error.txt       ← 错误日志
```

目录由驱动自动创建，权限 `0750`。`Runtime/` 整个目录已被 `.gitignore` 忽略。

## 两类日志是谁写的

| 文件 | 写入者 | 什么时候写 |
| --- | --- | --- |
| `log.txt` | `core\snow::run()` | 每次请求，在**动作执行之前**写一条 |
| `error.txt` | `index.php` 的统一异常处理器；`core\lib\model` 的连接错误 | 生产模式下的未捕获异常；数据库连接失败 |

一行一条，格式是「时间戳 + 两个空格 + JSON」：

```
2026-12-01 19:39:50  {"module":"home","control":"index","action":"index","status":"success"}
2026-12-01 19:40:12  {"module":"admin","control":"user","action":"list","status":"fail"}
2026-12-01 19:40:31  {"type":"PDOException","message":"SQLSTATE[HY000] [1045] Access denied","file":"/path/Medoo.php","line":320}
2026-12-01 19:41:02  {"type":"database","message":"...","file":"...","line":...}
```

`status` 只有 `success` / `fail`：`fail` 表示路由没找到控制器文件或动作。

**两个要知道的细节**：

1. 访问日志在 `$ctl->$action()` **之前**写，所以动作里抛异常时这条记录仍然是 `success`。想区分就得自己在异常处理器里补一条（现在靠 `error.txt`）。
2. `DEBUG=true` 时不写 `error.txt`——`set_exception_handler` 只在非 DEBUG 下注册，调试模式由 Whoops 直接显示。

## 自己写日志

```php
\core\lib\log::writeLog(['user_id'=>$uid,'action'=>'login'],'user');
// → Runtime/log/20261201/user.txt
```

- 第一个参数可以是字符串、数组、对象，会 `json_encode`（`JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES`，所以中文不转 `\uXXXX`）。
- 第二个参数是文件名（不含 `.txt`），只允许字母数字下划线和短横线，非法值静默回落为 `log`。
- 返回 `bool`（写入成功与否），一般不需要判断。
- 没调用过 `log::init()` 也没关系，`writeLog()` 会自动初始化。
- 每次写入都是「打开-追加-关闭」，带 `LOCK_EX`，并发安全但高频写会慢。不要放进循环里逐条写。

## 加一个日志驱动

1. 在 `core/drive/log/` 下建 `syslog.php`：

```php
<?php
namespace core\drive\log;

class syslog{
    public function log($message,string $fileName='log'){
        return syslog(LOG_INFO,json_encode($message,JSON_UNESCAPED_UNICODE));
    }
}
```

2. 改 `core/common/config/log.php` 的 `TYPE`：

```php
        'TYPE'=>'syslog',
```

约定：类名 = `TYPE` 的值、必须实现 `log($message, string $fileName='log')`，返回任意值（门面会原样返回）。`TYPE` 只允许字母数字下划线，非法直接抛 `Invalid log driver`。

## 目录与权限

- Web 进程需要对 `Runtime/`（或 `log.php` 里 `PATH` 指向的目录）**可写**，否则 `mkdir`/`file_put_contents` 会失败——失败被吞掉，不会报错，这是排查「日志没生成」时最先查的点。
- 日志**不自动轮转**，长期运行要自己清理：

```bash
# 删掉 30 天前的日志目录
find /path/to/SnowPHP/Runtime/log -type d -mtime +30 -exec rm -rf {} +
```

放到 crontab 里，每天跑一次即可。

## 不要记什么

日志文件是明文的。**不要把密码、密钥、完整 Cookie、完整请求体写进去**。框架自己写的访问日志只有 module/control/action 三段，不含参数和请求体，是安全的。

## 排查「日志没出现」

| 现象 | 原因 |
| --- | --- |
| `Runtime/log/` 都不存在 | PHP 进程对 `Runtime/` 没有写权限，`mkdir` 静默失败 |
| 没有 `error.txt` | 异常发生在 `set_exception_handler` 注册之前（比如 `require` 阶段）、或者 `SNOW_DEBUG` 开着 |
| 有日志但目录名不是今天 | 服务器时区不是 `TIME_ZONE`（`PRC`）；看 `php.ini` 的 `date.timezone` 和应用配置是否一致 |
| 日志里中文正常但内容乱码 | 之前某次写入用了 `json_encode` 默认参数（已修），历史文件不用管 |
| 访问日志一条都没有 | 请求没进到 `run()`（被 `.htaccess` 拦了，或访问的是静态文件） |
