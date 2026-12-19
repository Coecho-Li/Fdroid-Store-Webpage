<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

/**
 * 纯文件存储：键值存在 data/kv/ 下的 JSON 文件里（按 owner 分片）。
 */
final class FileStorage implements StorageInterface
{
    public function __construct(private string $dir) {}

    public function describe(): array
    {
        return ['file:kv:' . $this->dir];
    }

    private function path(string $key): string
    {
        return $this->dir . '/' . preg_replace('/[^a-zA-Z0-9._-]+/', '_', $key) . '.json';
    }

    public function get(string $key): ?string
    {
        $file = $this->path($key);
        if (!is_file($file)) {
            return null;
        }
        $data = Filesystem::readJson($file);
        return isset($data['v']) && is_string($data['v']) ? $data['v'] : null;
    }

    public function set(string $key, string $value): void
    {
        Filesystem::writeJson($this->path($key), ['v' => $value, 'at' => time()]);
    }

    public function delete(string $key): void
    {
        @unlink($this->path($key));
    }

    public function favorites(string $owner): array
    {
        $data = Filesystem::readJson($this->path('favorites_' . $owner));
        return array_values(array_filter((array) ($data['items'] ?? []), 'is_string'));
    }

    public function addFavorite(string $owner, string $packageName): void
    {
        $items = $this->favorites($owner);
        if (!in_array($packageName, $items, true)) {
            $items[] = $packageName;
        }
        Filesystem::writeJson($this->path('favorites_' . $owner), ['items' => $items]);
    }

    public function removeFavorite(string $owner, string $packageName): void
    {
        $items = array_values(array_diff($this->favorites($owner), [$packageName]));
        Filesystem::writeJson($this->path('favorites_' . $owner), ['items' => $items]);
    }
}
