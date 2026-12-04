<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../src/PlayerAuth.php';

PlayerAuth::bootSession();

$pollToken = (string) ($_GET['poll_token'] ?? '');
if ($pollToken === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'status' => 'invalid'], JSON_UNESCAPED_UNICODE);
    exit;
}

$res = PlayerAuth::pollWebLoginCode($pollToken);
echo json_encode(['ok' => true] + $res, JSON_UNESCAPED_UNICODE);
