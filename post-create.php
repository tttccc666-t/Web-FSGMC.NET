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
$defaultCat = isset($_GET['cat']) && isset(CommunityStore::CATEGORIES[$_GET['cat']]) ? (string) $_GET['cat'] : 'showcase';
$draftTitle = '';
$draftHtml = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf'] ?? '');
    $draftCat = (string) ($_POST['category'] ?? 'guide');
    $draftTitle = (string) ($_POST['title'] ?? '');
    $draftHtml = (string) ($_POST['content_html'] ?? '');

    if (!PlayerAuth::verifyCsrf($token)) {
        $error = '安全校验失败，请刷新页面后重试。';
    } elseif (!$player && !$isAdmin) {
        $error = '登录状态已失效，请先绑定登录账号。';
    } else {
        try {
            $author = $player ?: [
                'uuid'     => '932fb9ee-7736-3313-8ca8-17267d09bead',
                'username' => AdminAuth::currentUser() ?: 'Admin',
                'role'     => 'admin',
            ];
            $newId = CommunityStore::createPost(
                $draftCat,
                $draftTitle,
                $draftHtml,
                $author,
                $isAdmin,
                'html'
            );
            header('Location: /community.php?id=' . $newId . '&published=1');
            exit;
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
            $defaultCat = $draftCat;
        }
    }
}

renderSiteHeader($config, 'community', '发布新主题');
?>

<main class="subpage-main">
  <div class="container" style="max-width:860px;">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;">
      <a class="link-more" href="/community.php">← 返回玩家社区</a>
      <span id="upload-indicator" style="font-family:var(--font-mono);font-size:0.76rem;color:var(--accent);"></span>
    </div>

    <?php if (!$player && !$isAdmin): ?>
      <div class="panel" style="padding:48px 32px;text-align:center;">
        <h1 style="margin:0 0 10px;font-size:1.6rem;">需要绑定游戏角色后发帖</h1>
        <p style="margin:0 0 24px;color:var(--text-secondary);font-size:0.94rem;">
          进入服务器输入 <code>/web</code> 或使用网页验证码即可在 10 秒内免密绑定你的 Minecraft 角色。
        </p>
        <a class="btn btn-solid" href="/account.php">前往游戏内绑定登录 ›</a>
      </div>
    <?php else: ?>
      <?php if ($error !== ''): ?>
        <div class="panel" style="border-color:var(--danger);color:#fecaca;padding:12px 18px;"><?= e($error) ?></div>
      <?php endif; ?>

      <form id="post-editor-form" method="post" action="/post-create.php">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="content_html" id="content-html-input">

        <div class="composer-shell">
          <!-- 分类与大标题栏 -->
          <div class="composer-top">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
              <div style="display:flex;align-items:center;gap:10px;">
                <label for="cat-select" style="font-size:0.78rem;color:var(--text-secondary);">发布至板块</label>
                <select class="select" id="cat-select" name="category" style="width:auto;padding:5px 12px;font-size:0.82rem;">
                  <?php foreach (CommunityStore::CATEGORIES as $k => $label): ?>
                    <?php if ($k === 'notice' && !$isAdmin) continue; ?>
                    <option value="<?= e($k) ?>" <?= $defaultCat === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <span style="font-size:0.78rem;color:var(--text-tertiary);">
                发帖身份：<strong style="color:var(--text);"><?= e($player ? (string) $player['username'] : '管理员') ?></strong>
              </span>
            </div>

            <input
              class="composer-title-input"
              id="post-title"
              name="title"
              type="text"
              required
              maxlength="100"
              value="<?= e($draftTitle) ?>"
              placeholder="输入帖子标题（例如：全自动无尽奇点产线布局分享）..."
            >
          </div>

          <!-- 富文本工具栏 -->
          <div class="rich-toolbar" role="toolbar" aria-label="富文本格式工具栏">
            <button type="button" class="rt-btn" data-cmd="formatBlock" data-val="H2" title="二级标题">H2</button>
            <button type="button" class="rt-btn" data-cmd="formatBlock" data-val="H3" title="三级标题">H3</button>
            <span class="rt-sep"></span>
            <button type="button" class="rt-btn" data-cmd="bold" title="加粗 (Ctrl+B)"><b>B</b></button>
            <button type="button" class="rt-btn" data-cmd="italic" title="斜体 (Ctrl+I)"><i>I</i></button>
            <button type="button" class="rt-btn" data-cmd="underline" title="下划线 (Ctrl+U)"><u>U</u></button>
            <button type="button" class="rt-btn" data-cmd="strikeThrough" title="删除线"><s>S</s></button>
            <span class="rt-sep"></span>
            <button type="button" class="rt-btn" data-cmd="insertUnorderedList" title="无序列表">• 列表</button>
            <button type="button" class="rt-btn" data-cmd="insertOrderedList" title="编号列表">1. 列表</button>
            <button type="button" class="rt-btn" data-cmd="formatBlock" data-val="BLOCKQUOTE" title="引用段落">❝ 引用</button>
            <button type="button" class="rt-btn" id="btn-insert-code" title="插入代码块">{ } 代码</button>
            <button type="button" class="rt-btn" data-cmd="insertHorizontalRule" title="插入分割线">―</button>
            <button type="button" class="rt-btn" id="btn-insert-link" title="插入链接">🔗 链接</button>
            <span class="rt-sep"></span>
            <button type="button" class="rt-btn rt-btn-accent" id="btn-upload-img">🖼 上传图片 / 截图</button>
            <input type="file" id="img-file-input" accept="image/png,image/jpeg,image/webp,image/gif" multiple hidden>
          </div>

          <!-- 富文本编辑区（支持拖拽图片与 Ctrl+V 直接粘贴游戏截图） -->
          <div
            class="rich-editor"
            id="rich-editor"
            contenteditable="true"
            data-placeholder="在这里撰写正文…… 支持工具栏排版、直接拖入图片，或按 Ctrl+V 直接粘贴 Minecraft 游戏截图（单张最大 8MB，自动转码高清 WebP）。"
          ><?= $draftHtml !== '' ? $draftHtml : '<p><br></p>' ?></div>

          <div class="composer-footer">
            <span style="font-size:0.78rem;color:var(--text-tertiary);" id="draft-status">支持拖拽与剪贴板粘贴图片</span>
            <div style="display:flex;gap:10px;">
              <button type="button" class="btn btn-sm" id="btn-clear-draft">清空草稿</button>
              <button type="submit" class="btn btn-solid" id="btn-submit-post">发布主题</button>
            </div>
          </div>
        </div>
      </form>

      <script>
        (() => {
          const CSRF = <?= json_encode($csrf) ?>;
          const editor = document.getElementById('rich-editor');
          const titleInput = document.getElementById('post-title');
          const catSelect = document.getElementById('cat-select');
          const hiddenInput = document.getElementById('content-html-input');
          const fileInput = document.getElementById('img-file-input');
          const indicator = document.getElementById('upload-indicator');
          const draftStatus = document.getElementById('draft-status');
          const DRAFT_KEY = 'fsgmc_post_draft_v1';

          // 恢复本地自动保存草稿（仅当非服务端报错回显时）
          <?php if ($draftTitle === '' && $draftHtml === ''): ?>
          try {
            const saved = JSON.parse(localStorage.getItem(DRAFT_KEY) || 'null');
            if (saved && (saved.title || saved.html)) {
              if (saved.title) titleInput.value = saved.title;
              if (saved.cat) catSelect.value = saved.cat;
              if (saved.html) editor.innerHTML = saved.html;
              draftStatus.textContent = '已自动恢复上次未发布的草稿';
            }
          } catch {}
          <?php endif; ?>

          const saveDraft = () => {
            try {
              localStorage.setItem(DRAFT_KEY, JSON.stringify({
                title: titleInput.value,
                cat: catSelect.value,
                html: editor.innerHTML,
              }));
            } catch {}
          };
          editor.addEventListener('input', saveDraft);
          titleInput.addEventListener('input', saveDraft);
          catSelect.addEventListener('change', saveDraft);

          document.getElementById('btn-clear-draft').addEventListener('click', () => {
            if (!confirm('确认清空当前编写的内容？')) return;
            titleInput.value = '';
            editor.innerHTML = '<p><br></p>';
            localStorage.removeItem(DRAFT_KEY);
            draftStatus.textContent = '草稿已清空';
          });

          // 基础命令按钮
          document.querySelectorAll('.rt-btn[data-cmd]').forEach((btn) => {
            btn.addEventListener('mousedown', (e) => e.preventDefault());
            btn.addEventListener('click', () => {
              editor.focus();
              document.execCommand(btn.dataset.cmd, false, btn.dataset.val || null);
              saveDraft();
            });
          });

          // 插入代码块
          document.getElementById('btn-insert-code').addEventListener('click', () => {
            editor.focus();
            const sel = window.getSelection()?.toString() || '// 在此输入代码或配置';
            const escaped = sel.replace(/[&<>]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]));
            document.execCommand('insertHTML', false, `<pre><code>${escaped}</code></pre><p><br></p>`);
            saveDraft();
          });

          // 插入超链接
          document.getElementById('btn-insert-link').addEventListener('click', () => {
            const url = prompt('请输入链接地址（https://...）：', 'https://');
            if (!url || url === 'https://') return;
            editor.focus();
            const sel = window.getSelection();
            if (sel && sel.toString().trim() !== '') {
              document.execCommand('createLink', false, url.trim());
            } else {
              const safe = url.trim().replace(/[&<>"']/g, '');
              document.execCommand('insertHTML', false, `<a href="${safe}" target="_blank" rel="noopener">${safe}</a>`);
            }
            saveDraft();
          });

          // 图片上传核心函数
          async function uploadAndInsertImage(file) {
            if (!file || !file.type.startsWith('image/')) return;
            indicator.textContent = `正在上传并优化图片 ${file.name || '截图'} ...`;

            const fd = new FormData();
            fd.append('image', file);
            fd.append('csrf', CSRF);

            try {
              const res = await fetch('/api/community/upload-image.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': CSRF },
                body: fd,
              });
              const json = await res.json();
              if (!res.ok || !json.ok) {
                throw new Error(json.error || '图片上传失败');
              }

              editor.focus();
              const figHtml = `<figure><img src="${json.url}" alt="社区配图" loading="lazy"></figure><p><br></p>`;
              document.execCommand('insertHTML', false, figHtml);
              indicator.textContent = '✓ 图片已插入';
              saveDraft();
              setTimeout(() => { if (indicator.textContent === '✓ 图片已插入') indicator.textContent = ''; }, 2500);
            } catch (err) {
              indicator.textContent = '';
              alert(err.message || '上传出错');
            }
          }

          document.getElementById('btn-upload-img').addEventListener('click', () => fileInput.click());
          fileInput.addEventListener('change', async () => {
            const files = Array.from(fileInput.files || []);
            for (const f of files) {
              await uploadAndInsertImage(f);
            }
            fileInput.value = '';
          });

          // 支持 Ctrl+V 直接粘贴剪贴板截图
          editor.addEventListener('paste', async (e) => {
            const items = Array.from(e.clipboardData?.items || []);
            const imgItems = items.filter((it) => it.type.startsWith('image/'));
            if (imgItems.length > 0) {
              e.preventDefault();
              for (const it of imgItems) {
                const file = it.getAsFile();
                if (file) await uploadAndInsertImage(file);
              }
            }
          });

          // 支持拖拽图片进入编辑器
          editor.addEventListener('dragover', (e) => {
            e.preventDefault();
            editor.classList.add('drag-over');
          });
          editor.addEventListener('dragleave', () => editor.classList.remove('drag-over'));
          editor.addEventListener('drop', async (e) => {
            const files = Array.from(e.dataTransfer?.files || []).filter((f) => f.type.startsWith('image/'));
            if (files.length > 0) {
              e.preventDefault();
              editor.classList.remove('drag-over');
              for (const f of files) {
                await uploadAndInsertImage(f);
              }
            }
          });

          // 提交前同步 HTML 并清理草稿
          document.getElementById('post-editor-form').addEventListener('submit', () => {
            hiddenInput.value = editor.innerHTML;
            try { localStorage.removeItem(DRAFT_KEY); } catch {}
          });
        })();
      </script>
    <?php endif; ?>
  </div>
</main>

<?php renderSiteFooter($config, false); ?>
