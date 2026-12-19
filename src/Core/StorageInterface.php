<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

use FdroidWeb\Repo\RepoFetcher;
use FdroidWeb\Repo\IndexRef;

/**
 * 处理源缓存数据的“持久化”抽象：
 *  - 默认 file：无需任何数据库，纯文件（缓存目录、索引、图标缓存）。
 *  - 可选的 sqlite/mysql/pgsql：仅用于收藏夹（服务端个人数据）等少量记录。
 *    仅在配置 storage != file 且 PHP 有对应 PDO 驱动时启用；否则自动降级为文件实现并提示。
 *
 * 之所以这样做：F-Droid 索引本身是静态 JSON，直接文件缓存最快、最省内存；
 * 用户明确要求“最好不要用数据库”，只有确实需要时才需要 DB。
 */
interface StorageInterface
{
    /** @return list<string> 当前生效的存储后端描述（如 ['file:catalog']） */
    public function describe(): array;

    /** 记录/读取键值（字符串），用于服务端少量持久化。 */
    public function get(string $key): ?string;
    public function set(string $key, string $value): void;
    public function delete(string $key): void;

    /** 收藏夹（示例业务，可按需扩展） */
    public function favorites(string $owner): array;
    public function addFavorite(string $owner, string $packageName): void;
    public function removeFavorite(string $owner, string $packageName): void;
}
