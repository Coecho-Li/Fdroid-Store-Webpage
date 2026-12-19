<?php

declare(strict_types=1);

/**
 * 前端控制器（public/index.php）。
 * 用法：php -S 127.0.0.1:8080 -t public public/index.php
 */
// PHP 内置服务器：让已存在的静态文件（CSS/JS/SVG）直接由内置服务器返回
if (PHP_SAPI === 'cli-server') {
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/';
    $candidate = realpath(__DIR__ . rawurldecode($path));
    if ($candidate !== false && str_starts_with($candidate, __DIR__ . DIRECTORY_SEPARATOR) && is_file($candidate)) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

use FdroidWeb\Core\Kernel;
use FdroidWeb\Http\Request;

$kernel = Kernel::boot();
$kernel->handle(Request::fromGlobals())->send();
