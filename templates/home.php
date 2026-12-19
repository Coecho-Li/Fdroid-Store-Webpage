<?php
/**
 * 首页：列出 config/config.php 中配置的 F-Droid 源 → 源总览。
 * 变量：$title, $repos, $default_repo_id, $e, $t, $tn, $repo_url, $current_query, $basePath
 */
/** @var callable $e */
/** @var callable $t */
/** @var callable $tn */
/** @var string $basePath 站点挂载前缀（通常为空） */
$p = $basePath ?? '';
$repos = $repos ?? [];
ob_start();
?>
<section class="hero">
  <div class="hero-mark" aria-hidden="true">
    <img src="<?= $e($p) ?>/assets/img/logo.svg" alt="" width="72" height="72">
  </div>
  <h1><?= $e($t('F-Droid 源浏览器')) ?></h1>
  <p class="lead"><?= $e($t('从配置文件中选择 F-Droid 源，自动解析 index-v2.json，浏览源信息、全部应用与详情。')) ?></p>
</section>

<section class="panel" id="configured-repos">
  <div class="panel-head">
    <h2><?= $e($t('已配置的源')) ?></h2>
    <span class="badge"><?= $e($tn('{count} 个源', '{count} 个源', count($repos))) ?></span>
  </div>
  <?php if ($repos === []): ?>
    <div class="empty">
      <h3><?= $e($t('尚未配置 F-Droid 源')) ?></h3>
      <p class="muted"><?= $e($t('请在 config/config.php 的 repos 中添加至少一个源地址，然后刷新页面。')) ?></p>
    </div>
  <?php else: ?>
    <ul class="repo-cards">
      <?php foreach ($repos as $r): ?>
        <li class="repo-card" data-repo-id="<?= $e($r['id']) ?>">
          <a class="repo-card-main" href="<?= $e($p) ?>/source?repo=<?= $e(rawurlencode($r['id'])) ?>">
            <span class="repo-card-name">
              <?= $e($r['name']) ?>
              <?php if (!empty($r['is_default'])): ?><span class="badge"><?= $e($t('默认')) ?></span><?php endif; ?>
            </span>
            <span class="repo-card-url"><?= $e($r['url']) ?></span>
            <?php if (!empty($r['description'])): ?><span class="repo-card-desc"><?= $e($r['description']) ?></span><?php endif; ?>
          </a>
          <div class="repo-card-meta">
            <?php if (!empty($r['has_cache']) && $r['num_packages'] > 0): ?>
              <span class="chip"><?= $e($t('{count} 个应用', ['count' => number_format((int) $r['num_packages'])])) ?></span>
            <?php else: ?>
              <span class="chip"><?= $e($t('尚未抓取')) ?></span>
            <?php endif; ?>
            <?php if (!empty($r['fetched_at'])): ?>
              <time datetime="<?= $e(gmdate('c', (int) $r['fetched_at'])) ?>"><?= $e($t('抓取于 {date}', ['date' => gmdate('Y-m-d H:i', (int) $r['fetched_at'])])) ?> UTC</time>
            <?php endif; ?>
            <a class="btn btn-small btn-primary" href="<?= $e($p) ?>/source?repo=<?= $e(rawurlencode($r['id'])) ?>"><?= $e($t('浏览该源')) ?></a>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<section class="feature-grid" aria-label="<?= $e($t('功能')) ?>">
  <div class="feature">
    <strong><?= $e($t('只看 JSON')) ?></strong>
    <p><?= $e($t('直接读取源的 entry.json 与 index-v2.json，校验 sha256，无需数据库。')) ?></p>
  </div>
  <div class="feature">
    <strong><?= $e($t('全部应用')) ?></strong>
    <p><?= $e($t('搜索、分类、抗特性、许可证、排序与分页，一应俱全。')) ?></p>
  </div>
  <div class="feature">
    <strong><?= $e($t('详情信息')) ?></strong>
    <p><?= $e($t('图标、截图、描述、权限、签名者、SDK 版本、APK 下载链接。')) ?></p>
  </div>
  <div class="feature">
    <strong><?= $e($t('多语言')) ?></strong>
    <p><?= $e($t('界面语言可切换，并优先显示应用的本地化名称和简介。')) ?></p>
  </div>
</section>
<?php
$main = ob_get_clean();
require __DIR__ . '/layout.php';
