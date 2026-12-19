<?php

declare(strict_types=1);

namespace FdroidWeb\Http;

use FdroidWeb\Core\Config;
use FdroidWeb\Core\Filesystem;

/**
 * 图标/截图缓存代理：把远端源上的图标与截图下载到本地（磁盘缓存），
 * 并在输出前做内容检查（只允许图片）。离线/无权限时不阻塞页面。
 */
final class MediaCache
{
    public function __construct(
        private string $cacheDir,
        private int $timeout = 12,
        private bool $allowRemote = true,
        private int $maxBytes = 8 * 1024 * 1024,
        private ?string $userAgent = null,
        /** @var list<string> 允许代理抓取的 host[:port] 白名单；空数组表示不限制 */
        private array $allowedHosts = [],
    ) {}

    /**
     * 缓存键：基于完整 URL 的哈希，分两级目录避免单目录文件过多。
     *
     * @return array{path:string, mime:string}|null
     */
    public function get(string $url): ?array
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return null;
        }
        if ($this->allowedHosts !== []) {
            $parts = parse_url($url);
            $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
            if ($host === '') {
                return null;
            }
            $hostPort = $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
            if (!in_array($hostPort, $this->allowedHosts, true)) {
                return null;
            }
        }
        $key = hash('sha256', $url);
        $path = $this->cacheDir . '/' . substr($key, 0, 2) . '/' . $key;
        $meta = $path . '.meta.json';
        if (is_file($path) && is_file($meta)) {
            $m = Filesystem::readJson($meta);
            if ($m !== null && isset($m['mime'], $m['at'])) {
                // 30 天刷新一次（图标内容基本不变）
                if (time() - (int) $m['at'] < 30 * 86400 || !$this->allowRemote) {
                    return ['path' => $path, 'mime' => (string) $m['mime']];
                }
            }
        }
        if (!$this->allowRemote) {
            return null;
        }
        $http = new HttpClient($this->timeout, $this->userAgent ?? 'FdroidStoreWeb/1.0', $this->maxBytes);
        try {
            $url = HttpClient::validateUrl($url);
        } catch (\Throwable) {
            return null;
        }
        $resp = $http->get($url, ['timeout' => $this->timeout, 'max_bytes' => $this->maxBytes]);
        if ($resp['status'] !== 200 || $resp['error'] !== null || $resp['body'] === '') {
            return null;
        }
        $mime = self::sniff($resp['body']);
        if ($mime === null) {
            return null;
        }
        Filesystem::ensureDir(dirname($path));
        Filesystem::atomicWrite($path, $resp['body']);
        Filesystem::writeJson($meta, ['mime' => $mime, 'at' => time(), 'size' => strlen($resp['body'])]);
        return ['path' => $path, 'mime' => $mime];
    }

    /** 通过魔数识别图片类型（不信任远端 Content-Type）。 */
    public static function sniff(string $bytes): ?string
    {
        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return 'image/png';
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
            return 'image/gif';
        }
        if (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
        $head = ltrim(substr($bytes, 0, 256));
        if (str_starts_with($head, '<svg') || (str_starts_with($head, '<?xml') && str_contains(substr($bytes, 0, 2048), '<svg'))) {
            return 'image/svg+xml';
        }
        if (str_starts_with($bytes, 'BM')) {
            return 'image/bmp';
        }
        if (str_starts_with($bytes, "\x00\x00\x01\x00") || str_starts_with($bytes, "\x00\x00\x02\x00")) {
            return 'image/x-icon';
        }
        // AVIF/HEIC 等：ftyp box
        if (substr($bytes, 4, 4) === 'ftyp') {
            return 'image/avif';
        }
        return null;
    }

    public static function placeholderSvg(string $label = '?'): string
    {
        $ch = mb_strtoupper(mb_substr($label, 0, 1)) ?: '?';
        $safe = htmlspecialchars($ch, ENT_QUOTES | ENT_XML1, 'UTF-8');
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="#d7e5d0"/><text x="32" y="42" font-family="sans-serif" font-size="28" font-weight="600" text-anchor="middle" fill="#2f4a2a">' . $safe . '</text></svg>';
    }
}
