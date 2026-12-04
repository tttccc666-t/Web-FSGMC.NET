<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/ContentStore.php';
require_once __DIR__ . '/../src/PlayerAuth.php';

PlayerAuth::bootSession();

const FSGMC_ASSET_VER = '20261204v8';

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function renderBreathingHeading(string $text): string
{
    $safe = e($text);
    return preg_replace('/(粘液科技|粘液空岛)/u', '<span class="sf-breath">$1</span>', $safe) ?? $safe;
}

function formatTimeAgo(int $ts): string
{
    $diff = max(0, time() - $ts);
    if ($diff < 60) return '刚刚';
    if ($diff < 3600) return floor($diff / 60) . ' 分钟前';
    if ($diff < 86400) return floor($diff / 3600) . ' 小时前';
    if ($diff < 86400 * 30) return floor($diff / 86400) . ' 天前';
    return date('Y-m-d', $ts);
}

/**
 * @param array<string, mixed> $config
 */
function renderSiteHeader(array $config, string $activePage = 'home', ?string $pageTitle = null): void
{
    $site = $config['site'];
    $server = $config['server'];
    $player = PlayerAuth::currentPlayer();
    $title = $pageTitle !== null ? ($pageTitle . ' — ' . $site['name']) : (string) $site['title'];

    $faviconSvg = rawurlencode(
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">'
        . '<rect width="32" height="32" rx="7" fill="#040507"/>'
        . '<polygon points="16,5 26,10.5 16,16 6,10.5" fill="#6ee7b7"/>'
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
  <title><?= e($title) ?></title>
  <meta name="description" content="<?= e((string) $site['description']) ?>">
  <meta name="theme-color" content="#040507">
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<?= $faviconSvg ?>">
  <link rel="stylesheet" href="/assets/css/style.css?v=<?= FSGMC_ASSET_VER ?>">
  <script>window.__ASSET_VER__ = <?= json_encode(FSGMC_ASSET_VER) ?>;</script>
</head>
<body class="page-<?= e($activePage) ?>">
  <header class="nav" id="global-nav">
    <div class="nav-inner">
      <a class="nav-brand" href="/">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <polygon points="12,3 21,8 12,13 3,8" fill="#6ee7b7"/>
          <polygon points="3,8 12,13 12,21 3,16" fill="#10b981"/>
          <polygon points="21,8 12,13 12,21 21,16" fill="#047857"/>
        </svg>
        <span><?= e((string) $site['name']) ?></span>
      </a>

      <nav class="nav-links" aria-label="全站导航">
        <a href="/" class="<?= $activePage === 'home' ? 'active' : '' ?>">首页</a>
        <a href="/community.php" class="<?= $activePage === 'community' ? 'active' : '' ?>">玩家社区</a>
        <a href="/leaderboard.php" class="<?= $activePage === 'leaderboard' ? 'active' : '' ?>">空岛排行</a>
        <a href="/status.php" class="<?= $activePage === 'status' ? 'active' : '' ?>">运行监控</a>
        <a href="/banlist.php" class="<?= $activePage === 'banlist' ? 'active' : '' ?>">封禁公示</a>
      </nav>

      <div class="nav-right">
        <a class="nav-status" href="/status.php" title="查看实时 TPS / MSPT / 日活监控">
          <span class="dot" id="nav-status-dot"></span>
          <span id="nav-status-text">检测中</span>
        </a>

        <?php if ($player): ?>
          <a class="nav-player" href="/account.php">
            <img src="<?= e(PlayerAuth::avatarUrl((string) $player['username'], 32)) ?>" alt="" width="18" height="18">
            <span><?= e((string) $player['username']) ?></span>
          </a>
        <?php else: ?>
          <a class="nav-login-link <?= $activePage === 'account' ? 'active' : '' ?>" href="/account.php">玩家登录</a>
        <?php endif; ?>

        <button
          type="button"
          class="nav-copy"
          data-copy="<?= e((string) $server['address']) ?>"
          data-copy-label="服务器地址"
        >
          <?= e((string) $server['address']) ?>
        </button>

        <button type="button" class="nav-burger" id="nav-burger" aria-label="展开菜单" aria-expanded="false">
          <span></span>
          <span></span>
        </button>
      </div>
    </div>

    <!-- 移动端抽屉导航 -->
    <div class="mobile-drawer" id="mobile-drawer" hidden>
      <a href="/" class="<?= $activePage === 'home' ? 'active' : '' ?>">首页</a>
      <a href="/community.php" class="<?= $activePage === 'community' ? 'active' : '' ?>">玩家社区</a>
      <a href="/leaderboard.php" class="<?= $activePage === 'leaderboard' ? 'active' : '' ?>">空岛排行</a>
      <a href="/status.php" class="<?= $activePage === 'status' ? 'active' : '' ?>">运行监控</a>
      <a href="/banlist.php" class="<?= $activePage === 'banlist' ? 'active' : '' ?>">封禁公示</a>
      <a href="/account.php" class="<?= $activePage === 'account' ? 'active' : '' ?>">
        <?= $player ? ('个人中心 (' . e((string) $player['username']) . ')') : '玩家游戏内绑定登录' ?>
      </a>
    </div>
  </header>
<?php
}

/**
 * @param array<string, mixed> $config
 */
function renderSiteFooter(array $config, bool $with3DPreview = false): void
{
    $site = $config['site'];
    ?>
  <footer class="footer">
    <div class="container">
      <div class="footer-top">
        <div class="footer-brand-line">
          <strong><?= e((string) $site['name']) ?></strong>
          <span><?= e((string) $site['tagline']) ?></span>
        </div>
        <?php if ($with3DPreview): ?>
          <button type="button" class="preview-trigger" data-open-preview>
            打开空岛 3D 自由预览 ›
          </button>
        <?php else: ?>
          <a class="preview-trigger" href="/#top">返回首页观看空岛 ›</a>
        <?php endif; ?>
      </div>

      <div class="footer-bottom">
        <div class="footer-copy">
          © <?= e((string) $site['year']) ?> <?= e((string) $site['name']) ?> · MIT License · Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft.
        </div>
        <div class="footer-links">
          <a href="/community.php">玩家社区</a>
          <a href="/leaderboard.php">空岛排行</a>
          <a href="/status.php">监控数据</a>
          <a href="/banlist.php">封禁公示</a>
          <a href="/docs.php">插件开发文档</a>
          <a href="<?= e((string) $site['repo_url']) ?>" target="_blank" rel="noopener noreferrer">GitHub</a>
          <a href="/admin/">管理后台</a>
        </div>
      </div>
    </div>
  </footer>

  <div class="toast" id="toast" role="status" aria-live="polite"></div>
  <script type="module" src="/assets/js/app.js?v=<?= FSGMC_ASSET_VER ?>"></script>
</body>
</html>
<?php
}
