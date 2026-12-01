# SnowPHP

一个 2019 年写的 PHP 微框架：**没有容器、没有路由表、没有模板引擎、没有 ORM**，一个请求进来，解析 URL 三段，找到控制器方法，跑，渲染模板。

源码不到 600 行（不含依赖），适合当「一个 PHP 应用最少需要什么」的标本，也适合塞进小项目直接改。

- 运行环境：PHP ≥ 7.1，`pdo_mysql`、`gd`、`fileinfo`
- 依赖：Medoo（查询构造器）、Whoops（调试错误页）、VarDumper
- 结构：入口 → 手写 PSR-4 自动加载 → 静态框架类 `core\snow` → 应用目录 `app/`

## 30 秒跑起来

```bash
composer install                      # 装依赖（vendor/ 不在版本库里）
SNOW_DB_NAME=mySite \
SNOW_DB_USER=root \
SNOW_DB_PASSWORD=你的密码 \
SNOW_DEBUG=1 php -S 127.0.0.1:8000 router.php
```

浏览器打开 <http://127.0.0.1:8000/>。默认路由是 `home/index/index`，对应 `app/home/controller/indexController.php` 的 `index()` 方法，模板在 `app/home/view/index/index.html`。

Apache/Nginx 的部署方式见 [docs/09-deployment.md](docs/09-deployment.md)。

## URL 规则

```
/模块/控制器/方法
/home/index/index          → app/home/controller/indexController.php → index()
/admin/user/list           → app/admin/controller/userController.php  → list()
```

缺的段用 `core/common/config/config.php` 里的默认值补（`home` / `index` / `index`）。没有路由表，也没有 REST 语义——想要 `/article/7` 这种，得在控制器方法里读查询串。

## 目录一览

| 路径 | 是什么 |
| --- | --- |
| `index.php` | 唯一入口：定义常量、加载依赖、注册自动加载、启动框架 |
| `router.php` | 仅本地开发用的内置服务器路由脚本 |
| `.htaccess` | Apache 重写与访问控制（Nginx 要自己写等价规则） |
| `core/` | 框架本体：自动加载、路由、配置、日志、模型基类、全局函数 |
| `app/` | 你的业务：`{模块}/controller`、`{模块}/model`、`{模块}/view` |
| `component/` | 可复用的独立组件：`Upload`（上传）、`Verify`（验证码） |
| `public/` | 唯一对外可见的静态资源目录 |
| `Runtime/` | 日志、上传文件、本机数据库覆盖配置（不进版本库） |
| `docs/` | 完整手册，见下 |
| `vendor/` | Composer 依赖，不改 |

## 文档

| 文档 | 内容 |
| --- | --- |
| [01 架构](docs/01-architecture.md) | 分层、一次请求的完整链路、关键设计取舍、扩展点、天花板 |
| [02 目录与文件](docs/02-directory-map.md) | 每个文件干什么、什么时候需要改、有什么坑 |
| [03 路由](docs/03-routing.md) | 三段 URL 如何解析、控制器怎么被找到、限制与绕法 |
| [04 配置](docs/04-configuration.md) | 三个配置文件、环境变量、`SNOW_DEBUG`、加配置项 |
| [05 数据库](docs/05-database.md) | 模型怎么写、Medoo 用法与那个「第二参数」的坑、事务、原生 SQL |
| [06 视图](docs/06-views.md) | 模板即 PHP、变量来源、转义规则、静态资源路径 |
| [07 日志](docs/07-logging.md) | 日志在哪、两类日志谁写、自定义驱动、轮转 |
| [08 组件](docs/08-components.md) | 上传与验证码怎么用、安全注意点、怎么加自己的组件 |
| [09 部署](docs/09-deployment.md) | Apache / Nginx / 本地、权限、上线检查清单 |
| [10 安全](docs/10-security.md) | 已修的问题、现在的防线、还没做的（CSRF/session/限流） |
| [11 PHP 速查](docs/11-php-refresh.md) | 忘了 PHP 怎么写时看的语法清单，全配本项目代码 |
| [12 排错](docs/12-troubleshooting.md) | 白屏、404、数据库、上传、验证码、静态资源、日志 |
| [13 代码风格](docs/13-style-guide.md) | 本项目的实际写法约定与禁止清单 |

## 这个框架做成什么样

**做减法**，代价写在 [01 架构](docs/01-architecture.md) 里：

- 不加 DI 容器：控制器 `new` 模型，连接在构造里建。
- 不加路由表：URL 三段直接映射文件结构。
- 不加模板引擎：模板是 `.html` 里的 PHP，`extract()` 后 `include`。
- 不加 ORM：`core\lib\model` 只是 `Medoo` 的薄壳，帮你把连接错误转成异常。
- 不加中间件：需要在动作前后做事，就写在控制器里或改 `core\snow::run()`。

## 安全默认值

2019 年那版有一批 PHP 5 时代的问题（明文数据库密码、`addslashes` 当防注入、信任客户端 MIME、`DEBUG` 硬编码开启、路由不校验等），现在已修。要点：

- 数据库凭据走环境变量或 `Runtime/config/database.php`，源码里没有密码；
- `SNOW_DEBUG` 默认关闭，生产只回状态码纯文本，不泄漏堆栈；
- 路由段、模板路径、上传文件名、日志文件名都有白名单；
- 上传按文件内容检测 MIME，路径禁穿越，不覆盖已有文件；
- 源码目录与点文件由 `.htaccess` 挡在 404 后面（Nginx 需自行配置）。

**还没做的**：CSRF 防护、session cookie 安全参数、速率限制、密码哈希——这些要按 [10 安全](docs/10-security.md) 自己加。

## 许可

MIT（见 `composer.json`）。
