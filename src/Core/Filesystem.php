<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

use RuntimeException;

/**
 * 文件系统工具：原子写、递归删除、目录创建。
 */
final class Filesystem
{
    public static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建目录: ' . $dir);
        }
    }

    public static function atomicWrite(string $path, string $data): void
    {
        self::ensureDir(dirname($path));
        $tmp = $path . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $data, LOCK_EX) === false) {
            throw new RuntimeException('无法写入文件: ' . $path);
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('无法替换文件: ' . $path);
        }
    }

    public static function readJson(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    public static function writeJson(string $path, array $data): void
    {
        self::atomicWrite($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    public static function rmrf(string $path): void
    {
        if (!file_exists($path)) {
            return;
        }
        if (is_file($path) || is_link($path)) {
            @unlink($path);
            return;
        }
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            self::rmrf($path . '/' . $item);
        }
        @rmdir($path);
    }

    public static function slug(string $text): string
    {
        $slug = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $text) ?? '';
        $slug = trim($slug, '-');
        return $slug === '' ? 'repo' : substr($slug, 0, 80);
    }

    public static function humanSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        $units = ['KB', 'MB', 'GB', 'TB'];
        $value = $bytes / 1024;
        $i = 0;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }
        return ($value >= 10 ? number_format($value, 0) : number_format($value, 1)) . ' ' . $units[$i];
    }
}
