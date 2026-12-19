#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * 源索引更新脚本（仅命令行执行，禁止通过 Web 访问）。
 *
 * 用法：
 *   php bin/update.php                 # 更新所有配置的源
 *   php bin/update.php tuna official   # 只更新指定源 ID
 *   sudo -u www-data php8.5 bin/update.php
 *
 * 建议用 crontab -u www-data -e 配置每小时运行：
 *   0 * * * * /usr/bin/php8.5 /srv/Fdroid-Store-Webpage/bin/update.php >> /srv/Fdroid-Store-Webpage/storage/logs/update.log 2>&1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

ini_set('memory_limit', '-1');
set_time_limit(0);

$root = dirname(__DIR__);
require $root . '/src/bootstrap.php';

use FdroidWeb\Core\App;
use FdroidWeb\Core\Config;
use FdroidWeb\Repo\Indexer;
use FdroidWeb\Repo\RepoFetcher;

$args = array_slice($argv, 1);
if ($args !== [] && in_array($args[0], ['-h', '--help'], true)) {
    fwrite(STDOUT, "用法: php bin/update.php [源ID ...]\n");
    fwrite(STDOUT, "不带参数时更新 config/config.php 中配置的全部源。\n");
    exit(0);
}

$configFile = getenv('FDROID_WEB_CONFIG') ?: ($root . '/config/config.php');
try {
    $config = Config::fromFile($configFile);
    $app = new App($config, $root);
} catch (\Throwable $e) {
    fwrite(STDERR, '[' . date('c') . '] 初始化失败: ' . $e->getMessage() . "\n");
    exit(1);
}

$repos = $app->repos();
if ($repos === []) {
    fwrite(STDERR, '[' . date('c') . "] 未配置 F-Droid 源，请检查 {$configFile} 的 repos\n");
    exit(1);
}

$ids = $args !== [] ? array_values(array_unique($args)) : array_keys($repos);
// CLI 更新器始终允许联网抓取，不依赖网页端的 allow_remote_fetch 配置。
$fetcher = new RepoFetcher(
    $app->dataDir,
    (int) $config->get('http_timeout', 20),
    (string) $config->get('user_agent', 'FdroidStoreWeb/1.0'),
    (int) $config->get('max_index_bytes', 256 * 1024 * 1024),
    true,
);

$exitCode = 0;
foreach ($ids as $id) {
    if (!isset($repos[$id])) {
        fwrite(STDERR, '[' . date('c') . "] 未知源 ID: {$id}\n");
        $exitCode = 1;
        continue;
    }
    $repo = $repos[$id];
    $started = microtime(true);
    fwrite(STDOUT, '[' . date('c') . "] 开始更新源 {$id} ({$repo['url']})\n");
    try {
        $res = $fetcher->fetch($repo['url'], 0, true);
        if (!empty($res['stale'])) {
            fwrite(STDERR, '[' . date('c') . "] 更新失败（已保留旧缓存）: {$id}\n");
            $exitCode = 1;
            unset($res);
            continue;
        }
        $catalog = Indexer::catalog($res['ref']);
        $elapsed = number_format(microtime(true) - $started, 2);
        fwrite(STDOUT, '[' . date('c') . "] 更新成功: {$id}，{$repo['url']}，共 " . count($catalog) . " 个包，用时 {$elapsed}s\n");
        unset($catalog, $res);
        if (function_exists('gc_collect_cycles')) {
            gc_collect_cycles();
        }
    } catch (\Throwable $e) {
        fwrite(STDERR, '[' . date('c') . "] 更新失败: {$id} - " . $e->getMessage() . "\n");
        $exitCode = 1;
    }
}

exit($exitCode);
