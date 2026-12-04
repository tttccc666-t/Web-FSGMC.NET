<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/HtmlSanitizer.php';

/**
 * 原生内置社区论坛（支持富文本 HTML + 图片封面 + 分类 + 置顶）与全类型处罚公示服务
 */
final class CommunityStore
{
    public const CATEGORIES = [
        'notice'   => '官方公告',
        'guide'    => '粘液攻略',
        'showcase' => '空岛展示',
        'qa'       => '问答求助',
        'feedback' => '反馈建议',
    ];

    public const PUNISH_TYPES = [
        'ban'  => '封禁',
        'mute' => '禁言',
        'kick' => '踢出',
        'warn' => '警告',
    ];

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function listPosts(?string $category = null, int $page = 1, int $perPage = 15): array
    {
        $pdo = Database::conn();
        $offset = max(0, ($page - 1) * $perPage);

        if ($category !== null && $category !== '' && isset(self::CATEGORIES[$category])) {
            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM forum_posts WHERE category = :c');
            $cntStmt->execute([':c' => $category]);
            $total = (int) $cntStmt->fetchColumn();

            $stmt = $pdo->prepare(
                'SELECT * FROM forum_posts WHERE category = :c
                 ORDER BY is_pinned DESC, last_reply_at DESC LIMIT :lim OFFSET :off'
            );
            $stmt->bindValue(':c', $category, PDO::PARAM_STR);
            $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $total = (int) $pdo->query('SELECT COUNT(*) FROM forum_posts')->fetchColumn();
            $stmt = $pdo->prepare(
                'SELECT * FROM forum_posts ORDER BY is_pinned DESC, last_reply_at DESC LIMIT :lim OFFSET :off'
            );
            $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $stmt->execute();
        }

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }

    /**
     * @return array{post: array<string, mixed>, replies: array<int, array<string, mixed>>}|null
     */
    public static function getPostWithReplies(int $postId, bool $incrementView = true): ?array
    {
        $pdo = Database::conn();
        if ($incrementView) {
            $pdo->prepare('UPDATE forum_posts SET views = views + 1 WHERE id = :id')->execute([':id' => $postId]);
        }

        $stmt = $pdo->prepare('SELECT * FROM forum_posts WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $postId]);
        $post = $stmt->fetch();
        if (!$post) {
            return null;
        }

        $rStmt = $pdo->prepare('SELECT * FROM forum_replies WHERE post_id = :pid ORDER BY created_at ASC');
        $rStmt->execute([':pid' => $postId]);

        return ['post' => $post, 'replies' => $rStmt->fetchAll()];
    }

    /**
     * 发布支持安全富文本 HTML 与图片的社区主题
     *
     * @param array<string, mixed> $author
     */
    public static function createPost(
        string $category,
        string $title,
        string $content,
        array $author,
        bool $allowNotice = false,
        string $format = 'html'
    ): int {
        if (!isset(self::CATEGORIES[$category])) {
            $category = 'qa';
        }
        if ($category === 'notice' && !$allowNotice && ($author['role'] ?? 'player') !== 'admin') {
            $category = 'guide';
        }

        $cleanTitle = mb_substr(trim($title), 0, 100, 'UTF-8');
        if (mb_strlen($cleanTitle, 'UTF-8') < 3) {
            throw new InvalidArgumentException('帖子标题至少需要 3 个字符。');
        }

        $cover = '';
        if ($format === 'html') {
            $sanitized = HtmlSanitizer::clean($content);
            if ($sanitized['text_length'] < 4) {
                throw new InvalidArgumentException('帖子正文内容过短。');
            }
            $cleanBody = $sanitized['html'];
            $cover = $sanitized['cover'];
        } else {
            $cleanBody = mb_substr(trim($content), 0, 12000, 'UTF-8');
            if (mb_strlen($cleanBody, 'UTF-8') < 4) {
                throw new InvalidArgumentException('帖子正文内容过短。');
            }
            $format = 'text';
        }

        $now = time();
        $pdo = Database::conn();
        $stmt = $pdo->prepare(
            'INSERT INTO forum_posts (category, title, content, content_format, cover_image, author_uuid, author_name, author_role, is_pinned, views, reply_count, last_reply_at, created_at)
             VALUES (:cat, :title, :body, :fmt, :cover, :uuid, :name, :role, 0, 1, 0, :now, :now)'
        );
        $stmt->execute([
            ':cat'   => $category,
            ':title' => $cleanTitle,
            ':body'  => $cleanBody,
            ':fmt'   => $format,
            ':cover' => $cover,
            ':uuid'  => (string) $author['uuid'],
            ':name'  => (string) $author['username'],
            ':role'  => (string) ($author['role'] ?? 'player'),
            ':now'   => $now,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $author
     */
    public static function createReply(int $postId, string $content, array $author): void
    {
        $cleanBody = mb_substr(trim($content), 0, 3000, 'UTF-8');
        if (mb_strlen($cleanBody, 'UTF-8') < 2) {
            throw new InvalidArgumentException('回复内容不能为空。');
        }

        $pdo = Database::conn();
        $chk = $pdo->prepare('SELECT id FROM forum_posts WHERE id = :id LIMIT 1');
        $chk->execute([':id' => $postId]);
        if (!$chk->fetch()) {
            throw new InvalidArgumentException('目标帖子不存在。');
        }

        $now = time();
        $pdo->prepare(
            'INSERT INTO forum_replies (post_id, content, author_uuid, author_name, author_role, created_at)
             VALUES (:pid, :body, :uuid, :name, :role, :now)'
        )->execute([
            ':pid'  => $postId,
            ':body' => $cleanBody,
            ':uuid' => (string) $author['uuid'],
            ':name' => (string) $author['username'],
            ':role' => (string) ($author['role'] ?? 'player'),
            ':now'   => $now,
        ]);

        $pdo->prepare(
            'UPDATE forum_posts SET reply_count = reply_count + 1, last_reply_at = :now WHERE id = :id'
        )->execute([':now' => $now, ':id' => $postId]);
    }

    public static function togglePinPost(int $postId): void
    {
        Database::conn()->prepare('UPDATE forum_posts SET is_pinned = CASE WHEN is_pinned = 1 THEN 0 ELSE 1 END WHERE id = :id')
            ->execute([':id' => $postId]);
    }

    public static function deletePost(int $postId): void
    {
        Database::conn()->prepare('DELETE FROM forum_posts WHERE id = :id')->execute([':id' => $postId]);
    }

    /* ==================== 封禁与处罚公示模块 ==================== */

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int, active_count: int}
     */
    public static function listBans(?string $search = null, string $filter = 'all', int $page = 1, int $perPage = 25): array
    {
        $pdo = Database::conn();
        $now = time();
        $pdo->prepare('UPDATE bans SET active = 0 WHERE active = 1 AND expires_at IS NOT NULL AND expires_at <= :now')
            ->execute([':now' => $now]);

        $where = [];
        $params = [];

        if ($filter === 'active') {
            $where[] = 'active = 1';
        } elseif ($filter === 'expired') {
            $where[] = 'active = 0';
        }

        if ($search !== null && trim($search) !== '') {
            $where[] = '(target_name LIKE :q OR target_uuid LIKE :q OR reason LIKE :q)';
            $params[':q'] = '%' . trim($search) . '%';
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM bans {$whereSql}");
        $cntStmt->execute($params);
        $total = (int) $cntStmt->fetchColumn();

        $activeCount = (int) $pdo->query('SELECT COUNT(*) FROM bans WHERE active = 1')->fetchColumn();

        $offset = max(0, ($page - 1) * $perPage);
        $stmt = $pdo->prepare("SELECT * FROM bans {$whereSql} ORDER BY banned_at DESC LIMIT :lim OFFSET :off");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items'        => $stmt->fetchAll(),
            'total'        => $total,
            'active_count' => $activeCount,
        ];
    }

    public static function addBan(
        string $targetName,
        string $reason,
        string $staffName = 'Admin',
        ?int $expiresAt = null,
        string $targetUuid = '',
        string $source = 'web',
        ?int $bannedAt = null,
        string $punishType = 'ban'
    ): int {
        $cleanName = mb_substr(trim($targetName), 0, 32, 'UTF-8');
        $cleanReason = mb_substr(trim($reason), 0, 300, 'UTF-8');
        if ($cleanName === '' || $cleanReason === '') {
            throw new InvalidArgumentException('被处罚玩家名称与原因不能为空。');
        }
        if (!isset(self::PUNISH_TYPES[$punishType])) {
            $punishType = 'ban';
        }
        $isInstant = in_array($punishType, ['kick', 'warn'], true);

        $pdo = Database::conn();
        $stmt = $pdo->prepare(
            'INSERT INTO bans (punish_type, target_uuid, target_name, reason, staff_name, source, banned_at, expires_at, active)
             VALUES (:ptype, :uuid, :name, :reason, :staff, :src, :bat, :exp, :act)'
        );
        $stmt->execute([
            ':ptype'  => $punishType,
            ':uuid'   => $targetUuid !== '' ? Database::normalizeUuid($targetUuid) : '',
            ':name'   => $cleanName,
            ':reason' => $cleanReason,
            ':staff'  => mb_substr(trim($staffName) ?: 'Console', 0, 32, 'UTF-8'),
            ':src'    => $source,
            ':bat'    => $bannedAt ?? time(),
            ':exp'    => $isInstant ? null : $expiresAt,
            ':act'    => $isInstant ? 0 : 1,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public static function unban(int $banId, string $unbanReason = ''): void
    {
        Database::conn()->prepare('UPDATE bans SET active = 0, unban_reason = :r WHERE id = :id')
            ->execute([':r' => mb_substr(trim($unbanReason), 0, 200, 'UTF-8'), ':id' => $banId]);
    }

    public static function unbanByPlayer(string $nameOrUuid, string $unbanReason = '', ?string $punishType = null): int
    {
        $q = trim($nameOrUuid);
        $norm = Database::normalizeUuid($q);
        $sql = 'UPDATE bans SET active = 0, unban_reason = :r WHERE active = 1 AND (target_name = :q COLLATE NOCASE OR target_uuid = :u)';
        $params = [':r' => mb_substr(trim($unbanReason), 0, 200, 'UTF-8'), ':q' => $q, ':u' => $norm];
        if ($punishType !== null && isset(self::PUNISH_TYPES[$punishType])) {
            $sql .= ' AND punish_type = :pt';
            $params[':pt'] = $punishType;
        }
        $stmt = Database::conn()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function deleteBan(int $banId): void
    {
        Database::conn()->prepare('DELETE FROM bans WHERE id = :id')->execute([':id' => $banId]);
    }
}
