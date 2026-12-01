# 数据库

## 怎么搭起来的

三层：

```
core/common/config/database.php   连接参数（环境变量 + 默认值）
        ↓
core/lib/model.php                class model extends \Medoo\Medoo
                                  —— 建连接、连接失败转成普通异常
        ↓
app/{module}/model/xxxModel.php   业务模型：声明 $table，写查询方法
```

`Medoo` 是一个「查询构造器」：你写数组，它拼 SQL 并做参数绑定。**不会帮你自动转义字符串**——但也**不需要你手动转义**，因为所有值都会走绑定。

## 写一个模型

```php
<?php

namespace app\home\model;

class mySiteModel extends \core\lib\model{
    public $table='ms_essay';

    public function getEssays(int $limit=20){
        return $this->select($this->table,'*',['LIMIT'=>$limit]);
    }
}
```

约定：

- 文件 `app/{模块}/model/{名字}Model.php`，`namespace app\{模块}\model`；
- 继承 `\core\lib\model`，不要直接 `new \Medoo\Medoo`（那样没有连接错误处理）；
- `$table` 是默认表名，方法里也可以传别的表名；
- 方法名表达业务语义（`getEssays`、`findByUser`），不要叫 `query1`。

控制器里用：

```php
$model=new \app\home\model\mySiteModel();
$list=$model->getEssays(10);
```

## Medoo 1.6 的核心坑：第二个参数

`select($table, $join, $columns = null, $where = null)` 的签名很容易写错。日常用法里：

**第二个参数固定写 `'*'`（表示「没有 JOIN」），第三个参数才是条件/排序/分页。**

```php
// 全部字段、无 JOIN、取 20 条
$this->select('ms_essay','*',['LIMIT'=>20]);

// 指定字段、带条件（注意：这里第 2 参仍是 '*'，第 3 参是 where，字段数组合并进去）
$this->select('ms_essay','*',['id'=>1]);

// 只要单列（返回纯数组，不是二维数组）
$this->select('ms_essay','title',['LIMIT'=>10]);
```

实际行为是 Medoo 内部做了「参数错位纠正」：当 `$where === null` 时，它把第三参当成 where、第二参当成 columns。所以上面两种写法都能跑，但**跟着一种写法走**，别一半一半。

## 常用查询

以下都写在模型方法里，`$this` 就是连接。

```php
// 列表：条件 + 排序 + 分页
$this->select($this->table,'*',[
    'status'=>1,
    'ORDER'=>['id'=>'DESC'],
    'LIMIT'=>[$offset,$size]          // 两个元素 = OFFSET, LIMIT
]);

// 模糊搜索
$this->select($this->table,'*',[
    'title[~]'=>'Snow',               // [~] 是 LIKE '%Snow%'
    'LIMIT'=>20
]);

// 单条
$row=$this->get($this->table,'*',['id'=>7]);          // 没有返回 null
$title=$this->get($this->table,'title',['id'=>7]);    // 只取一列时返回标量

// 新增（返回 PDOStatement，要自增 ID 用 id()）
$this->insert($this->table,[
    'title'=>$title,
    'content'=>$content,
    'create_time'=>date('Y-m-d H:i:s')
]);
$newId=$this->id();

// 更新（返回 PDOStatement，影响行数用 rowCount()）
$stmt=$this->update($this->table,['status'=>0],['id'=>7]);
$affected=$stmt->rowCount();

// 删除
$this->delete($this->table,['id'=>7]);

// 存在 / 计数 / 聚合
$this->has($this->table,'*',['id'=>7]);
$this->count($this->table,'*',['status'=>1]);
$this->max($this->table,'id');
```

条件后缀速查（Medoo 1.6）：

| 写法 | 含义 |
| --- | --- |
| `['id'=>7]` | `id = 7` |
| `['id[>]'=>7]` | `>`；同理 `[<]`、`[>=]`、`[<=]`、`[!]`、`[<>]` |
| `['title[~]'=>'Snow']` | `LIKE '%Snow%'`；`[~]` 两端自动加 `%`，`[~]` 里带 `%` 则按你的写 |
| `['id'=>[1,2,3]]` | `IN (1,2,3)` |
| `['create_time[>]'=>['2019-01-01','2019-12-31']]` | `BETWEEN` |
| `['OR'=>['a'=>1,'b'=>2]]` | `(a = 1 OR b = 2)` |
| `['id[!]'=>[1,2]]` | `NOT IN` |
| `['ORDER'=>['id'=>'DESC']]` | 排序；多字段就多键 |
| `['LIMIT'=>20]` / `['LIMIT'=>[10,20]]` | 条数 / 偏移+条数 |

## 事务

```php
$this->action(function($db){
    $db->insert('ms_essay',['title'=>'a']);
    $db->insert('ms_essay',['title'=>'b']);
});
```

闭包里抛异常会自动回滚（Medoo 内部 try/catch → rollBack 后重新抛出）。**注意**：`action()` 的闭包参数是它自己传进来的 `$db`，不是 `$this`，用 `$this` 也能跑但语义上要走 `$db`。

## 原生 SQL

```php
$this->query('SELECT * FROM "ms_essay" WHERE "id" = :id',[':id'=>7])->fetchAll();
```

- 标识符（表名/字段名）要用双引号——Medoo 连接时执行了 `SET SQL_MODE=ANSI_QUOTES`，MySQL 默认的反引号在这里不生效。
- 值一律走 `:name` 绑定，**不要字符串拼接**。真要拼标识符用 `new \Medoo\Raw('COUNT(*)')`。
- `query()` 返回 `PDOStatement`，自己 `fetchAll()`。

## 连接与错误

- 连接在 `new 模型()` 时建立（懒加载？不是——构造里就 `new PDO`）。所以每个请求只要用到模型就有一次连接开销。
- 连接失败：`core\lib\model` 捕获后写 `Runtime/log/Ymd/error.txt`，再抛 `\Exception('Database connection failed', 500)`；`SNOW_DEBUG=1` 时会附带 PDO 的原始 message，生产环境不带。
- 查询语法错误、约束冲突：因为设置了 `ERRMODE_EXCEPTION`，会抛 `PDOException`，一路冒到统一异常处理器（生产环境用户只看到 `500 Internal Server Error`，堆栈在日志里）。
- 因此**控制器里不需要写 `try/catch` 包数据库操作**，除非你确实要「失败了就换个页面」。

## 现在只支持单库

`model::__construct()` 不接收参数，连接参数只从 `database.php`（及 `Runtime` 覆盖）来。要多库/多连接，写法是：

```php
<?php
namespace app\home\model;

class logModel extends \core\lib\model{
    public function __construct(){
        $db=\core\lib\config::getAllConfig('database');
        $db['database_name']='mySite_log';       // 换库名，其余复用
        \Medoo\Medoo::__construct($db);          // 直接调祖父类的构造
    }
}
```

## 建议

- 所有用户输入进 SQL 之前，用 `post('id','int')` / `get('id','int')` 做类型化，比「相信它是个数字」可靠。
- 表结构里用 `utf8mb4`（连接已经是了，表也要是），否则 emoji 会截断或报错。
- 列表查询一定要带 `LIMIT`；`select` 不带限制会把整表读进内存。
- Medoo 1.6 是 2018 年的版本（`composer.json` 里是 `*`）。要升级到 2.x 的话 API 有变化（`select` 签名、`Raw` 的位置），升级前先看官方 upgrade 指南。
