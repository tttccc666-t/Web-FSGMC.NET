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

// 组装顶部 Sticky 剧场随滚动切换的 4 幕标题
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

<!-- ==================== 顶部 400vh Sticky 演进剧场（定轴不乱晃 + 随滚动切换文字） ==================== -->
<section class="hero-theater" id="hero-theater">
  <div class="theater-sticky" id="top">
    <canvas id="skyblock-canvas" aria-hidden="true"></canvas>

    <!-- 上半屏开阔留白：随滚动平滑淡入淡出切换多幕标题 -->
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
                <a class="link-more" href="#content-start">了解详情 ↓</a>
              </div>
            <?php else: ?>
              <h2><?= renderBreathingHeading($sl['title']) ?></h2>
              <p><?= e($sl['desc']) ?></p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- 底部极简滚动幕次进度条 -->
    <div class="theater-progress" aria-hidden="true">
      <?php foreach ($slides as $_): ?>
        <span class="prog-tick"><span class="prog-tick-fill"></span></span>
      <?php endforeach; ?>
      <span class="scroll-hint-text">SCROLL</span>
    </div>
  </div>
</section>

<!-- ==================== 正文实心深色内容区 ==================== -->
<main class="home-content" id="content-start">
  <!-- 01. 实时服务器脉搏条（在线 / TPS / MSPT / 今日活跃 DAU） -->
  <section class="section">
    <div class="container">
      <div class="section-head">
        <div>
          <h2>实时运行脉搏</h2>
          <p class="section-sub">由服务端插件与状态协议实时驱动，透明展示每一刻性能表现。</p>
        </div>
        <a class="link-more" href="/status.php">查看完整监控图表 ›</a>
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
          <span class="pulse-note">低于 50ms 即流畅不掉刻</span>
        </div>
        <div class="pulse-cell">
          <span class="pulse-label">今日活跃玩家 (DAU)</span>
          <span class="pulse-val" id="pulse-dau">—</span>
          <span class="pulse-note">独立 UUID 去重统计</span>
        </div>
      </div>
    </div>
  </section>

  <!-- 02. 核心特色与粘液科技生态 -->
  <section class="section">
    <div class="container">
      <div class="section-head">
        <div>
          <h2>全系 <span class="sf-breath">粘液科技</span> 体验</h2>
          <p class="section-sub">平衡调校的附属矩阵与纯粹空岛环境，免装任何客户端 Mod。</p>
        </div>
        <a class="link-more" href="/account.php">游戏内绑定账号 ›</a>
      </div>

      <div class="feature-grid">
        <?php foreach ($config['features'] as $feat): ?>
          <article class="feature-cell">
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

  <!-- 03. 最新公告 & 玩家社区热帖（全站内置，无需外跳） -->
  <section class="section">
    <div class="container">
      <div class="dual-grid">
        <div>
          <div class="section-head" style="margin-bottom:24px;">
            <h2 style="font-size:1.5rem;">最新公告</h2>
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
          <div class="section-head" style="margin-bottom:24px;">
            <h2 style="font-size:1.5rem;">玩家社区动态</h2>
            <a class="link-more" href="/community.php">进入社区发帖 ›</a>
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
  <section class="section" style="border-bottom:none;">
    <div class="container">
      <div class="dual-grid">
        <div>
          <h3 style="margin:0 0 18px;font-size:1.3rem;">常用指令 · 点击复制</h3>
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
            <h3 style="margin:0;font-size:1.3rem;">服务器公约</h3>
            <a class="link-more" href="/banlist.php" style="font-size:0.82rem;">封禁公示 ›</a>
          </div>
          <div class="list-clean">
            <?php foreach ($config['rules'] as $idx => $rule): ?>
              <details class="acc-item"<?= $idx === 0 ? ' open' : '' ?>>
                <summary>
                  <span><?= e((string) ($rule['title'] ?? '')) ?></span>
                  <span style="color:var(--text-tertiary);">+</span>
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
