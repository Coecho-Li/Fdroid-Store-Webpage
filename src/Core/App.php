<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

use FdroidWeb\Http\HttpClient;
use FdroidWeb\Http\MediaCache;
use FdroidWeb\Repo\IndexRef;
use FdroidWeb\Repo\RepoFetcher;
use FdroidWeb\Repo\RepoInfo;

/**
 * 应用服务容器：所有页面/API 通过它访问配置、i18n、源注册表、存储与媒体缓存。
 */
final class App
{
    public readonly Config $config;
    public readonly string $dataDir;
    public readonly I18n $i18n;
    public readonly StorageInterface $storage;
    public readonly RepoFetcher $fetcher;
    public readonly MediaCache $media;
    public readonly HttpClient $http;
    /** 当前请求解析到的源（供视图/控制器按需读取完整索引做本地化） */
    public ?\FdroidWeb\Repo\IndexRef $currentRef = null;
    /** @var array<string,array{id:string,name:string,description:string,url:string,slug:string,fingerprint:string,website:string,badge:string}> */
    private array $repos = [];
    private ?string $defaultRepoId = null;

    public function __construct(Config $config, private string $rootDir)
    {
        $this->config = $config;
        $this->dataDir = (string) $config->get('data_dir');
        Filesystem::ensureDir($this->dataDir);
        $this->loadConfiguredRepos();
        $this->i18n = new I18n(
            $rootDir . '/locales',
            $this->dataDir,
            $config->get('android_locales'),
            (bool) $config->get('use_gettext', true),
        );
        $this->i18n->compileAll();
        $this->storage = StorageFactory::create($config, $this->dataDir);
        $this->http = new HttpClient((int) $config->get('http_timeout', 20), (string) $config->get('user_agent'), (int) $config->get('max_index_bytes'));
        $this->fetcher = new RepoFetcher(
            $this->dataDir,
            (int) $config->get('http_timeout', 20),
            (string) $config->get('user_agent'),
            (int) $config->get('max_index_bytes'),
            (bool) $config->get('allow_remote_fetch', true),
        );
        // 页面图片直接引用源站 URL，服务端不再代理抓取媒体（避免被恶意刷请求拖累源站）
        $this->media = new MediaCache(
            $this->dataDir . '/media',
            max(5, min(30, (int) $config->get('http_timeout', 20))),
            false,
            8 * 1024 * 1024,
            (string) $config->get('user_agent'),
            $this->mediaAllowedHosts(),
        );
    }

    /** @return list<string> 已配置源 URL 的 host[:port] 列表 */
    private function mediaAllowedHosts(): array
    {
        $hosts = [];
        foreach ($this->repos as $repo) {
            $parts = parse_url($repo['url']);
            if (is_array($parts) && !empty($parts['host'])) {
                $host = strtolower((string) $parts['host']);
                $hosts[] = $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
            }
        }
        return array_values(array_unique($hosts));
    }

    public static function boot(?Config $config = null, ?string $rootDir = null): self
    {
        $rootDir ??= dirname(__DIR__, 2);
        $config ??= Config::fromFile($rootDir . '/config/config.php');
        return new self($config, $rootDir);
    }

    public function rootDir(): string
    {
        return $this->rootDir;
    }

    /** 应用的绝对 URL 基础（用于生成链接、OpenSearch 等）。 */
    public function baseUrl(array $server): string
    {
        $https = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off')
            || strtolower((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $scheme = $https ? 'https' : 'http';
        $host = (string) ($server['HTTP_HOST'] ?? 'localhost');
        // 只保留合法主机（防 Host 头注入）
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?: 'localhost';
        return $scheme . '://' . $host;
    }

    /** 当前界面语言的 Android 标签集合。 */
    public function preferredLangs(?string $locale = null): array
    {
        return $this->i18n->androidTags($locale);
    }

    /** 读取 config/config.php 中的 repos 列表（唯一允许访问的源白名单）。 */
    private function loadConfiguredRepos(): void
    {
        $raw = $this->config->get('repos', []);
        if (!is_array($raw)) {
            $raw = [];
        }
        foreach ($raw as $key => $spec) {
            $id = trim((string) $key);
            if ($id === '') {
                continue;
            }
            if (is_string($spec)) {
                $url = $spec;
                $name = '';
                $desc = '';
                $fingerprint = '';
                $website = '';
                $badge = '';
            } elseif (is_array($spec)) {
                $url = (string) ($spec['url'] ?? '');
                $name = (string) ($spec['name'] ?? '');
                $desc = (string) ($spec['description'] ?? '');
                $fingerprint = (string) ($spec['fingerprint'] ?? '');
                $website = (string) ($spec['website'] ?? '');
                $badge = (string) ($spec['badge'] ?? '');
            } else {
                continue;
            }
            $normalized = RepoFetcher::normalizeInput($url);
            if ($normalized === '' || !preg_match('#^https?://#i', $normalized)) {
                continue;
            }
            $this->repos[$id] = [
                'id' => $id,
                'name' => $name,
                'description' => $desc,
                'url' => $normalized,
                'slug' => RepoFetcher::slugFor($normalized),
                'fingerprint' => preg_replace('/\s+/', '', $fingerprint) ?? '',
                'website' => trim($website),
                'badge' => trim($badge),
            ];
        }
        $default = trim((string) $this->config->get('default_repo', ''));
        if ($default !== '' && isset($this->repos[$default])) {
            $this->defaultRepoId = $default;
        } else {
            $first = array_key_first($this->repos);
            $this->defaultRepoId = $first !== null ? (string) $first : null;
        }
    }

    /** @return array<string,array{id:string,name:string,description:string,url:string,slug:string,fingerprint:string,website:string,badge:string}> */
    public function repos(): array
    {
        return $this->repos;
    }

    public function defaultRepoId(): ?string
    {
        return $this->defaultRepoId;
    }

    /**
     * 按源 ID、配置中的源地址或缓存 slug 查找已配置的源；空字符串返回默认源。
     *
     * @return array{id:string,name:string,description:string,url:string,slug:string,fingerprint:string,website:string,badge:string}|null
     */
    public function findRepo(string $identifier = ''): ?array
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return $this->defaultRepoId !== null ? ($this->repos[$this->defaultRepoId] ?? null) : null;
        }
        if (isset($this->repos[$identifier])) {
            return $this->repos[$identifier];
        }
        $normalized = RepoFetcher::normalizeInput($identifier);
        foreach ($this->repos as $repo) {
            if ($repo['url'] === $normalized || $repo['slug'] === $identifier) {
                return $repo;
            }
        }
        return null;
    }

    /**
     * 解析配置中的源（缓存优先）。空标识使用默认源；不在配置中的地址一律拒绝。
     *
     * @return array{info:RepoInfo, ref:IndexRef, from_cache:bool, repo:array<string,mixed>}
     */
    public function resolveRepo(string $identifier = ''): array
    {
        if ($this->repos === []) {
            throw new AppException('未配置 F-Droid 源', 503, '请在 config/repos.csv 中添加至少一个源地址');
        }
        $repo = $this->findRepo($identifier);
        if ($repo === null) {
            throw AppException::badRequest('未配置的源地址', '请从 config/repos.csv 中选择已配置的源');
        }
        $res = $this->fetcher->fetch(
            $repo['url'],
            (int) $this->config->get('index_ttl', 21600),
            false,
        );
        $this->currentRef = $res['ref'];
        return $res + ['repo' => $repo];
    }

    /** 输出安全转义 */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
