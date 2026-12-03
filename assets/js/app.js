import { SkyblockScene } from './scene.js';

const phases = window.__FSGMC_PHASES__ || [];
let sceneInstance = null;
let toastTimer = null;

/* ---------- Toast 通知 ---------- */
function showToast(msg) {
  const el = document.getElementById('toast');
  if (!el) return;
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 2400);
}

/* ---------- 一键复制 ---------- */
async function copyText(text, label) {
  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(text);
    } else {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      ta.remove();
    }
    showToast(label ? `已复制 ${label}：${text}` : `已复制：${text}`);
  } catch {
    showToast(`复制失败，请手动复制：${text}`);
  }
}

/* ---------- 二号标题「粘液科技」自动呼吸渐变守护 ---------- */
function enhanceSlimefunHeadings() {
  document.querySelectorAll('h2').forEach((h2) => {
    if (h2.querySelector('.sf-breath')) return;
    if (h2.textContent && h2.textContent.includes('粘液科技')) {
      h2.innerHTML = h2.innerHTML.replace(
        /粘液科技/g,
        '<span class="sf-breath">粘液科技</span>'
      );
    }
  });
}

/* ---------- 阶段 UI 同步 ---------- */
function updatePhaseUI(stageIdx, progress) {
  const phase = phases[stageIdx];
  const hudStep = document.getElementById('hud-step');
  const hudName = document.getElementById('hud-name');
  const hudFill = document.getElementById('hud-bar-fill');

  if (hudFill) {
    hudFill.style.width = `${Math.max(4, Math.round(progress * 100))}%`;
  }
  if (!phase) return;

  if (hudStep) hudStep.textContent = `${phase.step} / 05`;
  if (hudName) hudName.textContent = phase.name;

  // 同步阶段卡片高亮与详情
  document.querySelectorAll('.phase-btn').forEach((btn, idx) => {
    btn.classList.toggle('active', idx === stageIdx);
  });

  const detailTitle = document.getElementById('phase-detail-title');
  const detailEn = document.getElementById('phase-detail-en');
  const detailDesc = document.getElementById('phase-detail-desc');
  const detailTags = document.getElementById('phase-detail-tags');

  if (detailTitle && detailTitle.dataset.idx !== String(stageIdx)) {
    detailTitle.dataset.idx = String(stageIdx);
    detailTitle.textContent = `${phase.step} · ${phase.name}`;
    if (detailEn) detailEn.textContent = phase.en;
    if (detailDesc) detailDesc.textContent = phase.desc;
    if (detailTags) {
      detailTags.innerHTML = (phase.tags || [])
        .map((t) => `<span class="chip">${t}</span>`)
        .join('');
    }
  }
}

/* ---------- 服务器实时状态拉取（PHP /api/status.php） ---------- */
async function refreshServerStatus() {
  try {
    const res = await fetch('/api/status.php', { cache: 'no-store' });
    if (!res.ok) return;
    const data = await res.json();

    const online = Boolean(data.online);
    const playersOnline = data.players?.online ?? 0;
    const playersMax = data.players?.max ?? 0;
    const version = data.version || 'Java 1.21+';
    const latency = data.latency ? `${data.latency} ms` : '—';
    const motd = data.motd || 'FSGMC.NET 粘液空岛服务器';

    // 顶部导航状态点
    const navDot = document.getElementById('nav-status-dot');
    const navText = document.getElementById('nav-status-text');
    if (navDot) {
      navDot.classList.toggle('online', online);
      navDot.classList.toggle('offline', !online);
    }
    if (navText) {
      navText.textContent = online ? `${playersOnline} / ${playersMax} 在线` : '状态同步中';
    }

    // Hero 状态摘要
    const heroStatus = document.getElementById('hero-live-status');
    const heroVer = document.getElementById('hero-live-version');
    if (heroStatus) {
      heroStatus.textContent = online
        ? `实时在线 · ${playersOnline}/${playersMax} 位玩家`
        : '服务器连接检测中';
    }
    if (heroVer && data.version) {
      heroVer.textContent = `服务端 ${version}`;
    }

    // 社区实时遥测卡片
    const statOnline = document.getElementById('stat-online');
    const statVersion = document.getElementById('stat-version');
    const statLatency = document.getElementById('stat-latency');
    const statMotd = document.getElementById('stat-motd');
    const statDot = document.getElementById('telemetry-dot');
    const statBadge = document.getElementById('telemetry-badge');
    const sampleWrap = document.getElementById('stat-players-sample');

    if (statOnline) statOnline.textContent = online ? `${playersOnline} / ${playersMax}` : 'OFFLINE';
    if (statVersion) statVersion.textContent = version;
    if (statLatency) statLatency.textContent = online ? latency : '—';
    if (statMotd) statMotd.textContent = motd;
    if (statDot) {
      statDot.classList.toggle('online', online);
      statDot.classList.toggle('offline', !online);
    }
    if (statBadge) {
      statBadge.textContent = online ? '运行正常 · ONLINE' : '维护 / 检测中';
    }
    if (sampleWrap) {
      const sample = data.players?.sample || [];
      if (sample.length > 0) {
        sampleWrap.innerHTML = sample
          .map((p) => `<span class="player-chip">${p.name.replace(/[<>&"]/g, '')}</span>`)
          .join('');
      } else {
        sampleWrap.innerHTML = online
          ? '<span class="player-chip">欢迎加入成为当前首批在线开拓者</span>'
          : '';
      }
    }
  } catch {
    // 保持优雅降级
  }
}

/* ---------- 启动 3D 场景 ---------- */
async function init3D() {
  const canvas = document.getElementById('skyblock-canvas');
  if (!canvas) return;

  let starterData = window.__FSGMC_ISLAND__ || null;
  if (!starterData) {
    try {
      const res = await fetch('/api/island.php');
      if (res.ok) starterData = await res.json();
    } catch {
      starterData = { palette: [], blocks: [] };
    }
  }

  sceneInstance = new SkyblockScene(canvas, starterData, {
    onStageChange: (stageIdx, progress) => updatePhaseUI(stageIdx, progress),
  });
}

/* ---------- 交互绑定 ---------- */
function bindUI() {
  // 复制按钮（IP / 群号 / 指令）
  document.querySelectorAll('[data-copy]').forEach((el) => {
    el.addEventListener('click', () => {
      copyText(el.dataset.copy, el.dataset.copyLabel || '');
    });
  });

  // 阶段点击：平滑滚动到对应演化进度
  document.querySelectorAll('.phase-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const targetProgress = Number(btn.dataset.progress || 0);
      const maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
      window.scrollTo({ top: targetProgress * maxScroll, behavior: 'smooth' });
    });
  });

  // 纯净 3D 观赏模式切换
  const inspectBtn = document.getElementById('toggle-inspect');
  const toggleInspect = (force) => {
    const next = typeof force === 'boolean' ? force : !document.body.classList.contains('inspect-mode');
    document.body.classList.toggle('inspect-mode', next);
    if (sceneInstance) sceneInstance.setInspectMode(next);
    if (inspectBtn) inspectBtn.textContent = next ? '返回页面' : '观赏空岛';
  };

  if (inspectBtn) {
    inspectBtn.addEventListener('click', () => toggleInspect());
  }
  document.querySelectorAll('[data-open-inspect]').forEach((el) => {
    el.addEventListener('click', () => toggleInspect(true));
  });

  // 快速加入弹窗
  const modal = document.getElementById('join-modal');
  const openModal = () => modal?.classList.add('open');
  const closeModal = () => modal?.classList.remove('open');

  document.querySelectorAll('[data-open-join]').forEach((el) => el.addEventListener('click', openModal));
  document.querySelectorAll('[data-close-join]').forEach((el) => el.addEventListener('click', closeModal));
  modal?.addEventListener('click', (e) => {
    if (e.target === modal) closeModal();
  });

  window.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeModal();
      if (document.body.classList.contains('inspect-mode')) toggleInspect(false);
    }
  });

  // 滚动显现动画
  const io = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting) {
          entry.target.classList.add('in-view');
        }
      }
    },
    { threshold: 0.14 }
  );
  document.querySelectorAll('.reveal').forEach((el) => io.observe(el));
}

enhanceSlimefunHeadings();
bindUI();
init3D();
refreshServerStatus();
setInterval(refreshServerStatus, 45000);
