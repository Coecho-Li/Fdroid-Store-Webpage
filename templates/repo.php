<?php
/**
 * 源总览：源信息卡片 + 筛选栏 + 应用列表 + 分页。
 * 变量：$repo_name, $repo_desc, $info, $facts, $facets, $result, $items, $from_cache, $stale,
 *       $anti_details, $category_options, $license_options, $sort_options, $url, $e, $t, $tn, $render, $basePath, $app
 */
/** @var callable $e */
/** @var callable $t */
/** @var callable $tn */
/** @var callable $render */
$p = $basePath ?? '';
$lang = $locale;
$preferred = $app->i18n->androidTags();
$repoKey = isset($repo_key) && $repo_key !== '' ? (string) $repo_key : null;
$sourcePath = $repoKey !== null ? $p . '/source/' . rawurlencode($repoKey) : $p . '/source';
$repoSelector = $repoKey !== null ? ['repo' => $repoKey] : ['url' => (string) $url];
$repoField = $repoKey !== null ? 'repo' : 'url';
$repoValue = $repoKey !== null ? $repoKey : (string) $url;
$qsBase = [
    'q' => $result['q'],
    'category' => $result['category'],
    'anti' => $result['anti'],
    'anti_mode' => $result['anti_mode'],
    'license' => $result['license'],
    'sort' => $result['sort'],
    'page' => $result['page'],
    'per_page' => $result['per_page'],
];
$buildUrl = static function (array $overrides = []) use ($p, $qsBase, $sourcePath, $result, $default_sort): string {
    $qs = array_merge($qsBase, $overrides);
    if (($qs['per_page'] ?? 30) == 30) {
        unset($qs['per_page']);
    }
    if (($qs['page'] ?? 1) === 1) {
        unset($qs['page']);
    }
    $defaultSort = (string) ($default_sort ?? 'popular');
    if (($result['q'] !== '' && ($qs['sort'] ?? 'relevance') === 'relevance')
        || ($result['q'] === '' && ($qs['sort'] ?? $defaultSort) === $defaultSort)) {
        unset($qs['sort']);
    }
    if (($qs['anti_mode'] ?? 'any') === 'clean' || ($qs['anti'] ?? []) === []) {
        unset($qs['anti']);
    }
    if (in_array(($qs['anti_mode'] ?? 'any'), ['any', 'none'], true) || !in_array($qs['anti_mode'] ?? 'any', ['all', 'none', 'clean'], true)) {
        // any 是不含后继条件的默认模式；反选 none 只有在指定了具体抗特性时才有意义
        if (($qs['anti_mode'] ?? '') === 'any' || ($qs['anti_mode'] ?? '') === '' || ($qs['anti'] ?? []) === []) {
            unset($qs['anti_mode']);
        }
    }
    $qs = array_filter($qs, static fn($v) => $v !== '' && $v !== [] && $v !== null);
    return $sourcePath . ($qs !== [] ? '?' . http_build_query($qs) : '');
};
$ts = $facts['timestamp'];
$fetched = $facts['fetched_at'];
$repoTsIso = $facts['timestamp_iso'];
$currentQs = static fn(array $overrides = []): array => array_merge($qsBase, $overrides);
$repoIcon = $repo_icon ?? null;
$repoIconName = is_array($repoIcon) && isset($repoIcon['name']) ? trim((string) $repoIcon['name']) : '';
$repoIndexBase = (string) ($info->indexBase ?? '');
$repoIconRemote = $repoIconName !== ''
    ? (preg_match('#^https?://#i', $repoIconName) ? $repoIconName : ($repoIndexBase !== '' ? $repoIndexBase . '/' . ltrim($repoIconName, '/') : ''))
    : '';
$repoIconHref = $repoIconRemote !== ''
    ? $p . '/media?' . http_build_query(['src' => $repoIconRemote, 'fallback' => '1', 'label' => $repo_name])
    : '';
$fdroidUrl = (string) ($fdroid_url ?? '');
$importUrl = (string) ($import_url ?? '');
$repoBadge = trim((string) ($facts['badge'] ?? ''));
$repoWebsite = trim((string) ($facts['website'] ?? ''));
$repoFingerprint = trim((string) ($facts['fingerprint'] ?? ''));
$apiUrl = $p . '/api/repo?' . http_build_query($repoSelector + ['lang' => $lang]);
ob_start();
?>
<section class="repo-showcase panel">
  <div class="repo-showcase-head">
    <div class="repo-avatar">
      <?php if ($repoIconHref !== ''): ?>
        <img src="<?= $e($repoIconHref) ?>" alt="" width="96" height="96" decoding="async">
      <?php else: ?>
        <span aria-hidden="true"><?= $e(mb_strtoupper(mb_substr($repo_name, 0, 1)) ?: 'F') ?></span>
      <?php endif; ?>
    </div>
    <div class="repo-showcase-main">
      <div class="repo-eyebrow">
        <span class="badge badge-official"><?= $e($repoBadge !== '' ? $repoBadge : $t('官方源')) ?></span>
        <?php if ($from_cache): ?>
          <span class="badge badge-cache" title="<?= $e($t('本次直接读取本地缓存；加 &refresh=1 可强制刷新')) ?>"><?= $e($t('缓存')) ?></span>
        <?php else: ?>
          <span class="badge badge-fresh"><?= $e($t('已更新')) ?></span>
        <?php endif; ?>
        <?php if (!empty($stale)): ?>
          <span class="badge badge-warn" title="<?= $e($t('远程刷新失败，显示的是旧缓存')) ?>"><?= $e($t('可能过期')) ?></span>
        <?php endif; ?>
        <?php if (!empty($facts['timestamp'])): ?>
          <span class="muted repo-updated"><?= $e($t('更新于 {date}', ['date' => gmdate('Y-m-d', (int) floor($ts / 1000))])) ?></span>
        <?php endif; ?>
      </div>
      <h1><?= $e($repo_name) ?></h1>
      <?php if (!empty($repo_desc)): ?><p class="repo-desc"><?= $e($repo_desc) ?></p><?php endif; ?>
      <div class="repo-actions">
        <?php if ($fdroidUrl !== ''): ?>
          <a class="btn btn-primary btn-lg" href="<?= $e($fdroidUrl) ?>">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v10.2l3.6-3.6L17 11l-5 5-5-5 1.4-1.4L11 13.2V3h1zM5 19h14v2H5v-2z"/></svg>
            <?= $e($t('快速导入到 F-Droid')) ?>
          </a>
        <?php endif; ?>
        <?php if ($importUrl !== ''): ?>
          <button class="btn" type="button" data-copy="<?= $e($importUrl) ?>"><?= $e($t('复制导入链接')) ?></button>
        <?php endif; ?>
        <button class="btn btn-ghost" type="button" data-copy="<?= $e($url) ?>"><?= $e($t('复制源地址')) ?></button>
        <?php if ($repoWebsite !== ''): ?>
          <a class="btn btn-ghost" href="<?= $e($repoWebsite) ?>" rel="noopener" target="_blank"><?= $e($t('官方网站')) ?></a>
        <?php endif; ?>
        <a class="btn btn-ghost btn-small" href="<?= $e($apiUrl) ?>"><?= $e($t('JSON')) ?></a>
        <a class="btn btn-ghost btn-small" href="<?= $e($buildUrl(['refresh' => '1'])) ?>" title="<?= $e($t('重新从源下载索引并校验 sha256')) ?>"><?= $e($t('刷新')) ?></a>
      </div>
      <?php if ($importUrl !== ''): ?>
        <div class="quick-import">
          <span class="quick-import-label"><?= $e($t('快速导入链接')) ?></span>
          <a class="quick-import-url" href="<?= $e($importUrl) ?>" rel="noopener"><?= $e($importUrl) ?></a>
          <span class="muted quick-import-hint"><?= $e($t('点击后自动打开 F-Droid 并添加此源；也可复制到手机浏览器打开。')) ?></span>
        </div>
      <?php endif; ?>
      <div class="repo-address-row">
        <code class="repo-address"><?= $e($url) ?></code>
        <?php if ($repoFingerprint !== ''): ?>
          <span class="repo-fingerprint" title="<?= $e($t('签名证书指纹')) ?>">SHA-256: <code><?= $e($repoFingerprint) ?></code></span>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <dl class="repo-stats">
    <div><dt><?= $e($t('应用数')) ?></dt><dd><?= $e(number_format((int) $facets['total'])) ?></dd></div>
    <div><dt><?= $e($t('分类')) ?></dt><dd><?= $e(count($facets['categories'])) ?></dd></div>
    <div><dt><?= $e($t('最近更新')) ?></dt><dd><?= $e($ts ? gmdate('Y-m-d', (int) floor($ts / 1000)) : '—') ?></dd></div>
    <div><dt><?= $e($t('索引体积')) ?></dt><dd><?= $e(isset($facts['index_size']) && $facts['index_size'] ? \FdroidWeb\Core\Filesystem::humanSize((int) $facts['index_size']) : '—') ?></dd></div>
  </dl>
</section>

<details class="panel source-details">
  <summary><?= $e($t('源信息与校验')) ?></summary>
  <div class="source-details-body">
    <dl class="kv-grid">
      <div><dt><?= $e($t('源地址')) ?></dt><dd><code><?= $e($url) ?></code></dd></div>
      <div><dt><?= $e($t('索引地址')) ?></dt><dd><code><?= $e($facts['index_url'] ?? '') ?></code></dd></div>
      <div><dt><?= $e($t('索引 SHA-256')) ?></dt><dd><code class="break"><?= $e($facts['index_sha256'] ?? '') ?></code></dd></div>
      <div><dt><?= $e($t('仓库地址（address）')) ?></dt><dd><code><?= $e($facts['address'] ?? '—') ?></code></dd></div>
      <div><dt><?= $e($t('Web 基地址')) ?></dt><dd><code><?= $e($facts['web_base_url'] ?? '—') ?></code></dd></div>
      <div><dt><?= $e($t('包数量（索引声明）')) ?></dt><dd><?= $e(number_format((int) ($facts['num_packages'] ?? 0))) ?></dd></div>
      <div><dt><?= $e($t('索引版本（时间戳，毫秒）')) ?></dt><dd><?= $e(isset($facts['timestamp']) && $facts['timestamp'] ? (string) $facts['timestamp'] : '—') ?></dd></div>
      <div><dt><?= $e($t('发布渠道')) ?></dt><dd><?= $e(implode(', ', $facts['release_channels'] ?? []) ?: '—') ?></dd></div>
    </dl>
    <?php if (!empty($facts['mirrors'])): ?>
      <h3><?= $e($t('镜像')) ?></h3>
      <ul class="mirror-list">
        <?php foreach ($facts['mirrors'] as $mirror): ?>
          <li>
            <button type="button" class="link-button" data-copy="<?= $e($mirror['url']) ?>" title="<?= $e($t('点击复制')) ?>"><code><?= $e($mirror['url']) ?></code></button>
            <?php if (!empty($mirror['isPrimary'])): ?><span class="badge"><?= $e($t('主镜像')) ?></span><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</details>

<section class="controls panel">
  <form class="filter-form" action="<?= $e($sourcePath) ?>" method="get">
    <?php if ($repoKey === null): ?>
      <input type="hidden" name="<?= $e($repoField) ?>" value="<?= $e($repoValue) ?>">
    <?php endif; ?>
    <?php if (($result['anti_mode'] ?? 'any') === 'clean'): ?>
      <input type="hidden" name="anti_mode" value="clean">
    <?php endif; ?>
    <div class="filter-row">
      <div class="filter-group grow">
        <label for="f-q"><?= $e($t('关键词')) ?></label>
        <input id="f-q" type="search" name="q" value="<?= $e($result['q']) ?>" placeholder="<?= $e($t('名称、包名、摘要、描述…')) ?>">
      </div>
      <div class="filter-group">
        <label for="f-cat"><?= $e($t('分类')) ?></label>
        <select id="f-cat" name="category">
          <option value=""><?= $e($t('全部分类')) ?></option>
          <?php foreach ($category_options as $key => $c): ?>
            <option value="<?= $e($key) ?>"<?= $result['category'] === (string) $key ? ' selected' : '' ?>><?= $e($c['name']) ?> (<?= $e((int) $c['count']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filter-group">
        <label for="f-anti"><?= $e($t('抗特性')) ?></label>
        <select id="f-anti" name="anti">
          <option value=""><?= $e($t('不筛选')) ?></option>
          <?php foreach ($anti_details as $a): ?>
            <?php $isSel = in_array($a['key'], $result['anti'], true); ?>
            <option value="<?= $e($a['key']) ?>"<?= $isSel ? ' selected' : '' ?>><?= $e($a['name']) ?> (<?= $e((int) ($facets['antiFeatures'][$a['key']]['count'] ?? 0)) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filter-group">
        <label for="f-anti-mode"><?= $e($t('抗特性模式')) ?></label>
        <select id="f-anti-mode" name="anti_mode">
          <option value="any"<?= $result['anti_mode'] === 'any' ? ' selected' : '' ?>><?= $e($t('包含所选')) ?></option>
          <option value="all"<?= $result['anti_mode'] === 'all' ? ' selected' : '' ?>><?= $e($t('同时包含')) ?></option>
          <option value="none"<?= $result['anti_mode'] === 'none' ? ' selected' : '' ?>><?= $e($t('不含所选抗特性')) ?></option>
        </select>
      </div>
      <div class="filter-group">
        <label for="f-license"><?= $e($t('许可证')) ?></label>
        <select id="f-license" name="license">
          <option value=""><?= $e($t('全部')) ?></option>
          <?php foreach ($license_options as $lic => $licCount): ?>
            <option value="<?= $e($lic) ?>"<?= $result['license'] === (string) $lic ? ' selected' : '' ?>><?= $e($lic) ?> (<?= $e($licCount) ?>)</option>
          <?php endforeach; ?>
          <option value="other"<?= $result['license'] === 'other' ? ' selected' : '' ?>><?= $e($t('其他')) ?></option>
        </select>
      </div>
      <div class="filter-group">
        <label for="f-sort" title="<?= $e($t('热门排序基于索引内更新活跃度与版本数估算，不含下载量数据')) ?>"><?= $e($t('排序')) ?></label>
        <select id="f-sort" name="sort" title="<?= $e($t('热门排序基于索引内更新活跃度与版本数估算，不含下载量数据')) ?>">
          <?php foreach ($sort_options as $key => $label): ?>
            <option value="<?= $e($key) ?>"<?= $result['sort'] === $key ? ' selected' : '' ?>><?= $e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filter-group">
        <label for="f-per"><?= $e($t('每页')) ?></label>
        <select id="f-per" name="per_page">
          <?php foreach ([12, 30, 60, 120] as $n): ?>
            <option value="<?= $n ?>"<?= (int) $result['per_page'] === $n ? ' selected' : '' ?>><?= $n ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filter-actions">
        <button class="btn btn-primary" type="submit"><?= $e($t('筛选')) ?></button>
        <a class="btn" href="<?= $e($sourcePath) ?>"><?= $e($t('重置')) ?></a>
      </div>
    </div>
  </form>
  <p class="mode-tip muted">
    <?php if ($result['anti_mode'] === 'clean'): ?>
      <?= $e($t('当前处于“没有任何抗特性”模式：只显示不含任何抗特性的应用。')) ?>
      <a href="<?= $e($sourcePath) ?>"><?= $e($t('退出该模式')) ?></a>
    <?php else: ?>
      <a href="<?= $e($sourcePath . '?' . http_build_query(['anti_mode' => 'clean'])) ?>"><?= $e($t('只看没有任何抗特性的应用')) ?> →</a>
    <?php endif; ?>
  </p>
</section>

<section class="results-head">
  <p class="results-count" role="status">
    <?php if ($result['q'] !== ''): ?>
      <?= $e($t('找到 {count} 个与“{q}”匹配的应用', ['count' => number_format((int) $result['total']), 'q' => $result['q']])) ?>
    <?php else: ?>
      <?= $e($t('共 {count} 个应用', ['count' => number_format((int) $result['total'])])) ?>
    <?php endif; ?>
  </p>
  <div class="view-note muted"><?= $e($t('第 {page} / {pages} 页', ['page' => $result['page'], 'pages' => $result['pages']])) ?></div>
</section>

<?php if ($items === []): ?>
  <div class="empty panel">
    <h2><?= $e($t('没有匹配的应用')) ?></h2>
    <p><?= $e($t('试试更换关键词、清除筛选条件，或确认该源是否包含应用。')) ?></p>
    <a class="btn" href="<?= $e($sourcePath) ?>"><?= $e($t('清除筛选')) ?></a>
  </div>
<?php else: ?>
  <ul class="app-grid">
    <?php foreach ($items as $item): ?>
      <?= $render('partials/app_card', ['item' => $item, 'url' => $url, 'repo_key' => $repoKey, 'info' => $info, 'p' => $p, 'preferred' => $preferred]) ?>
    <?php endforeach; ?>
  </ul>
  <?php if ($result['pages'] > 1): ?>
    <?= $render('partials/pagination', ['result' => $result, 'buildUrl' => $buildUrl, 'p' => $p, 'locale' => $locale, 'app' => $app]) ?>
  <?php endif; ?>
<?php endif; ?>
<?php
$main = ob_get_clean();
require __DIR__ . '/layout.php';
