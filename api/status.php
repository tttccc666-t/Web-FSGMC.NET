<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=15');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../src/ContentStore.php';
require_once __DIR__ . '/../src/MinecraftPing.php';

$config = ContentStore::load();
$srv = $config['server'];
$cachePath = __DIR__ . '/../storage/cache/status.json';

try {
    $data = MinecraftPing::queryCached(
        (string) $srv['query_host'],
        (int) $srv['query_port'],
        (bool) $srv['use_srv'],
        (float) $srv['ping_timeout'],
        $cachePath,
        (int) $srv['cache_ttl']
    );
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
} catch (Throwable) {
    http_response_code(200);
    echo json_encode([
        'online'  => false,
        'address' => $srv['address'],
        'players' => ['online' => 0, 'max' => 0, 'sample' => []],
        'version' => null,
        'motd'    => '状态查询暂不可用',
        'latency' => null,
        'favicon' => null,
    ], JSON_UNESCAPED_UNICODE);
}
