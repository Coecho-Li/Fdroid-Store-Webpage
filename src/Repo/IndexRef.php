<?php

declare(strict_types=1);

namespace FdroidWeb\Repo;

use FdroidWeb\Core\Filesystem;
use RuntimeException;

/**
 * 指向某个源缓存目录的索引引用，负责按需读取 packages / repo 元数据，并在内存中缓存。
 */
final class IndexRef
{
    /** @var array<string,mixed>|null */
    private ?array $data = null;
    private ?RepoInfo $info = null;

    public function __construct(public readonly string $dir, public readonly string $sourceUrl) {}

    public function indexPath(): string
    {
        return $this->dir . '/index.json';
    }

    public function dirSize(int $bytes): string
    {
        return Filesystem::humanSize($bytes);
    }

    /** 读取完整索引（数组）。 */
    public function data(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        $raw = @file_get_contents($this->indexPath());
        if ($raw === false) {
            throw new RuntimeException('索引文件不存在: ' . $this->indexPath());
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('索引文件损坏: ' . $this->indexPath());
        }
        return $this->data = $data;
    }

    /** 只解码 repo 段（大索引时避免全量内存）。 */
    public function repoInfo(): RepoInfo
    {
        if ($this->info !== null) {
            return $this->info;
        }
        $meta = Filesystem::readJson($this->dir . '/repo.json');
        if ($meta !== null) {
            return $this->info = RepoInfo::fromArray($meta);
        }
        $data = $this->data();
        $info = RepoFetcher::buildRepoInfo($data['repo'] ?? [], $this->sourceUrl, $this->sourceUrl, $this->sourceUrl . '/index-v2.json', '', (int) @filesize($this->indexPath()));
        $info->numPackages = isset($data['packages']) ? count($data['packages']) : 0;
        $info->fetchedAt = (int) @filemtime($this->indexPath());
        return $this->info = $info;
    }

    /** @return array<string,array{metadata:array<string,mixed>,versions:array<string,array<string,mixed>>}> */
    public function packages(): array
    {
        $data = $this->data();
        $pkgs = $data['packages'] ?? [];
        return is_array($pkgs) ? $pkgs : [];
    }

    /** @return array<string,array<string,mixed>>|null */
    public function package(string $packageName): ?array
    {
        $pkgs = $this->packages();
        $p = $pkgs[$packageName] ?? null;
        return is_array($p) ? $p : null;
    }
}
