<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * 玩家官网账号与游戏内双向绑定/免密登录服务
 * 支持：
 *  1) 网页生成 6 位绑定码 -> 玩家在服内输入 `/web login <CODE>` -> 网页自动完成登录与绑定
 *  2) 玩家在服内输入 `/web` -> 插件请求一次性免密链接 -> 点击聊天栏链接直登官网
 *  3) 绑定后可选设置官网独立密码，后续支持账号密码直接登录
 */
final class PlayerAuth
{
    public static function bootSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

        session_name('FSGMC_SID');
        session_set_cookie_params([
            'lifetime' => 86400 * 14,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        if (empty($_SESSION['user_csrf'])) {
            $_SESSION['user_csrf'] = bin2hex(random_bytes(24));
        }
    }

    public static function csrf(): string
    {
        self::bootSession();
        return (string) $_SESSION['user_csrf'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::bootSession();
        return is_string($token) && hash_equals((string) $_SESSION['user_csrf'], $token);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function currentPlayer(): ?array
    {
        self::bootSession();
        $id = (int) ($_SESSION['player_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $stmt = Database::conn()->prepare('SELECT * FROM players WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public static function loginSession(int $playerId): void
    {
        self::bootSession();
        session_regenerate_id(true);
        $_SESSION['player_id'] = $playerId;
    }

    public static function logout(): void
    {
        self::bootSession();
        unset($_SESSION['player_id']);
    }

    /**
     * 更新或注册来自服务端的 Minecraft 玩家记录
     *
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    public static function upsertPlayer(string $uuid, string $username, array $meta = []): array
    {
        $pdo = Database::conn();
        $normUuid = Database::normalizeUuid($uuid);
        $cleanName = mb_substr(trim($username), 0, 32, 'UTF-8');
        if ($normUuid === '' || $cleanName === '') {
            throw new InvalidArgumentException('UUID 与玩家名称不能为空。');
        }

        $now = time();
        $stmt = $pdo->prepare('SELECT * FROM players WHERE uuid = :uuid LIMIT 1');
        $stmt->execute([':uuid' => $normUuid]);
        $existing = $stmt->fetch();

        $islandLevel = isset($meta['island_level']) ? max(0, (int) $meta['island_level']) : null;
        $playtime = isset($meta['playtime_minutes']) ? max(0, (int) $meta['playtime_minutes']) : null;
        $sfRes = isset($meta['sf_researches']) ? max(0, (int) $meta['sf_researches']) : null;
        $sfTot = isset($meta['sf_total']) ? max(0, (int) $meta['sf_total']) : null;
        $balance = isset($meta['balance']) ? (float) $meta['balance'] : null;
        $points = isset($meta['points']) ? max(0, (int) $meta['points']) : null;
        $prefix = isset($meta['prefix']) ? mb_substr(trim((string) $meta['prefix']), 0, 32, 'UTF-8') : null;
        $webBound = !empty($meta['web_bound']) ? 1 : null;
        $role = isset($meta['role']) && in_array($meta['role'], ['player', 'mod', 'admin'], true)
            ? (string) $meta['role']
            : null;

        if ($existing) {
            $upd = $pdo->prepare(
                'UPDATE players SET
                    username = :name,
                    island_level = COALESCE(:il, island_level),
                    playtime_minutes = COALESCE(:pt, playtime_minutes),
                    sf_researches = COALESCE(:sfr, sf_researches),
                    sf_total = COALESCE(:sft, sf_total),
                    balance = COALESCE(:bal, balance),
                    points = COALESCE(:pts, points),
                    prefix = COALESCE(:pfx, prefix),
                    web_bound = COALESCE(:wb, web_bound),
                    role = COALESCE(:role, role),
                    last_seen_at = :now
                 WHERE id = :id'
            );
            $upd->execute([
                ':name' => $cleanName,
                ':il'   => $islandLevel,
                ':pt'   => $playtime,
                ':sfr'  => $sfRes,
                ':sft'  => $sfTot,
                ':bal'  => $balance,
                ':pts'  => $points,
                ':pfx'  => $prefix,
                ':wb'   => $webBound,
                ':role' => $role,
                ':now'  => $now,
                ':id'   => $existing['id'],
            ]);
            $stmt->execute([':uuid' => $normUuid]);
            return (array) $stmt->fetch();
        }

        $ins = $pdo->prepare(
            'INSERT INTO players (uuid, username, island_level, playtime_minutes, sf_researches, sf_total, balance, points, prefix, web_bound, role, first_seen_at, last_seen_at, created_at)
             VALUES (:uuid, :name, :il, :pt, :sfr, :sft, :bal, :pts, :pfx, :wb, :role, :now, :now, :now)'
        );
        $ins->execute([
            ':uuid' => $normUuid,
            ':name' => $cleanName,
            ':il'   => $islandLevel ?? 0,
            ':pt'   => $playtime ?? 0,
            ':sfr'  => $sfRes ?? 0,
            ':sft'  => $sfTot ?? 0,
            ':bal'  => $balance ?? 0.0,
            ':pts'  => $points ?? 0,
            ':pfx'  => $prefix ?? '',
            ':wb'   => $webBound ?? 0,
            ':role' => $role ?? 'player',
            ':now'  => $now,
        ]);

        $stmt->execute([':uuid' => $normUuid]);
        return (array) $stmt->fetch();
    }

    /**
     * 流程 A（网页发起）：生成 6 位高辨识度验证码 + 浏览器轮询令牌（有效期 5 分钟）
     *
     * @return array{code: string, poll_token: string, expires_at: int, expires_in: int}
     */
    public static function createWebLoginCode(): array
    {
        $pdo = Database::conn();
        $now = time();
        $pdo->prepare('DELETE FROM auth_tokens WHERE expires_at < :now')->execute([':now' => $now]);

        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $pollToken = bin2hex(random_bytes(24));
        $expiresAt = $now + 300;

        $stmt = $pdo->prepare(
            'INSERT INTO auth_tokens (code, flow, poll_token, status, expires_at, created_at)
             VALUES (:code, :flow, :poll, :status, :exp, :now)'
        );
        $stmt->execute([
            ':code'   => $code,
            ':flow'   => 'web_to_game',
            ':poll'   => $pollToken,
            ':status' => 'pending',
            ':exp'    => $expiresAt,
            ':now'    => $now,
        ]);

        return [
            'code'       => $code,
            'poll_token' => $pollToken,
            'expires_at' => $expiresAt,
            'expires_in' => 300,
        ];
    }

    /**
     * 流程 A（插件回调）：玩家在服内执行 `/web login <CODE>` 时调用
     *
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    public static function verifyCodeFromPlugin(string $code, string $uuid, string $username, array $meta = []): array
    {
        $pdo = Database::conn();
        $now = time();
        $cleanCode = strtoupper(trim($code));

        $stmt = $pdo->prepare(
            "SELECT * FROM auth_tokens WHERE code = :code AND flow = 'web_to_game' AND status = 'pending' AND expires_at >= :now LIMIT 1"
        );
        $stmt->execute([':code' => $cleanCode, ':now' => $now]);
        $tokenRow = $stmt->fetch();

        if (!$tokenRow) {
            throw new InvalidArgumentException('验证码无效或已过期，请刷新网页重新获取。');
        }

        $meta['web_bound'] = 1;
        $player = self::upsertPlayer($uuid, $username, $meta);

        $upd = $pdo->prepare(
            "UPDATE auth_tokens SET uuid = :uuid, username = :name, status = 'verified' WHERE id = :id"
        );
        $upd->execute([
            ':uuid' => $player['uuid'],
            ':name' => $player['username'],
            ':id'   => $tokenRow['id'],
        ]);

        return $player;
    }

    /**
     * 流程 A（网页轮询）：检测验证码是否已在游戏内确认，若已确认则自动建立登录会话
     *
     * @return array<string, mixed>
     */
    public static function pollWebLoginCode(string $pollToken): array
    {
        $pdo = Database::conn();
        $now = time();

        $stmt = $pdo->prepare(
            "SELECT * FROM auth_tokens WHERE poll_token = :poll AND flow = 'web_to_game' LIMIT 1"
        );
        $stmt->execute([':poll' => trim($pollToken)]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['expires_at'] < $now || $row['status'] === 'consumed') {
            return ['status' => 'expired'];
        }

        if ($row['status'] !== 'verified' || empty($row['uuid'])) {
            return ['status' => 'pending', 'remaining' => (int) $row['expires_at'] - $now];
        }

        $pdo->prepare("UPDATE auth_tokens SET status = 'consumed' WHERE id = :id")
            ->execute([':id' => $row['id']]);

        $pStmt = $pdo->prepare('SELECT * FROM players WHERE uuid = :uuid LIMIT 1');
        $pStmt->execute([':uuid' => $row['uuid']]);
        $player = $pStmt->fetch();
        if (!$player) {
            return ['status' => 'expired'];
        }

        self::loginSession((int) $player['id']);
        return [
            'status'   => 'authenticated',
            'username' => $player['username'],
            'uuid'     => $player['uuid'],
        ];
    }

    /**
     * 流程 B（插件直接申请免密登录链接）：玩家在服内执行 `/web` 时调用
     *
     * @param array<string, mixed> $meta
     * @return array{token: string, expires_in: int, player: array<string, mixed>}
     */
    public static function createMagicTokenFromPlugin(string $uuid, string $username, array $meta = []): array
    {
        $pdo = Database::conn();
        $now = time();
        $meta['web_bound'] = 1;
        $player = self::upsertPlayer($uuid, $username, $meta);

        $token = bin2hex(random_bytes(24));
        $stmt = $pdo->prepare(
            "INSERT INTO auth_tokens (code, flow, uuid, username, status, expires_at, created_at)
             VALUES (:code, 'game_to_web', :uuid, :name, 'verified', :exp, :now)"
        );
        $stmt->execute([
            ':code' => $token,
            ':uuid' => $player['uuid'],
            ':name' => $player['username'],
            ':exp'  => $now + 300,
            ':now'  => $now,
        ]);

        return [
            'token'      => $token,
            'expires_in' => 300,
            'player'     => $player,
        ];
    }

    /**
     * 流程 B（玩家点击聊天栏免密链接进入网页）
     */
    public static function consumeMagicToken(string $token): ?array
    {
        $pdo = Database::conn();
        $now = time();
        $stmt = $pdo->prepare(
            "SELECT * FROM auth_tokens WHERE code = :code AND flow = 'game_to_web' AND status = 'verified' AND expires_at >= :now LIMIT 1"
        );
        $stmt->execute([':code' => trim($token), ':now' => $now]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $pdo->prepare("UPDATE auth_tokens SET status = 'consumed' WHERE id = :id")
            ->execute([':id' => $row['id']]);

        $pStmt = $pdo->prepare('SELECT * FROM players WHERE uuid = :uuid LIMIT 1');
        $pStmt->execute([':uuid' => $row['uuid']]);
        $player = $pStmt->fetch();
        if (!$player) {
            return null;
        }

        self::loginSession((int) $player['id']);
        return $player;
    }

    public static function loginWithPassword(string $username, string $password): ?array
    {
        $stmt = Database::conn()->prepare('SELECT * FROM players WHERE username = :u COLLATE NOCASE LIMIT 1');
        $stmt->execute([':u' => trim($username)]);
        $player = $stmt->fetch();
        if (!$player || empty($player['password_hash'])) {
            return null;
        }
        if (!password_verify($password, (string) $player['password_hash'])) {
            return null;
        }
        self::loginSession((int) $player['id']);
        return $player;
    }

    public static function updateProfile(int $playerId, ?string $newPassword, ?string $bio): void
    {
        $pdo = Database::conn();
        if ($newPassword !== null && $newPassword !== '') {
            if (strlen($newPassword) < 6) {
                throw new InvalidArgumentException('网页密码长度至少需要 6 位。');
            }
            $pdo->prepare('UPDATE players SET password_hash = :h WHERE id = :id')
                ->execute([':h' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => $playerId]);
        }
        if ($bio !== null) {
            $cleanBio = mb_substr(trim($bio), 0, 160, 'UTF-8');
            $pdo->prepare('UPDATE players SET bio = :b WHERE id = :id')
                ->execute([':b' => $cleanBio, ':id' => $playerId]);
        }
    }

    public static function avatarUrl(string $uuidOrName, int $size = 48): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $uuidOrName) ?: 'Steve';
        return "https://mc-heads.net/avatar/{$clean}/{$size}";
    }
}
