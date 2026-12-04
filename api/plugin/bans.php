<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/CommunityStore.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
if (!Database::verifyPluginRequest($raw)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized: invalid API key or signature'], JSON_UNESCAPED_UNICODE);
    exit;
}

$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON body'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $action = strtolower(trim((string) ($payload['action'] ?? 'ban')));

    if (in_array($action, ['ban', 'mute', 'kick', 'warn'], true)) {
        $id = CommunityStore::addBan(
            (string) ($payload['target_name'] ?? $payload['username'] ?? ''),
            (string) ($payload['reason'] ?? '违反服务器公约'),
            (string) ($payload['staff_name'] ?? 'Console'),
            isset($payload['expires_at']) && $payload['expires_at'] !== null ? (int) $payload['expires_at'] : null,
            (string) ($payload['target_uuid'] ?? $payload['uuid'] ?? ''),
            'plugin',
            isset($payload['banned_at']) ? (int) $payload['banned_at'] : null,
            $action
        );
        echo json_encode(['ok' => true, 'record_id' => $id, 'type' => $action], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (in_array($action, ['unban', 'unmute'], true)) {
        $q = (string) ($payload['target_uuid'] ?? $payload['target_name'] ?? $payload['username'] ?? '');
        $ptype = $action === 'unmute' ? 'mute' : 'ban';
        $affected = CommunityStore::unbanByPlayer($q, (string) ($payload['unban_reason'] ?? '服务端解除处罚'), $ptype);
        echo json_encode(['ok' => true, 'unbanned_count' => $affected], JSON_UNESCAPED_UNICODE);
        exit;
    }

    throw new InvalidArgumentException("Unsupported action: {$action}");
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
