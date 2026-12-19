# F-Droid Store Web

一个现代化的 **只读** F-Droid 源浏览器：在配置文件 `config/config.php` 中声明
F-Droid 源地址后，自动读取该源的 `entry.json` / `index-v2.json`，展示源信息、全部包列表、
搜索/筛选结果与应用详情页。不包含任何管理后台，也不会修改远端仓库。
网页端不提供任意源地址输入，只有配置文件中声明的源可以被抓取和浏览。

- **PHP 8.5+**，无 Composer / 框架运行时依赖
- 默认 **纯文件存储**（不需要数据库）；可选 `sqlite` / `mysql` / `pgsql` 存储收藏夹
- 面向 **Weblate** 的 `.po` 语言文件体系，支持 `?lang=`、cookie 与 `Accept-Language` 切换界面语言
- 服务端完成 HTML 白名单净化、Markdown 粗斜体渲染、图标/截图代理与缓存
- 响应式深浅色界面，带自动补全、复制按钮、无 JS 也可完整浏览

## 功能

| 页面 | 地址 | 说明 |
| --- | --- | --- |
| 首页 | `/` | 直接 302 进入默认源路径 `/source/<默认源 ID>`（顶栏显示当前源图标/名称/索引同步状态；多源时下拉切换，单源时隐藏下拉菜单） |
| 源总览 | `/source/<源 ID>`（`/source` 使用默认源） | 官方源展示页：源图标/简介/统计、快速导入 F-Droid、分类 / 反特性 / 许可证筛选、排序、分页、全部应用 |
| 快速导入源 | `/import/<源 ID>`（`/import` 使用默认源） | 302 跳转到 `fdroidrepos://...`，供分享或一键在 F-Droid 客户端中添加源；支持配置 fingerprint |
| 应用详情 | `/source/<源 ID>/app/<包名>` | 本地化简介与描述、截图、宣传图、版本历史、权限、签名者、反特性、捐赠/源码链接 |
| F-Droid 分享链接 | `/packages/<包名>`、`/source/<源 ID>/packages/<包名>` | 兼容 F-Droid `webBaseUrl` 生成的链接；多源时 `/packages/<包名>` 先找默认源再查其他已缓存源，也可用 `/source/<源 ID>/packages/<包名>` 明确指定源 |
| 搜索 | `/source/<源 ID>?q=<关键词>`（`/search` 兼容） | 站内搜索 |
| 自动补全 | `/api/suggest?repo=<源 ID>&q=<前缀>` | 输入框建议 |
| JSON API | `/api/repo`、`/api/packages`、`/api/package`、`/api/meta` 等 | 只读 JSON 接口 |
| OpenSearch | `/opensearch.xml` | 浏览器搜索插件 |
| 健康检查 | `/healthz` | 运行状态 |

常用查询参数：`q`、`category`、`anti`（可重复）、`anti_mode=any|all|none|clean`、
`license`、`sort=relevance|name|updated|added|version|size|size_asc`、`page`、`per_page`、
`lang=<界面语言>`。其中 `anti_mode=clean` 只显示没有任何反特性的应用。

## 环境要求

- PHP **8.5**（开发与测试环境为 PHP 8.5.13）
- 必需扩展：`json`、`mbstring`、`curl`（或允许 `allow_url_fopen` 回退）
- 推荐扩展：`gettext`（原生复数与 `.mo` 加载；缺失时自动回退纯 PHP 读取 `.po`）
- 可选扩展：`pdo_mysql` / `pdo_sqlite` / `pdo_pgsql`（仅启用数据库存储时需要）
- 辅助工具（仅维护翻译/测试用）：Python 3、`gettext-tools`（`msgfmt` / `msgcmp`）

默认 `memory_limit` 建议不低于 `512M`；解析完整 F-Droid 官方索引（约 78 MB JSON）
时峰值内存较高，建议在 `php.ini` 或 pool 配置中设为 `-1` 或至少 `1G`。

## 快速开始

1. 源列表独立保存在 CSV 表格 `config/repos.csv`（已 `gitignore`，不会被 `git pull` 覆盖）：

```bash
cp config/repos.example.csv config/repos.csv
```

表格列：`id,name,url,description,fingerprint,website,badge,default`

```csv
id,name,url,description,fingerprint,website,badge,default
tuna,F-Droid（清华 TUNA 镜像）,https://mirrors.tuna.tsinghua.edu.cn/fdroid/repo,官方 F-Droid 应用源,,,官方源,1
spark,Spark ORG 官方源,https://fdroid.sparkorg.dpdns.org/repo,Spark ORG 官方源,,,,,
```

- `default` 列填 `1` / `true` / `yes` 表示默认源；都不填时取第一行。
- `description` 含逗号时用双引号包住；以 `#` 开头的行会被忽略。
- `fingerprint` 可选，用于生成带指纹的 `fdroidrepos://` 快速导入链接。

`config/config.php` 只保存应用级配置（缓存、主题、默认排序等）。

2. 启动服务：

```bash
# 开发时使用 PHP 内置服务器
php -S 127.0.0.1:8080 -t public public/index.php
```

3. 打开 `http://127.0.0.1:8080/`，会自动进入默认源 `/source/tuna`（`default_repo`
   对应 `repos` 的键；未设置时使用第一个源）。每个源有独立路径
   `/source/<源 ID>` 与 `/source/<源 ID>/app/<包名>`；多源时顶栏提供下拉菜单切换，
   只有一个源时自动隐藏。旧的 `/source?repo=<ID>`、`/source/app?id=<包名>` 仍兼容。

在 `config/repos.csv` 配置 `fingerprint`（F-Droid 源签名证书 SHA-256）后，源页面与 `/import/<源 ID>` 会生成带指纹的
`fdroidrepos://` 快速导入链接；页面上同时提供“快速导入到 F-Droid”和复制导入链接按钮。

### 多源部署建议
- 网页内每个源有独立路径 `/source/<源 ID>`、`/source/<源 ID>/app/<包名>`，顶栏下拉菜单切换。
- 如果多个 F-Droid 源共用一个域名，建议把每个源的 `webBaseUrl` 设置为
  `https://域名/source/<源 ID>`（或 `https://域名/source/<源 ID>/packages/`），
  F-Droid 生成的分享链接会变成 `/source/<源 ID>/packages/<包名>`，不会互相冲突。
- 旧的 `/packages/<包名>` 仍兼容：先查默认源，找不到再按配置顺序查其他已缓存的源。

源索引更新统一由命令行脚本 `bin/update.php` 完成（网页端不提供刷新，默认也不联网抓取）：

```bash
# 手动更新所有源（在项目根目录执行）
php bin/update.php
# 或只更新指定源 ID
php bin/update.php tuna
# 以 www-data 身份执行（与 cron 一致）
sudo -u www-data php8.5 bin/update.php

# 安装每小时自动更新的 crontab（root 执行；项目目录已归 www-data 所有，无需再 chown）
sudo -u www-data mkdir -p /srv/Fdroid-Store-Webpage/storage/logs
sudo crontab -u www-data -e
# 在编辑器中加入这一行：
# 0 * * * * /usr/bin/php8.5 /srv/Fdroid-Store-Webpage/bin/update.php >> /srv/Fdroid-Store-Webpage/storage/logs/update.log 2>&1
```

脚本会下载并校验对应源的 `entry.json` 与 `index-v2.json`，写入
`storage/repos/<slug>/`，并重建 `packages.idx.json` 目录缓存；日志在
`storage/logs/update.log`。脚本位于 `public/` 之外且带 CLI 检查，不能被 Web 访问。
兼容形式 `?url=<配置内的源地址>` 也可以定位到同一个已配置源，但不在配置中的地址会被拒绝（400）。

> 站点页面路由使用 `/source` 与 `/source/app`，**不占用 `/repo/` 路径**，避免与
> F-Droid 镜像源自身可能使用的 `/repo/` 路径冲突；抓取索引时仍会自动探测源地址下的
> `/repo/`、`/fdroid/repo/` 等常见子路径。

### nginx + PHP 8.5 FPM 部署

仓库内提供了可直接使用的配置模板：

- `deploy/nginx-fdroid-web.conf`（默认监听 `8081`，使用
  `unix:/run/php/php8.5-fpm.sock`）
- `deploy/php-fpm-99-fdroid-web.ini`（把 `memory_limit` 调到 `1G`，
  `max_execution_time` 调到 `120`；默认 128M 不够解析完整 78MB 索引）

部署步骤（当前环境已安装 nginx 与 php8.5-fpm，但需要 root 权限写入系统配置）：

```bash
# 在服务器上的项目目录执行
cd /srv/Fdroid-Store-Webpage

# 如果之前执行失败留下了悬空软链，先清掉，避免 nginx -t 报错
sudo rm -f /etc/nginx/sites-enabled/fdroid-store-web

# 1) nginx 站点（配置里的 root 是 /srv/Fdroid-Store-Webpage/public）
sudo cp deploy/nginx-fdroid-web.conf /etc/nginx/sites-available/fdroid-store-web
sudo ln -sf /etc/nginx/sites-available/fdroid-store-web /etc/nginx/sites-enabled/fdroid-store-web
sudo nginx -t && sudo systemctl reload nginx

# 2) PHP 8.5 FPM 内存/超时
sudo cp deploy/php-fpm-99-fdroid-web.ini /etc/php/8.5/fpm/conf.d/99-fdroid-web.ini
sudo systemctl restart php8.5-fpm

# 3) 权限：如果整个项目目录已归 www-data 所有，可直接跳过；
#    否则让 www-data 能写 storage/ 并读取项目：
# sudo chown -R www-data:www-data /srv/Fdroid-Store-Webpage
# sudo chmod -R u+rwX,go+rX /srv/Fdroid-Store-Webpage
```

如果服务器上的仓库还没有 `deploy/` 目录，先在 `/srv/Fdroid-Store-Webpage` 中
`git pull` 更新到最新提交，再执行以上命令。

完成后访问 `http://<服务器地址>:8081/`。如果 80/443 可用，把配置里的 `listen`
改为 `80`（或加 SSL server 块）即可。静态资源由 nginx 直接返回，所有动态请求经
`public/index.php` 交给 PHP-FPM；`/repo` 不注册应用路由，不会与镜像的 `/repo/`
路径冲突。

需要写权限的目录只有 `storage/`（索引缓存、`repo.json`、`packages.idx.json`、
编译后的 `.mo`）。图标/截图由浏览器直接加载源站 URL，服务端不代理媒体，避免攻击者借本机 IP 刷源站。无需启动 MySQL、Redis 或容器。

## 配置

应用配置文件：`config/config.php`；源列表配置文件：`config/repos.csv`（模板为 `config/repos.example.csv`，已忽略，不随 git 覆盖）。

| 键 | 默认值 | 说明 |
| --- | --- | --- |
| `default_sort` | `popular` | 列表默认排序：`popular`（热门估算）、`updated`、`added`、`name`、`version`、`size`、`size_asc`、`relevance`；热门按索引内更新活跃度、版本数与元数据完整度估算（F-Droid 索引不含真实下载量） |
| `data_dir` | `storage/` | 数据目录 |
| `index_ttl` | `21600` | 索引缓存有效期（秒） |
| `http_timeout` | `20` | 单次 HTTP 超时 |
| `max_index_bytes` | `268435456` | 下载索引大小上限 |
| `allow_remote_fetch` | `false` | 网页端是否允许联网抓取；建议保持 `false`，由 `bin/update.php`（cron）负责更新索引 |
| `storage` | `file` | `file` / `sqlite` / `mysql` / `pgsql` |
| `storage_dsn` | 空 | 如 `sqlite:/var/lib/fdroid-web/app.sqlite`、`mysql:host=...;dbname=...` |
| `storage_user` / `storage_password` | 空 | 数据库账号（sqlite 可留空） |
| `android_locales` | 映射表 | 界面语言 → 索引内 Android 语言标签（如 `zh_CN` → `zh-CN`、`zh-rCN`、`zh-Hans`、`zh`） |

### 存储后端

默认 `storage = file` 完全不需要数据库：键值数据写入 `storage/kv/*.json`。
若配置了 `storage` 与 `storage_dsn` 且对应 PDO 驱动可用，则启用 `PdoStorage`（表结构
在首次连接时自动创建，仅保存少量键值与收藏夹）。**驱动缺失或连接失败会自动降级到
文件存储**，不会阻断页面访问。当前环境检测到的 PDO 驱动可通过 `/api/meta` 查看。

## 翻译与 Weblate

- 唯一翻译源文件：`locales/<语言代码>.po`（当前提供 `en.po` 与 `zh_CN.po`）。
- 源码中界面文案使用中文作为 `msgid`，通过 `t('...')`、`tn('单数','复数',n)` 与
  `_('...')` 标记；解析后的错误文案集中在 `Router::translateError()` 以字面量形式标记。
- 模板提取模板：`locales/app.pot`。
- 运行时 `App` 启动时会把所有 `.po` 编译到
  `storage/locale/<code>/LC_MESSAGES/fdroid-store-web.mo`；优先调用原生
  `gettext()` / `ngettext()`，不可用时自动回退到内存 `.po` 目录，无内置机器翻译。
- 语言选择顺序：`?lang=`（同时写入 `fd_lang` cookie）→ cookie → `Accept-Language` →
  默认 `en`。切换语言只影响界面与索引内元数据的语言匹配，不改变 URL 路径。
- 新增语言：在 `locales/` 放入 `<code>.po`（包含 `Language:` 与
  `Language-Native:` 头部）；可选地在 `config/config.php` 的 `android_locales` 中补充
  索引语言映射。

从源码重新生成模板并检查翻译文件：

```bash
python3 bin/build-pot.py            # 重新生成 locales/app.pot
msgfmt --check -o /dev/null locales/en.po
msgfmt --check -o /dev/null locales/zh_CN.po
msgcmp --use-untranslated locales/en.po locales/app.pot
```

Weblate 可直接以 `locales/app.pot` 为模板、以 `locales/*.po` 为目标语言文件接入；
合并 Weblate 提交后的 `.po` 即可生效，无需重新生成任何 PHP 代码。

## 测试

```bash
php tests/run.php                 # 全部测试
php tests/run.php http            # 只跑名称包含 http 的测试段
```

测试不依赖 PHPUnit，内置轻量断言运行器，覆盖：

- i18n：`.po` 解析、`.mo` 生成（用 `msgunfmt` 与 Python `gettext` 实际加载验证）、语言协商与复数规则
- 索引：fixture 仓库构建、搜索、筛选、反特性并集、分页、facet、本地化回退
- HTTP：配置源（`repo` ID 与默认源）、fixture 静态服务器 + 应用 Kernel 端到端渲染、中文界面、API、收藏夹持久化
- 完整性校验：`entry.json` SHA-256 不一致时返回 502 且不写入损坏缓存
- 离线模式：已缓存源可离线浏览，未缓存源返回 503
- 真实索引（若存在 `/tmp/opencode/tuna_index-v2.json`）：5152 个包完整目录构建、
  搜索/筛选、PipePipe 详情页渲染与耗时/内存统计

本机实测（真实清华镜像索引，78 MB）：完整目录构建约 6.7 秒，缓存重载约 0.6 秒；
单次详情页请求约 4 秒（峰值内存约 1 GB，主要来自 PHP 解析完整 JSON 索引）。
