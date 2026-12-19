<?php

declare(strict_types=1);

namespace FdroidWeb\Http;

use FdroidWeb\Core\App;
use FdroidWeb\Core\AppException;

/**
 * 请求对象（只读封装）。
 */
final class Request
{
    /** @param array<string,string> $headers */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $headers,
        public readonly array $cookies,
        public readonly string $body = '',
    ) {}

    /** 简化测试用构造 */
    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? rawurldecode($path) : '/';
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
        }
        return new self($method, $path === '' ? '/' : $path, $_GET, $headers, $_COOKIE, (string) file_get_contents('php://input'));
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        $v = $this->query[$key] ?? $default;
        if (is_string($v)) {
            return trim($v);
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        return $default;
    }

    public function wantsJson(): bool
    {
        $accept = $this->header('accept', '') ?? '';
        return str_contains($accept, 'application/json');
    }

    public function wantsHtml(): bool
    {
        $accept = $this->header('accept', '') ?? '';
        return str_contains($accept, 'text/html');
    }

    public function isHtmx(): bool
    {
        return $this->header('hx-request') === 'true';
    }
}

/**
 * 响应对象：HTML / JSON / 文件 / 重定向。
 */
final class Response
{
    /** @param array<string,string> $headers */
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = [],
    ) {}

    /** @param array<string,mixed> $data */
    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
        return new self($body ?? '{}', $status, ['Content-Type' => 'application/json; charset=utf-8'] + $headers);
    }

    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=utf-8'] + $headers);
    }

    public static function text(string $text, int $status = 200, string $type = 'text/plain; charset=utf-8', array $headers = []): self
    {
        return new self($text, $status, ['Content-Type' => $type] + $headers);
    }

    public static function redirect(string $to, int $status = 302, array $headers = []): self
    {
        return new self('', $status, ['Location' => $to] + $headers);
    }

    public static function notFound(string $message = 'Not Found'): self
    {
        return new self($message, 404, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = $value;
        return $clone;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $k => $v) {
                header($k . ': ' . $v);
            }
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: same-origin');
            header('X-Frame-Options: SAMEORIGIN');
        }
        echo $this->body;
    }
}
