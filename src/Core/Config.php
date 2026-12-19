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
        // 源列表独立文件（不入 git），存在时覆盖 repos / default_repo 等源相关配置
        $reposFile = dirname($file) . '/repos.php';
        if (is_file($reposFile)) {
            $reposData = require $reposFile;
            if (is_array($reposData)) {
                foreach ($reposData as $key => $value) {
                    $data[$key] = $value;
                }
            }
        }
        return new self($data);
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
