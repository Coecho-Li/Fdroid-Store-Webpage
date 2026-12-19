<?php
/**
 * 未配置源时的提示页（正常访问 / 会直接进入默认源）。
 * 变量：$title, $repos, $e, $t, $basePath
 */
/** @var callable $e */
/** @var callable $t */
$p = $basePath ?? '';
ob_start();
?>
<section class="hero hero-slim">
  <div class="hero-mark" aria-hidden="true">
    <img src="<?= $e($p) ?>/assets/img/logo.svg" alt="" width="72" height="72">
  </div>
  <h1><?= $e($t('F-Droid 源浏览器')) ?></h1>
  <p class="lead"><?= $e($t('尚未配置 F-Droid 源')) ?></p>
</section>
<section class="panel empty">
  <h2><?= $e($t('需要先在配置文件中添加源地址')) ?></h2>
  <p class="muted"><?= $e($t('请在 config/config.php 的 repos 中添加至少一个源地址，然后刷新页面。')) ?></p>
</section>
<?php
$main = ob_get_clean();
require __DIR__ . '/layout.php';
