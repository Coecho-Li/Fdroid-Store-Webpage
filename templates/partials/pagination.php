<?php
/**
 * 分页导航。
 * 变量：$result, $buildUrl, $e, $t
 */
/** @var callable $e */
/** @var callable $t */
$page = (int) $result['page'];
$pages = (int) $result['pages'];
$window = 2;
$nums = [];
for ($i = 1; $i <= $pages; $i++) {
    if ($i === 1 || $i === $pages || abs($i - $page) <= $window) {
        $nums[] = $i;
    }
}
?>
<nav class="pagination" aria-label="<?= $e($t('分页')) ?>">
  <?php if ($page > 1): ?>
    <a class="page-btn" href="<?= $e($buildUrl(['page' => $page - 1])) ?>" rel="prev">← <?= $e($t('上一页')) ?></a>
  <?php else: ?>
    <span class="page-btn disabled">← <?= $e($t('上一页')) ?></span>
  <?php endif; ?>
  <?php $prev = 0; foreach ($nums as $n): ?>
    <?php if ($n - $prev > 1): ?><span class="page-gap">…</span><?php endif; ?>
    <?php if ($n === $page): ?>
      <span class="page-btn current" aria-current="page"><?= $n ?></span>
    <?php else: ?>
      <a class="page-btn" href="<?= $e($buildUrl(['page' => $n])) ?>"><?= $n ?></a>
    <?php endif; ?>
    <?php $prev = $n; ?>
  <?php endforeach; ?>
  <?php if ($page < $pages): ?>
    <a class="page-btn" href="<?= $e($buildUrl(['page' => $page + 1])) ?>" rel="next"><?= $e($t('下一页')) ?> →</a>
  <?php else: ?>
    <span class="page-btn disabled"><?= $e($t('下一页')) ?> →</span>
  <?php endif; ?>
</nav>
