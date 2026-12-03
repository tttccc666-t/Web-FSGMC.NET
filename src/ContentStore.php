<?php
declare(strict_types=1);

/**
 * 站点内容持久化存储（默认配置 config/server.php + 后台覆盖 storage/data/content.php）
 * 使用 PHP 文件形式存储，即便被直接 HTTP 访问也只返回空内容，零泄露风险。
 */
final class ContentStore
{
    private const DATA_FILE = __DIR__ . '/../storage/data/content.php';
    private const DEFAULT_FILE = __DIR__ . '/../config/server.php';

    /** @var array<int, string> 允许在后台编辑的配置区块 */
    public const EDITABLE_KEYS = [
        'site',
        'server',
        'hero',
        'statements',
        'features',
        'addons',
        'steps',
        'commands',
        'rules',
        'announcements',
        'community',
    ];

    /**
     * 读取合并后的完整站点配置
     *
     * @return array<string, mixed>
     */
    public static function load(): array
    {
        /** @var array<string, mixed> $defaults */
        $defaults = require self::DEFAULT_FILE;

        if (!is_file(self::DATA_FILE)) {
            return $defaults;
        }

        $overrides = @include self::DATA_FILE;
        if (!is_array($overrides)) {
            return $defaults;
        }

        $merged = $defaults;
        foreach (self::EDITABLE_KEYS as $key) {
            if (!array_key_exists($key, $overrides)) {
                continue;
            }
            if (in_array($key, ['site', 'server', 'hero'], true) && is_array($defaults[$key] ?? null) && is_array($overrides[$key])) {
                $merged[$key] = array_merge($defaults[$key], $overrides[$key]);
            } else {
                $merged[$key] = $overrides[$key];
            }
        }

        return $merged;
    }

    /**
     * 保存后台修改的指定区块
     *
     * @param array<string, mixed> $patch
     */
    public static function saveSection(string $section, array $data): void
    {
        if (!in_array($section, self::EDITABLE_KEYS, true)) {
            throw new InvalidArgumentException("Unsupported section: {$section}");
        }

        $current = [];
        if (is_file(self::DATA_FILE)) {
            $loaded = @include self::DATA_FILE;
            if (is_array($loaded)) {
                $current = $loaded;
            }
        }

        $current[$section] = $data;
        self::writePhpArray(self::DATA_FILE, $current);
    }

    /**
     * 恢复为 config/server.php 默认配置
     */
    public static function reset(): void
    {
        if (is_file(self::DATA_FILE)) {
            @unlink(self::DATA_FILE);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate(self::DATA_FILE, true);
            }
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function writePhpArray(string $path, array $payload): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException("Unable to create storage directory: {$dir}");
        }

        $export = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($payload, true) . ";\n";
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $export, LOCK_EX) === false) {
            throw new RuntimeException("Failed to write file: {$path}");
        }
        @chmod($tmp, 0640);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Failed to commit file: {$path}");
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }
}
