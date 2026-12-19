<?php

declare(strict_types=1);

namespace FdroidWeb;

use RuntimeException;

/**
 * 极简 PSR-4 自动加载器（无 Composer 运行时依赖）。
 */
final class Autoloader
{
    /** @return array<string,string> 命名空间前缀 => 目录 */
    private static function prefixes(): array
    {
        return [
            'FdroidWeb\\' => __DIR__ . '/',
            'FdroidWebTests\\' => dirname(__DIR__) . '/tests/',
        ];
    }

    public static function register(): void
    {
        spl_autoload_register(static function (string $class): void {
            foreach (self::prefixes() as $prefix => $dir) {
                if (str_starts_with($class, $prefix)) {
                    $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
                    $file = $dir . $rel . '.php';
                    if (is_file($file)) {
                        require $file;
                        return;
                    }
                }
            }
        });
    }

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            throw new RuntimeException('无法加载文件: ' . $file);
        }
        require_once $file;
    }
}
