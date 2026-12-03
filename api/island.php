<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../src/ContentStore.php';
require_once __DIR__ . '/../src/SchematicParser.php';

$config = ContentStore::load();
$schemPath = (string) $config['schematic']['path'];
$cachePath = __DIR__ . '/../storage/cache/island.json';

try {
    $island = SchematicParser::loadCached($schemPath, $cachePath);
    echo json_encode($island, JSON_UNESCAPED_UNICODE);
} catch (Throwable) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to load starter schematic'], JSON_UNESCAPED_UNICODE);
}
