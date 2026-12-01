# 视图与模板

## 模板就是 PHP 文件

SnowPHP 没有模板引擎。模板是 `.html` 后缀的普通 PHP 文件，`render()` 里 `extract()` 变量后直接 `include`。所以模板里能写任何 PHP——**这也意味着安全责任在你**。

## 模板放在哪

`app/{模块}/view/{控制器}/{方法}.html`，由 `render()` 的参数决定：

| 写法 | 渲染的文件 | 用途 |
| --- | --- | --- |
| `$this->render()` | `app/{模块}/view/{当前控制器}/{当前方法}.html` | 绝大多数情况 |
| `$this->render('edit')` | `app/{模块}/view/{当前控制器}/edit.html` | 同一个控制器的另一个页面 |
| `$this->render('index/detail')` | `app/{模块}/view/index/detail.html` | 跨控制器复用页面 |

`render()` 会做两道检查：参数只允许字母数字下划线横线斜杠、不允许 `..`；拼出来的文件必须真实存在，否则抛 404。

## 变量从哪来

只有 `assign()` 进去的变量（以及 PHP 超全局变量、常量）：

```php
// 控制器
$this->assign('title','文章列表');
$this->assign('essayList',$list);
$this->render();
```

```html
<!-- 模板 -->
<h4><?php echo htmlspecialchars($title); ?></h4>
<?php foreach($essayList as $row){ ?>
    <p><?php echo htmlspecialchars((string)$row['title']); ?></p>
<?php } ?>
```

要点：

- `extract()` 把 `assign()` 的键铺成局部变量，所以模板里用 `$title` 而不是 `$this->assign['title']`。
- **模板里没有 `$this`**——`render()` 是 `snow` 的方法，`include` 时 `$this` 指向控制器实例，但它是 private 上下文里的东西，别在模板里调控制器方法。要复用逻辑就写进模型或在控制器里算好。
- 没赋值的变量在模板里直接写会触发 `Undefined variable` 警告（生产环境被 `display_errors=Off` 吞掉，调试模式会显示）。**不要依赖这一点**，该传的变量都传。

## 转义规则

输出任何可能来自用户/数据库的文本，一律：

```php
<?php echo htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
```

框架里有一个现成的 `trimData()`（`trim` + 同样参数的 `htmlspecialchars`），但它同时会去空格，只适合表单回填这类场景。

| 场景 | 做法 |
| --- | --- |
| 文本节点 | `htmlspecialchars($v)` |
| 属性值 | 同上，且属性用双引号包起来 |
| 富文本（允许部分 HTML） | 白名单过滤（`strip_tags($v,'<p><br><strong>')` 或专门的 HTML 净化库），**不能只靠 `htmlspecialchars`** |
| URL 参数 | `urlencode()` / `http_build_query()` |
| JS 变量 | `json_encode($v)`，不要拼字符串 |
| 数字 | `(int)$v` / `intval($v)` |

数据库层已经用参数绑定防注入，但**注入防护和 XSS 防护是两件事**，输出转义不能省。

## 引入前端资源

`public/` 是唯一对外可见的静态目录，引用时带前导斜杠：

```html
<link rel="stylesheet" href="/public/js/materialze/css/materialize.min.css">
<script src="/public/js/jquery-2.0.0.min.js"></script>
<script src="/public/js/materialze/js/materialize.min.js"></script>
```

**必须用绝对路径**：在 `/admin/user/list` 这种深层路由下，`css/x.css` 会被解析成 `/admin/user/css/x.css`。

部署在子目录时（`/snow/`），前导斜杠会指向站点根而不是项目根，这时要么在模板里拼 `dirname($_SERVER['SCRIPT_NAME'])`，要么在 Web 服务器层做别名。项目里目前没有封装这个，属于已知限制。

## 复用页面片段

没有布局/区块机制，用 `include`：

```html
<!-- app/home/view/index/index.html -->
<?php include APP.'/home/view/common/header.html'; ?>
<main>...</main>
<?php include APP.'/home/view/common/footer.html'; ?>
```

片段文件里同样能拿到当前作用域的变量（`include` 共享作用域）。要传参数给片段，就在 include 之前临时赋值：

```php
<?php $pageTitle='用户列表'; include APP.'/home/view/common/header.html'; ?>
```

## 错误页不是模板

`404`、`500` 这些响应由 `index.php` 里的统一异常处理器直接输出四行纯文本（`Not Found` / `Internal Server Error`），**不走 `render()`**。要好看的错误页，得在异常处理器里改成 `include` 一个模板文件（注意此时 `assign`/`render` 不可用，因为异常可能发生在任何阶段）。

## 模板里该做与不该做

| 该做 | 不该做 |
| --- | --- |
| 只做展示和简单循环 | 查询数据库、调用模型 |
| 计算展示用的格式化（日期、金额） | 写业务规则判断（放到控制器/模型） |
| 用 `htmlspecialchars` 输出 | 直接 `echo $row['content']` 输出富文本 |
| 用 `<?= ?>` 短标签（需确认 `short_open_tag`）或 `<?php echo ?>` | 混用两三种标签风格 |

`<?= ?>` 从 PHP 5.4 起始终可用，不受 `short_open_tag` 影响，但项目现有模板统一用 `<?php echo ...; ?>`，跟着写。

## 排查模板问题

| 现象 | 原因 |
| --- | --- |
| `No such file` | 路径算错了：确认控制器 `extends \core\snow`、确认文件名大小写、确认 `view/{控制器}/{方法}.html` 层级 |
| `Invalid view file` | `render()` 参数里带了非法字符（比如 `../`） |
| 变量全丢了 | 在 `render()` 之前赋值了吗？`assign` 之后又 `render('别的模板')` 不会丢，但如果控制器方法里 `new` 了另一个 `snow` 实例就不共享 |
| 页面里输出 `<?php` 原文 | 模板扩展名被别的规则处理了、或 PHP 没有解析该文件（比如 `.html` 没交给 PHP 处理）——本项目模板是被 `include` 的 PHP 文件，不经过 Web 服务器解析，所以这种情况下典型原因是文件里用了 `<? ?>` 短标签而 `short_open_tag=Off` |
| 资源 404 | 用了相对路径，或 `.htaccess` 把 `/public/` 挡了 |
