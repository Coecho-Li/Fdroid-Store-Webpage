<?php
/**
 * 应用详情页。
 * 变量：$app（模型）, $info, $repo_name, $url, $pkg_id, $from_cache, $stale, $e, $t, $tn, $render, $basePath
 */
/** @var callable $e */
/** @var callable $t */
/** @var array<string,mixed> $app */
$p = $basePath ?? '';
$repoUrl = $url;
$repoKey = isset($repo_key) && $repo_key !== '' ? (string) $repo_key : null;
$sourcePath = $repoKey !== null ? $p . '/source/' . rawurlencode($repoKey) : $p . '/source';
$repoSelector = $repoKey !== null ? ['repo' => $repoKey] : ['url' => $repoUrl];
$detailUrl = static function (string $a, array $extra = []) use ($p, $repoKey, $sourcePath, $repoUrl): string {
    if ($repoKey !== null) {
        return $sourcePath . '/app/' . rawurlencode($a) . ($extra !== [] ? '?' . http_build_query($extra) : '');
    }
    return $p . '/source/app?' . http_build_query(['url' => $repoUrl, 'id' => $a] + $extra);
};
$appLink = static fn(array $extra = []): string => $detailUrl((string) $app['id'], $extra);
$icon = $app['icon'] ?? null;
$iconHref = null;
if (is_array($icon) && isset($icon['name']) && trim((string) $icon['name']) !== '') {
    $iconName = trim((string) $icon['name']);
    $remote = preg_match('#^https?://#i', $iconName)
        ? $iconName
        : (!empty($app['apkBase']) ? $app['apkBase'] . '/' . ltrim($iconName, '/') : '');
    if ($remote !== '') {
        $iconHref = $remote;
    }
}
$latest = $app['latest'];
$deviceLabels = $app['device_labels'] ?? ['phone' => $t('手机截图')];
$isLocalized = ($app['localized_lang'] ?? '') !== '' && !in_array($app['localized_lang'], ['en-US', 'en', 'en-GB'], true);
$categories = $app['categories'];
$antiFeatures = $app['antiFeatures'];
$versions = $app['versions'];
$screenshots = $app['screenshots'];
$links = $app['links'];
$funding = $app['funding'];
$donate = $app['donate'];
$descHtml = $app['description_html'];
$apkHref = static function (?string $name) use ($app): ?string {
    if ($name === null || $name === '' || empty($app['apkBase'])) {
        return null;
    }
    return rtrim((string) $app['apkBase'], '/') . '/' . ltrim($name, '/');
};
ob_start();
?>
<nav class="breadcrumb" aria-label="<?= $e($t('面包屑导航')) ?>">
  <a href="<?= $e($p) ?>/"><?= $e($t('首页')) ?></a><span aria-hidden="true">/</span>
  <a href="<?= $e($sourcePath) ?>"><?= $e($repo_name) ?></a><span aria-hidden="true">/</span>
  <span aria-current="page"><?= $e($app['name']) ?></span>
</nav>

<article class="app-detail">
  <header class="app-hero panel">
    <div class="app-hero-icon">
      <?php if ($iconHref !== null): ?>
        <img src="<?= $e($iconHref) ?>" alt="" width="128" height="128" decoding="async" onerror="this.onerror=null;this.src='<?= $e($p) ?>/assets/img/app-placeholder.svg'">
      <?php else: ?>
        <img src="<?= $e($p) ?>/assets/img/app-placeholder.svg" alt="" width="128" height="128">
      <?php endif; ?>
    </div>
    <div class="app-hero-body">
      <h1>
        <?= $e($app['name']) ?>
        <?php if ($isLocalized): ?><span class="badge badge-i18n" title="<?= $e($t('当前语言：{lang}', ['lang' => $app['localized_lang']])) ?>"><?= $e($app['localized_lang']) ?></span><?php endif; ?>
      </h1>
      <p class="app-id-line">
        <code><?= $e($app['id']) ?></code>
        <button class="btn btn-small btn-ghost" type="button" data-copy="<?= $e($app['id']) ?>"><?= $e($t('复制包名')) ?></button>
      </p>
      <?php if (!empty($app['summary'])): ?>
        <p class="app-lead"><?= $e($app['summary']) ?></p>
      <?php endif; ?>
      <div class="app-chips">
        <?php if ($latest !== null && !empty($latest['versionName'])): ?>
          <span class="chip chip-strong">v<?= $e($latest['versionName']) ?> <span class="muted">(<?= $e($latest['versionCode']) ?>)</span></span>
        <?php endif; ?>
        <?php if ($latest !== null && !empty($latest['size'])): ?>
          <span class="chip"><?= $e(\FdroidWeb\Core\Filesystem::humanSize((int) $latest['size'])) ?></span>
        <?php endif; ?>
        <?php if (!empty($app['license'])): ?>
          <span class="chip" title="<?= $e($t('许可证')) ?>"><?= $e($app['license']) ?></span>
        <?php endif; ?>
        <?php if (!empty($app['lastUpdated'])): ?>
          <span class="chip" title="<?= $e($t('最近更新')) ?>"><?= $e($t('更新于 {date}', ['date' => gmdate('Y-m-d', (int) floor($app['lastUpdated'] / 1000))])) ?></span>
        <?php endif; ?>
        <?php if (!empty($app['added'])): ?>
          <span class="chip"><?= $e($t('收录于 {date}', ['date' => gmdate('Y-m-d', (int) floor($app['added'] / 1000))])) ?></span>
        <?php endif; ?>
        <?php foreach ($categories as $c): ?>
          <a class="chip chip-cat" href="<?= $e($sourcePath . '?' . http_build_query(['category' => $c['key']])) ?>"><?= $e($c['name']) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="app-download">
        <a class="btn" href="market://details?id=<?= $e(rawurlencode((string) $app['id'])) ?>" rel="nofollow noopener" title="<?= $e($t('在 F-Droid 客户端中查看此应用')) ?>">
          <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2h10a2 2 0 012 2v16a2 2 0 01-2 2H7a2 2 0 01-2-2V4a2 2 0 012-2zm0 2v16h10V4H7zm5 13a1 1 0 110 2 1 1 0 010-2z"/></svg>
          <?= $e($t('在 F-Droid 中打开')) ?>
        </a>
        <?php if ($latest !== null && ($apk = $apkHref($latest['apkName'])) !== null): ?>
          <a class="btn btn-primary" href="<?= $e($apk) ?>" rel="nofollow noopener" download>
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 3h2v10.2l3.6-3.6 1.4 1.4-6 6-6-6 1.4-1.4L11 13.2V3zM4 19h16v2H4v-2z"/></svg>
            <?= $e($t('下载 APK')) ?> · <?= $e(\FdroidWeb\Core\Filesystem::humanSize((int) ($latest['size'] ?? 0))) ?>
          </a>
          <?php if (!empty($latest['sha256'])): ?>
            <span class="hash" title="<?= $e($t('APK SHA-256')) ?>">SHA-256 <code><?= $e($latest['sha256']) ?></code></span>
          <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($app['webUrl'])): ?>
          <a class="btn btn-small btn-ghost" href="<?= $e($app['webUrl']) ?>" rel="nofollow noopener"><?= $e($t('在 Web 上查看')) ?></a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <?php if (!empty($app['featureGraphic']) && (!empty($app['apkBase']) || str_starts_with((string) ($app['featureGraphic']['name'] ?? ''), 'http'))): ?>
    <?php $fgName = (string) $app['featureGraphic']['name']; $fgRemote = preg_match('#^https?://#i', $fgName) ? $fgName : $app['apkBase'] . '/' . ltrim($fgName, '/'); ?>
    <figure class="app-feature">
      <img src="<?= $e($fgRemote) ?>" alt="<?= $e($t('特色图片：{name}', ['name' => $app['name']])) ?>" loading="lazy" decoding="async" onerror="this.style.display='none'">
    </figure>
  <?php endif; ?>

  <div class="app-columns">
    <div class="app-main-col">
      <section class="panel">
        <h2><?= $e($t('应用描述')) ?></h2>
        <?php if (!empty($descHtml) && (!empty($app['description']) || true)): ?>
          <div class="description"><?= $descHtml ?></div>
        <?php else: ?>
          <p class="muted"><?= $e($t('该应用没有提供描述。')) ?></p>
        <?php endif; ?>
      </section>

      <?php if ($screenshots !== []): ?>
        <section class="panel">
          <h2><?= $e($t('截图')) ?></h2>
          <?php foreach ($screenshots as $type => $files): ?>
            <h3 class="screenshot-type"><?= $e($deviceLabels[$type] ?? $type) ?></h3>
            <div class="screenshot-strip" data-carousel>
              <?php foreach ($files as $i => $f): ?>
                <?php $shotName = (string) $f['name']; $remote = preg_match('#^https?://#i', $shotName) ? $shotName : $app['apkBase'] . '/' . ltrim($shotName, '/'); ?>
                <a class="screenshot" href="<?= $e($remote) ?>" target="_blank" rel="noopener">
                  <img src="<?= $e($remote) ?>" alt="<?= $e($t('截图 {n}', ['n' => $i + 1])) ?>" loading="lazy" decoding="async">
                </a>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </section>
      <?php endif; ?>

      <?php if ($versions !== []): ?>
        <section class="panel">
          <h2><?= $e($t('版本历史')) ?> <span class="badge"><?= $e($tn('{count} 个版本', '{count} 个版本', count($versions))) ?></span></h2>
          <ol class="version-list">
            <?php foreach ($versions as $idx => $v): ?>
              <?php $apk = $apkHref($v['apkName']); ?>
              <li class="version-item">
                <div class="version-head">
                  <div>
                    <strong class="version-name">v<?= $e($v['versionName'] ?? '?') ?></strong>
                    <span class="muted">(<?= $e($v['versionCode']) ?>)</span>
                    <?php if ($idx === 0): ?><span class="badge badge-fresh"><?= $e($t('最新')) ?></span><?php endif; ?>
                    <?php foreach ($v['channels'] as $ch): ?><span class="badge badge-channel"><?= $e($info->releaseChannelName((string) $ch, $i18n->androidTags())) ?></span><?php endforeach; ?>
                  </div>
                  <div class="version-actions">
                    <?php if ($v['size']): ?><span class="muted"><?= $e(\FdroidWeb\Core\Filesystem::humanSize((int) $v['size'])) ?></span><?php endif; ?>
                    <?php if ($apk !== null): ?>
                      <a class="btn btn-small" href="<?= $e($apk) ?>" rel="nofollow noopener" download><?= $e($t('APK')) ?></a>
                    <?php endif; ?>
                  </div>
                </div>
                <div class="version-meta">
                  <?php if ($v['added']): ?><span><?= $e($t('发布于 {date}', ['date' => gmdate('Y-m-d', (int) floor($v['added'] / 1000))])) ?></span><?php endif; ?>
                  <?php if ($v['minSdk'] !== null): ?><span><?= $e($t('minSdk {v}', ['v' => $v['minSdk']])) ?></span><?php endif; ?>
                  <?php if ($v['targetSdk'] !== null): ?><span><?= $e($t('targetSdk {v}', ['v' => $v['targetSdk']])) ?></span><?php endif; ?>
                  <?php if ($v['nativecode'] !== []): ?><span><?= $e($t('架构')) ?>: <?= $e(implode(', ', $v['nativecode'])) ?></span><?php endif; ?>
                  <code class="sha"><?= $e($v['sha256']) ?></code>
                </div>
                <?php if (!empty($v['whatsNew'])): ?>
                  <details class="whatsnew"<?= $idx === 0 ? ' open' : '' ?>>
                    <summary><?= $e($t('更新内容')) ?></summary>
                    <pre class="whatsnew-text"><?= $e($v['whatsNew']) ?></pre>
                  </details>
                <?php endif; ?>
                <details class="version-more">
                  <summary><?= $e($t('权限与签名信息')) ?> (<?= $e(count($v['permissions'])) ?>)</summary>
                  <div class="version-more-body">
                    <dl class="kv-grid compact">
                      <?php if ($v['signers'] !== []): ?>
                        <div><dt><?= $e($t('签名者 SHA-256')) ?></dt><dd><?php foreach ($v['signers'] as $s): ?><code class="break"><?= $e($s) ?></code> <?php endforeach; ?></dd></div>
                      <?php endif; ?>
                      <?php if (!empty($app['preferredSigner'])): ?>
                        <div><dt><?= $e($t('首选签名者')) ?></dt><dd><code class="break"><?= $e($app['preferredSigner']) ?></code></dd></div>
                      <?php endif; ?>
                    </dl>
                    <?php if ($v['permissions'] !== []): ?>
                      <ul class="permission-list">
                        <?php foreach ($v['permissions'] as $perm): ?>
                          <li><code><?= $e($perm['name']) ?></code><?php if ($perm['sdk23']): ?> <span class="badge">SDK 23+</span><?php endif; ?><?php if ($perm['maxSdk'] !== null): ?> <span class="badge">maxSdk <?= $e($perm['maxSdk']) ?></span><?php endif; ?></li>
                        <?php endforeach; ?>
                      </ul>
                    <?php endif; ?>
                    <?php if ($v['features'] !== []): ?>
                      <p class="muted"><?= $e($t('特性')) ?>: <?= $e(implode(', ', array_map(static fn($f) => is_array($f) ? (string) ($f['name'] ?? json_encode($f)) : (string) $f, $v['features']))) ?></p>
                    <?php endif; ?>
                  </div>
                </details>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>
      <?php endif; ?>
    </div>

    <aside class="app-side-col">
      <?php if ($antiFeatures !== []): ?>
        <section class="panel panel-warn">
          <h2><?= $e($t('反特性')) ?></h2>
          <ul class="anti-list">
            <?php foreach ($antiFeatures as $a): ?>
              <li>
                <strong><?= $e($a['name']) ?></strong>
                <?php if (!empty($a['description'])): ?><p><?= $e($a['description']) ?></p><?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </section>
      <?php endif; ?>

      <section class="panel">
        <h2><?= $e($t('信息')) ?></h2>
        <dl class="kv-grid compact">
          <?php if (!empty($app['authorName'])): ?>
            <div><dt><?= $e($t('作者')) ?></dt><dd><?= $e($app['authorName']) ?><?php if (!empty($app['authorEmail'])): ?> · <a href="mailto:<?= $e($app['authorEmail']) ?>"><?= $e($app['authorEmail']) ?></a><?php endif; ?></dd></div>
          <?php endif; ?>
          <?php if (!empty($app['authorWebSite'])): ?>
            <div><dt><?= $e($t('作者网站')) ?></dt><dd><a href="<?= $e($app['authorWebSite']) ?>" rel="nofollow noopener" target="_blank"><?= $e($app['authorWebSite']) ?></a></dd></div>
          <?php endif; ?>
          <?php if (!empty($app['license'])): ?>
            <div><dt><?= $e($t('许可证')) ?></dt><dd><?= $e($app['license']) ?></dd></div>
          <?php endif; ?>
          <?php if ($app['available_langs'] !== []): ?>
            <div><dt><?= $e($t('应用内翻译语言')) ?></dt><dd class="lang-tags"><?php foreach (array_slice($app['available_langs'], 0, 24) as $al): ?><span class="tag"><?= $e($al) ?></span><?php endforeach; ?><?php if (count($app['available_langs']) > 24): ?><span class="muted">…</span><?php endif; ?></dd></div>
          <?php endif; ?>
        </dl>
      </section>

      <?php if ($links !== []): ?>
        <section class="panel">
          <h2><?= $e($t('链接')) ?></h2>
          <ul class="link-list">
            <?php foreach ($links as $l): ?>
              <li><a href="<?= $e($l['url']) ?>" rel="nofollow noopener" target="_blank"><?= $e($l['label']) ?></a></li>
            <?php endforeach; ?>
            <?php if (!empty($app['webUrl'])): ?>
              <li><a href="<?= $e($app['webUrl']) ?>" rel="nofollow noopener" target="_blank">F-Droid Web</a></li>
            <?php endif; ?>
          </ul>
        </section>
      <?php endif; ?>

      <?php if ($donate !== [] || array_filter($funding)): ?>
        <section class="panel">
          <h2><?= $e($t('支持开发者')) ?></h2>
          <ul class="link-list">
            <?php foreach ($donate as $d): ?>
              <li><a href="<?= $e($d) ?>" rel="nofollow noopener" target="_blank"><?= $e($t('捐赠')) ?>: <?= $e($d) ?></a></li>
            <?php endforeach; ?>
            <?php if (!empty($funding['liberapay'])): ?><li>Liberapay: <a href="<?= $e('https://liberapay.com/' . rawurlencode((string) $funding['liberapay'])) ?>" rel="nofollow noopener" target="_blank"><?= $e($funding['liberapay']) ?></a></li><?php endif; ?>
            <?php if (!empty($funding['openCollective'])): ?><li>Open Collective: <a href="<?= $e('https://opencollective.com/' . rawurlencode((string) $funding['openCollective'])) ?>" rel="nofollow noopener" target="_blank"><?= $e($funding['openCollective']) ?></a></li><?php endif; ?>
            <?php if (!empty($funding['bitcoin'])): ?><li>Bitcoin: <code><?= $e($funding['bitcoin']) ?></code></li><?php endif; ?>
            <?php if (!empty($funding['litecoin'])): ?><li>Litecoin: <code><?= $e($funding['litecoin']) ?></code></li><?php endif; ?>
          </ul>
        </section>
      <?php endif; ?>

      <?php if (!empty($app['video'])): ?>
        <section class="panel">
          <h2><?= $e($t('视频')) ?></h2>
          <p><a href="<?= $e($app['video']) ?>" rel="nofollow noopener" target="_blank"><?= $e($app['video']) ?></a></p>
        </section>
      <?php endif; ?>

      <?php if (!empty($app['promoGraphic']) || !empty($app['tvBanner'])): ?>
        <section class="panel">
          <h2><?= $e($t('宣传图')) ?></h2>
          <?php foreach (['promoGraphic' => $t('宣传图'), 'tvBanner' => $t('TV 横幅')] as $k => $label): ?>
            <?php if (!empty($app[$k]) && !empty($app['apkBase'])): ?>
              <?php $promoName = (string) $app[$k]['name']; $remote = preg_match('#^https?://#i', $promoName) ? $promoName : $app['apkBase'] . '/' . ltrim($promoName, '/'); ?>
              <figure class="promo-figure">
                <img src="<?= $e($remote) ?>" alt="<?= $e($label) ?>" loading="lazy" decoding="async" onerror="this.style.display='none'">
                <figcaption><?= $e($label) ?></figcaption>
              </figure>
            <?php endif; ?>
          <?php endforeach; ?>
        </section>
      <?php endif; ?>

      <section class="panel">
        <h2><?= $e($t('数据')) ?></h2>
        <p><a class="btn btn-small" href="<?= $e($p) ?>/api/package?<?= $e(http_build_query($repoSelector + ['id' => (string) $app['id'], 'lang' => $i18n->current()])) ?>">JSON</a></p>
      </section>
    </aside>
  </div>
</article>
<?php
$main = ob_get_clean();
require __DIR__ . '/layout.php';
