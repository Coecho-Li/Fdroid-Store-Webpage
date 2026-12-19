<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

/**
 * 极简 .po 读取器（支持多行、msgctxt、msgid_plural、msgstr[n]、转义、注释与 fuzzy）。
 */
final class PoParser
{
    /**
     * @return array{0:array<string,string>,1:array<string,array<int,string>>}
     *   [0] => msgid（context 形式为 "ctx\x04id"）到翻译的映射
     *   [1] => "singular\0plural" 到复数形式数组的映射
     */
    public static function parseFile(string $file): array
    {
        if (!is_file($file)) {
            return [[], []];
        }
        return self::parse((string) file_get_contents($file));
    }

    public static function parse(string $content): array
    {
        $singular = [];
        $plural = [];
        $lines = preg_split('/\R/', $content) ?: [];

        $msgctxt = null;
        $msgid = null;
        $msgidPlural = null;
        /** @var array<int,string> $msgstr */
        $msgstr = [];
        $current = null;
        $fuzzy = false;
        $started = false;

        $flush = static function () use (&$msgctxt, &$msgid, &$msgidPlural, &$msgstr, &$singular, &$plural, &$fuzzy, &$current, &$started): void {
            if ($msgid === '' && $msgctxt === null && !$fuzzy && isset($msgstr[0]) && $msgstr[0] !== '') {
                // PO 头部条目（msgid ""）保存 charset / Language / Plural-Forms 等元信息
                $singular[''] = $msgstr[0];
            }
            if ($msgid !== null && $msgid !== '') {
                $key = ($msgctxt !== null && $msgctxt !== '') ? $msgctxt . "\x04" . $msgid : $msgid;
                if ($msgidPlural !== null) {
                    if (isset($msgstr[0]) && $msgstr[0] !== '' && !$fuzzy) {
                        $count = max(array_keys($msgstr)) + 1;
                        $forms = [];
                        for ($k = 0; $k < $count; $k++) {
                            $forms[$k] = isset($msgstr[$k]) && $msgstr[$k] !== '' ? $msgstr[$k] : $msgstr[0];
                        }
                        $plural[$key . "\0" . $msgidPlural] = $forms;
                    }
                } elseif (!$fuzzy && isset($msgstr[0]) && $msgstr[0] !== '') {
                    $singular[$key] = $msgstr[0];
                }
            }
            $msgctxt = null;
            $msgid = null;
            $msgidPlural = null;
            $msgstr = [];
            $current = null;
            $fuzzy = false;
            $started = false;
        };

        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === '') {
                if ($started) {
                    $flush();
                }
                continue;
            }
            if (str_starts_with($trim, '#')) {
                if (str_starts_with($trim, '#,') && str_contains($trim, 'fuzzy')) {
                    $fuzzy = true;
                }
                if ($started && $msgid !== null && ($msgstr !== [] || $msgidPlural !== null)) {
                    // 新条目的注释块开始 → 结束上一个条目
                    $flush();
                }
                continue;
            }
            if (preg_match('/^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+(".*")\s*$/', $trim, $m)) {
                $field = $m[1];
                $value = self::unquote($m[3]);
                $started = true;
                if ($field === 'msgctxt') {
                    if ($msgid !== null) {
                        $flush();
                    }
                    $msgctxt = $value;
                    $current = 'msgctxt';
                } elseif ($field === 'msgid') {
                    if ($msgid !== null) {
                        $flush();
                    }
                    $msgid = $value;
                    $current = 'msgid';
                } elseif ($field === 'msgid_plural') {
                    $msgidPlural = $value;
                    $current = 'msgid_plural';
                } else {
                    $idx = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
                    $msgstr[$idx] = $value;
                    $current = 'msgstr' . $idx;
                }
                continue;
            }
            if (str_starts_with($trim, '"') && $current !== null) {
                $value = self::unquote($trim);
                if ($current === 'msgctxt') {
                    $msgctxt .= $value;
                } elseif ($current === 'msgid') {
                    $msgid .= $value;
                } elseif ($current === 'msgid_plural') {
                    $msgidPlural .= $value;
                } else {
                    $idx = (int) substr($current, 6);
                    $msgstr[$idx] = ($msgstr[$idx] ?? '') . $value;
                }
            }
        }
        if ($started) {
            $flush();
        }
        return [$singular, $plural];
    }

    public static function unquote(string $quoted): string
    {
        $s = trim($quoted);
        if (strlen($s) < 2 || $s[0] !== '"' || $s[strlen($s) - 1] !== '"') {
            return $quoted;
        }
        $inner = substr($s, 1, -1);
        return (string) preg_replace_callback('/\\\\([\\"ntr]|x[0-9a-fA-F]{2}|[0-7]{1,3})/', static function (array $m): string {
            return match ($m[1][0]) {
                'n' => "\n",
                't' => "\t",
                'r' => "\r",
                '\\' => '\\',
                '"' => '"',
                'x' => chr((int) hexdec(substr($m[1], 1))),
                default => chr(octdec($m[1]) & 0xFF),
            };
        }, $inner);
    }
}

/**
 * 把目录写成 GNU gettext .mo 二进制（含原字符串与复数形式）。
 */
final class MoWriter
{
    /** @param array{0:array<string,string>,1:array<string,array<int,string>>} $catalog */
    public static function build(array $catalog): string
    {
        [$singular, $plural] = $catalog;
        $header = $singular[''] ?? '';
        unset($singular['']);
        $entries = [];
        $headerText = "Content-Type: text/plain; charset=UTF-8\n";
        if ($header !== '' && stripos($header, 'Content-Type:') === false) {
            $headerText .= $header;
        } elseif ($header !== '') {
            $headerText = $header;
        }
        $entries[''] = $headerText;
        foreach ($singular as $k => $v) {
            if (!isset($entries[$k])) {
                $entries[$k] = $v;
            }
        }
        foreach ($plural as $key => $forms) {
            [$sg, $pl] = explode("\0", $key, 2);
            $entries[$sg] = [$pl, array_values($forms)];
        }
        ksort($entries, SORT_STRING);

        $keys = array_keys($entries);
        $count = count($keys);
        $origBlob = '';
        $transBlob = '';
        $origOffsets = [];
        $transOffsets = [];
        $origLens = [];
        $transLens = [];
        foreach ($keys as $k) {
            $val = $entries[$k];
            $origOffsets[$k] = strlen($origBlob);
            if (is_array($val)) {
                [$pl] = $val;
                $orig = $k . "\0" . $pl;
            } else {
                $orig = $k;
            }
            $origLens[$k] = strlen($orig);
            $origBlob .= $orig . "\0";
            $transOffsets[$k] = strlen($transBlob);
            $trans = is_array($val) ? implode("\0", $val[1]) : $val;
            $transLens[$k] = strlen($trans);
            $transBlob .= $trans . "\0";
        }
        $headerSize = 7 * 4;
        $origTableOff = $headerSize;
        $transTableOff = $origTableOff + $count * 8;
        $origBlobOff = $transTableOff + $count * 8;
        $transBlobOff = $origBlobOff + strlen($origBlob);

        $out = pack('VVVVVVV', 0x950412de, 0, $count, $origTableOff, $transTableOff, 0, $origBlobOff);
        foreach ($keys as $k) {
            $out .= pack('VV', $origLens[$k], $origBlobOff + $origOffsets[$k]);
        }
        foreach ($keys as $k) {
            $out .= pack('VV', $transLens[$k], $transBlobOff + $transOffsets[$k]);
        }
        return $out . $origBlob . $transBlob;
    }
}
