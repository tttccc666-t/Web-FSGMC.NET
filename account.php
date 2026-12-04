<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/src/CommunityStore.php';

$config = ContentStore::load();
$csrf = PlayerAuth::csrf();
$error = '';
$notice = '';

// 处理游戏内 `/web` 免密链接直登
if (!empty($_GET['magic'])) {
    $logged = PlayerAuth::consumeMagicToken((string) $_GET['magic']);
    if ($logged) {
        header('Location: /account.php?welcome=1');
        exit;
    }
    $error = '免密登录链接无效或已过期，请重新在服内输入 /web 获取。';
}

if (!empty($_GET['welcome'])) {
    $notice = '已成功通过游戏内角色验证登录官网账号！';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $token = (string) ($_POST['csrf'] ?? '');

    if (!PlayerAuth::verifyCsrf($token)) {
        $error = '安全校验失败，请刷新页面重试。';
    } elseif ($action === 'logout') {
        PlayerAuth::logout();
        header('Location: /account.php');
        exit;
    } elseif ($action === 'pwd_login') {
        $p = PlayerAuth::loginWithPassword(
            (string) ($_POST['username'] ?? ''),
            (string) ($_POST['password'] ?? '')
        );
        if ($p) {
            header('Location: /account.php');
            exit;
        }
        $error = '玩家名或网页密码不正确（若尚未设置网页密码，请先用游戏内指令绑定登录）。';
    } elseif ($action === 'update_profile') {
        $cur = PlayerAuth::currentPlayer();
        if ($cur) {
            try {
                $newPwd = trim((string) ($_POST['new_password'] ?? ''));
                $bio = (string) ($_POST['bio'] ?? '');
                PlayerAuth::updateProfile((int) $cur['id'], $newPwd !== '' ? $newPwd : null, $bio);
                $notice = '个人资料与登录设置已保存。';
            } catch (Throwable $ex) {
                $error = $ex->getMessage();
            }
        }
    }
}

$player = PlayerAuth::currentPlayer();
$myPosts = [];
if ($player) {
    $stmt = Database::conn()->prepare('SELECT * FROM forum_posts WHERE author_uuid = :u ORDER BY created_at DESC LIMIT 20');
    $stmt->execute([':u' => $player['uuid']]);
    $myPosts = $stmt->fetchAll();
}

renderSiteHeader($config, 'account', $player ? '玩家中心' : '玩家绑定登录');
?>

<main class="subpage-main">
  <div class="container">
    <?php if ($notice !== ''): ?>
      <div class="panel" style="border-color:rgba(52,211,153,0.45);color:#a7f3d0;padding:12px 18px;"><?= e($notice) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <div class="panel" style="border-color:var(--danger);color:#fecaca;padding:12px 18px;"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$player): ?>
      <div class="page-hero">
        <div>
          <h1>游戏内角色绑定与登录</h1>
          <p>无需邮箱注册。进入服务器 <code><?= e((string) $config['server']['address']) ?></code> 输入验证码指令，即可自动绑定你的正版 / 皮肤站角色。</p>
        </div>
      </div>

      <div class="dual-grid">
        <!-- 方式一：游戏内输入验证码免密绑定登录 -->
        <div class="panel">
          <h3 style="margin:0 0 8px;font-size:1.15rem;">方式一：游戏内输入指令验证（推荐）</h3>
          <p style="margin:0 0 18px;font-size:0.86rem;color:var(--text-secondary);">
            点击下方按钮获取 6 位绑定码，在服务器聊天栏输入对应指令，本页面将自动完成跳转登录。
          </p>

          <div id="code-box-area">
            <button class="btn btn-solid" type="button" id="btn-gen-code">获取游戏内绑定验证码</button>
          </div>

          <div id="code-active-area" hidden>
            <div class="code-display" id="login-code-text">------</div>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
              <span style="font-size:0.84rem;color:var(--text-secondary);">
                在服务器内输入：<code id="cmd-preview" style="color:#6ee7b7;font-family:var(--font-mono);">/web login ------</code>
              </span>
              <button class="btn btn-sm" type="button" id="btn-copy-cmd">复制指令</button>
            </div>
            <div style="font-size:0.78rem;color:var(--text-tertiary);" id="poll-status-text">
              正在等待游戏内确认（有效期 5 分钟）...
            </div>
          </div>

          <div style="margin-top:24px;padding-top:18px;border-top:1px solid var(--line);font-size:0.82rem;color:var(--text-secondary);">
            <strong>提示：</strong>你也可以直接在服务器内输入 <code style="color:#6ee7b7;">/web</code>，点击聊天栏返回的一次性专属链接直接免密进入官网。
          </div>
        </div>

        <!-- 方式二：已绑定玩家网页密码登录 -->
        <form class="panel" method="post">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="pwd_login">
          <h3 style="margin:0 0 8px;font-size:1.15rem;">方式二：网页密码登录</h3>
          <p style="margin:0 0 18px;font-size:0.86rem;color:var(--text-secondary);">
            已在个人中心设置过独立密码的玩家，可直接使用游戏 ID 登录。
          </p>

          <div class="field">
            <label for="login-u">游戏 ID (Username)</label>
            <input class="input" id="login-u" name="username" required autocomplete="username" placeholder="例如 Fsun_God">
          </div>
          <div class="field">
            <label for="login-p">网页登录密码</label>
            <input class="input" id="login-p" name="password" type="password" required autocomplete="current-password">
          </div>
          <button class="btn btn-solid" type="submit">密码登录</button>
        </form>
      </div>

      <script>
        let pollTimer = null;
        let currentCmd = '';

        document.getElementById('btn-gen-code')?.addEventListener('click', async () => {
          try {
            const res = await fetch('/api/auth/request-code.php', { method: 'POST' });
            const d = await res.json();
            if (!d.ok) throw new Error(d.error || '获取失败');

            document.getElementById('code-box-area').hidden = true;
            document.getElementById('code-active-area').hidden = false;
            document.getElementById('login-code-text').textContent = d.code;
            currentCmd = `/web login ${d.code}`;
            document.getElementById('cmd-preview').textContent = currentCmd;

            clearInterval(pollTimer);
            pollTimer = setInterval(async () => {
              const pr = await fetch('/api/auth/poll.php?poll_token=' + encodeURIComponent(d.poll_token), { cache: 'no-store' });
              const pd = await pr.json();
              if (pd.status === 'authenticated') {
                clearInterval(pollTimer);
                document.getElementById('poll-status-text').textContent = '验证成功！正在跳转个人中心...';
                window.location.href = '/account.php?welcome=1';
              } else if (pd.status === 'expired') {
                clearInterval(pollTimer);
                document.getElementById('poll-status-text').textContent = '验证码已过期，请刷新页面重新获取。';
              } else if (pd.remaining) {
                document.getElementById('poll-status-text').textContent = `正在等待游戏内输入指令确认（剩余 ${pd.remaining} 秒）...`;
              }
            }, 2000);
          } catch (e) {
            alert(e.message);
          }
        });

        document.getElementById('btn-copy-cmd')?.addEventListener('click', () => {
          if (currentCmd && navigator.clipboard) {
            navigator.clipboard.writeText(currentCmd);
            document.getElementById('btn-copy-cmd').textContent = '已复制';
          }
        });
      </script>

    <?php else: ?>
      <!-- 已登录玩家个人中心 -->
      <div class="page-hero">
        <div style="display:flex;align-items:center;gap:18px;">
          <img class="mc-avatar" src="<?= e(PlayerAuth::avatarUrl((string) $player['username'], 64)) ?>" alt="" style="width:56px;height:56px;border-radius:8px;">
          <div>
            <h1 style="margin-bottom:4px;"><?= e((string) $player['username']) ?></h1>
            <p style="font-family:var(--font-mono);font-size:0.78rem;">
              UUID: <?= e((string) $player['uuid']) ?> · 空岛等级 <?= (int) $player['island_level'] ?>
            </p>
          </div>
        </div>

        <form method="post" style="margin:0;">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="logout">
          <button class="btn btn-sm" type="submit">退出登录</button>
        </form>
      </div>

      <div class="dual-grid">
        <form class="panel" method="post">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="update_profile">
          <h3 style="margin:0 0 18px;font-size:1.1rem;">账号设置与网页密码</h3>

          <div class="field">
            <label for="prof-bio">个人签名 / 空岛简介</label>
            <input class="input" id="prof-bio" name="bio" maxlength="160" value="<?= e((string) $player['bio']) ?>" placeholder="介绍一下你的空岛或粘液产线专长...">
          </div>

          <div class="field">
            <label for="prof-pwd">设置 / 修改网页登录密码（留空则保持不变）</label>
            <input class="input" id="prof-pwd" name="new_password" type="password" minlength="6" autocomplete="new-password" placeholder="设置后下次可直接用游戏 ID + 密码登录网页">
          </div>

          <button class="btn btn-solid" type="submit">保存设置</button>
        </form>

        <div class="panel">
          <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:16px;">
            <h3 style="margin:0;font-size:1.1rem;">我发布的社区帖子</h3>
            <a class="link-more" href="/community.php" style="font-size:0.82rem;">去发帖 ›</a>
          </div>

          <?php if (!$myPosts): ?>
            <div style="color:var(--text-tertiary);font-size:0.86rem;padding:24px 0;">你还没有发布过主题帖。</div>
          <?php else: ?>
            <div class="list-clean">
              <?php foreach ($myPosts as $mp): ?>
                <a class="list-item" href="/community.php?id=<?= (int) $mp['id'] ?>">
                  <div class="list-item-main">
                    <h4><?= e((string) $mp['title']) ?></h4>
                    <p><?= (int) $mp['reply_count'] ?> 回复 · <?= (int) $mp['views'] ?> 浏览</p>
                  </div>
                  <span class="list-meta"><?= e(date('m-d', (int) $mp['created_at'])) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</main>

<?php renderSiteFooter($config, false); ?>
