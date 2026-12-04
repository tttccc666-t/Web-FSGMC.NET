<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/src/Database.php';

$config = ContentStore::load();
$pdo = Database::conn();

$tab = isset($_GET['tab']) ? trim((string) $_GET['tab']) : 'islands';
if (!in_array($tab, ['islands', 'slimefun', 'events'], true)) {
    $tab = 'islands';
}

$topIslands = $pdo->query('SELECT * FROM islands ORDER BY island_level DESC, sf_machines DESC LIMIT 30')->fetchAll();
$topPlayers = $pdo->query('SELECT * FROM players ORDER BY sf_researches DESC, island_level DESC, playtime_minutes DESC LIMIT 30')->fetchAll();
$events     = $pdo->query('SELECT * FROM server_events ORDER BY created_at DESC LIMIT 30')->fetchAll();

renderSiteHeader($config, 'leaderboard', '空岛与粘液排行');
?>

<main class="subpage-main">
  <div class="container">
    <div class="page-hero">
      <div>
        <h1>空岛与粘液排行</h1>
        <p>由服务端插件实时同步的全服空岛等级榜、粘液科技研究进度榜与高光里程碑。</p>
      </div>
    </div>

    <div class="filter-bar">
      <div class="tabs">
        <a class="tab-link <?= $tab === 'islands' ? 'active' : '' ?>" href="/leaderboard.php?tab=islands">空岛等级榜</a>
        <a class="tab-link <?= $tab === 'slimefun' ? 'active' : '' ?>" href="/leaderboard.php?tab=slimefun">粘液科技进度榜</a>
        <a class="tab-link <?= $tab === 'events' ? 'active' : '' ?>" href="/leaderboard.php?tab=events">全服高光动态</a>
      </div>
    </div>

    <?php if ($tab === 'islands'): ?>
      <?php if (!$topIslands): ?>
        <div class="panel" style="text-align:center;padding:56px 24px;color:var(--text-secondary);">
          <div style="font-size:1.05rem;color:var(--text);font-weight:600;margin-bottom:6px;">等待服务端同步空岛排行数据</div>
          <div style="font-size:0.86rem;">服务端插件接入 <code>/api/plugin/island-showcase.php</code> 后将在此实时展示全服顶级空岛。</div>
        </div>
      <?php else: ?>
        <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th style="width:64px;">名次</th>
              <th>空岛名称 / 简介</th>
              <th>岛主</th>
              <th>空岛等级</th>
              <th>粘液机器数</th>
              <th>传送状态</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topIslands as $i => $is): ?>
              <tr>
                <td style="font-family:var(--font-mono);color:<?= $i < 3 ? 'var(--accent)' : 'var(--text-tertiary)' ?>;font-weight:700;">
                  #<?= sprintf('%02d', $i + 1) ?>
                </td>
                <td>
                  <strong style="display:block;"><?= e((string) $is['island_name']) ?></strong>
                  <?php if (!empty($is['description'])): ?>
                    <span style="font-size:0.78rem;color:var(--text-tertiary);"><?= e((string) $is['description']) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="display:flex;align-items:center;gap:8px;">
                    <img class="mc-avatar" src="<?= e(PlayerAuth::avatarUrl((string) $is['owner_name'], 32)) ?>" alt="" style="width:24px;height:24px;">
                    <span><?= e((string) $is['owner_name']) ?></span>
                  </div>
                </td>
                <td style="font-family:var(--font-mono);font-weight:600;"><?= number_format((int) $is['island_level']) ?></td>
                <td style="font-family:var(--font-mono);color:var(--text-secondary);"><?= number_format((int) $is['sf_machines']) ?></td>
                <td>
                  <?php if ((int) $is['warp_enabled'] === 1): ?>
                    <span class="badge badge-pin">/is warp <?= e((string) $is['owner_name']) ?></span>
                  <?php else: ?>
                    <span class="badge">未开放</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>

    <?php elseif ($tab === 'slimefun'): ?>
      <?php if (!$topPlayers): ?>
        <div class="panel" style="text-align:center;padding:56px 24px;color:var(--text-secondary);">暂无已同步玩家档案数据。</div>
      <?php else: ?>
        <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th style="width:64px;">名次</th>
              <th>玩家</th>
              <th>粘液研究解锁</th>
              <th>空岛等级</th>
              <th>在线时长</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topPlayers as $i => $pl): ?>
              <tr>
                <td style="font-family:var(--font-mono);color:<?= $i < 3 ? 'var(--accent)' : 'var(--text-tertiary)' ?>;font-weight:700;">
                  #<?= sprintf('%02d', $i + 1) ?>
                </td>
                <td>
                  <div style="display:flex;align-items:center;gap:10px;">
                    <img class="mc-avatar" src="<?= e(PlayerAuth::avatarUrl((string) $pl['username'], 32)) ?>" alt="" style="width:26px;height:26px;">
                    <strong><?= e((string) $pl['username']) ?></strong>
                    <?php if (!empty($pl['prefix'])): ?><span class="badge"><?= e((string) $pl['prefix']) ?></span><?php endif; ?>
                  </div>
                </td>
                <td style="font-family:var(--font-mono);">
                  <?= (int) $pl['sf_researches'] ?><?= (int) $pl['sf_total'] > 0 ? (' / ' . (int) $pl['sf_total']) : '' ?>
                </td>
                <td style="font-family:var(--font-mono);"><?= number_format((int) $pl['island_level']) ?></td>
                <td style="font-family:var(--font-mono);color:var(--text-secondary);"><?= round(((int) $pl['playtime_minutes']) / 60, 1) ?> h</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>

    <?php else: ?>
      <?php if (!$events): ?>
        <div class="panel" style="text-align:center;padding:56px 24px;color:var(--text-secondary);">
          暂无高光事件记录。插件接入 <code>/api/plugin/events.php</code> 后可自动播报玩家终局成就与全服里程碑。
        </div>
      <?php else: ?>
        <div class="list-clean">
          <?php foreach ($events as $ev): ?>
            <div class="list-item">
              <div class="list-item-main" style="display:flex;align-items:center;gap:12px;">
                <?php if (!empty($ev['player_name'])): ?>
                  <img class="mc-avatar" src="<?= e(PlayerAuth::avatarUrl((string) $ev['player_name'], 32)) ?>" alt="" style="width:28px;height:28px;">
                <?php endif; ?>
                <div>
                  <h4><?= e((string) $ev['message']) ?></h4>
                  <p style="font-family:var(--font-mono);font-size:0.74rem;"><?= e(strtoupper((string) $ev['event_type'])) ?></p>
                </div>
              </div>
              <span class="list-meta"><?= e(formatTimeAgo((int) $ev['created_at'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</main>

<?php renderSiteFooter($config, false); ?>
