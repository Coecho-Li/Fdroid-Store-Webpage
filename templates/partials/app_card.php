<?php
/**
 * 应用卡片（列表项）。
 * 变量：$item, $url, $info, $p, $e, $t, $render（从 repo.php 传入）
 */
/** @var callable $e */
/** @var callable $t */
$icon = $item['icon'] ?? null;
$base = $info->indexBase ?? '';
$iconName = is_array($icon) && isset($icon['name']) ? (string) $icon['name'] : null;
$iconRemote = null;
if ($iconName !== null && $iconName !== '') {
    $iconRemote = preg_match('#^https?://#i', $iconName)
        ? $iconName
        : (($base !== '') ? $base . '/' . ltrim($iconName, '/') : null);
}
$repoKey = isset($repo_key) && $repo_key !== '' ? (string) $repo_key : null;
$detailHref = $repoKey !== null
    ? $p . '/source/' . rawurlencode($repoKey) . '/app/' . rawurlencode((string) $item['id'])
    : $p . '/source/app?' . http_build_query(['url' => (string) ($url ?? ''), 'id' => (string) $item['id']]);
$iconHref = $iconRemote !== null
    ? $p . '/media?' . http_build_query(['src' => $iconRemote, 'fallback' => '1', 'label' => (string) $item['name']])
    : $p . '/assets/img/app-placeholder.svg';
$anti = [];
foreach (($item['antiFeatures'] ?? []) as $af) {
    $anti[] = $info->antiFeatureName((string) $af, $preferred ?? $app->i18n->androidTags());
}
$updated = $item['updated'] ?? null;
$size = $item['size'] ?? null;
?>
<li class="app-card">
  <a class="app-card-link" href="<?= $e($detailHref) ?>">
    <img class="app-icon" src="<?= $e($iconHref) ?>" alt="" width="64" height="64" loading="lazy" decoding="async" onerror="this.onerror=null;this.src='<?= $e($p) ?>/assets/img/app-placeholder.svg'">
    <div class="app-card-body">
      <div class="app-card-title">
        <span class="app-name"><?= $e($item['name']) ?></span>
        <span class="app-id"><?= $e($item['id']) ?></span>
      </div>
      <?php if (!empty($item['summary'])): ?>
        <p class="app-summary"><?= $e($item['summary']) ?></p>
      <?php endif; ?>
      <div class="app-meta">
        <?php if (!empty($item['versionName'])): ?>
          <span class="chip" title="<?= $e($t('最新版本')) ?>">v<?= $e($item['versionName']) ?><?php if (!empty($item['versionCode'])): ?><span class="muted"> (<?= $e($item['versionCode']) ?>)</span><?php endif; ?></span>
        <?php endif; ?>
        <?php if ($size): ?>
          <span class="chip"><?= $e(\FdroidWeb\Core\Filesystem::humanSize((int) $size)) ?></span>
        <?php endif; ?>
        <?php if ($updated): ?>
          <span class="chip" title="<?= $e($t('最近更新')) ?>"><?= $e(gmdate('Y-m-d', (int) floor($updated / 1000))) ?></span>
        <?php endif; ?>
        <?php foreach (($item['categories'] ?? []) as $cat): ?>
          <span class="chip chip-cat"><?= $e($info->categoryName((string) $cat, $preferred ?? $app->i18n->androidTags())) ?></span>
        <?php endforeach; ?>
        <?php foreach ($anti as $a): ?>
          <span class="chip chip-anti" title="<?= $e($t('反特性')) ?>"><?= $e($a) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
  </a>
</li>
