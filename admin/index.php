<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/AdminAuth.php';
require_once __DIR__ . '/../src/ContentStore.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/CommunityStore.php';

AdminAuth::bootSession();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = (string) ($_POST['form_action'] ?? '');
    $csrf = (string) ($_POST['csrf'] ?? '');

    if (!AdminAuth::verifyCsrf($csrf)) {
        $error = '安全校验失败，请刷新页面重试。';
    } elseif ($formAction === 'logout') {
        AdminAuth::logout();
        header('Location: /admin/');
        exit;
    } elseif ($formAction === 'init' && !AdminAuth::isInitialized()) {
        try {
            $u = (string) ($_POST['username'] ?? '');
            $p1 = (string) ($_POST['password'] ?? '');
            $p2 = (string) ($_POST['password_confirm'] ?? '');
            if ($p1 !== $p2) {
                throw new InvalidArgumentException('两次输入的密码不一致。');
            }
            AdminAuth::initialize($u, $p1);
            header('Location: /admin/');
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    } elseif ($formAction === 'login' && AdminAuth::isInitialized()) {
        try {
            $ok = AdminAuth::login((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''));
            if ($ok) {
                header('Location: /admin/');
                exit;
            }
            $error = '用户名或密码错误。';
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$initialized = AdminAuth::isInitialized();
$loggedIn = AdminAuth::isAuthenticated();
$csrf = AdminAuth::csrfToken();
$config = $loggedIn ? ContentStore::load() : null;
$pluginCreds = $loggedIn ? Database::getPluginCredentials() : null;
$bans = $loggedIn ? CommunityStore::listBans(null, 'all', 1, 50)['items'] : [];
$posts = $loggedIn ? CommunityStore::listPosts(null, 1, 50)['items'] : [];

function ae(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex,nofollow">
  <title>FSGMC.NET 管理后台</title>
  <style>
    :root {
      --bg: #07080a;
      --panel: #101216;
      --panel-2: #171a20;
      --line: rgba(255, 255, 255, 0.09);
      --line-strong: rgba(255, 255, 255, 0.16);
      --text: #f5f5f7;
      --muted: #86868b;
      --accent: #34d399;
      --danger: #f87171;
      --font: "SF Pro Text", "Inter", "PingFang SC", "Noto Sans SC", system-ui, sans-serif;
      --mono: "SF Mono", "JetBrains Mono", ui-monospace, monospace;
    }
    * { box-sizing: border-box; }
    body { margin: 0; background: var(--bg); color: var(--text); font-family: var(--font); line-height: 1.55; }
    a { color: inherit; text-decoration: none; }
    button, input, textarea, select { font-family: inherit; }

    .auth-wrap { min-height: 100vh; display: grid; place-items: center; padding: 24px; }
    .auth-box { width: min(400px, 100%); padding: 36px 32px; background: var(--panel); border: 1px solid var(--line); }
    .auth-box h1 { margin: 0 0 6px; font-size: 1.3rem; }
    .auth-box p { margin: 0 0 22px; font-size: 0.85rem; color: var(--muted); }

    .app-header {
      height: 52px; padding: 0 24px; border-bottom: 1px solid var(--line);
      background: rgba(7, 8, 10, 0.9); position: sticky; top: 0; z-index: 20;
      display: flex; align-items: center; justify-content: space-between;
    }
    .app-brand { display: flex; align-items: center; gap: 10px; font-size: 0.9rem; font-weight: 600; }
    .badge { font-family: var(--mono); font-size: 0.68rem; padding: 2px 7px; border: 1px solid rgba(52,211,153,0.35); color: var(--accent); }
    .header-actions { display: flex; align-items: center; gap: 10px; }

    .app-body { max-width: 1220px; margin: 0 auto; display: grid; grid-template-columns: 220px 1fr; min-height: calc(100vh - 52px); }
    .sidebar { border-right: 1px solid var(--line); padding: 20px 12px; display: flex; flex-direction: column; gap: 4px; }
    .tab-btn { text-align: left; padding: 9px 12px; border-radius: 6px; border: none; background: transparent; color: var(--muted); font-size: 0.85rem; cursor: pointer; }
    .tab-btn:hover { color: var(--text); background: rgba(255,255,255,0.04); }
    .tab-btn.active { background: var(--panel-2); color: #fff; font-weight: 500; }

    .workspace { padding: 32px 36px 80px; min-width: 0; }
    .panel-section { display: none; }
    .panel-section.active { display: block; }
    .sec-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; padding-bottom: 18px; margin-bottom: 24px; border-bottom: 1px solid var(--line); }
    .sec-head h2 { margin: 0 0 4px; font-size: 1.35rem; }
    .sec-head p { margin: 0; font-size: 0.84rem; color: var(--muted); }

    .field { margin-bottom: 14px; }
    .field label { display: block; font-size: 0.76rem; color: var(--muted); margin-bottom: 6px; }
    .input, .textarea, .select { width: 100%; padding: 9px 11px; border-radius: 5px; border: 1px solid var(--line-strong); background: var(--bg); color: var(--text); font-size: 0.86rem; outline: none; }
    .input:focus, .textarea:focus, .select:focus { border-color: var(--accent); }
    .textarea { min-height: 72px; resize: vertical; }
    .grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }

    .btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 14px; border-radius: 6px; border: 1px solid var(--line-strong); background: var(--panel-2); color: var(--text); font-size: 0.82rem; cursor: pointer; }
    .btn-primary { background: #f5f5f7; color: #07080a; border-color: #f5f5f7; font-weight: 600; }
    .btn-accent { background: var(--accent); color: #03150e; border-color: var(--accent); font-weight: 600; }
    .btn-danger { color: var(--danger); border-color: rgba(248,113,113,0.3); background: rgba(248,113,113,0.08); }
    .btn-sm { padding: 5px 10px; font-size: 0.75rem; }

    .card-block { background: var(--panel); border: 1px solid var(--line); padding: 22px; margin-bottom: 20px; }
    .card-block h3 { margin: 0 0 16px; font-size: 0.96rem; }
    .item-row { padding: 15px; border: 1px solid var(--line); background: #0a0c10; margin-bottom: 10px; }
    .item-bar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; font-family: var(--mono); font-size: 0.74rem; color: var(--muted); }
    .item-ops { display: flex; gap: 6px; }
    .alert { padding: 10px 14px; font-size: 0.84rem; margin-bottom: 16px; border: 1px solid rgba(248,113,113,0.35); color: #fecaca; }
    .toast { position: fixed; right: 24px; bottom: 24px; padding: 10px 16px; background: #14171f; border: 1px solid rgba(52,211,153,0.45); color: #d1fae5; font-size: 0.84rem; opacity: 0; pointer-events: none; transition: opacity 0.2s ease; z-index: 60; }
    .toast.show { opacity: 1; }
    .toast.err { border-color: var(--danger); color: #fecaca; }

    @media (max-width: 860px) {
      .app-body { grid-template-columns: 1fr; }
      .sidebar { border-right: none; border-bottom: 1px solid var(--line); flex-direction: row; overflow-x: auto; padding: 10px 16px; }
      .workspace { padding: 22px 18px 60px; }
      .grid-2, .grid-3 { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
<?php if (!$loggedIn): ?>
  <main class="auth-wrap">
    <form class="auth-box" method="post" action="/admin/">
      <input type="hidden" name="csrf" value="<?= ae($csrf) ?>">
      <?php if (!$initialized): ?>
        <input type="hidden" name="form_action" value="init">
        <h1>初始化管理后台</h1>
        <p>首次使用请设置管理员账号与密码（凭据存于本地 <code>storage/data/auth.php</code>，不会上传至开源仓库）。</p>
        <?php if ($error !== ''): ?><div class="alert"><?= ae($error) ?></div><?php endif; ?>
        <div class="field"><label>管理员用户名</label><input class="input" name="username" value="admin" required minlength="2"></div>
        <div class="field"><label>密码（至少 8 位）</label><input class="input" name="password" type="password" required minlength="8"></div>
        <div class="field"><label>确认密码</label><input class="input" name="password_confirm" type="password" required minlength="8"></div>
        <button class="btn btn-accent" type="submit" style="width:100%;">创建管理员并进入</button>
      <?php else: ?>
        <input type="hidden" name="form_action" value="login">
        <h1>FSGMC.NET 管理后台</h1>
        <p>登录以管理公告、社区帖子、封禁公示、插件通讯密钥与全站文案。</p>
        <?php if ($error !== ''): ?><div class="alert"><?= ae($error) ?></div><?php endif; ?>
        <div class="field"><label>用户名</label><input class="input" name="username" required autocomplete="username"></div>
        <div class="field"><label>密码</label><input class="input" name="password" type="password" required autocomplete="current-password"></div>
        <button class="btn btn-primary" type="submit" style="width:100%;">登录后台</button>
      <?php endif; ?>
      <div style="margin-top:16px;text-align:center;font-size:0.8rem;color:var(--muted);"><a href="/">← 返回官网</a></div>
    </form>
  </main>
<?php else: ?>
  <header class="app-header">
    <div class="app-brand"><span>FSGMC.NET</span><span class="badge">ADMIN</span></div>
    <div class="header-actions">
      <a class="btn btn-sm" href="/" target="_blank">打开官网 ↗</a>
      <a class="btn btn-sm" href="/docs.php" target="_blank">插件文档 ↗</a>
      <form method="post" action="/admin/" style="margin:0;">
        <input type="hidden" name="csrf" value="<?= ae($csrf) ?>">
        <input type="hidden" name="form_action" value="logout">
        <button class="btn btn-sm" type="submit">退出 (<?= ae((string) AdminAuth::currentUser()) ?>)</button>
      </form>
    </div>
  </header>

  <div class="app-body">
    <aside class="sidebar">
      <button class="tab-btn active" data-tab="announcements">公告管理</button>
      <button class="tab-btn" data-tab="plugin">插件接口密钥</button>
      <button class="tab-btn" data-tab="bans">封禁公示管理</button>
      <button class="tab-btn" data-tab="forum">社区帖子管理</button>
      <button class="tab-btn" data-tab="general">首页幕次与服务器</button>
      <button class="tab-btn" data-tab="features">特色与粘液附属</button>
      <button class="tab-btn" data-tab="guide">指令与公约</button>
      <button class="tab-btn" data-tab="security">安全与缓存</button>
    </aside>

    <main class="workspace">
      <!-- 1. 公告管理 -->
      <section class="panel-section active" id="tab-announcements">
        <div class="sec-head">
          <div><h2>公告管理</h2><p>发布、修改或排序官网公告，保存后实时生效。</p></div>
          <div style="display:flex;gap:8px;">
            <button class="btn" type="button" id="add-announcement">+ 新增公告</button>
            <button class="btn btn-accent" type="button" data-save="announcements">保存公告</button>
          </div>
        </div>
        <div id="list-announcements"></div>
      </section>

      <!-- 2. 插件接口密钥 -->
      <section class="panel-section" id="tab-plugin">
        <div class="sec-head">
          <div><h2>服务端插件通讯密钥</h2><p>用于 Paper / Spigot 插件向官网上报 TPS/MSPT/日活数据、验证游戏内登录及同步封禁。</p></div>
          <a class="btn" href="/docs.php" target="_blank">查看完整对接文档 ↗</a>
        </div>
        <div class="card-block">
          <h3>Bearer API Key（填入服务端插件配置）</h3>
          <div class="field">
            <label>API Key（请求头 <code>Authorization: Bearer &lt;API_KEY&gt;</code>）</label>
            <input class="input" id="plugin-api-key" readonly style="font-family:var(--mono);color:var(--accent);" value="<?= ae((string) $pluginCreds['api_key']) ?>">
          </div>
          <div class="field">
            <label>可选 HMAC 签名密钥（<code>X-FSGMC-Signature</code>）</label>
            <input class="input" id="plugin-hmac" readonly style="font-family:var(--mono);" value="<?= ae((string) $pluginCreds['hmac_secret']) ?>">
          </div>
          <div style="display:flex;gap:10px;">
            <button class="btn btn-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('plugin-api-key').value);showToast('已复制 API Key');">复制 API Key</button>
            <button class="btn btn-danger" type="button" id="btn-rotate-key">重置生成新密钥</button>
          </div>
        </div>
        <div class="card-block">
          <h3>向游戏服务端远程下发指令 / 发奖任务</h3>
          <div class="grid-2">
            <div class="field"><label>目标玩家名（选填，填了可勾选仅在线时执行）</label><input class="input" id="task-player" placeholder="例如 Fsun_God"></div>
            <div class="field"><label>控制台指令（无需写开头斜杠 /）</label><input class="input" id="task-cmd" placeholder="例如 sf give Fsun_God REINFORCED_ALLOY_INGOT 8"></div>
          </div>
          <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.82rem;color:var(--muted);margin-bottom:14px;">
            <input type="checkbox" id="task-online" checked> 仅当目标玩家在线时才执行
          </label>
          <div><button class="btn btn-accent" type="button" id="btn-dispatch-task">加入派发队列</button></div>
        </div>
      </section>

      <!-- 3. 封禁公示管理 -->
      <section class="panel-section" id="tab-bans">
        <div class="sec-head">
          <div><h2>封禁公示管理</h2><p>手动登记处罚记录或解除封禁（服务端插件亦可通过 API 自动同步）。</p></div>
        </div>
        <div class="card-block">
          <h3>新增封禁记录</h3>
          <div class="grid-3">
            <div class="field"><label>玩家 ID</label><input class="input" id="ban-name" placeholder="例如 Griefer123"></div>
            <div class="field"><label>封禁时长（小时，留空或 0 为永久）</label><input class="input" type="number" id="ban-hours" placeholder="留空表示永久封禁"></div>
            <div class="field"><label>处罚原因</label><input class="input" id="ban-reason" placeholder="例如 使用作弊客户端"></div>
          </div>
          <button class="btn btn-accent" type="button" id="btn-add-ban">发布封禁记录</button>
        </div>
        <div class="card-block">
          <h3>现有记录列表</h3>
          <div id="list-bans"></div>
        </div>
      </section>

      <!-- 4. 社区帖子管理 -->
      <section class="panel-section" id="tab-forum">
        <div class="sec-head">
          <div><h2>社区帖子管理</h2><p>快速置顶官方公告或清理违规主题帖。</p></div>
          <a class="btn" href="/community.php" target="_blank">前往社区发帖 ↗</a>
        </div>
        <div id="list-forum-posts"></div>
      </section>

      <!-- 5. 首页幕次与服务器 -->
      <section class="panel-section" id="tab-general">
        <div class="sec-head">
          <div><h2>首页滚动切换文字与服务器设置</h2><p>配置首屏及顶部 Sticky 滚动画幕切换的多幕标题、服务器 IP 与 SEO。</p></div>
          <button class="btn btn-accent" type="button" id="save-general">保存设置</button>
        </div>
        <div class="card-block">
          <h3>第 1 幕（首屏主标题）</h3>
          <div class="grid-2">
            <div class="field"><label>顶部眉标</label><input class="input" id="hero-eyebrow"></div>
            <div class="field"><label>主标题（含“粘液空岛/粘液科技”自动呼吸渐变）</label><input class="input" id="hero-headline"></div>
          </div>
          <div class="field"><label>副标题</label><input class="input" id="hero-subtitle"></div>
          <h3 style="margin-top:20px;">后续滚动切换幕次（随空岛演进依次浮现）</h3>
          <div id="list-statements"></div>
        </div>
        <div class="card-block">
          <h3>服务器地址与查询</h3>
          <div class="grid-3">
            <div class="field"><label>对外显示 IP</label><input class="input" id="srv-address"></div>
            <div class="field"><label>SLP 查询主机</label><input class="input" id="srv-query_host"></div>
            <div class="field"><label>端口</label><input class="input" type="number" id="srv-query_port"></div>
          </div>
          <div class="grid-3">
            <div class="field"><label>版本说明</label><input class="input" id="srv-version_label"></div>
            <div class="field"><label>登录模式</label><input class="input" id="srv-auth_mode"></div>
            <div class="field"><label>缓存秒数</label><input class="input" type="number" id="srv-cache_ttl"></div>
          </div>
          <label style="font-size:0.84rem;color:var(--muted);"><input type="checkbox" id="srv-use_srv"> 自动解析 SRV 记录</label>
        </div>
        <div class="card-block">
          <h3>站点 SEO</h3>
          <div class="grid-2">
            <div class="field"><label>站点名</label><input class="input" id="site-name"></div>
            <div class="field"><label>网页标题</label><input class="input" id="site-title"></div>
          </div>
          <div class="field"><label>描述</label><textarea class="textarea" id="site-description"></textarea></div>
          <div class="grid-2">
            <div class="field"><label>GitHub 地址</label><input class="input" id="site-repo_url"></div>
            <div class="field"><label>年份</label><input class="input" id="site-year"></div>
          </div>
        </div>
      </section>

      <!-- 6. 特色与附属 -->
      <section class="panel-section" id="tab-features">
        <div class="sec-head">
          <div><h2>特色与粘液附属</h2><p>编辑首页核心特色与 Slimefun 附属矩阵。</p></div>
          <button class="btn btn-accent" type="button" id="save-features-all">保存本页</button>
        </div>
        <div class="card-block">
          <div style="display:flex;justify-content:space-between;margin-bottom:12px;"><h3 style="margin:0;">核心特色</h3><button class="btn btn-sm" type="button" id="add-feature">+ 添加</button></div>
          <div id="list-features"></div>
        </div>
        <div class="card-block">
          <div style="display:flex;justify-content:space-between;margin-bottom:12px;"><h3 style="margin:0;">粘液附属</h3><button class="btn btn-sm" type="button" id="add-addon">+ 添加</button></div>
          <div id="list-addons"></div>
        </div>
      </section>

      <!-- 7. 指令与公约 -->
      <section class="panel-section" id="tab-guide">
        <div class="sec-head">
          <div><h2>常用指令与社区公约</h2><p>维护首页指令速查与公约手风琴条目。</p></div>
          <button class="btn btn-accent" type="button" id="save-guide-all">保存本页</button>
        </div>
        <div class="card-block">
          <div style="display:flex;justify-content:space-between;margin-bottom:12px;"><h3 style="margin:0;">快捷指令</h3><button class="btn btn-sm" type="button" id="add-command">+ 添加</button></div>
          <div id="list-commands"></div>
        </div>
        <div class="card-block">
          <div style="display:flex;justify-content:space-between;margin-bottom:12px;"><h3 style="margin:0;">服务器公约</h3><button class="btn btn-sm" type="button" id="add-rule">+ 添加</button></div>
          <div id="list-rules"></div>
        </div>
      </section>

      <!-- 8. 安全与缓存 -->
      <section class="panel-section" id="tab-security">
        <div class="sec-head"><div><h2>安全与缓存</h2><p>更新后台密码或清理本地缓存。</p></div></div>
        <div class="card-block">
          <h3>修改管理员密码</h3>
          <div class="grid-3">
            <div class="field"><label>用户名</label><input class="input" id="sec-user" value="<?= ae((string) AdminAuth::currentUser()) ?>"></div>
            <div class="field"><label>当前密码</label><input class="input" type="password" id="sec-old"></div>
            <div class="field"><label>新密码（至少 8 位）</label><input class="input" type="password" id="sec-new"></div>
          </div>
          <button class="btn btn-primary" type="button" id="btn-change-pwd">更新账号密码</button>
        </div>
        <div class="card-block">
          <h3>维护操作</h3>
          <div style="display:flex;gap:12px;flex-wrap:wrap;">
            <button class="btn" type="button" id="btn-clear-cache">清空状态与空岛缓存</button>
            <button class="btn btn-danger" type="button" id="btn-reset-config">重置默认文案配置</button>
          </div>
        </div>
      </section>
    </main>
  </div>

  <div class="toast" id="toast"></div>

  <script>
    const CSRF = <?= json_encode($csrf) ?>;
    let STATE = <?= json_encode($config, JSON_UNESCAPED_UNICODE) ?>;
    let BANS = <?= json_encode($bans, JSON_UNESCAPED_UNICODE) ?>;
    let POSTS = <?= json_encode($posts, JSON_UNESCAPED_UNICODE) ?>;

    function showToast(msg, isErr = false) {
      const el = document.getElementById('toast');
      el.textContent = msg;
      el.className = 'toast show' + (isErr ? ' err' : '');
      clearTimeout(window.__tt);
      window.__tt = setTimeout(() => el.classList.remove('show'), 2500);
    }

    async function apiPost(payload) {
      const res = await fetch('/admin/api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
        body: JSON.stringify(payload),
      });
      const json = await res.json();
      if (!res.ok || !json.ok) throw new Error(json.error || '请求失败');
      return json;
    }

    function esc(s) {
      return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function renderList(containerId, items, tpl, key) {
      const wrap = document.getElementById(containerId);
      if (!wrap) return;
      wrap.innerHTML = items.map((item, i) => `
        <div class="item-row">
          <div class="item-bar">
            <span>#${String(i + 1).padStart(2, '0')}</span>
            <div class="item-ops">
              <button type="button" class="btn btn-sm" onclick="moveItem('${key}', ${i}, -1)">↑</button>
              <button type="button" class="btn btn-sm" onclick="moveItem('${key}', ${i}, 1)">↓</button>
              <button type="button" class="btn btn-sm btn-danger" onclick="removeItem('${key}', ${i})">删除</button>
            </div>
          </div>
          ${tpl(item, i)}
        </div>
      `).join('');
    }

    window.moveItem = (key, idx, dir) => {
      syncDom();
      const arr = STATE[key];
      const next = idx + dir;
      if (!arr || next < 0 || next >= arr.length) return;
      [arr[idx], arr[next]] = [arr[next], arr[idx]];
      renderAll();
    };
    window.removeItem = (key, idx) => { syncDom(); STATE[key].splice(idx, 1); renderAll(); };

    function renderBans() {
      const wrap = document.getElementById('list-bans');
      if (!BANS.length) {
        wrap.innerHTML = '<div style="color:var(--muted);font-size:0.84rem;">暂无封禁记录。</div>';
        return;
      }
      wrap.innerHTML = BANS.map(b => `
        <div class="item-row" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
          <div>
            <strong>${esc(b.target_name)}</strong>
            <span style="color:var(--muted);font-size:0.82rem;margin-left:10px;">${esc(b.reason)}</span>
            <span style="font-family:var(--mono);font-size:0.72rem;color:${Number(b.active)===1?'#f87171':'#86868b'};margin-left:10px;">
              [${Number(b.active)===1 ? '生效中' : '已解除'}]
            </span>
          </div>
          <div class="item-ops">
            ${Number(b.active)===1 ? `<button class="btn btn-sm" onclick="unbanItem(${b.id})">解封</button>` : ''}
            <button class="btn btn-sm btn-danger" onclick="delBanItem(${b.id})">删除</button>
          </div>
        </div>
      `).join('');
    }

    window.unbanItem = async (id) => {
      try { const r = await apiPost({ action: 'unban', ban_id: id }); BANS = r.bans; renderBans(); showToast(r.message); }
      catch (e) { showToast(e.message, true); }
    };
    window.delBanItem = async (id) => {
      if (!confirm('确认删除该封禁记录？')) return;
      try { const r = await apiPost({ action: 'delete_ban', ban_id: id }); BANS = r.bans; renderBans(); showToast(r.message); }
      catch (e) { showToast(e.message, true); }
    };

    function renderPosts() {
      const wrap = document.getElementById('list-forum-posts');
      if (!POSTS.length) {
        wrap.innerHTML = '<div style="color:var(--muted);">暂无社区帖子。</div>';
        return;
      }
      wrap.innerHTML = POSTS.map(p => `
        <div class="item-row" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
          <div>
            ${Number(p.is_pinned)===1 ? '<span class="badge" style="margin-right:8px;">置顶</span>' : ''}
            <a href="/community.php?id=${p.id}" target="_blank" style="font-weight:600;">${esc(p.title)}</a>
            <span style="color:var(--muted);font-size:0.78rem;margin-left:10px;">作者: ${esc(p.author_name)} · ${p.reply_count} 回复</span>
          </div>
          <div class="item-ops">
            <button class="btn btn-sm" onclick="pinPost(${p.id})">${Number(p.is_pinned)===1 ? '取消置顶' : '置顶'}</button>
            <button class="btn btn-sm btn-danger" onclick="delPost(${p.id})">删除</button>
          </div>
        </div>
      `).join('');
    }

    window.pinPost = async (id) => {
      try { const r = await apiPost({ action: 'toggle_pin_post', post_id: id }); POSTS = r.posts; renderPosts(); showToast(r.message); }
      catch (e) { showToast(e.message, true); }
    };
    window.delPost = async (id) => {
      if (!confirm('确认删除此帖？')) return;
      try { const r = await apiPost({ action: 'delete_post', post_id: id }); POSTS = r.posts; renderPosts(); showToast(r.message); }
      catch (e) { showToast(e.message, true); }
    };

    function renderAll() {
      renderList('list-announcements', STATE.announcements || [], a => `
        <div class="grid-3">
          <div class="field"><label>日期</label><input class="input" data-f="date" value="${esc(a.date)}"></div>
          <div class="field"><label>标签</label><input class="input" data-f="tag" value="${esc(a.tag)}"></div>
          <div class="field"><label>标题</label><input class="input" data-f="title" value="${esc(a.title)}"></div>
        </div>
        <div class="field" style="margin:0;"><label>内容</label><textarea class="textarea" data-f="desc">${esc(a.desc)}</textarea></div>
      `, 'announcements');

      document.getElementById('hero-eyebrow').value = STATE.hero?.eyebrow || '';
      document.getElementById('hero-headline').value = STATE.hero?.headline || '';
      document.getElementById('hero-subtitle').value = STATE.hero?.subtitle || '';
      document.getElementById('srv-address').value = STATE.server?.address || '';
      document.getElementById('srv-query_host').value = STATE.server?.query_host || '';
      document.getElementById('srv-query_port').value = STATE.server?.query_port || 25565;
      document.getElementById('srv-version_label').value = STATE.server?.version_label || '';
      document.getElementById('srv-auth_mode').value = STATE.server?.auth_mode || '';
      document.getElementById('srv-cache_ttl').value = STATE.server?.cache_ttl || 30;
      document.getElementById('srv-use_srv').checked = Boolean(STATE.server?.use_srv);
      document.getElementById('site-name').value = STATE.site?.name || '';
      document.getElementById('site-title').value = STATE.site?.title || '';
      document.getElementById('site-description').value = STATE.site?.description || '';
      document.getElementById('site-repo_url').value = STATE.site?.repo_url || '';
      document.getElementById('site-year').value = STATE.site?.year || '';

      renderList('list-statements', STATE.statements || [], s => `
        <div class="grid-2">
          <div class="field"><label>眉标</label><input class="input" data-f="eyebrow" value="${esc(s.eyebrow)}"></div>
          <div class="field"><label>滚动标题（含“粘液科技/粘液空岛”自动呼吸渐变）</label><input class="input" data-f="title" value="${esc(s.title)}"></div>
        </div>
        <div class="field" style="margin:0;"><label>副文案</label><input class="input" data-f="desc" value="${esc(s.desc)}"></div>
      `, 'statements');

      renderList('list-features', STATE.features || [], f => `
        <div class="grid-3">
          <div class="field"><label>序号</label><input class="input" data-f="index" value="${esc(f.index)}"></div>
          <div class="field"><label>标签</label><input class="input" data-f="tag" value="${esc(f.tag)}"></div>
          <div class="field"><label>标题</label><input class="input" data-f="title" value="${esc(f.title)}"></div>
        </div>
        <div class="field" style="margin:0;"><label>描述</label><textarea class="textarea" data-f="desc">${esc(f.desc)}</textarea></div>
      `, 'features');

      renderList('list-addons', STATE.addons || [], a => `
        <div class="grid-2">
          <div class="field"><label>名称</label><input class="input" data-f="name" value="${esc(a.name)}"></div>
          <div class="field"><label>分类</label><input class="input" data-f="category" value="${esc(a.category)}"></div>
        </div>
        <div class="field" style="margin:0;"><label>说明</label><input class="input" data-f="desc" value="${esc(a.desc)}"></div>
      `, 'addons');

      renderList('list-commands', STATE.commands || [], c => `
        <div class="grid-2">
          <div class="field" style="margin:0;"><label>指令</label><input class="input" data-f="cmd" value="${esc(c.cmd)}"></div>
          <div class="field" style="margin:0;"><label>说明</label><input class="input" data-f="desc" value="${esc(c.desc)}"></div>
        </div>
      `, 'commands');

      renderList('list-rules', STATE.rules || [], r => `
        <div class="field"><label>标题</label><input class="input" data-f="title" value="${esc(r.title)}"></div>
        <div class="field" style="margin:0;"><label>细则</label><textarea class="textarea" data-f="desc">${esc(r.desc)}</textarea></div>
      `, 'rules');

      renderBans();
      renderPosts();
    }

    function collect(id) {
      return Array.from(document.querySelectorAll(`#${id} .item-row`)).map(row => {
        const o = {};
        row.querySelectorAll('[data-f]').forEach(el => { o[el.dataset.f] = el.value; });
        return o;
      });
    }

    function syncDom() {
      STATE.announcements = collect('list-announcements');
      STATE.statements = collect('list-statements');
      STATE.features = collect('list-features');
      STATE.addons = collect('list-addons');
      STATE.commands = collect('list-commands');
      STATE.rules = collect('list-rules');
      STATE.hero = {
        eyebrow: document.getElementById('hero-eyebrow').value,
        headline: document.getElementById('hero-headline').value,
        subtitle: document.getElementById('hero-subtitle').value,
      };
      STATE.server = {
        ...STATE.server,
        address: document.getElementById('srv-address').value,
        query_host: document.getElementById('srv-query_host').value,
        query_port: Number(document.getElementById('srv-query_port').value || 25565),
        version_label: document.getElementById('srv-version_label').value,
        auth_mode: document.getElementById('srv-auth_mode').value,
        cache_ttl: Number(document.getElementById('srv-cache_ttl').value || 30),
        use_srv: document.getElementById('srv-use_srv').checked,
      };
      STATE.site = {
        ...STATE.site,
        name: document.getElementById('site-name').value,
        title: document.getElementById('site-title').value,
        description: document.getElementById('site-description').value,
        repo_url: document.getElementById('site-repo_url').value,
        year: document.getElementById('site-year').value,
      };
    }

    document.querySelectorAll('.tab-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        syncDom();
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.panel-section').forEach(s => s.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
      });
    });

    document.getElementById('add-announcement').onclick = () => { syncDom(); STATE.announcements.unshift({ date: new Date().toISOString().slice(0, 10), tag: 'NEW', title: '', desc: '' }); renderAll(); };
    document.getElementById('add-feature').onclick = () => { syncDom(); STATE.features.push({ index: '05', tag: 'FEATURE', title: '', desc: '' }); renderAll(); };
    document.getElementById('add-addon').onclick = () => { syncDom(); STATE.addons.push({ name: '', category: '扩展', desc: '' }); renderAll(); };
    document.getElementById('add-command').onclick = () => { syncDom(); STATE.commands.push({ cmd: '/', desc: '' }); renderAll(); };
    document.getElementById('add-rule').onclick = () => { syncDom(); STATE.rules.push({ title: '', desc: '' }); renderAll(); };

    document.querySelectorAll('[data-save]').forEach(btn => {
      btn.addEventListener('click', async () => {
        syncDom();
        const sec = btn.dataset.save;
        try { const r = await apiPost({ action: 'save_section', section: sec, data: STATE[sec] }); STATE[sec] = r.data; renderAll(); showToast(r.message); }
        catch (e) { showToast(e.message, true); }
      });
    });

    document.getElementById('save-general').onclick = async () => {
      syncDom();
      try {
        await apiPost({ action: 'save_section', section: 'hero', data: STATE.hero });
        await apiPost({ action: 'save_section', section: 'statements', data: STATE.statements });
        await apiPost({ action: 'save_section', section: 'server', data: STATE.server });
        await apiPost({ action: 'save_section', section: 'site', data: STATE.site });
        showToast('已保存首页与服务器设置。');
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('save-features-all').onclick = async () => {
      syncDom();
      try {
        await apiPost({ action: 'save_section', section: 'features', data: STATE.features });
        await apiPost({ action: 'save_section', section: 'addons', data: STATE.addons });
        showToast('已保存特色与附属。');
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('save-guide-all').onclick = async () => {
      syncDom();
      try {
        await apiPost({ action: 'save_section', section: 'commands', data: STATE.commands });
        await apiPost({ action: 'save_section', section: 'rules', data: STATE.rules });
        showToast('已保存指令与公约。');
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('btn-add-ban').onclick = async () => {
      try {
        const r = await apiPost({
          action: 'add_ban',
          target_name: document.getElementById('ban-name').value,
          duration_hours: document.getElementById('ban-hours').value,
          reason: document.getElementById('ban-reason').value,
        });
        BANS = r.bans;
        document.getElementById('ban-name').value = '';
        document.getElementById('ban-hours').value = '';
        document.getElementById('ban-reason').value = '';
        renderBans();
        showToast(r.message);
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('btn-rotate-key').onclick = async () => {
      if (!confirm('重置后旧 API Key 将立即失效，确认生成新密钥？')) return;
      try {
        const r = await apiPost({ action: 'rotate_plugin_key' });
        document.getElementById('plugin-api-key').value = r.plugin.api_key;
        document.getElementById('plugin-hmac').value = r.plugin.hmac_secret;
        showToast(r.message);
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('btn-dispatch-task').onclick = async () => {
      try {
        const r = await apiPost({
          action: 'dispatch_task',
          target_name: document.getElementById('task-player').value,
          command: document.getElementById('task-cmd').value,
          require_online: document.getElementById('task-online').checked,
        });
        document.getElementById('task-cmd').value = '';
        showToast(r.message);
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('btn-change-pwd').onclick = async () => {
      try {
        const r = await apiPost({
          action: 'change_password',
          username: document.getElementById('sec-user').value,
          current_password: document.getElementById('sec-old').value,
          new_password: document.getElementById('sec-new').value,
        });
        document.getElementById('sec-old').value = '';
        document.getElementById('sec-new').value = '';
        showToast(r.message);
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('btn-clear-cache').onclick = async () => {
      try { const r = await apiPost({ action: 'clear_cache' }); showToast(r.message); }
      catch (e) { showToast(e.message, true); }
    };

    document.getElementById('btn-reset-config').onclick = async () => {
      if (!confirm('确认恢复默认站点文案配置？')) return;
      try { const r = await apiPost({ action: 'reset_content' }); STATE = r.config; renderAll(); showToast(r.message); }
      catch (e) { showToast(e.message, true); }
    };

    renderAll();
  </script>
<?php endif; ?>
</body>
</html>
