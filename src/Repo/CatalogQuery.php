<?php

declare(strict_types=1);

namespace FdroidWeb\Repo;

/**
 * 在包目录上做搜索、筛选、排序、分页。全部在已加载的轻量目录上完成（无数据库）。
 */
final class CatalogQuery
{
    /**
     * @param array<string,array<string,mixed>> $catalog
     * @param array{q?:string, category?:string, anti?:string|list<string>, license?:string, sort?:string, page?:int, per_page?:int, lang?:string} $params
     * @return array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, pages:int, facets:array<string,mixed>}
     */
    public static function run(array $catalog, array $params): array
    {
        $q = trim((string) ($params['q'] ?? ''));
        $category = trim((string) ($params['category'] ?? ''));
        $anti = $params['anti'] ?? '';
        $antiList = is_array($anti) ? $anti : ($anti !== '' ? [$anti] : []);
        $antiMode = (string) ($params['anti_mode'] ?? 'any'); // any | all | none | clean
        if ($antiMode === 'clean') {
            $antiList = [];
        }
        $license = trim((string) ($params['license'] ?? ''));
        $sort = (string) ($params['sort'] ?? 'relevance');
        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = (int) ($params['per_page'] ?? 30);
        $perPage = max(1, min(120, $perPage));

        $terms = $q === '' ? [] : preg_split('/\s+/u', Indexer::normalizeSearch($q), -1, PREG_SPLIT_NO_EMPTY);
        $terms = $terms ?: [];

        /** @var list<array{score:float,item:array<string,mixed>}> $scored */
        $scored = [];
        foreach ($catalog as $item) {
            if ($category !== '' && !in_array($category, $item['categories'] ?? [], true)) {
                continue;
            }
            if ($antiMode === 'clean' && ($item['antiFeatures'] ?? []) !== []) {
                // “纯净模式”：仅保留没有任何反特性的包
                continue;
            }
            if ($antiList !== []) {
                $has = $item['antiFeatures'] ?? [];
                if ($antiMode === 'all') {
                    if (array_diff($antiList, $has) !== []) {
                        continue;
                    }
                } elseif ($antiMode === 'none') {
                    if (array_intersect($antiList, $has) !== []) {
                        continue;
                    }
                } else {
                    if (array_intersect($antiList, $has) === []) {
                        continue;
                    }
                }
            }
            if ($license !== '') {
                $lic = (string) ($item['license'] ?? '');
                if ($license === 'other') {
                    if ($lic !== '' && self::isKnownLicense($lic)) {
                        continue;
                    }
                } elseif (strcasecmp($lic, $license) !== 0 && !str_starts_with(strtolower($lic), strtolower($license) . '-')) {
                    continue;
                }
            }
            $score = 0.0;
            if ($terms !== []) {
                $id = Indexer::normalizeSearch((string) $item['id']);
                $name = Indexer::normalizeSearch((string) $item['name']);
                $summary = Indexer::normalizeSearch((string) $item['summary']);
                $desc = Indexer::normalizeSearch((string) $item['description']);
                // 索引里其它语言的 name/summary/description 也参与检索（用户可能用中文描述搜英文应用）
                if (!empty($item['localized_blob'])) {
                    $summary .= ' ' . Indexer::normalizeSearch((string) $item['localized_blob']);
                }
                $hay = $id . "\n" . $name . "\n" . $summary . "\n" . $desc . "\n" . implode(' ', array_map('strval', $item['categories'] ?? []));
                $matched = true;
                foreach ($terms as $t) {
                    if (!str_contains($hay, $t)) {
                        $matched = false;
                        break;
                    }
                }
                if (!$matched) {
                    continue;
                }
                foreach ($terms as $t) {
                    if ($id === $t) {
                        $score += 1000;
                    } elseif ($id === $item['id'] . '.' . $t || str_ends_with($id, '.' . $t)) {
                        $score += 400;
                    }
                    if ($name === $t) {
                        $score += 800;
                    } elseif (str_starts_with($name, $t)) {
                        $score += 250;
                    } elseif (str_contains($name, $t)) {
                        $score += 120;
                    }
                    if (str_starts_with($id, $t)) {
                        $score += 200;
                    } elseif (str_contains($id, $t)) {
                        $score += 80;
                    }
                    if (str_contains($summary, $t)) {
                        $score += 40;
                    }
                    if (str_contains($desc, $t)) {
                        $score += 5;
                    }
                }
                // 同分时较短名称更相关
                $score -= mb_strlen((string) $item['name']) * 0.1;
            }
            $scored[] = ['score' => $score, 'item' => $item];
        }

        $sort = self::normalizeSort($sort);
        $byName = static fn($a, $b): int => strcasecmp((string) $a['item']['name'], (string) $b['item']['name'])
            ?: strcmp((string) $a['item']['id'], (string) $b['item']['id']);
        $intCmp = static fn(mixed $x, mixed $y): int => (int) ($x ?? 0) <=> (int) ($y ?? 0);

        // “热门”没有下载量数据，按索引内可用信号估算：最近更新活跃度 + 版本数 + 元数据完整度 - 反特性
        $popularScores = [];
        if ($sort === 'popular') {
            $maxUpdated = 0;
            foreach ($scored as $entry) {
                $updated = (int) ($entry['item']['updated'] ?? $entry['item']['added'] ?? 0);
                if ($updated > $maxUpdated) {
                    $maxUpdated = $updated;
                }
            }
            $maxUpdated = max($maxUpdated, 1);
            foreach ($scored as $entry) {
                $it = $entry['item'];
                $updated = (int) ($it['updated'] ?? $it['added'] ?? 0);
                $ageDays = max(0.0, ($maxUpdated - $updated) / 86400000);
                $recency = 1.0 / (1.0 + $ageDays / 120.0);
                $versions = max(0, (int) ($it['versionCount'] ?? 1));
                $versionScore = min(1.0, log(1 + $versions) / log(50));
                $meta = 0.0;
                if (!empty($it['summary'])) { $meta += 0.25; }
                if (!empty($it['icon'])) { $meta += 0.25; }
                if (!empty($it['description'])) { $meta += 0.25; }
                if (!empty($it['license'])) { $meta += 0.25; }
                $antiPenalty = min(0.25, count((array) ($it['antiFeatures'] ?? [])) * 0.05);
                $popularScores[(string) $it['id']] = $recency * 0.7 + $versionScore * 0.2 + $meta * 0.1 - $antiPenalty;
            }
        }

        $cmp = match ($sort) {
            'popular' => static fn($a, $b) => ($popularScores[(string) $b['item']['id']] <=> $popularScores[(string) $a['item']['id']]) ?: $byName($a, $b),
            'name' => $byName,
            'updated' => static fn($a, $b) => $intCmp($b['item']['updated'] ?? 0, $a['item']['updated'] ?? 0) ?: $byName($a, $b),
            'added' => static fn($a, $b) => $intCmp($b['item']['added'] ?? 0, $a['item']['added'] ?? 0) ?: $byName($a, $b),
            'size' => static fn($a, $b) => $intCmp($b['item']['size'] ?? 0, $a['item']['size'] ?? 0) ?: $byName($a, $b),
            'size_asc' => static fn($a, $b) => $intCmp($a['item']['size'] ?? PHP_INT_MAX, $b['item']['size'] ?? PHP_INT_MAX) ?: $byName($a, $b),
            'version' => static fn($a, $b) => $intCmp($b['item']['versionCode'] ?? 0, $a['item']['versionCode'] ?? 0) ?: $byName($a, $b),
            default => static fn($a, $b) => $terms === []
                ? $byName($a, $b)
                : (intdiv((int) round($b['score'] * 100), 100) <=> intdiv((int) round($a['score'] * 100), 100) ?: $byName($a, $b)),
        };
        usort($scored, $cmp);
        $total = count($scored);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $items = array_map(static fn($s) => $s['item'], array_slice($scored, ($page - 1) * $perPage, $perPage));

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => $pages,
            'sort' => $sort,
            'q' => $q,
            'category' => $category,
            'anti' => $antiList,
            'anti_mode' => $antiMode,
            'license' => $license,
        ];
    }

    public static function normalizeSort(string $sort): string
    {
        $allowed = ['popular', 'relevance', 'name', 'updated', 'added', 'size', 'size_asc', 'version'];
        return in_array($sort, $allowed, true) ? $sort : 'relevance';
    }

    /** 常见 SPDX 许可证的宽松识别（用于“其他”筛选）；未知的一律视为“其他”。 */
    public static function isKnownLicense(string $license): bool
    {
        static $known = [
            'apache-2.0', 'gpl-2.0', 'gpl-2.0-only', 'gpl-2.0-or-later', 'gpl-3.0', 'gpl-3.0-only', 'gpl-3.0-or-later',
            'lgpl-2.1', 'lgpl-2.1-only', 'lgpl-2.1-or-later', 'lgpl-3.0', 'lgpl-3.0-only', 'lgpl-3.0-or-later',
            'mit', 'bsd-2-clause', 'bsd-3-clause', 'mpl-2.0', 'isc', 'unlicense', 'cc0-1.0', 'zlib', 'agpl-3.0',
            'agpl-3.0-only', 'agpl-3.0-or-later', 'epl-1.0', 'epl-2.0', 'cddl-1.0', 'artistic-2.0', 'wtfpl',
        ];
        $base = strtolower(trim($license));
        if (in_array($base, $known, true)) {
            return true;
        }
        if (preg_match('/^([a-z0-9.+-]+)\s+or\s+/i', $license, $m)) {
            return in_array(strtolower($m[1]), $known, true);
        }
        return false;
    }

    /**
     * 汇总 facet：每个分类/反特性/许可证的包数与本地化名。
     *
     * @param array<string,array<string,mixed>> $catalog
     * @return array{categories:array<string,array{count:int,apps:array<string,string>}>, antiFeatures:array<string,array{count:int,names:array<string,string>}>, licenses:array<string,int>, total:int, withAnti:int}
     */
    public static function facets(array $catalog, RepoInfo $repo, array $preferred): array
    {
        $cats = [];
        $afs = [];
        $lics = [];
        $withAnti = 0;
        foreach ($catalog as $item) {
            foreach ($item['categories'] ?? [] as $c) {
                $cats[$c] = ($cats[$c] ?? 0) + 1;
            }
            if (($item['antiFeatures'] ?? []) !== []) {
                $withAnti++;
            }
            foreach ($item['antiFeatures'] ?? [] as $a) {
                $afs[$a] = ($afs[$a] ?? 0) + 1;
            }
            $lic = (string) ($item['license'] ?? '');
            if ($lic !== '') {
                $base = preg_split('/\s+or\s+/i', $lic)[0] ?? $lic;
                $lics[$base] = ($lics[$base] ?? 0) + 1;
            }
        }
        arsort($cats);
        arsort($afs);
        arsort($lics);
        $outCats = [];
        foreach ($cats as $key => $count) {
            $outCats[(string) $key] = ['count' => $count, 'name' => $repo->categoryName((string) $key, $preferred)];
        }
        $outAfs = [];
        foreach ($afs as $key => $count) {
            $outAfs[(string) $key] = [
                'count' => $count,
                'name' => $repo->antiFeatureName((string) $key, $preferred),
                'description' => $repo->antiFeatureDescription((string) $key, $preferred),
            ];
        }
        return [
            'categories' => $outCats,
            'antiFeatures' => $outAfs,
            'licenses' => $lics,
            'total' => count($catalog),
            'withAnti' => $withAnti,
        ];
    }

    /**
     * 搜索建议（包名 / 名称 / 摘要前缀优先）。
     *
     * @param array<string,array<string,mixed>> $catalog
     * @return list<array<string,mixed>>
     */
    public static function suggest(array $catalog, string $q, int $limit = 8): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $res = self::run($catalog, ['q' => $q, 'per_page' => $limit, 'sort' => 'relevance']);
        return $res['items'];
    }
}
