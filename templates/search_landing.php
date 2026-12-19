<?php
/**
 * 无源地址时的搜索落地页。
 * 变量：$q, $recent, $basePath, $e, $t
 */
/** @var callable $e */
/** @var callable $t */
$p = $basePath ?? '';
ob_start();
?>
<section class="hero hero-slim">
  <h1><?= $e($t('搜索')) ?></h1>
  <p class="lead"><?= $e($t('先在首页输入 F-Droid 源地址，或从下面选择最近的源，再进行搜索。')) ?></p>
  <form class="repo-form" action="<?= $e($p) ?>/repo" method="get">
    <div class="repo-input-row">
      <label class="sr-only" for="search-url"><?= $e($t('F-Droid 源地址')) ?></label>
      <input id="search-url" name="url" type="text" inputmode="url" required placeholder="https://mirrors.tuna.tsinghua.edu.cn/fdroid/repo" spellcheck="false">
      <input type="hidden" name="q" value="<?= $e($q ?? '') ?>">
      <button class="btn btn-primary" type="submit"><?= $e($t('搜索')) ?></button>
    </div>
  </form>
</section>
<?php if (!empty($recent)): ?>
<section class="panel">
  <h2><?= $e($t('最近浏览的源')) ?></h2>
  <ul class="repo-cards">
    <?php foreach ($recent as $r): ?>
      <li class="repo-card">
        <a class="repo-card-main" href="<?= $e($p) ?>/repo?<?= $e(http_build_query(['url' => $r['url'], 'q' => $q ?? ''])) ?>">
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
