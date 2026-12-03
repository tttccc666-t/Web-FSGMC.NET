import * as THREE from '../vendor/three/three.module.min.js';
import { createBlockMaterials } from './textures.js';
import { buildEvolutionBlocks } from './islandEvolution.js';

function parseBlockState(raw) {
  const clean = String(raw || '').replace(/^minecraft:/, '');
  const bracket = clean.indexOf('[');
  if (bracket === -1) return { name: clean, props: {} };
  const name = clean.slice(0, bracket);
  const props = {};
  const inner = clean.slice(bracket + 1, clean.lastIndexOf(']'));
  for (const part of inner.split(',')) {
    const [k, v] = part.split('=');
    if (k && v) props[k.trim()] = v.trim();
  }
  return { name, props };
}

function clamp(v, min, max) {
  return Math.max(min, Math.min(max, v));
}

function smootherstep(t) {
  const x = clamp(t, 0, 1);
  return x * x * x * (x * (x * 6 - 15) + 10);
}

function easeOutQuint(t) {
  const x = clamp(t, 0, 1);
  return 1 - Math.pow(1 - x, 5);
}

/**
 * 分段平滑关键帧插值（保证单调连续、无突变）
 */
function sampleKeyframes(keyframes, p) {
  const t = clamp(p, 0, 1);
  if (t <= keyframes[0].p) return keyframes[0];
  const last = keyframes[keyframes.length - 1];
  if (t >= last.p) return last;

  for (let i = 0; i < keyframes.length - 1; i++) {
    const a = keyframes[i];
    const b = keyframes[i + 1];
    if (t >= a.p && t <= b.p) {
      const u = smootherstep((t - a.p) / (b.p - a.p));
      const out = {};
      for (const k of Object.keys(a)) {
        out[k] = a[k] + (b[k] - a[k]) * u;
      }
      return out;
    }
  }
  return last;
}

export class SkyblockScene {
  constructor(canvas, starterData, options = {}) {
    this.canvas = canvas;
    this.starterData = starterData;
    this.onProgressChange = options.onProgressChange || (() => {});

    this.targetScroll = 0;
    this.smoothScroll = 0;
    this.scrollVel = 0;

    this.previewMode = false;
    this.previewProgress = 1.0;

    this.mouseX = 0;
    this.mouseY = 0;
    this.smoothMouseX = 0;
    this.smoothMouseY = 0;

    this.smoothShiftX = -0.19;
    this.smoothShiftY = 0;

    this.orbit = {
      yaw: 0.62,
      pitch: 0.32,
      distance: 26,
      target: new THREE.Vector3(0, 1.8, -1.2),
      dragging: false,
      lastX: 0,
      lastY: 0,
    };

    this.evolBlocks = [];
    this.clouds = [];
    this.torchLight = null;
    this.beaconGroup = null;
    this.motes = null;
    this.slimeGlowLight = null;
    this.clock = new THREE.Clock();
    this.disposed = false;

    this._initRenderer();
    this._initScene();
    this._initCameraRig();
    this._buildWorld();
    this._buildAtmosphere();
    this._bindEvents();
    this._animate();
  }

  _initRenderer() {
    this.renderer = new THREE.WebGLRenderer({
      canvas: this.canvas,
      antialias: true,
      alpha: false,
      powerPreference: 'high-performance',
    });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    this.renderer.setSize(window.innerWidth, window.innerHeight, false);
    this.renderer.outputColorSpace = THREE.SRGBColorSpace;
    this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
    this.renderer.toneMappingExposure = 1.14;
    this.renderer.shadowMap.enabled = true;
    this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  }

  _initScene() {
    this.scene = new THREE.Scene();
    this.bgColors = [
      new THREE.Color('#05070b'),
      new THREE.Color('#070b11'),
      new THREE.Color('#060d11'),
      new THREE.Color('#050a0e'),
      new THREE.Color('#040609'),
    ];
    this.currentBg = this.bgColors[0].clone();
    this.scene.background = this.currentBg;
    this.scene.fog = new THREE.FogExp2(this.currentBg.getHex(), 0.0095);

    this.camera = new THREE.PerspectiveCamera(
      window.innerWidth < 900 ? 46 : 35,
      window.innerWidth / window.innerHeight,
      0.1,
      260
    );

    const hemi = new THREE.HemisphereLight('#d8eaff', '#162420', 0.96);
    this.scene.add(hemi);

    const sun = new THREE.DirectionalLight('#fff8eb', 1.95);
    sun.position.set(24, 38, 20);
    sun.castShadow = true;
    sun.shadow.mapSize.set(2048, 2048);
    sun.shadow.camera.near = 4;
    sun.shadow.camera.far = 100;
    const d = 26;
    sun.shadow.camera.left = -d;
    sun.shadow.camera.right = d;
    sun.shadow.camera.top = d;
    sun.shadow.camera.bottom = -d;
    sun.shadow.bias = -0.0005;
    this.scene.add(sun);

    const rim = new THREE.DirectionalLight('#6ee7b7', 0.42);
    rim.position.set(-22, 14, -24);
    this.scene.add(rim);

    this.slimeGlowLight = new THREE.PointLight('#34d399', 0.25, 38, 1.4);
    this.slimeGlowLight.position.set(0, 4.5, -5);
    this.scene.add(this.slimeGlowLight);
  }

  _initCameraRig() {
    /**
     * 连续 360° 黄金螺旋球面运镜关键帧 + 视锥体光学移轴（shiftX）
     * 使用 camera.setViewOffset 平移构图中心，零广角透视畸变，精准避让左右交替的文字留白
     */
    this.cameraKeyframes = [
      // 01. 首屏 Hero：文字在左，初始空岛静浮于右侧黄金分割位
      { p: 0.00, yaw: 0.62, pitch: 0.30, radius: 17.6, tx: 0.0,  ty: 1.5, tz: 0.2,  shiftX: -0.19, shiftY: -0.01 },
      // 02. 核心特色：文字在右，镜头顺滑环绕至东侧，空岛移至左侧展示刷石机与麦田
      { p: 0.24, yaw: 1.72, pitch: 0.37, radius: 22.0, tx: 1.8,  ty: 1.2, tz: 0.0,  shiftX:  0.19, shiftY:  0.00 },
      // 03. 粘液生态：文字在左，镜头掠过北翼卫星反应堆，空岛移至右侧展示西翼粘液工坊
      { p: 0.48, yaw: 3.95, pitch: 0.42, radius: 26.5, tx: -1.8, ty: 1.6, tz: -4.2, shiftX: -0.19, shiftY:  0.01 },
      // 04. 三分钟启程：文字在右，高空俯掠能量连桥与双翼太阳能阵列，空岛位于左侧
      { p: 0.72, yaw: 5.38, pitch: 0.45, radius: 28.8, tx: -0.5, ty: 2.0, tz: -2.8, shiftX:  0.18, shiftY:  0.01 },
      // 05. 终景与页脚：完成 360° 螺旋回归正前偏右，居中仰望完整圣殿与绿宝石信标光柱
      { p: 0.92, yaw: 6.72, pitch: 0.28, radius: 30.5, tx: 0.0,  ty: 3.6, tz: -1.2, shiftX:  0.00, shiftY: -0.02 },
      { p: 1.00, yaw: 6.90, pitch: 0.26, radius: 31.5, tx: 0.0,  ty: 3.8, tz: -1.2, shiftX:  0.00, shiftY: -0.04 },
    ];

    this._tempTarget = new THREE.Vector3();
    this._tempCamPos = new THREE.Vector3();
  }

  _buildWorld() {
    this.materials = createBlockMaterials();
    this.geometries = {
      cube: new THREE.BoxGeometry(1, 1, 1),
      slab: new THREE.BoxGeometry(1, 0.5, 1),
      halfDepth: new THREE.BoxGeometry(0.5, 0.5, 1),
      chest: new THREE.BoxGeometry(0.875, 0.875, 0.875),
      latch: new THREE.BoxGeometry(0.125, 0.22, 0.08),
      signPost: new THREE.BoxGeometry(0.12, 0.65, 0.12),
      signBoard: new THREE.BoxGeometry(0.92, 0.46, 0.08),
      torchStick: new THREE.BoxGeometry(0.13, 0.56, 0.13),
      torchFlame: new THREE.BoxGeometry(0.15, 0.15, 0.15),
      plane: new THREE.PlaneGeometry(1.15, 1.0),
      lanternBody: new THREE.BoxGeometry(0.38, 0.44, 0.38),
      lanternCap: new THREE.BoxGeometry(0.28, 0.12, 0.28),
      solar: new THREE.BoxGeometry(0.96, 0.32, 0.96),
      cargoCore: new THREE.BoxGeometry(0.46, 0.46, 0.46),
      cargoBarX: new THREE.BoxGeometry(0.82, 0.14, 0.14),
      cargoBarZ: new THREE.BoxGeometry(0.14, 0.14, 0.82),
      water: new THREE.BoxGeometry(0.99, 0.86, 0.99),
    };

    this.islandRoot = new THREE.Group();
    this.scene.add(this.islandRoot);

    const starterBlocks = [];
    const palette = this.starterData?.palette || [];
    const rawBlocks = this.starterData?.blocks || [];

    for (const [x, y, z, pid] of rawBlocks) {
      starterBlocks.push({ x, y, z, state: palette[pid] || 'minecraft:stone', stage: 0, revealAt: 0 });
    }

    this.starterGroup = new THREE.Group();
    this.islandRoot.add(this.starterGroup);

    for (const b of starterBlocks) {
      const obj = this._createBlockObject(b.state, b.x, b.y, b.z, true);
      if (obj) this.starterGroup.add(obj);
    }

    const evolutionBlocks = buildEvolutionBlocks(starterBlocks);
    this.evolGroup = new THREE.Group();
    this.islandRoot.add(this.evolGroup);

    for (const b of evolutionBlocks) {
      const obj = this._createBlockObject(b.state, b.x, b.y, b.z, false);
      if (!obj) continue;
      obj.visible = false;
      obj.scale.setScalar(0.001);
      this.evolGroup.add(obj);
      this.evolBlocks.push({
        obj,
        baseY: obj.position.y,
        baseRotY: obj.rotation.y,
        fromBelow: b.y <= 0,
        revealAt: b.revealAt,
        state: 0,
      });
    }

    this.beaconGroup = new THREE.Group();
    this.beaconGroup.position.set(0, 3.5, 8);
    const innerBeamGeo = new THREE.CylinderGeometry(0.17, 0.23, 46, 12, 1, true);
    innerBeamGeo.translate(0, 23, 0);
    const outerBeamGeo = new THREE.CylinderGeometry(0.40, 0.54, 46, 12, 1, true);
    outerBeamGeo.translate(0, 23, 0);

    this.beaconInner = new THREE.Mesh(
      innerBeamGeo,
      new THREE.MeshBasicMaterial({
        color: '#ecfccb',
        transparent: true,
        opacity: 0.68,
        blending: THREE.AdditiveBlending,
        side: THREE.DoubleSide,
        depthWrite: false,
      })
    );
    this.beaconOuter = new THREE.Mesh(
      outerBeamGeo,
      new THREE.MeshBasicMaterial({
        color: '#10b981',
        transparent: true,
        opacity: 0.28,
        blending: THREE.AdditiveBlending,
        side: THREE.DoubleSide,
        depthWrite: false,
      })
    );
    this.beaconGroup.add(this.beaconInner, this.beaconOuter);
    this.beaconGroup.visible = false;
    this.islandRoot.add(this.beaconGroup);
  }

  _createBlockObject(rawState, x, y, z, isStarter) {
    const { name, props } = parseBlockState(rawState);
    const m = this.materials;
    const g = this.geometries;

    if (name === 'cobblestone_slab') {
      const mesh = new THREE.Mesh(g.slab, m.cobblestone);
      mesh.position.set(x, y + (props.type === 'top' ? 0.25 : -0.25), z);
      mesh.castShadow = mesh.receiveShadow = true;
      return mesh;
    }

    if (name === 'cobblestone_stairs') {
      const grp = new THREE.Group();
      const isTop = props.half === 'top';
      const base = new THREE.Mesh(g.slab, m.cobblestone);
      base.position.y = isTop ? 0.25 : -0.25;
      const step = new THREE.Mesh(g.halfDepth, m.cobblestone);
      step.position.set(0.25, isTop ? -0.25 : 0.25, 0);
      base.castShadow = step.castShadow = base.receiveShadow = step.receiveShadow = true;
      grp.add(base, step);
      const facingRot = { east: 0, north: Math.PI / 2, west: Math.PI, south: -Math.PI / 2 };
      grp.rotation.y = facingRot[props.facing] ?? 0;
      grp.position.set(x, y, z);
      return grp;
    }

    if (name === 'chest') {
      const grp = new THREE.Group();
      const body = new THREE.Mesh(g.chest, m.chest);
      body.position.y = -0.0625;
      body.castShadow = body.receiveShadow = true;
      const latch = new THREE.Mesh(
        g.latch,
        new THREE.MeshStandardMaterial({ color: '#eab308', metalness: 0.5, roughness: 0.3 })
      );
      latch.position.set(0, 0.08, 0.45);
      grp.add(body, latch);
      const rot = { south: 0, east: Math.PI / 2, north: Math.PI, west: -Math.PI / 2 };
      grp.rotation.y = rot[props.facing] ?? 0;
      grp.position.set(x, y, z);
      return grp;
    }

    if (name === 'oak_sign') {
      const grp = new THREE.Group();
      const post = new THREE.Mesh(g.signPost, m.oak_sign);
      post.position.y = -0.18;
      const board = new THREE.Mesh(g.signBoard, m.oak_sign);
      board.position.y = 0.22;
      post.castShadow = board.castShadow = true;
      grp.add(post, board);
      grp.rotation.y = -(Number(props.rotation || 0) * Math.PI) / 8;
      grp.position.set(x, y, z);
      return grp;
    }

    if (name === 'wall_torch') {
      const grp = new THREE.Group();
      const stick = new THREE.Mesh(g.torchStick, m.torch_stick);
      const flame = new THREE.Mesh(g.torchFlame, m.torch_flame);
      flame.position.y = 0.34;
      const holder = new THREE.Group();
      holder.add(stick, flame);
      holder.rotation.z = -0.36;
      holder.position.set(-0.24, -0.05, 0);
      grp.add(holder);
      const rot = { east: 0, north: Math.PI / 2, west: Math.PI, south: -Math.PI / 2 };
      grp.rotation.y = rot[props.facing] ?? 0;
      grp.position.set(x, y, z);

      if (isStarter && !this.torchLight) {
        this.torchLight = new THREE.PointLight('#ff9b42', 2.4, 9, 1.8);
        this.torchLight.position.set(x, y + 0.35, z);
        this.islandRoot.add(this.torchLight);
      }
      return grp;
    }

    if (name === 'cobweb' || name === 'wheat') {
      const grp = new THREE.Group();
      const mat = name === 'cobweb' ? m.cobweb : m.wheat;
      const p1 = new THREE.Mesh(g.plane, mat);
      p1.rotation.y = Math.PI / 4;
      const p2 = new THREE.Mesh(g.plane, mat);
      p2.rotation.y = -Math.PI / 4;
      grp.add(p1, p2);
      grp.position.set(x, y + (name === 'wheat' ? -0.04 : 0), z);
      return grp;
    }

    if (name === 'lantern') {
      const grp = new THREE.Group();
      const body = new THREE.Mesh(g.lanternBody, m.lantern_body);
      body.position.y = -0.22;
      const cap = new THREE.Mesh(g.lanternCap, m.lantern_iron);
      cap.position.y = 0.04;
      grp.add(body, cap);
      grp.position.set(x, y, z);
      return grp;
    }

    if (name === 'sf_solar') {
      const mesh = new THREE.Mesh(g.solar, m.sf_solar);
      mesh.position.set(x, y - 0.34, z);
      mesh.castShadow = mesh.receiveShadow = true;
      return mesh;
    }

    if (name === 'sf_cargo') {
      const grp = new THREE.Group();
      grp.add(
        new THREE.Mesh(g.cargoCore, m.sf_cargo),
        new THREE.Mesh(g.cargoBarX, m.lantern_iron),
        new THREE.Mesh(g.cargoBarZ, m.lantern_iron)
      );
      grp.position.set(x, y - 0.16, z);
      return grp;
    }

    if (name === 'water' || name === 'lava') {
      const mesh = new THREE.Mesh(g.water, name === 'water' ? m.water : m.lava);
      mesh.position.set(x, y - 0.07, z);
      return mesh;
    }

    const mat = m[name] || m.stone;
    const obj = new THREE.Mesh(g.cube, mat);
    obj.position.set(x, y, z);
    const isTransparent = name === 'lime_glass' || name === 'beacon';
    obj.castShadow = !isTransparent;
    obj.receiveShadow = true;
    return obj;
  }

  _buildAtmosphere() {
    const cloudMat = new THREE.MeshBasicMaterial({
      color: '#e8f1ff',
      transparent: true,
      opacity: 0.06,
      depthWrite: false,
    });
    const cloudSpecs = [
      [-36, 17, -34, 15, 1.2, 6],
      [30, 20, -40, 18, 1.4, 8],
      [-28, 14, 26, 12, 1.1, 5],
      [36, 15, 22, 15, 1.2, 7],
    ];
    for (const [cx, cy, cz, w, h, d] of cloudSpecs) {
      const mesh = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), cloudMat);
      mesh.position.set(cx, cy, cz);
      mesh.userData = { speed: 0.14 + Math.random() * 0.1 };
      this.scene.add(mesh);
      this.clouds.push(mesh);
    }

    const count = 110;
    const positions = new Float32Array(count * 3);
    for (let i = 0; i < count; i++) {
      const angle = Math.random() * Math.PI * 2;
      const radius = 3.5 + Math.random() * 17;
      positions[i * 3] = Math.cos(angle) * radius;
      positions[i * 3 + 1] = -5 + Math.random() * 20;
      positions[i * 3 + 2] = Math.sin(angle) * radius - 3;
    }
    const moteGeo = new THREE.BufferGeometry();
    moteGeo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
    this.moteMat = new THREE.PointsMaterial({
      color: '#6ee7b7',
      size: 0.15,
      transparent: true,
      opacity: 0.26,
      blending: THREE.AdditiveBlending,
      depthWrite: false,
    });
    this.motes = new THREE.Points(moteGeo, this.moteMat);
    this.scene.add(this.motes);
  }

  _bindEvents() {
    this._onResize = () => {
      const w = window.innerWidth;
      const h = window.innerHeight;
      this.camera.aspect = w / h;
      this.camera.fov = w < 900 ? 46 : 35;
      this.camera.updateProjectionMatrix();
      this.renderer.setSize(w, h, false);
    };

    this._onScroll = () => {
      if (this.previewMode) return;
      const maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
      this.targetScroll = clamp(window.scrollY / maxScroll, 0, 1);
    };

    this._onPointerMove = (e) => {
      if (this.previewMode && this.orbit.dragging) {
        const dx = e.clientX - this.orbit.lastX;
        const dy = e.clientY - this.orbit.lastY;
        this.orbit.lastX = e.clientX;
        this.orbit.lastY = e.clientY;
        this.orbit.yaw -= dx * 0.0062;
        this.orbit.pitch = clamp(this.orbit.pitch + dy * 0.0052, -0.32, 1.22);
        return;
      }
      this.mouseX = (e.clientX / window.innerWidth) * 2 - 1;
      this.mouseY = (e.clientY / window.innerHeight) * 2 - 1;
    };

    this._onPointerDown = (e) => {
      if (!this.previewMode || e.target !== this.canvas) return;
      this.orbit.dragging = true;
      this.orbit.lastX = e.clientX;
      this.orbit.lastY = e.clientY;
    };

    this._onPointerUp = () => {
      this.orbit.dragging = false;
    };

    this._onWheel = (e) => {
      if (!this.previewMode) return;
      e.preventDefault();
      this.orbit.distance = clamp(this.orbit.distance + e.deltaY * 0.016, 10, 48);
    };

    window.addEventListener('resize', this._onResize);
    window.addEventListener('scroll', this._onScroll, { passive: true });
    window.addEventListener('pointermove', this._onPointerMove);
    window.addEventListener('pointerdown', this._onPointerDown);
    window.addEventListener('pointerup', this._onPointerUp);
    this.canvas.addEventListener('wheel', this._onWheel, { passive: false });

    this._onScroll();
  }

  setPreviewMode(enabled) {
    this.previewMode = Boolean(enabled);
    if (this.previewMode) {
      this.previewProgress = this.smoothScroll > 0.15 ? this.smoothScroll : 1.0;
      const kf = sampleKeyframes(this.cameraKeyframes, this.smoothScroll);
      this.orbit.yaw = kf.yaw;
      this.orbit.pitch = kf.pitch;
      this.orbit.distance = clamp(kf.radius, 14, 34);
      this.orbit.target.set(kf.tx, kf.ty, kf.tz);
    } else {
      this._onScroll();
    }
  }

  setPreviewProgress(p) {
    this.previewProgress = clamp(Number(p), 0, 1);
  }

  _updateEvolution(progress) {
    const windowSpan = 0.085;
    for (let i = 0; i < this.evolBlocks.length; i++) {
      const b = this.evolBlocks[i];
      const rawT = (progress - b.revealAt) / windowSpan;

      if (rawT <= 0) {
        if (b.state !== 0) {
          b.obj.visible = false;
          b.state = 0;
        }
      } else if (rawT >= 1) {
        if (b.state !== 2) {
          b.obj.visible = true;
          b.obj.scale.setScalar(1);
          b.obj.position.y = b.baseY;
          b.obj.rotation.y = b.baseRotY;
          b.state = 2;
        }
      } else {
        b.obj.visible = true;
        // 丝滑五次缓出（克制物理阻尼感，告别卡通弹跳）
        const ease = easeOutQuint(rawT);
        b.obj.scale.setScalar(Math.max(0.001, ease));
        const travel = b.fromBelow ? -0.95 : 0.72;
        b.obj.position.y = b.baseY + (1 - ease) * travel;
        b.obj.rotation.y = b.baseRotY + (1 - ease) * 0.1;
        b.state = 1;
      }
    }

    const beamT = smootherstep((progress - 0.86) / 0.1);
    if (beamT > 0.005) {
      this.beaconGroup.visible = true;
      this.beaconGroup.scale.set(0.7 + beamT * 0.3, beamT, 0.7 + beamT * 0.3);
      this.beaconInner.material.opacity = 0.68 * beamT;
      this.beaconOuter.material.opacity = 0.28 * beamT;
    } else {
      this.beaconGroup.visible = false;
    }
  }

  _animate() {
    if (this.disposed) return;
    requestAnimationFrame(() => this._animate());

    const dt = Math.min(this.clock.getDelta(), 0.05);
    const elapsed = this.clock.elapsedTime;

    // 临界阻尼二阶弹簧（保证滚动起止速度连续丝滑，零顿挫）
    const desired = this.previewMode ? this.previewProgress : this.targetScroll;
    const omega = 6.8;
    const accel = omega * omega * (desired - this.smoothScroll) - 2 * omega * this.scrollVel;
    this.scrollVel += accel * dt;
    this.smoothScroll = clamp(this.smoothScroll + this.scrollVel * dt, 0, 1);

    this.smoothMouseX += (this.mouseX - this.smoothMouseX) * (1 - Math.exp(-2.8 * dt));
    this.smoothMouseY += (this.mouseY - this.smoothMouseY) * (1 - Math.exp(-2.8 * dt));

    const p = this.smoothScroll;
    this._updateEvolution(p);
    this.onProgressChange(p);

    // 柔和低频云端悬浮呼吸
    this.islandRoot.position.y = Math.sin(elapsed * 0.68) * 0.16;

    // 背景色彩渐进过渡
    const scaled = p * (this.bgColors.length - 1);
    const idxA = Math.floor(scaled);
    const idxB = Math.min(this.bgColors.length - 1, idxA + 1);
    this.currentBg.lerpColors(this.bgColors[idxA], this.bgColors[idxB], scaled - idxA);
    this.scene.background = this.currentBg;
    this.scene.fog.color.copy(this.currentBg);

    this.slimeGlowLight.intensity = 0.22 + p * 1.35 + Math.sin(elapsed * 1.8) * 0.1;
    if (this.torchLight) {
      this.torchLight.intensity = 2.2 + Math.sin(elapsed * 9.5) * 0.14 + Math.cos(elapsed * 6.2) * 0.08;
    }
    if (this.beaconGroup.visible) {
      this.beaconOuter.rotation.y = elapsed * 0.45;
      this.beaconInner.rotation.y = -elapsed * 0.7;
    }

    for (const c of this.clouds) {
      c.position.x += c.userData.speed * dt;
      if (c.position.x > 54) c.position.x = -54;
    }
    if (this.motes) {
      const posAttr = this.motes.geometry.attributes.position;
      const arr = posAttr.array;
      for (let i = 1; i < arr.length; i += 3) {
        arr[i] += (0.22 + p * 0.36) * dt;
        if (arr[i] > 16) arr[i] = -5;
      }
      posAttr.needsUpdate = true;
      this.motes.rotation.y = elapsed * 0.025;
      this.moteMat.opacity = 0.16 + p * 0.38;
    }

    const w = window.innerWidth;
    const h = window.innerHeight;
    const isMobile = w < 900;

    if (this.previewMode) {
      this.smoothShiftX += (0 - this.smoothShiftX) * (1 - Math.exp(-8 * dt));
      this.smoothShiftY += (0 - this.smoothShiftY) * (1 - Math.exp(-8 * dt));

      const r = this.orbit.distance;
      const cp = Math.cos(this.orbit.pitch);
      this._tempCamPos.set(
        this.orbit.target.x + r * Math.sin(this.orbit.yaw) * cp,
        this.orbit.target.y + r * Math.sin(this.orbit.pitch),
        this.orbit.target.z + r * Math.cos(this.orbit.yaw) * cp
      );
      this.camera.position.lerp(this._tempCamPos, 1 - Math.exp(-10 * dt));
      this.camera.lookAt(this.orbit.target);
    } else {
      const kf = sampleKeyframes(this.cameraKeyframes, p);
      const targetShiftX = isMobile ? 0 : kf.shiftX;
      const targetShiftY = isMobile ? 0.07 : kf.shiftY;

      this.smoothShiftX += (targetShiftX - this.smoothShiftX) * (1 - Math.exp(-6 * dt));
      this.smoothShiftY += (targetShiftY - this.smoothShiftY) * (1 - Math.exp(-6 * dt));

      const yaw = kf.yaw + (isMobile ? 0 : this.smoothMouseX * 0.038);
      const pitch = clamp(kf.pitch - (isMobile ? 0 : this.smoothMouseY * 0.024), 0.12, 0.85);
      const radius = isMobile ? kf.radius * 1.12 : kf.radius;
      const cp = Math.cos(pitch);

      this._tempTarget.set(kf.tx, kf.ty, kf.tz);
      this._tempCamPos.set(
        kf.tx + radius * Math.sin(yaw) * cp,
        kf.ty + radius * Math.sin(pitch),
        kf.tz + radius * Math.cos(yaw) * cp
      );

      this.camera.position.copy(this._tempCamPos);
      this.camera.lookAt(this._tempTarget);
    }

    if (Math.abs(this.smoothShiftX) > 0.001 || Math.abs(this.smoothShiftY) > 0.001) {
      this.camera.setViewOffset(w, h, this.smoothShiftX * w, this.smoothShiftY * h, w, h);
    } else {
      this.camera.clearViewOffset();
    }

    this.renderer.render(this.scene, this.camera);
  }
}
