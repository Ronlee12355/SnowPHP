# 路由

## 规则一句话

URL 固定三段：`/{模块}/{控制器}/{方法}`，缺省值来自配置，每一段只能由**字母、数字、下划线**组成且以字母开头。

## 对应表

| URL | module | control | action | 实际执行 |
| --- | --- | --- | --- | --- |
| `/` | home | index | index | `app\home\controller\indexController::index()` |
| `/home` | home | index | index | 同上 |
| `/home/index` | home | index | index | 同上 |
| `/home/index/index` | home | index | index | 同上 |
| `/admin/user/list` | admin | user | list | `app\admin\controller\userController::list()` |
| `/admin/user/list?page=2&sort=desc` | admin | user | list | 同上，查询参数进 `$_GET` |
| `/home//index` | home | index（空段取默认） | index | 空段当缺省 |
| `/home/index/` | home | index | index | 首尾斜杠会被去掉 |
| `/home/index/index/extra` | home | index | index | **第四段及以后直接忽略** |

缺省值在 `core/common/config/config.php`：

```php
'MODULE'=>'home',
'CONTROL'=>'index',
'ACTION'=>'index',
```

## 解析过程

`core\lib\route::parsePath()` 按顺序做六件事：

1. 从 `$_SERVER['REQUEST_URI']` 取原始 URI（服务器内部重写完以后，`REQUEST_URI` 仍是用户请求的原始地址）。
2. `parse_url(..., PHP_URL_PATH)` 丢掉查询串和 fragment，`rawurldecode` 解码（`%2F` 这种编码会在这步现形）。
3. `trim($path,'/')` 去掉首尾斜杠。
4. **剥子目录前缀**：取 `dirname($_SERVER['SCRIPT_NAME'])` 作为基路径，如果 URL 以它开头就去掉。这是为了支持「整个项目放在 `/snow/` 下」的部署方式。
5. **剥入口文件名**：如果第一段是 `index.php`（老式 `PATH_INFO` 写法 `/index.php/home/index/index`），去掉它。
6. `explode('/')` 切段，前三段分别送进 `segment()`：空段取缺省值，非空段过正则 `/^[a-zA-Z][a-zA-Z0-9_]*$/`，不通过就抛 404。

所以下面这些都会被判成 404：

| URL | 原因 |
| --- | --- |
| `/home/index/1` | 动作段不能以数字开头 |
| `/home/index/get-user` | 横线不在白名单里（方法名用下划线） |
| `/../etc/passwd` | 点号不在白名单里；而且第 4 步剥前缀后仍然是非法段 |
| `/home/index/index%00.html` | `%00` 解码后不匹配正则 |
| `/home/index/Index` | 大小写敏感：`Index` ≠ `index`，找不到方法（Linux 文件系统同理，控制器文件名也要大小写一致） |

## 控制器和方法怎么定位

`core\snow::run()` 里两步：

**找文件**：`APP / {module} / controller / {control}Controller.php`。例如 `/admin/user/list` → `app/admin/controller/userController.php`。文件不存在 → 抛 404 异常。

**找方法**：先 `method_exists()`，再用 `ReflectionMethod` 检查四个条件，全部满足才算合法动作：

| 条件 | 为什么 |
| --- | --- |
| `isPublic()` | private/protected 不能被外部调用 |
| `!isStatic()` | 静态方法语义上是工具，不该被当页面 |
| `!isConstructor()` | 构造函数已在 `new` 时执行过 |
| 声明类 === 当前类 | **排除继承来的方法**：`assign()`、`render()` 是 `\core\snow` 的 public 方法，不排除的话 `/home/index/render` 就能直接调 |

非法动作同样抛 404（不是 403），对外看起来和「没这个页面」一致，不泄漏内部结构。

## 新增一个模块/控制器

```
app/admin/
├── controller/
│   ├── userController.php      → /admin/user/xxx
│   └── indexController.php     → /admin/index/xxx、/admin/xxx
├── model/
│   └── userModel.php
└── view/
    ├── user/
    │   └── list.html           → render() 的默认目标
    └── index/
        └── index.html
```

控制器骨架：

```php
<?php
namespace app\admin\controller;

class userController extends \core\snow{
    public function list(){
        $this->assign('title','用户列表');
        $this->render();
    }
}
```

三个硬性要求：

1. 文件路径必须是 `app/{模块}/controller/{控制器名}Controller.php`；
2. `namespace` 必须是 `app\{模块}\controller`；
3. 必须 `extends \core\snow`（否则 `assign`/`render` 不存在）。

`list` 是 PHP 保留字吗？不是——但 `list` 是语言结构，作为**方法名**写在类里是合法的（方法调用不冲突），只是看起来别扭，建议避开 `list`、`print`、`echo`、`new`、`class` 这类名字。

## 入口形式与部署位置

三种入口都支持，无需额外配置：

| 部署方式 | 用户看到的 URL | 说明 |
| --- | --- | --- |
| 站点根目录（推荐） | `/home/index/index` | `.htaccess` 重写；`SCRIPT_NAME=/index.php`，基路径为空 |
| 子目录 `/snow/` | `/snow/home/index/index` | 第 4 步会剥掉 `snow` 前缀 |
| 老式 PATH_INFO | `/index.php/home/index/index` | 第 5 步会剥掉 `index.php` |

本地用 `php -S 127.0.0.1:8000 router.php` 时，内置服务器读的是 `router.php`，它只把 `/public/` 下的真实文件直接返回，其余交给 `index.php`。

## 它做不到的（以及怎么绕）

| 需求 | 现状 | 绕法 |
| --- | --- | --- |
| `GET /article/7`（短链接/资源式） | 不支持，`7` 会被判非法 | 用 `/article/detail?id=7`；或在 `route` 里加规则表 |
| 多级资源 `/a/b/c/d` | 第四段起被忽略 | 同上 |
| `PUT/DELETE` 语义 | 不区分 HTTP 方法 | 全部走 POST，动作名表达语义（`update`/`remove`） |
| URL 后缀 `.html` | 不支持，`.html` 会让段校验失败 | 改 `route` 白名单，或在 Web 服务器层重写掉 |
| 自定义路由表 | 没有 | 在 `route::parsePath()` 里加一层「先查表，查不到再按三段切」 |

## 排查路由问题

| 现象 | 先看哪里 |
| --- | --- |
| 访问根路径 404 | `config.php` 的缺省 `MODULE/CONTROL/ACTION` 是否指向真实存在的控制器和方法 |
| 所有地址都 404 | `.htaccess` 是否生效（`AllowOverride`）、`mod_rewrite` 是否开启；Nginx 是否配了 `try_files` |
| 子目录部署全部 404 | `SCRIPT_NAME` 的 `dirname` 与 URL 前缀是否一致（反代改写过路径时会不一致） |
| 大小写不一致才 404 | Linux 文件名大小写敏感：`userController.php` 不能写成 `UserController.php` |
| 动作找不到但方法明明存在 | 方法是不是 `private`/`static`？是不是定义在 trait 或父类里？ |
| 页面空白无报错 | 生产模式 `DEBUG=0` 时异常只回纯文本状态，先看 `Runtime/log/Ymd/error.txt` |
