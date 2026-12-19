<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

/**
 * 不可变配置容器，支持 "a.b.c" 点路径读取，以及测试用 with() 覆盖。
 */
final class Config
{
    /** @param array<string,mixed> $items */
    public function __construct(private array $items) {}

    public static function fromFile(string $file): self
    {
        $data = require $file;
        if (!is_array($data)) {
            throw new \RuntimeException('配置文件必须返回数组: ' . $file);
        }
        // 源列表独立文件（不入 git）：优先 config/repos.csv（表格），兼容旧 config/repos.php。
        $dir = dirname($file);
        $repoData = null;
        if (is_file($dir . '/repos.csv')) {
            $repoData = self::parseReposCsv($dir . '/repos.csv');
        } elseif (is_file($dir . '/repos.php')) {
            $loaded = require $dir . '/repos.php';
            $repoData = is_array($loaded) ? $loaded : null;
        }
        if (is_array($repoData)) {
            foreach ($repoData as $key => $value) {
                $data[$key] = $value;
            }
        }
        return new self($data);
    }

    /**
     * 解析源列表 CSV（表头：id,name,url,description,fingerprint,website,badge,default）。
     * 支持 UTF-8 BOM、空行、# 注释行、标准 CSV 双引号转义。
     *
     * @return array{repos:array<string,array<string,string>>,default_repo?:string}
     */
    public static function parseReposCsv(string $file): array
    {
        $fh = @fopen($file, 'rb');
        if ($fh === false) {
            throw new \RuntimeException('无法读取源列表文件: ' . $file);
        }
        $header = null;
        $repos = [];
        $defaultId = null;
        $lineNo = 0;
        try {
            while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
                $lineNo++;
                if ($row === [null] || $row === []) {
                    continue;
                }
                $first = trim((string) ($row[0] ?? ''));
                if ($first === '' || str_starts_with($first, '#')) {
                    continue;
                }
                if ($header === null) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($row[0] ?? '')) ?? (string) ($row[0] ?? '');
                    $header = array_map(static fn($h): string => strtolower(trim((string) $h)), $row);
                    if (!in_array('id', $header, true) || !in_array('url', $header, true)) {
                        throw new \RuntimeException('源列表 CSV 表头必须包含 id 和 url: ' . $file);
                    }
                    continue;
                }
                $assoc = [];
                foreach ($header as $i => $col) {
                    if ($col !== '') {
                        $assoc[$col] = trim((string) ($row[$i] ?? ''));
                    }
                }
                $id = $assoc['id'] ?? '';
                $url = $assoc['url'] ?? '';
                if ($id === '' || $url === '') {
                    throw new \RuntimeException("源列表 CSV 第 {$lineNo} 行缺少 id 或 url: {$file}");
                }
                $repos[$id] = [
                    'id' => $id,
                    'name' => $assoc['name'] ?? '',
                    'description' => $assoc['description'] ?? '',
                    'url' => $url,
                    'fingerprint' => preg_replace('/\s+/', '', $assoc['fingerprint'] ?? '') ?? '',
                    'website' => $assoc['website'] ?? '',
                    'badge' => $assoc['badge'] ?? '',
                ];
                $isDefault = strtolower($assoc['default'] ?? '');
                if ($defaultId === null && in_array($isDefault, ['1', 'true', 'yes', 'y', 'default', '*'], true)) {
                    $defaultId = $id;
                }
            }
        } finally {
            fclose($fh);
        }
        $out = ['repos' => $repos];
        if ($defaultId !== null) {
            $out['default_repo'] = $defaultId;
        }
        return $out;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $cur = $this->items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($cur) || !array_key_exists($part, $cur)) {
                return $default;
            }
            $cur = $cur[$part];
        }
        return $cur;
    }

    /** @param array<string,mixed> $overrides */
    public function with(array $overrides): self
    {
        $merged = $this->items;
        foreach ($overrides as $k => $v) {
            if (is_array($v) && isset($merged[$k]) && is_array($merged[$k])) {
                $merged[$k] = array_replace_recursive($merged[$k], $v);
            } else {
                $merged[$k] = $v;
            }
        }
        return new self($merged);
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        return $this->items;
    }
}
