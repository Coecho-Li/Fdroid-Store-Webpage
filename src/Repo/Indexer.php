<?php

declare(strict_types=1);

namespace FdroidWeb\Repo;

use FdroidWeb\Core\AppException;
use FdroidWeb\Core\Filesystem;

/**
 * 把原始 index-v2.json 转成适合列表/搜索的轻量目录文件（packages.idx.json），
 * 并做本地化回退和搜索归一化。
 *
 * 为什么需要它：真实 F-Droid 索引 78MB / 5k 包，json_decode 全量约 340MB。
 * 目录文件把每个包压缩为：id、默认名、摘要、图标、分类、反特性、最新版本号、更新时间、
 * 搜索文本（小写拉丁 + 原文），并保留“哪个语言有本地化文本”的小表，按需读取。
 */
final class Indexer
{
    /** 语言回退顺序：当前语言 → 英文 → 索引中任意可用文本 */
    public static function preferredLangs(array $langs, ?string $current = 'en'): array
    {
        $out = [];
        foreach ($langs as $l) {
            $out[] = (string) $l;
        }
        if ($current !== null && $current !== '') {
            $out[] = str_replace('_', '-', $current);
            $out[] = strtolower(explode('_', $current)[0]);
        }
        foreach (['en-US', 'en-GB', 'en'] as $l) {
            $out[] = $l;
        }
        return array_values(array_unique($out));
    }

    /**
     * 从包记录中挑出当前语言最优的文本字段（name/summary/description）。
     *
     * @param array<string,mixed> $metadata
     * @return array{name:?string, summary:?string, description:?string, lang:string}
     */
    public static function localizeMetadata(array $metadata, array $preferred): array
    {
        $best = ['name' => null, 'summary' => null, 'description' => null, 'lang' => ''];
        // 优先使用 metadata.localized.<lang>（旧格式保留），否则用 metadata.<field> 下的 语言=>文本 映射
        foreach (['name', 'summary', 'description'] as $field) {
            $map = [];
            $raw = $metadata[$field] ?? null;
            if (is_array($raw)) {
                foreach ($raw as $k => $v) {
                    if (is_string($v)) {
                        $map[(string) $k] = $v;
                    }
                }
            } elseif (is_string($raw)) {
                $map['en-US'] = $raw;
            }
            $picked = RepoInfo::pick($map, $preferred);
            $best[$field] = $picked;
            if ($field === 'name' && $picked !== null && $best['lang'] === '') {
                // 记录实际命中的语言（用于展示“已本地化”提示）
                foreach ($preferred as $lang) {
                    if (($map[$lang] ?? null) === $picked) {
                        $best['lang'] = $lang;
                        break;
                    }
                }
                if ($best['lang'] === '' && array_key_first($map) !== null) {
                    foreach ($map as $k => $v) {
                        if ($v === $picked) {
                            $best['lang'] = (string) $k;
                            break;
                        }
                    }
                }
            }
        }
        // 旧式 localized 结构
        if (isset($metadata['localized']) && is_array($metadata['localized'])) {
            foreach ($preferred as $lang) {
                if (isset($metadata['localized'][$lang]) && is_array($metadata['localized'][$lang])) {
                    foreach (['name', 'summary', 'description'] as $field) {
                        if (($best[$field] === null || $best[$field] === '') && isset($metadata['localized'][$lang][$field]) && is_string($metadata['localized'][$lang][$field])) {
                            $best[$field] = $metadata['localized'][$lang][$field];
                        }
                    }
                }
            }
        }
        return $best;
    }

    /** 从版本列表里选“推荐展示”的最新版本（优先正式版渠道，其次 versionCode 最大者）。 */
    public static function latestVersion(array $versions, ?string $preferredChannel = null): ?array
    {
        $best = null;
        foreach ($versions as $sha => $v) {
            if (!is_array($v)) {
                continue;
            }
            $code = (int) ($v['manifest']['versionCode'] ?? 0);
            $channels = $v['releaseChannels'] ?? [];
            $isBeta = is_array($channels) && count(array_diff($channels, [])) > 0 && !in_array('Stable', $channels, true);
            $rank = $isBeta ? 0 : 1;
            if ($preferredChannel !== null && is_array($channels) && in_array($preferredChannel, $channels, true)) {
                $rank = 2;
            }
            $candidate = ['sha' => (string) $sha, 'v' => $v, 'code' => $code, 'rank' => $rank];
            if ($best === null || $candidate['rank'] > $best['rank'] || ($candidate['rank'] === $best['rank'] && $code > $best['code'])) {
                $best = $candidate;
            }
        }
        return $best === null ? null : $best['v'];
    }

    /** 取版本号/渠道等摘要。 */
    public static function versionSummary(string $packageName, array $pkg): array
    {
        $versions = is_array($pkg['versions'] ?? null) ? $pkg['versions'] : [];
        $latest = self::latestVersion($versions);
        $versionCode = 0;
        $versionName = null;
        $added = null;
        $size = null;
        $apkName = null;
        $sha = null;
        $channels = [];
        if ($latest !== null) {
            $versionCode = (int) ($latest['manifest']['versionCode'] ?? 0);
            $versionName = isset($latest['manifest']['versionName']) && is_string($latest['manifest']['versionName']) ? $latest['manifest']['versionName'] : null;
            $added = isset($latest['added']) && is_numeric($latest['added']) ? (int) $latest['added'] : null;
            $size = isset($latest['file']['size']) && is_numeric($latest['file']['size']) ? (int) $latest['file']['size'] : null;
            $apkName = isset($latest['file']['name']) && is_string($latest['file']['name']) ? $latest['file']['name'] : null;
            $sha = is_string(array_key_first($versions)) ? (string) array_key_first($versions) : null;
            $channels = is_array($latest['releaseChannels'] ?? null) ? array_values($latest['releaseChannels']) : [];
            $sha = $sha ?: null;
        }
        // 反特性：取“所有版本”的并集（索引里元数据没有 antiFeatures 字段，只在版本上）
        $afs = [];
        foreach ($versions as $v) {
            if (!is_array($v['antiFeatures'] ?? null)) {
                continue;
            }
            foreach ($v['antiFeatures'] as $k => $loc) {
                // index-v2 的 antiFeatures 是 {名称: {语言: 说明或 []}}；值为空数组也代表该版本带此反特性
                if (is_string($k) && $k !== '') {
                    $afs[$k] = true;
                }
            }
        }
        return [
            'versionName' => $versionName,
            'versionCode' => $versionCode,
            'updated' => $added,
            'size' => $size,
            'apkName' => $apkName,
            'latestSha' => $sha,
            'channels' => $channels,
            'antiFeatures' => array_keys($afs),
            'versionCount' => count($versions),
        ];
    }

    public static function iconEntry(mixed $icon, array $preferred): ?array
    {
        $map = RepoFetcher::localizeIcon($icon);
        if ($map === []) {
            return null;
        }
        $lower = [];
        foreach ($map as $lang => $file) {
            if (is_array($file) && is_string($file['name'] ?? null) && trim((string) $file['name']) !== '') {
                $lower[strtolower(trim((string) $lang))] = [(string) $lang, $file];
            }
        }
        if ($lower === []) {
            return null;
        }
        foreach ($preferred as $lang) {
            $key = strtolower(trim($lang));
            if (isset($lower[$key])) {
                [$origLang, $file] = $lower[$key];
                return ['lang' => $origLang] + $file;
            }
        }
        foreach ($preferred as $lang) {
            $prefix = strtolower(explode('-', str_replace('_', '-', trim($lang)))[0]);
            foreach ($lower as $l => [$origLang, $file]) {
                if (strtolower(explode('-', str_replace('_', '-', $l))[0]) === $prefix) {
                    return ['lang' => $origLang] + $file;
                }
            }
        }
        $first = reset($lower);
        return ['lang' => $first[0]] + $first[1];
    }

    /**
     * 从完整索引构建包目录。
     *
     * @return array<string,array<string,mixed>> packageName => 概要
     */
    public static function buildCatalog(array $index): array
    {
        $catalog = [];
        $pkgs = $index['packages'] ?? [];
        foreach ($pkgs as $name => $pkg) {
            if (!is_array($pkg)) {
                continue;
            }
            $m = is_array($pkg['metadata'] ?? null) ? $pkg['metadata'] : [];
            $v = self::versionSummary((string) $name, $pkg);
            $icon = self::iconEntry($m['icon'] ?? [], ['en-US', 'en']);
            $lens = [];
            foreach (['name', 'summary', 'description'] as $f) {
                if (is_array($m[$f] ?? null)) {
                    foreach ($m[$f] as $lang => $text) {
                        if (is_string($text) && $text !== '') {
                            $lens[(string) $lang][$f] = true;
                        }
                    }
                }
            }
            $langs = array_keys($lens);
            $loc = self::localizeMetadata($m, self::preferredLangs($langs, 'en-US'));
            // 所有语言的 name/summary/description 拼成检索用文本（轻量：最多取每字段 2 个语言避免目录过大）
            $blobParts = [];
            foreach (['name', 'summary', 'description'] as $f) {
                if (is_array($m[$f] ?? null)) {
                    $n = 0;
                    foreach ($m[$f] as $lang => $text) {
                        if (is_string($text) && $text !== '' && $n < 3) {
                            $blobParts[] = $text;
                            $n++;
                        }
                    }
                }
            }
            $catalog[(string) $name] = [
                'id' => (string) $name,
                'localized_blob' => implode("\n", $blobParts),
                'name' => $loc['name'] ?? $name,
                'summary' => $loc['summary'] ?? '',
                'description' => $loc['description'] ?? '',
                'icon' => $icon,
                'iconUrlBase' => null,
                'categories' => is_array($m['categories'] ?? null) ? array_values($m['categories']) : [],
                'license' => is_string($m['license'] ?? null) ? $m['license'] : null,
                'author' => is_string($m['authorName'] ?? null) ? $m['authorName'] : null,
                'added' => isset($m['added']) && is_numeric($m['added']) ? (int) $m['added'] : null,
                'lastUpdated' => isset($m['lastUpdated']) && is_numeric($m['lastUpdated']) ? (int) $m['lastUpdated'] : null,
                'versionName' => $v['versionName'],
                'versionCode' => $v['versionCode'],
                'updated' => $v['updated'],
                'size' => $v['size'],
                'channels' => $v['channels'],
                'antiFeatures' => $v['antiFeatures'],
                'languages' => $langs,
                'localizedFields' => $lens,
            ];
        }
        return $catalog;
    }

    /**
     * 读取（或构建并缓存）目录。
     *
     * @return array<string,array<string,mixed>>
     */
    private const CATALOG_CACHE_VERSION = '2';

    public static function catalog(IndexRef $ref): array
    {
        $cache = $ref->dir . '/packages.idx.json';
        $versionFile = $ref->dir . '/packages.idx.version';
        $indexFile = $ref->indexPath();
        $versionOk = is_file($versionFile) && trim((string) @file_get_contents($versionFile)) === self::CATALOG_CACHE_VERSION;
        if ($versionOk && is_file($cache) && filemtime($cache) >= filemtime($indexFile)) {
            $data = Filesystem::readJson($cache);
            if ($data !== null) {
                return $data;
            }
        }
        $index = $ref->data();
        $catalog = self::buildCatalog($index);
        Filesystem::writeJson($cache, $catalog);
        @file_put_contents($versionFile, self::CATALOG_CACHE_VERSION);
        return $catalog;
    }

    /** 把任意文本归一化为可搜索的小写形式（NFKD 分解去重音 + 小写）。 */
    public static function normalizeSearch(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        if (function_exists('normalizer_normalize')) {
            $n = \Normalizer::normalize($text, \Normalizer::NFKD);
            if (is_string($n)) {
                $text = preg_replace('/\p{Mn}+/u', '', $n) ?? $text;
            }
        }
        return $text;
    }
}
