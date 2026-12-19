<?php
/**
 * 未指定源时的搜索落地页：从配置的源中选择一个再搜索。
 * 变量：$q, $repos, $basePath, $e, $t
 */
/** @var callable $e */
/** @var callable $t */
$p = $basePath ?? '';
$repos = $repos ?? [];
ob_start();
?>
<section class="hero hero-slim">
  <h1><?= $e($t('搜索')) ?></h1>
  <p class="lead"><?= $e($t('请选择已配置的 F-Droid 源，或直接在源页面中搜索应用。')) ?></p>
</section>
<?php if ($repos === []): ?>
  <section class="panel empty">
    <p><?= $e($t('请在 config/config.php 的 repos 中添加至少一个源地址，然后刷新页面。')) ?></p>
  </section>
<?php else: ?>
<section class="panel">
  <h2><?= $e($t('已配置的源')) ?></h2>
  <ul class="repo-cards">
    <?php foreach ($repos as $r): ?>
      <li class="repo-card">
        <a class="repo-card-main" href="<?= $e($p) ?>/source?<?= $e(http_build_query(['repo' => $r['id'], 'q' => $q ?? ''])) ?>">
          <span class="repo-card-name"><?= $e($r['name']) ?></span>
          <span class="repo-card-url"><?= $e($r['url']) ?></span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php
$main = ob_get_clean();
require __DIR__ . '/layout.php';
