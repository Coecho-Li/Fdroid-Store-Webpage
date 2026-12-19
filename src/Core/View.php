<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

require_once __DIR__ . '/View.php';

/**
 * 极简模板渲染器：模板 = templates/<name>.php，输出缓冲。
 * 视图可用的辅助：$e() 转义、$t() 翻译、$tn() 复数、$render('partial', [...]) 局部模板。
 */
final class View
{
    private string $templateDir;
    /** @var array<string,mixed> */
    private array $globals = [];

    public function __construct(string $templateDir, private I18n $i18n)
    {
        $this->templateDir = rtrim($templateDir, '/');
    }

    public function addGlobal(string $key, mixed $value): void
    {
        $this->globals[$key] = $value;
    }

    /** @param array<string,mixed> $__vars */
    private static function renderFile(string $__file, array $__vars): string
    {
        ob_start();
        try {
            (static function () use ($__file, $__vars): void {
                extract($__vars, EXTR_SKIP);
                require $__file;
            })();
        } catch (\Throwable $ex) {
            ob_end_clean();
            throw $ex;
        }
        return (string) ob_get_clean();
    }

    private function escapeFn(): callable
    {
        return static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function i18nRef(): I18n
    {
        return $this->i18n;
    }

    /** @param array<string,mixed> $data */
    public function render(string $name, array $data = []): string
    {
        $rel = preg_replace('#[^a-zA-Z0-9_/-]#', '', $name) ?? '';
        if ($rel === '' || str_contains($rel, '..')) {
            throw new \RuntimeException('模板不存在: ' . $name);
        }
        $file = $this->templateDir . '/' . $rel . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('模板不存在: ' . $name);
        }
        $vars = $data + $this->globals;
        $view = $this;
        $i18n = $this->i18n;
        $e = $this->escapeFn();
        $t = static fn(string $msgid, array $params = []): string => $i18n->t($msgid, $params);
        $tn = static fn(string $s, string $p, int $n, array $params = []): string => $i18n->n($s, $p, $n, $params);
        $render = static function (string $partial, array $partialData = []) use ($view, $vars): string {
            $fn = static fn(string $s, array $p = []): string => $view->i18nRef()->t($s, $p);
            return $view->render($partial, $partialData + $vars + ['e' => $view->escapeFn(), 't' => $fn, 'tn' => static fn(string $a, string $b, int $n, array $p = []): string => $view->i18nRef()->n($a, $b, $n, $p), 'basePath' => $vars['basePath'] ?? '']);
        };
        return self::renderFile($file, $vars + ['e' => $e, 't' => $t, 'tn' => $tn, 'render' => $render, 'view' => $view, 'basePath' => $vars['basePath'] ?? '']);
    }

}

