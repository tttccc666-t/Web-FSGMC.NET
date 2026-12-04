<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PlayerAuth.php';
require_once __DIR__ . '/../../src/ContentStore.php';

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
    $uuid = (string) ($payload['uuid'] ?? '');
    $username = (string) ($payload['username'] ?? $payload['name'] ?? '');
    $result = PlayerAuth::createMagicTokenFromPlugin($uuid, $username, $payload);

    $config = ContentStore::load();
    $baseUrl = rtrim((string) ($config['site']['url'] ?? 'https://fsgmc.net'), '/');
    $loginUrl = $baseUrl . '/account.php?magic=' . urlencode($result['token']);

    echo json_encode([
        'ok'         => true,
        'login_url'  => $loginUrl,
        'token'      => $result['token'],
        'expires_in' => $result['expires_in'],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
