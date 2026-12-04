<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../src/Database.php';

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
    $type = mb_substr(trim((string) ($payload['event_type'] ?? 'milestone')), 0, 32, 'UTF-8');
    $uuid = !empty($payload['player_uuid']) ? Database::normalizeUuid((string) $payload['player_uuid']) : '';
    $name = mb_substr(trim((string) ($payload['player_name'] ?? '')), 0, 32, 'UTF-8');
    $msg  = mb_substr(trim((string) ($payload['message'] ?? '')), 0, 240, 'UTF-8');
    $extra = is_array($payload['extra'] ?? null) ? $payload['extra'] : [];

    if ($msg === '') {
        throw new InvalidArgumentException('message is required');
    }

    $pdo = Database::conn();
    $now = time();
    $pdo->prepare(
        'INSERT INTO server_events (event_type, player_uuid, player_name, message, extra_json, created_at)
         VALUES (:t, :u, :n, :m, :ex, :now)'
    )->execute([
        ':t'   => $type,
        ':u'   => $uuid,
        ':n'   => $name,
        ':m'   => $msg,
        ':ex'  => json_encode($extra, JSON_UNESCAPED_UNICODE),
        ':now' => $now,
    ]);

    // 仅保留最近 200 条服内事件流
    if (random_int(1, 10) === 1) {
        $pdo->exec('DELETE FROM server_events WHERE id NOT IN (SELECT id FROM server_events ORDER BY created_at DESC LIMIT 200)');
    }

    echo json_encode(['ok' => true, 'event_id' => (int) $pdo->lastInsertId()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
