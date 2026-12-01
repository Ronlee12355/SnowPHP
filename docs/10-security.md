# 安全

这一页分三块：**已经修掉的**、**现在靠什么挡住的**、**还没做但你应该知道的**。

## 一、已经修掉的（相对 2019 年那版）

| 原问题 | 现在 |
| --- | --- |
| `database.php` 里写死 `root` + 明文密码 | 只读 `SNOW_DB_*` 环境变量，可选的 `Runtime/config/database.php` 覆盖（已在 `.gitignore`） |
| 用 `addslashes()` 当防注入 | 已删除该函数；所有查询走 Medoo 参数绑定；输入用 `post()/get()` 做类型化 |
| 上传只信 `$_FILES['file']['type']`（浏览器给的） | `finfo` 按**文件内容**判断 MIME，再跟扩展名白名单对齐 |
| 上传路径不校验，可 `../` 穿越 | 目标目录禁 `..`、文件名禁 `/`、后缀必须等于检测出的扩展名、不覆盖已有文件 |
| 上传校验链最后少一个 `return true`（永远失败） | 已补，且 `move_uploaded_file` 失败也抛异常 |
| 路由参数直接拼路径/类名 | 三段都过 `/^[a-zA-Z][a-zA-Z0-9_]*$/`；控制器动作再用反射校验「public、非 static、非构造、本类声明」 |
| `render()` 的模板路径可穿越 | 参数白名单 + 禁 `..`，且必须是真实存在的文件 |
| 自动加载接收任意类名 | 类名正则校验，拒绝 `..` 之类 |
| 配置/日志文件名可注入 | 两者都有 `^[a-zA-Z0-9_...]+$` 白名单，非法抛异常或回退 |
| `DEBUG` 硬编码 `true`，线上也显示 Whoops 堆栈 | 由 `SNOW_DEBUG` 决定，默认 **关闭**；生产只回状态码纯文本 |
| 数据库连不上直接 `die($e->getMessage())` | 写 `error.txt` 后抛 `Exception('Database connection failed',500)`，非 DEBUG 不带原始 message |
| `showMsg()` 在任何模式都输出调试信息 | 非 DEBUG 直接 `return`，不泄漏 |
| `jump()` 可跳任意外站（开放重定向） | 默认只允许站内路径，`$allowExternal=true` 才放行，且剥掉换行 |
| `runCommand()` 拼接 `exec()` | 改为数组参数，逐个 `escapeshellarg()` |
| 验证码只生成 1 位（`strlen` 用错） | `for` 循环按位数生成 |
| 验证码校验后不销毁（可重放） | `check()` 比较后立即清空 session 值 |
| 验证码图片可能「headers already sent」 | 先 `ob_start` 收集输出，再统一发头 |
| 目录可列出、点文件可访问、`.php` 可被直接执行 | `.htaccess` 关索引、挡点文件、只放行 `index.php` |

## 二、现在靠什么挡住

- **SQL 注入**：Medoo 参数绑定（占位符每个值唯一，`ATTR_EMULATE_PREPARES=false`）。**例外**：`ORDER BY` 的字段名、表名这类标识符不能绑定，只能拼——**这些必须来自你自己的白名单，不能直接用用户输入**。
- **XSS**：靠模板里的 `htmlspecialchars()`。框架不替你做，**每个输出点都是你的责任**。
- **路径穿越**：路由段、模板路径、上传文件名、日志文件名四处都加了白名单。
- **越权调方法**：`checkAction()` 只允许「当前控制器类里声明的 public 非静态方法」被路由，`assign`/`render` 这类继承方法来不了。
- **信息泄漏**：生产环境统一异常处理器 + `display_errors=0` + `showMsg` 静默。
- **源码泄漏**：`.htaccess` 404 掉 `core/app/component/vendor/Runtime` 与点文件；Nginx 需要你自己写这条规则（见 [部署](09-deployment.md)）。

## 三、还没做、但要知道的

### 1. 没有 CSRF 防护

框架没有 token 机制。凡是「改数据」的表单/请求都要自己加：

```php
// 生成（渲染表单前）
$_SESSION['csrf']=$_SESSION['csrf'] ?? bin2hex(random_bytes(16));

// 校验（POST 动作开头）
if(!hash_equals($_SESSION['csrf'] ?? '',post('csrf'))){
    throw new \Exception('Invalid csrf token',403);
}
```

只读的 GET 不需要；`IS_AJAX` 也不代表安全。

### 2. Session 安全没配置

`index.php` 里没设 `session.cookie_httponly` / `secure` / `samesite`。用 session 的项目（验证码、登录）建议在起始处加：

```php
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>isset($_SERVER['HTTPS'])]);
session_start();
```

顺带一提：验证码组件会自己处理 session 启停，别在它之后又 `session_start()` 造成重复。

### 3. 密码要哈希，不要存明文/散列

`password_hash()` + `password_verify()`。别用 md5/sha1，也别自己加盐拼接。

### 4. 没有速率限制

登录、验证码、短信接口这类端点必须自己限流（哪怕是简单的「同一 IP 每分钟 N 次」记在 session/文件/Redis 里）。

### 5. 上传文件的「位置」比校验更重要

即使校验全过，把用户上传的文件放进 `public/` 就等于允许别人用你的域名分发任意内容（`.html`、`.svg` 可带脚本）。**上传目录应在 `Runtime/` 下**，需要访问时走控制器：鉴权 → 校验路径 → 读文件 → 发正确的 `Content-Type` + `Content-Disposition`。

### 6. 依赖版本是 `*`

`composer.json` 里三个依赖都写 `*`，锁文件能保证可复现，但升级是不受控的。至少把 `composer.lock` 提交进版本库（现在在，别删），并用 `composer audit` 定期看漏洞公告。Medoo 1.6 是 2018 年的版本，长期建议评估升级。

### 7. DEBUG 泄漏面

`SNOW_DEBUG=1` 时：Whoops 显示源码片段、数据库异常带原始 message、`showMsg()` 生效。**生产环境绝对不能开**，也别用 `SetEnvIf User-Agent` 之类的技巧在生产上给「自己人」开——一旦规则写错就是全站泄漏。

### 8. 日志里的敏感信息

`writeLog()` 会把参数原样 JSON 化写盘。不要把密码、token、完整请求体传进去。

### 9. HTTPS

没有 HTTPS，session cookie 和表单内容都是明文。项目本身不强制跳转，交给 Web 服务器。

## 上线前的自查

- [ ] `SNOW_DEBUG` 关闭，访问一个不存在的控制器确认看到的是 `Not Found` 而不是 Whoops
- [ ] 直接访问 `/core/snow.php`、`/Runtime/log/`、`/.git/config`、`/README.md` 都是 404
- [ ] 提交一个带 `<script>` 的表单内容，确认列表页把它当文本显示
- [ ] 上传一个 `.php` 改名成 `.jpg` 的文件，确认被 MIME 检查拒掉
- [ ] 上传一个文件名带 `../` 的请求（用 curl 伪造），确认被拒
- [ ] 数据库账号只有业务库的 `SELECT/INSERT/UPDATE/DELETE`，没有 `DROP`/`FILE`/`GRANT`
- [ ] 所有改数据的表单都有 CSRF token
- [ ] 登录、验证码接口有限流
