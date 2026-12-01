# 部署

## 硬性要求

| 项 | 值 | 说明 |
| --- | --- | --- |
| PHP | ≥ 7.1 | `index.php` 开头会检查，低了直接 `die` |
| 扩展 | `pdo_mysql`、`gd`、`fileinfo`、`json` | 数据库、验证码、MIME 检测；`mbstring` 建议装 |
| 写权限 | `Runtime/` 可写 | 日志、上传、本地数据库覆盖都在这 |
| Composer | 装依赖用 | `vendor/` 不进版本库 |

## Apache

DocumentRoot 指向项目根（`index.php` 所在目录）。`.htaccess` 已经写好，需要：

- `mod_rewrite` 开启，且 `AllowOverride All`（至少要允许 `FileInfo`）；
- `mod_authz_core`（Apache 2.4）或旧版的 `Order/Deny`，`.htaccess` 里都覆盖了。

`.htaccess` 干了四件事：

1. 关目录列表，开启重写；
2. `/public/` 下真实存在的文件直接放行（静态资源不走 PHP）；
3. 其他请求全部重写到 `index.php`，带 `QSA` 保留查询串；
4. 挡住 `/core`、`/app`、`/component`、`/vendor`、`/Runtime`、点文件、`.md/.json/.lock/.log/.sql/.sh`；并且只允许 `index.php` 执行，其他 `.php` 即使被直接请求也不执行（第二层保险）。

生产环境注入环境变量（`<VirtualHost>` 内）：

```apache
SetEnv SNOW_DEBUG 0
SetEnv SNOW_DB_NAME mySite
SetEnv SNOW_DB_SERVER 127.0.0.1
SetEnv SNOW_DB_USER snow
SetEnv SNOW_DB_PASSWORD 你的密码
```

或者不注入，改用 `Runtime/config/database.php` 覆盖（不进版本库、不需要重启）。

## Nginx

Nginx 不读 `.htaccess`，要自己写等价规则（**最容易漏的是「禁止访问 core/app/component/vendor/Runtime」**）：

```nginx
server {
    root /path/to/SnowPHP;
    index index.php;

    location /public/ {
        try_files $uri =404;
        expires 7d;
    }

    location ~ ^/(core|app|component|vendor|Runtime)/ {
        return 404;
    }

    location ~* \.(md|json|lock|log|sql|sh)$ {
        return 404;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param SNOW_DEBUG 0;
        fastcgi_param SNOW_DB_NAME mySite;
        fastcgi_pass unix:/run/php/php-fpm.sock;
    }
}
```

注意 `location / { try_files ... /index.php?$query_string; }` 和 `location ~ \.php$` 的组合：前一条把不存在的路径交给 `index.php`，后一条负责执行。别写成 `try_files $uri /index.php` 不带查询串，那样路由参数会丢。

## 本地开发（PHP 内置服务器）

```bash
cd /path/to/SnowPHP
SNOW_DEBUG=1 php -S 127.0.0.1:8000 router.php
```

`router.php` 只做两件事：`/public/` 下的真实文件直接返回，其余全部 `require index.php`。**它只用于本地**，不要在生产用内置服务器。

## 目录权限

```bash
chown -R www-data:www-data /path/to/SnowPHP/Runtime
chmod -R 750 /path/to/SnowPHP/Runtime
```

`Runtime/` 要可写；其余目录保持只读（Web 进程只需要读）。`vendor/`、`core/`、`app/` 不要给写权限。

## 上线检查清单

- [ ] `SNOW_DEBUG` 未设置或为 `0`，错误页不是 Whoops
- [ ] 数据库凭据通过环境变量或 `Runtime/config/database.php` 提供，不在 `core/common/config/database.php` 里
- [ ] `.htaccess`/Nginx 规则生效：直接访问 `/core/snow.php`、`/Runtime/log/20260101/log.txt` 返回 404
- [ ] `Runtime/` 可写，日志在生成
- [ ] `vendor/` 已 `composer install --no-dev`（Whoops 只是 dev 依赖？——实际在 `require` 里，见下）
- [ ] HTTPS 开启（否则表单和 session cookie 明文传输）
- [ ] PHP `date.timezone` 与 `config.php` 的 `TIME_ZONE` 一致
- [ ] 上传目录不在 Web 可直连的位置，或访问时有鉴权

关于 `vendor/`：`index.php` 无条件 `require vendor/autoload.php`。`composer.json` 的 `require` 段里有 `filp/whoops`、`symfony/var-dumper`、`catfan/medoo`，所以 `composer install --no-dev` 装出来的环境里 Whoops 依然存在，`SNOW_DEBUG=1` 照常可用。

**注意 `composer.json` 里的仓库配置**：早期版本把 `packagist` 指向了 `https://packagist.phpcomposer.com`（国内镜像），该镜像现在返回 404，会让 `composer install` 直接失败。当前版本已移除该配置，走官方 packagist。如果你手里是旧副本，删掉 `repositories` 段即可。改动之后 `composer.lock` 的 content-hash 会不匹配（安装时提示 lock 文件过期），用下面这条只刷新哈希、不升级任何包：

```bash
composer update --lock
```

## 子目录部署（`/snow/`）

路由已经处理了脚本目录前缀（`route` 会剥掉 `dirname(SCRIPT_NAME)`），所以 `/snow/home/index/index` 能正确解析。**但模板里的静态资源用的是 `/public/...` 绝对路径**，子目录部署时会指向站点根。两种改法：

1. 在 Web 服务器把 `/public/` alias 到项目 `public/`；
2. 或把项目放到独立域名/端口下。

这是已知限制，没有内置的 `ASSET_URL` 之类配置。

## 备份

要备份的只有：`app/`、`core/`（如果你改过框架）、`component/`、`public/`、数据库、以及 `Runtime/config/database.php`（只在你用它存凭据时）。
`Runtime/log/`、`Runtime/upload/`、`vendor/` 不必进备份（`vendor/` 靠 `composer.lock` 还原）。
