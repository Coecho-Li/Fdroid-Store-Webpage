<?php

declare(strict_types=1);

namespace FdroidWeb\Controller;

use FdroidWeb\Http\MediaCache;
use FdroidWeb\Http\Response;

/**
 * 媒体代理：/media?src=<远程图标或截图 URL>&fallback=1
 *  - 只允许 http(s)，并校验内容确实是图片。
 *  - 找不到时返回占位 SVG（fallback=1 时 200，否则 404）。
 */
final class MediaController extends BaseController
{
    public function show(array $m): Response
    {
        $src = (string) ($this->req->query('src') ?? '');
        $fallback = (string) ($this->req->query('fallback') ?? '') === '1';
        $label = (string) ($this->req->query('label') ?? '?');
        $cache = $this->app->media->get($src);
        if ($cache === null) {
            if ($fallback) {
                return Response::text(MediaCache::placeholderSvg($label), 200, 'image/svg+xml', ['Cache-Control' => 'public, max-age=3600']);
            }
            return Response::notFound('image not available');
        }
        $body = (string) @file_get_contents($cache['path']);
        return Response::text($body, 200, $cache['mime'], [
            'Cache-Control' => 'public, max-age=604800, immutable',
            'Content-Length' => (string) strlen($body),
        ]);
    }
}
