<?php

declare(strict_types=1);

namespace FdroidWeb\Controller;

use FdroidWeb\Core\App;
use FdroidWeb\Core\I18n;
use FdroidWeb\Core\View;
use FdroidWeb\Http\Request;
use FdroidWeb\Http\Response;
use FdroidWeb\Repo\IndexRef;
use FdroidWeb\Repo\RepoInfo;

/**
 * 控制器基类：共享源解析、报警状态与渲染辅助。
 */
abstract class BaseController
{
    public function __construct(
        protected App $app,
        protected View $view,
        protected Request $req,
    ) {}

    /** 当前请求指定的源标识：路径 /source/<ID> 优先，其次 ?repo=，兼容配置内地址的 ?url=。 */
    protected function repoIdentifier(?string $routeRepo = null): string
    {
        if ($routeRepo !== null && trim($routeRepo) !== '') {
            return rawurldecode(trim($routeRepo));
        }
        $repo = $this->req->query('repo');
        if (is_string($repo) && trim($repo) !== '') {
            return trim($repo);
        }
        $url = $this->req->query('url');
        return is_string($url) ? trim($url) : '';
    }

    /**
     * 从配置中解析源（带缓存、强制刷新）；空标识使用默认源，未配置的源抛 400。
     *
     * @return array{info:RepoInfo, ref:IndexRef, from_cache:bool, stale?:bool, sync_state?:string, repo:array<string,mixed>}
     */
    protected function requireRepo(?string $routeRepo = null): array
    {
        $force = (string) ($this->req->query('refresh') ?? '') === '1';
        return $this->app->resolveRepo($this->repoIdentifier($routeRepo), $force);
    }

    /**
     * 顶栏展示的当前源信息（图标 + 名称 + 索引同步状态）。
     *
     * @param array{info:RepoInfo, repo:array<string,mixed>, sync_state?:string} $resolved
     * @param list<string> $preferred
     * @return array{id:string,name:string,icon_url:string,sync_state:string}
     */
    protected function headerRepoData(array $resolved, array $preferred): array
    {
        $cfg = $resolved['repo'];
        $info = $resolved['info'];
        $name = trim((string) ($info->nameFor($preferred) ?? ''));
        if ($name === '') {
            $name = trim((string) ($cfg['name'] ?? '')) ?: (string) ($cfg['id'] ?? '');
        }
        $icon = \FdroidWeb\Repo\Indexer::iconEntry($info->icon, $preferred);
        $iconUrl = '';
        if (is_array($icon) && isset($icon['name']) && is_string($icon['name']) && trim($icon['name']) !== '') {
            $iconName = trim($icon['name']);
            $base = (string) ($info->indexBase ?? '');
            $remote = preg_match('#^https?://#i', $iconName)
                ? $iconName
                : ($base !== '' ? $base . '/' . ltrim($iconName, '/') : '');
            if ($remote !== '') {
                $iconUrl = '/media?' . http_build_query(['src' => $remote, 'fallback' => '1', 'label' => $name]);
            }
        }
        $state = (string) ($resolved['sync_state'] ?? 'ok');
        if (!in_array($state, ['ok', 'error', 'syncing'], true)) {
            $state = 'ok';
        }
        return [
            'id' => (string) ($cfg['id'] ?? ''),
            'name' => $name,
            'icon_url' => $iconUrl,
            'sync_state' => $state,
        ];
    }

    /** 页面通用上下文：导航所需数据、当前语言。 */
    protected function pageContext(array $extra = []): array
    {
        $selected = $this->app->findRepo($this->repoIdentifier());
        return $extra + [
            'repo_url' => $selected['url'] ?? '',
            'repo_key' => $selected['id'] ?? '',
            'current_repo_key' => $selected['id'] ?? '',
            'site_name' => $this->app->i18n->t('F-Droid 源浏览器'),
            'language_cookie' => I18n::COOKIE,
            'basePath' => '',
            'app' => $this->app,
        ];
    }

    protected function html(string $template, array $data, int $status = 200): Response
    {
        $data += $this->pageContext();
        return Response::html($this->view->render($template, $data), $status);
    }
}
