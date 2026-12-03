<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../src/AdminAuth.php';
require_once __DIR__ . '/../src/ContentStore.php';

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

        // 若修改了服务器连接配置，顺便清理状态缓存使其立即生效
        if ($section === 'server') {
            @unlink(__DIR__ . '/../storage/cache/status.json');
        }

        echo json_encode(['ok' => true, 'message' => '保存成功，已立即同步至前台。', 'data' => $clean], JSON_UNESCAPED_UNICODE);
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
        echo json_encode(['ok' => true, 'message' => '已恢复默认站点配置。', 'config' => ContentStore::load()], JSON_UNESCAPED_UNICODE);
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
 * 严格清洗后台提交的区块数据结构
 *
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
            'headline' => $str($data['headline'] ?? 'FSGMC.NET', 120),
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
