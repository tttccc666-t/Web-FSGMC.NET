<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/src/CommunityStore.php';

$config = ContentStore::load();
$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$filter = isset($_GET['filter']) ? trim((string) $_GET['filter']) : 'all';
if (!in_array($filter, ['all', 'active', 'expired'], true)) {
    $filter = 'all';
}

$banData = CommunityStore::listBans($q !== '' ? $q : null, $filter, 1, 50);
$bans = $banData['items'];

renderSiteHeader($config, 'banlist', '封禁公示');
?>

<main class="subpage-main">
  <div class="container">
    <div class="page-hero">
      <div>
        <h1>封禁公示</h1>
        <p>公开透明的社区执纪记录，支持与游戏服务端插件自动实时同步。当前生效处罚 <?= (int) $banData['active_count'] ?> 条。</p>
      </div>

      <form method="get" action="/banlist.php" style="display:flex;gap:8px;">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="搜索玩家 ID / 原因..." style="width:220px;">
        <button class="btn btn-sm" type="submit">搜索</button>
      </form>
    </div>

    <div class="filter-bar">
      <div class="tabs">
        <a class="tab-link <?= $filter === 'all' ? 'active' : '' ?>" href="/banlist.php?filter=all&amp;q=<?= urlencode($q) ?>">全部记录</a>
        <a class="tab-link <?= $filter === 'active' ? 'active' : '' ?>" href="/banlist.php?filter=active&amp;q=<?= urlencode($q) ?>">生效中</a>
        <a class="tab-link <?= $filter === 'expired' ? 'active' : '' ?>" href="/banlist.php?filter=expired&amp;q=<?= urlencode($q) ?>">已解封 / 到期</a>
      </div>
      <span style="font-size:0.8rem;color:var(--text-tertiary);">共匹配 <?= (int) $banData['total'] ?> 条记录</span>
    </div>

    <?php if (!$bans): ?>
      <div class="panel" style="text-align:center;padding:56px 24px;color:var(--text-secondary);">
        <div style="font-size:1.05rem;color:var(--text);font-weight:600;margin-bottom:6px;">暂无封禁处罚记录</div>
        <div style="font-size:0.86rem;">全服秩序良好，感谢每一位遵守社区公约的岛主。</div>
      </div>
    <?php else: ?>
      <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>玩家</th>
            <th>类型</th>
            <th>处罚原因</th>
            <th>执行管理员</th>
            <th>处罚时间</th>
            <th>有效期 / 状态</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($bans as $b): ?>
            <?php
              $isActive = (int) $b['active'] === 1;
              $ptype = (string) ($b['punish_type'] ?? 'ban');
              $ptypeLabel = CommunityStore::PUNISH_TYPES[$ptype] ?? '封禁';
            ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:10px;">
                  <img class="mc-avatar" src="<?= e(PlayerAuth::avatarUrl((string) $b['target_name'], 32)) ?>" alt="" style="width:26px;height:26px;">
                  <strong><?= e((string) $b['target_name']) ?></strong>
                </div>
              </td>
              <td><span class="badge"><?= e($ptypeLabel) ?></span></td>
              <td style="color:var(--text-secondary);"><?= e((string) $b['reason']) ?></td>
              <td style="font-family:var(--font-mono);font-size:0.8rem;color:var(--text-secondary);"><?= e((string) $b['staff_name']) ?></td>
              <td style="font-family:var(--font-mono);font-size:0.78rem;color:var(--text-tertiary);"><?= e(date('Y-m-d H:i', (int) $b['banned_at'])) ?></td>
              <td>
                <?php if (!$isActive): ?>
                  <span class="badge">已解除</span>
                <?php elseif ($b['expires_at'] === null): ?>
                  <span class="badge" style="border-color:rgba(248,113,113,0.45);color:var(--danger);">永久封禁</span>
                <?php else: ?>
                  <span class="badge" style="border-color:rgba(251,191,36,0.45);color:var(--warn);">
                    至 <?= e(date('Y-m-d H:i', (int) $b['expires_at'])) ?>
                  </span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>
</main>

<?php renderSiteFooter($config, false); ?>
