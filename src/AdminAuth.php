<?php
declare(strict_types=1);

require_once __DIR__ . '/ContentStore.php';

/**
 * 轻量安全后台认证（Session + CSRF + 首次初始化向导 + 防爆破限流）
 * 凭据存于 storage/data/auth.php（已在 .gitignore 忽略，开源仓库零凭据泄露）。
 */
final class AdminAuth
{
    private const AUTH_FILE = __DIR__ . '/../storage/data/auth.php';
    private const RATE_DIR  = __DIR__ . '/../storage/cache/ratelimit';

    public static function bootSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

        session_name('FSGMC_ADMIN_SID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function isInitialized(): bool
    {
        if (!is_file(self::AUTH_FILE)) {
            return false;
        }
        $data = @include self::AUTH_FILE;
        return is_array($data) && !empty($data['username']) && !empty($data['password_hash']);
    }

    public static function isAuthenticated(): bool
    {
        self::bootSession();
        return !empty($_SESSION['admin_logged_in']) && !empty($_SESSION['admin_user']);
    }

    public static function currentUser(): ?string
    {
        self::bootSession();
        return self::isAuthenticated() ? (string) $_SESSION['admin_user'] : null;
    }

    public static function csrfToken(): string
    {
        self::bootSession();
        return (string) $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::bootSession();
        return is_string($token) && hash_equals((string) $_SESSION['csrf_token'], $token);
    }

    public static function initialize(string $username, string $password): void
    {
        if (self::isInitialized()) {
            throw new RuntimeException('管理员账号已初始化。');
        }
        $username = trim($username);
        if (strlen($username) < 2 || strlen($username) > 32) {
            throw new InvalidArgumentException('用户名长度需在 2 到 32 位之间。');
        }
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('密码长度至少需要 8 位。');
        }

        ContentStore::writePhpArray(self::AUTH_FILE, [
            'username'      => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'created_at'    => time(),
        ]);

        self::bootSession();
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user'] = $username;
    }

    public static function login(string $username, string $password): bool
    {
        self::bootSession();
        if (!self::isInitialized()) {
            return false;
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (self::isRateLimited($ip)) {
            throw new RuntimeException('登录失败次数过多，请 60 秒后再试。');
        }

        $data = @include self::AUTH_FILE;
        $valid = is_array($data)
            && hash_equals((string) $data['username'], trim($username))
            && password_verify($password, (string) $data['password_hash']);

        if (!$valid) {
            self::recordFailure($ip);
            return false;
        }

        self::clearFailures($ip);
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user'] = (string) $data['username'];
        return true;
    }

    public static function updatePassword(string $currentPassword, string $newPassword, ?string $newUsername = null): void
    {
        if (!self::isInitialized()) {
            throw new RuntimeException('账号尚未初始化。');
        }
        $data = @include self::AUTH_FILE;
        if (!is_array($data) || !password_verify($currentPassword, (string) $data['password_hash'])) {
            throw new InvalidArgumentException('当前密码不正确。');
        }
        if (strlen($newPassword) < 8) {
            throw new InvalidArgumentException('新密码长度至少需要 8 位。');
        }
        $username = $newUsername !== null && trim($newUsername) !== '' ? trim($newUsername) : (string) $data['username'];

        ContentStore::writePhpArray(self::AUTH_FILE, [
            'username'      => $username,
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'updated_at'    => time(),
        ]);

        self::bootSession();
        $_SESSION['admin_user'] = $username;
    }

    public static function logout(): void
    {
        self::bootSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    private static function rateFile(string $ip): string
    {
        return self::RATE_DIR . '/' . hash('sha256', $ip) . '.json';
    }

    private static function isRateLimited(string $ip): bool
    {
        $file = self::rateFile($ip);
        if (!is_file($file)) return false;
        $d = json_decode((string) @file_get_contents($file), true);
        if (!is_array($d)) return false;
        if (time() - (int) ($d['last'] ?? 0) > 60) {
            @unlink($file);
            return false;
        }
        return (int) ($d['count'] ?? 0) >= 5;
    }

    private static function recordFailure(string $ip): void
    {
        if (!is_dir(self::RATE_DIR)) {
            @mkdir(self::RATE_DIR, 0750, true);
        }
        $file = self::rateFile($ip);
        $count = 0;
        if (is_file($file)) {
            $d = json_decode((string) @file_get_contents($file), true);
            if (is_array($d) && time() - (int) ($d['last'] ?? 0) <= 60) {
                $count = (int) ($d['count'] ?? 0);
            }
        }
        @file_put_contents($file, json_encode(['count' => $count + 1, 'last' => time()]), LOCK_EX);
    }

    private static function clearFailures(string $ip): void
    {
        $file = self::rateFile($ip);
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
