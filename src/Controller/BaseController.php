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

    /** 当前请求指定的源标识：优先 ?repo=<配置 ID>，兼容配置内地址的 ?url= 形式。 */
    protected function repoIdentifier(): string
    {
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
     * @return array{info:RepoInfo, ref:IndexRef, from_cache:bool, stale?:bool, repo:array<string,mixed>}
     */
    protected function requireRepo(): array
    {
        $force = (string) ($this->req->query('refresh') ?? '') === '1';
        return $this->app->resolveRepo($this->repoIdentifier(), $force);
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
