<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/src/SchematicParser.php';
require_once __DIR__ . '/src/CommunityStore.php';

$config = ContentStore::load();
$site = $config['site'];
$server = $config['server'];
$hero = $config['hero'] ?? [];
$statements = $config['statements'] ?? [];

$starterIsland = null;
try {
    $starterIsland = SchematicParser::loadCached(
        (string) $config['schematic']['path'],
        __DIR__ . '/storage/cache/island.json'
    );
} catch (Throwable) {
    $starterIsland = ['palette' => [], 'blocks' => []];
}

$recentPosts = CommunityStore::listPosts(null, 1, 4)['items'];

$slides = [
    [
        'eyebrow' => (string) ($hero['eyebrow'] ?? 'FSGMC.NET · JAVA EDITION'),
        'title'   => (string) ($hero['headline'] ?? '纯粹的 粘液空岛。'),
        'desc'    => (string) ($hero['subtitle'] ?? ''),
        'is_hero' => true,
    ],
];
foreach (array_slice($statements, 0, 3) as $st) {
    $slides[] = [
        'eyebrow' => (string) ($st['eyebrow'] ?? ''),
        'title'   => (string) ($st['title'] ?? ''),
        'desc'    => (string) ($st['desc'] ?? ''),
        'is_hero' => false,
    ];
}

renderSiteHeader($config, 'home');
?>

<!-- ==================== 顶部 400vh Sticky 穿梭演进剧场（极深纯净黑曜石底色，零粒子噪点） ==================== -->
<section class="hero-theater" id="hero-theater">
  <div class="theater-sticky" id="top">
    <canvas id="skyblock-canvas" aria-hidden="true"></canvas>

    <!-- 上半屏纯净留白：随滚动平滑切换 4 幕标题 -->
    <div class="theater-overlay">
      <div class="slide-stack">
        <?php foreach ($slides as $idx => $sl): ?>
          <div class="hero-slide<?= $idx === 0 ? ' is-active' : '' ?>" style="<?= $idx === 0 ? 'opacity:1;transform:none;' : '' ?>">
            <?php if ($sl['eyebrow'] !== ''): ?>
              <p class="slide-eyebrow"><?= e($sl['eyebrow']) ?></p>
            <?php endif; ?>

            <?php if (!empty($sl['is_hero'])): ?>
              <h1><?= renderBreathingHeading($sl['title']) ?></h1>
              <p><?= e($sl['desc']) ?></p>
              <div class="slide-cta">
                <button
                  type="button"
                  class="btn btn-solid"
                  data-copy="<?= e((string) $server['address']) ?>"
                  data-copy-label="服务器地址"
                >
                  复制 <?= e((string) $server['address']) ?>
                </button>
                <a class="link-more" href="#content-start">向下探索 ↓</a>
              </div>
            <?php else: ?>
              <h2><?= renderBreathingHeading($sl['title']) ?></h2>
              <p><?= e($sl['desc']) ?></p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- 底部可点击幕次进度指示器 -->
    <div class="theater-progress" aria-label="滚动画幕进度">
      <?php foreach ($slides as $i => $_): ?>
        <button type="button" class="prog-tick" aria-label="跳转至第 <?= $i + 1 ?> 幕">
          <span class="prog-tick-fill"></span>
        </button>
      <?php endforeach; ?>
      <span class="scroll-hint-text">SCROLL</span>
    </div>
  </div>
</section>

<!-- ==================== 正文实心深色 Bento 内容区 ==================== -->
<main class="home-content" id="content-start">
  <!-- 01. 实时服务器脉搏 Bento 卡片 -->
  <section class="section">
    <div class="container reveal-up">
      <div class="section-head">
        <div>
          <h2>实时运行脉搏</h2>
          <p class="section-sub">由服务端插件与状态协议实时驱动，透明展示每一刻性能表现。</p>
        </div>
        <a class="link-more" href="/status.php">查看监控趋势 ›</a>
      </div>

      <div class="pulse-grid">
        <div class="pulse-cell">
          <span class="pulse-label">当前在线</span>
          <span class="pulse-val" id="pulse-online">—</span>
          <span class="pulse-note"><?= e((string) $server['version_label']) ?></span>
        </div>
        <div class="pulse-cell">
          <span class="pulse-label">实时 TPS</span>
          <span class="pulse-val" id="pulse-tps">—</span>
          <span class="pulse-note">目标满帧 20.00</span>
        </div>
        <div class="pulse-cell">
          <span class="pulse-label">单刻耗时 MSPT</span>
          <span class="pulse-val" id="pulse-mspt">—</span>
          <span class="pulse-note">低于 50ms 即稳定满刻</span>
        </div>
        <div class="pulse-cell">
          <span class="pulse-label">今日活跃玩家 (DAU)</span>
          <span class="pulse-val" id="pulse-dau">—</span>
          <span class="pulse-note">独立 UUID 去重统计</span>
        </div>
      </div>
    </div>
  </section>

  <!-- 02. 核心特色与粘液科技生态 Bento -->
  <section class="section">
    <div class="container reveal-up">
      <div class="section-head">
        <div>
          <h2>全系 <span class="sf-breath">粘液科技</span> 体验</h2>
          <p class="section-sub">平衡调校的附属矩阵与纯粹空岛环境，免装任何客户端 Mod。</p>
        </div>
        <a class="link-more" href="/leaderboard.php">查看空岛排行 ›</a>
      </div>

      <div class="feature-grid">
        <?php foreach ($config['features'] as $idx => $feat): ?>
          <article class="feature-cell">
            <span class="feature-num"><?= e((string) ($feat['index'] ?? sprintf('%02d', $idx + 1))) ?> · <?= e((string) ($feat['tag'] ?? '')) ?></span>
            <h3><?= e((string) ($feat['title'] ?? '')) ?></h3>
            <p><?= e((string) ($feat['desc'] ?? '')) ?></p>
          </article>
        <?php endforeach; ?>
      </div>

      <div class="addon-strip">
        <?php foreach ($config['addons'] as $addon): ?>
          <div class="addon-row">
            <div class="addon-row-head">
              <strong><?= e((string) ($addon['name'] ?? '')) ?></strong>
              <span><?= e((string) ($addon['category'] ?? '')) ?></span>
            </div>
            <p><?= e((string) ($addon['desc'] ?? '')) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- 03. 最新公告 & 玩家社区热帖 -->
  <section class="section">
    <div class="container reveal-up">
      <div class="dual-grid">
        <div>
          <div class="section-head" style="margin-bottom:20px;">
            <h2 style="font-size:1.45rem;">最新公告</h2>
          </div>
          <div class="list-clean">
            <?php foreach ($config['announcements'] as $item): ?>
              <article class="list-item">
                <div class="list-item-main">
                  <h4><?= e((string) ($item['title'] ?? '')) ?></h4>
                  <p><?= e((string) ($item['desc'] ?? '')) ?></p>
                </div>
                <span class="list-meta"><?= e((string) ($item['date'] ?? '')) ?></span>
              </article>
            <?php endforeach; ?>
          </div>
        </div>

        <div>
          <div class="section-head" style="margin-bottom:20px;">
            <h2 style="font-size:1.45rem;">玩家社区动态</h2>
            <a class="link-more" href="/post-create.php">+ 发布新帖 ›</a>
          </div>
          <div class="list-clean">
            <?php foreach ($recentPosts as $post): ?>
              <a class="list-item" href="/community.php?id=<?= (int) $post['id'] ?>">
                <div class="list-item-main">
                  <h4><?= e((string) $post['title']) ?></h4>
                  <p><?= e((string) $post['author_name']) ?> · <?= (int) $post['reply_count'] ?> 条回复</p>
                </div>
                <span class="list-meta"><?= e(formatTimeAgo((int) $post['last_reply_at'])) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 04. 常用指令速查 & 折叠社区公约 -->
  <section class="section">
    <div class="container reveal-up">
      <div class="dual-grid">
        <div>
          <h3 style="margin:0 0 18px;font-size:1.25rem;letter-spacing:-0.02em;">常用指令 · 点击复制</h3>
          <div class="list-clean">
            <?php foreach ($config['commands'] as $cmd): ?>
              <button
                type="button"
                class="cmd-btn-row"
                data-copy="<?= e((string) ($cmd['cmd'] ?? '')) ?>"
                data-copy-label="指令"
              >
                <code><?= e((string) ($cmd['cmd'] ?? '')) ?></code>
                <span><?= e((string) ($cmd['desc'] ?? '')) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>

        <div>
          <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:18px;">
            <h3 style="margin:0;font-size:1.25rem;letter-spacing:-0.02em;">服务器公约</h3>
            <a class="link-more" href="/banlist.php" style="font-size:0.82rem;">封禁公示 ›</a>
          </div>
          <div class="list-clean">
            <?php foreach ($config['rules'] as $idx => $rule): ?>
              <details class="acc-item"<?= $idx === 0 ? ' open' : '' ?>>
                <summary>
                  <span><?= e((string) ($rule['title'] ?? '')) ?></span>
                  <span class="acc-plus" aria-hidden="true">+</span>
                </summary>
                <p class="acc-body"><?= e((string) ($rule['desc'] ?? '')) ?></p>
              </details>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </section>
</main>

<!-- 底部触发的纯净 3D 预览控制栏 -->
<div class="preview-bar" aria-label="3D 预览控制">
  <label for="preview-slider">拖拽旋转 · 滚轮缩放</label>
  <input class="preview-slider" id="preview-slider" type="range" min="0" max="100" value="100" aria-label="演化进度">
  <button type="button" class="btn btn-solid btn-sm" id="exit-preview">退出预览</button>
</div>

<script>
  window.__FSGMC_ISLAND__ = <?= json_encode($starterIsland, JSON_UNESCAPED_UNICODE) ?>;
</script>

<?php renderSiteFooter($config, true); ?>
