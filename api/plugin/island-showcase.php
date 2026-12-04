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
    $pdo = Database::conn();
    $now = time();
    $islands = isset($payload['islands']) && is_array($payload['islands']) ? $payload['islands'] : [$payload];
    $synced = 0;

    $stmt = $pdo->prepare(
        'INSERT INTO islands (island_id, island_name, owner_uuid, owner_name, members_json, island_level, sf_machines, warp_enabled, biome, description, updated_at)
         VALUES (:iid, :iname, :ouuid, :oname, :members, :lvl, :sfm, :warp, :biome, :desc, :now)
         ON CONFLICT(island_id) DO UPDATE SET
            island_name  = excluded.island_name,
            owner_uuid   = excluded.owner_uuid,
            owner_name   = excluded.owner_name,
            members_json = excluded.members_json,
            island_level = excluded.island_level,
            sf_machines  = excluded.sf_machines,
            warp_enabled = excluded.warp_enabled,
            biome        = excluded.biome,
            description  = excluded.description,
            updated_at   = excluded.updated_at'
    );

    foreach ($islands as $is) {
        if (!is_array($is)) continue;
        $ownerUuid = Database::normalizeUuid((string) ($is['owner_uuid'] ?? ''));
        $ownerName = mb_substr(trim((string) ($is['owner_name'] ?? '')), 0, 32, 'UTF-8');
        if ($ownerUuid === '' || $ownerName === '') continue;

        $islandId = trim((string) ($is['island_id'] ?? $ownerUuid));
        $islandName = mb_substr(trim((string) ($is['island_name'] ?? "{$ownerName} 的空岛")), 0, 64, 'UTF-8');
        $members = is_array($is['members'] ?? null) ? array_values(array_map('strval', $is['members'])) : [];

        $stmt->execute([
            ':iid'     => $islandId,
            ':iname'   => $islandName,
            ':ouuid'   => $ownerUuid,
            ':oname'   => $ownerName,
            ':members' => json_encode($members, JSON_UNESCAPED_UNICODE),
            ':lvl'     => max(0, (int) ($is['island_level'] ?? 0)),
            ':sfm'     => max(0, (int) ($is['sf_machines'] ?? 0)),
            ':warp'    => !empty($is['warp_enabled']) ? 1 : 0,
            ':biome'   => mb_substr(trim((string) ($is['biome'] ?? 'PLAINS')), 0, 32, 'UTF-8'),
            ':desc'    => mb_substr(trim((string) ($is['description'] ?? '')), 0, 200, 'UTF-8'),
            ':now'     => $now,
        ]);
        $synced++;
    }

    echo json_encode(['ok' => true, 'synced_islands' => $synced], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
