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

/* ---------- 标题「粘液科技 / 粘液空岛」Apple 呼吸渐变自动增强 ---------- */
function enhanceBreathingHeadings() {
  document.querySelectorAll('h1, h2').forEach((heading) => {
    if (heading.querySelector('.sf-breath')) return;
    const html = heading.innerHTML;
    if (html.includes('粘液科技') || html.includes('粘液空岛')) {
      heading.innerHTML = html.replace(
        /(粘液科技|粘液空岛)/g,
        '<span class="sf-breath">$1</span>'
      );
    }
  });
}

/* ---------- Apple 风连续滚动视差与呼吸显隐 ---------- */
function setupScrollChoreography() {
  const panes = Array.from(document.querySelectorAll('[data-scroll-pane]'));
  if (!panes.length) return;

  const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (prefersReduced) return;

  let ticking = false;
  const update = () => {
    ticking = false;
    const vh = window.innerHeight || 1;

    for (let i = 0; i < panes.length; i++) {
      const el = panes[i];
      const isHero = el.dataset.scrollPane === 'hero';
      const rect = el.getBoundingClientRect();
      const center = rect.top + rect.height * 0.5;
      const norm = center / vh; // 0 = 顶边, 0.5 = 屏幕正中, 1 = 底边

      let opacity = 1;
      let y = 0;

      if (isHero) {
        if (norm < 0.34) {
          const t = Math.max(0, Math.min(1, (0.34 - norm) / 0.36));
          opacity = 1 - t;
          y = -t * 28;
        }
      } else {
        if (norm > 0.78) {
          const t = Math.max(0, Math.min(1, (norm - 0.78) / 0.28));
          opacity = 1 - t;
          y = t * 32;
        } else if (norm < 0.22) {
          const t = Math.max(0, Math.min(1, (0.22 - norm) / 0.26));
          opacity = 1 - t;
          y = -t * 24;
        }
      }

      el.style.opacity = opacity.toFixed(3);
      el.style.transform = `translate3d(0, ${y.toFixed(1)}px, 0)`;
    }
  };

  const requestUpdate = () => {
    if (!ticking) {
      ticking = true;
      requestAnimationFrame(update);
    }
  };

  window.addEventListener('scroll', requestUpdate, { passive: true });
  window.addEventListener('resize', requestUpdate);
  update();
}

/* ---------- 实时服务器状态轮询 ---------- */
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

    ['nav-status-dot', 'telemetry-dot'].forEach((id) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.classList.toggle('online', online);
      el.classList.toggle('offline', !online);
    });

    const navText = document.getElementById('nav-status-text');
    if (navText) navText.textContent = online ? `${playersOnline} 在线` : '维护中';

    const heroStatus = document.getElementById('hero-live-status');
    if (heroStatus) {
      heroStatus.textContent = online ? `${playersOnline}/${playersMax} 在线` : '检测中';
    }
    const heroVer = document.getElementById('hero-live-version');
    if (heroVer && data.version) heroVer.textContent = version;

    const statState = document.getElementById('stat-state');
    const statOnline = document.getElementById('stat-online');
    const statVersion = document.getElementById('stat-version');
    const statLatency = document.getElementById('stat-latency');
    const statMotd = document.getElementById('stat-motd');
    const sampleWrap = document.getElementById('stat-players-sample');

    if (statState) statState.textContent = online ? '在线' : '离线';
    if (statOnline) statOnline.textContent = online ? `${playersOnline} / ${playersMax}` : '—';
    if (statVersion) statVersion.textContent = version;
    if (statLatency) statLatency.textContent = online ? latency : '—';
    if (statMotd) statMotd.textContent = motd;

    if (sampleWrap) {
      const sample = data.players?.sample || [];
      sampleWrap.innerHTML = sample
        .map((p) => `<span class="player-tag">${p.name.replace(/[<>&"]/g, '')}</span>`)
        .join('');
    }
  } catch {
    // 静默降级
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

  sceneInstance = new SkyblockScene(canvas, starterData);
}

/* ---------- 交互绑定 ---------- */
function bindUI() {
  document.querySelectorAll('[data-copy]').forEach((el) => {
    el.addEventListener('click', () => {
      copyText(el.dataset.copy, el.dataset.copyLabel || '');
    });
  });

  const previewSlider = document.getElementById('preview-slider');
  const setPreview = (enabled) => {
    document.body.classList.toggle('preview-mode', enabled);
    if (sceneInstance) {
      sceneInstance.setPreviewMode(enabled);
      if (enabled && previewSlider) {
        previewSlider.value = String(Math.round(sceneInstance.previewProgress * 100));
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
}

enhanceBreathingHeadings();
setupScrollChoreography();
bindUI();
init3D();
refreshServerStatus();
setInterval(refreshServerStatus, 45000);
