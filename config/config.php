<?php

declare(strict_types=1);

return [
    // 默认数据目录（文件缓存、HTTP 缓存、图标缓存、打包索引）
    'data_dir' => dirname(__DIR__) . '/storage',
    'app_name' => 'F-Droid Store Web',
    'app_version' => '1.0.0',

    // 源列表在独立的 config/repos.csv 表格中维护（模板见 config/repos.example.csv，
    // 已加入 .gitignore，git pull 不会覆盖服务器自己的源配置）。
    // 列表默认排序：popular（热门估算）/ updated / added / name / version / size / size_asc / relevance
    'default_sort' => 'popular',
    // 索引缓存默认有效期（秒）；过期后下次访问自动尝试更新，网页端不提供手动强制刷新
    'index_ttl' => 21600,
    // 单个 HTTP 请求超时（秒）
    'http_timeout' => 20,
    // 下载索引的最大字节数保护（防止异常源打爆内存）
    'max_index_bytes' => 256 * 1024 * 1024,
    // 网页端是否允许联网抓取索引；建议 false，由 bin/update.php（cron）负责更新。
    // CLI 更新脚本始终允许联网，不受此项影响。
    'allow_remote_fetch' => false,
    // 并发下载数（curl_multi）
    'http_concurrency' => 4,
    // 客户端 User-Agent
    'user_agent' => 'FdroidStoreWeb/1.0 (+https://github.com/)',
    // 可选存储后端：file | sqlite | mysql | pgsql
    'storage' => 'file',
    // 每种语言对应的 Android 资源限定符（用于从索引里挑选本地化名称/简介等）
    'android_locales' => [
        'ar' => ['ar'],
        'ca' => ['ca'],
        'cs' => ['cs', 'cs-CZ'],
        'da' => ['da', 'da-DK'],
        'de' => ['de', 'de-DE'],
        'el' => ['el', 'el-GR'],
        'en' => ['en', 'en-US', 'en-GB'],
        'eo' => ['eo'],
        'es' => ['es', 'es-ES', 'es-MX', 'es-AR'],
        'fa' => ['fa', 'fa-IR'],
        'fi' => ['fi', 'fi-FI'],
        'fr' => ['fr', 'fr-FR', 'fr-CA'],
        'he' => ['he', 'iw', 'iw-IL'],
        'hi' => ['hi', 'hi-IN'],
        'hu' => ['hu', 'hu-HU'],
        'id' => ['id', 'in', 'id-ID'],
        'it' => ['it', 'it-IT'],
        'ja' => ['ja', 'ja-JP'],
        'ko' => ['ko', 'ko-KR'],
        'nl' => ['nl', 'nl-NL'],
        'no' => ['no', 'nb', 'nb-NO', 'nn', 'nn-NO'],
        'pl' => ['pl', 'pl-PL'],
        'pt' => ['pt', 'pt-BR', 'pt-PT'],
        'pt_BR' => ['pt-BR', 'pt'],
        'ru' => ['ru', 'ru-RU'],
        'sk' => ['sk', 'sk-SK'],
        'sv' => ['sv', 'sv-SE'],
        'ta' => ['ta', 'ta-IN'],
        'tr' => ['tr', 'tr-TR'],
        'uk' => ['uk', 'uk-UA'],
        'vi' => ['vi', 'vi-VN'],
        'zh_CN' => ['zh-CN', 'zh-rCN', 'zh-Hans', 'zh', 'zh_CN'],
        'zh_TW' => ['zh-TW', 'zh-rTW', 'zh-Hant', 'zh_HK', 'zh-HK', 'zh_CN'],
    ],
];
