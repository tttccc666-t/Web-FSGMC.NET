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
    $code = (string) ($payload['code'] ?? '');
    $uuid = (string) ($payload['uuid'] ?? '');
    $username = (string) ($payload['username'] ?? $payload['name'] ?? '');

    $player = PlayerAuth::verifyCodeFromPlugin($code, $uuid, $username, $payload);
    echo json_encode([
        'ok'      => true,
        'message' => '已成功验证并绑定官网账号！请切回浏览器继续操作。',
        'player'  => [
            'uuid'     => $player['uuid'],
            'username' => $player['username'],
            'role'     => $player['role'],
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
