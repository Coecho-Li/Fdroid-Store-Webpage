<?php
/**
 * 基础布局：<head>、页头（品牌、源切换、搜索框、语言切换）、页脚。
 * 模板变量：$title, $main, $locale, $locales, $repo_url, $repo_key, $configured_repos,
 *           $current_repo_key, $current_path, $current_query, $app, $i18n, $e, $t, $tn, $basePath
 */
/** @var callable $e */
/** @var callable $t */
/** @var string $locale */
/** @var array<string,string> $locales */
$p = $basePath ?? '';
$repoUrl = $repo_url ?? '';
$repoKey = (string) ($repo_key ?? '');
$currentRepoKey = (string) ($current_repo_key ?? $repoKey);
$configuredRepos = $configured_repos ?? [];
$sourceBase = $currentRepoKey !== '' ? $p . '/source/' . rawurlencode($currentRepoKey) : $p . '/source';
$headerRepo = is_array($header_repo ?? null) ? $header_repo : [];
$headerRepoName = trim((string) ($headerRepo['name'] ?? ''));
$headerRepoIcon = trim((string) ($headerRepo['icon_url'] ?? ''));
if ($headerRepoName === '') {
    $selectedCfg = $currentRepoKey !== '' ? ($configuredRepos[$currentRepoKey] ?? null) : null;
    $headerRepoName = is_array($selectedCfg) && trim((string) ($selectedCfg['name'] ?? '')) !== ''
        ? (string) $selectedCfg['name']
        : ($currentRepoKey !== '' ? $currentRepoKey : 'F-Droid');
}
$syncState = $headerRepo['sync_state'] ?? 'ok';
if (!in_array($syncState, ['ok', 'error', 'syncing'], true)) {
    $syncState = 'ok';
}
$syncTitle = match ($syncState) {
    'error' => $t('索引同步失败'),
    'syncing' => $t('正在同步索引'),
    default => $t('索引已同步'),
};
$syncSvg = match ($syncState) {
    'error' => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-refresh-alert" aria-hidden="true"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M20 11a8.1 8.1 0 0 0 -15.5 -2m-.5 -4v4h4" /><path d="M4 13a8.1 8.1 0 0 0 15.5 2m.5 4v-4h-4" /><path d="M12 9l0 3" /><path d="M12 15l.01 0" /></svg>',
    'syncing' => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-refresh-dot" aria-hidden="true"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M20 11a8.1 8.1 0 0 0 -15.5 -2m-.5 -4v4h4" /><path d="M4 13a8.1 8.1 0 0 0 15.5 2m.5 4v-4h-4" /><path d="M11 12a1 1 0 1 0 2 0a1 1 0 1 0 -2 0" /></svg>',
    default => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-refresh" aria-hidden="true"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M20 11a8.1 8.1 0 0 0 -15.5 -2m-.5 -4v4h4" /><path d="M4 13a8.1 8.1 0 0 0 15.5 2m.5 4v-4h-4" /></svg>',
};
$headerRepoField = $currentRepoKey !== '' ? 'repo' : 'url';
$headerRepoValue = $currentRepoKey !== '' ? $currentRepoKey : $repoUrl;
$langAction = $p . (($current_path ?? '/') ?: '/');
$assetVer = '1.2.0';
?>
<!doctype html>
<html lang="<?= $e(str_replace('_', '-', (string) $locale)) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title ?? $t('F-Droid 源浏览器')) ?></title>
<meta name="color-scheme" content="light dark">
<meta name="description" content="<?= $e($t('浏览 F-Droid 源的应用列表与应用详情')) ?>">
<link rel="icon" href="<?= $e($p) ?>/assets/img/logo.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= $e($p) ?>/assets/css/app.css?v=<?= $e($assetVer) ?>">
<link rel="search" type="application/opensearchdescription+xml" href="<?= $e($p) ?>/opensearch.xml" title="F-Droid Store Web">
</head>
<body data-base="<?= $e($p) ?>" data-locale="<?= $e($locale) ?>" data-repo="<?= $e($repoUrl) ?>" data-strings="<?= $e(json_encode([
    'noResults' => $t('没有匹配的建议'),
    'loading' => $t('正在加载…'),
    'searching' => $t('搜索中…'),
    'copied' => $t('已复制'),
], JSON_UNESCAPED_UNICODE)) ?>">
<a class="skip-link" href="#main"><?= $e($t('跳到主要内容')) ?></a>
<header class="site-header">
  <div class="container header-inner">
    <a class="brand" href="<?= $e($sourceBase) ?>" title="<?= $e($t('F-Droid 源浏览器')) ?>">
      <img src="<?= $e($p) ?>/assets/img/logo.svg" alt="" width="32" height="32">
      <span class="brand-text">
        <strong>F-Droid</strong>
        <small><?= $e($t('源浏览器')) ?></small>
      </span>
    </a>
    <div class="repo-topbar" data-sync-state="<?= $e($syncState) ?>">
      <span class="repo-topbar-icon" aria-hidden="true">
        <?php if ($headerRepoIcon !== ''): ?>
          <img src="<?= $e($headerRepoIcon) ?>" alt="" width="32" height="32" onerror="this.onerror=null;this.src='<?= $e($p) ?>/assets/img/logo.svg'">
        <?php else: ?>
          <img src="<?= $e($p) ?>/assets/img/logo.svg" alt="" width="32" height="32">
        <?php endif; ?>
      </span>
      <span class="repo-topbar-text">
        <strong class="repo-topbar-name"><?= $e($headerRepoName) ?></strong>
        <span class="sync-state sync-<?= $e($syncState) ?>" title="<?= $e($syncTitle) ?>" aria-label="<?= $e($syncTitle) ?>">
          <?= $syncSvg ?>
          <span class="sync-text"><?= $e($syncTitle) ?></span>
        </span>
      </span>
      <?php if (count($configuredRepos) > 1): ?>
        <label class="sr-only" for="source-select"><?= $e($t('选择源')) ?></label>
        <select id="source-select" class="source-select" data-source-select aria-label="<?= $e($t('选择源')) ?>">
          <?php foreach ($configuredRepos as $code => $repo): ?>
            <?php $label = trim((string) ($repo['name'] ?? '')) !== '' ? (string) $repo['name'] : (string) $code; ?>
            <option value="<?= $e($p . '/source/' . rawurlencode((string) $code)) ?>"<?= (string) $code === $currentRepoKey ? ' selected' : '' ?>><?= $e($label) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
    </div>
    <form class="header-search" action="<?= $e($sourceBase) ?>" method="get" role="search" autocomplete="off">
      <?php if ($currentRepoKey === ''): ?>
        <input type="hidden" name="<?= $e($headerRepoField) ?>" value="<?= $e($headerRepoValue) ?>">
      <?php endif; ?>
      <label class="sr-only" for="header-q"><?= $e($t('搜索应用')) ?></label>
      <div class="search-field">
        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 2a8 8 0 105.3 14l5.4 5.4 1.4-1.4-5.4-5.4A8 8 0 0010 2zm0 2a6 6 0 110 12 6 6 0 010-12z"/></svg>
        <input id="header-q" type="search" name="q" enterkeyhint="search"
               placeholder="<?= $e($t('搜索应用…')) ?>"
               value="<?= $e($current_query['q'] ?? '') ?>"
               data-suggest="1" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="suggest-list"
               <?= $headerRepoValue === '' ? 'disabled' : '' ?>>
        <div id="suggest-list" class="suggest-list" role="listbox" hidden></div>
      </div>
    </form>
    <div class="header-actions">
      <form class="lang-switch" method="get" action="<?= $e($langAction) ?>" data-lang-form>
        <?php foreach (($current_query ?? []) as $k => $v): ?>
          <?php if ($k === 'lang' || is_array($v)) { continue; } ?>
          <input type="hidden" name="<?= $e($k) ?>" value="<?= $e($v) ?>">
        <?php endforeach; ?>
        <label class="sr-only" for="lang-select"><?= $e($t('界面语言')) ?></label>
        <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 100 20 10 10 0 000-20zm6.9 6h-2.6a15.6 15.6 0 00-1.2-3.1A8 8 0 0118.9 8zM12 4c.7 1 1.3 2.3 1.7 4h-3.4c.4-1.7 1-3 1.7-4zM4.3 14a8 8 0 010-4h3a17 17 0 000 4h-3zm.8 2h2.6c.3 1.1.7 2.1 1.2 3.1A8 8 0 015.1 16zM8.9 8H6.3a8 8 0 013.8-3.1C9.6 5.9 9.2 6.9 8.9 8zM12 20c-.7-1-1.3-2.3-1.7-4h3.4c-.4 1.7-1 3-1.7 4zm2.1-6H9.9a15 15 0 010-4h4.2a15 15 0 010 4zm1 2c-.3 1.1-.7 2.1-1.2 3.1a8 8 0 013.8-3.1h-2.6zm1.9-2a17 17 0 000-4h3a8 8 0 010 4h-3z"/></svg>
        <select id="lang-select" name="lang" onchange="this.form.submit()">
          <?php foreach ($locales as $code => $native): ?>
            <option value="<?= $e($code) ?>" lang="<?= $e(str_replace('_', '-', (string) $code)) ?>"<?= $code === $locale ? ' selected' : '' ?>><?= $e($native) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="btn btn-small"><?= $e($t('切换')) ?></button></noscript>
      </form>
    </div>
  </div>
</header>
<main id="main" class="container main">
<?= $main ?? '' ?>
</main>
<footer class="site-footer">
  <div class="container footer-inner">
    <p><?= $e($t('F-Droid 源浏览器 · 只读展示 V2 索引 · 数据来自所配置的源')) ?></p>
    <p class="muted"><?= $e($t('翻译由 Weblate 社区维护，语言文件位于 locales/')) ?></p>
  </div>
</footer>
<script src="<?= $e($p) ?>/assets/js/app.js?v=<?= $e($assetVer) ?>" defer></script>
</body>
</html>
