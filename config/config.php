<?php

declare(strict_types=1);

return [
    // 默认数据目录（文件缓存、HTTP 缓存、图标缓存、打包索引）
    'data_dir' => dirname(__DIR__) . '/storage',
    'app_name' => 'F-Droid Store Web',
    'app_version' => '1.0.0',

    // 允许浏览的 F-Droid 源（网页端不提供任意地址输入，只在配置文件中声明）。
    // 键名是源 ID（用于 /source/<ID> 路径），值可以是地址字符串或 ['name'=>..., 'description'=>..., 'url'=>...]。
    'repos' => [
        'tuna' => [
            'name' => 'F-Droid（清华 TUNA 镜像）',
            'description' => '由组织维护的 F-Droid 官方应用源（此处填写展示用的名称与简介）。',
            'url' => 'https://mirrors.tuna.tsinghua.edu.cn/fdroid/repo',
            // 可选：F-Droid 源签名证书 SHA-256 指纹，用于生成 fdroidrepos:// 快速导入链接
            // 'fingerprint' => 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA',
            // 可选：展示在源页面的官网链接与自定义徽标（默认显示“官方源”）
            // 'website' => 'https://example.org/',
            // 'badge' => '官方源',
        ],
        // 'official' => [
        //     'name' => 'F-Droid 官方源',
        //     'url' => 'https://f-droid.org/repo',
        // ],
    ],
    // 默认选中的源 ID；省略时取 repos 的第一个
    'default_repo' => 'tuna',
    // 列表默认排序：popular（热门估算）/ updated / added / name / version / size / size_asc / relevance
    'default_sort' => 'popular',
    // 索引缓存默认有效期（秒）；过期后仅在客户端/接口带 refresh 时强制刷新，过期但仍可用
    'index_ttl' => 21600,
    // 单个 HTTP 请求超时（秒）
    'http_timeout' => 20,
    // 下载索引的最大字节数保护（防止异常源打爆内存）
    'max_index_bytes' => 256 * 1024 * 1024,
    // 是否允许自动抓取索引（后台刷新/首次加载）
    'allow_remote_fetch' => true,
    // 并发下载数（curl_multi）
    'http_concurrency' => 4,
    // 是否允许通过 ?refresh=1 强制刷新
    'allow_force_refresh' => true,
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
