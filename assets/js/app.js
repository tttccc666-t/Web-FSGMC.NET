let sceneInstance = null;
let toastTimer = null;

export function showToast(msg) {
  const el = document.getElementById('toast');
  if (!el) return;
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 2200);
}

async function copyText(text, label, triggerEl) {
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

    if (triggerEl && triggerEl.classList.contains('nav-copy')) {
      const orig = triggerEl.textContent;
      triggerEl.textContent = '已复制 ✓';
      triggerEl.classList.add('copied');
      setTimeout(() => {
        triggerEl.textContent = orig;
        triggerEl.classList.remove('copied');
      }, 1500);
    }
  } catch {
    showToast(`请手动复制：${text}`);
  }
}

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

/* ---------- 移动端汉堡抽屉导航 ---------- */
function setupMobileNav() {
  const burger = document.getElementById('nav-burger');
  const drawer = document.getElementById('mobile-drawer');
  if (!burger || !drawer) return;

  burger.addEventListener('click', () => {
    const open = drawer.hidden;
    drawer.hidden = !open;
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
}

/* ---------- 滚动渐入微动效 ---------- */
function setupRevealAnimations() {
  const els = document.querySelectorAll('.reveal-up');
  if (!els.length) return;
  if (!('IntersectionObserver' in window)) {
    els.forEach((el) => el.classList.add('is-visible'));
    return;
  }
  const io = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        }
      }
    },
    { threshold: 0.12 }
  );
  els.forEach((el) => io.observe(el));
}

/* ---------- 首页 Sticky 穿梭运镜剧场 ---------- */
async function initHomepageTheater() {
  const theater = document.getElementById('hero-theater');
  const canvas = document.getElementById('skyblock-canvas');
  if (!theater || !canvas) return;

  const ver = window.__ASSET_VER__ || '20261204v7';
  const { SkyblockScene } = await import(`./scene.js?v=${encodeURIComponent(ver)}`);

  let starterData = window.__FSGMC_ISLAND__ || null;
  if (!starterData) {
    try {
      const res = await fetch('/api/island.php');
      if (res.ok) starterData = await res.json();
    } catch {
      starterData = { palette: [], blocks: [] };
    }
  }

  const slides = Array.from(document.querySelectorAll('.hero-slide'));
  const tickBtns = Array.from(document.querySelectorAll('.prog-tick'));
  const ticks = Array.from(document.querySelectorAll('.prog-tick-fill'));

  // 点击底部幕次进度条直接平滑滚动定位至对应幕次
  tickBtns.forEach((btn, idx) => {
    btn.addEventListener('click', () => {
      const scrollable = Math.max(1, theater.offsetHeight - window.innerHeight);
      const targetP = slides.length > 1 ? (idx + 0.35) / slides.length : 0;
      window.scrollTo({
        top: theater.offsetTop + Math.min(1, targetP) * scrollable,
        behavior: 'smooth',
      });
    });
  });

  const updateSlides = (p) => {
    const n = slides.length;
    if (!n) return;

    for (let i = 0; i < n; i++) {
      const segStart = i / n;
      const segEnd = (i + 1) / n;
      const local = (p - segStart) / (segEnd - segStart);

      if (ticks[i]) {
        const fill = local <= 0 ? 0 : local >= 1 ? 100 : local * 100;
        ticks[i].style.width = `${fill.toFixed(1)}%`;
      }

      let alpha = 0;
      let y = 0;

      if (i === 0 && p < segEnd) {
        if (local <= 0.72) {
          alpha = 1;
          y = 0;
        } else {
          const outT = (local - 0.72) / 0.28;
          alpha = 1 - outT;
          y = -outT * 16;
        }
      } else if (i === n - 1 && p >= segStart) {
        if (local < 0.25) {
          const inT = local / 0.25;
          alpha = inT;
          y = (1 - inT) * 16;
        } else {
          alpha = 1;
          y = 0;
        }
      } else if (local > 0 && local < 1) {
        if (local < 0.24) {
          const inT = local / 0.24;
          alpha = inT;
          y = (1 - inT) * 16;
        } else if (local <= 0.76) {
          alpha = 1;
          y = 0;
        } else {
          const outT = (local - 0.76) / 0.24;
          alpha = 1 - outT;
          y = -outT * 16;
        }
      }

      alpha = Math.max(0, Math.min(1, alpha));
      slides[i].style.opacity = alpha.toFixed(3);
      slides[i].style.transform = `translate3d(0, ${y.toFixed(1)}px, 0)`;
      slides[i].classList.toggle('is-active', alpha > 0.55);
    }
  };

  sceneInstance = new SkyblockScene(canvas, starterData, {
    onProgressChange: (p) => updateSlides(p),
  });

  const onScroll = () => {
    if (document.body.classList.contains('preview-mode')) return;
    const rect = theater.getBoundingClientRect();
    const scrollable = Math.max(1, theater.offsetHeight - window.innerHeight);
    const p = Math.max(0, Math.min(1, -rect.top / scrollable));
    sceneInstance.setScrollProgress(p);
  };

  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);
  onScroll();

  const slider = document.getElementById('preview-slider');
  const setPreview = (enabled) => {
    document.body.classList.toggle('preview-mode', enabled);
    sceneInstance.setPreviewMode(enabled);
    if (enabled && slider) {
      slider.value = String(Math.round(sceneInstance.previewProgress * 100));
    }
  };

  document.querySelectorAll('[data-open-preview]').forEach((el) => {
    el.addEventListener('click', () => setPreview(true));
  });
  document.getElementById('exit-preview')?.addEventListener('click', () => setPreview(false));

  slider?.addEventListener('input', (e) => {
    sceneInstance.setPreviewProgress(Number(e.target.value) / 100);
  });

  window.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && document.body.classList.contains('preview-mode')) {
      setPreview(false);
    }
  });
}

async function refreshGlobalTelemetry() {
  try {
    const res = await fetch('/api/telemetry.php', { cache: 'no-store' });
    if (!res.ok) return;
    const d = await res.json();
    if (!d.ok) return;

    const online = Boolean(d.online);
    const pOn = d.players?.online ?? 0;
    const pMax = d.players?.max ?? 20;

    const dot = document.getElementById('nav-status-dot');
    const navTxt = document.getElementById('nav-status-text');
    if (dot) {
      dot.classList.toggle('online', online);
      dot.classList.toggle('offline', !online);
    }
    if (navTxt) {
      const tpsTxt = d.metrics?.tps_1m != null ? ` · ${d.metrics.tps_1m.toFixed(1)} TPS` : '';
      navTxt.textContent = online ? `${pOn} 在线${tpsTxt}` : '离线';
    }

    const setEl = (id, val) => {
      const el = document.getElementById(id);
      if (el) el.textContent = val;
    };

    setEl('pulse-online', online ? `${pOn} / ${pMax}` : '离线');
    setEl('pulse-tps', d.metrics?.tps_1m != null ? d.metrics.tps_1m.toFixed(2) : (online ? '20.0*' : '—'));
    setEl('pulse-mspt', d.metrics?.mspt != null ? `${d.metrics.mspt.toFixed(1)} ms` : (d.latency ? `${d.latency} ms` : '待接入'));
    setEl('pulse-dau', String(d.metrics?.dau ?? pOn));
  } catch {
    // 静默降级
  }
}

document.querySelectorAll('[data-copy]').forEach((el) => {
  el.addEventListener('click', () => {
    copyText(el.dataset.copy, el.dataset.copyLabel || '', el);
  });
});

enhanceBreathingHeadings();
setupMobileNav();
setupRevealAnimations();
initHomepageTheater();
refreshGlobalTelemetry();
setInterval(refreshGlobalTelemetry, 30000);
