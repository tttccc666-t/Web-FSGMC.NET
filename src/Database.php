<?php
declare(strict_types=1);

require_once __DIR__ . '/ContentStore.php';

/**
 * SQLite 数据库连接、无损平滑迁移与服务端插件 API 密钥管理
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

    private static function ensureColumn(PDO $pdo, string $table, string $column, string $definition): void
    {
        $cols = $pdo->query("PRAGMA table_info({$table})")->fetchAll();
        foreach ($cols as $col) {
            if (($col['name'] ?? '') === $column) {
                return;
            }
        }
        $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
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
    sf_researches    INTEGER DEFAULT 0,
    sf_total         INTEGER DEFAULT 0,
    balance          REAL DEFAULT 0.0,
    points           INTEGER DEFAULT 0,
    prefix           TEXT DEFAULT '',
    web_bound        INTEGER DEFAULT 0,
    bound_rewarded   INTEGER DEFAULT 0,
    role             TEXT NOT NULL DEFAULT 'player',
    first_seen_at    INTEGER NOT NULL,
    last_seen_at     INTEGER NOT NULL,
    created_at       INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_players_username ON players(username COLLATE NOCASE);
CREATE INDEX IF NOT EXISTS idx_players_level ON players(island_level DESC);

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
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    category       TEXT NOT NULL DEFAULT 'guide',
    title          TEXT NOT NULL,
    content        TEXT NOT NULL,
    content_format TEXT NOT NULL DEFAULT 'text',
    cover_image    TEXT DEFAULT '',
    author_uuid    TEXT NOT NULL,
    author_name    TEXT NOT NULL,
    author_role    TEXT NOT NULL DEFAULT 'player',
    is_pinned      INTEGER NOT NULL DEFAULT 0,
    views          INTEGER NOT NULL DEFAULT 0,
    reply_count    INTEGER NOT NULL DEFAULT 0,
    last_reply_at  INTEGER NOT NULL,
    created_at     INTEGER NOT NULL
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
    punish_type  TEXT NOT NULL DEFAULT 'ban',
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

CREATE TABLE IF NOT EXISTS islands (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    island_id    TEXT NOT NULL UNIQUE,
    island_name  TEXT NOT NULL,
    owner_uuid   TEXT NOT NULL,
    owner_name   TEXT NOT NULL,
    members_json TEXT NOT NULL DEFAULT '[]',
    island_level INTEGER NOT NULL DEFAULT 0,
    sf_machines  INTEGER NOT NULL DEFAULT 0,
    warp_enabled INTEGER NOT NULL DEFAULT 0,
    biome        TEXT DEFAULT 'PLAINS',
    description  TEXT DEFAULT '',
    updated_at   INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_islands_level ON islands(island_level DESC);

CREATE TABLE IF NOT EXISTS server_events (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    event_type  TEXT NOT NULL DEFAULT 'milestone',
    player_uuid TEXT DEFAULT '',
    player_name TEXT DEFAULT '',
    message     TEXT NOT NULL,
    extra_json  TEXT NOT NULL DEFAULT '{}',
    created_at  INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_events_time ON server_events(created_at DESC);

CREATE TABLE IF NOT EXISTS plugin_tasks (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    target_uuid    TEXT DEFAULT '',
    target_name    TEXT DEFAULT '',
    task_type      TEXT NOT NULL DEFAULT 'command',
    command_str    TEXT NOT NULL,
    payload_json   TEXT NOT NULL DEFAULT '{}',
    require_online INTEGER NOT NULL DEFAULT 1,
    status         TEXT NOT NULL DEFAULT 'pending',
    result_msg     TEXT DEFAULT '',
    created_at     INTEGER NOT NULL,
    executed_at    INTEGER DEFAULT NULL
);
CREATE INDEX IF NOT EXISTS idx_tasks_status ON plugin_tasks(status, created_at ASC);
SQL);

        // 对旧库执行幂等列升级
        self::ensureColumn($pdo, 'players', 'sf_researches', 'INTEGER DEFAULT 0');
        self::ensureColumn($pdo, 'players', 'sf_total', 'INTEGER DEFAULT 0');
        self::ensureColumn($pdo, 'players', 'balance', 'REAL DEFAULT 0.0');
        self::ensureColumn($pdo, 'players', 'points', 'INTEGER DEFAULT 0');
        self::ensureColumn($pdo, 'players', 'prefix', "TEXT DEFAULT ''");
        self::ensureColumn($pdo, 'players', 'web_bound', 'INTEGER DEFAULT 0');
        self::ensureColumn($pdo, 'players', 'bound_rewarded', 'INTEGER DEFAULT 0');
        self::ensureColumn($pdo, 'forum_posts', 'content_format', "TEXT NOT NULL DEFAULT 'text'");
        self::ensureColumn($pdo, 'forum_posts', 'cover_image', "TEXT DEFAULT ''");
        self::ensureColumn($pdo, 'bans', 'punish_type', "TEXT NOT NULL DEFAULT 'ban'");

        if ($seed) {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM forum_posts')->fetchColumn();
            if ($count === 0) {
                $now = time();
                $stmt = $pdo->prepare(
                    "INSERT INTO forum_posts (category, title, content, content_format, author_uuid, author_name, author_role, is_pinned, views, reply_count, last_reply_at, created_at)
                     VALUES (:cat, :title, :content, 'text', :uuid, :name, :role, :pin, :views, 0, :ts, :ts)"
                );
                $stmt->execute([
                    ':cat'     => 'notice',
                    ':title'   => '欢迎来到 FSGMC.NET 官方社区 — 支持富文本与截图粘贴发帖',
                    ':content' => "欢迎各位岛主来到 FSGMC.NET 内置社区！\n\n点击右上角「玩家登录」并在服内输入 `/web login 验证码` 即可一键绑定角色。发帖页现已支持富文本排版与直接 Ctrl+V 粘贴 Minecraft F2 游戏截图。",
                    ':uuid'    => '932fb9ee-7736-3313-8ca8-17267d09bead',
                    ':name'    => 'Fsun_God',
                    ':role'    => 'admin',
                    ':pin'     => 1,
                    ':views'   => 36,
                    ':ts'      => $now - 3600,
                ]);
            }
        }
    }

    /**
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

    public static function verifyPluginRequest(string $rawBody = ''): bool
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

        $sigHeader = (string) ($_SERVER['HTTP_X_FSGMC_SIGNATURE'] ?? ($headers['x-fsgmc-signature'] ?? ''));
        if ($sigHeader !== '') {
            $ts = (int) ($_SERVER['HTTP_X_FSGMC_TIMESTAMP'] ?? ($headers['x-fsgmc-timestamp'] ?? 0));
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
