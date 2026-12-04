<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/ContentStore.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$raw = $method === 'POST' ? (file_get_contents('php://input') ?: '') : '';

if (!Database::verifyPluginRequest($raw)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE);
    exit;
}

// GET: 供服务端插件拉取官网最新公告列表在服内定时轮播
if ($method === 'GET') {
    $config = ContentStore::load();
    $limit = max(1, min(20, (int) ($_GET['limit'] ?? 5)));
    $items = array_slice($config['announcements'] ?? [], 0, $limit);
    echo json_encode(['ok' => true, 'announcements' => $items], JSON_UNESCAPED_UNICODE);
    exit;
}

// POST: 供服内管理指令直接向官网发布一条新公告
if ($method === 'POST') {
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON body'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $title = mb_substr(trim((string) ($payload['title'] ?? '')), 0, 160, 'UTF-8');
    $desc  = mb_substr(trim((string) ($payload['desc'] ?? $payload['content'] ?? '')), 0, 800, 'UTF-8');
    $tag   = mb_substr(trim((string) ($payload['tag'] ?? 'SERVER')), 0, 24, 'UTF-8');
    $date  = mb_substr(trim((string) ($payload['date'] ?? date('Y-m-d'))), 0, 32, 'UTF-8');

    if ($title === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'title is required'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $config = ContentStore::load();
    $list = is_array($config['announcements'] ?? null) ? $config['announcements'] : [];
    array_unshift($list, [
        'date'  => $date,
        'tag'   => $tag,
        'title' => $title,
        'desc'  => $desc,
    ]);
    ContentStore::saveSection('announcements', array_slice($list, 0, 30));

    echo json_encode(['ok' => true, 'message' => '公告已同步发布至官网首页'], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
