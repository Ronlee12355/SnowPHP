# 目录与文件职责

> 这一篇是「这个文件到底干什么、什么时候需要改它」。每一格都按同一个结构写：**职责 → 什么时候会碰它 → 坑**。想看代码怎么走，去 [01-architecture.md](01-architecture.md)。

## 根目录

| 文件 | 职责 | 什么时候改 | 坑 |
| --- | --- | --- | --- |
| `index.php` | 唯一入口。版本检查、定义五个路径常量、装 Composer、决定 `DEBUG`、设置错误处理、注册自动加载、启动 `\core\snow::run()` | 加全局初始化（比如统一 session 配置、默认 header）、改启动顺序 | 启动顺序有依赖：常量 → autoload → `function.php`/`snow.php` → `spl_autoload_register` → 异常处理器 → `run()`。别把 `run()` 挪到前面 |
| `router.php` | **只给本地开发**用的路由脚本，模拟 `.htaccess` 的行为，配合 `php -S 127.0.0.1:8000 router.php` | 本地新增要放行的静态目录 | 生产环境用不到它；它刻意只放行 `/public/` 下真实存在的文件，其余全交给 `index.php` |
| `.htaccess` | Apache 重写规则 + 访问保护：只有 `index.php` 可执行、`core/app/component/vendor/Runtime` 直连 404、`.md/.json/.lock/.log/.sql/.sh` 一律 404 | 换服务器、加新的私有目录 | 需要 `AllowOverride All` 和 `mod_rewrite`；Nginx 完全不用它，规则要另写（见 [09-deployment.md](09-deployment.md)） |
| `.gitignore` | 忽略 `vendor/`、`Runtime/*`、编辑器与系统垃圾文件、`*.log` | 加本地文件（比如 `Runtime/config/database.php` 已被覆盖） | `Runtime/.gitkeep` 是故意保留的，删了之后空目录不进版本库 |
| `composer.json` | 依赖声明：PHP ≥ 7.1、`filp/whoops`、`symfony/var-dumper`、`catfan/medoo` | 加第三方库 | 没有配置 `autoload` 段——命名空间到路径的映射是框架自己在 `core/snow.php` 里手写的，装新依赖后如果也想走手写加载，记得同步 |
| `LICENSE` | MIT 许可证 | 一般不动 | — |
| `README.md` | 门面文档：定位、快速开始、目录概览、文档导航 | 项目定位或上手方式变了 | 细节都下沉到 `docs/`，别再把手册塞回来 |

## core/ —— 框架本体

### `core/snow.php`

**职责**：框架的门面类，三件事——自动加载（`loadAuto`）、请求分发（`run`）、视图渲染（`assign`/`render`）。它同时是控制器的父类。

| 部分 | 说明 |
| --- | --- |
| `$_loaded` / `$_map` | 已加载类缓存；`component\Upload`、`component\Verify` 两个不符合 PSR-4 文件名的类靠 `$_map` 定位 |
| `loadAuto()` | 类名正则白名单 → 拼路径 → `require` → 记缓存。非法类名直接 `return false`，不会去读任意文件 |
| `run()` | 解析路由 → 拼控制器文件 → `new` 控制器 → `checkAction()` 反射校验 → 写访问日志 → `$ctl->$action()` |
| `checkAction()` | 只放行「本类声明、public、非 static、非构造」的方法。继承来的 `assign`/`render` 不可当动作调用 |
| `assign()` / `render()` | 变量存进 `$this->assign`；`render()` 支持三种写法（本方法模板 / 本控制器其他模板 / 跨控制器模板），路径有字符白名单 |

**什么时候改**：新增组件要往 `$_map` 加一行；要支持新的模板定位规则或加统一的前置逻辑（比如全局鉴权），改 `run()`。
**坑**：`render()` 依赖 `self::$_module` 等私有静态属性，所以只有继承 `\core\snow` 的控制器才能调——普通类里调不了。动作名白名单是「本类声明」，意味着在控制器里 `use` 进来的 trait 方法也不可路由。

### `core/common/function.php`

**职责**：全局函数库，没有命名空间，`index.php` 里直接 `require`。

分组看：

- **输入**：`post()` / `get()` / `inputValue()` —— 取值 + 类型化（`int`/`float`/`raw`/`string`），键不存在直接抛异常，绝不返回「碰巧是 null」的值。
- **输出安全**：`trimData()` 做 `trim` + `htmlspecialchars(ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')`。
- **响应**：`ajaxReturn()` 只**返回** JSON 字符串，不自己 `echo`、也不发 header；`jump()` 302 跳转，默认只允许站内路径。
- **辅助**：`IS_AJAX()`、`showMsg()`（仅 `DEBUG` 生效）、`runCommand()`（数组传参、逐参数 `escapeshellarg`）。

**什么时候改**：项目里反复出现的零碎逻辑（比如「取分页参数」「统一 JSON 响应」）往这里加，但别把它变成万能工具箱。
**坑**：这里没有 `namespace`，所有函数都在全局空间，函数名冲突时会致命错误；`post()`/`get()` 是**抛异常**而不是返回 false，所以调用前不要用 `if(post('x'))` 这种写法。

### `core/common/config/`

三个配置文件，全部 `return` 一个数组，由 `core\lib\config` 读取并缓存。

| 文件 | 内容 | 说明 |
| --- | --- | --- |
| `config.php` | `MODULE` / `CONTROL` / `ACTION`（路由缺省值）、`TIME_ZONE` | 缺省路由和时区。时区用 PHP 时区标识（`PRC`、`Asia/Shanghai`） |
| `database.php` | 数据库连接参数 | **不写死凭据**：优先读 `SNOW_DB_*` 环境变量，可被 `Runtime/config/database.php` 覆盖。固定 `utf8mb4`、`ERRMODE_EXCEPTION`、关闭模拟预处理 |
| `log.php` | `TYPE`（驱动名）、`PATH`（日志根目录） | `TYPE` 对应 `core/drive/log/{type}.php` 的类名 |

**什么时候改**：加配置项、改默认路由、换日志目录。
**坑**：`getAllConfig()` 会校验文件名（只允许字母数字下划线），配置文件名不要带横线；配置在**单次请求内**有静态缓存，改文件后刷新页面才生效（不需要重启 `php -S`，但 opcache 生效的环境要清缓存）。

### `core/lib/route.php`

**职责**：把 `REQUEST_URI` 解析成 `module` / `control` / `action` 三个值。

流程：`parse_url` 取路径 → `rawurldecode` → 去掉首尾斜杠 → 剥掉子目录前缀（用 `SCRIPT_NAME` 的 `dirname`）→ 剥掉开头的 `index.php` → 按 `/` 切分 → 前三段逐个过正则白名单（`字母/数字/下划线`，字母开头），非法段直接抛 404 异常。

**什么时候改**：要支持自定义 URL 规则（比如 `/article/7`）、要从 `PATH_INFO` 而不是 `REQUEST_URI` 取路径、要加 url 后缀（`.html`）。
**坑**：它**故意不碰 `$_GET`**——早期版本会自己 `explode('&')` 重建 `$_GET`，那会丢掉数组参数和编码处理。现在查询参数由 PHP 原生负责，别改回去。三段结构是定死的，第四段会被忽略。

### `core/lib/config.php`

**职责**：配置文件读取器。`getConfig($name,$file='config')` 取单个键（键不存在抛异常），`getAllConfig($file='log')` 取整个文件（强制必须是数组）。带静态缓存，同一请求内一个文件只读一次。

**什么时候改**：要支持多环境配置（比如 `config_dev.php`）、要加缓存失效机制。
**坑**：`getConfig` 的第二个参数是**文件名**（默认 `config`），不是目录；忘传的话从 `config.php` 里找键，找不到就抛「No Such Config Name In This File」。

### `core/lib/log.php` + `core/drive/log/file.php`

**职责**：`log` 是门面，按配置里的 `TYPE` 动态实例化 `core\drive\log\{TYPE}`；`file` 是唯一的驱动，把日志写到 `Runtime/log/Ymd/{fileName}.txt`，每行「时间 + JSON」。

**什么时候改**：要写数据库日志、按天清理、加日志级别，就在 `core/drive/log/` 加驱动并改 `TYPE`。
**坑**：驱动类必须实现 `log($message,$fileName='log')`，门面会用 `method_exists` 检查；日志文件名有白名单（字母数字下划线横线），非法名会退化成 `log`；`Runtime/log` 目录必须可写，否则日志静默丢失（`file_put_contents` 返回 false）。

### `core/lib/model.php`

**职责**：`class model extends \Medoo\Medoo`，只做两件事——从配置建连接、连接失败时记日志并把异常转成普通 `\Exception`（码 500，生产环境不带原始报错）。

**什么时候改**：要加全局的查询封装（比如自动加软删除条件、自动记录慢查询）、要多库支持（写子类覆盖构造函数）。
**坑**：构造函数**不接收参数**，连接参数只能来自 `database.php`；Medoo 的 `$this->pdo` 是 public 的，真要原生 SQL 可以直接用，但记得参数绑定。

## app/ —— 应用层

一个目录一个模块，模块名就是 URL 第一段。

| 路径 | 职责 | 什么时候改 |
| --- | --- | --- |
| `app/home/controller/indexController.php` | 示例控制器：实例化模型 → 取数据 → `assign` → `render`。**必须 `extends \core\snow`** | 每个页面对应一个 public 方法 |
| `app/home/model/mySiteModel.php` | 示例模型：`$table='ms_essay'`，`getEssays(int $limit=20)` 用 Medoo 的 `select` 取列表 | 加查询方法；表名变了改 `$table` |
| `app/home/view/index/index.html` | 示例模板：用 `foreach` 遍历列，`htmlspecialchars` 输出，不假设表结构 | 改页面结构；模板路径规则见 [06-views.md](06-views.md) |

**坑**：控制器方法名就是 URL 第三段，所以别用 `_` 开头的私有方法当「假私有」（干脆写成 `private`，`checkAction` 会挡住）；视图里的 `$this->` 不可用，变量只有 `assign` 进去的那些。

## component/ —— 组件层

不符合 PSR-4 文件名，靠 `snow::$_map` 加载，所以类名和文件名的对应关系是手工维护的。

| 文件 | 类 | 职责 |
| --- | --- | --- |
| `component/upload.class.php` | `component\Upload` | 文件上传：错误码翻译、扩展名白名单、大小、`is_uploaded_file`、`finfo` 真实 MIME、目录/文件名安全、落盘 |
| `component/verificate.class.php` | `component\Verify` | 图片验证码：生成、画噪点噪线、输出图片、`check()` 一次性校验 |

**什么时候改**：加通用工具类（图片处理、二维码、Excel 导出）就放这里，记得往 `core/snow.php` 的 `$_map` 加一行。
**坑**：这两个类是**组件不是框架**，不要在这里 `use core\...` 之外的业务命名空间；用完的类（比如上传目标目录）必须自己保证不在可执行目录里。细节用法见 [08-components.md](08-components.md)。

## public/ —— 唯一对外可见的静态目录

```
public/js/jquery-2.0.0.min.js
public/js/materialze/        Materialize 1.0（css / js / fonts / iconfont）
public/js/layer/             layer 弹层（js + theme）
```

**什么时候改**：加前端资源、升级 UI 库。
**坑**：模板里引用要带前导斜杠（`/public/js/...`），否则在 `/admin/user/list` 这种深层路由下会解析错；`.htaccess` 只放行 `public/` 下真实存在的文件，别指望从这里访问到 PHP。

## Runtime/ —— 运行时产物（不进版本库）

| 路径 | 用途 |
| --- | --- |
| `Runtime/log/Ymd/log.txt` | 访问日志（`snow::run()` 自动写） |
| `Runtime/log/Ymd/error.txt` | 异常日志（生产模式异常处理器写） |
| `Runtime/log/Ymd/{name}.txt` | 业务日志（`log::writeLog($data,'name')`） |
| `Runtime/config/database.php` | 可选的本地数据库密码覆盖文件，**不要提交** |

**什么时候改**：部署时确认可写、权限 0750；
**坑**：目录不存在时日志驱动会自动 `mkdir`，但父目录不可写就静默失败；清理历史日志是手工活（没有定时任务），记得别把 `/Runtime/` 暴露成静态目录。

## vendor/ —— Composer 依赖

`filp/whoops`（调试错误页）、`symfony/var-dumper`（`dump()`）、`catfan/medoo`（数据库）。**绝不手改**，升级用 `composer update`。`vendor/catfan/medoo/src/Medoo.php` 里能看到 `select` 的行为，排查查询问题时值得翻。

## 读代码的建议顺序

如果哪天又忘了这套结构，按这个顺序读一遍，20 分钟能捡回来：

1. `index.php` —— 启动顺序（10 分钟里最重要的 40 行）
2. `core/lib/route.php` —— URL 怎么变成三个词
3. `core/snow.php` 的 `run()` —— 三个词怎么变成一次方法调用
4. `app/home/controller/indexController.php` —— 业务代码长什么样
5. `core/snow.php` 的 `render()` —— 输出怎么拼出来
6. `core/lib/model.php` + `app/home/model/mySiteModel.php` —— 数据怎么来
7. 需要时再看 `function.php`、`log`、`component/`
