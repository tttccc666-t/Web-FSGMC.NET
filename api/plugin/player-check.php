<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../src/Database.php';

if (!Database::verifyPluginRequest('')) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE);
    exit;
}

$uuid = Database::normalizeUuid((string) ($_GET['uuid'] ?? ''));
$username = trim((string) ($_GET['username'] ?? ''));

if ($uuid === '' && $username === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing uuid or username query parameter'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = Database::conn();
if ($uuid !== '') {
    $stmt = $pdo->prepare('SELECT * FROM players WHERE uuid = :u LIMIT 1');
    $stmt->execute([':u' => $uuid]);
} else {
    $stmt = $pdo->prepare('SELECT * FROM players WHERE username = :n COLLATE NOCASE LIMIT 1');
    $stmt->execute([':n' => $username]);
}
$player = $stmt->fetch();

if (!$player) {
    echo json_encode(['ok' => true, 'exists' => false, 'web_bound' => false], JSON_UNESCAPED_UNICODE);
    exit;
}

$postCountStmt = $pdo->prepare('SELECT COUNT(*) FROM forum_posts WHERE author_uuid = :u');
$postCountStmt->execute([':u' => $player['uuid']]);
$postCount = (int) $postCountStmt->fetchColumn();

// 若服务端请求发放首次绑定奖励（幂等标记 bound_rewarded = 1）
$claimReward = !empty($_GET['claim_bind_reward']);
$rewardGrantedNow = false;
if ($claimReward && (int) $player['web_bound'] === 1 && (int) $player['bound_rewarded'] === 0) {
    $upd = $pdo->prepare('UPDATE players SET bound_rewarded = 1 WHERE id = :id AND bound_rewarded = 0');
    $upd->execute([':id' => $player['id']]);
    $rewardGrantedNow = $upd->rowCount() > 0;
}

echo json_encode([
    'ok'                  => true,
    'exists'              => true,
    'uuid'                => $player['uuid'],
    'username'            => $player['username'],
    'web_bound'           => (int) $player['web_bound'] === 1,
    'bound_rewarded'      => (int) $player['bound_rewarded'] === 1 || $rewardGrantedNow,
    'grant_bind_reward'   => $rewardGrantedNow,
    'role'                => $player['role'],
    'island_level'        => (int) $player['island_level'],
    'sf_researches'       => (int) $player['sf_researches'],
    'forum_posts_count'   => $postCount,
], JSON_UNESCAPED_UNICODE);
