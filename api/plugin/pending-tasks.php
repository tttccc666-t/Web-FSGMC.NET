<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../src/Database.php';

if (!Database::verifyPluginRequest('')) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 支持传入当前在线 UUID 列表（逗号分隔），以便仅拉取无需在线或当前正在线的玩家待派发指令/奖励任务
$onlineParam = trim((string) ($_GET['online_uuids'] ?? ''));
$onlineUuids = [];
if ($onlineParam !== '') {
    foreach (explode(',', $onlineParam) as $u) {
        $norm = Database::normalizeUuid($u);
        if ($norm !== '') $onlineUuids[$norm] = true;
    }
}

$pdo = Database::conn();
$stmt = $pdo->query("SELECT * FROM plugin_tasks WHERE status = 'pending' ORDER BY created_at ASC LIMIT 50");
$rows = $stmt->fetchAll();

$tasks = [];
foreach ($rows as $r) {
    $reqOnline = (int) $r['require_online'] === 1;
    $tUuid = (string) $r['target_uuid'];
    if ($reqOnline && $tUuid !== '' && !empty($onlineUuids) && !isset($onlineUuids[$tUuid])) {
        continue;
    }
    $tasks[] = [
        'id'             => (int) $r['id'],
        'target_uuid'    => $tUuid,
        'target_name'    => (string) $r['target_name'],
        'task_type'      => (string) $r['task_type'],
        'command'        => (string) $r['command_str'],
        'payload'        => json_decode((string) $r['payload_json'], true) ?: [],
        'require_online' => $reqOnline,
        'created_at'     => (int) $r['created_at'],
    ];
}

echo json_encode(['ok' => true, 'tasks' => $tasks], JSON_UNESCAPED_UNICODE);
