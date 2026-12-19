<?php
/**
 * 错误页（HTML）。
 * 变量：$title, $status, $message, $suggestion, $recent, $query, $basePath, $e, $t
 */
/** @var callable $e */
/** @var callable $t */
$p = $basePath ?? '';
$queryRepoKey = isset($query['repo']) && is_string($query['repo']) && $query['repo'] !== '' ? $query['repo'] : null;
$queryRepoUrl = isset($query['url']) && is_string($query['url']) && $query['url'] !== '' ? $query['url'] : null;
$queryRepoLabel = $queryRepoKey ?? $queryRepoUrl;
ob_start();
?>
<section class="error-page panel">
  <p class="error-code"><?= $e((string) $status) ?></p>
  <h1><?= $e($message) ?></h1>
  <?php if (!empty($suggestion)): ?>
    <p class="error-suggestion"><?= $e($suggestion) ?></p>
  <?php endif; ?>
  <?php if ($queryRepoLabel !== null): ?>
    <p class="muted"><code><?= $e($queryRepoLabel) ?></code></p>
  <?php endif; ?>
  <div class="error-actions">
    <a class="btn btn-primary" href="<?= $e($p) ?>/"><?= $e($t('返回首页')) ?></a>
    <?php if ($queryRepoLabel !== null): ?>
      <?php $retryHref = $queryRepoKey !== null ? $p . '/source/' . rawurlencode($queryRepoKey) . '?refresh=1' : $p . '/source?' . http_build_query(['url' => $queryRepoUrl, 'refresh' => '1']); ?>
      <a class="btn" href="<?= $e($retryHref) ?>"><?= $e($t('强制刷新重试')) ?></a>
    <?php endif; ?>
  </div>
</section>
<?php if (!empty($recent)): ?>
<section class="panel">
  <h2><?= $e($t('最近浏览的源')) ?></h2>
  <ul class="repo-cards">
    <?php foreach ($recent as $r): ?>
      <li class="repo-card">
        <a class="repo-card-main" href="<?= $e(isset($r['id']) ? $p . '/source/' . rawurlencode((string) $r['id']) : $p . '/source?' . http_build_query(['url' => $r['url']])) ?>">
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
