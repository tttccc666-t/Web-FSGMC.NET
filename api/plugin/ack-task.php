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

$taskId = (int) ($payload['task_id'] ?? $payload['id'] ?? 0);
$success = ($payload['success'] ?? true) !== false;
$msg = mb_substr(trim((string) ($payload['message'] ?? '')), 0, 200, 'UTF-8');

if ($taskId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid task_id'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = Database::conn();
$upd = $pdo->prepare(
    "UPDATE plugin_tasks SET status = :st, result_msg = :msg, executed_at = :now
     WHERE id = :id AND status = 'pending'"
);
$upd->execute([
    ':st'  => $success ? 'executed' : 'failed',
    ':msg' => $msg,
    ':now' => time(),
    ':id'  => $taskId,
]);

echo json_encode(['ok' => true, 'updated' => $upd->rowCount() > 0], JSON_UNESCAPED_UNICODE);
