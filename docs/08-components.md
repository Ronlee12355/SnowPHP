# 组件

`component/` 放的是「和应用无关、可以整个搬到别的项目」的东西。命名不遵循 PSR-4，因为文件名是 `upload.class.php` 这种老式写法，所以它们在 `core\snow` 的 `$_map` 里登记了固定映射：

```php
'component\\Upload'=>'component/upload.class.php',
'component\\Verify'=>'component/verificate.class.php'
```

加新组件时，要么照这个格式进 `$_map`，要么把文件名改成能反推路径的形式（`component/foo/bar.php` ↔ `component\foo\bar`）。

## 上传：`component\Upload`

```php
<?php
namespace app\home\controller;

class indexController extends \core\snow{
    public function upload(){
        $upload=new \component\Upload('file');          // 表单里的 input name
        $upload->allow_file_type=['jpg','jpeg','png','gif'];
        $upload->allow_mime=['image/jpeg','image/png','image/gif'];
        $upload->file_size=2 * 1024 * 1024;             // 2MB
        $upload->destination=RUNTIME.'/upload/'.date('Ym');
        $upload->upload_file_name='';

        try{
            $path=$upload->uploadFile();                 // 成功返回最终绝对路径
            $this->ajaxReturn(['code'=>0,'path'=>$path]);
        }catch(\Exception $e){
            $this->ajaxReturn(['code'=>1,'msg'=>$e->getMessage()]);
        }
    }
}
```

行为约定：

| 属性/方法 | 说明 |
| --- | --- |
| `new Upload($fileName='file')` | `$fileName` 是 `$_FILES` 的键名；找不到就抛异常 |
| `allow_file_type` | 允许的扩展名数组（小写、不带点） |
| `allow_mime` | 允许的 MIME 数组；留空 `[]` 表示不检查 MIME |
| `file_size` | 上限字节数，默认约 8.4MB |
| `destination` | 目录，不存在会自动 `mkdir 0750` |
| `upload_file_name` | 目标文件名（**不含扩展名**）；留空则用随机名；扩展名由检查出的扩展名决定，你写的不算数 |
| `uploadFile()` | 成功：移动文件并返回完整路径；失败：抛 `\Exception($error, 400)` |

七道检查（顺序固定，任一失败就抛异常）：PHP 上传错误码 → 扩展名白名单 → 大小 → 是否真是 HTTP 上传（`is_uploaded_file`）→ MIME（`finfo`，按**文件内容**判断）→ 目标路径合法性（目录、文件名、后缀必须与检查出的扩展名一致、不覆盖已有文件）→ `move_uploaded_file`。

要注意的：

- 它**不接受同名多文件**（`name[]` 数组形式会直接报错），一次一个。
- 目标存在会报错，不会覆盖。需要覆盖/改名就自己先处理。
- 上传成功的文件放在哪由你决定。**不要放进 `public/`** 直接让人下载——里面有用户内容时要走控制器读文件+鉴权。

## 验证码：`component\Verify`

两步：生成并输出图片、之后校验用户输入。

**生成图片（通常在控制器的 `verify` 动作里）：**

```php
public function verify(){
    $verify=new \component\Verify(120,40,4,'png');
    $verify->output();        // 自己发 Content-Type 和防缓存头，并 echo 图片
    exit;                     // output() 之后不要再输出任何内容
}
```

前端就是一个普通图片引用：

```html
<img src="/home/index/verify" onclick="this.src='/home/index/verify?_='+Date.now()">
```

**校验（提交表单的动作里）：**

```php
if(!\component\Verify::check(post('code'))){
    showMsg('验证码不正确');
}
```

要点：

- `check()` 是静态方法，比较前会去掉空格、忽略大小写，**并且只验证一次后立刻销毁 session 里的码**（防重放）。
- `check()` 在 session 未启用/被禁用时直接返回 `false`。
- 构造参数：宽、高、位数（默认 4）、图片类型（`png`/`jpeg`/`gif`）。
- 验证码存在 `$_SESSION['verify_code']`。多个表单共用一个 session 的时候要意识到它们是共享的。
- 依赖 GD 扩展；没有 GD 会报 `Call to undefined function imagecreatetruecolor()`。
- 字号 `$font` 会被夹到 1..5（GD 内置字体只有这么几种）。

## 加自己的组件

适合放这里的：上传、验证码、图片处理、邮件、加密工具。

不适合放这里的：任何依赖数据库、依赖路由、依赖当前用户身份的东西——那些属于模型或控制器。

新组件至少要做到：

1. 不 `echo`、不 `die`、不直接改 `$_SESSION` 以外的全局状态；
2. 失败用异常表达（带合适的 code：400 参数问题、500 内部错误）；
3. 参数在构造或方法入口校验，别等到中间才发现不对。
