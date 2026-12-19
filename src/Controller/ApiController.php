<?php

declare(strict_types=1);

namespace FdroidWeb\Controller;

use FdroidWeb\Core\AppException;
use FdroidWeb\Core\Filesystem;
use FdroidWeb\Repo\CatalogQuery;
use FdroidWeb\Repo\Indexer;
use FdroidWeb\Repo\RepoFetcher;
use FdroidWeb\Repo\RepoInfo;

/**
 * JSON API：给前端自动补全、外部脚本与测试使用。只读。
 *
 * 端点说明：
 *  GET /api/meta                                  应用/语言/存储信息
 *  GET /api/discover?url=                          探测源（是否具备 index-v2.json / entry.json）
 *  GET /api/repo?url=                             源信息 + facet 统计
 *  GET /api/packages?url=&q=&category=&anti=&anti_mode=&license=&sort=&page=&per_page=
 *  GET /api/package?url=&id=                       包详情（元数据、版本、权限、签名者、链接、反特性、截图）
 *  GET /api/search?url=&q=&limit=8                 搜索建议
 *  GET /api/suggest?url=&q=&limit=8                同上
 *  GET/POST/DELETE /api/favorites?owner=&package=  收藏夹（可选的服务端持久化）
 */
final class ApiController extends BaseController
{
    public function meta(array $m): \FdroidWeb\Http\Response
    {
        $drivers = class_exists(\PDO::class) ? \PDO::getAvailableDrivers() : [];
        return \FdroidWeb\Http\Response::json([
            'app' => $this->app->config->get('app_name'),
            'version' => $this->app->config->get('app_version'),
            'php' => PHP_VERSION,
            'locale' => $this->app->i18n->current(),
            'locales' => array_keys($this->app->i18n->availableLocales()),
            'storage' => $this->app->storage->describe(),
            'pdo_drivers' => $drivers,
            'allow_remote_fetch' => (bool) $this->app->config->get('allow_remote_fetch', true),
            'repos' => array_values(array_map(
                static fn(array $r): array => ['id' => $r['id'], 'name' => $r['name'], 'url' => $r['url']],
                $this->app->repos(),
            )),
            'default_repo' => $this->app->defaultRepoId(),
        ]);
    }

    public function discover(array $m): \FdroidWeb\Http\Response
    {
        if (!$this->app->config->get('allow_remote_fetch', false)) {
            throw new AppException('网页端已禁用远程抓取', 403, '请通过服务器上的 bin/update.php 更新源索引');
        }
        $repo = $this->app->findRepo($this->repoIdentifier());
        if ($repo === null) {
            throw AppException::badRequest('未配置的源地址', '请从 config/config.php 的 repos 中选择已配置的源');
        }
        $raw = $repo['url'];
        $base = $raw;
        $http = $this->app->http->withTimeout(min(10, (int) $this->app->config->get('http_timeout', 20)));
        $checks = [];
        $probes = [
            'entry' => RepoFetcher::candidateEntryUrls($base),
            'index_v2' => RepoFetcher::candidateIndexUrls($base),
        ];
        // 用 getMany 并发探测
        $results = $http->getMany(array_merge($probes['entry'], $probes['index_v2']), ['timeout' => 8, 'max_bytes' => 4096]);
        foreach ($probes as $kind => $urls) {
            foreach ($urls as $u) {
                $r = $results[$u] ?? null;
                $checks[] = ['kind' => $kind, 'url' => $u, 'status' => $r['status'] ?? 0, 'ok' => ($r['status'] ?? 0) === 200 && ($r['error'] ?? null) === null];
            }
        }
        $hasIndexV2 = false;
        foreach ($checks as $c) {
            if ($c['kind'] === 'index_v2' && $c['ok']) {
                $hasIndexV2 = true;
            }
        }
        return \FdroidWeb\Http\Response::json([
            'repo' => $repo['id'],
            'url' => $raw,
            'normalized' => $base,
            'has_index_v2' => $hasIndexV2,
            'checks' => $checks,
        ]);
    }

    public function repo(array $m): \FdroidWeb\Http\Response
    {
        $resolved = $this->requireRepo();
        $info = $resolved['info'];
        $ref = $resolved['ref'];
        $preferred = $this->app->i18n->androidTags();
        $catalog = Indexer::catalog($ref);
        $facets = CatalogQuery::facets($catalog, $info, $preferred);
        return \FdroidWeb\Http\Response::json([
            'repo' => $this->repoJson($info, $preferred),
            'from_cache' => $resolved['from_cache'],
            'stale' => $resolved['stale'] ?? false,
            'facets' => $facets,
        ]);
    }

    public function packages(array $m): \FdroidWeb\Http\Response
    {
        $resolved = $this->requireRepo();
        $ref = $resolved['ref'];
        $preferred = $this->app->i18n->androidTags();
        $catalog = Indexer::catalog($ref);
        $anti = $this->req->query('anti') ?? [];
        if (is_string($anti)) {
            $anti = $anti === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $anti))));
        }
        $res = CatalogQuery::run($catalog, [
            'q' => (string) ($this->req->query('q') ?? ''),
            'category' => (string) ($this->req->query('category') ?? ''),
            'anti' => $anti,
            'anti_mode' => (string) ($this->req->query('anti_mode') ?? 'any'),
            'license' => (string) ($this->req->query('license') ?? ''),
            'sort' => (string) ($this->req->query('sort') ?? 'relevance'),
            'page' => max(1, (int) ($this->req->query('page') ?? 1)),
            'per_page' => (int) ($this->req->query('per_page') ?? 30),
        ]);
        $items = array_map(fn($it) => $this->itemJson($it, $ref, $preferred), $res['items']);
        return \FdroidWeb\Http\Response::json([
            'query' => $res['q'],
            'category' => $res['category'],
            'sort' => $res['sort'],
            'page' => $res['page'],
            'per_page' => $res['per_page'],
            'pages' => $res['pages'],
            'total' => $res['total'],
            'items' => $items,
        ]);
    }

    public function package(array $m): \FdroidWeb\Http\Response
    {
        $resolved = $this->requireRepo();
        $ref = $resolved['ref'];
        $info = $resolved['info'];
        $pkgId = (string) ($this->req->query('id') ?? '');
        if ($pkgId === '') {
            throw AppException::badRequest('缺少 id 参数');
        }
        $pkg = $ref->package($pkgId);
        if ($pkg === null) {
            throw AppException::notFound('应用不存在');
        }
        $preferred = $this->app->i18n->androidTags();
        $model = $this->appModel($info, $pkgId, $pkg, $preferred);
        return \FdroidWeb\Http\Response::json($model + ['repo' => $this->repoJson($info, $preferred)]);
    }

    public function search(array $m): \FdroidWeb\Http\Response
    {
        $resolved = $this->requireRepo();
        $ref = $resolved['ref'];
        $preferred = $this->app->i18n->androidTags();
        $catalog = Indexer::catalog($ref);
        $q = (string) ($this->req->query('q') ?? '');
        $limit = max(1, min(50, (int) ($this->req->query('limit') ?? 8)));
        $items = CatalogQuery::suggest($catalog, $q, $limit);
        $items = array_map(fn($it) => $this->itemJson($it, $ref, $preferred), $items);
        return \FdroidWeb\Http\Response::json(['q' => $q, 'items' => $items]);
    }

    public function favorites(array $m): \FdroidWeb\Http\Response
    {
        if ($this->req->query('package') !== null) {
            throw new AppException('请使用 POST 添加收藏，使用 DELETE 移除收藏', 405);
        }
        $owner = $this->owner();
        return \FdroidWeb\Http\Response::json(['owner' => $owner, 'items' => $this->app->storage->favorites($owner)]);
    }

    public function favoriteAdd(array $m): \FdroidWeb\Http\Response
    {
        $owner = $this->owner();
        $pkg = (string) ($this->req->query('package') ?? '');
        if ($pkg === '') {
            $data = json_decode($this->req->body, true);
            $pkg = is_array($data) && is_string($data['package'] ?? null) ? $data['package'] : '';
        }
        if ($pkg === '' || !preg_match('/^[A-Za-z0-9._-]{1,200}$/', $pkg)) {
            throw AppException::badRequest('缺少或无效的 package');
        }
        $this->app->storage->addFavorite($owner, $pkg);
        return \FdroidWeb\Http\Response::json(['owner' => $owner, 'items' => $this->app->storage->favorites($owner)]);
    }

    public function favoriteRemove(array $m): \FdroidWeb\Http\Response
    {
        $owner = $this->owner();
        $pkg = (string) ($this->req->query('package') ?? '');
        if ($pkg === '') {
            $data = json_decode($this->req->body, true);
            $pkg = is_array($data) && is_string($data['package'] ?? null) ? $data['package'] : '';
        }
        if ($pkg === '') {
            throw AppException::badRequest('缺少 package');
        }
        $this->app->storage->removeFavorite($owner, $pkg);
        return \FdroidWeb\Http\Response::json(['owner' => $owner, 'items' => $this->app->storage->favorites($owner)]);
    }

    private function owner(): string
    {
        $o = (string) ($this->req->query('owner') ?? '');
        if ($o === '') {
            $o = 'anonymous';
        }
        if (!preg_match('/^[A-Za-z0-9._-]{1,80}$/', $o)) {
            throw AppException::badRequest('无效的 owner');
        }
        return $o;
    }

    /** @return array<string,mixed> */
    private function repoJson(RepoInfo $info, array $preferred): array
    {
        $ts = $info->timestamp;
        return [
            'name' => $info->nameFor($preferred),
            'names' => $info->name,
            'description' => $info->descriptionFor($preferred),
            'address' => $info->address,
            'webBaseUrl' => $info->webBaseUrl,
            'mirrors' => $info->mirrors,
            'timestamp' => $ts,
            'timestamp_iso' => $ts !== null ? gmdate('c', (int) floor($ts / 1000)) : null,
            'num_packages' => $info->numPackages,
            'source_url' => $info->sourceUrl,
            'index_url' => $info->indexUrl,
            'index_sha256' => $info->indexSha256,
            'index_size' => $info->indexSize,
            'fetched_at' => $info->fetchedAt,
            'offline' => $info->offline,
            'categories' => array_keys($info->categories),
            'anti_features' => array_keys($info->antiFeatures),
            'release_channels' => array_keys($info->releaseChannels),
        ];
    }

    /** @param array<string,mixed> $item */
    private function itemJson(array $item, \FdroidWeb\Repo\IndexRef $ref, array $preferred): array
    {
        $id = (string) $item['id'];
        $pkg = $ref->package($id);
        $meta = is_array($pkg['metadata'] ?? null) ? $pkg['metadata'] : [];
        $loc = Indexer::localizeMetadata($meta, $preferred);
        $icon = $item['icon'] ?? null;
        $iconUrl = null;
        if (is_array($icon) && isset($icon['name']) && is_string($icon['name'])) {
            $iconName = trim($icon['name']);
            $iconBase = (string) ($ref->repoInfo()->indexBase ?? '');
            if (preg_match('#^https?://#i', $iconName)) {
                $iconUrl = $iconName;
            } elseif ($iconBase !== '') {
                $iconUrl = $iconBase . '/' . ltrim($iconName, '/');
            }
        }
        return [
            'id' => $id,
            'name' => $loc['name'] ?? $item['name'],
            'summary' => $loc['summary'] ?? $item['summary'],
            'icon' => $iconUrl,
            'categories' => $item['categories'],
            'category_names' => array_map(fn($c) => $ref->repoInfo()->categoryName($c, $preferred), $item['categories']),
            'antiFeatures' => $item['antiFeatures'],
            'license' => $item['license'],
            'versionName' => $item['versionName'],
            'versionCode' => $item['versionCode'],
            'size' => $item['size'],
            'updated' => isset($item['updated']) && is_int($item['updated']) ? gmdate('c', (int) floor($item['updated'] / 1000)) : null,
            'added' => isset($item['added']) && is_int($item['added']) ? gmdate('c', (int) floor($item['added'] / 1000)) : null,
        ];
    }

    /** @param array<string,mixed> $pkg */
    private function appModel(RepoInfo $info, string $id, array $pkg, array $preferred): array
    {
        $meta = is_array($pkg['metadata'] ?? null) ? $pkg['metadata'] : [];
        $versions = is_array($pkg['versions'] ?? null) ? $pkg['versions'] : [];
        $loc = Indexer::localizeMetadata($meta, $preferred);
        $vlist = [];
        $base = $info->indexBase ?? '';
        foreach ($versions as $sha => $v) {
            if (!is_array($v)) {
                continue;
            }
            $man = is_array($v['manifest'] ?? null) ? $v['manifest'] : [];
            $file = is_array($v['file'] ?? null) ? $v['file'] : [];
            $src = is_array($v['src'] ?? null) ? $v['src'] : [];
            $vlist[] = [
                'sha256' => (string) $sha,
                'versionName' => $man['versionName'] ?? null,
                'versionCode' => (int) ($man['versionCode'] ?? 0),
                'added' => isset($v['added']) ? gmdate('c', (int) floor((int) $v['added'] / 1000)) : null,
                'apk_url' => isset($file['name']) ? $base . '/' . ltrim((string) $file['name'], '/') : null,
                'apk_sha256' => $file['sha256'] ?? null,
                'size' => $file['size'] ?? null,
                'src_url' => isset($src['name']) ? $base . '/' . ltrim((string) $src['name'], '/') : null,
                'manifest' => $man,
                'releaseChannels' => $v['releaseChannels'] ?? [],
                'antiFeatures' => $v['antiFeatures'] ?? [],
                'whatsNew' => isset($v['whatsNew']) && is_array($v['whatsNew']) ? RepoInfo::pick($v['whatsNew'], $preferred) : null,
            ];
        }
        usort($vlist, static fn($a, $b) => $b['versionCode'] <=> $a['versionCode']);
        $iconEntry = Indexer::iconEntry($meta['icon'] ?? [], $preferred);
        $iconUrl = null;
        if (is_array($iconEntry) && isset($iconEntry['name']) && is_string($iconEntry['name'])) {
            $iconName = trim($iconEntry['name']);
            if (preg_match('#^https?://#i', $iconName)) {
                $iconUrl = $iconName;
            } elseif ($base !== '') {
                $iconUrl = $base . '/' . ltrim($iconName, '/');
            }
        }
        return [
            'id' => $id,
            'name' => $loc['name'] ?? $id,
            'summary' => $loc['summary'] ?? '',
            'description' => $loc['description'] ?? '',
            'icon' => $iconUrl,
            'localized_lang' => $loc['lang'],
            'license' => $meta['license'] ?? null,
            'authorName' => $meta['authorName'] ?? null,
            'authorEmail' => $meta['authorEmail'] ?? null,
            'sourceCode' => $meta['sourceCode'] ?? null,
            'issueTracker' => $meta['issueTracker'] ?? null,
            'changelog' => $meta['changelog'] ?? null,
            'webSite' => $meta['webSite'] ?? null,
            'donate' => $meta['donate'] ?? [],
            'categories' => $meta['categories'] ?? [],
            'preferredSigner' => $meta['preferredSigner'] ?? null,
            'screenshots' => $meta['screenshots'] ?? [],
            'versions' => $vlist,
        ];
    }
}
