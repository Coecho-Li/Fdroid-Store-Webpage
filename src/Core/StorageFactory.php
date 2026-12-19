<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

use FdroidWeb\Repo\RepoFetcher;
use FdroidWeb\Repo\IndexRef;

final class StorageFactory
{
    /** 根据配置创建存储；任何 DB 驱动缺失时降级到文件存储（并在 describe() 里说明）。 */
    public static function create(Config $config, ?string $dataDir = null): StorageInterface
    {
        $dataDir ??= (string) $config->get('data_dir');
        $backend = strtolower((string) $config->get('storage', 'file'));
        $kvDir = $dataDir . '/kv';
        if ($backend === 'file' || $backend === '') {
            return new FileStorage($kvDir);
        }
        $dsn = (string) $config->get('storage_dsn', '');
        if ($dsn === '') {
            return new FileStorage($kvDir);
        }
        try {
            return new PdoStorage($dsn, $config->get('storage_user'), $config->get('storage_password'));
        } catch (\Throwable) {
            // 驱动缺失或连接失败：不阻断主流程
            return new FileStorage($kvDir);
        }
    }

    public static function hasDriver(string $backend): bool
    {
        static $drivers = null;
        if ($drivers === null) {
            $drivers = class_exists(\PDO::class) ? \PDO::getAvailableDrivers() : [];
        }
        return in_array($backend, $drivers, true);
    }
}
