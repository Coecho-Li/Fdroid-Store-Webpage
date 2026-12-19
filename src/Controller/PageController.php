<?php

declare(strict_types=1);

namespace FdroidWeb\Controller;

use FdroidWeb\Core\AppException;
use FdroidWeb\Core\Filesystem;
use FdroidWeb\Repo\CatalogQuery;
use FdroidWeb\Repo\Indexer;
use FdroidWeb\Repo\RepoInfo;

/** 页面控制器：首页、源总览、应用详情、搜索、OpenSearch、健康检查。 */
final class PageController extends BaseController
{
    public function home(array $m): \FdroidWeb\Http\Response
    {
        $default = $this->app->defaultRepoId();
        if ($default !== null) {
            return \FdroidWeb\Http\Response::redirect('/source/' . rawurlencode($default), 302);
        }
        return $this->html('home', [
            'title' => $this->app->i18n->t('F-Droid 源浏览器'),
            'repos' => [],
            'default_repo_id' => null,
        ]);
    }

    /** 源总览 + 应用列表（搜索/分类/反特性/排序/分页）。 */
    public function repo(array $m): \FdroidWeb\Http\Response
    {
        $resolved = $this->requireRepo(isset($m['repo']) ? (string) $m['repo'] : null);
        $info = $resolved['info'];
        $ref = $resolved['ref'];
        $preferred = $this->app->i18n->androidTags();

        $catalog = Indexer::catalog($ref);
        $facets = CatalogQuery::facets($catalog, $info, $preferred);

        $defaultSort = CatalogQuery::normalizeSort((string) $this->app->config->get('default_sort', 'popular'));
        $q = (string) ($this->req->query('q') ?? '');
        $requestedSort = $this->req->query('sort');
        $effectiveSort = (is_string($requestedSort) && trim($requestedSort) !== '')
            ? trim($requestedSort)
            : ($q !== '' ? 'relevance' : $defaultSort);
        $params = [
            'q' => $q,
            'category' => (string) ($this->req->query('category') ?? ''),
            'anti' => $this->req->query('anti') ?? '',
            'anti_mode' => (string) ($this->req->query('anti_mode') ?? 'any'),
            'license' => (string) ($this->req->query('license') ?? ''),
            'sort' => $effectiveSort,
            'page' => (int) ($this->req->query('page') ?? 1),
            'per_page' => (int) ($this->req->query('per_page') ?? 30),
        ];
        if (isset($this->req->query['anti']) && is_array($this->req->query['anti'])) {
            $params['anti'] = array_values(array_filter(array_map('strval', $this->req->query['anti'])));
        }
        $result = CatalogQuery::run($catalog, $params);
        $localized = $this->localizeItems($result['items'], $preferred);

        $repoName = $info->nameFor($preferred);
        $repoCfg = $resolved['repo'];
        $facts = $this->repoFacts($info);
        $facts['repo_id'] = $repoCfg['id'] ?? '';
        $facts['configured_url'] = $repoCfg['url'] ?? '';
        $facts['fingerprint'] = $repoCfg['fingerprint'] ?? '';
        $facts['website'] = $repoCfg['website'] ?? '';
        $facts['badge'] = $repoCfg['badge'] ?? '';
        $repoIcon = Indexer::iconEntry($info->icon, $preferred);
        $fdroidUrl = $this->fdroidReposLink($repoCfg);
        $importUrl = $this->absoluteUrl('/import/' . rawurlencode((string) ($repoCfg['id'] ?? '')));
        $title = $result['q'] !== '' ? $this->app->i18n->t('“{q}”的搜索结果', ['q' => $result['q']]) : $repoName;
        return $this->html('repo', $this->pageContext([
            'title' => $title,
            'repo_name' => $repoName,
            'repo_desc' => $info->descriptionFor($preferred),
            'repo_icon' => $repoIcon,
            'fdroid_url' => $fdroidUrl,
            'import_url' => $importUrl,
            'info' => $info,
            'facts' => $facts,
            'facets' => $facets,
            'result' => $result,
            'items' => $localized,
            'from_cache' => $resolved['from_cache'],
            'stale' => $resolved['stale'] ?? false,
            'anti_details' => $this->antiDetails($info, $preferred),
            'category_options' => $facets['categories'],
            'license_options' => array_slice($facets['licenses'], 0, 12, true),
            'default_sort' => $defaultSort,
            'sort_options' => [
                'popular' => $this->app->i18n->t('热门'),
                'relevance' => $this->app->i18n->t('相关度'),
                'name' => $this->app->i18n->t('名称'),
                'updated' => $this->app->i18n->t('最近更新'),
                'added' => $this->app->i18n->t('最近添加'),
                'version' => $this->app->i18n->t('版本号'),
                'size' => $this->app->i18n->t('体积最大'),
                'size_asc' => $this->app->i18n->t('体积最小'),
            ],
            'url' => $info->sourceUrl ?? ($resolved['repo']['url'] ?? ''),
            'repo_key' => $resolved['repo']['id'] ?? null,
            'current_repo_key' => $resolved['repo']['id'] ?? '',
            'header_repo' => $this->headerRepoData($resolved, $preferred),
        ]));
    }

    /** 应用详情页。 */
    public function app(array $m): \FdroidWeb\Http\Response
    {
        $resolved = $this->requireRepo(isset($m['repo']) ? (string) $m['repo'] : null);
        $info = $resolved['info'];
        $ref = $resolved['ref'];
        $pkgId = isset($m['id']) && trim((string) $m['id']) !== ''
            ? rawurldecode(trim((string) $m['id']))
            : (string) ($this->req->query('id') ?? '');
        if ($pkgId === '') {
            throw AppException::badRequest('缺少包名', '示例：/source/<源 ID>/app/org.fdroid.fdroid');
        }
        $pkg = $ref->package($pkgId);
        if ($pkg === null) {
            throw AppException::notFound('应用不存在');
        }
        $preferred = $this->app->i18n->androidTags();
        $locale = $this->app->i18n->current();
        $model = $this->buildAppModel($info, $pkgId, $pkg, $preferred, $locale);
        $this->view->addGlobal('locale', $locale);
        $repoName = $info->nameFor($preferred);
        return $this->html('app', $this->pageContext([
            'title' => $model['name'] . ' – ' . $repoName,
            'repo_name' => $repoName,
            'info' => $info,
            'url' => $info->sourceUrl ?? ($resolved['repo']['url'] ?? ''),
            'repo_key' => $resolved['repo']['id'] ?? null,
            'current_repo_key' => $resolved['repo']['id'] ?? '',
            'header_repo' => $this->headerRepoData($resolved, $preferred),
            'pkg_id' => $pkgId,
            'app' => $model,
            'from_cache' => $resolved['from_cache'],
            'stale' => $resolved['stale'] ?? false,
        ]));
    }

    /**
     * F-Droid webBaseUrl 兼容入口：
     *  - /source/<源 ID>/packages/<包名>：明确指定源
     *  - /packages/<包名>：默认源优先，其次在已缓存的其他源中查找
     */
    public function packages(array $m): \FdroidWeb\Http\Response
    {
        $pkgId = rawurldecode(trim((string) ($m['id'] ?? '')));
        if ($pkgId === '') {
            throw AppException::notFound('应用不存在');
        }
        if (isset($m['repo']) && trim((string) $m['repo']) !== '') {
            return $this->app(['repo' => (string) $m['repo'], 'id' => $pkgId]);
        }
        if ($this->repoIdentifier() !== '') {
            return $this->app(['id' => $pkgId]);
        }
        $defaultId = $this->app->defaultRepoId();
        $ordered = [];
        if ($defaultId !== null) {
            $ordered[] = $defaultId;
        }
        foreach (array_keys($this->app->repos()) as $id) {
            if ($id !== $defaultId) {
                $ordered[] = (string) $id;
            }
        }
        foreach ($ordered as $id) {
            $repo = $this->app->findRepo($id);
            if ($repo === null) {
                continue;
            }
            $dir = $this->app->dataDir . '/repos/' . $repo['slug'];
            if (!is_file($dir . '/index.json')) {
                continue;
            }
            try {
                $ref = new \FdroidWeb\Repo\IndexRef($dir, $repo['url']);
                $catalog = Indexer::catalog($ref);
                if (isset($catalog[$pkgId])) {
                    return $this->app(['repo' => $id, 'id' => $pkgId]);
                }
            } catch (\Throwable) {
                continue;
            }
        }
        throw AppException::notFound('应用不存在');
    }

    /** 独立搜索页：使用配置的源与 q 渲染；未指定源且无关键词时显示源选择页。 */
    public function search(array $m): \FdroidWeb\Http\Response
    {
        $q = (string) ($this->req->query('q') ?? '');
        if ($this->repoIdentifier() === '' && $this->app->defaultRepoId() === null) {
            return $this->html('search_landing', $this->pageContext([
                'title' => $this->app->i18n->t('搜索'),
                'q' => $q,
                'repos' => $this->configuredRepos(),
            ]));
        }
        return $this->repo($m);
    }

    /** 快速导入源：302 跳转到 F-Droid 客户端的 fdroidrepos:// 深链。 */
    public function import(array $m): \FdroidWeb\Http\Response
    {
        $repo = $this->app->findRepo($this->repoIdentifier(isset($m['repo']) ? (string) $m['repo'] : null));
        if ($repo === null) {
            if ($this->app->repos() === []) {
                throw new AppException('未配置 F-Droid 源', 503, '请在 config/repos.csv 中添加至少一个源地址');
            }
            throw AppException::badRequest('未配置的源地址', '请从 config/repos.csv 中选择已配置的源');
        }
        $link = $this->fdroidReposLink($repo);
        if ($link === '') {
            throw AppException::badRequest('源地址格式无效');
        }
        return \FdroidWeb\Http\Response::redirect($link, 302);
    }

    public function opensearch(array $m): \FdroidWeb\Http\Response
    {
        $base = $this->app->baseUrl($_SERVER);
        $name = 'F-Droid Store Web';
        $defaultRepo = $this->app->defaultRepoId();
        $searchUrl = $base . '/source/' . ($defaultRepo !== null ? rawurlencode($defaultRepo) : '') . '?q={searchTerms}';
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<OpenSearchDescription xmlns="http://a9.com/-/spec/opensearch/1.1/">' . "\n"
            . '  <ShortName>' . \FdroidWeb\Core\App::e($name) . '</ShortName>' . "\n"
            . '  <Description>' . \FdroidWeb\Core\App::e($this->app->i18n->t('搜索 F-Droid 源内的应用')) . '</Description>' . "\n"
            . '  <InputEncoding>UTF-8</InputEncoding>' . "\n"
            . '  <Url type="text/html" method="get" template="' . \FdroidWeb\Core\App::e($searchUrl) . '"/>' . "\n"
            . '</OpenSearchDescription>' . "\n";
        return \FdroidWeb\Http\Response::text($xml, 200, 'application/opensearchdescription+xml; charset=utf-8');
    }

    public function healthz(array $m): \FdroidWeb\Http\Response
    {
        return \FdroidWeb\Http\Response::json([
            'status' => 'ok',
            'app' => $this->app->config->get('app_name'),
            'version' => $this->app->config->get('app_version'),
            'php' => PHP_VERSION,
            'storage' => $this->app->storage->describe(),
            'time' => time(),
        ]);
    }

    /**
     * 详情页数据模型：把原始包记录整理为模板可直接消费的结构。
     *
     * @param array<string,mixed> $pkg
     * @return array<string,mixed>
     */
    private function buildAppModel(RepoInfo $info, string $pkgId, array $pkg, array $preferred, string $locale): array
    {
        $meta = is_array($pkg['metadata'] ?? null) ? $pkg['metadata'] : [];
        $versions = is_array($pkg['versions'] ?? null) ? $pkg['versions'] : [];
        $loc = Indexer::localizeMetadata($meta, $preferred);
        $name = $loc['name'] ?? $pkgId;
        $summary = $loc['summary'] ?? '';
        $description = $loc['description'] ?? '';

        // 版本列表：按 versionCode 降序
        $vlist = [];
        foreach ($versions as $sha => $v) {
            if (!is_array($v)) {
                continue;
            }
            $man = is_array($v['manifest'] ?? null) ? $v['manifest'] : [];
            $file = is_array($v['file'] ?? null) ? $v['file'] : [];
            $src = is_array($v['src'] ?? null) ? $v['src'] : [];
            $channels = is_array($v['releaseChannels'] ?? null) ? array_values(array_filter($v['releaseChannels'], 'is_string')) : [];
            $afs = [];
            foreach (($v['antiFeatures'] ?? []) as $k => $txt) {
                $afs[] = (string) $k;
            }
            $whatsNew = null;
            if (isset($v['whatsNew']) && is_array($v['whatsNew'])) {
                $whatsNew = RepoInfo::pick($v['whatsNew'], $preferred);
            }
            $vlist[] = [
                'sha256' => (string) $sha,
                'versionName' => isset($man['versionName']) && is_string($man['versionName']) ? $man['versionName'] : null,
                'versionCode' => (int) ($man['versionCode'] ?? 0),
                'added' => isset($v['added']) && is_numeric($v['added']) ? (int) $v['added'] : null,
                'size' => isset($file['size']) && is_numeric($file['size']) ? (int) $file['size'] : null,
                'apkName' => isset($file['name']) && is_string($file['name']) ? $file['name'] : null,
                'srcName' => isset($src['name']) && is_string($src['name']) ? $src['name'] : null,
                'minSdk' => isset($man['usesSdk']['minSdkVersion']) ? (int) $man['usesSdk']['minSdkVersion'] : null,
                'targetSdk' => isset($man['usesSdk']['targetSdkVersion']) ? (int) $man['usesSdk']['targetSdkVersion'] : null,
                'nativecode' => is_array($man['nativecode'] ?? null) ? array_values($man['nativecode']) : [],
                'signers' => is_array($man['signer']['sha256'] ?? null) ? array_values($man['signer']['sha256']) : [],
                'permissions' => $this->permissionList($man),
                'features' => is_array($man['features'] ?? null) ? array_values($man['features']) : [],
                'channels' => $channels,
                'antiFeatures' => $afs,
                'whatsNew' => $whatsNew,
            ];
        }
        usort($vlist, static fn($a, $b) => $b['versionCode'] <=> $a['versionCode'] ?: strcmp((string) $b['added'], (string) $a['added']));
        $latest = $vlist[0] ?? null;

        // 截图：按设备类型分组、语言优先
        $screenshots = [];
        $rawShots = $meta['screenshots'] ?? [];
        if (is_array($rawShots)) {
            foreach ($rawShots as $type => $byLang) {
                if (!is_array($byLang)) {
                    continue;
                }
                $files = $this->pickScreenshotFiles($byLang, $preferred);
                if ($files !== []) {
                    $screenshots[(string) $type] = $files;
                }
            }
        }
        $icon = Indexer::iconEntry($meta['icon'] ?? [], $preferred);
        $featureGraphic = Indexer::iconEntry($meta['featureGraphic'] ?? [], $preferred);
        $promoGraphic = Indexer::iconEntry($meta['promoGraphic'] ?? [], $preferred);
        $tvBanner = Indexer::iconEntry($meta['tvBanner'] ?? [], $preferred);

        $links = $this->linksModel($meta, $pkgId, $info);
        $donate = [];
        foreach (($meta['donate'] ?? []) as $d) {
            if (is_string($d) && $d !== '') {
                $donate[] = $d;
            }
        }
        $categories = [];
        foreach (($meta['categories'] ?? []) as $c) {
            if (is_string($c)) {
                $categories[] = ['key' => $c, 'name' => $info->categoryName($c, $preferred)];
            }
        }
        $allAfs = [];
        foreach ($vlist as $v) {
            foreach ($v['antiFeatures'] as $a) {
                $allAfs[$a] = true;
            }
        }
        $antiFeatures = [];
        foreach (array_keys($allAfs) as $a) {
            $antiFeatures[] = [
                'key' => (string) $a,
                'name' => $info->antiFeatureName((string) $a, $preferred),
                'description' => $info->antiFeatureDescription((string) $a, $preferred),
            ];
        }
        // 有哪些可用的本地化语言（用于详情页语言提示）
        $availLangs = array_keys($meta['summary'] ?? []);
        $availLangs = array_values(array_filter($availLangs, 'is_string'));
        $license = is_string($meta['license'] ?? null) ? $meta['license'] : null;
        $lastUpdated = null;
        if (isset($meta['lastUpdated']) && is_numeric($meta['lastUpdated'])) {
            $lastUpdated = (int) $meta['lastUpdated'];
        } elseif ($latest !== null) {
            $lastUpdated = $latest['added'];
        }
        return [
            'id' => $pkgId,
            'name' => $name,
            'summary' => $summary,
            'description' => $description,
            'description_html' => $this->renderDescription($description),
            'localized_lang' => $loc['lang'],
            'available_langs' => $availLangs,
            'icon' => $icon,
            'featureGraphic' => $featureGraphic,
            'promoGraphic' => $promoGraphic,
            'tvBanner' => $tvBanner,
            'screenshots' => $screenshots,
            'device_labels' => [
                'phone' => $this->app->i18n->t('手机截图'),
                'sevenInch' => $this->app->i18n->t('7 英寸平板截图'),
                'tenInch' => $this->app->i18n->t('10 英寸平板截图'),
                'tv' => $this->app->i18n->t('TV 截图'),
                'wear' => $this->app->i18n->t('手表截图'),
            ],
            'categories' => $categories,
            'antiFeatures' => $antiFeatures,
            'license' => $license,
            'authorName' => is_string($meta['authorName'] ?? null) ? $meta['authorName'] : null,
            'authorEmail' => is_string($meta['authorEmail'] ?? null) ? $meta['authorEmail'] : null,
            'authorWebSite' => $this->safeUrl($meta['authorWebSite'] ?? null),
            'links' => $links,
            'donate' => $donate,
            'funding' => [
                'liberapay' => is_string($meta['liberapay'] ?? null) ? $meta['liberapay'] : null,
                'openCollective' => is_string($meta['openCollective'] ?? null) ? $meta['openCollective'] : null,
                'bitcoin' => is_string($meta['bitcoin'] ?? null) ? $meta['bitcoin'] : null,
                'litecoin' => is_string($meta['litecoin'] ?? null) ? $meta['litecoin'] : null,
            ],
            'video' => is_string($meta['video'] ?? null) ? $meta['video'] : null,
            'added' => isset($meta['added']) && is_numeric($meta['added']) ? (int) $meta['added'] : null,
            'lastUpdated' => $lastUpdated,
            'latest' => $latest,
            'versions' => $vlist,
            'preferredSigner' => is_string($meta['preferredSigner'] ?? null) ? $meta['preferredSigner'] : null,
            'webUrl' => $this->webAppUrl($info, $pkgId),
            'apkBase' => $info->indexBase ?? $info->address,
            'sourceUrl' => $info->sourceUrl,
        ];
    }

    /**
     * @param array<string,mixed> $man
     * @return list<array{name:string, sdk23:bool, maxSdk:?int}>
     */
    private function permissionList(array $man): array
    {
        $out = [];
        $sdk23 = [];
        foreach (($man['usesPermissionSdk23'] ?? []) as $p) {
            if (is_array($p) && isset($p['name']) && is_string($p['name'])) {
                $sdk23[$p['name']] = true;
            }
        }
        foreach (($man['usesPermission'] ?? []) as $p) {
            if (is_array($p) && isset($p['name']) && is_string($p['name'])) {
                $out[$p['name']] = [
                    'name' => $p['name'],
                    'sdk23' => isset($sdk23[$p['name']]),
                    'maxSdk' => isset($p['maxSdkVersion']) ? (int) $p['maxSdkVersion'] : null,
                ];
            }
        }
        foreach (($man['usesPermissionSdk23'] ?? []) as $p) {
            if (is_array($p) && isset($p['name']) && is_string($p['name']) && !isset($out[$p['name']])) {
                $out[$p['name']] = ['name' => $p['name'], 'sdk23' => true, 'maxSdk' => isset($p['maxSdkVersion']) ? (int) $p['maxSdkVersion'] : null];
            }
        }
        return array_values($out);
    }

    /** @param array<string,mixed> $byLang */
    private function pickScreenshotFiles(array $byLang, array $preferred): array
    {
        $langs = array_map('strval', array_keys($byLang));
        $chosen = null;
        foreach ($preferred as $p) {
            foreach ($langs as $l) {
                if (strcasecmp($l, $p) === 0) {
                    $chosen = $byLang[$l];
                    break 2;
                }
            }
        }
        if ($chosen === null && $langs !== []) {
            // 前缀匹配（en 匹配 en-US）
            foreach ($preferred as $p) {
                $prefix = strtolower(explode('-', str_replace('_', '-', $p))[0]);
                foreach ($langs as $l) {
                    if (strtolower(explode('-', $l)[0]) === $prefix) {
                        $chosen = $byLang[$l];
                        break 2;
                    }
                }
            }
        }
        if ($chosen === null) {
            $chosen = $byLang[$langs[0] ?? ''];
        }
        $files = [];
        foreach ((array) $chosen as $f) {
            if (is_array($f) && isset($f['name']) && is_string($f['name'])) {
                $files[] = ['name' => $f['name'], 'sha256' => $f['sha256'] ?? null, 'size' => $f['size'] ?? null];
            }
        }
        return $files;
    }

    /** @param array<string,mixed> $meta */
    private function linksModel(array $meta, string $pkgId, RepoInfo $info): array
    {
        $links = [];
        $map = [
            'sourceCode' => $this->app->i18n->t('源代码'),
            'issueTracker' => $this->app->i18n->t('问题追踪'),
            'changelog' => $this->app->i18n->t('更新日志'),
            'translation' => $this->app->i18n->t('参与翻译'),
            'webSite' => $this->app->i18n->t('应用官网'),
        ];
        foreach ($map as $field => $label) {
            $v = $this->safeUrl($meta[$field] ?? null);
            if ($v !== null) {
                $links[] = ['key' => $field, 'label' => $label, 'url' => $v];
            }
        }
        return $links;
    }

    /** 只允许 http/https/mailto 链接，避免 javascript: 注入。 */
    private function safeUrl(mixed $url): ?string
    {
        if (!is_string($url)) {
            return null;
        }
        $url = trim($url);
        if ($url === '' || !preg_match('#^(https?://|mailto:)#i', $url)) {
            return null;
        }
        return $url;
    }

    private function webAppUrl(RepoInfo $info, string $pkgId): ?string
    {
        if ($info->webBaseUrl === null || $info->webBaseUrl === '') {
            return null;
        }
        $base = rtrim($info->webBaseUrl, '/');
        if (preg_match('#/packages$#', $base)) {
            return $base . '/' . rawurlencode($pkgId);
        }
        return $base . '/packages/' . rawurlencode($pkgId);
    }

    /**
     * 把 F-Droid 描述文本转成安全 HTML：
     * 允许受限标签（b/strong/i/em/u/a/br/p/ul/ol/li/code/pre/h1-h4），其余转义；
     * 支持 Markdown 风格的 **bold** *italic* 与链接；链接强制加 rel="nofollow noopener noreferrer"。
     */
    public function renderDescription(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return '';
        }
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
        // 还原白名单标签
        $allowed = 'b|strong|i|em|u|a|br|p|ul|ol|li|code|pre|h1|h2|h3|h4|blockquote';
        $escaped = preg_replace_callback('#&lt;/?(' . $allowed . ')(\s[^&]*?)?&gt;#i', static function (array $m): string {
            $closing = str_starts_with($m[0], '&lt;/');
            $tag = strtolower($m[1]);
            if ($closing) {
                return '</' . $tag . '>';
            }
            $attrs = $m[2] ?? '';
            if ($tag === 'a') {
                if (preg_match('/href\s*=\s*(?:"|\')?\s*(https?:\/\/[^\s"\'<>]+|mailto:[^\s"\'<>]+)/i', html_entity_decode($attrs, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $am)) {
                    $href = htmlspecialchars($am[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    return '<a href="' . $href . '" rel="nofollow noopener noreferrer" target="_blank">';
                }
                return '';
            }
            return '<' . $tag . '>';
        }, $escaped) ?? $escaped;
        // Markdown 粗体/斜体
        $escaped = preg_replace('/\*\*([^*\n]+)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/(?<![\w*])\*([^*\n]+)\*(?![\w*])/u', '<em>$1</em>', $escaped) ?? $escaped;
        // 裸链接自动链接化（跳过已在属性中的 URL）
        $escaped = preg_replace_callback('#(?<![="\'>/])(https?://[^\s<"\']+)#i', static function (array $m): string {
            $url = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return '<a href="' . $url . '" rel="nofollow noopener noreferrer" target="_blank">' . $m[1] . '</a>';
        }, $escaped) ?? $escaped;
        // 简单列表：以 "* " 或 "- " 开头的连续行 → <ul><li>
        $lines = explode("\n", $escaped);
        $out = [];
        $inList = false;
        foreach ($lines as $line) {
            if (preg_match('/^\s*[*-]\s+(.+)$/', $line, $lm)) {
                if (!$inList) {
                    $out[] = '<ul>';
                    $inList = true;
                }
                $out[] = '<li>' . $lm[1] . '</li>';
                continue;
            }
            if ($inList) {
                $out[] = '</ul>';
                $inList = false;
            }
            $out[] = $line;
        }
        if ($inList) {
            $out[] = '</ul>';
        }
        $html = implode("\n", $out);
        // 空行 → 段落分隔
        $html = preg_replace('/\n{2,}/', "</p><p>", $html) ?? $html;
        $html = preg_replace('/\n/', '<br>', $html) ?? $html;
        return '<p>' . $html . '</p>';
    }

    /**
     * 源统计卡片：包数、分类数、反特性分布、更新时间、索引大小、证书指纹等。
     *
     * @return array<string,mixed>
     */
    private function repoFacts(RepoInfo $info): array
    {
        $ts = $info->timestamp;
        return [
            'address' => $info->address,
            'web_base_url' => $info->webBaseUrl,
            'timestamp' => $ts,
            'timestamp_iso' => $ts !== null ? date('c', (int) floor($ts / 1000)) : null,
            'num_packages' => $info->numPackages,
            'mirrors' => $info->mirrors,
            'index_url' => $info->indexUrl,
            'index_base' => $info->indexBase,
            'index_sha256' => $info->indexSha256,
            'index_size' => $info->indexSize,
            'fetched_at' => $info->fetchedAt,
            'source_url' => $info->sourceUrl,
            'categories_count' => count($info->categories),
            'anti_features' => array_keys($info->antiFeatures),
            'release_channels' => array_keys($info->releaseChannels),
        ];
    }

    /**
     * 列表项按当前语言本地化名称/摘要（目录里存的是英文基础，页面用语言包覆盖）。
     *
     * @param list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    private function localizeItems(array $items, array $preferred): array
    {
        $locale = $this->app->i18n->current();
        $isDefault = in_array($locale, ['en', 'en_US', 'en_GB'], true);
        if ($isDefault) {
            return $items;
        }
        foreach ($items as &$item) {
            $fields = $item['localizedFields'] ?? [];
            foreach (['name', 'summary'] as $f) {
                if (isset($item['localized_' . $f])) {
                    $item[$f] = $item['localized_' . $f];
                    continue;
                }
                $langs = array_keys((array) ($fields[$f] ?? []));
                if ($langs === []) {
                    continue;
                }
                $picked = null;
                foreach ($preferred as $p) {
                    foreach ($langs as $l) {
                        if (strcasecmp($l, $p) === 0) {
                            $picked = $l;
                            break 2;
                        }
                    }
                }
                if ($picked === null) {
                    foreach ($preferred as $p) {
                        $prefix = strtolower(explode('-', str_replace('_', '-', $p))[0]);
                        foreach ($langs as $l) {
                            if (strtolower(explode('-', $l)[0]) === $prefix) {
                                $picked = $l;
                                break 2;
                            }
                        }
                    }
                }
                if ($picked !== null) {
                    $item[$f] = $item['localized_' . $f] = $this->localizedTextFor($item['id'], $f, $picked);
                    if ($item[$f] === null) {
                        unset($item['localized_' . $f]);
                    } else {
                        $item[$f] = $item['localized_' . $f];
                    }
                }
            }
        }
        unset($item);
        return $items;
    }

    /** 从完整索引按需取某包某字段的指定语言文本（首次访问时加载，结果缓存在静态变量）。 */
    private function localizedTextFor(string $id, string $field, string $lang): ?string
    {
        $ref = $this->app->currentRef;
        if ($ref === null) {
            return null;
        }
        $pkg = $ref->package($id);
        $val = $pkg['metadata'][$field][$lang] ?? null;
        return is_string($val) && $val !== '' ? $val : null;
    }

    /** @return list<array<string,mixed>> */
    private function antiDetails(RepoInfo $info, array $preferred): array
    {
        $out = [];
        foreach ($info->antiFeatures as $key => $a) {
            $out[] = [
                'key' => $key,
                'name' => $info->antiFeatureName((string) $key, $preferred),
                'description' => $info->antiFeatureDescription((string) $key, $preferred),
            ];
        }
        return $out;
    }

    private function absoluteUrl(string $path): string
    {
        $base = $this->app->baseUrl($_SERVER);
        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }

    /**
     * 生成 F-Droid 客户端的“添加源”深链：fdroidrepos://host/path?fingerprint=...
     * 配置中提供 fingerprint 时会附带签名证书指纹。
     *
     * @param array<string,mixed> $repo
     */
    private function fdroidReposLink(array $repo): string
    {
        $url = (string) ($repo['url'] ?? '');
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $host = (string) $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        $path = isset($parts['path']) && is_string($parts['path']) ? $parts['path'] : '';
        $link = 'fdroidrepos://' . $host . $path;
        $fingerprint = (string) ($repo['fingerprint'] ?? '');
        if ($fingerprint !== '') {
            $link .= '?fingerprint=' . rawurlencode($fingerprint);
        }
        return $link;
    }

    /**
     * 配置文件中声明的源，合并本地缓存信息（名称、包数、抓取时间）。
     *
     * @return list<array{id:string,name:string,url:string,description:string,fetched_at:int,num_packages:int,has_cache:bool,is_default:bool}>
     */
    private function configuredRepos(): array
    {
        $out = [];
        $preferred = $this->app->i18n->androidTags();
        $defaultId = $this->app->defaultRepoId();
        foreach ($this->app->repos() as $repo) {
            $dir = $this->app->dataDir . '/repos/' . $repo['slug'];
            $metaFile = $dir . '/repo.json';
            $meta = is_file($metaFile) ? Filesystem::readJson($metaFile) : null;
            $info = is_array($meta) ? RepoInfo::fromArray($meta) : null;
            $indexName = $info !== null ? (string) ($info->nameFor($preferred) ?? '') : '';
            $indexDesc = $info !== null ? (string) ($info->descriptionFor($preferred) ?? '') : '';
            $out[] = [
                'id' => $repo['id'],
                'name' => $repo['name'] !== '' ? $repo['name'] : ($indexName !== '' ? $indexName : $repo['id']),
                'url' => $repo['url'],
                'description' => $repo['description'] !== '' ? $repo['description'] : $indexDesc,
                'fetched_at' => (int) ($info->fetchedAt ?? 0),
                'num_packages' => (int) ($info->numPackages ?? 0),
                'has_cache' => is_file($dir . '/index.json'),
                'is_default' => $repo['id'] === $defaultId,
            ];
        }
        return $out;
    }
}
