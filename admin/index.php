<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/AdminAuth.php';
require_once __DIR__ . '/../src/ContentStore.php';

AdminAuth::bootSession();

$error = '';
$notice = '';

// 处理登出、首次初始化与登录表单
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
      --bg: #09090b;
      --panel: #111114;
      --panel-2: #18181c;
      --line: rgba(255, 255, 255, 0.09);
      --line-strong: rgba(255, 255, 255, 0.16);
      --text: #f5f5f7;
      --muted: #a1a1a6;
      --accent: #34d399;
      --danger: #f87171;
      --font: "Inter", "SF Pro Text", "PingFang SC", "Noto Sans SC", system-ui, sans-serif;
      --mono: "JetBrains Mono", "SF Mono", ui-monospace, monospace;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      background: var(--bg);
      color: var(--text);
      font-family: var(--font);
      -webkit-font-smoothing: antialiased;
      line-height: 1.55;
    }
    a { color: inherit; text-decoration: none; }
    button, input, textarea, select { font-family: inherit; }

    /* Auth Shell */
    .auth-wrap {
      min-height: 100vh;
      display: grid;
      place-items: center;
      padding: 24px;
    }
    .auth-box {
      width: min(400px, 100%);
      padding: 36px 32px;
      background: var(--panel);
      border: 1px solid var(--line);
      border-radius: 12px;
    }
    .auth-box h1 {
      margin: 0 0 6px;
      font-size: 1.35rem;
      font-weight: 600;
      letter-spacing: -0.02em;
    }
    .auth-box p {
      margin: 0 0 24px;
      font-size: 0.86rem;
      color: var(--muted);
    }

    /* Dashboard Layout */
    .app-header {
      height: 56px;
      padding: 0 24px;
      border-bottom: 1px solid var(--line);
      background: rgba(9, 9, 11, 0.9);
      backdrop-filter: blur(12px);
      position: sticky;
      top: 0;
      z-index: 20;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
    }
    .app-brand {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 0.92rem;
      font-weight: 600;
      letter-spacing: 0.02em;
    }
    .badge {
      font-family: var(--mono);
      font-size: 0.68rem;
      padding: 2px 7px;
      border-radius: 4px;
      background: rgba(52, 211, 153, 0.12);
      color: var(--accent);
      border: 1px solid rgba(52, 211, 153, 0.25);
    }
    .header-actions {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 0.84rem;
    }
    .app-body {
      max-width: 1200px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: 220px 1fr;
      min-height: calc(100vh - 56px);
    }
    .sidebar {
      border-right: 1px solid var(--line);
      padding: 20px 12px;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    .tab-btn {
      text-align: left;
      padding: 9px 12px;
      border-radius: 8px;
      border: none;
      background: transparent;
      color: var(--muted);
      font-size: 0.86rem;
      font-weight: 500;
      cursor: pointer;
      transition: background 0.15s ease, color 0.15s ease;
    }
    .tab-btn:hover { background: rgba(255, 255, 255, 0.04); color: var(--text); }
    .tab-btn.active { background: var(--panel-2); color: #fff; }
    .workspace {
      padding: 32px 36px 80px;
      min-width: 0;
    }
    .panel-section { display: none; }
    .panel-section.active { display: block; }
    .sec-head {
      display: flex;
      align-items: flex-end;
      justify-content: space-between;
      gap: 16px;
      padding-bottom: 18px;
      margin-bottom: 24px;
      border-bottom: 1px solid var(--line);
    }
    .sec-head h2 { margin: 0 0 4px; font-size: 1.35rem; font-weight: 600; letter-spacing: -0.02em; }
    .sec-head p { margin: 0; font-size: 0.84rem; color: var(--muted); }

    /* Form controls */
    .field { margin-bottom: 16px; }
    .field label {
      display: block;
      font-size: 0.78rem;
      color: var(--muted);
      margin-bottom: 6px;
      font-weight: 500;
    }
    .input, .textarea, .select {
      width: 100%;
      padding: 9px 12px;
      border-radius: 7px;
      border: 1px solid var(--line-strong);
      background: #0d0d10;
      color: var(--text);
      font-size: 0.88rem;
      outline: none;
      transition: border-color 0.15s ease;
    }
    .input:focus, .textarea:focus, .select:focus {
      border-color: var(--accent);
    }
    .textarea { min-height: 76px; resize: vertical; }
    .grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      padding: 8px 15px;
      border-radius: 7px;
      border: 1px solid var(--line-strong);
      background: var(--panel-2);
      color: var(--text);
      font-size: 0.84rem;
      font-weight: 500;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .btn:hover { background: #222228; }
    .btn-primary {
      background: #f5f5f7;
      color: #09090b;
      border-color: #f5f5f7;
      font-weight: 600;
    }
    .btn-primary:hover { background: #ffffff; }
    .btn-accent {
      background: var(--accent);
      color: #03150e;
      border-color: var(--accent);
      font-weight: 600;
    }
    .btn-accent:hover { filter: brightness(1.08); }
    .btn-danger {
      color: var(--danger);
      border-color: rgba(248, 113, 113, 0.3);
      background: rgba(248, 113, 113, 0.08);
    }
    .btn-sm { padding: 5px 10px; font-size: 0.76rem; }

    .card-block {
      background: var(--panel);
      border: 1px solid var(--line);
      border-radius: 10px;
      padding: 22px;
      margin-bottom: 20px;
    }
    .card-block h3 {
      margin: 0 0 16px;
      font-size: 0.96rem;
      font-weight: 600;
    }
    .item-row {
      padding: 16px;
      border: 1px solid var(--line);
      border-radius: 8px;
      background: #0c0c0f;
      margin-bottom: 12px;
    }
    .item-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 12px;
      font-family: var(--mono);
      font-size: 0.74rem;
      color: var(--muted);
    }
    .item-ops { display: flex; gap: 6px; }
    .alert {
      padding: 10px 14px;
      border-radius: 8px;
      font-size: 0.84rem;
      margin-bottom: 16px;
      border: 1px solid rgba(248, 113, 113, 0.35);
      background: rgba(248, 113, 113, 0.1);
      color: #fecaca;
    }
    .toast {
      position: fixed;
      right: 24px;
      bottom: 24px;
      padding: 10px 16px;
      border-radius: 8px;
      background: #141418;
      border: 1px solid rgba(52, 211, 153, 0.45);
      color: #d1fae5;
      font-size: 0.84rem;
      opacity: 0;
      transform: translateY(10px);
      pointer-events: none;
      transition: all 0.2s ease;
      z-index: 60;
    }
    .toast.show { opacity: 1; transform: translateY(0); }
    .toast.err { border-color: rgba(248, 113, 113, 0.5); color: #fecaca; }

    @media (max-width: 860px) {
      .app-body { grid-template-columns: 1fr; }
      .sidebar {
        border-right: none;
        border-bottom: 1px solid var(--line);
        flex-direction: row;
        overflow-x: auto;
        padding: 10px 16px;
      }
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
        <p>首次使用请设置 FSGMC.NET 管理员账号与密码（凭据仅存本地 <code>storage/data/auth.php</code>，不会提交至开源仓库）。</p>
        <?php if ($error !== ''): ?><div class="alert"><?= ae($error) ?></div><?php endif; ?>
        <div class="field">
          <label for="u">管理员用户名</label>
          <input class="input" id="u" name="username" type="text" value="admin" required minlength="2" maxlength="32" autocomplete="username">
        </div>
        <div class="field">
          <label for="p1">设置密码（至少 8 位）</label>
          <input class="input" id="p1" name="password" type="password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="field">
          <label for="p2">确认密码</label>
          <input class="input" id="p2" name="password_confirm" type="password" required minlength="8" autocomplete="new-password">
        </div>
        <button class="btn btn-accent" type="submit" style="width:100%;margin-top:6px;">创建管理员并进入后台</button>
      <?php else: ?>
        <input type="hidden" name="form_action" value="login">
        <h1>FSGMC.NET 管理后台</h1>
        <p>登录以编辑公告、服务器信息、粘液附属、指令与社区公约。</p>
        <?php if ($error !== ''): ?><div class="alert"><?= ae($error) ?></div><?php endif; ?>
        <div class="field">
          <label for="u">用户名</label>
          <input class="input" id="u" name="username" type="text" required autocomplete="username">
        </div>
        <div class="field">
          <label for="p">密码</label>
          <input class="input" id="p" name="password" type="password" required autocomplete="current-password">
        </div>
        <button class="btn btn-primary" type="submit" style="width:100%;margin-top:6px;">登录后台</button>
      <?php endif; ?>
      <div style="margin-top:18px;text-align:center;font-size:0.8rem;color:var(--muted);">
        <a href="/">← 返回 FSGMC.NET 官网</a>
      </div>
    </form>
  </main>
<?php else: ?>
  <header class="app-header">
    <div class="app-brand">
      <span>FSGMC.NET</span>
      <span class="badge">ADMIN</span>
    </div>
    <div class="header-actions">
      <a class="btn btn-sm" href="/" target="_blank">查看官网 ↗</a>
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
      <button class="tab-btn" data-tab="general">站点与服务器</button>
      <button class="tab-btn" data-tab="features">特色与附属</button>
      <button class="tab-btn" data-tab="guide">指南、指令与公约</button>
      <button class="tab-btn" data-tab="community">社区入口</button>
      <button class="tab-btn" data-tab="security">安全与缓存</button>
    </aside>

    <main class="workspace">
      <!-- 1. 公告管理 -->
      <section class="panel-section active" id="tab-announcements">
        <div class="sec-head">
          <div>
            <h2>公告管理</h2>
            <p>随时发布、置顶、修改或删除服务器更新公告，保存后前台实时生效。</p>
          </div>
          <div style="display:flex;gap:8px;">
            <button class="btn" type="button" id="add-announcement">+ 新增公告</button>
            <button class="btn btn-accent" type="button" data-save="announcements">保存公告</button>
          </div>
        </div>
        <div id="list-announcements"></div>
      </section>

      <!-- 2. 站点与服务器 -->
      <section class="panel-section" id="tab-general">
        <div class="sec-head">
          <div>
            <h2>站点与服务器基础设置</h2>
            <p>编辑官网首屏文案、宣传语、连接地址与实时状态查询参数。</p>
          </div>
          <button class="btn btn-accent" type="button" id="save-general">保存基础设置</button>
        </div>

        <div class="card-block">
          <h3>首屏 Hero 与滚动标语</h3>
          <div class="grid-2">
            <div class="field"><label>顶部小标（Eyebrow）</label><input class="input" id="hero-eyebrow"></div>
            <div class="field"><label>主标题（H1）</label><input class="input" id="hero-headline"></div>
          </div>
          <div class="field"><label>首屏副标题</label><textarea class="textarea" id="hero-subtitle"></textarea></div>
          <h3 style="margin-top:20px;">留白视窗大字标语（随滚动展示）</h3>
          <div id="list-statements"></div>
        </div>

        <div class="card-block">
          <h3>服务器连接与状态查询</h3>
          <div class="grid-3">
            <div class="field"><label>对外显示 IP</label><input class="input" id="srv-address"></div>
            <div class="field"><label>查询主机</label><input class="input" id="srv-query_host"></div>
            <div class="field"><label>默认端口</label><input class="input" type="number" id="srv-query_port"></div>
          </div>
          <div class="grid-3">
            <div class="field"><label>版本标签</label><input class="input" id="srv-version_label"></div>
            <div class="field"><label>登录方式说明</label><input class="input" id="srv-auth_mode"></div>
            <div class="field"><label>状态缓存（秒）</label><input class="input" type="number" id="srv-cache_ttl"></div>
          </div>
          <label style="display:inline-flex;align-items:center;gap:8px;font-size:0.86rem;color:var(--muted);cursor:pointer;">
            <input type="checkbox" id="srv-use_srv"> 自动解析 Minecraft SRV 记录（_minecraft._tcp）
          </label>
        </div>

        <div class="card-block">
          <h3>站点 SEO 信息</h3>
          <div class="grid-2">
            <div class="field"><label>网站名称</label><input class="input" id="site-name"></div>
            <div class="field"><label>网页标题（Title）</label><input class="input" id="site-title"></div>
          </div>
          <div class="field"><label>SEO 描述（Description）</label><textarea class="textarea" id="site-description"></textarea></div>
          <div class="grid-2">
            <div class="field"><label>GitHub 仓库链接</label><input class="input" id="site-repo_url"></div>
            <div class="field"><label>版权年份</label><input class="input" id="site-year"></div>
          </div>
        </div>
      </section>

      <!-- 3. 特色与附属 -->
      <section class="panel-section" id="tab-features">
        <div class="sec-head">
          <div>
            <h2>核心特色与粘液附属</h2>
            <p>维护服务器亮点介绍与已安装的 Slimefun 附属列表。</p>
          </div>
          <div style="display:flex;gap:8px;">
            <button class="btn btn-accent" type="button" id="save-features-all">保存本页修改</button>
          </div>
        </div>
        <div class="card-block">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h3 style="margin:0;">服务器核心特色</h3>
            <button class="btn btn-sm" type="button" id="add-feature">+ 添加特色</button>
          </div>
          <div id="list-features"></div>
        </div>
        <div class="card-block">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h3 style="margin:0;">粘液科技附属生态</h3>
            <button class="btn btn-sm" type="button" id="add-addon">+ 添加附属</button>
          </div>
          <div id="list-addons"></div>
        </div>
      </section>

      <!-- 4. 指南、指令与公约 -->
      <section class="panel-section" id="tab-guide">
        <div class="sec-head">
          <div>
            <h2>新手指南、常用指令与公约</h2>
            <p>管理玩家入服步骤、一键复制指令列表及服务器规则。</p>
          </div>
          <button class="btn btn-accent" type="button" id="save-guide-all">保存本页修改</button>
        </div>
        <div class="card-block">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h3 style="margin:0;">新手三步指南</h3>
            <button class="btn btn-sm" type="button" id="add-step">+ 添加步骤</button>
          </div>
          <div id="list-steps"></div>
        </div>
        <div class="card-block">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h3 style="margin:0;">高频实用指令</h3>
            <button class="btn btn-sm" type="button" id="add-command">+ 添加指令</button>
          </div>
          <div id="list-commands"></div>
        </div>
        <div class="card-block">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h3 style="margin:0;">服务器社区公约</h3>
            <button class="btn btn-sm" type="button" id="add-rule">+ 添加公约</button>
          </div>
          <div id="list-rules"></div>
        </div>
      </section>

      <!-- 5. 社区入口 -->
      <section class="panel-section" id="tab-community">
        <div class="sec-head">
          <div>
            <h2>社区传送门</h2>
            <p>配置 QQ 群号（复制动作）或论坛、封禁公示、维基等外部链接。</p>
          </div>
          <div style="display:flex;gap:8px;">
            <button class="btn" type="button" id="add-community">+ 新增入口</button>
            <button class="btn btn-accent" type="button" data-save="community">保存社区入口</button>
          </div>
        </div>
        <div id="list-community"></div>
      </section>

      <!-- 6. 安全与缓存 -->
      <section class="panel-section" id="tab-security">
        <div class="sec-head">
          <div>
            <h2>安全与运维</h2>
            <p>修改后台管理员账号密码、刷新状态缓存或重置默认配置。</p>
          </div>
        </div>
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
          <h3>缓存与配置维护</h3>
          <div style="display:flex;flex-wrap:wrap;gap:12px;">
            <button class="btn" type="button" id="btn-clear-cache">立即清空状态与空岛缓存</button>
            <button class="btn btn-danger" type="button" id="btn-reset-config">恢复为 config/server.php 默认内容</button>
          </div>
        </div>
      </section>
    </main>
  </div>

  <div class="toast" id="toast"></div>

  <script>
    const CSRF = <?= json_encode($csrf) ?>;
    let STATE = <?= json_encode($config, JSON_UNESCAPED_UNICODE) ?>;

    function showToast(msg, isErr = false) {
      const el = document.getElementById('toast');
      el.textContent = msg;
      el.className = 'toast show' + (isErr ? ' err' : '');
      clearTimeout(window.__tt);
      window.__tt = setTimeout(() => el.classList.remove('show'), 2600);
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

    function renderList(containerId, items, templateFn, key) {
      const wrap = document.getElementById(containerId);
      if (!wrap) return;
      wrap.innerHTML = items.map((item, i) => `
        <div class="item-row" data-idx="${i}">
          <div class="item-bar">
            <span>#${String(i + 1).padStart(2, '0')}</span>
            <div class="item-ops">
              <button type="button" class="btn btn-sm" onclick="moveItem('${key}', ${i}, -1)">↑</button>
              <button type="button" class="btn btn-sm" onclick="moveItem('${key}', ${i}, 1)">↓</button>
              <button type="button" class="btn btn-sm btn-danger" onclick="removeItem('${key}', ${i})">删除</button>
            </div>
          </div>
          ${templateFn(item, i)}
        </div>
      `).join('');
    }

    window.moveItem = (key, idx, dir) => {
      syncDomToState();
      const arr = STATE[key];
      const next = idx + dir;
      if (!arr || next < 0 || next >= arr.length) return;
      [arr[idx], arr[next]] = [arr[next], arr[idx]];
      renderAll();
    };

    window.removeItem = (key, idx) => {
      syncDomToState();
      STATE[key].splice(idx, 1);
      renderAll();
    };

    function renderAll() {
      // 公告
      renderList('list-announcements', STATE.announcements || [], (a) => `
        <div class="grid-3">
          <div class="field"><label>日期</label><input class="input" data-f="date" value="${esc(a.date)}"></div>
          <div class="field"><label>标签（NEW / UPDATE / EVENT）</label><input class="input" data-f="tag" value="${esc(a.tag)}"></div>
          <div class="field"><label>公告标题</label><input class="input" data-f="title" value="${esc(a.title)}"></div>
        </div>
        <div class="field" style="margin-bottom:0;"><label>公告详情</label><textarea class="textarea" data-f="desc">${esc(a.desc)}</textarea></div>
      `, 'announcements');

      // 基础字段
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

      renderList('list-statements', STATE.statements || [], (s) => `
        <div class="grid-2">
          <div class="field"><label>眉标</label><input class="input" data-f="eyebrow" value="${esc(s.eyebrow)}"></div>
          <div class="field"><label>大标题（含“粘液科技 / 粘液空岛”自动呼吸渐变）</label><input class="input" data-f="title" value="${esc(s.title)}"></div>
        </div>
        <div class="field" style="margin-bottom:0;"><label>补充描述</label><input class="input" data-f="desc" value="${esc(s.desc)}"></div>
      `, 'statements');

      renderList('list-features', STATE.features || [], (f) => `
        <div class="grid-3">
          <div class="field"><label>编号</label><input class="input" data-f="index" value="${esc(f.index)}"></div>
          <div class="field"><label>英文标签</label><input class="input" data-f="tag" value="${esc(f.tag)}"></div>
          <div class="field"><label>特色标题</label><input class="input" data-f="title" value="${esc(f.title)}"></div>
        </div>
        <div class="field" style="margin-bottom:0;"><label>说明文案</label><textarea class="textarea" data-f="desc">${esc(f.desc)}</textarea></div>
      `, 'features');

      renderList('list-addons', STATE.addons || [], (a) => `
        <div class="grid-2">
          <div class="field"><label>附属名称</label><input class="input" data-f="name" value="${esc(a.name)}"></div>
          <div class="field"><label>分类</label><input class="input" data-f="category" value="${esc(a.category)}"></div>
        </div>
        <div class="field" style="margin-bottom:0;"><label>简介</label><input class="input" data-f="desc" value="${esc(a.desc)}"></div>
      `, 'addons');

      renderList('list-steps', STATE.steps || [], (s) => `
        <div class="grid-2">
          <div class="field"><label>步骤序号</label><input class="input" data-f="num" value="${esc(s.num)}"></div>
          <div class="field"><label>标题</label><input class="input" data-f="title" value="${esc(s.title)}"></div>
        </div>
        <div class="field" style="margin-bottom:0;"><label>说明</label><input class="input" data-f="desc" value="${esc(s.desc)}"></div>
      `, 'steps');

      renderList('list-commands', STATE.commands || [], (c) => `
        <div class="grid-2">
          <div class="field" style="margin-bottom:0;"><label>指令</label><input class="input" data-f="cmd" value="${esc(c.cmd)}"></div>
          <div class="field" style="margin-bottom:0;"><label>用途说明</label><input class="input" data-f="desc" value="${esc(c.desc)}"></div>
        </div>
      `, 'commands');

      renderList('list-rules', STATE.rules || [], (r) => `
        <div class="field"><label>规则标题</label><input class="input" data-f="title" value="${esc(r.title)}"></div>
        <div class="field" style="margin-bottom:0;"><label>细则</label><textarea class="textarea" data-f="desc">${esc(r.desc)}</textarea></div>
      `, 'rules');

      renderList('list-community', STATE.community || [], (c) => `
        <div class="grid-2">
          <div class="field"><label>名称</label><input class="input" data-f="name" value="${esc(c.name)}"></div>
          <div class="field"><label>副说明</label><input class="input" data-f="label" value="${esc(c.label)}"></div>
        </div>
        <div class="grid-2">
          <div class="field" style="margin-bottom:0;">
            <label>点击行为</label>
            <select class="select" data-f="action">
              <option value="link" ${c.action !== 'copy' ? 'selected' : ''}>跳转外链</option>
              <option value="copy" ${c.action === 'copy' ? 'selected' : ''}>一键复制（如 QQ 群号）</option>
            </select>
          </div>
          <div class="field" style="margin-bottom:0;"><label>链接 URL 或复制值</label><input class="input" data-f="value" value="${esc(c.value)}"></div>
        </div>
      `, 'community');
    }

    function collectList(containerId) {
      return Array.from(document.querySelectorAll(`#${containerId} .item-row`)).map((row) => {
        const obj = {};
        row.querySelectorAll('[data-f]').forEach((el) => { obj[el.dataset.f] = el.value; });
        return obj;
      });
    }

    function syncDomToState() {
      STATE.announcements = collectList('list-announcements');
      STATE.statements = collectList('list-statements');
      STATE.features = collectList('list-features');
      STATE.addons = collectList('list-addons');
      STATE.steps = collectList('list-steps');
      STATE.commands = collectList('list-commands');
      STATE.rules = collectList('list-rules');
      STATE.community = collectList('list-community');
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

    // 侧边栏切换
    document.querySelectorAll('.tab-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        syncDomToState();
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.panel-section').forEach(s => s.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
      });
    });

    // 新增条目按钮
    document.getElementById('add-announcement').onclick = () => {
      syncDomToState();
      const today = new Date().toISOString().slice(0, 10);
      STATE.announcements.unshift({ date: today, tag: 'NEW', title: '', desc: '' });
      renderAll();
    };
    document.getElementById('add-feature').onclick = () => {
      syncDomToState();
      STATE.features.push({ index: String(STATE.features.length + 1).padStart(2, '0'), tag: 'FEATURE', title: '', desc: '' });
      renderAll();
    };
    document.getElementById('add-addon').onclick = () => {
      syncDomToState();
      STATE.addons.push({ name: '', category: '粘液附属', desc: '' });
      renderAll();
    };
    document.getElementById('add-step').onclick = () => {
      syncDomToState();
      STATE.steps.push({ num: String(STATE.steps.length + 1).padStart(2, '0'), title: '', desc: '' });
      renderAll();
    };
    document.getElementById('add-command').onclick = () => {
      syncDomToState();
      STATE.commands.push({ cmd: '/', desc: '' });
      renderAll();
    };
    document.getElementById('add-rule').onclick = () => {
      syncDomToState();
      STATE.rules.push({ title: '', desc: '' });
      renderAll();
    };
    document.getElementById('add-community').onclick = () => {
      syncDomToState();
      STATE.community.push({ name: '', label: '', action: 'link', value: 'https://' });
      renderAll();
    };

    // 单区块保存
    document.querySelectorAll('[data-save]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        syncDomToState();
        const sec = btn.dataset.save;
        try {
          const r = await apiPost({ action: 'save_section', section: sec, data: STATE[sec] });
          STATE[sec] = r.data;
          renderAll();
          showToast(r.message);
        } catch (e) { showToast(e.message, true); }
      });
    });

    // 组合保存
    document.getElementById('save-general').onclick = async () => {
      syncDomToState();
      try {
        await apiPost({ action: 'save_section', section: 'hero', data: STATE.hero });
        await apiPost({ action: 'save_section', section: 'statements', data: STATE.statements });
        await apiPost({ action: 'save_section', section: 'server', data: STATE.server });
        await apiPost({ action: 'save_section', section: 'site', data: STATE.site });
        showToast('站点与服务器配置已保存并立即生效。');
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('save-features-all').onclick = async () => {
      syncDomToState();
      try {
        await apiPost({ action: 'save_section', section: 'features', data: STATE.features });
        await apiPost({ action: 'save_section', section: 'addons', data: STATE.addons });
        showToast('特色与粘液附属已保存。');
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('save-guide-all').onclick = async () => {
      syncDomToState();
      try {
        await apiPost({ action: 'save_section', section: 'steps', data: STATE.steps });
        await apiPost({ action: 'save_section', section: 'commands', data: STATE.commands });
        await apiPost({ action: 'save_section', section: 'rules', data: STATE.rules });
        showToast('指南、指令与公约已保存。');
      } catch (e) { showToast(e.message, true); }
    };

    // 安全与缓存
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
      try {
        const r = await apiPost({ action: 'clear_cache' });
        showToast(r.message);
      } catch (e) { showToast(e.message, true); }
    };

    document.getElementById('btn-reset-config').onclick = async () => {
      if (!confirm('确认恢复为 config/server.php 中的默认内容？此操作将清空后台覆盖数据。')) return;
      try {
        const r = await apiPost({ action: 'reset_content' });
        STATE = r.config;
        renderAll();
        showToast(r.message);
      } catch (e) { showToast(e.message, true); }
    };

    renderAll();
  </script>
<?php endif; ?>
</body>
</html>
