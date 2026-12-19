<?php
/**
 * 未配置源时的搜索提示页（正常情况 / 和 /search 都会进入默认源）。
 * 变量：$q, $repos, $basePath, $e, $t
 */
/** @var callable $e */
/** @var callable $t */
$p = $basePath ?? '';
ob_start();
?>
<section class="hero hero-slim">
  <h1><?= $e($t('搜索')) ?></h1>
  <p class="lead"><?= $e($t('尚未配置 F-Droid 源')) ?></p>
</section>
<section class="panel empty">
  <p class="muted"><?= $e($t('请在 config/config.php 的 repos 中添加至少一个源地址，然后刷新页面。')) ?></p>
</section>
<?php
$main = ob_get_clean();
require __DIR__ . '/layout.php';
