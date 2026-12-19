<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

/**
 * 国际化（i18n）管理器：为 Weblate 优化。
 *
 * 设计要点：
 *  - 每个界面语言是一个 .po 文件：locales/<code>.po（由 bin/build-pot.py 从源码提取到 locales/app.pot，再通过 Weblate 翻译合并）。
 *  - 运行时编译到 storage/locale/<code>.mo，并优先使用 gettext()/ngettext()（原生复数规则），
 *    不可用或未编译时回退到纯 PHP 读取 .po。无内置机器翻译。
 *  - 语言探测顺序：?lang= 参数（同时写入 cookie）→ cookie → Accept-Language → 默认 en。
 *  - 语言切换只改变 UI/元数据匹配，不会改写 URL 路径。
 */
final class I18n
{
    public const DEFAULT_LOCALE = 'en';
    public const COOKIE = 'fd_lang';

    /** gettext 用的伪语言域名（只用 / 与 -，避免 underscore 触发 gettext 警告） */
    private const DOMAIN = 'fdroid-store-web';

    /** @var array<string,array{name:string,native:string,gettext:string}> */
    private array $locales = [];
    /** @var array<string,array<string,string>|array<string,array<int,string>>|true> */
    private array $catalogs = [];
    private string $current = self::DEFAULT_LOCALE;
    private bool $gettextReady = false;
    private string $moDir = '';
    private bool $useGettext = true;

    public function __construct(
        private string $localeDir,
        private string $cacheDir,
        private ?array $androidLocales = null,
        bool $useGettext = true,
    ) {
        $this->useGettext = $useGettext && function_exists('gettext') && function_exists('bindtextdomain');
        $this->discover();
        $this->moDir = $this->cacheDir . '/locale';
        if ($this->useGettext) {
            $this->prepareGettext();
        }
    }

    /** 扫描 locales/*.po 发现可用界面语言。 */
    private function discover(): void
    {
        $this->locales = [];
        foreach (glob($this->localeDir . '/*.po') ?: [] as $file) {
            $code = basename($file, '.po');
            if (!preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $code)) {
                continue;
            }
            $this->locales[$code] = [
                'name' => $code,
                'native' => $code,
                'gettext' => $this->gettextLocale($code),
            ];
        }
        ksort($this->locales);
    }

    /**
     * 收集 .po 头部的 Language-Team / 自定义 "Language-Name" 与 "Language-Native" 字段。
     * 这里只在展示时按需读取头部，不加载全文。Weblate 支持在 po 头部维护语言名。
     */
    private function localeHeaders(string $code): array
    {
        $file = $this->localeDir . '/' . $code . '.po';
        $fh = @fopen($file, 'rb');
        if (!$fh) {
            return [];
        }
        $headers = [];
        $inHeader = false;
        $lines = 0;
        while (($line = fgets($fh)) !== false && $lines < 80) {
            $lines++;
            $line = trim($line);
            if ($line === '') {
                if ($inHeader) {
                    break;
                }
                continue;
            }
            if (str_starts_with($line, 'msgid ""')) {
                $inHeader = true;
                continue;
            }
            if ($inHeader && str_starts_with($line, '"') && str_ends_with($line, '"')) {
                $s = stripslashes(substr($line, 1, -1));
                $pos = strpos($s, ':');
                if ($pos !== false) {
                    $headers[trim(substr($s, 0, $pos))] = trim(substr($s, $pos + 1));
                }
            } elseif ($inHeader) {
                break;
            }
        }
        fclose($fh);
        return $headers;
    }

    /** @return array<string,string> */
    public function availableLocales(): array
    {
        $out = [];
        foreach ($this->locales as $code => $info) {
            if ($code === self::DEFAULT_LOCALE) {
                $out[$code] = $info['native'];
                continue;
            }
            $headers = $this->localeHeaders($code);
            $native = $headers['Language-Native'] ?? $info['native'];
            $gettextLocale = $info['gettext'];
            // 尝试让 setlocale 给出真正的本地语言名
            $out[$code] = $native !== $code ? $native : $this->inferNativeName($code);
        }
        asort($out, SORT_NATURAL | SORT_FLAG_CASE);
        // 默认语言置顶
        $default = [self::DEFAULT_LOCALE => $out[self::DEFAULT_LOCALE] ?? 'English'];
        unset($out[self::DEFAULT_LOCALE]);
        return $default + $out;
    }

    private function inferNativeName(string $code): string
    {
        static $names = [
            'ar' => 'العربية', 'ca' => 'Català', 'cs' => 'Čeština', 'da' => 'Dansk', 'de' => 'Deutsch',
            'el' => 'Ελληνικά', 'en' => 'English', 'eo' => 'Esperanto', 'es' => 'Español', 'fa' => 'فارسی',
            'fi' => 'Suomi', 'fr' => 'Français', 'he' => 'עברית', 'hi' => 'हिन्दी', 'hu' => 'Magyar',
            'id' => 'Bahasa Indonesia', 'it' => 'Italiano', 'ja' => '日本語', 'ko' => '한국어',
            'nl' => 'Nederlands', 'no' => 'Norsk', 'pl' => 'Polski', 'pt' => 'Português',
            'pt_BR' => 'Português (Brasil)', 'ru' => 'Русский', 'sk' => 'Slovenčina', 'sv' => 'Svenska',
            'ta' => 'தமிழ்', 'tr' => 'Türkçe', 'uk' => 'Українська', 'vi' => 'Tiếng Việt',
            'zh_CN' => '简体中文', 'zh_TW' => '繁體中文',
        ];
        return $names[$code] ?? $code;
    }

    public function isLocale(string $code): bool
    {
        return isset($this->locales[$code]);
    }

    public function current(): string
    {
        return $this->current;
    }

    /**
     * 根据请求参数 / cookie / Accept-Language / 默认值确定语言。
     *
     * @param array<string,mixed> $query $_GET 或路由参数
     * @param array<string,mixed> $cookies $_COOKIE
     * @return array{locale:string, from:string, cookie?:string}
     */
    public function negotiate(array $query, array $cookies, ?string $acceptLanguage): array
    {
        // 1. 显式 ?lang=
        if (isset($query['lang']) && is_string($query['lang'])) {
            $wanted = $this->normalize($query['lang']);
            if ($wanted !== null) {
                return ['locale' => $wanted, 'from' => 'query', 'cookie' => $wanted];
            }
        }
        // 2. Cookie
        if (isset($cookies[self::COOKIE]) && is_string($cookies[self::COOKIE])) {
            $wanted = $this->normalize($cookies[self::COOKIE]);
            if ($wanted !== null) {
                return ['locale' => $wanted, 'from' => 'cookie'];
            }
        }
        // 3. Accept-Language
        if ($acceptLanguage !== null && $acceptLanguage !== '') {
            $matched = $this->matchAcceptLanguage($acceptLanguage);
            if ($matched !== null) {
                return ['locale' => $matched, 'from' => 'header'];
            }
        }
        return ['locale' => self::DEFAULT_LOCALE, 'from' => 'default'];
    }

    /** 把用户输入（zh-CN、zh-CN.UTF-8、zh-hans-cn、ZH_cn）规范成可用界面语言代码。 */
    public function normalize(string $input): ?string
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        $input = preg_replace('/[.@].*$/', '', $input) ?? $input; // 去掉 .UTF-8
        $input = str_replace('-', '_', $input);
        $parts = explode('_', $input);
        $lang = strtolower($parts[0]);
        $region = isset($parts[1]) ? strtoupper($parts[1]) : '';
        $candidates = [];
        if ($lang === 'zh') {
            $candidates[] = in_array($region, ['TW', 'HK', 'MO', 'HANT'], true) ? 'zh_TW' : 'zh_CN';
            $candidates[] = 'zh_CN';
        } elseif ($lang === 'pt' && $region === 'BR') {
            $candidates = ['pt_BR', 'pt'];
        } else {
            if ($region !== '') {
                $candidates[] = $lang . '_' . $region;
            }
            $candidates[] = $lang;
            // 其他区域语言回退
            foreach (['zh_CN', 'pt_BR', 'pt'] as $fallback) {
                if (str_starts_with($fallback, $lang . '_')) {
                    $candidates[] = $fallback;
                }
            }
        }
        foreach ($candidates as $c) {
            if (isset($this->locales[$c])) {
                return $c;
            }
        }
        return null;
    }

    private function matchAcceptLanguage(string $header): ?string
    {
        $items = [];
        foreach (explode(',', $header) as $i => $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $bits = explode(';', $part);
            $tag = trim($bits[0]);
            $q = 1.0;
            foreach (array_slice($bits, 1) as $b) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)/i', $b, $m)) {
                    $q = (float) $m[1];
                }
            }
            if ($q > 0) {
                $items[] = ['tag' => $tag, 'q' => $q, 'i' => $i];
            }
        }
        usort($items, static fn($a, $b) => $b['q'] <=> $a['q'] ?: $a['i'] <=> $b['i']);
        foreach ($items as $item) {
            $m = $this->normalize($item['tag']);
            if ($m !== null) {
                return $m;
            }
        }
        return null;
    }

    public function setLocale(string $code): void
    {
        if (isset($this->locales[$code])) {
            $this->current = $code;
        }
    }

    /** gettext 使用的人类可读 locale（zh_CN → zh_CN / pt_BR → pt_BR） */
    private function gettextLocale(string $code): string
    {
        return $code;
    }

    private function prepareGettext(): void
    {
        try {
            bindtextdomain(self::DOMAIN, $this->moDir);
            if (function_exists('bind_textdomain_codeset')) {
                bind_textdomain_codeset(self::DOMAIN, 'UTF-8');
            }
            textdomain(self::DOMAIN);
            $this->gettextReady = true;
        } catch (\Throwable) {
            $this->gettextReady = false;
        }
    }

    /** 把 .po 编译为 .mo 缓存（如果缺失或 po 更新）。 */
    public function compile(string $code): bool
    {
        $po = $this->localeDir . '/' . $code . '.po';
        $mo = $this->moDir . '/' . $code . '/LC_MESSAGES/' . self::DOMAIN . '.mo';
        if (!is_file($po)) {
            return false;
        }
        if (is_file($mo) && filemtime($mo) >= filemtime($po)) {
            return true;
        }
        $catalog = PoParser::parseFile($po);
        $bin = MoWriter::build($catalog);
        Filesystem::atomicWrite($mo, $bin);
        return true;
    }

    public function compileAll(): int
    {
        $n = 0;
        foreach (array_keys($this->locales) as $code) {
            if ($this->compile($code)) {
                $n++;
            }
        }
        return $n;
    }

    /** @return array{0:array<string,string>,1:array<string,array<int,string>>} */
    private function loadCatalog(string $code): array
    {
        if (isset($this->catalogs[$code])) {
            /** @var array{0:array<string,string>,1:array<string,array<int,string>>} */
            return $this->catalogs[$code];
        }
        if ($code === self::DEFAULT_LOCALE) {
            $this->catalogs[$code] = [PoParser::parseFile($this->localeDir . '/en.po')[0] ?? [], []];
            return $this->catalogs[$code];
        }
        $po = $this->localeDir . '/' . $code . '.po';
        $this->catalogs[$code] = PoParser::parseFile($po);
        return $this->catalogs[$code];
    }

    /**
     * 翻译单个字符串（支持 {placeholder} 替换）。
     *
     * @param array<string,string|int> $params
     */
    public function t(string $msgid, array $params = []): string
    {
        $translated = $this->translate($msgid);
        return $params === [] ? $translated : $this->replace($translated, $params);
    }

    private function translate(string $msgid): string
    {
        $locale = $this->current;
        if ($this->gettextReady) {
            $prev = $this->switchGettextLocale();
            try {
                $result = gettext($msgid);
            } finally {
                $this->restoreLocale($prev);
            }
            if ($result !== $msgid) {
                return $result;
            }
        }
        $catalog = $this->loadCatalog($locale);
        return $catalog[0][$msgid] ?? $catalog[0][$msgid . "\0"] ?? $msgid;
    }

    /**
     * 复数翻译：英文单复数一般由 .po 的 msgid_plural 给出；未翻译时回退英文规则。
     *
     * @param array<string,string|int> $params
     */
    public function n(string $singular, string $plural, int $count, array $params = []): string
    {
        $params['count'] = $count;
        $locale = $this->current;
        if ($locale === self::DEFAULT_LOCALE) {
            $text = $count === 1 ? $singular : $plural;
            return $this->replace($text, $params);
        }
        if ($this->gettextReady) {
            $prev = $this->switchGettextLocale();
            try {
                $result = ngettext($singular, $plural, $count);
            } finally {
                $this->restoreLocale($prev);
            }
            if ($result !== $singular && $result !== $plural) {
                return $this->replace($result, $params);
            }
            // gettext 未命中（可能 .mo 未包含该条目），再尝试内存目录
            if (gettext($singular) !== $singular) {
                return $this->replace($result, $params);
            }
        }
        $catalog = $this->loadCatalog($locale);
        $key = $singular . "\0" . $plural;
        if (isset($catalog[1][$key])) {
            $forms = $catalog[1][$key];
            $index = $this->pluralIndex($locale, $count);
            $text = $forms[$index] ?? $forms[0] ?? $singular;
            return $this->replace($text, $params);
        }
        if (isset($catalog[0][$singular])) {
            return $this->replace($catalog[0][$singular], $params);
        }
        $text = $count === 1 ? $singular : $plural;
        return $this->replace($text, $params);
    }

    /** 常见语言的复数索引（与 gettext Plural-Forms 对齐）。 */
    public function pluralIndex(string $locale, int $n): int
    {
        $lang = strtolower(explode('_', $locale)[0]);
        return match ($lang) {
            'zh', 'ja', 'ko', 'vi', 'th', 'id', 'ms', 'lo', 'bo' => 0,
            'fr', 'pt_BR' => $n <= 1 ? 0 : 1,
            'ru', 'uk', 'sr', 'hr', 'bs', 'be' => (($n % 10 === 1 && $n % 100 !== 11) ? 0 : (($n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 10 || $n % 100 >= 20)) ? 1 : 2)),
            'cs', 'sk' => ($n === 1 ? 0 : ($n >= 2 && $n <= 4 ? 1 : 2)),
            'pl' => ($n === 1 ? 0 : ($n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 10 || $n % 100 >= 20) ? 1 : 2)),
            default => $n === 1 ? 0 : 1,
        };
    }

    /** @param array<string,string|int> $params */
    private function replace(string $text, array $params): string
    {
        if ($params === []) {
            return $text;
        }
        $pairs = [];
        foreach ($params as $k => $v) {
            $pairs['{' . $k . '}'] = (string) $v;
        }
        return strtr($text, $pairs);
    }

    private ?string $appliedGlobalLocale = null;

    private function switchGettextLocale(): ?string
    {
        $locale = $this->gettextLocale($this->current);
        $prev = setlocale(LC_MESSAGES, '0');
        $ok = @setlocale(LC_MESSAGES, $locale . '.utf8', $locale . '.UTF-8', $locale, 'C.UTF-8');
        if ($ok === false) {
            // 系统未安装该 locale 时退回到 C locale：会命中 .mo（gettext 在 C locale 下仍按 LANGUAGE 选择）
            @setlocale(LC_MESSAGES, 'C.UTF-8');
            putenv('LANGUAGE=' . $locale);
        } else {
            putenv('LANGUAGE=' . $locale);
        }
        return $prev === false ? null : $prev;
    }

    private function restoreLocale(?string $prev): void
    {
        if ($prev !== null) {
            @setlocale(LC_MESSAGES, $prev);
        }
    }

    /** 给视图用：返回把当前语言翻译函数绑定好的闭包集合。 */
    public function translator(): callable
    {
        return fn(string $msgid, array $params = []): string => $this->t($msgid, $params);
    }

    public function localeName(string $code): string
    {
        return $this->availableLocales()[$code] ?? $code;
    }

    public static function cookieHeader(string $locale, int $maxAge = 86400 * 365): string
    {
        return sprintf('%s=%s; Path=/; Max-Age=%d; SameSite=Lax', self::COOKIE, rawurlencode($locale), $maxAge);
    }

    /** Android 语言标签列表（用于匹配索引中的本地化文本） */
    public function androidTags(?string $locale = null): array
    {
        $locale ??= $this->current;
        $map = $this->androidLocales ?? [];
        if (isset($map[$locale])) {
            return array_values(array_unique(array_merge($map[$locale], [$locale, str_replace('_', '-', $locale)])));
        }
        return array_values(array_unique([$locale, str_replace('_', '-', $locale)]));
    }
}
