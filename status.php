<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/src/TelemetryService.php';

$config = ContentStore::load();
$dash = TelemetryService::getDashboardData();
$m = $dash['metrics'];
$series = $dash['series_24h'];
$daily = $dash['daily_14d'];

/**
 * 生成轻量 SVG 趋势折线路径
 *
 * @param array<int, array<string, mixed>> $points
 */
function buildSvgPolyline(array $points, string $key, float $minVal, float $maxVal, int $w = 480, int $h = 120): string
{
    $n = count($points);
    if ($n === 0) {
        return '';
    }
    if ($n === 1) {
        $v = (float) ($points[0][$key] ?? $minVal);
        $norm = ($maxVal > $minVal) ? (($v - $minVal) / ($maxVal - $minVal)) : 0.5;
        $y = round($h - max(0, min(1, $norm)) * ($h - 16) - 8, 1);
        return "0,{$y} {$w},{$y}";
    }

    $coords = [];
    foreach ($points as $i => $pt) {
        $x = round(($i / ($n - 1)) * $w, 1);
        $v = (float) ($pt[$key] ?? $minVal);
        $norm = ($maxVal > $minVal) ? (($v - $minVal) / ($maxVal - $minVal)) : 0.5;
        $y = round($h - max(0, min(1, $norm)) * ($h - 16) - 8, 1);
        $coords[] = "{$x},{$y}";
    }
    return implode(' ', $coords);
}

$maxMspt = 50.0;
foreach ($series as $pt) {
    if ((float) $pt['mspt'] > $maxMspt) $maxMspt = (float) $pt['mspt'];
}

$maxDau = 5;
foreach ($daily as $d) {
    if ((int) $d['dau_count'] > $maxDau) $maxDau = (int) $d['dau_count'];
}

renderSiteHeader($config, 'status', '服务器运行监控');
?>

<main class="subpage-main">
  <div class="container">
    <div class="page-hero">
      <div>
        <h1>服务器运行监控</h1>
        <p>实时展示 FSGMC.NET 在线人数、TPS、MSPT、日活跃玩家（DAU）与世界负载数据。</p>
      </div>
      <div style="font-family:var(--font-mono);font-size:0.78rem;color:var(--text-secondary);">
        <?php if ($dash['plugin_fresh']): ?>
          <span style="color:var(--accent);">● 插件实时遥测已连接</span>
          （更新于 <?= e(formatTimeAgo((int) $dash['last_push_at'])) ?>）
        <?php else: ?>
          <span>● 当前使用 SLP 协议基础轮询</span>
          （<a class="link-more" href="/docs.php" style="font-size:0.78rem;">接入服务端遥测插件 ›</a>）
        <?php endif; ?>
      </div>
    </div>

    <!-- 核心指标四宫格 -->
    <div class="pulse-grid" style="margin-bottom:24px;">
      <div class="pulse-cell">
        <span class="pulse-label">运行状态 / 在线</span>
        <span class="pulse-val">
          <?= $dash['online'] ? ((int) $dash['players']['online'] . ' / ' . (int) $dash['players']['max']) : '离线' ?>
        </span>
        <span class="pulse-note">服务端：<?= e((string) ($dash['version'] ?? '—')) ?></span>
      </div>
      <div class="pulse-cell">
        <span class="pulse-label">TPS (1m / 5m / 15m)</span>
        <span class="pulse-val">
          <?php if ($m['tps_1m'] !== null): ?>
            <?= number_format((float) $m['tps_1m'], 2) ?>
          <?php else: ?>
            <?= $dash['online'] ? '20.0*' : '—' ?>
          <?php endif; ?>
        </span>
        <span class="pulse-note">
          <?php if ($m['tps_5m'] !== null): ?>
            5m: <?= number_format((float) $m['tps_5m'], 2) ?> · 15m: <?= number_format((float) $m['tps_15m'], 2) ?>
          <?php else: ?>
            接入遥测插件后显示精确三段均值
          <?php endif; ?>
        </span>
      </div>
      <div class="pulse-cell">
        <span class="pulse-label">单刻耗时 (MSPT)</span>
        <span class="pulse-val">
          <?= $m['mspt'] !== null ? (number_format((float) $m['mspt'], 2) . ' ms') : '待上报' ?>
        </span>
        <span class="pulse-note">查询延迟：<?= $dash['latency'] !== null ? ((int) $dash['latency'] . ' ms') : '—' ?></span>
      </div>
      <div class="pulse-cell">
        <span class="pulse-label">今日活跃玩家 (DAU)</span>
        <span class="pulse-val"><?= (int) $m['dau'] ?></span>
        <span class="pulse-note">今日最高同时在线：<?= (int) $m['peak_today'] ?></span>
      </div>
    </div>

    <!-- 扩展负载指标（内存 / 区块 / 实体 / 粘液机器） -->
    <div class="pulse-grid" style="margin-bottom:36px;">
      <div class="pulse-cell">
        <span class="pulse-label">JVM 内存占用</span>
        <span class="pulse-val" style="font-size:1.2rem;">
          <?= ($m['memory_used_mb'] !== null && $m['memory_max_mb']) ? "{$m['memory_used_mb']} / {$m['memory_max_mb']} MB" : '待上报' ?>
        </span>
      </div>
      <div class="pulse-cell">
        <span class="pulse-label">已加载区块</span>
        <span class="pulse-val" style="font-size:1.2rem;">
          <?= $m['chunks_loaded'] !== null ? number_format((int) $m['chunks_loaded']) : '待上报' ?>
        </span>
      </div>
      <div class="pulse-cell">
        <span class="pulse-label">世界实体总数</span>
        <span class="pulse-val" style="font-size:1.2rem;">
          <?= $m['entities_count'] !== null ? number_format((int) $m['entities_count']) : '待上报' ?>
        </span>
      </div>
      <div class="pulse-cell">
        <span class="pulse-label">粘液科技活跃机器刻</span>
        <span class="pulse-val" style="font-size:1.2rem;">
          <?= $m['slimefun_tickers'] !== null ? number_format((int) $m['slimefun_tickers']) : '待上报' ?>
        </span>
      </div>
    </div>

    <!-- 24 小时 TPS & MSPT 趋势图 -->
    <div class="dual-grid" style="margin-bottom:36px;">
      <div class="panel" style="margin-bottom:0;">
        <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:16px;">
          <h3 style="margin:0;font-size:1rem;">24 小时 TPS 曲线</h3>
          <span style="font-family:var(--font-mono);font-size:0.74rem;color:var(--text-tertiary);">0 — 20 TPS</span>
        </div>
        <?php if ($series): ?>
          <svg viewBox="0 0 480 120" style="width:100%;height:120px;display:block;">
            <line x1="0" y1="8" x2="480" y2="8" stroke="rgba(255,255,255,0.07)" stroke-dasharray="4 4"/>
            <line x1="0" y1="60" x2="480" y2="60" stroke="rgba(255,255,255,0.05)"/>
            <polyline
              fill="none"
              stroke="#34d399"
              stroke-width="2"
              points="<?= e(buildSvgPolyline($series, 'tps', 0.0, 20.0)) ?>"
            />
          </svg>
        <?php else: ?>
          <div style="height:120px;display:grid;place-items:center;color:var(--text-tertiary);font-size:0.84rem;">
            等待服务端插件推送首批时序采样数据
          </div>
        <?php endif; ?>
      </div>

      <div class="panel" style="margin-bottom:0;">
        <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:16px;">
          <h3 style="margin:0;font-size:1rem;">24 小时 MSPT 曲线</h3>
          <span style="font-family:var(--font-mono);font-size:0.74rem;color:var(--text-tertiary);">0 — <?= (int) ceil($maxMspt) ?> ms</span>
        </div>
        <?php if ($series): ?>
          <svg viewBox="0 0 480 120" style="width:100%;height:120px;display:block;">
            <line x1="0" y1="8" x2="480" y2="8" stroke="rgba(248,113,113,0.2)" stroke-dasharray="4 4"/>
            <line x1="0" y1="60" x2="480" y2="60" stroke="rgba(255,255,255,0.05)"/>
            <polyline
              fill="none"
              stroke="#6ee7b7"
              stroke-width="2"
              points="<?= e(buildSvgPolyline($series, 'mspt', 0.0, $maxMspt)) ?>"
            />
          </svg>
        <?php else: ?>
          <div style="height:120px;display:grid;place-items:center;color:var(--text-tertiary);font-size:0.84rem;">
            等待服务端插件推送首批时序采样数据
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- 14 天日活柱状统计 & 当前在线玩家样本 -->
    <div class="dual-grid">
      <div class="panel" style="margin-bottom:0;">
        <h3 style="margin:0 0 18px;font-size:1rem;">近 14 日活跃玩家 (DAU)</h3>
        <?php if ($daily): ?>
          <div style="display:flex;align-items:flex-end;gap:8px;height:130px;padding-top:16px;">
            <?php foreach ($daily as $d): ?>
              <?php $pct = max(6, (int) round(((int) $d['dau_count'] / $maxDau) * 100)); ?>
              <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;height:100%;justify-content:flex-end;">
                <span style="font-family:var(--font-mono);font-size:0.68rem;color:var(--text-secondary);"><?= (int) $d['dau_count'] ?></span>
                <div style="width:100%;max-width:24px;height:<?= $pct ?>%;background:#34d399;border-radius:2px 2px 0 0;"></div>
                <span style="font-family:var(--font-mono);font-size:0.65rem;color:var(--text-tertiary);"><?= e(substr((string) $d['day_date'], 5)) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div style="height:130px;display:grid;place-items:center;color:var(--text-tertiary);font-size:0.84rem;">
            今日起自动累计每日独立活跃玩家记录
          </div>
        <?php endif; ?>
      </div>

      <div class="panel" style="margin-bottom:0;">
        <h3 style="margin:0 0 14px;font-size:1rem;">当前在线玩家与 MOTD</h3>
        <div style="font-family:var(--font-mono);font-size:0.8rem;color:var(--text-secondary);padding:12px;background:var(--bg);border:1px solid var(--line);margin-bottom:16px;">
          <?= e((string) $dash['motd']) ?>
        </div>
        <?php if (!empty($dash['players']['sample'])): ?>
          <div style="display:flex;flex-wrap:wrap;gap:10px;">
            <?php foreach ($dash['players']['sample'] as $sp): ?>
              <div style="display:inline-flex;align-items:center;gap:8px;padding:6px 10px;background:var(--bg);border:1px solid var(--line);font-size:0.82rem;">
                <img class="mc-avatar" src="<?= e(PlayerAuth::avatarUrl((string) $sp['name'], 32)) ?>" alt="" style="width:20px;height:20px;">
                <span><?= e((string) $sp['name']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div style="color:var(--text-tertiary);font-size:0.84rem;">当前无公开玩家列表样本</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</main>

<?php renderSiteFooter($config, false); ?>
