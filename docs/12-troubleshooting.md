# 排错

先记住三个开关：`SNOW_DEBUG=1`（看真实错误）、`Runtime/log/Ymd/log.txt`（谁来过）、`Runtime/log/Ymd/error.txt`（出过什么错）。

## 一片空白 / 500

| 可能 | 怎么确认 |
| --- | --- |
| PHP 版本低于 7.1 | 页面直接显示 `PHP Version Should Not Be Lower Than 7.1` |
| `vendor/` 没装 | `ls vendor/autoload.php`；报 `Failed opening required '.../vendor/autoload.php'` |
| 语法错误 | `php -l 文件` 或把这文件加进 PHP 检查；生产环境 `display_errors=0` 时看不到，要看 `php-fpm` 的 error log |
| 页面白屏且日志里有 `Internal Server Error` 记录 | 打开 `SNOW_DEBUG=1` 复现，Whoops 会指出文件行号 |
| 500 但 error.txt 没记录 | 异常发生在 `set_exception_handler` 注册前（`require` 阶段），去 PHP 的 error log 里找 |

## 404

```
/home/index/index       ✅
/home/index             ✅（缺的一段用 config 里的默认值）
/home//index            ❌ 空段直接用默认值，等于 /home/index/index ✅（其实可以）
/home/index/index/extra ≤3 段以外的部分被忽略 ✅
/Home/index/index       ❌ 大小写敏感
/1home/index/index      ❌ 段必须以字母开头
```

排查顺序：

1. `app/{模块}/controller/{控制器}Controller.php` 这个文件在不在、大小写对不对；
2. `namespace` 是不是 `app\{模块}\controller`、类名是不是 `{控制器}Controller`；
3. 类有没有 `extends \core\snow`；
4. 动作是不是 `public`、不是 `static`、不是 `__construct`、且**声明在控制器类自己身上**（从父类继承来的方法不可路由）；
5. 看 `log.txt` 里那条 `"status":"fail"` 的记录，它能区分是「控制器文件没找到」还是「动作没找到」。

## 找不到类（`Class "xxx" not found`）

- 命名空间和目录对不上：`app\home\model\mySiteModel` 必须在 `app/home/model/mySiteModel.php`；
- 用了 `component\Upload` 但没走映射：新组件要登记进 `core\snow::$_map`；
- 类名拼写、大小写（Linux 文件系统区分大小写，macOS 默认不区分——本机能跑、服务器跑不了，十有八九是这个问题）。

## 模板渲染不出来

- `No such file`：`render()` 拼出的路径不存在。默认是 `app/{模块}/view/{控制器}/{方法}.html`；注意 `render('edit')` 是同一个控制器下的 `edit.html`，`render('index/detail')` 才是跨控制器。
- `Invalid view file`：参数里带了 `..` 或非法字符。
- 页面把 `<?php` 原样输出：文件里用了 `<? ?>` 短标签而 `short_open_tag=Off`，改成 `<?php ?>`。

## 数据库

| 报错 | 原因 |
| --- | --- |
| `Database connection failed` | 账号密码/库名/端口错；MySQL 没起；`127.0.0.1` 是 TCP、`localhost` 是 socket，两者权限可能不同 |
| `SQLSTATE[42S02] Table doesn't exist` | 库名对但表不在；`$table` 拼错 |
| `SQLSTATE[HY000] [1045] Access denied` | 用户名密码错；用 `mysql -u用户 -p -h主机` 手登一次确认 |
| `could not find driver` | 没装 `pdo_mysql`：`php -m \| grep pdo_mysql` |
| 中文变问号 | 库/表/字段的字符集不是 `utf8mb4`；连接层已经是 utf8mb4，问题通常在表定义 |
| `Cannot use object of type ... as array` | 查询返回了 `PDOStatement`（用了 `query()`），没 `fetchAll()` |

打开 `SNOW_DEBUG=1` 能让连接失败的异常带上原始 message，这是定位最快的方式。

## 上传总失败

- 报 `MIME type ... is not allowed`：检查 `allow_mime` 是不是漏了真实类型（`png` 就是 `image/png`）；用 `finfo` 自己验一下文件真实类型。
- 报 `File size ...`：`file_size` 和 `php.ini` 的 `upload_max_filesize`/`post_max_size` 都要够大；后者不够时 `$_FILES` 是空的。
- 报 `Destination ...`：目录不存在且创建失败（权限）、或目标文件已存在。
- `$_FILES` 里压根没有这个键：表单要有 `enctype="multipart/form-data"`，且 `new Upload('xxx')` 的 `xxx` 要等于 `<input name="xxx">`。
- 报 `Multiple file upload is not supported`：用了 `name="file[]"`，本组件不支持多文件。

## 验证码

| 现象 | 原因 |
| --- | --- |
| 图片裂开 | 没装 GD（`php -m \| grep gd`）；或路由没指到输出验证码的动作 |
| 图片是破图但有响应 | `output()` 之前有别的输出（`echo`、BOM、空行），`ob_start` 只能挡该组件内部的输出 |
| 永远校验失败 | 生成和校验不是同一个 session（换了域名/路径、cookie 被拦）；或用户输入带了空格（组件会 `trim`，但全角空格不会） |
| 刷新不了 | 浏览器缓存了图片，加随机参数 `?_=Date.now()` |
| 校验一次后就一直失败 | 设计如此：校验成功或失败后 session 里的码都会被清空，需要重新获取 |

## 静态资源 404 / 样式全丢

- 用了相对路径：深层路由下 `css/x.css` 会变成 `/admin/user/css/x.css`，一律改 `/public/...` 绝对路径。
- `.htaccess` 的 `^public/` 规则没生效（`mod_rewrite` 没开、`AllowOverride` 不够）——这时请求会被重写到 `index.php`，表现为「返回 HTML 而不是 CSS」。
- 子目录部署：绝对路径指向站点根，需要 Web 服务器 alias 或独立域名。

## DEBUG 开了但没效果

`SNOW_DEBUG` 是**环境变量**，不同 SAPI 来源不同：

- CLI/`php -S`：命令前面 `SNOW_DEBUG=1`；
- Apache：`SetEnv SNOW_DEBUG 1`（`mod_env` 生效的前提下）；
- Nginx + PHP-FPM：**`SetEnv` 不生效**，要用 `fastcgi_param SNOW_DEBUG 1;`；
- 确认是否真的读到了：临时在 `index.php` 后面加 `var_dump(DEBUG);`。

## 日志不生成

`Runtime/` 不可写是最常见原因。`mkdir`/`file_put_contents` 失败时框架不抛异常（故意如此，日志失败不该拖垮请求），所以表现是「静默无日志」。检查：

```bash
ls -ld Runtime Runtime/log
sudo -u www-data touch Runtime/log/test.txt   # 用 Web 进程的身份试
```

## 时区不对

`config.php` 的 `TIME_ZONE`（默认 `PRC`）会在 `run()` 里 `date_default_timezone_set()`。日志目录名、日志时间戳都跟着它。如果服务器 `php.ini` 里另有设置且你绕过框架取时间，两者可能不一致。

## 还是不行？

缩小范围的三条命令：

```bash
# 1. 直接跑一次入口，看 CLI 下的报错（注意没有路由参数，会走默认路由）
SNOW_DEBUG=1 php -r '$_SERVER["REQUEST_URI"]="/"; require "index.php";'

# 2. 用 curl 打一个具体路由，看状态码和响应头
curl -i 'http://127.0.0.1:8000/home/index/index'

# 3. 看最近 20 条访问/错误日志
tail -n 20 Runtime/log/$(date +%Y%m%d)/log.txt
tail -n 20 Runtime/log/$(date +%Y%m%d)/error.txt
```
