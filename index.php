<?php
declare(strict_types=1);

$config = require __DIR__ . '/config/server.php';
require_once __DIR__ . '/src/SchematicParser.php';

$site   = $config['site'];
$server = $config['server'];

// 服务端预解析初始空岛 .schem（带本地缓存），首屏零等待启动 3D 渲染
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

$assetVer = '20261203';
$faviconSvg = rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">'
    . '<rect width="32" height="32" rx="8" fill="#07111a"/>'
    . '<polygon points="16,5 26,10.5 16,16 6,10.5" fill="#4ade80"/>'
    . '<polygon points="6,10.5 16,16 16,27 6,21.5" fill="#10b981"/>'
    . '<polygon points="26,10.5 16,16 16,27 26,21.5" fill="#047857"/>'
    . '</svg>'
);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($site['title']) ?></title>
  <meta name="description" content="<?= e($site['description']) ?>">
  <meta name="theme-color" content="#070d16">
  <meta property="og:type" content="website">
  <meta property="og:title" content="<?= e($site['title']) ?>">
  <meta property="og:description" content="<?= e($site['description']) ?>">
  <meta property="og:url" content="<?= e($site['url']) ?>">
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<?= $faviconSvg ?>">
  <link rel="stylesheet" href="/assets/css/style.css?v=<?= $assetVer ?>">
</head>
<body>
  <!-- 全屏 3D 演进空岛渲染画布 -->
  <canvas id="skyblock-canvas" aria-label="FSGMC 粘液空岛 3D 交互场景"></canvas>
  <div class="atmosphere-scrim" aria-hidden="true"></div>

  <!-- 悬浮极简导航栏 -->
  <header class="topbar">
    <a class="brand" href="#top" aria-label="<?= e($site['name']) ?>">
      <span class="brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none">
          <polygon points="12,3 21,8 12,13 3,8" fill="#4ade80"/>
          <polygon points="3,8 12,13 12,21 3,16" fill="#10b981"/>
          <polygon points="21,8 12,13 12,21 21,16" fill="#047857"/>
        </svg>
      </span>
      <span><?= e($site['name']) ?></span>
    </a>

    <nav class="nav-links" aria-label="主导航">
      <a href="#features">服务器特色</a>
      <a href="#evolution">空岛演化</a>
      <a href="#guide">指南与公约</a>
      <a href="#community">状态与社区</a>
    </nav>

    <div class="nav-actions">
      <div class="status-pill" title="服务器实时在线状态">
        <span class="status-dot" id="nav-status-dot"></span>
        <span id="nav-status-text">检测状态中...</span>
      </div>
      <button
        type="button"
        class="btn btn-primary btn-compact"
        data-copy="<?= e($server['address']) ?>"
        data-copy-label="服务器地址"
      >
        复制 IP
      </button>
    </div>
  </header>

  <main class="site-shell" id="top">
    <!-- ==================== 01. HERO (初始空岛) ==================== -->
    <section class="section section-hero">
      <div class="hero-main">
        <div class="eyebrow"><?= e($server['edition']) ?> · <?= e($site['tagline']) ?></div>
        <h1><?= e($site['name']) ?></h1>
        <p class="hero-sub">
          从一片浮于云端的初始空岛启程，借由粘液科技与自动化能源网络，亲手铸就属于你的悬浮工业文明。
        </p>

        <div class="hero-actions">
          <div class="ip-bar">
            <span class="ip-code"><?= e($server['address']) ?></span>
            <button
              type="button"
              class="btn btn-primary btn-compact"
              data-copy="<?= e($server['address']) ?>"
              data-copy-label="服务器地址"
            >
              一键复制
            </button>
          </div>
          <button type="button" class="btn" data-open-join>如何加入</button>
        </div>

        <div class="hero-meta">
          <span class="hero-meta-item" id="hero-live-status">正在获取实时在线状态...</span>
          <span class="hero-meta-item" id="hero-live-version"><?= e($server['version_label']) ?></span>
          <span class="hero-meta-item"><?= e($server['auth_mode']) ?></span>
        </div>
      </div>

      <div class="scroll-cue" aria-hidden="true">
        <span class="scroll-line"></span>
        <span>向下滚动 · 见证空岛从零演进</span>
      </div>
    </section>

    <!-- ==================== 02. FEATURES (开荒农耕) ==================== -->
    <section class="section" id="features">
      <div class="section-header reveal">
        <div class="eyebrow">CORE EXPERIENCE</div>
        <h2>当经典空岛遇见 <span class="sf-breath">粘液科技</span></h2>
        <p class="lead">
          去掉繁冗杂乱的插件堆叠，把重心留给最纯粹的空岛开荒、精密产线设计与长期稳定的社区体验。
        </p>
      </div>

      <div class="features-layout">
        <?php foreach ($config['features'] as $feat): ?>
          <article class="glass-card feature-card reveal">
            <div class="feature-index">
              <span><?= e($feat['index']) ?></span>
              <span class="feature-tag"><?= e($feat['tag']) ?></span>
            </div>
            <h3><?= e($feat['title']) ?></h3>
            <p><?= e($feat['desc']) ?></p>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- ==================== 03. EVOLUTION & ADDONS (粘液启蒙) ==================== -->
    <section class="section" id="evolution">
      <div class="section-header reveal">
        <div class="eyebrow">PROGRESSION &amp; ADDONS</div>
        <h2>循序渐进的 <span class="sf-breath">粘液科技</span> 演化阶梯</h2>
        <p class="lead">
          点击下方任意阶段，即可平滑运镜预览空岛从初始木箱到全自动能源圣殿的完整成长轨迹。
        </p>
      </div>

      <div class="phase-strip reveal" role="tablist" aria-label="空岛发展阶段">
        <?php foreach ($config['phases'] as $idx => $phase): ?>
          <button
            type="button"
            class="phase-btn<?= $idx === 0 ? ' active' : '' ?>"
            data-progress="<?= e((string) $phase['progress']) ?>"
            role="tab"
          >
            <span class="phase-num">PHASE <?= e($phase['step']) ?></span>
            <span class="phase-name"><?= e($phase['name']) ?></span>
            <span class="phase-en"><?= e($phase['en']) ?></span>
          </button>
        <?php endforeach; ?>
      </div>

      <div class="phase-detail-grid reveal">
        <div class="glass-card">
          <div class="eyebrow" id="phase-detail-en"><?= e($config['phases'][0]['en']) ?></div>
          <h3 id="phase-detail-title" data-idx="0" style="margin:0 0 12px;font-size:1.35rem;color:#fff;">
            <?= e($config['phases'][0]['step'] . ' · ' . $config['phases'][0]['name']) ?>
          </h3>
          <p id="phase-detail-desc" style="margin:0;color:var(--text-secondary);font-size:0.94rem;">
            <?= e($config['phases'][0]['desc']) ?>
          </p>
          <div class="phase-tags" id="phase-detail-tags">
            <?php foreach ($config['phases'][0]['tags'] as $tag): ?>
              <span class="chip"><?= e($tag) ?></span>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="glass-card">
          <div class="eyebrow">SLIMEFUN ECOSYSTEM</div>
          <div class="addons-grid">
            <?php foreach ($config['addons'] as $addon): ?>
              <div class="addon-item">
                <div class="addon-head">
                  <span class="addon-name"><?= e($addon['name']) ?></span>
                  <span class="addon-cat"><?= e($addon['category']) ?></span>
                </div>
                <p class="addon-desc"><?= e($addon['desc']) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== 04. GUIDE, COMMANDS & RULES (货运电网) ==================== -->
    <section class="section" id="guide">
      <div class="section-header reveal">
        <div class="eyebrow">ONBOARDING &amp; RULES</div>
        <h2>三分钟启程 · 生存指南与公约</h2>
        <p class="lead">
          无需繁琐整合包，打开原版 Java 客户端即可踏上空岛。点击下方指令即可直接复制使用。
        </p>
      </div>

      <div class="two-col-grid reveal">
        <div class="glass-card">
          <div class="eyebrow">QUICK START</div>
          <div class="step-list">
            <?php foreach ($config['steps'] as $step): ?>
              <div class="step-row">
                <span class="step-badge"><?= e($step['num']) ?></span>
                <div>
                  <h4><?= e($step['title']) ?></h4>
                  <p><?= e($step['desc']) ?></p>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="eyebrow" style="margin-top:8px;">ESSENTIAL COMMANDS · 点击复制</div>
          <div class="cmd-grid">
            <?php foreach ($config['commands'] as $cmd): ?>
              <button
                type="button"
                class="cmd-btn"
                data-copy="<?= e($cmd['cmd']) ?>"
                data-copy-label="指令"
              >
                <code><?= e($cmd['cmd']) ?></code>
                <span><?= e($cmd['desc']) ?></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="glass-card">
          <div class="eyebrow">COMMUNITY CODEX</div>
          <div class="rule-list">
            <?php foreach ($config['rules'] as $rule): ?>
              <div class="rule-item">
                <h4><?= e($rule['title']) ?></h4>
                <p><?= e($rule['desc']) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== 05. TELEMETRY, NEWS & COMMUNITY (粘液穹顶) ==================== -->
    <section class="section" id="community">
      <div class="section-header reveal">
        <div class="eyebrow">LIVE TELEMETRY &amp; COMMUNITY</div>
        <h2>加入 FSGMC · 共筑 <span class="sf-breath">粘液科技</span> 云端世界</h2>
        <p class="lead">
          实时掌握服务器运行状态、最新动态与社区入口，或切换纯净视角自由环绕观赏终极空岛。
        </p>
      </div>

      <div class="telemetry-grid reveal">
        <div class="glass-card">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
            <div class="eyebrow" style="margin:0;">SERVER STATUS</div>
            <span class="status-pill" style="padding:4px 11px;">
              <span class="status-dot" id="telemetry-dot"></span>
              <span id="telemetry-badge">检测中...</span>
            </span>
          </div>

          <div class="stat-metrics">
            <div class="metric-box">
              <span class="metric-label">在线玩家</span>
              <span class="metric-value" id="stat-online">—</span>
            </div>
            <div class="metric-box">
              <span class="metric-label">服务端版本</span>
              <span class="metric-value" id="stat-version" style="font-size:0.95rem;">—</span>
            </div>
            <div class="metric-box">
              <span class="metric-label">查询响应</span>
              <span class="metric-value" id="stat-latency">—</span>
            </div>
          </div>

          <div class="motd-box" id="stat-motd">正在同步服务器 MOTD ...</div>
          <div class="player-chips" id="stat-players-sample"></div>

          <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:20px;">
            <button
              type="button"
              class="btn btn-primary"
              data-copy="<?= e($server['address']) ?>"
              data-copy-label="服务器地址"
            >
              复制地址 <?= e($server['address']) ?>
            </button>
            <button type="button" class="btn" data-open-inspect>
              纯净 3D 观赏模式
            </button>
          </div>
        </div>

        <div class="glass-card">
          <div class="eyebrow">SERVER CHANGELOG</div>
          <div class="news-list">
            <?php foreach ($config['announcements'] as $item): ?>
              <article class="news-item">
                <div class="news-meta">
                  <span class="news-tag"><?= e($item['tag']) ?></span>
                  <span><?= e($item['date']) ?></span>
                </div>
                <h4><?= e($item['title']) ?></h4>
                <p><?= e($item['desc']) ?></p>
              </article>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div class="community-grid reveal">
        <?php foreach ($config['community'] as $c): ?>
          <?php if (($c['action'] ?? 'link') === 'copy'): ?>
            <button
              type="button"
              class="community-card"
              data-copy="<?= e($c['value']) ?>"
              data-copy-label="<?= e($c['name']) ?>"
            >
              <div>
                <div class="community-title"><?= e($c['name']) ?></div>
                <div class="community-sub"><?= e($c['label']) ?></div>
              </div>
              <span class="community-arrow">点击复制 <?= e($c['value']) ?> →</span>
            </button>
          <?php else: ?>
            <a
              class="community-card"
              href="<?= e($c['value']) ?>"
              target="_blank"
              rel="noopener noreferrer"
            >
              <div>
                <div class="community-title"><?= e($c['name']) ?></div>
                <div class="community-sub"><?= e($c['label']) ?></div>
              </div>
              <span class="community-arrow">前往访问 ↗</span>
            </a>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- ==================== FOOTER ==================== -->
    <footer class="site-footer">
      <div>
        <div>© <?= e($site['year']) ?> <?= e($site['name']) ?> · Open-sourced under the MIT License.</div>
        <div style="margin-top:4px;opacity:0.75;">
          Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft.
        </div>
      </div>
      <div class="footer-links">
        <a href="<?= e($site['repo_url']) ?>" target="_blank" rel="noopener noreferrer">GitHub 开源仓库</a>
        <a href="/api/status.php" target="_blank" rel="noopener noreferrer">状态 API</a>
        <a href="#top">回到顶部 ↑</a>
      </div>
    </footer>
  </main>

  <!-- 右下角 3D 演化进度与纯净视角控制胶囊 -->
  <aside class="stage-hud" aria-label="空岛演化进度">
    <div class="hud-phase">
      <span class="hud-step" id="hud-step">01 / 05</span>
      <span class="hud-name" id="hud-name"><?= e($config['phases'][0]['name']) ?></span>
      <div class="hud-bar" aria-hidden="true">
        <div class="hud-bar-fill" id="hud-bar-fill"></div>
      </div>
    </div>
    <button type="button" class="btn btn-compact" id="toggle-inspect">观赏空岛</button>
  </aside>

  <div class="inspect-hint" aria-live="polite">
    拖拽鼠标自由旋转空岛 · 滚轮缩放 · 按 ESC 或点击右下角返回页面
  </div>

  <!-- 快速加入弹窗 -->
  <div class="modal-backdrop" id="join-modal" role="dialog" aria-modal="true" aria-labelledby="join-modal-title">
    <div class="modal-card">
      <div class="modal-head">
        <h3 id="join-modal-title">加入 <?= e($site['name']) ?></h3>
        <button type="button" class="modal-close" data-close-join aria-label="关闭">×</button>
      </div>
      <div class="step-list" style="margin-bottom:20px;">
        <?php foreach ($config['steps'] as $step): ?>
          <div class="step-row">
            <span class="step-badge"><?= e($step['num']) ?></span>
            <div>
              <h4><?= e($step['title']) ?></h4>
              <p><?= e($step['desc']) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
        <span style="font-family:var(--font-mono);font-size:0.95rem;color:var(--accent);">
          <?= e($server['address']) ?>
        </span>
        <button
          type="button"
          class="btn btn-primary"
          data-copy="<?= e($server['address']) ?>"
          data-copy-label="服务器地址"
        >
          复制服务器地址
        </button>
      </div>
    </div>
  </div>

  <div class="toast" id="toast" role="status" aria-live="polite"></div>

  <script>
    window.__FSGMC_ISLAND__ = <?= json_encode($starterIsland, JSON_UNESCAPED_UNICODE) ?>;
    window.__FSGMC_PHASES__ = <?= json_encode($config['phases'], JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script type="module" src="/assets/js/app.js?v=<?= $assetVer ?>"></script>
</body>
</html>
