<?php

declare(strict_types=1);

namespace FdroidWeb\Http;

use FdroidWeb\Core\AppException;

/**
 * 极简 HTTP 客户端（curl 扩展；不可用时回退到 stream context）。
 */
final class HttpClient
{
    public function __construct(
        private int $timeout = 20,
        private string $userAgent = 'FdroidStoreWeb/1.0',
        private int $maxBytes = 268435456,
    ) {}

    public function withTimeout(int $timeout): self
    {
        $clone = clone $this;
        $clone->timeout = $timeout;
        return $clone;
    }

    /**
     * GET 一个资源。
     *
     * @param array{timeout?:int, max_bytes?:int, headers?:array<string,string>} $options
     * @return array{status:int, body:string, headers:array<string,string>, url:string, error:?string}
     */
    public function get(string $url, array $options = []): array
    {
        $url = self::validateUrl($url);
        if (function_exists('curl_init')) {
            return $this->getCurl($url, $options);
        }
        return $this->getStream($url, $options);
    }

    /** 静态校验：只允许 http/https 且带主机名。 */
    public static function validateUrl(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            throw new AppException('源地址格式无效', 400, '请输入形如 https://example.org/fdroid/repo 的地址');
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new AppException('仅支持 http/https 源地址', 400);
        }
        return $url;
    }

    private function getCurl(string $url, array $options): array
    {
        $timeout = (int) ($options['timeout'] ?? $this->timeout);
        $maxBytes = (int) ($options['max_bytes'] ?? $this->maxBytes);
        $ch = curl_init($url);
        $headers = ['Accept: application/json, */*;q=0.5'];
        foreach (($options['headers'] ?? []) as $k => $v) {
            $headers[] = $k . ': ' . $v;
        }
        $buffer = '';
        $overflow = false;
        $respHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => min(10, max(1, $timeout)),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_ENCODING => '', // 自动 gzip/deflate
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$buffer, &$overflow, $maxBytes): int {
                $buffer .= $chunk;
                if (strlen($buffer) > $maxBytes) {
                    $overflow = true;
                    return 0; // 中止
                }
                return strlen($chunk);
            },
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders): int {
                $pos = strpos($line, ':');
                if ($pos !== false) {
                    $respHeaders[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
                }
                return strlen($line);
            },
        ]);
        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = $errno !== 0 ? curl_error($ch) : null;
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $finalUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        if ($overflow) {
            return ['status' => $status, 'body' => '', 'headers' => $respHeaders, 'url' => $finalUrl, 'error' => '响应超出大小限制'];
        }
        if ($ok === false) {
            return ['status' => $status, 'body' => '', 'headers' => $respHeaders, 'url' => $finalUrl, 'error' => $error ?? '网络错误'];
        }
        return ['status' => $status, 'body' => $buffer, 'headers' => $respHeaders, 'url' => $finalUrl, 'error' => null];
    }

    private function getStream(string $url, array $options): array
    {
        $timeout = (int) ($options['timeout'] ?? $this->timeout);
        $maxBytes = (int) ($options['max_bytes'] ?? $this->maxBytes);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $timeout,
                'header' => "User-Agent: {$this->userAgent}\r\nAccept: application/json, */*;q=0.5\r\n",
                'follow_location' => 1,
                'max_redirects' => 5,
                'ignore_errors' => true,
            ],
            'ssl' => ['peer_name' => parse_url($url, PHP_URL_HOST) ?: '', 'verify_peer' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx, 0, $maxBytes);
        $headersRaw = function_exists('http_get_last_headers') ? (http_get_last_headers() ?? []) : ($http_response_header ?? []);
        $status = 0;
        $respHeaders = [];
        foreach ($headersRaw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
                $status = (int) $m[1];
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $respHeaders[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }
        if ($body === false) {
            return ['status' => $status, 'body' => '', 'headers' => $respHeaders, 'url' => $url, 'error' => '请求失败'];
        }
        return ['status' => $status, 'body' => $body, 'headers' => $respHeaders, 'url' => $url, 'error' => null];
    }

    /**
     * 并发 GET 多个 URL（curl_multi；stream 回退为串行）。
     *
     * @param list<string> $urls
     * @param array{timeout?:int, max_bytes?:int} $options
     * @return array<string,array{status:int, body:string, error:?string, headers:array<string,string>}>
     */
    public function getMany(array $urls, array $options = []): array
    {
        if (!function_exists('curl_multi_init')) {
            $out = [];
            foreach ($urls as $u) {
                $r = $this->getStream($u, $options);
                $out[$u] = ['status' => $r['status'], 'body' => $r['body'], 'error' => $r['error'], 'headers' => $r['headers']];
            }
            return $out;
        }
        $timeout = (int) ($options['timeout'] ?? $this->timeout);
        $maxBytes = (int) ($options['max_bytes'] ?? $this->maxBytes);
        $mh = curl_multi_init();
        $handles = [];
        $buffers = [];
        $metas = [];
        foreach ($urls as $u) {
            try {
                $u = self::validateUrl($u);
            } catch (AppException) {
                continue;
            }
            $buffers[$u] = '';
            $metas[$u] = ['status' => 0, 'error' => null, 'headers' => []];
            $ch = curl_init($u);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => min(10, max(1, $timeout)),
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => $this->userAgent,
                CURLOPT_ENCODING => '',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$buffers, &$metas, $u, $maxBytes): int {
                    $buffers[$u] .= $chunk;
                    if (strlen($buffers[$u]) > $maxBytes) {
                        $metas[$u]['error'] = '响应超出大小限制';
                        return 0;
                    }
                    return strlen($chunk);
                },
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$metas, $u): int {
                    $pos = strpos($line, ':');
                    if ($pos !== false) {
                        $metas[$u]['headers'][strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
                    }
                    return strlen($line);
                },
            ]);
            $handles[$u] = $ch;
            curl_multi_add_handle($mh, $ch);
        }
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.5);
            }
        } while ($running > 0 && $status === CURLM_OK);
        $out = [];
        foreach ($handles as $u => $ch) {
            $errno = curl_errno($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $out[$u] = [
                'status' => $status,
                'body' => $errno === 0 ? $buffers[$u] : '',
                'error' => $errno !== 0 ? ($metas[$u]['error'] ?? curl_error($ch)) : $metas[$u]['error'],
                'headers' => $metas[$u]['headers'],
            ];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $out;
    }
}
