<?php

declare(strict_types=1);

/**
 * 引导文件：注册自动加载与错误处理。无 Composer 依赖。
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', getenv('APP_DEBUG') === '1');
}

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
date_default_timezone_set('UTC');

// 若系统安装了 gettext 且环境变量 LANG 为 C 等，gettext() 在 C locale 下依然听 LANGUAGE，
// 但为了 UTF-8 文本排序/大小写，这里强制设置 LC_CTYPE。
if (function_exists('setlocale')) {
    @setlocale(LC_CTYPE, 'C.UTF-8', 'C.utf8', 'en_US.UTF-8', '');
}

require_once __DIR__ . '/Autoloader.php';
\FdroidWeb\Autoloader::register();

set_exception_handler(static function (\Throwable $e): void {
    error_log('[fdroid-web] uncaught ' . $e::class . ': ' . $e->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo APP_DEBUG ? $e::class . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() : 'Internal Server Error';
});
