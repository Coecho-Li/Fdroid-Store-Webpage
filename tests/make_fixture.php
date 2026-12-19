<?php

declare(strict_types=1);

/**
 * 测试用：把本地 fixture 目录打包成与 F-Droid 一致的 repo 结构（index-v2.json + entry.json）。
 * 由 tests/run.php 调用，也可独立运行：
 *   php tests/make_fixture.php <输出目录> <fixture名>
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';

use FdroidWeb\Core\Filesystem;

/**
 * 生成小型 index-v2.json fixture（覆盖：本地化 name/summary/description/icon/screenshots、
 * 抗特性、多渠道、多架构、权限、签名者、捐赠、whatsnew、缺失字段等）。
 */
function fixture_index(string $baseUrl): array
{
    $icon = static fn(string $slug, string $lang = 'en-US'): array => [
        $lang => ['name' => "/{$slug}/{$lang}/icon.png", 'sha256' => hash('sha256', $slug), 'size' => 1234],
    ];
    $phoneShots = static fn(string $slug, array $langs = ['en-US']): array => [
        'phone' => array_combine($langs, array_map(static fn($l, $i) => [[
            'name' => "/{$slug}/{$l}/phoneScreenshots/shot-{$i}.png", 'sha256' => hash('sha256', $slug . $l . $i), 'size' => 4321,
        ]], array_values($langs), array_keys(array_values($langs)))),
    ];
    $versions2 = static function (string $pkg, array $specs) use ($baseUrl): array {
        $out = [];
        foreach ($specs as $sp) {
            $sha = hash('sha256', $pkg . $sp['vc']);
            $out[$sha] = [
                'added' => $sp['added'] ?? 1700000000000,
                'file' => [
                    'name' => "/{$pkg}_{$sp['vc']}.apk",
                    'sha256' => $sha,
                    'size' => $sp['size'] ?? 1234567,
                ],
                'src' => ['name' => "/{$pkg}_{$sp['vc']}_src.tar.gz", 'sha256' => hash('sha256', $sha . 'src'), 'size' => 98765],
                'manifest' => [
                    'nativecode' => $sp['native'] ?? [],
                    'versionName' => $sp['vn'],
                    'versionCode' => $sp['vc'],
                    'usesSdk' => ['minSdkVersion' => $sp['min'] ?? 23, 'targetSdkVersion' => $sp['target'] ?? 34],
                    'signer' => ['sha256' => [$sp['signer'] ?? 'aa' . str_repeat('0', 62)]],
                    'usesPermission' => array_map(static fn($p) => ['name' => $p], $sp['perms'] ?? ['android.permission.INTERNET']),
                    'features' => $sp['features'] ?? [],
                ],
                'antiFeatures' => $sp['af'] ?? [],
                'whatsNew' => $sp['whatsNew'] ?? ['en-US' => 'Initial release.'],
                'releaseChannels' => $sp['channels'] ?? [],
            ];
        }
        return $out;
    };
    $packages = [];
    $packages['org.example.notes'] = [
        'metadata' => [
            'added' => 1700000000000,
            'lastUpdated' => 1706000000000,
            'categories' => ['Writing', 'Office'],
            'license' => 'GPL-3.0-or-later',
            'sourceCode' => 'https://code.example.org/notes',
            'issueTracker' => 'https://code.example.org/notes/issues',
            'changelog' => 'https://code.example.org/notes/CHANGELOG',
            'donate' => ['https://donate.example.org/notes'],
            'webSite' => 'https://notes.example.org',
            'authorName' => 'Example Authors',
            'authorEmail' => 'dev@example.org',
            'authorWebSite' => 'https://example.org/~authors',
            'name' => ['en-US' => 'Example Notes'],
            'summary' => ['en-US' => 'A small note taking app', 'zh-CN' => '小巧的笔记应用', 'de' => 'Notizen'],
            'description' => ['en-US' => 'Take **notes** with <b>bold</b> text and <script>alert(1)</script> sanitization.', 'zh-CN' => '支持 **Markdown** 与 <b>粗体</b> 的笔记应用。'],
            'icon' => $icon('org.example.notes'),
            'screenshots' => $phoneShots('org.example.notes', ['en-US', 'zh-CN']),
            'featureGraphic' => ['en-US' => ['name' => '/org.example.notes/en-US/featureGraphic.png', 'sha256' => hash('sha256', 'fg'), 'size' => 5555]],
            'preferredSigner' => 'aa' . str_repeat('0', 62),
        ],
        'versions' => $versions2('org.example.notes', [
            ['vn' => '2.0.0', 'vc' => 20000, 'size' => 2500000, 'added' => 1706000000000, 'native' => ['arm64-v8a', 'armeabi-v7a'], 'channels' => [], 'af' => ['NonFreeNet' => []], 'whatsNew' => ['en-US' => "New in 2.0:\n- faster\n- prettier", 'zh-CN' => "2.0 新功能：\n- 更快\n- 更美"], 'perms' => ['android.permission.INTERNET', 'android.permission.WRITE_EXTERNAL_STORAGE']],
            ['vn' => '1.9.0-beta', 'vc' => 19900, 'size' => 2400000, 'added' => 1705000000000, 'channels' => ['Beta'], 'whatsNew' => ['en-US' => 'Beta preview.']],
            ['vn' => '1.8.0', 'vc' => 18000, 'size' => 2300000, 'added' => 1703000000000, 'af' => ['Ads' => ['en-US' => 'Contains ads in old version.']]],
        ]),
    ];
    $packages['com.example.game'] = [
        'metadata' => [
            'added' => 1650000000000,
            'lastUpdated' => 1702000000000,
            'categories' => ['Games', 'Action Game'],
            'license' => 'MIT',
            'sourceCode' => 'https://code.example.org/game',
            'authorName' => 'Game Studio',
            'name' => ['en-US' => 'Example Action Game'],
            'summary' => ['en-US' => 'An action-packed game', 'zh-CN' => '一款动作游戏'],
            'description' => ['en-US' => 'Play the action game!'],
            'icon' => $icon('com.example.game'),
            'screenshots' => ['phone' => ['en-US' => [['name' => '/com.example.game/en-US/phoneScreenshots/1.png', 'sha256' => 'ab', 'size' => 10]]]],
        ],
        'versions' => $versions2('com.example.game', [
            ['vn' => '1.2.3', 'vc' => 10203, 'size' => 1500000, 'added' => 1702000000000, 'min' => 21, 'target' => 33,
             'af' => ['NonFreeNet' => [], 'Ads' => ['en-US' => 'Shows ads']], 'perms' => ['android.permission.INTERNET', 'android.permission.VIBRATE']],
        ]),
    ];
    $packages['de.example.simple'] = [
        'metadata' => [
            'added' => 1600000000000,
            'lastUpdated' => 1600000000000,
            'categories' => ['Office'],
            'license' => 'Apache-2.0',
            'name' => ['en-US' => 'Simple Tool', 'de' => 'Einfaches Werkzeug', 'zh-CN' => '简单工具'],
            'summary' => ['en-US' => 'Nothing fancy', 'de' => 'Nichts Besonderes', 'zh-CN' => '朴实无华的工具'],
            'description' => ['en-US' => 'A very simple tool for testing.'],
            'icon' => $icon('de.example.simple', 'de'),
        ],
        'versions' => $versions2('de.example.simple', [
            ['vn' => '0.1', 'vc' => 1, 'size' => 50000, 'added' => 1600000000000, 'af' => ['NonFreeNet' => []]],
        ]),
    ];
    $packages['org.example.clean'] = [
        'metadata' => [
            'added' => 1710000000000,
            'lastUpdated' => 1710000000000,
            'categories' => ['Internet'],
            'license' => 'Custom License',
            'name' => ['en-US' => 'Clean App'],
            'summary' => ['en-US' => 'No anti-features at all'],
            'description' => ['en-US' => 'A clean app without anti-features.'],
            'icon' => $icon('org.example.clean'),
        ],
        'versions' => $versions2('org.example.clean', [
            ['vn' => '3.1.4', 'vc' => 314, 'size' => 777777, 'added' => 1710000000000, 'af' => []],
        ]),
    ];
    // 本地化只存在于提示字段、缺 summary 的边界包
    $packages['org.example.minimal'] = [
        'metadata' => [
            'categories' => ['System'],
            'license' => 'GPL-2.0-only',
            'name' => ['en-US' => 'Minimal'],
            'description' => ['en-US' => 'Minimal metadata package.'],
        ],
        'versions' => $versions2('org.example.minimal', [
            ['vn' => '1.0', 'vc' => 1, 'size' => 10, 'added' => 1711000000000, 'af' => []],
        ]),
    ];

    return [
        'repo' => [
            'name' => ['en-US' => 'Example Test Repo', 'zh-CN' => '示例测试源'],
            'description' => ['en-US' => 'A tiny repository used for tests.', 'zh-CN' => '用于测试的小型仓库。'],
            'icon' => ['en-US' => ['name' => '/icons/icon.png', 'sha256' => 'ic', 'size' => 100]],
            'address' => $baseUrl,
            'mirrors' => [['url' => $baseUrl, 'isPrimary' => true], ['url' => 'http://mirror6.invalid/repo']],
            'webBaseUrl' => 'https://example.org/packages',
            'timestamp' => 1711000000000,
            'categories' => [
                'Writing' => ['name' => ['en-US' => 'Writing', 'zh-CN' => '写作'], 'icon' => []],
                'Office' => ['name' => ['en-US' => 'Office', 'zh-CN' => '办公'], 'icon' => []],
                'Games' => ['name' => ['en-US' => 'Games', 'zh-CN' => '游戏'], 'icon' => []],
                'Action Game' => ['name' => ['en-US' => 'Action Game', 'zh-CN' => '动作游戏'], 'icon' => []],
                'Internet' => ['name' => ['en-US' => 'Internet', 'zh-CN' => '网络'], 'icon' => []],
                'System' => ['name' => ['en-US' => 'System', 'zh-CN' => '系统'], 'icon' => []],
            ],
            'antiFeatures' => [
                'Ads' => ['name' => ['en-US' => 'Ads', 'zh-CN' => '广告'], 'description' => ['en-US' => 'This app contains advertising', 'zh-CN' => '此应用包含广告'], 'icon' => []],
                'NonFreeNet' => ['name' => ['en-US' => 'NonFreeNet', 'zh-CN' => '非自由网络'], 'description' => ['en-US' => 'Promotes or depends on a non-free network service', 'zh-CN' => '依赖非自由的网络服务'], 'icon' => []],
            ],
            'releaseChannels' => ['Beta' => ['name' => ['en-US' => 'Beta', 'zh-CN' => '测试版'], 'description' => ['en-US' => 'Beta versions', 'zh-CN' => '测试版本']]],
        ],
        'packages' => $packages,
    ];
}

/** 写出 index-v2.json + entry.json 到目录，返回 URL 基址。 */
function write_fixture_repo(string $dir, string $baseUrl): void
{
    Filesystem::ensureDir($dir);
    $index = fixture_index($baseUrl);
    $json = json_encode($index, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    file_put_contents($dir . '/index-v2.json', $json);
    file_put_contents($dir . '/entry.json', json_encode([
        'timestamp' => 1711000000000,
        'version' => 30000,
        'index' => ['name' => '/index-v2.json', 'sha256' => hash('sha256', $json), 'size' => strlen($json), 'numPackages' => count($index['packages'])],
        'diffs' => new stdClass(),
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $out = $argv[1] ?? (__DIR__ . '/output');
    $base = $argv[2] ?? 'http://127.0.0.1:8787/fakerepo';
    write_fixture_repo($out, $base);
    echo "fixture written to {$out}\n";
}
