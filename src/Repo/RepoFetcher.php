<?php

declare(strict_types=1);

namespace FdroidWeb\Repo;

use FdroidWeb\Core\AppException;
use FdroidWeb\Core\Filesystem;
use RuntimeException;

/**
 * 规范化后的 F-Droid 源（对应 index-v2.json 的 repo 段 + 来源信息）。
 * 仅保存轻量数据，可安全序列化到 app 缓存。
 */
final class RepoInfo
{
    public function __construct(
        /** @var array<string,string> 语言 => 文本（索引原样，键如 "en-US"） */
        public array $name = [],
        public array $description = [],
        public array $icon = [],
        public ?string $address = null,
        /** @var list<array{url:string, isPrimary?:bool}> */
        public array $mirrors = [],
        public ?string $webBaseUrl = null,
        public ?int $timestamp = null,
        /** @var array<string,array{name:array<string,string>,description:array<string,string>,icon:array<string,mixed>}> */
        public array $antiFeatures = [],
        /** @var array<string,array{name:array<string,string>,icon:array<string,mixed>}> */
        public array $categories = [],
        /** @var array<string,array{name:array<string,string>,description:array<string,string>}> */
        public array $releaseChannels = [],
        /** 输入时的源地址（用户给的那个） */
        public ?string $sourceUrl = null,
        /** 实际解析出 index-v2.json 的基地址（不含 index-v2.json 文件名） */
        public ?string $indexBase = null,
        /** 拉取时镜像 index-v2.json 的实际 URL */
        public ?string $indexUrl = null,
        /** 索引文件 sha256 */
        public ?string $indexSha256 = null,
        /** 索引文件大小（字节） */
        public ?int $indexSize = null,
        /** 拉取/解析时间（Unix 秒） */
        public ?int $fetchedAt = null,
        /** 包数量 */
        public ?int $numPackages = null,
        /** 索引是否来自本地 fixture（用于测试/离线演示） */
        public ?bool $offline = null,
    ) {}

    /** 在给定语言列表中挑选第一个非空文本 */
    public static function pick(array $map, array $preferred): ?string
    {
        foreach ($preferred as $lang) {
            if (isset($map[$lang]) && is_string($map[$lang]) && $map[$lang] !== '') {
                return $map[$lang];
            }
        }
        // 大小写不敏感
        $lower = [];
        foreach ($map as $k => $v) {
            $lower[strtolower((string) $k)] = $v;
        }
        foreach ($preferred as $lang) {
            $v = $lower[strtolower($lang)] ?? null;
            if (is_string($v) && $v !== '') {
                return $v;
            }
        }
        // 语言前缀匹配（en-GB -> en）
        foreach ($preferred as $lang) {
            $prefix = strtolower(explode('-', str_replace('_', '-', $lang))[0]);
            foreach ($map as $k => $v) {
                if (is_string($v) && $v !== '' && strtolower(explode('-', (string) $k)[0]) === $prefix) {
                    return $v;
                }
            }
        }
        // 回退到英语，再回退到任意首个翻译，避免未翻译语言时显示成其他语种
        foreach (['en-US', 'en-GB', 'en', 'en_US'] as $lang) {
            $v = $lower[strtolower($lang)] ?? null;
            if (is_string($v) && $v !== '') {
                return $v;
            }
        }
        foreach ($map as $k => $v) {
            if (is_string($v) && $v !== '' && str_starts_with(strtolower((string) $k), 'en')) {
                return $v;
            }
        }
        foreach ($map as $v) {
            if (is_string($v) && $v !== '') {
                return $v;
            }
        }
        return null;
    }

    public function nameFor(array $preferred): string
    {
        return self::pick($this->name, $preferred) ?? ($this->address ?? 'F-Droid Repository');
    }

    public function descriptionFor(array $preferred): ?string
    {
        return self::pick($this->description, $preferred);
    }

    public function categoryName(string $key, array $preferred): string
    {
        $c = $this->categories[$key] ?? null;
        if ($c === null) {
            return $key;
        }
        return self::pick($c['name'] ?? [], $preferred) ?? $key;
    }

    public function antiFeatureName(string $key, array $preferred): string
    {
        $a = $this->antiFeatures[$key] ?? null;
        $n = $a !== null ? self::pick($a['name'] ?? [], $preferred) : null;
        if ($n === null || $n === '') {
            $n = self::builtinAntiFeature(self::ANTI_FEATURE_DEFAULTS[$key]['name'] ?? [], $preferred);
        }
        return ($n !== null && $n !== '') ? $n : $key;
    }

    public function antiFeatureDescription(string $key, array $preferred): ?string
    {
        $a = $this->antiFeatures[$key] ?? null;
        $d = $a !== null ? self::pick($a['description'] ?? [], $preferred) : null;
        if ($d === null || $d === '') {
            $d = self::builtinAntiFeature(self::ANTI_FEATURE_DEFAULTS[$key]['description'] ?? [], $preferred);
        }
        return ($d !== null && $d !== '') ? $d : null;
    }

    /** 标准 F-Droid 反特性的内置中英文回退（源索引未提供该 key 的本地化文本时使用）。 */
    private const ANTI_FEATURE_DEFAULTS = [
        'Ads' => [
            'name' => ['en-US' => 'Ads', 'zh-CN' => '广告'],
            'description' => ['en-US' => 'This app contains advertising', 'zh-CN' => '此应用包含广告'],
        ],
        'DisabledAlgorithm' => [
            'name' => ['en-US' => 'Signed Using An Unsafe Algorithm', 'zh-CN' => '使用不安全算法签名'],
            'description' => ['en-US' => 'This app is signed with an insecure algorithm', 'zh-CN' => '此应用的安全签名较弱'],
        ],
        'KnownVuln' => [
            'name' => ['en-US' => 'Known Vulnerability', 'zh-CN' => '含有已知漏洞'],
            'description' => ['en-US' => 'This app contains a known security vulnerability', 'zh-CN' => '此应用包含已知的安全漏洞'],
        ],
        'NoSourceSince' => [
            'name' => ['en-US' => 'No Source Since', 'zh-CN' => '源代码不可用'],
            'description' => ['en-US' => 'The source code is no longer available, no updates possible', 'zh-CN' => '源代码不再可用，无法继续更新'],
        ],
        'NonFreeAdd' => [
            'name' => ['en-US' => 'Non-Free Addons', 'zh-CN' => '非自由附加组件'],
            'description' => ['en-US' => 'This app promotes non-free add-ons', 'zh-CN' => '此应用推广非自由的附加组件'],
        ],
        'NonFreeAssets' => [
            'name' => ['en-US' => 'Non-Free Assets', 'zh-CN' => '非自由资产'],
            'description' => ['en-US' => 'This app contains non-free assets', 'zh-CN' => '此应用包含非自由资源'],
        ],
        'NonFreeComp' => [
            'name' => ['en-US' => 'Non-Free Components', 'zh-CN' => '非自由组件'],
            'description' => ['en-US' => 'This app contains non-free components', 'zh-CN' => '此应用包含非自由组件'],
        ],
        'NonFreeDep' => [
            'name' => ['en-US' => 'Non-Free Dependencies', 'zh-CN' => '非自由依赖项'],
            'description' => ['en-US' => 'This app depends on other non-free apps', 'zh-CN' => '此应用依赖于其它非自由应用'],
        ],
        'NonFreeNet' => [
            'name' => ['en-US' => 'Non-Free Network Services', 'zh-CN' => '非自由网络服务'],
            'description' => ['en-US' => 'This app promotes or depends entirely on a non-free network service', 'zh-CN' => '此应用推广或完全依赖于非自由的网络服务'],
        ],
        'TetheredNet' => [
            'name' => ['en-US' => 'Tethered Network Services', 'zh-CN' => '与特定网络服务绑定'],
            'description' => ['en-US' => 'This app depends entirely on a specific network service', 'zh-CN' => '该应用完全依赖于某个网络服务实例'],
        ],
        'Tracking' => [
            'name' => ['en-US' => 'Tracking', 'zh-CN' => '跟踪用户'],
            'description' => ['en-US' => 'This app tracks and reports your activity', 'zh-CN' => '此应用会记录并报告你的活动'],
        ],
    ];

    /** @param array<string,string> $map */
    private static function builtinAntiFeature(array $map, array $preferred): ?string
    {
        if ($map === []) {
            return null;
        }
        $picked = self::pick($map, $preferred);
        return $picked ?? ($map['en-US'] ?? reset($map) ?: null);
    }

    public function releaseChannelName(string $key, array $preferred): string
    {
        return self::pick($this->releaseChannels[$key]['name'] ?? [], $preferred) ?? $key;
    }

    public function releaseChannelDescription(string $key, array $preferred): ?string
    {
        return self::pick($this->releaseChannels[$key]['description'] ?? [], $preferred);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        $o = new self();
        foreach (get_object_vars($o) as $k => $_) {
            if (array_key_exists($k, $data)) {
                $o->$k = $data[$k];
            }
        }
        return $o;
    }

    public function isStale(int $ttl, ?int $now = null): bool
    {
        if ($this->fetchedAt === null) {
            return true;
        }
        return ($now ?? time()) - $this->fetchedAt > $ttl;
    }
}

/**
 * 从多个 URL（用户地址 / entry.json / 常见镜像路径）发现并下载索引。
 * 缓存策略：解析结果与原始索引文件放 data/repos/<slug>/；命中未过期缓存不发网络请求。
 */
final class RepoFetcher
{
    public function __construct(
        private string $dataDir,
        private int $timeout = 20,
        private string $userAgent = 'FdroidStoreWeb/1.0',
        private int $maxBytes = 268435456,
        private bool $allowRemote = true,
    ) {}

    /** 源地址 → 稳定的缓存键（目录名） */
    public static function slugFor(string $url): string
    {
        $url = self::normalizeInput($url);
        return Filesystem::slug(preg_replace('#^https?://#', '', $url) ?? $url) . '-' . substr(hash('sha256', $url), 0, 10);
    }

    /** 把用户输入规范化为源地址（去掉末尾斜杠；空协议默认 https） */
    public static function normalizeInput(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://' . $url;
        }
        $url = preg_replace('/#.*$/', '', $url) ?? $url;
        // 如果用户直接给了 index-v2.json 或 entry.json，剥离掉文件名
        $url = preg_replace('#/(index-v2\.json|entry\.json|index\.v2\.jar|index-v1\.jar)$#i', '', $url) ?? $url;
        return rtrim($url, '/');
    }

    /**
     * 根据 base 地址推导候选索引 URL 列表（按优先级）。
     *
     * @return list<string>
     */
    public static function candidateIndexUrls(string $base): array
    {
        $base = rtrim($base, '/');
        return [
            $base . '/index-v2.json',
            $base . '/repo/index-v2.json',
            $base . '/fdroid/repo/index-v2.json',
        ];
    }

    /** @return list<string> */
    public static function candidateEntryUrls(string $base): array
    {
        $base = rtrim($base, '/');
        return [
            $base . '/entry.json',
            $base . '/repo/entry.json',
            $base . '/fdroid/repo/entry.json',
        ];
    }

    /** 该源的缓存目录 */
    public function repoDir(string $inputUrl): string
    {
        return $this->dataDir . '/repos/' . self::slugFor($inputUrl);
    }

    /**
     * 读取本地缓存（不检查是否过期）。
     *
     * @return array{info:RepoInfo, ref:IndexRef}|null
     */
    public function loadCached(string $inputUrl): ?array
    {
        $dir = $this->repoDir($inputUrl);
        $meta = Filesystem::readJson($dir . '/repo.json');
        if ($meta === null || !is_file($dir . '/index.json')) {
            return null;
        }
        $info = RepoInfo::fromArray($meta);
        $ref = new IndexRef($dir, $inputUrl);
        return ['info' => $info, 'ref' => $ref];
    }

    /**
     * 获取索引：先缓存（非强制且未过期），再走网络发现/下载。
     *
     * @return array{info:RepoInfo, ref:IndexRef, from_cache:bool}
     */
    public function fetch(string $inputUrl, int $ttl = 21600, bool $force = false, ?callable $logger = null): array
    {
        $inputUrl = self::normalizeInput($inputUrl);
        if ($inputUrl === '') {
            throw AppException::badRequest('缺少源地址', '示例：/repo?url=https://mirrors.tuna.tsinghua.edu.cn/fdroid/repo');
        }
        if (!preg_match('#^https?://#i', $inputUrl)) {
            throw AppException::badRequest('无效的源地址', '请输入 http(s) 开头的地址');
        }
        $cached = $this->loadCached($inputUrl);
        if (!$force && $cached !== null && !$cached['info']->isStale($ttl)) {
            return $cached + ['from_cache' => true, 'sync_state' => $this->readSyncState($inputUrl)];
        }
        if (!$this->allowRemote) {
            if ($cached !== null) {
                return $cached + ['from_cache' => true, 'sync_state' => $this->readSyncState($inputUrl)];
            }
            throw new AppException('当前环境禁止远程抓取索引且本地无缓存', 503);
        }
        $this->writeSyncState($inputUrl, 'syncing');
        try {
            $fresh = $this->download($inputUrl, $logger);
            $this->writeSyncState($inputUrl, 'ok');
            return $fresh + ['from_cache' => false, 'sync_state' => 'ok'];
        } catch (AppException $e) {
            $this->writeSyncState($inputUrl, 'error');
            // 远程失败但有过期缓存：降级返回旧缓存（页面会显示同步失败状态）
            if ($cached !== null) {
                return $cached + ['from_cache' => true, 'stale' => true, 'sync_state' => 'error'];
            }
            throw $e;
        }
    }

    /** 读取 sync.json 里的同步状态；syncing 超过 120 秒视为上次异常中断，按 ok 处理。 */
    public function readSyncState(string $inputUrl): string
    {
        $file = $this->repoDir($inputUrl) . '/sync.json';
        $data = Filesystem::readJson($file);
        if (!is_array($data)) {
            return 'ok';
        }
        $state = isset($data['state']) && is_string($data['state']) ? $data['state'] : 'ok';
        if ($state === 'syncing' && time() - (int) ($data['at'] ?? 0) > 120) {
            return 'ok';
        }
        return in_array($state, ['ok', 'error', 'syncing'], true) ? $state : 'ok';
    }

    private function writeSyncState(string $inputUrl, string $state): void
    {
        $dir = $this->repoDir($inputUrl);
        try {
            Filesystem::ensureDir($dir);
            Filesystem::writeJson($dir . '/sync.json', ['state' => $state, 'at' => time()]);
        } catch (\Throwable) {
            // 状态文件仅用于顶栏展示，失败不影响主流程
        }
    }

    /**
     * 走网络：entry.json（如果存在）→ 校验 index-v2.json → 下载 → sha256 校验 → 解析。
     *
     * @return array{info:RepoInfo, ref:IndexRef}
     */
    public function download(string $inputUrl, ?callable $logger = null): array
    {
        $http = new \FdroidWeb\Http\HttpClient($this->timeout, $this->userAgent, $this->maxBytes);
        $bases = [];
        $base = self::normalizeInput($inputUrl);
        // 1. 尝试 base 及常见子目录上的 index-v2.json（以及 entry.json 用于校验/发现）
        $candidates = [];
        foreach ([$base, $base . '/repo', $base . '/fdroid/repo'] as $b) {
            $candidates[$b . '/index-v2.json'] = $b;
        }
        $entryCandidates = [];
        foreach ([$base, $base . '/repo', $base . '/fdroid/repo'] as $b) {
            $entryCandidates[$b . '/entry.json'] = $b;
        }

        // 先并发探测 index-v2.json 候选是否存在（只取 entry 信息，HEAD 语义用 GET 小请求）
        // 为节省流量：优先尝试 base/index-v2.json，失败再尝试子目录。
        $primaryResult = null;
        $usedBase = null;
        $tried = [];
        foreach ($candidates as $indexUrl => $b) {
            $logger && $logger('尝试索引: ' . $indexUrl);
            $resp = $http->get($indexUrl, ['timeout' => $this->timeout, 'max_bytes' => $this->maxBytes]);
            $tried[] = ['url' => $indexUrl, 'status' => $resp['status'], 'error' => $resp['error']];
            if ($resp['status'] === 200 && $resp['error'] === null && $resp['body'] !== '') {
                $primaryResult = $resp;
                $usedBase = $b;
                break;
            }
        }
        if ($primaryResult === null) {
            $detail = '无法从源地址下载 index-v2.json（已尝试：' . implode('，', array_map(static fn($t) => $t['url'] . ($t['error'] ? ' [' . $t['error'] . ']' : ' [' . $t['status'] . ']'), $tried)) . '）';
            throw new AppException($detail, 502, '请确认该地址是 F-Droid 仓库根地址（含 index-v2.json 或 entry.json）且网络可达');
        }

        // 尝试读 entry.json 用于校验（可选，不阻断）
        $expectedSha = null;
        $expectedSize = null;
        $entryMeta = null;
        foreach ($entryCandidates as $entryUrl => $b) {
            $er = $http->get($entryUrl, ['timeout' => min($this->timeout, 10), 'max_bytes' => 2 * 1024 * 1024]);
            if ($er['status'] === 200 && $er['error'] === null) {
                $ej = json_decode($er['body'], true);
                if (is_array($ej) && isset($ej['index']['name'])) {
                    $entryMeta = $ej;
                    // 只用与我们下载的 index URL 同基地址的 entry
                    if (rtrim($b, '/') === rtrim($usedBase, '/')) {
                        $expectedSha = isset($ej['index']['sha256']) && is_string($ej['index']['sha256']) ? $ej['index']['sha256'] : null;
                        $expectedSize = isset($ej['index']['size']) && is_int($ej['index']['size']) ? $ej['index']['size'] : null;
                    }
                    break;
                }
            }
        }

        $body = $primaryResult['body'];
        $sha = hash('sha256', $body);
        if ($expectedSha !== null && !hash_equals($expectedSha, $sha)) {
            throw new AppException(
                '索引校验失败：index-v2.json 的 sha256 与 entry.json 不一致',
                502,
                '预期 ' . $expectedSha . '，实际 ' . $sha . '。可能是镜像同步到一半，请稍后重试。',
            );
        }
        $indexUrl = array_key_first(array_filter($candidates, static fn($b) => $b === $usedBase)) ?? ($usedBase . '/index-v2.json');
        $indexUrl = $usedBase . '/index-v2.json';

        $dir = $this->repoDir($inputUrl);
        Filesystem::ensureDir($dir);
        $indexPath = $dir . '/index.json';
        Filesystem::atomicWrite($indexPath, $body);

        // 直接流式解码 JSON 到 PHP 数组（大索引要注意内存；用 json_decode）
        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['packages']) || !is_array($data['packages'])) {
            @unlink($indexPath);
            throw new AppException('index-v2.json 格式无效：缺少 packages 或 JSON 解析失败', 502);
        }
        $repoRaw = is_array($data['repo'] ?? null) ? $data['repo'] : [];
        $info = self::buildRepoInfo($repoRaw, $inputUrl, $usedBase, $indexUrl, $sha, strlen($body));
        $info->numPackages = count($data['packages']);
        $info->fetchedAt = time();
        Filesystem::writeJson($dir . '/repo.json', $info->toArray());
        // IndexRef 从 index.json 懒加载；顺便清掉解析缓存
        @unlink($dir . '/packages.idx.json');
        $ref = new IndexRef($dir, $inputUrl);
        return ['info' => $info, 'ref' => $ref];
    }

    /** @param array<string,mixed> $repoRaw */
    public static function buildRepoInfo(array $repoRaw, string $inputUrl, string $usedBase, string $indexUrl, string $sha, int $size): RepoInfo
    {
        $pickStrings = static function (mixed $v): array {
            $out = [];
            if (!is_array($v)) {
                return is_string($v) ? ['en-US' => $v] : [];
            }
            foreach ($v as $k => $text) {
                if (is_string($text)) {
                    $out[(string) $k] = $text;
                }
            }
            return $out;
        };
        $info = new RepoInfo();
        $info->name = $pickStrings($repoRaw['name'] ?? []);
        $info->description = $pickStrings($repoRaw['description'] ?? []);
        $info->address = isset($repoRaw['address']) && is_string($repoRaw['address']) ? $repoRaw['address'] : $usedBase;
        $info->webBaseUrl = isset($repoRaw['webBaseUrl']) && is_string($repoRaw['webBaseUrl']) ? $repoRaw['webBaseUrl'] : null;
        $info->timestamp = isset($repoRaw['timestamp']) && is_numeric($repoRaw['timestamp']) ? (int) $repoRaw['timestamp'] : null;
        $info->icon = self::localizeIcon($repoRaw['icon'] ?? []);
        $info->mirrors = [];
        foreach (($repoRaw['mirrors'] ?? []) as $m) {
            if (is_array($m) && isset($m['url']) && is_string($m['url'])) {
                $info->mirrors[] = ['url' => $m['url']] + (isset($m['isPrimary']) ? ['isPrimary' => (bool) $m['isPrimary']] : []);
            } elseif (is_string($m)) {
                $info->mirrors[] = ['url' => $m];
            }
        }
        if ($info->mirrors === [] && $info->address !== null) {
            $info->mirrors[] = ['url' => $info->address, 'isPrimary' => true];
        }
        foreach (($repoRaw['categories'] ?? []) as $key => $c) {
            if (!is_array($c)) {
                continue;
            }
            $info->categories[(string) $key] = [
                'name' => $pickStrings($c['name'] ?? []),
                'icon' => self::localizeIcon($c['icon'] ?? []),
            ];
        }
        foreach (($repoRaw['antiFeatures'] ?? []) as $key => $a) {
            if (!is_array($a)) {
                continue;
            }
            $info->antiFeatures[(string) $key] = [
                'name' => $pickStrings($a['name'] ?? []),
                'description' => $pickStrings($a['description'] ?? []),
                'icon' => self::localizeIcon($a['icon'] ?? []),
            ];
        }
        foreach (($repoRaw['releaseChannels'] ?? []) as $key => $c) {
            if (!is_array($c)) {
                continue;
            }
            $info->releaseChannels[(string) $key] = [
                'name' => $pickStrings($c['name'] ?? []),
                'description' => $pickStrings($c['description'] ?? []),
            ];
        }
        $info->sourceUrl = $inputUrl;
        $info->indexBase = rtrim($usedBase, '/');
        $info->indexUrl = $indexUrl;
        $info->indexSha256 = $sha;
        $info->indexSize = $size;
        $info->numPackages = null;
        return $info;
    }

    /**
     * icon 字段通常是 "语言 => 文件对象" 映射；也兼容直接是路径字符串或单个文件对象。
     * 保留整表供详情页按语言选。
     */
    public static function localizeIcon(mixed $icon): array
    {
        if (is_string($icon) && trim($icon) !== '') {
            return ['en-US' => ['name' => trim($icon)]];
        }
        if (!is_array($icon)) {
            return [];
        }
        if (isset($icon['name']) && is_string($icon['name']) && trim($icon['name']) !== '') {
            return ['en-US' => $icon];
        }
        $out = [];
        foreach ($icon as $lang => $file) {
            if (is_string($file) && trim($file) !== '') {
                $out[(string) $lang] = ['name' => trim($file)];
            } elseif (is_array($file) && isset($file['name']) && is_string($file['name']) && trim($file['name']) !== '') {
                $out[(string) $lang] = $file;
            }
        }
        return $out;
    }
}
