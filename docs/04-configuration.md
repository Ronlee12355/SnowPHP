# 配置

## 配置从哪来，按什么顺序生效

```
环境变量 SNOW_DEBUG / SNOW_DB_*        ← 最高优先（部署环境注入）
        ↓
Runtime/config/database.php            ← 本机覆盖（可选，不进版本库）
        ↓
core/common/config/*.php               ← 默认值（进版本库）
```

除了数据库的「环境变量 → 默认值」是配置文件里自己写的逻辑，其余配置都是「改文件」这一种方式。配置在一次请求内只读一次（静态缓存），改文件后刷新页面即可生效。

## 三个配置文件

### `core/common/config/config.php`

```php
<?php
    return [
        'MODULE'=>'home',
        'CONTROL'=>'index',
        'ACTION'=>'index',

        'TIME_ZONE'=>'PRC',
    ];
```

| 键 | 含义 | 取用者 |
| --- | --- | --- |
| `MODULE` | URL 第一段缺省模块 | `core\lib\route` |
| `CONTROL` | URL 第二段缺省控制器 | `core\lib\route` |
| `ACTION` | URL 第三段缺省方法 | `core\lib\route` |
| `TIME_ZONE` | 时区，`date_default_timezone_set()` 的参数 | `core\snow::run()` |

`TIME_ZONE` 用 PHP 时区标识：`PRC`、`Asia/Shanghai`、`UTC` 都行，写错会抛 `date_default_timezone_set(): Invalid date.timezone` 之类的警告。

### `core/common/config/database.php`

不写死凭据，读取环境变量并给默认值：

| 环境变量 | 对应配置键 | 默认值 | 说明 |
| --- | --- | --- | --- |
| `SNOW_DB_NAME` | `database_name` | `mySite` | 库名 |
| `SNOW_DB_SERVER` | `server` | `127.0.0.1` | 主机（`localhost` 会走 unix socket，`127.0.0.1` 走 TCP，两者行为可能不同） |
| `SNOW_DB_PORT` | `port` | `3306` | 必须是纯数字字符串，Medoo 会 `*1` 校验 |
| `SNOW_DB_USER` | `username` | `root` | 建议给应用单独建账号，只授予需要的库权限 |
| `SNOW_DB_PASSWORD` | `password` | 空 | 生产环境务必走环境变量或覆盖文件 |

固定写死的连接选项（不需要改，除非你清楚后果）：

```php
'charset'=>'utf8mb4',
'option'=>[
    \PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,      // 出错抛异常，别静默
    \PDO::ATTR_EMULATE_PREPARES=>false,               // 用真正的服务端预处理
    \PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC   // 结果默认关联数组
]
```

**本机覆盖**：创建 `Runtime/config/database.php`（已在 `.gitignore` 里），返回的数组会和默认值 `array_merge`：

```php
<?php
return [
    'database_name'=>'mySite',
    'username'=>'snow',
    'password'=>'改成你的密码',
];
```

注意 `array_merge` 是**按键覆盖**，所以 `option` 一旦在覆盖文件里出现就会整个替换默认的那份（记得把三项都写上），而不是逐项合并。

### `core/common/config/log.php`

```php
<?php
    return [
        'TYPE'=>'file',
        'PATH'=>RUNTIME.'/log',
    ];
```

| 键 | 含义 |
| --- | --- |
| `TYPE` | 驱动类名，对应 `core\drive\log\{TYPE}.php` 里的类；非法字符会抛异常 |
| `PATH` | 日志根目录，实际文件落在 `{PATH}/Ymd/` |

## 调试开关 DEBUG

`DEBUG` 不是配置文件里的键，而是**环境变量 `SNOW_DEBUG`** 决定的常量，启动时算一次：

| `SNOW_DEBUG` | `DEBUG` | 行为差异 |
| --- | --- | --- |
| 未设置 / 空串 | `false` | `display_errors=Off`，异常交给统一处理器（只回状态码纯文本 + 写 `error.txt`），`showMsg()` 静默 |
| `1` / `on` / `true` / `yes`（不分大小写） | `true` | Whoops 漂亮错误页、`display_errors=On`、`showMsg()` 生效、数据库异常附带原始 message |
| 其他任何值 | `false` | 同上「关闭」 |

```bash
SNOW_DEBUG=1 php -S 127.0.0.1:8000 router.php     # 本地开发
```

Apache 下可以用 `SetEnv SNOW_DEBUG 1`（放在 `<VirtualHost>` 里），或 `SetEnvIf` 按来源限制；Nginx 用 `fastcgi_param SNOW_DEBUG 1;`。**生产环境别设。**

## 加一个新配置项

1. 选对文件：路由/全局 → `config.php`；连接相关 → `database.php`；日志 → `log.php`；其它主题就新建文件（文件名只允许字母数字下划线）。
2. 加键（配置数组用 `=>` 对齐、单引号）：

```php
        'UPLOAD_DIR'=>RUNTIME.'/upload',
```

3. 取用：

```php
$dir=\core\lib\config::getConfig('UPLOAD_DIR');        // 默认从 config.php 找
$type=\core\lib\config::getConfig('TYPE','log');       // 指定文件
```

4. 键不存在会抛异常（不是返回 null），所以要保证加了就带上默认值——**不要依赖 `Runtime` 覆盖文件提供必需项**。

## 配置缓存与刷新

- `core\lib\config` 用静态属性缓存：同一请求内多次 `getConfig` 只读一次文件。
- 用 `php -S` 跑的时候改配置刷新就生效；开了 opcache 且 `validate_timestamps=0` 的环境需要重启 PHP-FPM。
- 没有「配置热更新」机制，也没有 `.env` 词法解析——环境变量就是环境变量，别把 `.env` 文件当成自动加载的配置源（除非你自己在 `index.php` 里解析它）。

## 常见配置问题

| 现象 | 原因 |
| --- | --- |
| `No Such Config Name In This File` | 键名拼错，或忘了传第二个参数导致在 `config.php` 里找 |
| `No Such File` | 文件名不对（配置文件只能放在 `core/common/config/`，名字只允许字母数字下划线） |
| `Config file should return an array` | 配置文件忘了 `return`，或者 `return` 的不是数组 |
| `Invalid config file name` | 文件名里带了横线/点/斜杠 |
| `Database connection failed` | 账号密码、库名、端口；或 MySQL 没启动、`127.0.0.1` 与 `localhost` 的 socket/TCP 差异；打开 `SNOW_DEBUG=1` 能看到原始报错，或看 `Runtime/log/Ymd/error.txt` |
| 中文乱码 | 库/表不是 `utf8mb4`，或连接前手动 `SET NAMES` 冲突；本项目连接已固定 `utf8mb4`，重点查表定义 |
| 改配置没反应 | opcache、或多个 PHP 进程加载了不同版本的配置文件 |
