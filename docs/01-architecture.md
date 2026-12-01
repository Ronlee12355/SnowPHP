# 架构总览

> 这一篇讲「SnowPHP 是怎么搭起来的」和「一个请求怎么走完全程」，不涉及具体 API。想看某个目录干什么，去 [02-directory-map.md](02-directory-map.md)；想看某件事怎么做，去对应的主题文档。

## 一句话定位

SnowPHP 是一个**没有容器的 MVC 微框架**：一个请求从入口到出页面只经过 index.php → route → snow → controller → model → view 这几步，全部代码（不含 vendor）500 多行。它的目标不是「生产级全家桶」，而是「读得完、改得动」。

所以它在设计上刻意做了一些减法：

| 没做 | 理由 |
| --- | --- |
| 依赖注入 / 容器 | 控制器里 `new` 模型就够了，这个规模不需要 |
| 路由表 / 注解路由 | 用「模块/控制器/方法」三段约定，零配置 |
| 模板引擎 | PHP 本身就是模板语言，`include` + `htmlspecialchars` 够用 |
| ORM 实体映射 | Medoo 已经是「查询构造器」，再包一层意义不大 |
| 中间件 / 事件 | 需要的地方直接在控制器里调函数 |

代价也要说清楚：**没有中间件就没有统一鉴权入口**，登录校验只能放在控制器里（或者新加一个基类控制器）；**没有路由表就没有 RESTful 资源路由**，`PUT /article/1` 这种要么自己扩 route，要么用 `POST /article/update?id=1`。

## 五层结构

```
┌──────────────────────────────────────────────────────────┐
│ 入口层   index.php            版本检查、常量、启动顺序      │
├──────────────────────────────────────────────────────────┤
│ 框架层   core/                路由、配置、日志、模型基类、  │
│                               assign/render、自动加载      │
├──────────────────────────────────────────────────────────┤
│ 应用层   app/{module}/        控制器 / 模型 / 视图          │
├──────────────────────────────────────────────────────────┤
│ 组件层   component/           可复用类（上传、验证码）       │
├──────────────────────────────────────────────────────────┤
│ 公共层   public/              浏览器唯一能直接访问的静态资源  │
│ 运行时   Runtime/             日志、本地数据库配置           │
└──────────────────────────────────────────────────────────┘
```

依赖方向是单向的：**应用层可以调框架层和组件层，反过来不行**。`core/` 里没有任何一行代码知道 `app/` 里有什么——除了 `snow::run()` 里那句按模块名拼控制器路径的字符串拼接，那是框架唯一的「知道应用在哪」的地方。

## 一次请求的生命周期

以 `GET /home/index/index?id=7` 为例，完整 10 步：

1. **Web 服务器**：`/home/index/index` 不是真实文件，Apache 的 `.htaccess`（或 Nginx 的 `try_files`）把请求内部重写给 `index.php`，原始 URI 保留在 `$_SERVER['REQUEST_URI']` 里。
2. **入口层做启动准备**：版本检查 → 定义 `SnowPHP`/`CORE`/`APP`/`PUBLIC`/`RUNTIME` 五个常量 → 装载 `vendor/autoload.php`（Composer 的依赖）→ 读 `SNOW_DEBUG` 决定 `DEBUG` → 设置错误显示与日志 → 调试模式挂 Whoops。
3. **装载框架本体**：`require` `core/common/function.php`（全局函数）和 `core/snow.php`，然后 `spl_autoload_register('\core\snow::loadAuto')` 把「类名 → 文件路径」交给框架自己处理。
4. **生产模式兜底**：注册 `set_exception_handler`，任何未捕获异常都会被记进 `Runtime/log/Ymd/error.txt`，浏览器只看到 `404 Not Found` / `500 Internal Server Error` 这样的纯文本。
5. **进入框架**：`\core\snow::run()`。第一件事是 `date_default_timezone_set()`（时区来自配置），第二件事是 `new core\lib\route()`。
6. **路由解析**：`route` 从 `REQUEST_URI` 里取出路径 → `rawurldecode` → 剥掉子目录前缀和 `index.php` → 按 `/` 切成数组 → 前三段分别校验字符集 → 得到 `module=home`、`control=index`、`action=index`；缺省值来自 `core/common/config/config.php`。**注意它只解析路径，不碰 `$_GET`**，查询参数交给 PHP 原生处理。
7. **找控制器**：`snow::run()` 拼出 `app/home/controller/indexController.php`，文件不存在就抛 404 异常；存在则 `new \app\home\controller\indexController()`。
8. **动作白名单**：`checkAction()` 用反射确认 `index` 是「本类声明、public、非静态、非构造」的方法。这一步挡住的不只是「方法不存在」，还挡住了把 `assign()`/`render()` 这种继承来的方法当 URL 动作直接调用的情况。
9. **执行**：写一条访问日志（成功/失败都记），然后 `$ctl->index()`。控制器里 `new mySiteModel()` 查数据库 → `$this->assign(...)` 存变量 → `$this->render()` 定位模板 → `extract()` 变量 + `include` 模板 → 页面输出。
10. **收尾**：响应返回，日志已落盘，连接由 PDO 自己回收（没有显式的 close）。

## 几个关键设计点

**手写 PSR-4 + 一张组件映射表。** `loadAuto()` 把命名空间里的反斜杠换成斜杠拼路径（`core\lib\route` → `core/lib/route.php`），类名先过正则白名单防路径穿越，加载过就进 `$_loaded` 缓存。`component/` 下的两个类文件名不符合 PSR-4（`upload.class.php`、`verificate.class.php`），所以用 `snow::$_map` 显式登记——**新增组件必须往这张表里加一行**，否则 `new \component\Xxx()` 会找不到文件。

**框架方法全是静态的，控制器是有状态的。** `snow`、`config`、`log` 都靠静态属性做进程内缓存（配置只读一次文件、日志驱动只实例化一次）；控制器实例持有 `$assign` 数组，所以一个请求里可以多次 `assign`、最后一次性 `render`。

**控制器继承 `\core\snow` 才知道自己在哪。** `render()` 要拼出 `app/{模块}/view/{控制器}/{方法}.html`，而模块/控制器/方法这三个值存在 `snow` 的私有静态属性里。所以控制器必须 `extends \core\snow`——这也解释了为什么 `checkAction()` 要排除「继承来的方法」：它们本来就不是给 URL 用的。

**`model` 是 Medoo 的薄壳。** `core\lib\model` 只做两件事：从配置读连接参数、连接失败时记日志并转成普通异常（而不是让 PDO 异常直接冒到页面上）。业务模型继承它、声明 `$table`、写查询方法。

**错误处理分两条路。** 调试模式：Whoops 漂亮页面 + 原始错误；生产模式：统一异常处理器，日志留全量信息（类名、message、file、line），页面只给状态码对应的四个字。异常码就是 HTTP 语义（404/400/500），所以「找不到控制器」和「参数不合法」在浏览器里表现不同，不用为错误页单独写代码。

## 扩展点速查

| 想做的事 | 改哪里 | 是否需要动框架 |
| --- | --- | --- |
| 加一个模块 `admin` | 建 `app/admin/{controller,model,view}`，访问 `/admin/xxx/yyy` | 不用 |
| 加一个控制器 | `app/{module}/controller/fooController.php`，类名同名、`extends \core\snow` | 不用 |
| 加一个模型 | `app/{module}/model/fooModel.php`，`extends \core\lib\model` | 不用 |
| 加一个模板 | `app/{module}/view/{控制器}/{方法}.html` | 不用 |
| 加一个组件类 | `component/xxx.class.php` + 往 `snow::$_map` 加一行 | 改 `core/snow.php` |
| 换日志存储方式 | 在 `core/drive/log/` 加驱动类，改 `config.php` 里的 `TYPE` | 不用 |
| 加配置项 | 在对应的 `core/common/config/*.php` 里加键 | 不用 |
| 换数据库 | 改 `core/common/config/database.php` 或 `Runtime/config/database.php` | 不用 |
| 加全局函数 | `core/common/function.php` | 不用 |
| 加页面公共片段 | 在 view 里 `include` 一个片段文件 | 不用 |

## 这套结构的天花板

知道它的边界在哪，比知道它能干什么更有用：

- **URL 结构定死三段**。做不了 `GET /article/7`（`7` 会被当成非法段而 404），也做不了多级资源路径。要支持就得给 `route` 加自定义规则表。
- **单库单连接**。`model` 的构造函数不带参数，连接参数只来自 `database.php`；要多库得自己写一个覆盖 `__construct()` 的子类。
- **没有请求/响应对象**。输入靠 `$_GET`/`$_POST` + `post()`/`get()` 函数，输出靠 `echo` 或 `header()`，没有统一封装，也没有统一的 JSON 响应层（只有一个 `ajaxReturn()` 拼字符串）。
- **没有测试**。框架层逻辑小到可以人工验证，但目录里没有任何自动化测试。
- **视图只支持 `include`**。没有布局继承、没有区块、没有自动转义，全靠自己写 `htmlspecialchars`。

要继续往下走的合理顺序是：先补一个基类控制器做统一鉴权/JSON 响应，再给 `route` 加可选的路由表，最后才考虑引入模板引擎或容器。
