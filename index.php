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
 * 安全转义标题，并将「粘液科技」与「粘液空岛」渲染为 Apple 级呼吸流光渐变粗体
 */
function renderBreathingHeading(string $text): string
{
    $safe = e($text);
    return preg_replace('/(粘液科技|粘液空岛)/u', '<span class="sf-breath">$1</span>', $safe) ?? $safe;
}

$assetVer = '20261203v3';
$faviconSvg = rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">'
    . '<rect width="32" height="32" rx="7" fill="#05070b"/>'
    . '<polygon points="16,5 26,10.5 16,16 6,10.5" fill="#6ee7b7"/>'
    . '<polygon points="6,10.5 16,16 16,27 6,21.5" fill="#10b981"/>'
    . '<polygon points="26,10.5 16,16 16,27 26,21.5" fill="#047857"/>'
    . '</svg>'
);

$stmtCore = $statements[0] ?? [
    'eyebrow' => 'CORE',
    'title'   => '当经典空岛，遇见 粘液科技。',
    'desc'    => '摒弃繁杂插件堆砌，回归最纯粹的开荒节奏与精密产线美学。',
];
$stmtFinale = $statements[1] ?? [
    'eyebrow' => 'FINALE',
    'title'   => '云端之上，见真章。',
    'desc'    => '复制地址即刻入服，开启长期不删档的粘液空岛旅程。',
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e((string) $site['title']) ?></title>
  <meta name="description" content="<?= e((string) $site['description']) ?>">
  <meta name="theme-color" content="#05070b">
  <meta property="og:type" content="website">
  <meta property="og:title" content="<?= e((string) $site['title']) ?>">
  <meta property="og:description" content="<?= e((string) $site['description']) ?>">
  <meta property="og:url" content="<?= e((string) $site['url']) ?>">
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<?= $faviconSvg ?>">
  <link rel="stylesheet" href="/assets/css/style.css?v=<?= $assetVer ?>">
</head>
<body>
  <!-- 全屏静默演进 3D 粘液空岛背景 -->
  <canvas id="skyblock-canvas" aria-hidden="true"></canvas>

  <!-- Apple 48px 通栏极细导航 -->
  <header class="nav">
    <div class="nav-inner">
      <a class="nav-brand" href="#top">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <polygon points="12,3 21,8 12,13 3,8" fill="#6ee7b7"/>
          <polygon points="3,8 12,13 12,21 3,16" fill="#10b981"/>
          <polygon points="21,8 12,13 12,21 21,16" fill="#047857"/>
        </svg>
        <span><?= e((string) $site['short_name']) ?></span>
      </a>

      <nav class="nav-links" aria-label="主导航">
        <a href="#features">特色</a>
        <a href="#ecosystem">生态</a>
        <a href="#guide">加入</a>
        <a href="#community">动态</a>
      </nav>

      <div class="nav-right">
        <span class="nav-status" title="实时在线状态">
          <span class="dot" id="nav-status-dot"></span>
          <span id="nav-status-text">检测中</span>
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
    <!-- ==================== 01. 首屏（左文右岛，开阔留白） ==================== -->
    <section class="chapter chapter-hero">
      <div class="container">
        <div class="story-pane" data-scroll-pane="hero">
          <p class="eyebrow"><?= e((string) ($hero['eyebrow'] ?? 'FSGMC.NET · JAVA EDITION')) ?></p>
          <h1><?= renderBreathingHeading((string) ($hero['headline'] ?? '纯粹的 粘液空岛。')) ?></h1>
          <p class="lead"><?= e((string) ($hero['subtitle'] ?? '')) ?></p>

          <div class="hero-actions">
            <button
              type="button"
              class="btn-apple"
              data-copy="<?= e((string) $server['address']) ?>"
              data-copy-label="服务器地址"
            >
              复制 <?= e((string) $server['address']) ?>
            </button>
            <button type="button" class="link-apple" data-open-join>
              加入指南 ›
            </button>
          </div>

          <div class="hero-meta">
            <span id="hero-live-status">查询状态中</span>
            <span id="hero-live-version"><?= e((string) $server['version_label']) ?></span>
            <span><?= e((string) $server['auth_mode']) ?></span>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== 02. 核心特色（右文左岛，全程无遮挡） ==================== -->
    <section class="chapter" id="features">
      <div class="container">
        <div class="story-pane right" data-scroll-pane>
          <h2><?= renderBreathingHeading((string) $stmtCore['title']) ?></h2>
          <p class="lead"><?= e((string) $stmtCore['desc']) ?></p>

          <div class="minimal-list">
            <?php foreach ($config['features'] as $feat): ?>
              <div class="minimal-row">
                <h3><?= e((string) ($feat['title'] ?? '')) ?></h3>
                <p><?= e((string) ($feat['desc'] ?? '')) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== 03. 粘液生态（左文右岛，精炼双列规格） ==================== -->
    <section class="chapter" id="ecosystem">
      <div class="container">
        <div class="story-pane" data-scroll-pane>
          <h2>
            全系 <span class="sf-breath">粘液科技</span>。
            <span class="muted-line">平衡调优，丝滑高帧。</span>
          </h2>
          <p class="lead">原版客户端直连，即可体验经过深度性能调校的完整工业模组级玩法。</p>

          <div class="addon-compact-grid">
            <?php foreach ($config['addons'] as $addon): ?>
              <div class="addon-cell">
                <div class="addon-cell-top">
                  <strong><?= e((string) ($addon['name'] ?? '')) ?></strong>
                  <em><?= e((string) ($addon['category'] ?? '')) ?></em>
                </div>
                <p><?= e((string) ($addon['desc'] ?? '')) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== 04. 三分钟加入与常用指令（右文左岛） ==================== -->
    <section class="chapter" id="guide">
      <div class="container">
        <div class="story-pane right" data-scroll-pane>
          <h2>
            三分钟上岛。
            <span class="muted-line">点一下，即刻复制。</span>
          </h2>

          <div class="step-inline">
            <?php foreach ($config['steps'] as $step): ?>
              <div class="step-inline-item">
                <b><?= e((string) ($step['num'] ?? '')) ?></b>
                <span><?= e((string) ($step['title'] ?? '')) ?></span>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="cmd-compact">
            <?php foreach ($config['commands'] as $cmd): ?>
              <button
                type="button"
                class="cmd-item"
                data-copy="<?= e((string) ($cmd['cmd'] ?? '')) ?>"
                data-copy-label="指令"
              >
                <code><?= e((string) ($cmd['cmd'] ?? '')) ?></code>
                <span><?= e((string) ($cmd['desc'] ?? '')) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== 05. 终景留白（360° 回归全景） ==================== -->
    <section class="chapter chapter-finale">
      <div class="container">
        <div class="story-pane center" data-scroll-pane>
          <h2><?= renderBreathingHeading((string) $stmtFinale['title']) ?></h2>
          <p class="lead"><?= e((string) $stmtFinale['desc']) ?></p>
          <div class="hero-actions">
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

    <!-- ==================== 06. 底部收束面板：实时状态 · 公告 · 折叠公约 · 社区 ==================== -->
    <section class="bottom-sheet" id="community">
      <div class="container">
        <div class="status-bar">
          <div class="s-col">
            <span class="s-label">状态</span>
            <span class="s-val"><span class="dot" id="telemetry-dot"></span><span id="stat-state">检测中</span></span>
          </div>
          <div class="s-col">
            <span class="s-label">在线玩家</span>
            <span class="s-val" id="stat-online">—</span>
          </div>
          <div class="s-col">
            <span class="s-label">服务端</span>
            <span class="s-val" id="stat-version">—</span>
          </div>
          <div class="s-col">
            <span class="s-label">响应延迟</span>
            <span class="s-val" id="stat-latency">—</span>
          </div>
        </div>

        <div class="motd-strip">
          <span id="stat-motd">正在获取服务器实时信息...</span>
          <div class="player-tags" id="stat-players-sample"></div>
        </div>

        <div class="sheet-split">
          <div>
            <h3 class="sheet-title">最新动态</h3>
            <div class="news-compact">
              <?php foreach ($config['announcements'] as $item): ?>
                <article class="news-item">
                  <div class="news-head">
                    <span class="news-date"><?= e((string) ($item['date'] ?? '')) ?></span>
                    <span class="news-tag"><?= e((string) ($item['tag'] ?? 'NOTICE')) ?></span>
                  </div>
                  <h4><?= e((string) ($item['title'] ?? '')) ?></h4>
                  <p><?= e((string) ($item['desc'] ?? '')) ?></p>
                </article>
              <?php endforeach; ?>
            </div>
          </div>

          <div>
            <h3 class="sheet-title">社区公约</h3>
            <div class="accordion">
              <?php foreach ($config['rules'] as $idx => $rule): ?>
                <details class="acc-item"<?= $idx === 0 ? ' open' : '' ?>>
                  <summary>
                    <span><?= e((string) ($rule['title'] ?? '')) ?></span>
                    <span class="acc-icon" aria-hidden="true">+</span>
                  </summary>
                  <p class="acc-body"><?= e((string) ($rule['desc'] ?? '')) ?></p>
                </details>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div class="comm-bar">
          <?php foreach ($config['community'] as $c): ?>
            <?php if (($c['action'] ?? 'link') === 'copy'): ?>
              <button
                type="button"
                class="comm-link"
                data-copy="<?= e((string) ($c['value'] ?? '')) ?>"
                data-copy-label="<?= e((string) ($c['name'] ?? '')) ?>"
              >
                <span>
                  <span class="comm-name"><?= e((string) ($c['name'] ?? '')) ?></span>
                  <span class="comm-sub"><?= e((string) ($c['label'] ?? '')) ?></span>
                </span>
                <span class="comm-arrow">复制</span>
              </button>
            <?php else: ?>
              <a
                class="comm-link"
                href="<?= e((string) ($c['value'] ?? '#')) ?>"
                target="_blank"
                rel="noopener noreferrer"
              >
                <span>
                  <span class="comm-name"><?= e((string) ($c['name'] ?? '')) ?></span>
                  <span class="comm-sub"><?= e((string) ($c['label'] ?? '')) ?></span>
                </span>
                <span class="comm-arrow">↗</span>
              </a>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>

        <footer class="footer">
          <div class="footer-row" style="margin-bottom:20px;">
            <span style="color:var(--text-secondary);"><?= e((string) $site['name']) ?> · <?= e((string) $site['tagline']) ?></span>
            <button type="button" class="preview-trigger" data-open-preview>
              预览空岛 3D 全景 ›
            </button>
          </div>
          <div class="footer-row">
            <div>
              © <?= e((string) $site['year']) ?> <?= e((string) $site['name']) ?> · MIT License · Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft.
            </div>
            <div class="footer-links">
              <a href="<?= e((string) $site['repo_url']) ?>" target="_blank" rel="noopener noreferrer">GitHub</a>
              <a href="/api/status.php" target="_blank" rel="noopener noreferrer">API</a>
              <a href="/admin/">管理后台</a>
              <a href="#top">顶部 ↑</a>
            </div>
          </div>
        </footer>
      </div>
    </section>
  </main>

  <!-- 底部触发的纯净 3D 预览控制栏 -->
  <div class="preview-bar" aria-label="3D 预览控制">
    <label for="preview-slider">拖拽旋转 · 滚轮缩放</label>
    <input class="preview-slider" id="preview-slider" type="range" min="0" max="100" value="100" aria-label="演化进度">
    <button type="button" class="preview-exit" id="exit-preview">退出预览</button>
  </div>

  <!-- 快速加入轻弹窗 -->
  <div class="modal-backdrop" id="join-modal" role="dialog" aria-modal="true" aria-labelledby="join-modal-title">
    <div class="modal-sheet">
      <div class="modal-head">
        <h3 id="join-modal-title">加入 <?= e((string) $site['name']) ?></h3>
        <button type="button" class="modal-close" data-close-join aria-label="关闭">×</button>
      </div>
      <div class="minimal-list" style="margin:0 0 22px;">
        <?php foreach ($config['steps'] as $step): ?>
          <div class="minimal-row">
            <h3><?= e((string) ($step['num'] . ' · ' . $step['title'])) ?></h3>
            <p><?= e((string) ($step['desc'] ?? '')) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
        <span style="font-family:var(--font-mono);font-size:0.9rem;color:#6ee7b7;">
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
