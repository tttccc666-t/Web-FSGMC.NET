<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PlayerAuth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
if (!Database::verifyPluginRequest($raw)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE);
    exit;
}

$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON body'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // 支持单人对象或 {"players": [...]} 批量同步（进退服 / 定时同步粘液解锁进度、空岛等级、经济、时长、称号）
    $list = isset($payload['players']) && is_array($payload['players']) ? $payload['players'] : [$payload];
    $synced = 0;

    foreach ($list as $item) {
        if (!is_array($item)) continue;
        $uuid = (string) ($item['uuid'] ?? '');
        $name = (string) ($item['username'] ?? $item['name'] ?? '');
        if ($uuid === '' || $name === '') continue;
        PlayerAuth::upsertPlayer($uuid, $name, $item);
        $synced++;
    }

    echo json_encode(['ok' => true, 'synced_count' => $synced], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
