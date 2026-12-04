<?php
declare(strict_types=1);

require_once __DIR__ . '/ContentStore.php';

/**
 * SQLite 数据库连接、自动迁移与服务端插件 API 密钥管理
 * 数据库存放于 storage/data/fsgmc.sqlite（已在 .gitignore 忽略，且由 Nginx/Apache 规则禁止外部下载）
 */
final class Database
{
    private const DB_PATH     = __DIR__ . '/../storage/data/fsgmc.sqlite';
    private const PLUGIN_FILE = __DIR__ . '/../storage/data/plugin.php';

    private static ?PDO $pdo = null;

    public static function conn(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $dir = dirname(self::DB_PATH);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $isNew = !is_file(self::DB_PATH);
        $pdo = new PDO('sqlite:' . self::DB_PATH, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');

        self::$pdo = $pdo;
        self::migrate($pdo, $isNew);

        @chmod(self::DB_PATH, 0640);
        return $pdo;
    }

    private static function migrate(PDO $pdo, bool $seed): void
    {
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS players (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    uuid             TEXT NOT NULL UNIQUE,
    username         TEXT NOT NULL,
    password_hash    TEXT DEFAULT NULL,
    bio              TEXT DEFAULT '',
    island_level     INTEGER DEFAULT 0,
    playtime_minutes INTEGER DEFAULT 0,
    role             TEXT NOT NULL DEFAULT 'player',
    first_seen_at    INTEGER NOT NULL,
    last_seen_at     INTEGER NOT NULL,
    created_at       INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_players_username ON players(username COLLATE NOCASE);

CREATE TABLE IF NOT EXISTS auth_tokens (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    code          TEXT NOT NULL UNIQUE,
    flow          TEXT NOT NULL,
    poll_token    TEXT DEFAULT NULL,
    uuid          TEXT DEFAULT NULL,
    username      TEXT DEFAULT NULL,
    status        TEXT NOT NULL DEFAULT 'pending',
    expires_at    INTEGER NOT NULL,
    created_at    INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_auth_poll ON auth_tokens(poll_token);
CREATE INDEX IF NOT EXISTS idx_auth_exp ON auth_tokens(expires_at);

CREATE TABLE IF NOT EXISTS telemetry_samples (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    tps_1m           REAL NOT NULL DEFAULT 20.0,
    tps_5m           REAL NOT NULL DEFAULT 20.0,
    tps_15m          REAL NOT NULL DEFAULT 20.0,
    mspt             REAL NOT NULL DEFAULT 0.0,
    online_players   INTEGER NOT NULL DEFAULT 0,
    max_players      INTEGER NOT NULL DEFAULT 20,
    dau              INTEGER NOT NULL DEFAULT 0,
    memory_used_mb   INTEGER NOT NULL DEFAULT 0,
    memory_max_mb    INTEGER NOT NULL DEFAULT 0,
    chunks_loaded    INTEGER NOT NULL DEFAULT 0,
    entities_count   INTEGER NOT NULL DEFAULT 0,
    slimefun_tickers INTEGER NOT NULL DEFAULT 0,
    server_version   TEXT DEFAULT '',
    extra_json       TEXT DEFAULT '{}',
    recorded_at      INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_telemetry_time ON telemetry_samples(recorded_at);

CREATE TABLE IF NOT EXISTS daily_activity (
    day_date          TEXT PRIMARY KEY,
    dau_count         INTEGER NOT NULL DEFAULT 0,
    peak_online       INTEGER NOT NULL DEFAULT 0,
    tps_sum           REAL NOT NULL DEFAULT 0.0,
    mspt_sum          REAL NOT NULL DEFAULT 0.0,
    sample_count      INTEGER NOT NULL DEFAULT 0,
    unique_uuids_json TEXT NOT NULL DEFAULT '[]',
    updated_at        INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS forum_posts (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    category      TEXT NOT NULL DEFAULT 'guide',
    title         TEXT NOT NULL,
    content       TEXT NOT NULL,
    author_uuid   TEXT NOT NULL,
    author_name   TEXT NOT NULL,
    author_role   TEXT NOT NULL DEFAULT 'player',
    is_pinned     INTEGER NOT NULL DEFAULT 0,
    views         INTEGER NOT NULL DEFAULT 0,
    reply_count   INTEGER NOT NULL DEFAULT 0,
    last_reply_at INTEGER NOT NULL,
    created_at    INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_posts_sort ON forum_posts(is_pinned DESC, last_reply_at DESC);
CREATE INDEX IF NOT EXISTS idx_posts_cat ON forum_posts(category);

CREATE TABLE IF NOT EXISTS forum_replies (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id     INTEGER NOT NULL REFERENCES forum_posts(id) ON DELETE CASCADE,
    content     TEXT NOT NULL,
    author_uuid TEXT NOT NULL,
    author_name TEXT NOT NULL,
    author_role TEXT NOT NULL DEFAULT 'player',
    created_at  INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_replies_post ON forum_replies(post_id, created_at ASC);

CREATE TABLE IF NOT EXISTS bans (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    target_uuid  TEXT DEFAULT '',
    target_name  TEXT NOT NULL,
    reason       TEXT NOT NULL,
    staff_name   TEXT NOT NULL DEFAULT 'Console',
    source       TEXT NOT NULL DEFAULT 'web',
    banned_at    INTEGER NOT NULL,
    expires_at   INTEGER DEFAULT NULL,
    active       INTEGER NOT NULL DEFAULT 1,
    unban_reason TEXT DEFAULT ''
);
CREATE INDEX IF NOT EXISTS idx_bans_active ON bans(active, banned_at DESC);
CREATE INDEX IF NOT EXISTS idx_bans_name ON bans(target_name COLLATE NOCASE);
SQL);

        if ($seed) {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM forum_posts')->fetchColumn();
            if ($count === 0) {
                $now = time();
                $stmt = $pdo->prepare(
                    'INSERT INTO forum_posts (category, title, content, author_uuid, author_name, author_role, is_pinned, views, reply_count, last_reply_at, created_at)
                     VALUES (:cat, :title, :content, :uuid, :name, :role, :pin, :views, 0, :ts, :ts)'
                );
                $seeds = [
                    [
                        'cat'   => 'notice',
                        'title' => '欢迎来到 FSGMC.NET 官方社区 — 游戏内绑定账号即可发帖交流',
                        'content' => "欢迎各位岛主来到 FSGMC.NET 全新内置社区！\n\n无需繁琐注册流程，只需点击右上角「玩家登录」，在游戏内输入网页显示的 `/web login 验证码`（或在服内直接输入 `/web`），即可一键绑定你的 Minecraft 角色。\n\n你可以在此分享粘液科技自动化产线布局、展示空岛建筑、向老玩家提问或提交优化建议。",
                        'uuid'  => '932fb9ee-7736-3313-8ca8-17267d09bead',
                        'name'  => 'Fsun_God',
                        'role'  => 'admin',
                        'pin'   => 1,
                        'views' => 42,
                        'ts'    => $now - 3600,
                    ],
                    [
                        'cat'   => 'guide',
                        'title' => '新手粘液空岛起步路线：从第一座刷石机到自动化筛矿',
                        'content' => "刚上岛不知道从哪下手？推荐按以下三步稳扎稳打：\n\n1. 利用初始木箱里的冰与岩浆搭好经典四格圆石刷石机，千万注意岩浆周围木板防火；\n2. 输入 `/sf guide` 领取粘液科技指南，优先解锁【增强型工作台】、【磨石】与【洗矿机】，将圆石转化为筛矿资源；\n3. 尽早做出基础发电机与货运管理器，把筛矿—洗矿—冶炼串成第一条全自动产线，解放双手后再向网络存储（Networks）迈进！",
                        'uuid'  => '932fb9ee-7736-3313-8ca8-17267d09bead',
                        'name'  => 'Fsun_God',
                        'role'  => 'admin',
                        'pin'   => 0,
                        'views' => 28,
                        'ts'    => $now - 7200,
                    ],
                ];
                foreach ($seeds as $s) {
                    $stmt->execute($s);
                }
            }
        }
    }

    /**
     * 获取或自动初始化服务端插件通讯密钥
     *
     * @return array{api_key: string, hmac_secret: string, created_at: int}
     */
    public static function getPluginCredentials(): array
    {
        if (is_file(self::PLUGIN_FILE)) {
            $loaded = @include self::PLUGIN_FILE;
            if (is_array($loaded) && !empty($loaded['api_key']) && !empty($loaded['hmac_secret'])) {
                return $loaded;
            }
        }
        return self::rotatePluginCredentials();
    }

    /**
     * 重新生成服务端插件通讯密钥
     *
     * @return array{api_key: string, hmac_secret: string, created_at: int}
     */
    public static function rotatePluginCredentials(): array
    {
        $creds = [
            'api_key'     => 'fsg_live_' . bin2hex(random_bytes(20)),
            'hmac_secret' => 'whsec_' . bin2hex(random_bytes(24)),
            'created_at'  => time(),
        ];
        ContentStore::writePhpArray(self::PLUGIN_FILE, $creds);
        return $creds;
    }

    /**
     * 验证来自 Minecraft 服务端插件的 HTTP 请求
     * 支持 Authorization: Bearer <api_key>（及可选 X-FSGMC-Signature HMAC 签名增强）
     */
    public static function verifyPluginRequest(string $rawBody): bool
    {
        $creds = self::getPluginCredentials();
        $headers = function_exists('getallheaders') ? array_change_key_case(getallheaders() ?: [], CASE_LOWER) : [];
        $authHeader = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ($headers['authorization'] ?? ''));
        $apiKeyHeader = (string) ($_SERVER['HTTP_X_API_KEY'] ?? ($headers['x-api-key'] ?? ''));

        $providedKey = '';
        if (preg_match('/^Bearer\s+(.+)$/i', trim($authHeader), $m)) {
            $providedKey = trim($m[1]);
        } elseif ($apiKeyHeader !== '') {
            $providedKey = trim($apiKeyHeader);
        }

        if ($providedKey === '' || !hash_equals($creds['api_key'], $providedKey)) {
            return false;
        }

        // 若插件额外携带了 HMAC 签名头，则同时校验签名与 5 分钟防重放时间戳
        $sigHeader = (string) ($_SERVER['HTTP_X_FSGMC_SIGNATURE'] ?? '');
        if ($sigHeader !== '') {
            $ts = (int) ($_SERVER['HTTP_X_FSGMC_TIMESTAMP'] ?? 0);
            if (abs(time() - $ts) > 300) {
                return false;
            }
            $expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $rawBody, $creds['hmac_secret']);
            if (!hash_equals($expected, trim($sigHeader))) {
                return false;
            }
        }

        return true;
    }

    public static function normalizeUuid(string $uuid): string
    {
        $hex = strtolower(preg_replace('/[^0-9a-f]/i', '', $uuid) ?? '');
        if (strlen($hex) === 32) {
            return substr($hex, 0, 8) . '-'
                . substr($hex, 8, 4) . '-'
                . substr($hex, 12, 4) . '-'
                . substr($hex, 16, 4) . '-'
                . substr($hex, 20, 12);
        }
        return trim($uuid);
    }
}
