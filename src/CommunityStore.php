<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * 原生内置社区论坛（发帖、回帖、置顶、分类筛选）与封禁公示（查询、搜索、插件同步、后台管理）服务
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

    /* ==================== 论坛模块 ==================== */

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

    public static function createPost(string $category, string $title, string $content, array $author, bool $allowNotice = false): int
    {
        if (!isset(self::CATEGORIES[$category])) {
            $category = 'qa';
        }
        if ($category === 'notice' && !$allowNotice && ($author['role'] ?? 'player') !== 'admin') {
            $category = 'guide';
        }

        $cleanTitle = mb_substr(trim($title), 0, 100, 'UTF-8');
        $cleanBody  = mb_substr(trim($content), 0, 8000, 'UTF-8');
        if (mb_strlen($cleanTitle, 'UTF-8') < 3) {
            throw new InvalidArgumentException('帖子标题至少需要 3 个字符。');
        }
        if (mb_strlen($cleanBody, 'UTF-8') < 5) {
            throw new InvalidArgumentException('帖子正文内容过短。');
        }

        $now = time();
        $pdo = Database::conn();
        $stmt = $pdo->prepare(
            'INSERT INTO forum_posts (category, title, content, author_uuid, author_name, author_role, is_pinned, views, reply_count, last_reply_at, created_at)
             VALUES (:cat, :title, :body, :uuid, :name, :role, 0, 1, 0, :now, :now)'
        );
        $stmt->execute([
            ':cat'   => $category,
            ':title' => $cleanTitle,
            ':body'  => $cleanBody,
            ':uuid'  => (string) $author['uuid'],
            ':name'  => (string) $author['username'],
            ':role'  => (string) ($author['role'] ?? 'player'),
            ':now'   => $now,
        ]);

        return (int) $pdo->lastInsertId();
    }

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
            ':now'  => $now,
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

    /* ==================== 封禁公示模块 ==================== */

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int, active_count: int}
     */
    public static function listBans(?string $search = null, string $filter = 'all', int $page = 1, int $perPage = 25): array
    {
        $pdo = Database::conn();
        $now = time();
        // 自动将已到期的临时封禁标记为非激活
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
        ?int $bannedAt = null
    ): int {
        $cleanName = mb_substr(trim($targetName), 0, 32, 'UTF-8');
        $cleanReason = mb_substr(trim($reason), 0, 300, 'UTF-8');
        if ($cleanName === '' || $cleanReason === '') {
            throw new InvalidArgumentException('被处罚玩家名称与原因不能为空。');
        }

        $pdo = Database::conn();
        $stmt = $pdo->prepare(
            'INSERT INTO bans (target_uuid, target_name, reason, staff_name, source, banned_at, expires_at, active)
             VALUES (:uuid, :name, :reason, :staff, :src, :bat, :exp, 1)'
        );
        $stmt->execute([
            ':uuid'   => $targetUuid !== '' ? Database::normalizeUuid($targetUuid) : '',
            ':name'   => $cleanName,
            ':reason' => $cleanReason,
            ':staff'  => mb_substr(trim($staffName) ?: 'Console', 0, 32, 'UTF-8'),
            ':src'    => $source,
            ':bat'    => $bannedAt ?? time(),
            ':exp'    => $expiresAt,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public static function unban(int $banId, string $unbanReason = ''): void
    {
        Database::conn()->prepare('UPDATE bans SET active = 0, unban_reason = :r WHERE id = :id')
            ->execute([':r' => mb_substr(trim($unbanReason), 0, 200, 'UTF-8'), ':id' => $banId]);
    }

    public static function unbanByPlayer(string $nameOrUuid, string $unbanReason = ''): int
    {
        $q = trim($nameOrUuid);
        $norm = Database::normalizeUuid($q);
        $stmt = Database::conn()->prepare(
            'UPDATE bans SET active = 0, unban_reason = :r WHERE active = 1 AND (target_name = :q COLLATE NOCASE OR target_uuid = :u)'
        );
        $stmt->execute([':r' => mb_substr(trim($unbanReason), 0, 200, 'UTF-8'), ':q' => $q, ':u' => $norm]);
        return $stmt->rowCount();
    }

    public static function deleteBan(int $banId): void
    {
        Database::conn()->prepare('DELETE FROM bans WHERE id = :id')->execute([':id' => $banId]);
    }
}
