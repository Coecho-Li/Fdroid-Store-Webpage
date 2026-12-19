<?php

declare(strict_types=1);

namespace FdroidWeb\Controller;

use FdroidWeb\Core\App;
use FdroidWeb\Core\AppException;
use FdroidWeb\Core\I18n;
use FdroidWeb\Core\View;
use FdroidWeb\Http\Request;
use FdroidWeb\Http\Response;
use FdroidWeb\Repo\RepoFetcher;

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

    /**
     * 从 ?url= 解析源（带缓存、强制刷新）。空地址抛 400。
     *
     * @return array{info:RepoInfo, ref:IndexRef, from_cache:bool, stale?:bool}
     */
    protected function requireRepo(): array
    {
        $raw = (string) ($this->req->query('url') ?? '');
        if ($raw === '') {
            throw AppException::badRequest('缺少源地址', '请在首页输入 F-Droid 源地址，或使用 ?url= 参数指定');
        }
        $force = (string) ($this->req->query('refresh') ?? '') === '1';
        return $this->app->resolveRepo($raw, $force);
    }

    /** 页面通用上下文：导航所需数据、当前语言。 */
    protected function pageContext(array $extra = []): array
    {
        $repo = null;
        $url = (string) ($this->req->query('url') ?? '');
        if ($url !== '') {
            $repo = RepoFetcher::normalizeInput($url);
        }
        return $extra + [
            'repo_url' => $repo,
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
