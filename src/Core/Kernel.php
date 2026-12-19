<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

use FdroidWeb\Http\Request;
use FdroidWeb\Http\Router;

/** 轻量入口：供 Web 服务器与测试复用。 */
final class Kernel
{
    public readonly App $app;
    public readonly Router $router;

    public function __construct(public readonly Config $config, ?string $rootDir = null)
    {
        $this->app = new App($config, $rootDir ?? dirname(__DIR__, 2));
        $this->router = new Router($this->app);
    }

    public static function boot(?Config $config = null): self
    {
        $root = dirname(__DIR__, 2);
        return new self($config ?? Config::fromFile($root . '/config/config.php'), $root);
    }

    public function handle(Request $request): \FdroidWeb\Http\Response
    {
        return $this->router->handle($request);
    }
}
