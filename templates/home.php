<?php
/**
 * 首页：输入 F-Droid 源地址 → 源总览。附最近访问/缓存源列表。
 * 变量：$title, $recent, $prefill_url, $e, $t, $repo_url, $current_query, $basePath
 */
/** @var callable $e */
/** @var callable $t */
/** @var string $basePath 站点挂载前缀（通常为空） */
$p = $basePath ?? '';
ob_start();
?>
<section class="hero">
  <div class="hero-mark" aria-hidden="true">
    <img src="<?= $e($p) ?>/assets/img/logo.svg" alt="" width="72" height="72">
  </div>
  <h1><?= $e($t('F-Droid 源浏览器')) ?></h1>
  <p class="lead"><?= $e($t('输入任意 F-Droid 源地址，自动解析 index-v2.json，浏览源信息、全部应用与详情。')) ?></p>

  <form class="repo-form" action="<?= $e($p) ?>/repo" method="get" data-repo-form>
    <label class="sr-only" for="repo-url"><?= $e($t('F-Droid 源地址')) ?></label>
    <div class="repo-input-row">
      <input id="repo-url" name="url" type="text" inputmode="url" required
             placeholder="<?= $e($t('例如 https://mirrors.tuna.tsinghua.edu.cn/fdroid/repo')) ?>"
             value="<?= $e($prefill_url ?? '') ?>" spellcheck="false" autocomplete="off" autocapitalize="off">
      <button class="btn btn-primary" type="submit"><?= $e($t('浏览该源')) ?></button>
    </div>
    <p class="hint"><?= $e($t('支持仓库根地址、含 /repo 子路径的地址，或直接粘贴 index-v2.json 链接。')) ?></p>
  </form>

  <div class="examples">
    <span class="muted"><?= $e($t('示例：')) ?></span>
    <a href="<?= $e($p) ?>/repo?url=<?= $e(rawurlencode('https://mirrors.tuna.tsinghua.edu.cn/fdroid/repo')) ?>">mirrors.tuna.tsinghua.edu.cn/fdroid/repo</a>
  </div>
</section>

<?php if (($recent ?? []) !== []): ?>
<section class="panel">
  <div class="panel-head">
    <h2><?= $e($t('最近浏览的源')) ?></h2>
    <span class="badge"><?= $e($tn('{count} 个源', '{count} 个源', count($recent))) ?></span>
  </div>
  <ul class="repo-cards">
    <?php foreach ($recent as $r): ?>
      <li class="repo-card">
        <a class="repo-card-main" href="<?= $e($p) ?>/repo?url=<?= $e(rawurlencode($r['url'])) ?>">
          <span class="repo-card-name"><?= $e($r['name']) ?></span>
          <span class="repo-card-url"><?= $e($r['url']) ?></span>
          <?php if (!empty($r['description'])): ?><span class="repo-card-desc"><?= $e($r['description']) ?></span><?php endif; ?>
        </a>
        <div class="repo-card-meta">
          <span class="chip"><?= $e($t('{count} 个应用', ['count' => number_format((int) $r['num_packages'])])) ?></span>
          <?php if (!empty($r['fetched_at'])): ?>
            <time datetime="<?= $e(gmdate('c', (int) $r['fetched_at'])) ?>"><?= $e($t('抓取于 {date}', ['date' => gmdate('Y-m-d H:i', (int) $r['fetched_at'])])) ?> UTC</time>
          <?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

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
