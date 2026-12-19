<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

use RuntimeException;

/**
 * 应用异常：携带 HTTP 状态码与面向用户的错误信息（通过 Core\I18n 本地化）。
 */
class AppException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 500,
        public readonly ?string $suggestion = null,
        public readonly array $params = [],
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message = '页面不存在'): self
    {
        return new self($message, 404);
    }

    public static function badRequest(string $message, ?string $suggestion = null): self
    {
        return new self($message, 400, $suggestion);
    }
}
