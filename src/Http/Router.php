<?php

declare(strict_types=1);

namespace FdroidWeb\Http;

use FdroidWeb\Core\App;
use FdroidWeb\Core\AppException;
use FdroidWeb\Core\View;
use FdroidWeb\Repo\RepoFetcher;

/**
 * 前端控制器：路由 + 中间件（语言协商、错误页、安全头）。
 *
 * 路由表（只读，无管理后台）：
 *   GET  /                              首页：源地址输入 + 最近/已保存源
 *   GET  /source/<源 ID>                  源总览：源信息、统计、分类/反特性 facet、全部应用
 *   GET  /source/<源 ID>/app/<包名>       应用详情
 *   GET  /packages/<包名>                 F-Droid webBaseUrl 兼容包详情（默认/自动匹配源）
 *   GET  /source/<源 ID>/packages/<包名> 多源场景下按源区分的 F-Droid 分享链接
 *   GET  /import?repo=<源 ID>            快速导入：302 到 fdroidrepos:// 深链
 *   GET  /search?repo=<源 ID>&q=<关键词> 站内搜索（也可在 /source 上带 q）
 *   GET  /api/repo?url=                 源信息 + 统计（JSON）
 *   GET  /api/packages?url=&q=&...      包列表（JSON）
 *   GET  /api/package?url=&id=          包详情（JSON）
 *   GET  /api/search?url=&q=            搜索建议（JSON，供输入框自动补全）
 *   GET  /api/suggest?url=&q=           同上（别名）
 *   GET  /api/discover?url=             仅探测/校验源地址（不下载完整索引）
 *   GET  /opensearch.xml                浏览器搜索插件（OpenSearch）
 *   GET  /locale/<code>.js              语言切换下拉框的本地化语言名（Weblate 生成的界面语言列表）
 *   GET  /healthz                       健康检查
 */
final class Router
{
    /** @var list<array{method:string, pattern:string, handler:array{0:string,1:string}}> */
    private array $routes = [];
    private View $view;
    /** @var list<string> */
    private array $registeredRepos = [];

    public function __construct(private App $app)
    {
        $this->view = new View($app->rootDir() . '/templates', $app->i18n);
        $r = fn(string $m, string $p, string $c, string $f) => $this->route($m, $p, $c, $f);
        $r('GET', '#^/$#', 'PageController', 'home');
        $r('GET', '#^/source/?$#', 'PageController', 'repo');
        $r('GET', '#^/source/app/?$#', 'PageController', 'app');
        $r('GET', '#^/source/(?P<repo>[A-Za-z0-9._-]+)/app/(?P<id>[^/]+)/?$#', 'PageController', 'app');
        $r('GET', '#^/source/(?P<repo>[A-Za-z0-9._-]+)/packages/(?P<id>[^/]+)/?$#', 'PageController', 'packages');
        $r('GET', '#^/source/(?P<repo>[A-Za-z0-9._-]+)/?$#', 'PageController', 'repo');
        $r('GET', '#^/packages/(?P<id>[^/]+)/?$#', 'PageController', 'packages');
        $r('GET', '#^/import/?$#', 'PageController', 'import');
        $r('GET', '#^/import/(?P<repo>[A-Za-z0-9._-]+)/?$#', 'PageController', 'import');
        $r('GET', '#^/search/?$#', 'PageController', 'search');
        $r('GET', '#^/api/repo/?$#', 'ApiController', 'repo');
        $r('GET', '#^/api/packages/?$#', 'ApiController', 'packages');
        $r('GET', '#^/api/package/?$#', 'ApiController', 'package');
        $r('GET', '#^/api/search/?$#', 'ApiController', 'search');
        $r('GET', '#^/api/suggest/?$#', 'ApiController', 'search');
        $r('GET', '#^/api/discover/?$#', 'ApiController', 'discover');
        $r('GET', '#^/api/meta/?$#', 'ApiController', 'meta');
        $r('GET', '#^/opensearch\.xml$#', 'PageController', 'opensearch');
        $r('GET', '#^/healthz$#', 'PageController', 'healthz');
        $r('POST', '#^/api/favorites/?$#', 'ApiController', 'favoriteAdd');
        $r('DELETE', '#^/api/favorites/?$#', 'ApiController', 'favoriteRemove');
        $r('GET', '#^/api/favorites/?$#', 'ApiController', 'favorites');
    }

    private function route(string $method, string $pattern, string $controller, string $action): void
    {
        $this->routes[] = ['method' => $method, 'pattern' => $pattern, 'handler' => [$controller, $action]];
    }

    /** 解析出当前语言并注入视图全局变量，返回 cookie 头（如有）。 */
    private function negotiate(Request $req): ?string
    {
        $res = $this->app->i18n->negotiate($req->query, $req->cookies, $req->header('accept-language'));
        $this->app->i18n->setLocale($res['locale']);
        $cookie = null;
        if (($res['from'] ?? '') === 'query' || (($res['from'] ?? '') === 'cookie' && ($req->cookies['fd_lang'] ?? '') !== $res['locale'])) {
            $cookie = \FdroidWeb\Core\I18n::cookieHeader($res['locale']);
        }
        return $cookie;
    }

    public function handle(Request $req): Response
    {
        $cookie = null;
        try {
            $cookie = $this->negotiate($req);
            $this->view->addGlobal('app', $this->app);
            $this->view->addGlobal('i18n', $this->app->i18n);
            $this->view->addGlobal('locale', $this->app->i18n->current());
            $this->view->addGlobal('locales', $this->app->i18n->availableLocales());
            $this->view->addGlobal('current_path', $req->path);
            $this->view->addGlobal('current_query', $req->query);
            $this->view->addGlobal('configured_repos', $this->app->repos());
            $this->view->addGlobal('default_repo_key', $this->app->defaultRepoId());

            $effectiveMethod = $req->method === 'HEAD' ? 'GET' : $req->method;
            foreach ($this->routes as $route) {
                if ($route['method'] !== $effectiveMethod || !preg_match($route['pattern'], $req->path, $m)) {
                    continue;
                }
                [$controller, $action] = $route['handler'];
                $class = 'FdroidWeb\\Controller\\' . $controller;
                $instance = new $class($this->app, $this->view, $req);
                $response = $instance->$action($m);
                if ($cookie !== null && $this->isHtml($response)) {
                    $response = $response->withHeader('Set-Cookie', $cookie);
                }
                if ($req->method === 'HEAD') {
                    return new Response('', $response->status, $response->headers);
                }
                return $response;
            }
            throw AppException::notFound();
        } catch (AppException $e) {
            $response = $this->errorResponse($req, $e);
        } catch (\Throwable $e) {
            error_log('[fdroid-web] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $response = $this->errorResponse($req, new AppException('服务器内部错误', 500, defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : null));
        }
        if ($cookie !== null && $this->isHtml($response)) {
            $response = $response->withHeader('Set-Cookie', $cookie);
        }
        if ($req->method === 'HEAD') {
            $response = new Response('', $response->status, $response->headers);
        }
        return $response;
    }

    /**
     * 把 AppException 的消息映射为可翻译的 UI 文案（字面量供 xgettext 提取）。
     *
     * @param array<string,mixed> $params
     */
    private function translateError(string $message, array $params): string
    {
        $tr = $this->app->i18n;
        return match ($message) {
            '页面不存在' => $tr->t('页面不存在'),
            '源地址格式无效' => $tr->t('源地址格式无效'),
            '仅支持 http/https 源地址' => $tr->t('仅支持 http/https 源地址'),
            '缺少源地址' => $tr->t('缺少源地址'),
            '未配置 F-Droid 源' => $tr->t('未配置 F-Droid 源'),
            '未配置的源地址' => $tr->t('未配置的源地址'),
            '网页端已禁用远程抓取' => $tr->t('网页端已禁用远程抓取'),
            '缺少包名' => $tr->t('缺少包名'),
            '应用不存在' => $tr->t('应用不存在'),
            '当前环境禁止远程抓取索引且本地无缓存' => $tr->t('当前环境禁止远程抓取索引且本地无缓存'),
            '索引校验失败：index-v2.json 的 sha256 与 entry.json 不一致' => $tr->t('索引校验失败：index-v2.json 的 sha256 与 entry.json 不一致'),
            'index-v2.json 格式无效：缺少 packages 或 JSON 解析失败' => $tr->t('index-v2.json 格式无效：缺少 packages 或 JSON 解析失败'),
            '服务器内部错误' => $tr->t('服务器内部错误'),
            default => $message,
        };
    }

    private function isHtml(Response $r): bool
    {
        return str_contains($r->headers['Content-Type'] ?? '', 'text/html');
    }

    private function errorResponse(Request $req, AppException $e): Response
    {
        $wantsJson = str_starts_with($req->path, '/api/') || $req->wantsJson() && !$req->wantsHtml();
        if ($wantsJson) {
            $data = [
                'error' => [
                    'code' => $e->status,
                    'message' => $this->translateError($e->getMessage(), $e->params),
                ],
            ];
            if ($e->suggestion !== null) {
                $data['error']['suggestion'] = $this->app->i18n->t($e->suggestion);
            }
            return Response::json($data, $e->status);
        }
        try {
            $html = $this->view->render('error', [
                'title' => $e->status === 404 ? $this->app->i18n->t('页面不存在') : $this->app->i18n->t('出错了'),
                'status' => $e->status,
                'message' => $this->translateError($e->getMessage(), $e->params),
                'suggestion' => $e->suggestion !== null ? $this->app->i18n->t($e->suggestion) : null,
                'recent' => $this->recentRepos(),
                'query' => $req->query,
            ]);
            return Response::html($html, $e->status);
        } catch (\Throwable) {
            return Response::text($e->getMessage(), $e->status);
        }
    }

    /**
     * 最近访问/已保存的源（从缓存目录数据聚合，无需数据库）。
     *
     * @return list<array{url:string, name:string, fetched_at:int, num_packages:int}>
     */
    private function recentRepos(): array
    {
        $out = [];
        $dir = $this->app->dataDir . '/repos';
        foreach (glob($dir . '/*/repo.json') ?: [] as $file) {
            $meta = \FdroidWeb\Core\Filesystem::readJson($file);
            if ($meta === null || empty($meta['sourceUrl'])) {
                continue;
            }
            $info = \FdroidWeb\Repo\RepoInfo::fromArray($meta);
            $configured = $this->app->findRepo((string) $info->sourceUrl);
            if ($configured === null) {
                continue;
            }
            $preferred = ['en-US', 'en'];
            $out[] = [
                'id' => $configured['id'],
                'url' => (string) $info->sourceUrl,
                'name' => $configured['name'] !== '' ? $configured['name'] : $info->nameFor($preferred),
                'fetched_at' => (int) ($info->fetchedAt ?? 0),
                'num_packages' => (int) ($info->numPackages ?? 0),
            ];
        }
        usort($out, static fn($a, $b) => $b['fetched_at'] <=> $a['fetched_at']);
        return $out;
    }
}
