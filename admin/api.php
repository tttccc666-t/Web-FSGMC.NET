<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../src/AdminAuth.php';
require_once __DIR__ . '/../src/ContentStore.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/CommunityStore.php';

AdminAuth::bootSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!AdminAuth::isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => '未登录或会话已过期，请刷新重新登录。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$body = json_decode($raw ?: '', true);
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '无效的 JSON 请求。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['csrf'] ?? null);
if (!AdminAuth::verifyCsrf(is_string($csrf) ? $csrf : null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'CSRF 校验失败，请刷新页面重试。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = (string) ($body['action'] ?? '');

try {
    if ($action === 'save_section') {
        $section = (string) ($body['section'] ?? '');
        $data = $body['data'] ?? null;
        if (!is_array($data)) {
            throw new InvalidArgumentException('提交的数据格式不正确。');
        }
        $clean = sanitizeSection($section, $data);
        ContentStore::saveSection($section, $clean);
        if ($section === 'server') {
            @unlink(__DIR__ . '/../storage/cache/status.json');
        }
        echo json_encode(['ok' => true, 'message' => '保存成功，已同步至前台。', 'data' => $clean], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'add_ban') {
        $hours = isset($body['duration_hours']) && $body['duration_hours'] !== '' ? (float) $body['duration_hours'] : 0.0;
        $exp = $hours > 0 ? (int) round(time() + $hours * 3600) : null;
        CommunityStore::addBan(
            (string) ($body['target_name'] ?? ''),
            (string) ($body['reason'] ?? ''),
            (string) (AdminAuth::currentUser() ?: 'Admin'),
            $exp,
            '',
            'web'
        );
        echo json_encode([
            'ok'      => true,
            'message' => '封禁记录已发布至封禁公示。',
            'bans'    => CommunityStore::listBans(null, 'all', 1, 50)['items'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'unban') {
        CommunityStore::unban((int) ($body['ban_id'] ?? 0), '后台解除封禁');
        echo json_encode([
            'ok'      => true,
            'message' => '该记录已标记为解封。',
            'bans'    => CommunityStore::listBans(null, 'all', 1, 50)['items'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete_ban') {
        CommunityStore::deleteBan((int) ($body['ban_id'] ?? 0));
        echo json_encode([
            'ok'      => true,
            'message' => '封禁记录已删除。',
            'bans'    => CommunityStore::listBans(null, 'all', 1, 50)['items'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'toggle_pin_post') {
        CommunityStore::togglePinPost((int) ($body['post_id'] ?? 0));
        echo json_encode([
            'ok'      => true,
            'message' => '帖子置顶状态已切换。',
            'posts'   => CommunityStore::listPosts(null, 1, 50)['items'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete_post') {
        CommunityStore::deletePost((int) ($body['post_id'] ?? 0));
        echo json_encode([
            'ok'      => true,
            'message' => '帖子已删除。',
            'posts'   => CommunityStore::listPosts(null, 1, 50)['items'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'rotate_plugin_key') {
        $creds = Database::rotatePluginCredentials();
        echo json_encode([
            'ok'      => true,
            'message' => '已重新生成插件通讯密钥，请同步更新服务端插件配置。',
            'plugin'  => $creds,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'dispatch_task') {
        $cmd = mb_substr(trim((string) ($body['command'] ?? '')), 0, 400, 'UTF-8');
        $tName = mb_substr(trim((string) ($body['target_name'] ?? '')), 0, 32, 'UTF-8');
        $reqOn = !empty($body['require_online']) ? 1 : 0;
        if ($cmd === '') {
            throw new InvalidArgumentException('指令内容不能为空（无需带斜杠 /）。');
        }
        $pdo = Database::conn();
        $tUuid = '';
        if ($tName !== '') {
            $ps = $pdo->prepare('SELECT uuid FROM players WHERE username = :n COLLATE NOCASE LIMIT 1');
            $ps->execute([':n' => $tName]);
            $tUuid = (string) ($ps->fetchColumn() ?: '');
        }
        $pdo->prepare(
            "INSERT INTO plugin_tasks (target_uuid, target_name, task_type, command_str, require_online, status, created_at)
             VALUES (:u, :n, 'command', :c, :ro, 'pending', :now)"
        )->execute([
            ':u'   => $tUuid,
            ':n'   => $tName,
            ':c'   => ltrim($cmd, '/'),
            ':ro'  => $reqOn,
            ':now' => time(),
        ]);
        echo json_encode(['ok' => true, 'message' => '指令已加入待派发队列，服务端插件轮询后将自动执行。'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'clear_cache') {
        $cleared = 0;
        foreach (glob(__DIR__ . '/../storage/cache/*.json') ?: [] as $file) {
            if (@unlink($file)) $cleared++;
        }
        echo json_encode(['ok' => true, 'message' => "已清理 {$cleared} 个缓存文件。"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'reset_content') {
        ContentStore::reset();
        @unlink(__DIR__ . '/../storage/cache/status.json');
        echo json_encode(['ok' => true, 'message' => '已恢复默认站点文案配置。', 'config' => ContentStore::load()], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'change_password') {
        AdminAuth::updatePassword(
            (string) ($body['current_password'] ?? ''),
            (string) ($body['new_password'] ?? ''),
            isset($body['username']) ? (string) $body['username'] : null
        );
        echo json_encode(['ok' => true, 'message' => '管理员账号信息已更新。'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => '未知操作。'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

/**
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function sanitizeSection(string $section, array $data): array
{
    $str = static fn ($v, int $max = 600): string => mb_substr(trim((string) ($v ?? '')), 0, $max, 'UTF-8');

    return match ($section) {
        'site' => [
            'name'        => $str($data['name'] ?? 'FSGMC.NET', 80),
            'short_name'  => $str($data['short_name'] ?? 'FSGMC', 40),
            'tagline'     => $str($data['tagline'] ?? '', 120),
            'title'       => $str($data['title'] ?? '', 160),
            'description' => $str($data['description'] ?? '', 400),
            'url'         => $str($data['url'] ?? '', 200),
            'repo_url'    => $str($data['repo_url'] ?? '', 200),
            'year'        => $str($data['year'] ?? date('Y'), 16),
        ],
        'hero' => [
            'eyebrow'  => $str($data['eyebrow'] ?? '', 120),
            'headline' => $str($data['headline'] ?? '纯粹的 粘液空岛。', 120),
            'subtitle' => $str($data['subtitle'] ?? '', 400),
        ],
        'server' => [
            'address'       => $str($data['address'] ?? 'fsgmc.net', 120),
            'query_host'    => $str($data['query_host'] ?? 'fsgmc.net', 120),
            'query_port'    => max(1, min(65535, (int) ($data['query_port'] ?? 25565))),
            'use_srv'       => (bool) ($data['use_srv'] ?? true),
            'edition'       => $str($data['edition'] ?? 'Java Edition', 60),
            'version_label' => $str($data['version_label'] ?? '', 100),
            'auth_mode'     => $str($data['auth_mode'] ?? '', 100),
            'ping_timeout'  => max(0.5, min(10.0, (float) ($data['ping_timeout'] ?? 2.5))),
            'cache_ttl'     => max(5, min(600, (int) ($data['cache_ttl'] ?? 30))),
        ],
        'statements' => array_values(array_map(static fn ($row) => [
            'eyebrow' => $str($row['eyebrow'] ?? '', 80),
            'title'   => $str($row['title'] ?? '', 160),
            'desc'    => $str($row['desc'] ?? '', 400),
        ], array_filter($data, 'is_array'))),
        'announcements' => array_values(array_map(static fn ($row) => [
            'date'  => $str($row['date'] ?? date('Y-m-d'), 32),
            'tag'   => $str($row['tag'] ?? 'NOTICE', 24),
            'title' => $str($row['title'] ?? '', 160),
            'desc'  => $str($row['desc'] ?? '', 800),
        ], array_filter($data, static fn ($r) => is_array($r) && trim((string) ($r['title'] ?? '')) !== ''))),
        'features' => array_values(array_map(static fn ($row, $idx) => [
            'index' => $str($row['index'] ?? sprintf('%02d', $idx + 1), 10),
            'tag'   => $str($row['tag'] ?? '', 40),
            'title' => $str($row['title'] ?? '', 120),
            'desc'  => $str($row['desc'] ?? '', 500),
        ], array_values(array_filter($data, 'is_array')), array_keys(array_values(array_filter($data, 'is_array'))))),
        'addons' => array_values(array_map(static fn ($row) => [
            'name'     => $str($row['name'] ?? '', 80),
            'category' => $str($row['category'] ?? '', 40),
            'desc'     => $str($row['desc'] ?? '', 300),
        ], array_filter($data, static fn ($r) => is_array($r) && trim((string) ($r['name'] ?? '')) !== ''))),
        'steps' => array_values(array_map(static fn ($row, $idx) => [
            'num'   => $str($row['num'] ?? sprintf('%02d', $idx + 1), 10),
            'title' => $str($row['title'] ?? '', 100),
            'desc'  => $str($row['desc'] ?? '', 400),
        ], array_values(array_filter($data, 'is_array')), array_keys(array_values(array_filter($data, 'is_array'))))),
        'commands' => array_values(array_map(static fn ($row) => [
            'cmd'  => $str($row['cmd'] ?? '', 80),
            'desc' => $str($row['desc'] ?? '', 240),
        ], array_filter($data, static fn ($r) => is_array($r) && trim((string) ($r['cmd'] ?? '')) !== ''))),
        'rules' => array_values(array_map(static fn ($row) => [
            'title' => $str($row['title'] ?? '', 140),
            'desc'  => $str($row['desc'] ?? '', 500),
        ], array_filter($data, static fn ($r) => is_array($r) && trim((string) ($r['title'] ?? '')) !== ''))),
        'community' => array_values(array_map(static fn ($row) => [
            'name'   => $str($row['name'] ?? '', 80),
            'label'  => $str($row['label'] ?? '', 140),
            'action' => ($row['action'] ?? 'link') === 'copy' ? 'copy' : 'link',
            'value'  => $str($row['value'] ?? '', 300),
        ], array_filter($data, static fn ($r) => is_array($r) && trim((string) ($r['name'] ?? '')) !== ''))),
        default => throw new InvalidArgumentException("不支持编辑的区块：{$section}"),
    };
}
