<?php

declare(strict_types=1);

/**
 * 轻量测试运行器：php tests/run.php [filter]
 * 不依赖 PHPUnit，覆盖：i18n、索引解析、搜索筛选、HTTP 路由（含 fixture 服务器）、HTML 渲染、API、错误处理。
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once __DIR__ . '/make_fixture.php';

use FdroidWeb\Core\AppException;
use FdroidWeb\Core\Config;
use FdroidWeb\Core\Filesystem;
use FdroidWeb\Core\I18n;
use FdroidWeb\Core\Kernel;
use FdroidWeb\Core\MoWriter;
use FdroidWeb\Core\PoParser;
use FdroidWeb\Http\Request;
use FdroidWeb\Repo\CatalogQuery;
use FdroidWeb\Repo\Indexer;
use FdroidWeb\Repo\RepoFetcher;
use FdroidWeb\Repo\RepoInfo;

final class T
{
    public static int $pass = 0;
    public static int $fail = 0;
    public static array $fails = [];
    public static string $filter = '';

    public static function ok(bool $cond, string $msg): void
    {
        if ($cond) {
            self::$pass++;
        } else {
            self::$fail++;
            self::$fails[] = $msg;
            echo "  FAIL: {$msg}\n";
        }
    }

    public static function eq(mixed $actual, mixed $expected, string $msg): void
    {
        if ($actual === $expected) {
            self::$pass++;
        } else {
            self::$fail++;
            $a = is_scalar($actual) ? var_export($actual, true) : json_encode($actual, JSON_UNESCAPED_UNICODE);
            $e = is_scalar($expected) ? var_export($expected, true) : json_encode($expected, JSON_UNESCAPED_UNICODE);
            self::$fails[] = "{$msg}: expected {$e}, got {$a}";
            echo "  FAIL: {$msg}\n    expected: {$e}\n    actual:   {$a}\n";
        }
    }

    public static function contains(string $haystack, string $needle, string $msg): void
    {
        self::ok(str_contains($haystack, $needle), $msg . ' (missing: ' . mb_substr($needle, 0, 80) . ')');
    }

    public static function notContains(string $haystack, string $needle, string $msg): void
    {
        self::ok(!str_contains($haystack, $needle), $msg . ' (unexpected: ' . mb_substr($needle, 0, 80) . ')');
    }
}

function section(string $name): bool
{
    if (T::$filter !== '' && !str_contains(strtolower($name), strtolower(T::$filter))) {
        return false;
    }
    echo "== {$name}\n";
    return true;
}

$tmpRoot = sys_get_temp_dir() . '/fdroid-web-tests-' . getmypid();
Filesystem::rmrf($tmpRoot);
Filesystem::ensureDir($tmpRoot);
register_shutdown_function(static function () use ($tmpRoot): void {
    Filesystem::rmrf($tmpRoot);
});
$fixtureBase = 'http://127.0.0.1:8787/fakerepo';
$fixtureDir = __DIR__ . '/fixtures/fakerepo';
write_fixture_repo($fixtureDir, $fixtureBase);

T::$filter = (string) ($argv[1] ?? '');

// ---------------------------------------------------------------- i18n
if (section('i18n: po parser / mo writer / negotiation')) {
    $catalog = PoParser::parse(<<<'PO'
msgid ""
msgstr ""
"Language: xx\n"

#. comment
#: a.php:1
msgid "Hello"
msgstr "Hallo"

msgid "one"
msgid_plural "many"
msgstr[0] "eins"
msgstr[1] "viele"

#, fuzzy
msgid "Fuzzy one"
msgstr "Falsch"

msgctxt "menu"
msgid "Open"
msgstr "Öffnen"
PO);
    T::eq($catalog[0]['Hello'] ?? null, 'Hallo', 'po: simple msgid');
    T::eq($catalog[1]["one\0many"] ?? null, ['eins', 'viele'], 'po: plural forms');
    T::ok(!isset($catalog[0]['Fuzzy one']), 'po: fuzzy entries ignored');
    T::eq($catalog[0]["menu\x04Open"] ?? null, 'Öffnen', 'po: msgctxt');

    $mo = MoWriter::build($catalog);
    T::eq(substr($mo, 0, 4), "\xde\x12\x04\x95", 'mo: magic number');
    // 用 msgfmt 读取 .mo 验证（系统有 gettext 工具）
    $moFile = $tmpRoot . '/test.mo';
    file_put_contents($moFile, $mo);
    $outFile = $tmpRoot . '/test.po';
    exec('msgunfmt ' . escapeshellarg($moFile) . ' > ' . escapeshellarg($outFile) . ' 2>&1', $o, $code);
    T::eq($code, 0, 'mo: msgunfmt accepts generated .mo');
    $re = PoParser::parseFile($outFile);
    T::eq($re[0]['Hello'] ?? null, 'Hallo', 'mo: roundtrip msgid');
    // 用 Python gettext 真正加载验证 .mo 二进制格式
    $py = 'import gettext;t=gettext.GNUTranslations(open(' . var_export($moFile, true) . ',\'rb\'));print(t.gettext(\'Hello\'),t.ngettext(\'one\',\'many\',1),t.ngettext(\'one\',\'many\',5))';
    $out = trim((string) shell_exec('python3 -c ' . escapeshellarg($py) . ' 2>&1'));
    T::eq($out, 'Hallo eins viele', 'mo: python gettext loads compiled mo');

    $root = dirname(__DIR__);
    $i18n = new I18n($root . '/locales', $tmpRoot . '/i18n-cache', null, false);
    $locales = $i18n->availableLocales();
    T::ok(isset($locales['en'], $locales['zh_CN']), 'i18n: en + zh_CN discovered');
    T::eq($locales['zh_CN'], '简体中文', 'i18n: native name from po header');

    $n = $i18n->negotiate(['lang' => 'zh-CN'], [], null);
    T::eq($n['locale'], 'zh_CN', 'negotiate: ?lang=zh-CN maps to zh_CN');
    T::eq($n['from'], 'query', 'negotiate: query source');
    $n = $i18n->negotiate([], ['fd_lang' => 'zh_CN'], 'de-DE,de;q=0.9');
    T::eq($n['locale'], 'zh_CN', 'negotiate: cookie beats Accept-Language');
    $n = $i18n->negotiate([], [], 'fr-FR,fr;q=0.8,zh-CN;q=0.5');
    T::eq($n['locale'], 'zh_CN', 'negotiate: Accept-Language with q weights');
    $n = $i18n->negotiate([], [], 'xx-YY');
    T::eq($n['locale'], 'en', 'negotiate: fallback to default en');
    $n = $i18n->negotiate(['lang' => '../../etc/passwd'], [], null);
    T::eq($n['locale'], 'en', 'negotiate: invalid lang rejected');

    // 内存目录翻译（不依赖系统 locale）
    $i18n->setLocale('zh_CN');
    T::eq($i18n->t('下载 APK'), '下载 APK', 'zh_CN: translation resolves');
    T::eq($i18n->t('{count} 个应用', ['count' => '5']), '5 个应用', 'placeholder substituted in zh_CN');
    $i18n->setLocale('en');
    T::eq($i18n->t('下载 APK'), '下载 APK', 'en: source language identity');
    $i18n->setLocale('zh_CN');
    T::eq($i18n->t('不存在于词典中的字符串'), '不存在于词典中的字符串', 'zh_CN: unknown msgid falls back to msgid');
    T::eq($i18n->n('{count} 个源', '{count} 个源', 3), '3 个源', 'plural: zh_CN uses single form with params');
    $i18n->setLocale('en');
    T::eq($i18n->n('{count} 个源', '{count} 个源', 1), '1 个源', 'plural: en singular');
    T::eq($i18n->pluralIndex('ru', 22), 1, 'pluralIndex: ru 22 -> form 1');
    T::eq($i18n->pluralIndex('ru', 11), 2, 'pluralIndex: ru 11 -> form 2');

    // gettext 原生路径（本机有 gettext 扩展）
    $gt = new I18n($root . '/locales', $tmpRoot . '/i18n-gt', null, true);
    $gt->compileAll();
    T::ok(is_file($tmpRoot . '/i18n-gt/locale/zh_CN/LC_MESSAGES/fdroid-store-web.mo'), 'gettext: mo compiled');
    $gt->setLocale('zh_CN');
    T::eq($gt->t('不存在于词典中的字符串'), '不存在于词典中的字符串', 'gettext: miss falls back');
}

// ---------------------------------------------------------------- catalog & query
if (section('repo: buildCatalog / CatalogQuery')) {
    $index = fixture_index($fixtureBase);
    $refDir = $tmpRoot . '/repo1';
    Filesystem::ensureDir($refDir);
    copy(__DIR__ . '/fixtures/fakerepo/index-v2.json', $refDir . '/index.json');
    copy(__DIR__ . '/fixtures/fakerepo/entry.json', $refDir . '/entry.json');
    $ref = new \FdroidWeb\Repo\IndexRef($refDir, $fixtureBase);
    $info = $ref->repoInfo();
    T::eq($info->nameFor(['en-US', 'en']), 'Example Test Repo', 'repoInfo: english name');
    T::eq($info->nameFor(['zh-CN']), '示例测试源', 'repoInfo: localized name');
    T::eq($info->categoryName('Office', ['zh-CN']), '办公', 'repoInfo: category localized');
    T::eq($info->antiFeatureName('Ads', ['zh-CN']), '广告', 'repoInfo: antifeature localized');
    T::eq(count($info->mirrors), 2, 'repoInfo: mirrors');

    $catalog = Indexer::catalog($ref);
    T::eq(count($catalog), 5, 'catalog: 5 packages');
    $notes = $catalog['org.example.notes'];
    T::eq($notes['versionName'], '2.0.0', 'catalog: latest stable versionName');
    T::eq($notes['versionCode'], 20000, 'catalog: latest versionCode');
    T::eq($notes['antiFeatures'], ['NonFreeNet', 'Ads'], 'catalog: anti-features union over versions');
    T::eq($notes['channels'], [], 'catalog: stable has no channels');
    T::eq($notes['icon']['name'], '/org.example.notes/en-US/icon.png', 'catalog: icon picked');
    T::eq($catalog['org.example.clean']['antiFeatures'], [], 'catalog: clean app has no anti-features');
    T::eq($catalog['org.example.minimal']['summary'], '', 'catalog: missing summary tolerated');
    T::eq($catalog['de.example.simple']['name'], 'Simple Tool', 'catalog: default english name');
    T::ok(is_file($ref->dir . '/packages.idx.json'), 'catalog: index file written');

    // 搜索
    $r = CatalogQuery::run($catalog, ['q' => 'note']);
    T::ok(in_array('org.example.notes', array_column($r['items'], 'id'), true), 'query: q=note finds org.example.notes');
    T::eq($r['items'][0]['id'], 'org.example.notes', 'query: relevance puts name/id match first');
    $r = CatalogQuery::run($catalog, ['q' => 'zhongwen-no-match']);
    T::eq($r['total'], 0, 'query: unmatched term yields 0');
    $r = CatalogQuery::run($catalog, ['q' => '小巧']);
    T::ok(in_array('org.example.notes', array_column($r['items'], 'id'), true), 'query: q matches chinese summary text');

    // 分类
    $r = CatalogQuery::run($catalog, ['category' => 'Office']);
    T::eq(array_column($r['items'], 'id'), ['org.example.notes', 'de.example.simple'], 'query: category Office -> 2 (sorted by name relevance default)');
    // 反特性筛选
    $r = CatalogQuery::run($catalog, ['anti' => ['Ads']]);
    T::eq($r['total'], 2, 'query: anti Ads matches notes and game');
    $r = CatalogQuery::run($catalog, ['anti' => ['Ads', 'NonFreeNet'], 'anti_mode' => 'all']);
    T::eq(array_column($r['items'], 'id'), ['com.example.game', 'org.example.notes'], 'query: anti all -> both');
    $r = CatalogQuery::run($catalog, ['anti' => ['Ads'], 'anti_mode' => 'none']);
    T::eq($r['total'], 3, 'query: anti none excludes Ads apps');
    $r = CatalogQuery::run($catalog, ['anti_mode' => 'clean']);
    T::eq(array_column($r['items'], 'id'), ['org.example.clean', 'org.example.minimal'], 'query: clean mode -> no anti-feature apps (name order)');
    // 许可证
    $r = CatalogQuery::run($catalog, ['license' => 'MIT']);
    T::eq(array_column($r['items'], 'id'), ['com.example.game'], 'query: license MIT');
    $r = CatalogQuery::run($catalog, ['license' => 'GPL-3.0-or-later']);
    T::eq(array_column($r['items'], 'id'), ['org.example.notes'], 'query: license full id');
    $r = CatalogQuery::run($catalog, ['license' => 'other']);
    T::eq(array_column($r['items'], 'id'), ['org.example.clean'], 'query: license other');
    // 排序
    $r = CatalogQuery::run($catalog, ['sort' => 'name']);
    T::eq(array_column($r['items'], 'id'), ['org.example.clean', 'com.example.game', 'org.example.notes', 'org.example.minimal', 'de.example.simple'], 'query: sort name');
    $r = CatalogQuery::run($catalog, ['sort' => 'updated']);
    T::eq($r['items'][0]['id'], 'org.example.minimal', 'query: sort updated (equal ts -> name order)');
    $r = CatalogQuery::run($catalog, ['sort' => 'added']);
    T::eq($r['items'][0]['id'], 'org.example.clean', 'query: sort added');
    $r = CatalogQuery::run($catalog, ['sort' => 'size']);
    T::eq($r['items'][0]['id'], 'org.example.notes', 'query: sort size desc');
    $r = CatalogQuery::run($catalog, ['sort' => 'size_asc']);
    T::eq($r['items'][0]['id'], 'org.example.minimal', 'query: sort size asc');
    $r = CatalogQuery::run($catalog, ['sort' => 'version']);
    T::eq($r['items'][0]['id'], 'org.example.notes', 'query: sort version (versionCode desc)');
    $r = CatalogQuery::run($catalog, ['sort' => 'popular']);
    T::eq($r['sort'], 'popular', 'query: sort popular recognized');
    T::eq(count($r['items']), 5, 'query: sort popular returns all');
    // 分页
    $r = CatalogQuery::run($catalog, ['per_page' => 6, 'page' => 2]);
    T::eq(count($r['items']), 5, 'pagination: all 5 items fit on one page (per_page min 6)');
    T::eq($r['pages'], 1, 'pagination: pages=1');
    $r = CatalogQuery::run($catalog, ['per_page' => 6, 'page' => 1, 'sort' => 'name']);
    T::eq(array_column($r['items'], 'id')[0], 'org.example.clean', 'pagination: first item by name');
    $r = CatalogQuery::run($catalog, ['per_page' => 6, 'page' => 99]);
    T::eq($r['page'], 1, 'pagination: clamped to last page');
    // per_page 下限 6；用 6 条数据验证多页逻辑：单独构造
    $many = [];
    for ($i = 1; $i <= 14; $i++) {
        $many["pkg.app$i"] = ['id' => "pkg.app$i", 'name' => "App " . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'summary' => 's', 'description' => '', 'categories' => [], 'antiFeatures' => [], 'license' => 'MIT', 'updated' => $i, 'added' => $i, 'size' => $i, 'versionName' => '1.0', 'versionCode' => $i, 'channels' => [], 'icon' => null, 'localized_blob' => ''];
    }
    $r = CatalogQuery::run($many, ['per_page' => 6, 'page' => 2, 'sort' => 'name']);
    T::eq(array_column($r['items'], 'id'), ['pkg.app7', 'pkg.app8', 'pkg.app9', 'pkg.app10', 'pkg.app11', 'pkg.app12'], 'pagination: page 2 of 3');
    T::eq($r['pages'], 3, 'pagination: pages=3');
    $r = CatalogQuery::run($many, ['per_page' => 6, 'page' => 99]);
    T::eq($r['page'], 3, 'pagination: page clamped to last');
    // facets
    $f = CatalogQuery::facets($catalog, $info, ['en-US']);
    T::eq($f['total'], 5, 'facets: total');
    T::eq($f['withAnti'], 3, 'facets: withAnti');
    T::eq($f['categories']['Office']['count'], 2, 'facets: Office count 2');
    T::eq($f['antiFeatures']['Ads']['count'], 2, 'facets: Ads count 2');
    T::eq($f['antiFeatures']['NonFreeNet']['name'], 'NonFreeNet', 'facets: anti name');
    // suggest
    $s = CatalogQuery::suggest($catalog, 'exa', 3);
    T::ok(count($s) >= 2, 'suggest: returns matches');
    T::eq(CatalogQuery::suggest($catalog, '', 5), [], 'suggest: empty q -> none');
    // localizeMetadata
    $loc = Indexer::localizeMetadata($index['packages']['org.example.notes']['metadata'], ['zh-CN']);
    T::eq($loc['name'], 'Example Notes', 'localize: falls back to en name');
    T::eq($loc['summary'], '小巧的笔记应用', 'localize: zh-CN summary');
    T::eq($loc['lang'], 'en-US', 'localize: language reported for name fallback');
    $loc = Indexer::localizeMetadata($index['packages']['de.example.simple']['metadata'], ['de-DE']);
    T::eq($loc['name'], 'Einfaches Werkzeug', 'localize: de name');
    T::eq($loc['summary'], 'Nichts Besonderes', 'localize: de summary');
    // icon entry
    T::eq(Indexer::iconEntry(['de' => ['name' => '/x/de.png']], ['de-DE', 'en-US'])['name'], '/x/de.png', 'iconEntry: language prefix match');
    T::eq(Indexer::iconEntry([], ['en-US']), null, 'iconEntry: empty');
}

// ---------------------------------------------------------------- HTTP routing via fixture server + real repo
if (section('http: fixture server end-to-end')) {
    // 启动 php -S 提供 fixture 仓库静态文件
    $docroot = __DIR__ . '/fixtures';
    $cmd = sprintf('php -S 127.0.0.1:8787 -t %s > %s 2>&1 & echo $!', escapeshellarg($docroot), escapeshellarg($tmpRoot . '/fixture-server.log'));
    $pid = (int) trim((string) shell_exec($cmd));
    usleep(400000);
    register_shutdown_function(static function () use ($pid): void {
        if ($pid > 0) {
            exec('kill ' . $pid . ' 2>/dev/null');
        }
    });
    $up = @file_get_contents($fixtureBase . '/entry.json');
    T::ok(is_string($up) && str_contains($up, 'index-v2.json'), 'fixture server serves entry.json');

    $cfg = Config::fromFile(dirname(__DIR__) . '/config/config.php')->with([
        'data_dir' => $tmpRoot . '/app-data',
        'allow_remote_fetch' => true,
        'repos' => [
            'fixture' => [
                'name' => 'Fixture Test Repo',
                'url' => $fixtureBase,
                'fingerprint' => 'AABBCCDDEEFF00112233445566778899AABBCCDDEEFF00112233445566778899',
                'website' => 'https://example.org/fixture',
            ],
            'unreachable' => 'http://127.0.0.1:1/nope',
        ],
        'default_repo' => 'fixture',
    ]);
    $kernel = new Kernel($cfg, dirname(__DIR__));

    $get = static function (string $path, array $query = [], array $headers = [], array $cookies = []) use ($kernel): \FdroidWeb\Http\Response {
        return $kernel->handle(new Request('GET', $path, $query, $headers, $cookies));
    };

    // home redirects directly to default source
    $r = $get('/', [], ['accept' => 'text/html']);
    T::eq($r->status, 302, 'home: 302 to default source');
    T::contains((string) ($r->headers['Location'] ?? ''), '/source/fixture', 'home: redirect target');
    $rHead = $kernel->handle(new Request('HEAD', '/', [], ['accept' => 'text/html'], []));
    T::eq($rHead->status, 302, 'home: HEAD 302');
    T::eq($rHead->body, '', 'home: HEAD empty body');
    $rHead = $kernel->handle(new Request('HEAD', '/source', [], ['accept' => 'text/html'], []));
    T::eq($rHead->status, 200, 'source: HEAD 200');
    $r = $get('/source', [], ['accept' => 'text/html']);
    T::eq($r->status, 200, 'source: default 200');
    T::contains($r->body, 'id="source-select"', 'source: topbar source switcher present for multiple repos');
    T::contains($r->body, 'class="repo-topbar"', 'source: topbar repo identity present');
    T::contains($r->body, 'data-sync-state="ok"', 'source: topbar sync state success');
    T::contains($r->body, 'sync-ok', 'source: topbar green success class');
    T::contains($r->body, 'icon-tabler-refresh', 'source: topbar refresh svg');
    T::notContains($r->body, 'id="repo-url"', 'source: no arbitrary URL input');
    T::contains($r->body, 'lang-select', 'source: language selector');
    T::contains($r->body, 'zh_CN', 'source: zh_CN option listed');
    T::ok((bool) preg_match('#<footer.*id="lang-select".*</footer>#s', $r->body), 'footer: language selector moved to footer');
    T::notContains($r->body, '翻译由 Weblate 社区维护', 'footer: old footer content removed');

    // /source downloads fixture, verifies sha256, builds catalog
    $start = microtime(true);
    $r = $get('/source', ['url' => $fixtureBase], ['accept' => 'text/html']);
    T::eq($r->status, 200, 'repo: 200 (got ' . $r->status . ' ' . substr(strip_tags($r->body), 0, 200) . ')');
    T::contains($r->body, 'Example Test Repo', 'repo: repo name rendered');
    T::contains($r->body, 'value="popular" selected', 'repo: default sort popular selected');
    T::notContains($r->body, 'refresh=1', 'repo: no manual refresh link');
    T::contains($r->body, 'fdroidrepos://127.0.0.1:8787/fakerepo?fingerprint=AABBCC', 'repo: F-Droid client deep link');
    T::contains($r->body, '/import/fixture', 'repo: quick import link displayed');
    T::contains($r->body, 'https://example.org/fixture', 'repo: official website link');
    T::contains($r->body, 'class="repo-showcase panel"', 'repo: showcase hero rendered');
    T::notContains($r->body, '/media?', 'repo: no media proxy links');
    T::notContains($r->body, '&amp;amp;', 'repo: no double-escaped query strings');
    T::contains($r->body, 'Example Notes', 'repo: app name rendered');
    T::contains($r->body, '共 5 个应用', 'repo: count rendered');
    T::contains($r->body, 'org.example.notes', 'repo: app id rendered');
    T::contains($r->body, $fixtureBase . '/org.example.notes/en-US/icon.png', 'repo: icon points directly to source URL');
    T::notContains($r->body, '/media?src=', 'repo: no media proxy URLs in page');
    T::ok(is_file($tmpRoot . '/app-data/repos/' . RepoFetcher::slugFor($fixtureBase) . '/index.json'), 'repo: index cached on disk');
    // 单源时顶栏隐藏源下拉菜单
    $singleCfg = new Config(array_replace(Config::fromFile(dirname(__DIR__) . '/config/config.php')->all(), [
        'data_dir' => $tmpRoot . '/app-data',
        'allow_remote_fetch' => true,
        'repos' => ['fixture' => ['name' => 'Fixture Test Repo', 'url' => $fixtureBase]],
        'default_repo' => 'fixture',
    ]));
    $singleKernel = new Kernel($singleCfg, dirname(__DIR__));
    $rSingle = $singleKernel->handle(new Request('GET', '/source', [], ['accept' => 'text/html'], []));
    T::eq($rSingle->status, 200, 'source: single repo 200');
    T::notContains($rSingle->body, 'id="source-select"', 'source: source switcher hidden when only one repo');

    // 快速导入链接：网页链接 302 到 F-Droid 客户端 deep link
    $rImport = $get('/import/fixture');
    T::eq($rImport->status, 302, 'import: path route 302 to F-Droid client scheme');
    T::eq($rImport->headers['Location'] ?? '', 'fdroidrepos://127.0.0.1:8787/fakerepo?fingerprint=AABBCCDDEEFF00112233445566778899AABBCCDDEEFF00112233445566778899', 'import: deep link with fingerprint');
    $rImportSingle = $singleKernel->handle(new Request('GET', '/import', [], ['accept' => 'text/html'], []));
    T::eq($rImportSingle->status, 302, 'import: default source works');
    T::contains($rImportSingle->headers['Location'] ?? '', 'fdroidrepos://127.0.0.1:8787/fakerepo', 'import: default deep link');
    $rImportBad = $get('/import/not-configured');
    T::eq($rImportBad->status, 400, 'import: unknown source rejected');
    T::ok(($r2 = $get('/source', ['url' => $fixtureBase]))->status === 200 && str_contains($r2->body, 'badge-cache'), 'repo: second load from cache');
    $took = microtime(true) - $start;
    T::ok($took < 5, 'repo: fast enough (' . round($took, 2) . 's)');

    // CLI 更新脚本（仅命令行运行）端到端验证
    $cliData = $tmpRoot . '/app-data-cli';
    $cliCfgFile = $tmpRoot . '/cli-config.php';
    file_put_contents($cliCfgFile, "<?php return " . var_export([
        'data_dir' => $cliData,
        'repos' => ['fixture' => ['name' => 'Fixture', 'url' => $fixtureBase]],
        'default_repo' => 'fixture',
        'allow_remote_fetch' => false,
        'index_ttl' => 21600,
        'http_timeout' => 10,
        'user_agent' => 'FdroidStoreWeb-Test',
        'max_index_bytes' => 268435456,
        'storage' => 'file',
    ], true) . ";\n");
    $cliOut = [];
    $cliCode = 0;
    exec('FDROID_WEB_CONFIG=' . escapeshellarg($cliCfgFile) . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/update.php') . ' fixture 2>&1', $cliOut, $cliCode);
    T::eq($cliCode, 0, 'cli update: exit 0 (' . implode(' | ', $cliOut) . ')');
    $cliSlug = RepoFetcher::slugFor($fixtureBase);
    T::ok(is_file($cliData . '/repos/' . $cliSlug . '/index.json'), 'cli update: index cached');
    T::ok(is_file($cliData . '/repos/' . $cliSlug . '/packages.idx.json'), 'cli update: catalog built');
    T::ok(is_file($cliData . '/repos/' . $cliSlug . '/sync.json'), 'cli update: sync state written');

    // search/filter via page
    $r = $get('/source', ['url' => $fixtureBase, 'q' => 'note']);
    T::contains($r->body, '找到 1 个与“note”匹配的应用', 'repo: search q=note shows 1 result');
    $r = $get('/source', ['url' => $fixtureBase, 'category' => 'Games']);
    T::contains($r->body, '共 1 个应用', 'repo: category filter count');
    T::contains($r->body, 'Example Action Game', 'repo: category filter result');
    $r = $get('/source', ['url' => $fixtureBase, 'anti_mode' => 'clean']);
    T::contains($r->body, '共 2 个应用', 'repo: clean mode count 2');
    T::notContains($r->body, 'Example Action Game', 'repo: clean mode excludes Ads app');
    $r = $get('/source', ['url' => $fixtureBase, 'sort' => 'name', 'per_page' => 2, 'page' => 2]);
    T::contains($r->body, 'class="pagination"', 'repo: pagination rendered');
    T::contains($r->body, 'page=3', 'repo: pagination links pages');

    // locale switch via query & cookie
    $r = $get('/source', ['url' => $fixtureBase, 'lang' => 'zh-CN'], ['accept' => 'text/html']);
    T::eq($r->status, 200, 'repo zh: 200');
    T::contains($r->body, '<html lang="zh-CN">', 'repo zh: html lang');
    T::contains($r->body, '示例测试源', 'repo zh: localized repo name');
    T::contains($r->body, '用于测试的小型仓库。', 'repo zh: localized repo desc');
    T::contains($r->body, '办公', 'repo zh: localized category');
    T::contains($r->body, '广告', 'repo zh: localized anti-feature');
    T::ok(isset($r->headers['Set-Cookie']) && str_contains($r->headers['Set-Cookie'], 'fd_lang=zh_CN'), 'repo zh: cookie set');
    // cookie-driven without query
    $r = $get('/source', ['url' => $fixtureBase], ['accept' => 'text/html'], ['fd_lang' => 'zh_CN']);
    T::contains($r->body, '<html lang="zh-CN">', 'repo zh cookie: html lang');
    // Accept-Language driven
    $r = $get('/source', [], ['accept' => 'text/html', 'accept-language' => 'zh-CN,zh;q=0.9,en;q=0.5']);
    T::contains($r->body, '<html lang="zh-CN">', 'source zh: via Accept-Language');
    T::contains($r->body, '复制源地址', 'source zh: translated button');
    // app grid localized (zh item name/summary from repo? catalog default en; list name stays en because summary zh only affects summary via localized_ getter)
    // app detail: zh summary
    $r = $get('/source/app', ['url' => $fixtureBase, 'id' => 'org.example.notes', 'lang' => 'zh-CN']);
    T::eq($r->status, 200, 'app zh: 200');
    T::contains($r->body, '小巧的笔记应用', 'app zh: localized summary');
    T::contains($r->body, '支持 <strong>Markdown</strong> 与 <b>粗体</b> 的笔记应用。', 'app zh: localized description with markdown bold + whitelisted tag');
    T::contains($r->body, 'v2.0.0', 'app: latest version shown');
    T::contains($r->body, '下载 APK', 'app zh: download button translated');
    T::contains($r->body, 'market://details?id=org.example.notes', 'app: F-Droid package deep link present');
    T::contains($r->body, 'https://example.org/packages/org.example.notes', 'app: F-Droid webBaseUrl link present');
    // F-Droid 按钮必须在下载按钮左侧
    T::ok(strpos($r->body, 'market://details?id=org.example.notes') < strpos($r->body, '下载 APK'), 'app: F-Droid button before download button');
    // F-Droid webBaseUrl 兼容路径
    $rWeb = $get('/packages/org.example.notes');
    T::eq($rWeb->status, 200, 'packages alias: 200');
    T::contains($rWeb->body, 'Example Notes', 'packages alias: app name');
    $rWeb = $get('/packages/org.example.notes/');
    T::eq($rWeb->status, 200, 'packages alias trailing slash: 200');
    $rWeb = $get('/packages/no.such.package');
    T::eq($rWeb->status, 404, 'packages alias missing package: 404');
    $rWeb = $get('/packages/org.example.notes', ['repo' => 'fixture']);
    T::eq($rWeb->status, 200, 'packages alias explicit repo query: 200');
    $rWeb = $get('/source/fixture/packages/org.example.notes');
    T::eq($rWeb->status, 200, 'packages alias under source path: 200');
    // 多源：默认源没有缓存/没有该包时，从其他已缓存源中找到
    $multiCfg = new Config(array_replace(Config::fromFile(dirname(__DIR__) . '/config/config.php')->all(), [
        'data_dir' => $tmpRoot . '/app-data',
        'allow_remote_fetch' => false,
        'repos' => [
            'empty-default' => ['name' => 'Empty', 'url' => 'http://127.0.0.1:1/empty'],
            'fixture' => ['name' => 'Fixture', 'url' => $fixtureBase],
        ],
        'default_repo' => 'empty-default',
    ]));
    $multiKernel = new Kernel($multiCfg, dirname(__DIR__));
    $rMulti = $multiKernel->handle(new Request('GET', '/packages/org.example.notes', [], ['accept' => 'text/html'], []));
    T::eq($rMulti->status, 200, 'packages alias multi-source fallback: 200');
    T::contains($rMulti->body, 'Example Notes', 'packages alias multi-source fallback: app rendered');
    T::contains($r->body, $fixtureBase . '/org.example.notes_20000.apk', 'app: APK link');
    T::contains($r->body, 'android.permission.WRITE_EXTERNAL_STORAGE', 'app: permissions listed');
    T::contains($r->body, '测试版', 'app zh: release channel localized');
    T::contains($r->body, '非自由网络', 'app zh: anti-feature localized');
    T::contains($r->body, '2.0 新功能', 'app zh: whatsnew localized');
    T::contains($r->body, 'arm64-v8a', 'app: native code');
    T::notContains($r->body, '<script>alert(1)</script>', 'app zh: no raw script in description');
    // english detail
    $r = $get('/source/app', ['url' => $fixtureBase, 'id' => 'org.example.notes', 'lang' => 'en']);
    T::contains($r->body, 'A small note taking app', 'app en: summary');
    T::contains($r->body, 'Take <strong>notes</strong> with <b>bold</b> text', 'app en: description markdown');
    T::notContains($r->body, '<script>alert(1)</script>', 'app en: raw script not allowed');
    T::contains($r->body, '&lt;script&gt;alert(1)&lt;/script&gt;', 'app en: script shown escaped');
    T::contains($r->body, 'Beta', 'app en: channel name');
    T::contains($r->body, 'This app contains advertising', 'app en: anti-feature desc');
    T::contains($r->body, 'https://code.example.org/notes', 'app: source link');
    T::contains($r->body, 'https://notes.example.org', 'app: website link');
    T::contains($r->body, 'https://donate.example.org/notes', 'app: donate link');
    T::contains($r->body, 'dev@example.org', 'app: author email');
    T::contains($r->body, 'GPL-3.0-or-later', 'app: license shown');
    T::contains($r->body, 'Example Authors', 'app: author name');
    T::contains($r->body, 'aa' . str_repeat('0', 62), 'app: signer hash shown');

    // app detail via per-source path
    $r = $get('/source/fixture/app/org.example.notes', ['lang' => 'zh-CN']);
    T::eq($r->status, 200, 'app path route: 200');
    T::contains($r->body, '小巧的笔记应用', 'app path route: localized summary');
    T::contains($r->body, '/source/fixture/app/org.example.notes', 'app path route: self path');
    // app detail: unknown package -> 404 page
    $r = $get('/source/app', ['url' => $fixtureBase, 'id' => 'no.such.app'], ['accept' => 'text/html']);
    T::eq($r->status, 404, 'app 404: status');
    T::contains($r->body, '应用不存在', 'app 404: message');
    // 配置的源：按 repo ID 访问
    $r = $get('/source/fixture', [], ['accept' => 'text/html']);
    T::eq($r->status, 200, 'repo path route by configured id: 200');
    T::contains($r->body, '/source/fixture', 'repo: internal links use source path');
    $r = $get('/source', ['repo' => 'fixture'], ['accept' => 'text/html']);
    T::eq($r->status, 200, 'repo query alias still works: 200');
    $r = $get('/repo', [], ['accept' => 'text/html']);
    T::eq($r->status, 404, 'repo: /repo path reserved for mirror, not routed');
    $r = $get('/source', [], ['accept' => 'text/html']);
    T::eq($r->status, 200, 'repo no param uses default configured source: 200');
    T::contains($r->body, 'Example Notes', 'repo no param default content');
    // 未配置的源 ID / 任意地址 -> 400
    $r = $get('/source', ['repo' => 'not-configured'], ['accept' => 'text/html']);
    T::eq($r->status, 400, 'repo unknown id: 400');
    T::contains($r->body, '未配置的源地址', 'repo unknown id: message');
    $r = $get('/source', ['url' => 'ftp://example.org/repo'], ['accept' => 'text/html']);
    T::eq($r->status, 400, 'repo unconfigured url: 400');
    // 已配置但不可达的源 -> 502 with suggestion
    $r = $get('/source', ['repo' => 'unreachable'], ['accept' => 'text/html']);
    T::ok(in_array($r->status, [502], true), 'repo unreachable: 502 (got ' . $r->status . ')');
    T::contains($r->body, 'error-page', 'repo unreachable: error page rendered');
    T::notContains($r->body, '强制刷新重试', 'repo unreachable: no force refresh retry button');
    // 404 unknown path
    $r = $get('/definitely-not-here', [], ['accept' => 'text/html']);
    T::eq($r->status, 404, 'unknown path: 404');
    T::contains($r->body, '页面不存在', 'unknown path: localized message');

    // ---------------- JSON API ----------------
    $api = static function (string $path, array $query = []) use ($get): array {
        $r = $get($path, $query, ['accept' => 'application/json']);
        $data = json_decode($r->body, true);
        return [$r->status, is_array($data) ? $data : [], $r];
    };
    [$st, $d] = $api('/api/repo', ['url' => $fixtureBase]);
    T::eq($st, 200, 'api repo: 200');
    T::eq($d['repo']['name'], 'Example Test Repo', 'api repo: name');
    T::eq($d['repo']['num_packages'], 5, 'api repo: num_packages');
    T::eq($d['facets']['total'], 5, 'api repo: facets total');
    T::ok(!empty($d['repo']['index_sha256']), 'api repo: index sha256');
    [$st, $d] = $api('/api/repo', ['url' => $fixtureBase, 'lang' => 'zh-CN']);
    T::eq($d['repo']['name'], '示例测试源', 'api repo zh: name');
    [$st, $d] = $api('/api/packages', ['url' => $fixtureBase, 'q' => 'game']);
    T::eq($st, 200, 'api packages: 200');
    T::eq($d['total'], 1, 'api packages q=game: 1');
    T::eq($d['items'][0]['id'], 'com.example.game', 'api packages: item id');
    T::eq($d['items'][0]['name'], 'Example Action Game', 'api packages: item name');
    T::eq($d['items'][0]['antiFeatures'], ['NonFreeNet', 'Ads'], 'api packages: item antiFeatures');
    [$st, $d] = $api('/api/packages', ['url' => $fixtureBase, 'lang' => 'zh-CN', 'q' => '小巧']);
    T::eq($d['total'], 1, 'api packages zh: search chinese summary');
    T::eq($d['items'][0]['name'], 'Example Notes', 'api packages zh: name (no zh name in index)');
    T::eq($d['items'][0]['summary'], '小巧的笔记应用', 'api packages zh: summary localized');
    [$st, $d] = $api('/api/package', ['url' => $fixtureBase, 'id' => 'com.example.game']);
    T::eq($st, 200, 'api package: 200');
    T::eq($d['name'], 'Example Action Game', 'api package: name');
    T::eq($d['icon'], $fixtureBase . '/com.example.game/en-US/icon.png', 'api package: icon url');
    T::eq($d['versions'][0]['versionName'], '1.2.3', 'api package: version');
    T::eq($d['versions'][0]['apk_url'], $fixtureBase . '/com.example.game_10203.apk', 'api package: apk url');
    T::eq($d['versions'][0]['manifest']['usesSdk']['minSdkVersion'], 21, 'api package: manifest');
    T::eq($d['license'], 'MIT', 'api package: license');
    T::eq($d['categories'], ['Games', 'Action Game'], 'api package: categories');
    T::eq($d['sourceCode'], 'https://code.example.org/game', 'api package: sourceCode');
    [$st, $d] = $api('/api/package', ['url' => $fixtureBase, 'id' => 'nope']);
    T::eq($st, 404, 'api package missing: 404');
    T::ok(isset($d['error']['code']) && $d['error']['code'] === 404, 'api package missing: json error shape');
    [$st, $d] = $api('/api/search', ['url' => $fixtureBase, 'q' => 'exam', 'limit' => 2]);
    T::eq($st, 200, 'api search: 200');
    T::ok(count($d['items']) <= 2 && count($d['items']) >= 1, 'api search: limit respected');
    [$st, $d] = $api('/api/suggest', ['url' => $fixtureBase, 'q' => 'exam']);
    T::eq($st, 200, 'api suggest alias: 200');
    [$st, $d] = $api('/api/packages');
    T::eq($st, 200, 'api packages default configured source: 200');
    T::eq($d['total'], 5, 'api packages default: 5 packages');
    [$st, $d] = $api('/api/packages', ['repo' => 'not-configured']);
    T::eq($st, 400, 'api packages unknown repo: 400 json');
    T::ok(isset($d['error']['message']), 'api error: json message');
    [$st, $d] = $api('/api/meta');
    T::eq($st, 200, 'api meta: 200');
    T::ok(in_array('zh_CN', $d['locales'], true) && in_array('en', $d['locales'], true), 'api meta: locales');
    // favorites persistence (file storage)
    [$st, $d] = $api('/api/favorites', ['owner' => 'tester']);
    T::eq($d['items'], [], 'favorites: initially empty');
    [$st, $d] = $api('/api/favorites', ['owner' => 'tester', 'package' => 'org.example.notes']);
    T::eq($st, 405, 'favorites POST via GET: 405/404');
    $post = static function (string $method, string $path, array $query = []) use ($kernel): array {
        $r = $kernel->handle(new Request($method, $path, $query, ['accept' => 'application/json'], []));
        return [$r->status, json_decode($r->body, true) ?: []];
    };
    [$st, $d] = $post('POST', '/api/favorites', ['owner' => 'tester', 'package' => 'org.example.notes']);
    T::eq($st, 200, 'favorites add: 200');
    T::eq($d['items'], ['org.example.notes'], 'favorites add: item present');
    [$st, $d] = $post('DELETE', '/api/favorites', ['owner' => 'tester', 'package' => 'org.example.notes']);
    T::eq($d['items'], [], 'favorites remove: empty again');

    // ---------------- media proxy removed ----------------
    $r = $get('/media', ['src' => $fixtureBase . '/org.example.notes/en-US/icon.png']);
    T::eq($r->status, 404, 'media proxy endpoint disabled: 404');
}

// ---------------------------------------------------------------- fixture server: sha mismatch
if (section('http: integrity failure')) {
    // 服务一个 entry.json 校验和错误的目录：应报 502 而不是悄悄接受
    $badDir = $tmpRoot . '/badrepo';
    Filesystem::ensureDir($badDir);
    copy(__DIR__ . '/fixtures/fakerepo/index-v2.json', $badDir . '/index-v2.json');
    copy(__DIR__ . '/fixtures/fakerepo/entry.json', $badDir . '/entry.json');
    $entry = json_decode((string) file_get_contents($badDir . '/entry.json'), true);
    $entry['index']['sha256'] = str_repeat('0', 64);
    file_put_contents($badDir . '/entry.json', json_encode($entry));
    $cmd = sprintf('php -S 127.0.0.1:8788 -t %s > %s 2>&1 & echo $!', escapeshellarg($badDir), escapeshellarg($tmpRoot . '/bad-server.log'));
    $pid = (int) trim((string) shell_exec($cmd));
    usleep(400000);
    try {
        $cfg = Config::fromFile(dirname(__DIR__) . '/config/config.php')->with([
            'data_dir' => $tmpRoot . '/app-data-bad',
            'allow_remote_fetch' => true,
            'repos' => ['bad' => 'http://127.0.0.1:8788'],
            'default_repo' => 'bad',
        ]);
        $kernel = new Kernel($cfg, dirname(__DIR__));
        $r = $kernel->handle(new Request('GET', '/api/repo', ['repo' => 'bad'], ['accept' => 'application/json'], []));
        T::eq($r->status, 502, 'integrity: sha mismatch -> 502');
        $d = json_decode($r->body, true);
        T::contains((string) ($d['error']['message'] ?? ''), '校验失败', 'integrity: message explains sha mismatch');
        T::ok(!is_file($tmpRoot . '/app-data-bad/repos/' . RepoFetcher::slugFor('http://127.0.0.1:8788') . '/index.json'), 'integrity: corrupt index not cached');
    } finally {
        exec('kill ' . $pid . ' 2>/dev/null');
    }
}

// ---------------------------------------------------------------- offline fixture mode
if (section('http: fixture offline (no remote)')) {
    $cfg = Config::fromFile(dirname(__DIR__) . '/config/config.php')->with([
        'data_dir' => $tmpRoot . '/app-data-offline',
        'allow_remote_fetch' => false,
        'repos' => [
            'fixture' => $fixtureBase,
            'other' => 'http://127.0.0.1:9999/other',
        ],
        'default_repo' => 'fixture',
    ]);
    $kernel = new Kernel($cfg, dirname(__DIR__));
    // 手动放入缓存后应可离线读取
    $slug = RepoFetcher::slugFor($fixtureBase);
    $dir = $tmpRoot . '/app-data-offline/repos/' . $slug;
    Filesystem::ensureDir($dir);
    copy(__DIR__ . '/fixtures/fakerepo/index-v2.json', $dir . '/index.json');
    $index = json_decode((string) file_get_contents($dir . '/index.json'), true);
    $info = RepoFetcher::buildRepoInfo($index['repo'], $fixtureBase, $fixtureBase, $fixtureBase . '/index-v2.json', hash_file('sha256', $dir . '/index.json'), (int) filesize($dir . '/index.json'));
    $info->fetchedAt = time();
    $info->numPackages = count($index['packages']);
    Filesystem::writeJson($dir . '/repo.json', $info->toArray());
    $r = $kernel->handle(new Request('GET', '/source', [], ['accept' => 'text/html'], []));
    T::eq($r->status, 200, 'offline: cached default repo served');
    T::contains($r->body, 'Example Notes', 'offline: apps listed');
    $r = $kernel->handle(new Request('GET', '/source', ['repo' => 'other'], ['accept' => 'text/html'], []));
    T::eq($r->status, 503, 'offline: configured but uncached repo -> 503');
}

// ---------------------------------------------------------------- auth/user error edge & helpers
if (section('misc: helpers & error objects')) {
    T::eq(RepoFetcher::normalizeInput('example.org/repo/'), 'https://example.org/repo', 'normalize: adds scheme, strips slash');
    T::eq(RepoFetcher::normalizeInput('https://example.org/repo/index-v2.json'), 'https://example.org/repo', 'normalize: strips index-v2.json');
    T::eq(RepoFetcher::normalizeInput('http://example.org/repo/entry.json'), 'http://example.org/repo', 'normalize: keeps http, strips entry.json');
    T::eq(RepoFetcher::normalizeInput('  '), '', 'normalize: blank');
    T::eq(Filesystem::humanSize(512), '512 B', 'humanSize: B');
    T::eq(Filesystem::humanSize(2048), '2.0 KB', 'humanSize: KB');
    T::eq(Filesystem::humanSize(78 * 1024 * 1024), '78 MB', 'humanSize: MB');
    $e = AppException::notFound('应用不存在');
    T::eq($e->status, 404, 'AppException: status');
    T::eq(AppException::badRequest('缺少源地址', '提示')->suggestion, '提示', 'AppException: suggestion');
    $pick = RepoInfo::pick(['en-US' => 'A', 'zh-CN' => 'B'], ['zh-CN', 'en-US']);
    T::eq($pick, 'B', 'RepoInfo::pick: exact');
    $pick = RepoInfo::pick(['en-GB' => 'A'], ['en-US']);
    T::eq($pick, 'A', 'RepoInfo::pick: language prefix');
    $pick = RepoInfo::pick([], ['en-US']);
    T::eq($pick, null, 'RepoInfo::pick: empty');
    $pick = RepoInfo::pick(['de' => 'Hallo', 'en-US' => 'Hello'], ['zh-CN']);
    T::eq($pick, 'Hello', 'RepoInfo::pick: falls back to English before arbitrary language');
    // CSV 源列表解析
    $csvFile = $tmpRoot . '/repos-test.csv';
    file_put_contents($csvFile, "\xEF\xBB\xBFid,name,url,description,fingerprint,website,badge,default\n"
        . "foo,Foo,https://example.org/repo,\"Desc, with comma\",AA BB,https://foo.example/,Official,1\n"
        . "# comment line\n"
        . "bar,Bar,https://bar.example/repo,,,,,\n");
    $csvRepos = Config::parseReposCsv($csvFile);
    T::eq($csvRepos['default_repo'] ?? null, 'foo', 'csv repos: default column');
    T::eq($csvRepos['repos']['foo']['description'] ?? null, 'Desc, with comma', 'csv repos: quoted description');
    T::eq($csvRepos['repos']['foo']['fingerprint'] ?? null, 'AABB', 'csv repos: fingerprint whitespace removed');
    T::eq(array_keys($csvRepos['repos']), ['foo', 'bar'], 'csv repos: rows parsed');
    $csvCfgDir = $tmpRoot . '/csv-config';
    Filesystem::ensureDir($csvCfgDir);
    file_put_contents($csvCfgDir . '/config.php', "<?php return ['app_name' => 'CSV Test'];\n");
    copy($csvFile, $csvCfgDir . '/repos.csv');
    $csvCfg = Config::fromFile($csvCfgDir . '/config.php');
    T::eq($csvCfg->get('repos.foo.url'), 'https://example.org/repo', 'csv repos: Config::fromFile merges repos.csv');
    T::eq($csvCfg->get('default_repo'), 'foo', 'csv repos: Config::fromFile merges default_repo');

    $blankInfo = new \FdroidWeb\Repo\RepoInfo();
    T::eq($blankInfo->antiFeatureName('Ads', ['zh-CN']), '广告', 'antiFeature: builtin zh name fallback');
    T::eq($blankInfo->antiFeatureDescription('Tracking', ['zh-CN']), '此应用会记录并报告你的活动', 'antiFeature: builtin zh description fallback');
    T::eq($blankInfo->antiFeatureName('Ads', ['fr-FR']), 'Ads', 'antiFeature: builtin English name fallback');

    $root = dirname(__DIR__);
    $i18n = new I18n($root . '/locales', $tmpRoot . '/i18n-edge', null, false);
    $i18n->setLocale('zh_CN');
    $view = new \FdroidWeb\Core\View($root . '/templates', $i18n);
    $html = $view->render('partials/pagination', [
        'result' => ['page' => 2, 'pages' => 9, 'total' => 100, 'q' => '', 'category' => '', 'anti' => []],
        'buildUrl' => static fn(array $o) => '/source?page=' . ($o['page'] ?? 1),
    ]);
    T::contains($html, 'page=1', 'view partial: pagination page 1 link');
    T::contains($html, 'aria-current="page">2', 'view partial: current page');
    T::contains($html, 'aria-label="分页"', 'view partial: zh label via i18n');
}

// ---------------------------------------------------------------- real repo (if previously downloaded)
if (section('real: tuna F-Droid index') && is_file('/tmp/opencode/tuna_index-v2.json')) {
    $realUrl = 'https://mirrors.tuna.tsinghua.edu.cn/fdroid/repo';
    $slug = RepoFetcher::slugFor($realUrl);
    $dataDir = $tmpRoot . '/app-data-real/repos/' . $slug;
    Filesystem::ensureDir($dataDir);
    if (!@symlink('/tmp/opencode/tuna_index-v2.json', $dataDir . '/index.json')) {
        copy('/tmp/opencode/tuna_index-v2.json', $dataDir . '/index.json');
    }
    $t0 = microtime(true);
    $raw = json_decode((string) file_get_contents($dataDir . '/index.json'), true);
    $info = RepoFetcher::buildRepoInfo($raw['repo'], $realUrl, $realUrl, $realUrl . '/index-v2.json', hash_file('sha256', $dataDir . '/index.json'), (int) filesize($dataDir . '/index.json'));
    $info->numPackages = count($raw['packages']);
    $info->fetchedAt = time();
    Filesystem::writeJson($dataDir . '/repo.json', $info->toArray());
    $ref = new \FdroidWeb\Repo\IndexRef($dataDir, 'https://mirrors.tuna.tsinghua.edu.cn/fdroid/repo');
    $catalog = Indexer::catalog($ref);
    $t1 = microtime(true);
    T::eq(count($catalog), 5152, 'real: 5152 packages catalogued');
    T::ok(is_file($dataDir . '/packages.idx.json'), 'real: packages.idx.json cache');
    // reload from cache
    $catalog2 = Indexer::catalog($ref);
    $t2 = microtime(true);
    T::eq(count($catalog2), 5152, 'real: reload cache');
    $res = CatalogQuery::run($catalog2, ['q' => 'pipepipe']);
    T::ok(in_array('InfinityLoop1309.NewPipeEnhanced', array_column($res['items'], 'id'), true), 'real: search pipepipe finds PipePipe');
    $res = CatalogQuery::run($catalog2, ['q' => 'signal', 'per_page' => 5]);
    T::ok($res['total'] > 0, 'real: search signal has results');
    $res = CatalogQuery::run($catalog2, ['category' => 'Internet', 'per_page' => 5]);
    T::ok($res['total'] > 100, 'real: Internet category > 100 (' . $res['total'] . ')');
    $res = CatalogQuery::run($catalog2, ['anti_mode' => 'clean', 'per_page' => 5]);
    T::ok($res['total'] > 100 && $res['total'] < 5152, 'real: clean mode subset (' . $res['total'] . ')');
    $sug = CatalogQuery::suggest($catalog2, 'fdro', 5);
    T::ok(count($sug) > 0, 'real: suggest fdro');
    $facets = CatalogQuery::facets($catalog2, $info, ['en-US']);
    T::ok(count($facets['categories']) > 50, 'real: categories facet (' . count($facets['categories']) . ')');
    $modelPkg = $ref->package('InfinityLoop1309.NewPipeEnhanced');
    T::ok(is_array($modelPkg) && isset($modelPkg['metadata']['sourceCode']), 'real: package detail accessible');
    $ver = Indexer::latestVersion($modelPkg['versions']);
    T::eq($ver['manifest']['versionName'] ?? null, '5.6.2', 'real: PipePipe latest version 5.6.2');
    printf("  real timings: catalog=%.2fs reload=%.2fs (memory %.0fMB)
", $t1 - $t0, $t2 - $t1, memory_get_peak_usage(true) / 1048576);
    // 真实索引的详情页渲染（离线模式 + 已缓存源）
    $cfg = Config::fromFile(dirname(__DIR__) . '/config/config.php')->with([
        'data_dir' => $tmpRoot . '/app-data-real',
        'allow_remote_fetch' => false,
        'repos' => ['tuna' => ['name' => 'F-Droid (TUNA)', 'url' => $realUrl]],
        'default_repo' => 'tuna',
    ]);
    $kernel = new Kernel($cfg, dirname(__DIR__));
    $t3 = microtime(true);
    $r = $kernel->handle(new Request('GET', '/source/app', ['repo' => 'tuna', 'id' => 'InfinityLoop1309.NewPipeEnhanced', 'lang' => 'zh-CN'], ['accept' => 'text/html'], []));
    $t4 = microtime(true);
    T::eq($r->status, 200, 'real: detail page 200');
    T::contains($r->body, 'PipePipe', 'real: detail page app name');
    T::contains($r->body, 'v5.6.2', 'real: detail page version');
    T::contains($r->body, '下载 APK', 'real: detail page zh UI');
    printf("  real detail render: %.2fs (mem %.0fMB)
", $t4 - $t3, memory_get_peak_usage(true) / 1048576);
}

echo "
================ RESULT ================
";
echo 'pass=' . T::$pass . ' fail=' . T::$fail . "
";
if (T::$fail > 0) {
    foreach (array_slice(T::$fails, 0, 40) as $f) {
        echo " - {$f}
";
    }
    exit(1);
}
echo "ALL OK
";
exit(0);
