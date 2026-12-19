<?php

declare(strict_types=1);

/**
 * 源列表配置（本文件已加入 .gitignore，请复制为 config/repos.php 后修改）。
 * git 更新不会覆盖 config/repos.php，便于每台服务器维护自己的源。
 */
return [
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
        // 'spark' => [
        //     'name' => 'Spark ORG 官方源',
        //     'description' => 'Spark ORG 应用的官方 F-Droid 源。',
        //     'url' => 'https://fdroid.sparkorg.dpdns.org/repo',
        //     'fingerprint' => '...',
        //     'website' => 'https://sparkorg.dpdns.org/',
        //     'badge' => '官方源',
        // ],
    ],
    // 默认选中的源 ID；省略时取 repos 的第一个
    'default_repo' => 'tuna',
];
