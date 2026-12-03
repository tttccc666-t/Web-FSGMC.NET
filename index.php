<?php
declare(strict_types=1);

require_once __DIR__ . '/src/ContentStore.php';
require_once __DIR__ . '/src/SchematicParser.php';

$config = ContentStore::load();
$site   = $config['site'];
$server = $config['server'];
$hero   = $config['hero'] ?? [];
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

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * 渲染二号标题：安全转义后，自动将「粘液科技」包裹呼吸感绿色渐变标签
 */
function renderH2(string $text): string
{
    $safe = e($text);
    return str_replace('粘液科技', '<span class="sf-breath">粘液科技</span>', $safe);
}

$assetVer = '20261203v2';
$faviconSvg = rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">'
    . '<rect width="32" height="32" rx="7" fill="#06080c"/>'
    . '<polygon points="16,5 26,10.5 16,16 6,10.5" fill="#4ade80"/>'
    . '<polygon points="6,10.5 16,16 16,27 6,21.5" fill="#10b981"/>'
    . '<polygon points="26,10.5 16,16 16,27 26,21.5" fill="#047857"/>'
    . '</svg>'
);

$stmt1 = $statements[0] ?? [
    'eyebrow' => 'PURE SKYBLOCK',
    'title'   => '从零开始，构筑无限。',
    'desc'    => '保留最经典的空岛开荒节奏，没有繁杂干扰，让每一次扩建都充满成就感。',
];
$stmt2 = $statements[1] ?? [
    'eyebrow' => 'INDUSTRIAL SCALE',
    'title'   => '自动化工业，由 粘液科技 定义。',
    'desc'    => '能源、货运、机器、魔法与终局奇点。原版客户端免 Mod 直连，即可体验完整工业生态。',
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e((string) $site['title']) ?></title>
  <meta name="description" content="<?= e((string) $site['description']) ?>">
  <meta name="theme-color" content="#06080c">
  <meta property="og:type" content="website">
  <meta property="og:title" content="<?= e((string) $site['title']) ?>">
  <meta property="og:description" content="<?= e((string) $site['description']) ?>">
  <meta property="og:url" content="<?= e((string) $site['url']) ?>">
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<?= $faviconSvg ?>">
  <link rel="stylesheet" href="/assets/css/style.css?v=<?= $assetVer ?>">
</head>
<body>
  <!-- 全屏静默演进 3D 空岛背景 -->
  <canvas id="skyblock-canvas" aria-hidden="true"></canvas>
  <div class="viewport-vignette" aria-hidden="true"></div>

  <!-- 苹果风通栏极简顶栏 -->
  <header class="nav">
    <div class="nav-inner">
      <a class="nav-brand" href="#top">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <polygon points="12,3 21,8 12,13 3,8" fill="#4ade80"/>
          <polygon points="3,8 12,13 12,21 3,16" fill="#10b981"/>
          <polygon points="21,8 12,13 12,21 21,16" fill="#047857"/>
        </svg>
        <span><?= e((string) $site['name']) ?></span>
      </a>

      <nav class="nav-links" aria-label="主导航">
        <a href="#features">特性</a>
        <a href="#ecosystem">粘液生态</a>
        <a href="#guide">指南与公约</a>
        <a href="#community">动态与社区</a>
      </nav>

      <div class="nav-right">
        <span class="nav-status" title="实时在线状态">
          <span class="dot" id="nav-status-dot"></span>
          <span id="nav-status-text">状态同步中</span>
        </span>
        <button
          type="button"
          class="nav-copy"
          data-copy="<?= e((string) $server['address']) ?>"
          data-copy-label="服务器地址"
        >
          <?= e((string) $server['address']) ?>
        </button>
      </div>
    </div>
  </header>

  <main class="page" id="top">
    <!-- ==================== 01. HERO（大留白开屏） ==================== -->
    <section class="canvas-beat">
      <div class="container">
        <div class="beat-copy">
          <p class="eyebrow"><?= e((string) ($hero['eyebrow'] ?? 'MINECRAFT JAVA · SLIMEFUN SKYBLOCK')) ?></p>
          <h1><?= e((string) ($hero['headline'] ?? $site['name'])) ?></h1>
          <p class="lead"><?= e((string) ($hero['subtitle'] ?? '')) ?></p>

          <div class="hero-actions">
            <button
              type="button"
              class="btn-apple"
              data-copy="<?= e((string) $server['address']) ?>"
              data-copy-label="服务器地址"
            >
              复制地址 <?= e((string) $server['address']) ?>
            </button>
            <button type="button" class="link-apple" data-open-join>
              快速加入指南 ›
            </button>
          </div>

          <div class="hero-meta">
            <span id="hero-live-status">正在查询在线状态</span>
            <span id="hero-live-version"><?= e((string) $server['version_label']) ?></span>
            <span><?= e((string) $server['auth_mode']) ?></span>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== 02. 留白幕 1（纯粹排版 + 开放视窗） ==================== -->
    <section class="canvas-beat beat-compact">
      <div class="container">
        <div class="beat-copy align-right reveal">
          <p class="eyebrow"><?= e((string) $stmt1['eyebrow']) ?></p>
          <h2><?= renderH2((string) $stmt1['title']) ?></h2>
          <p class="lead"><?= e((string) $stmt1['desc']) ?></p>
        </div>
      </div>
    </section>

    <!-- ==================== 03. 核心特性（平直极细线分栏） ==================== -->
    <section class="band" id="features">
      <div class="container">
        <div class="band-header reveal">
          <p class="eyebrow">CORE EXPERIENCE</p>
          <h2>当经典空岛遇见 <span class="sf-breath">粘液科技</span></h2>
          <p class="lead">去除繁杂堆砌，把全部算力与设计重心留给最纯粹的空岛生存、精密产线与长期社区体验。</p>
        </div>

        <div class="hairline-grid-2 reveal">
          <?php foreach ($config['features'] as $feat): ?>
            <article class="hairline-cell">
              <div class="cell-meta">
                <strong><?= e((string) ($feat['index'] ?? '')) ?></strong>
                <span><?= e((string) ($feat['tag'] ?? '')) ?></span>
              </div>
              <h3><?= e((string) ($feat['title'] ?? '')) ?></h3>
              <p><?= e((string) ($feat['desc'] ?? '')) ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- ==================== 04. 留白幕 2（开放视窗 + 呼吸标题） ==================== -->
    <section class="canvas-beat beat-compact">
      <div class="container">
        <div class="beat-copy reveal">
          <p class="eyebrow"><?= e((string) $stmt2['eyebrow']) ?></p>
          <h2><?= renderH2((string) $stmt2['title']) ?></h2>
          <p class="lead"><?= e((string) $stmt2['desc']) ?></p>
        </div>
      </div>
    </section>

    <!-- ==================== 05. 粘液生态 + 新手指南、指令与公约 ==================== -->
    <section class="band band-alt" id="ecosystem">
      <div class="container">
        <div class="band-header reveal">
          <p class="eyebrow">SLIMEFUN ECOSYSTEM</p>
          <h2>原版直连的 <span class="sf-breath">粘液科技</span> 生态</h2>
          <p class="lead">精选高口碑 Slimefun 附属组合，兼顾工业深度与服务器长期流畅运行。</p>
        </div>

        <div class="spec-grid-3 reveal">
          <?php foreach ($config['addons'] as $addon): ?>
            <div class="spec-item">
              <div class="spec-head">
                <span class="spec-name"><?= e((string) ($addon['name'] ?? '')) ?></span>
                <span class="spec-cat"><?= e((string) ($addon['category'] ?? '')) ?></span>
              </div>
              <p class="spec-desc"><?= e((string) ($addon['desc'] ?? '')) ?></p>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="editorial-split reveal" id="guide">
          <div>
            <p class="eyebrow">QUICK START</p>
            <h3 class="sub-heading">三分钟启程</h3>
            <div class="step-rows">
              <?php foreach ($config['steps'] as $step): ?>
                <div class="step-row">
                  <span class="step-num"><?= e((string) ($step['num'] ?? '')) ?></span>
                  <div>
                    <h4><?= e((string) ($step['title'] ?? '')) ?></h4>
                    <p><?= e((string) ($step['desc'] ?? '')) ?></p>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <p class="eyebrow">ESSENTIAL COMMANDS</p>
            <div class="cmd-list">
              <?php foreach ($config['commands'] as $cmd): ?>
                <button
                  type="button"
                  class="cmd-row"
                  data-copy="<?= e((string) ($cmd['cmd'] ?? '')) ?>"
                  data-copy-label="指令"
                >
                  <code><?= e((string) ($cmd['cmd'] ?? '')) ?></code>
                  <span><?= e((string) ($cmd['desc'] ?? '')) ?></span>
                  <span class="cmd-copy-hint">复制</span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>

          <div>
            <p class="eyebrow">COMMUNITY CODEX</p>
            <h3 class="sub-heading">服务器公约</h3>
            <div>
              <?php foreach ($config['rules'] as $rule): ?>
                <div class="rule-row">
                  <h4><?= e((string) ($rule['title'] ?? '')) ?></h4>
                  <p><?= e((string) ($rule['desc'] ?? '')) ?></p>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== 06. 留白幕 3（开阔终景 CTA） ==================== -->
    <section class="canvas-beat beat-compact">
      <div class="container">
        <div class="beat-copy align-center reveal">
          <p class="eyebrow">START YOUR JOURNEY</p>
          <h2>加入 <?= e((string) $site['name']) ?></h2>
          <p class="lead">无需整合包，复制服务器地址，立即开启属于你的云端工业纪元。</p>
          <div class="hero-actions" style="justify-content:center;">
            <button
              type="button"
              class="btn-apple"
              data-copy="<?= e((string) $server['address']) ?>"
              data-copy-label="服务器地址"
            >
              复制 <?= e((string) $server['address']) ?>
            </button>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== 07. 实时状态、公告动态与社区入口 ==================== -->
    <section class="band" id="community">
      <div class="container">
        <div class="band-header reveal">
          <p class="eyebrow">LIVE TELEMETRY &amp; NEWS</p>
          <h2>实时状态与最新公告</h2>
        </div>

        <div class="telemetry-strip reveal">
          <div class="t-cell">
            <span class="t-label">运行状态</span>
            <span class="t-val"><span class="dot" id="telemetry-dot"></span><span id="stat-state">检测中</span></span>
          </div>
          <div class="t-cell">
            <span class="t-label">在线玩家</span>
            <span class="t-val" id="stat-online">—</span>
          </div>
          <div class="t-cell">
            <span class="t-label">服务端版本</span>
            <span class="t-val" id="stat-version">—</span>
          </div>
          <div class="t-cell">
            <span class="t-label">查询响应</span>
            <span class="t-val" id="stat-latency">—</span>
          </div>
        </div>

        <div class="motd-line reveal">
          <span id="stat-motd">正在同步服务器 MOTD ...</span>
          <div class="player-tags" id="stat-players-sample"></div>
        </div>

        <div class="news-list reveal">
          <?php foreach ($config['announcements'] as $item): ?>
            <article class="news-row">
              <span class="news-date"><?= e((string) ($item['date'] ?? '')) ?></span>
              <span class="news-tag"><?= e((string) ($item['tag'] ?? 'NOTICE')) ?></span>
              <div class="news-content">
                <h4><?= e((string) ($item['title'] ?? '')) ?></h4>
                <p><?= e((string) ($item['desc'] ?? '')) ?></p>
              </div>
            </article>
          <?php endforeach; ?>
        </div>

        <div class="community-row reveal">
          <?php foreach ($config['community'] as $c): ?>
            <?php if (($c['action'] ?? 'link') === 'copy'): ?>
              <button
                type="button"
                class="comm-item"
                data-copy="<?= e((string) ($c['value'] ?? '')) ?>"
                data-copy-label="<?= e((string) ($c['name'] ?? '')) ?>"
              >
                <div>
                  <div class="comm-title"><?= e((string) ($c['name'] ?? '')) ?></div>
                  <div class="comm-sub"><?= e((string) ($c['label'] ?? '')) ?></div>
                </div>
                <span class="comm-cta">复制 <?= e((string) ($c['value'] ?? '')) ?> ›</span>
              </button>
            <?php else: ?>
              <a
                class="comm-item"
                href="<?= e((string) ($c['value'] ?? '#')) ?>"
                target="_blank"
                rel="noopener noreferrer"
              >
                <div>
                  <div class="comm-title"><?= e((string) ($c['name'] ?? '')) ?></div>
                  <div class="comm-sub"><?= e((string) ($c['label'] ?? '')) ?></div>
                </div>
                <span class="comm-cta">前往访问 ↗</span>
              </a>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- ==================== FOOTER & 底部空岛 3D 预览入口 ==================== -->
    <footer class="footer">
      <div class="container">
        <div class="footer-top">
          <span>FSGMC.NET · <?= e((string) $site['tagline']) ?></span>
          <button type="button" class="preview-trigger" data-open-preview>
            预览空岛 3D 全景 ›
          </button>
        </div>
        <div class="footer-bottom">
          <div>
            <div>© <?= e((string) $site['year']) ?> <?= e((string) $site['name']) ?> · Open-sourced under the MIT License.</div>
            <div style="margin-top:4px;opacity:0.75;">
              Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft.
            </div>
          </div>
          <div class="footer-links">
            <a href="<?= e((string) $site['repo_url']) ?>" target="_blank" rel="noopener noreferrer">GitHub</a>
            <a href="/api/status.php" target="_blank" rel="noopener noreferrer">状态 API</a>
            <a href="/admin/">管理后台</a>
            <a href="#top">回到顶部 ↑</a>
          </div>
        </div>
      </div>
    </footer>
  </main>

  <!-- 纯净 3D 预览控制条（仅在点击底部「预览空岛 3D 全景」后显现） -->
  <div class="preview-bar" aria-label="3D 预览控制">
    <label for="preview-slider">拖拽旋转 · 滚轮缩放</label>
    <input class="preview-slider" id="preview-slider" type="range" min="0" max="100" value="100" aria-label="预览进度">
    <button type="button" class="preview-exit" id="exit-preview">退出预览</button>
  </div>

  <!-- 快速加入弹窗 -->
  <div class="modal-backdrop" id="join-modal" role="dialog" aria-modal="true" aria-labelledby="join-modal-title">
    <div class="modal-sheet">
      <div class="modal-head">
        <h3 id="join-modal-title">加入 <?= e((string) $site['name']) ?></h3>
        <button type="button" class="modal-close" data-close-join aria-label="关闭">×</button>
      </div>
      <div class="step-rows" style="margin-bottom:24px;">
        <?php foreach ($config['steps'] as $step): ?>
          <div class="step-row">
            <span class="step-num"><?= e((string) ($step['num'] ?? '')) ?></span>
            <div>
              <h4><?= e((string) ($step['title'] ?? '')) ?></h4>
              <p><?= e((string) ($step['desc'] ?? '')) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <span style="font-family:var(--font-mono);font-size:0.94rem;color:var(--accent);">
          <?= e((string) $server['address']) ?>
        </span>
        <button
          type="button"
          class="btn-apple"
          data-copy="<?= e((string) $server['address']) ?>"
          data-copy-label="服务器地址"
        >
          复制地址
        </button>
      </div>
    </div>
  </div>

  <div class="toast" id="toast" role="status" aria-live="polite"></div>

  <script>
    window.__FSGMC_ISLAND__ = <?= json_encode($starterIsland, JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script type="module" src="/assets/js/app.js?v=<?= $assetVer ?>"></script>
</body>
</html>
