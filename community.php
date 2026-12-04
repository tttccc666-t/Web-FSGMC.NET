<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/src/CommunityStore.php';
require_once __DIR__ . '/src/AdminAuth.php';

$config = ContentStore::load();
$player = PlayerAuth::currentPlayer();
$isAdmin = AdminAuth::isAuthenticated() || (($player['role'] ?? '') === 'admin');
$csrf = PlayerAuth::csrf();

$error = '';
$postId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$cat = isset($_GET['cat']) ? trim((string) $_GET['cat']) : '';
$page = max(1, (int) ($_GET['page'] ?? 1));

// 处理发帖、回帖、管理操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $token = (string) ($_POST['csrf'] ?? '');

    if (!PlayerAuth::verifyCsrf($token)) {
        $error = '安全校验失败，请刷新页面重试。';
    } else {
        try {
            if ($action === 'new_post') {
                if (!$player && !$isAdmin) {
                    throw new RuntimeException('请先在游戏内绑定登录账号后再发帖。');
                }
                $author = $player ?: [
                    'uuid'     => '932fb9ee-7736-3313-8ca8-17267d09bead',
                    'username' => AdminAuth::currentUser() ?: 'Admin',
                    'role'     => 'admin',
                ];
                $newId = CommunityStore::createPost(
                    (string) ($_POST['category'] ?? 'qa'),
                    (string) ($_POST['title'] ?? ''),
                    (string) ($_POST['content'] ?? ''),
                    $author,
                    $isAdmin
                );
                header('Location: /community.php?id=' . $newId);
                exit;
            }

            if ($action === 'new_reply' && $postId > 0) {
                if (!$player && !$isAdmin) {
                    throw new RuntimeException('请先登录账号后再参与回复。');
                }
                $author = $player ?: [
                    'uuid'     => '932fb9ee-7736-3313-8ca8-17267d09bead',
                    'username' => AdminAuth::currentUser() ?: 'Admin',
                    'role'     => 'admin',
                ];
                CommunityStore::createReply($postId, (string) ($_POST['content'] ?? ''), $author);
                header('Location: /community.php?id=' . $postId . '#replies');
                exit;
            }

            if ($action === 'toggle_pin' && $isAdmin && $postId > 0) {
                CommunityStore::togglePinPost($postId);
                header('Location: /community.php?id=' . $postId);
                exit;
            }

            if ($action === 'delete_post' && $isAdmin && $postId > 0) {
                CommunityStore::deletePost($postId);
                header('Location: /community.php');
                exit;
            }
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
}

$detail = $postId > 0 ? CommunityStore::getPostWithReplies($postId) : null;
renderSiteHeader($config, 'community', $detail ? (string) $detail['post']['title'] : '玩家社区');
?>

<main class="subpage-main">
  <div class="container">
    <?php if ($detail): ?>
      <?php $p = $detail['post']; ?>
      <div style="margin-bottom:24px;">
        <a class="link-more" href="/community.php">← 返回帖子列表</a>
      </div>

      <article class="panel">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:20px;">
          <div>
            <div class="thread-title-line" style="margin-bottom:10px;">
              <?php if ((int) $p['is_pinned'] === 1): ?><span class="badge badge-pin">置顶</span><?php endif; ?>
              <span class="badge"><?= e(CommunityStore::CATEGORIES[$p['category']] ?? '讨论') ?></span>
              <?php if ($p['author_role'] === 'admin'): ?><span class="badge badge-admin">OFFICIAL</span><?php endif; ?>
            </div>
            <h1 style="margin:0;font-size:clamp(1.5rem,2.8vw,2.1rem);letter-spacing:-0.02em;"><?= e((string) $p['title']) ?></h1>
          </div>

          <?php if ($isAdmin): ?>
            <div style="display:flex;gap:8px;">
              <form method="post" style="margin:0;">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="toggle_pin">
                <button class="btn btn-sm" type="submit"><?= (int) $p['is_pinned'] === 1 ? '取消置顶' : '置顶' ?></button>
              </form>
              <form method="post" style="margin:0;" onsubmit="return confirm('确认删除此帖及其所有回复？');">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="delete_post">
                <button class="btn btn-sm" style="color:var(--danger);" type="submit">删除</button>
              </form>
            </div>
          <?php endif; ?>
        </div>

        <div style="display:flex;align-items:center;gap:12px;padding-bottom:20px;margin-bottom:22px;border-bottom:1px solid var(--line);font-size:0.82rem;color:var(--text-secondary);">
          <img class="mc-avatar" src="<?= e(PlayerAuth::avatarUrl((string) $p['author_name'], 48)) ?>" alt="" style="width:28px;height:28px;">
          <strong style="color:var(--text);"><?= e((string) $p['author_name']) ?></strong>
          <span>发布于 <?= e(date('Y-m-d H:i', (int) $p['created_at'])) ?></span>
          <span>· <?= (int) $p['views'] ?> 阅读</span>
        </div>

        <div style="white-space:pre-wrap;font-size:0.96rem;line-height:1.78;color:var(--text);">
<?= e((string) $p['content']) ?>
        </div>
      </article>

      <!-- 回复列表 -->
      <section id="replies" style="margin-top:36px;">
        <h3 style="margin:0 0 16px;font-size:1.1rem;">全部回复 (<?= count($detail['replies']) ?>)</h3>

        <?php if ($detail['replies']): ?>
          <div class="thread-list" style="margin-bottom:28px;">
            <?php foreach ($detail['replies'] as $idx => $r): ?>
              <div style="padding:20px 0;border-bottom:1px solid var(--line);display:grid;grid-template-columns:36px 1fr;gap:14px;">
                <img class="mc-avatar" src="<?= e(PlayerAuth::avatarUrl((string) $r['author_name'], 48)) ?>" alt="">
                <div>
                  <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;font-size:0.8rem;color:var(--text-secondary);">
                    <strong style="color:var(--text);"><?= e((string) $r['author_name']) ?></strong>
                    <?php if ($r['author_role'] === 'admin'): ?><span class="badge badge-admin">OFFICIAL</span><?php endif; ?>
                    <span>#<?= $idx + 1 ?> · <?= e(formatTimeAgo((int) $r['created_at'])) ?></span>
                  </div>
                  <div style="white-space:pre-wrap;font-size:0.92rem;color:var(--text);line-height:1.68;"><?= e((string) $r['content']) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
          <div class="panel" style="border-color:var(--danger);color:#fecaca;padding:12px 16px;"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($player || $isAdmin): ?>
          <form class="panel" method="post">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="new_reply">
            <div class="field">
              <label for="reply-body">以 <?= e($player ? (string) $player['username'] : '管理员') ?> 身份发表回复</label>
              <textarea class="textarea" id="reply-body" name="content" required placeholder="分享你的见解或解答..."></textarea>
            </div>
            <button class="btn btn-solid" type="submit">提交回复</button>
          </form>
        <?php else: ?>
          <div class="panel" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
            <span style="color:var(--text-secondary);font-size:0.9rem;">绑定游戏内角色后即可参与社区回帖与交流。</span>
            <a class="btn btn-solid btn-sm" href="/account.php">前往绑定登录</a>
          </div>
        <?php endif; ?>
      </section>

    <?php else: ?>
      <?php
        $listing = CommunityStore::listPosts($cat !== '' ? $cat : null, $page, 20);
        $posts = $listing['items'];
      ?>
      <div class="page-hero">
        <div>
          <h1>玩家社区</h1>
          <p>粘液科技产线分享、空岛建筑展示与日常互助问答。使用游戏内角色一键绑定即可发帖。</p>
        </div>
        <?php if ($player || $isAdmin): ?>
          <button class="btn btn-solid" type="button" onclick="document.getElementById('composer').hidden = !document.getElementById('composer').hidden;">
            + 发布新帖
          </button>
        <?php else: ?>
          <a class="btn btn-solid" href="/account.php">游戏内登录发帖</a>
        <?php endif; ?>
      </div>

      <?php if ($error !== ''): ?>
        <div class="panel" style="border-color:var(--danger);color:#fecaca;padding:12px 16px;"><?= e($error) ?></div>
      <?php endif; ?>

      <?php if ($player || $isAdmin): ?>
        <form class="panel" id="composer" method="post" hidden>
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="new_post">
          <h3 style="margin:0 0 18px;font-size:1.1rem;">发布新主题</h3>
          <div style="display:grid;grid-template-columns:180px 1fr;gap:14px;">
            <div class="field">
              <label for="post-cat">板块分类</label>
              <select class="select" id="post-cat" name="category">
                <?php foreach (CommunityStore::CATEGORIES as $k => $label): ?>
                  <?php if ($k === 'notice' && !$isAdmin) continue; ?>
                  <option value="<?= e($k) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="post-title">标题</label>
              <input class="input" id="post-title" name="title" required maxlength="100" placeholder="简明扼要地描述主题">
            </div>
          </div>
          <div class="field">
            <label for="post-body">正文内容</label>
            <textarea class="textarea" id="post-body" name="content" required placeholder="支持多段落文本..."></textarea>
          </div>
          <button class="btn btn-solid" type="submit">立即发布</button>
        </form>
      <?php endif; ?>

      <div class="filter-bar">
        <div class="tabs">
          <a class="tab-link <?= $cat === '' ? 'active' : '' ?>" href="/community.php">全部</a>
          <?php foreach (CommunityStore::CATEGORIES as $k => $label): ?>
            <a class="tab-link <?= $cat === $k ? 'active' : '' ?>" href="/community.php?cat=<?= e($k) ?>"><?= e($label) ?></a>
          <?php endforeach; ?>
        </div>
        <span style="font-size:0.8rem;color:var(--text-tertiary);">共 <?= (int) $listing['total'] ?> 篇主题</span>
      </div>

      <div class="thread-list">
        <?php if (!$posts): ?>
          <div style="padding:48px 0;text-align:center;color:var(--text-tertiary);">当前分类暂无帖子，来做第一个发帖的岛主吧。</div>
        <?php else: ?>
          <?php foreach ($posts as $item): ?>
            <a class="thread-row" href="/community.php?id=<?= (int) $item['id'] ?>">
              <img class="mc-avatar" src="<?= e(PlayerAuth::avatarUrl((string) $item['author_name'], 48)) ?>" alt="">
              <div>
                <div class="thread-title-line">
                  <?php if ((int) $item['is_pinned'] === 1): ?><span class="badge badge-pin">置顶</span><?php endif; ?>
                  <span class="badge"><?= e(CommunityStore::CATEGORIES[$item['category']] ?? '讨论') ?></span>
                  <span class="thread-title"><?= e((string) $item['title']) ?></span>
                </div>
                <div class="thread-sub">
                  <?= e((string) $item['author_name']) ?> · 活跃于 <?= e(formatTimeAgo((int) $item['last_reply_at'])) ?>
                </div>
              </div>
              <div class="thread-stats">
                <div><?= (int) $item['reply_count'] ?> 回复</div>
                <div style="color:var(--text-tertiary);font-size:0.7rem;"><?= (int) $item['views'] ?> 浏览</div>
              </div>
            </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</main>

<?php renderSiteFooter($config, false); ?>
