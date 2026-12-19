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

    public function __construct(Config $config, private string $rootDir)
    {
        $this->config = $config;
        $this->dataDir = (string) $config->get('data_dir');
        Filesystem::ensureDir($this->dataDir);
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
        $this->media = new MediaCache($this->dataDir . '/media', 12, (bool) $config->get('allow_remote_fetch', true));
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

    /**
     * 解析一个源（缓存优先）。返回 [info, ref, from_cache]。
     *
     * @return array{info:RepoInfo, ref:IndexRef, from_cache:bool}
     */
    public function resolveRepo(string $url, bool $force = false): array
    {
        $res = $this->fetcher->fetch(
            $url,
            (int) $this->config->get('index_ttl', 21600),
            $force && (bool) $this->config->get('allow_force_refresh', true),
        );
        $this->currentRef = $res['ref'];
        return $res;
    }

    /** 输出安全转义 */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
