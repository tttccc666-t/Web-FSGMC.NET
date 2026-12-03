import { SkyblockScene } from './scene.js';

let sceneInstance = null;
let toastTimer = null;

function showToast(msg) {
  const el = document.getElementById('toast');
  if (!el) return;
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 2200);
}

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
    showToast(label ? `已复制${label}：${text}` : `已复制：${text}`);
  } catch {
    showToast(`请手动复制：${text}`);
  }
}

/* ---------- 二号标题「粘液科技」呼吸绿色渐变守护 ---------- */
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

/* ---------- 实时服务器状态轮询（PHP /api/status.php） ---------- */
async function refreshServerStatus() {
  try {
    const res = await fetch('/api/status.php', { cache: 'no-store' });
    if (!res.ok) return;
    const data = await res.json();

    const online = Boolean(data.online);
    const playersOnline = data.players?.online ?? 0;
    const playersMax = data.players?.max ?? 0;
    const version = data.version || 'Java Edition';
    const latency = data.latency ? `${data.latency} ms` : '—';
    const motd = data.motd || 'FSGMC.NET 粘液空岛服务器';

    const setDot = (id) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.classList.toggle('online', online);
      el.classList.toggle('offline', !online);
    };

    setDot('nav-status-dot');
    setDot('telemetry-dot');

    const navText = document.getElementById('nav-status-text');
    if (navText) navText.textContent = online ? `${playersOnline} / ${playersMax} 在线` : '维护中';

    const heroStatus = document.getElementById('hero-live-status');
    if (heroStatus) {
      heroStatus.textContent = online
        ? `当前在线 ${playersOnline} / ${playersMax}`
        : '状态检测中';
    }
    const heroVer = document.getElementById('hero-live-version');
    if (heroVer && data.version) heroVer.textContent = version;

    const statState = document.getElementById('stat-state');
    const statOnline = document.getElementById('stat-online');
    const statVersion = document.getElementById('stat-version');
    const statLatency = document.getElementById('stat-latency');
    const statMotd = document.getElementById('stat-motd');
    const sampleWrap = document.getElementById('stat-players-sample');

    if (statState) statState.textContent = online ? '运行正常' : '维护 / 离线';
    if (statOnline) statOnline.textContent = online ? `${playersOnline} / ${playersMax}` : '—';
    if (statVersion) statVersion.textContent = version;
    if (statLatency) statLatency.textContent = online ? latency : '—';
    if (statMotd) statMotd.textContent = motd;

    if (sampleWrap) {
      const sample = data.players?.sample || [];
      if (sample.length > 0) {
        sampleWrap.innerHTML = sample
          .map((p) => `<span class="player-tag">${p.name.replace(/[<>&"]/g, '')}</span>`)
          .join('');
      } else {
        sampleWrap.innerHTML = '';
      }
    }
  } catch {
    // 静默降级
  }
}

/* ---------- 启动 3D 后台演化场景 ---------- */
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

  sceneInstance = new SkyblockScene(canvas, starterData);
}

/* ---------- 页面交互与底部 3D 预览模式 ---------- */
function bindUI() {
  document.querySelectorAll('[data-copy]').forEach((el) => {
    el.addEventListener('click', () => {
      copyText(el.dataset.copy, el.dataset.copyLabel || '');
    });
  });

  // 底部预览触发器与退出控制
  const previewSlider = document.getElementById('preview-slider');
  const setPreview = (enabled) => {
    document.body.classList.toggle('preview-mode', enabled);
    if (sceneInstance) {
      sceneInstance.setPreviewMode(enabled);
      if (enabled && previewSlider) {
        previewSlider.value = String(Math.round(sceneInstance.smoothScroll * 100));
      }
    }
  };

  document.querySelectorAll('[data-open-preview]').forEach((el) => {
    el.addEventListener('click', () => setPreview(true));
  });
  document.getElementById('exit-preview')?.addEventListener('click', () => setPreview(false));

  previewSlider?.addEventListener('input', (e) => {
    if (sceneInstance) {
      sceneInstance.setPreviewProgress(Number(e.target.value) / 100);
    }
  });

  // 快速加入轻弹窗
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
      if (document.body.classList.contains('preview-mode')) setPreview(false);
    }
  });

  // 苹果风滚动渐现动效
  const io = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting) {
          entry.target.classList.add('in-view');
        }
      }
    },
    { threshold: 0.16 }
  );
  document.querySelectorAll('.reveal').forEach((el) => io.observe(el));
}

enhanceSlimefunHeadings();
bindUI();
init3D();
refreshServerStatus();
setInterval(refreshServerStatus, 45000);
