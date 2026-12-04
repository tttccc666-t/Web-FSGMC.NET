<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PlayerAuth.php';
require_once __DIR__ . '/ContentStore.php';
require_once __DIR__ . '/MinecraftPing.php';

/**
 * 服务器遥测数据接收与分析服务（TPS / MSPT / 在线趋势 / 日活 DAU / 内存 / 区块 / 粘液机器负载）
 * 当服务端插件已上报时优先使用高精度上报数据，未上报或超时时无缝回退至 SLP 实时查询。
 */
final class TelemetryService
{
    /**
     * 接收来自 Minecraft 服务端插件的遥测数据包
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function ingest(array $payload): array
    {
        $pdo = Database::conn();
        $now = time();
        $today = date('Y-m-d', $now);

        $tps1m  = round(max(0.0, min(20.0, (float) ($payload['tps'] ?? $payload['tps_1m'] ?? 20.0))), 2);
        $tps5m  = round(max(0.0, min(20.0, (float) ($payload['tps_5m'] ?? $tps1m))), 2);
        $tps15m = round(max(0.0, min(20.0, (float) ($payload['tps_15m'] ?? $tps1m))), 2);
        $mspt   = round(max(0.0, min(1000.0, (float) ($payload['mspt'] ?? 0.0))), 2);

        $playersList = is_array($payload['players'] ?? null) ? $payload['players'] : [];
        $online = isset($payload['online']) ? max(0, (int) $payload['online']) : count($playersList);
        $max    = max(1, (int) ($payload['max'] ?? $payload['max_players'] ?? 20));

        $memUsed  = max(0, (int) ($payload['memory_used_mb'] ?? 0));
        $memMax   = max(0, (int) ($payload['memory_max_mb'] ?? 0));
        $chunks   = max(0, (int) ($payload['chunks'] ?? $payload['chunks_loaded'] ?? 0));
        $entities = max(0, (int) ($payload['entities'] ?? $payload['entities_count'] ?? 0));
        $sfTick   = max(0, (int) ($payload['slimefun_tickers'] ?? 0));
        $version  = mb_substr(trim((string) ($payload['version'] ?? '')), 0, 64, 'UTF-8');
        $extra    = is_array($payload['extra'] ?? null) ? $payload['extra'] : [];

        // 同步在线玩家信息并统计今日独立 UUID
        $seenUuids = [];
        foreach ($playersList as $p) {
            if (!is_array($p) || empty($p['uuid']) || empty($p['name'])) {
                continue;
            }
            $synced = PlayerAuth::upsertPlayer((string) $p['uuid'], (string) $p['name'], $p);
            $seenUuids[] = $synced['uuid'];
        }

        // 更新今日日活 (DAU) 与峰值聚合表
        $dayStmt = $pdo->prepare('SELECT * FROM daily_activity WHERE day_date = :d LIMIT 1');
        $dayStmt->execute([':d' => $today]);
        $dayRow = $dayStmt->fetch();

        $existingUuids = $dayRow ? (json_decode((string) $dayRow['unique_uuids_json'], true) ?: []) : [];
        $mergedUuids = array_values(array_unique(array_merge($existingUuids, $seenUuids)));
        $reportedDau = max(0, (int) ($payload['dau'] ?? 0));
        $dau = max($reportedDau, count($mergedUuids), $online, (int) ($dayRow['dau_count'] ?? 0));

        if ($dayRow) {
            $pdo->prepare(
                'UPDATE daily_activity SET
                    dau_count = :dau,
                    peak_online = MAX(peak_online, :online),
                    tps_sum = tps_sum + :tps,
                    mspt_sum = mspt_sum + :mspt,
                    sample_count = sample_count + 1,
                    unique_uuids_json = :uuids,
                    updated_at = :now
                 WHERE day_date = :d'
            )->execute([
                ':dau'    => $dau,
                ':online' => $online,
                ':tps'    => $tps1m,
                ':mspt'   => $mspt,
                ':uuids'  => json_encode($mergedUuids),
                ':now'    => $now,
                ':d'      => $today,
            ]);
        } else {
            $pdo->prepare(
                'INSERT INTO daily_activity (day_date, dau_count, peak_online, tps_sum, mspt_sum, sample_count, unique_uuids_json, updated_at)
                 VALUES (:d, :dau, :online, :tps, :mspt, 1, :uuids, :now)'
            )->execute([
                ':d'      => $today,
                ':dau'    => $dau,
                ':online' => $online,
                ':tps'    => $tps1m,
                ':mspt'   => $mspt,
                ':uuids'  => json_encode($mergedUuids),
                ':now'    => $now,
            ]);
        }

        // 写入时序采样表
        $pdo->prepare(
            'INSERT INTO telemetry_samples
                (tps_1m, tps_5m, tps_15m, mspt, online_players, max_players, dau, memory_used_mb, memory_max_mb, chunks_loaded, entities_count, slimefun_tickers, server_version, extra_json, recorded_at)
             VALUES
                (:t1, :t5, :t15, :mspt, :on, :max, :dau, :mu, :mm, :ch, :ent, :sf, :ver, :ex, :now)'
        )->execute([
            ':t1'   => $tps1m,
            ':t5'   => $tps5m,
            ':t15'  => $tps15m,
            ':mspt' => $mspt,
            ':on'   => $online,
            ':max'  => $max,
            ':dau'  => $dau,
            ':mu'   => $memUsed,
            ':mm'   => $memMax,
            ':ch'   => $chunks,
            ':ent'  => $entities,
            ':sf'   => $sfTick,
            ':ver'  => $version,
            ':ex'   => json_encode($extra, JSON_UNESCAPED_UNICODE),
            ':now'  => $now,
        ]);

        // 自动清理 7 天前的分钟级明细，保留长期日活聚合（最多保留 90 天日活）
        if (random_int(1, 20) === 1) {
            $pdo->prepare('DELETE FROM telemetry_samples WHERE recorded_at < :cut')->execute([':cut' => $now - 86400 * 7]);
            $pdo->prepare('DELETE FROM daily_activity WHERE updated_at < :cut')->execute([':cut' => $now - 86400 * 90]);
        }

        return [
            'recorded_at' => $now,
            'dau'         => $dau,
            'tps'         => $tps1m,
            'mspt'        => $mspt,
            'online'      => $online,
        ];
    }

    /**
     * 获取前台综合监控面板所需数据（实时指标 + 24h 曲线 + 14 天日活）
     *
     * @return array<string, mixed>
     */
    public static function getDashboardData(): array
    {
        $pdo = Database::conn();
        $now = time();
        $today = date('Y-m-d', $now);

        // 最近一条插件上报
        $latest = $pdo->query('SELECT * FROM telemetry_samples ORDER BY recorded_at DESC LIMIT 1')->fetch();
        $pluginFresh = is_array($latest) && ($now - (int) $latest['recorded_at']) <= 180;

        // SLP 状态查询（用于补充 MOTD / 实时在线列表或当插件尚未接入时的回退）
        $config = ContentStore::load();
        $srv = $config['server'];
        $slp = MinecraftPing::queryCached(
            (string) $srv['query_host'],
            (int) $srv['query_port'],
            (bool) $srv['use_srv'],
            (float) $srv['ping_timeout'],
            __DIR__ . '/../storage/cache/status.json',
            (int) $srv['cache_ttl']
        );

        // 若 SLP 扫到了在线玩家样本，也顺便计入今日日活！
        $dayStmt = $pdo->prepare('SELECT * FROM daily_activity WHERE day_date = :d LIMIT 1');
        $dayStmt->execute([':d' => $today]);
        $dayRow = $dayStmt->fetch();
        $todayDau = $dayRow ? (int) $dayRow['dau_count'] : 0;
        $todayPeak = $dayRow ? (int) $dayRow['peak_online'] : 0;

        if (!empty($slp['online'])) {
            $slpOnline = (int) ($slp['players']['online'] ?? 0);
            $todayDau = max($todayDau, $slpOnline);
            $todayPeak = max($todayPeak, $slpOnline);
        }

        // 过去 24 小时曲线采样（最多抽稀到 48 个点）
        $histStmt = $pdo->prepare(
            'SELECT recorded_at, tps_1m, mspt, online_players FROM telemetry_samples
             WHERE recorded_at >= :since ORDER BY recorded_at ASC'
        );
        $histStmt->execute([':since' => $now - 86400]);
        $rawSeries = $histStmt->fetchAll();

        $series = [];
        $totalPoints = count($rawSeries);
        $step = max(1, (int) ceil($totalPoints / 48));
        for ($i = 0; $i < $totalPoints; $i += $step) {
            $r = $rawSeries[$i];
            $series[] = [
                'time'   => date('H:i', (int) $r['recorded_at']),
                'ts'     => (int) $r['recorded_at'],
                'tps'    => (float) $r['tps_1m'],
                'mspt'   => (float) $r['mspt'],
                'online' => (int) $r['online_players'],
            ];
        }

        // 最近 14 天日活列表
        $daysStmt = $pdo->query(
            'SELECT day_date, dau_count, peak_online,
                    CASE WHEN sample_count > 0 THEN ROUND(tps_sum / sample_count, 2) ELSE NULL END AS avg_tps,
                    CASE WHEN sample_count > 0 THEN ROUND(mspt_sum / sample_count, 2) ELSE NULL END AS avg_mspt
             FROM daily_activity ORDER BY day_date DESC LIMIT 14'
        );
        $daily = array_reverse($daysStmt->fetchAll());

        return [
            'online'           => $pluginFresh ? true : (bool) ($slp['online'] ?? false),
            'plugin_connected' => is_array($latest),
            'plugin_fresh'     => $pluginFresh,
            'last_push_at'     => is_array($latest) ? (int) $latest['recorded_at'] : null,
            'address'          => $srv['address'],
            'version'          => ($pluginFresh && !empty($latest['server_version']))
                ? (string) $latest['server_version']
                : ($slp['version'] ?? $srv['version_label']),
            'motd'             => (string) ($slp['motd'] ?? 'FSGMC.NET 粘液空岛服务器'),
            'latency'          => $slp['latency'] ?? null,
            'players'          => [
                'online' => $pluginFresh ? (int) $latest['online_players'] : (int) ($slp['players']['online'] ?? 0),
                'max'    => $pluginFresh ? (int) $latest['max_players'] : (int) ($slp['players']['max'] ?? 20),
                'sample' => $slp['players']['sample'] ?? [],
            ],
            'metrics'          => [
                'tps_1m'           => is_array($latest) ? (float) $latest['tps_1m'] : null,
                'tps_5m'           => is_array($latest) ? (float) $latest['tps_5m'] : null,
                'tps_15m'          => is_array($latest) ? (float) $latest['tps_15m'] : null,
                'mspt'             => is_array($latest) ? (float) $latest['mspt'] : null,
                'dau'              => $todayDau,
                'peak_today'       => $todayPeak,
                'memory_used_mb'   => is_array($latest) ? (int) $latest['memory_used_mb'] : null,
                'memory_max_mb'    => is_array($latest) ? (int) $latest['memory_max_mb'] : null,
                'chunks_loaded'    => is_array($latest) ? (int) $latest['chunks_loaded'] : null,
                'entities_count'   => is_array($latest) ? (int) $latest['entities_count'] : null,
                'slimefun_tickers' => is_array($latest) ? (int) $latest['slimefun_tickers'] : null,
            ],
            'series_24h'       => $series,
            'daily_14d'        => $daily,
        ];
    }
}
