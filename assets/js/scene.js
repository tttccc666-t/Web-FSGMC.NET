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

function easeOutBack(t) {
  const c1 = 1.35;
  const c3 = c1 + 1;
  return 1 + c3 * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2);
}

function clamp(v, min, max) {
  return Math.max(min, Math.min(max, v));
}

export class SkyblockScene {
  constructor(canvas, starterData, options = {}) {
    this.canvas = canvas;
    this.starterData = starterData;
    this.onStageChange = options.onStageChange || (() => {});

    this.targetScroll = 0;
    this.smoothScroll = 0;
    this.currentStage = 0;
    this.inspectMode = false;

    this.mouseX = 0;
    this.mouseY = 0;
    this.smoothMouseX = 0;
    this.smoothMouseY = 0;

    // 自由观赏模式球坐标
    this.orbit = {
      yaw: 0.72,
      pitch: 0.38,
      distance: 22,
      target: new THREE.Vector3(0, 1.5, -1),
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
    this._initCameraPaths();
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
    this.renderer.toneMappingExposure = 1.08;
    this.renderer.shadowMap.enabled = true;
    this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  }

  _initScene() {
    this.scene = new THREE.Scene();
    this.bgColors = [
      new THREE.Color('#09111c'), // 0: 起源暮空
      new THREE.Color('#0b1622'), // 1: 开荒晨雾
      new THREE.Color('#08171c'), // 2: 粘液青辉
      new THREE.Color('#071319'), // 3: 工业深空
      new THREE.Color('#050d14'), // 4: 穹顶极光
    ];
    this.currentBg = this.bgColors[0].clone();
    this.scene.background = this.currentBg;
    this.scene.fog = new THREE.FogExp2(this.currentBg.getHex(), 0.0115);

    this.camera = new THREE.PerspectiveCamera(
      window.innerWidth < 900 ? 48 : 39,
      window.innerWidth / window.innerHeight,
      0.1,
      220
    );

    // 灯光系统：自然日光 + 天空半球漫反射 + 粘液翡翠补光
    const hemi = new THREE.HemisphereLight('#b7dcff', '#1b2b27', 0.85);
    this.scene.add(hemi);

    const sun = new THREE.DirectionalLight('#fff3db', 1.85);
    sun.position.set(22, 34, 18);
    sun.castShadow = true;
    sun.shadow.mapSize.set(2048, 2048);
    sun.shadow.camera.near = 4;
    sun.shadow.camera.far = 90;
    const d = 24;
    sun.shadow.camera.left = -d;
    sun.shadow.camera.right = d;
    sun.shadow.camera.top = d;
    sun.shadow.camera.bottom = -d;
    sun.shadow.bias = -0.0005;
    this.scene.add(sun);

    const rim = new THREE.DirectionalLight('#4ade80', 0.45);
    rim.position.set(-20, 10, -22);
    this.scene.add(rim);

    this.slimeGlowLight = new THREE.PointLight('#34d399', 0.2, 34, 1.4);
    this.slimeGlowLight.position.set(0, 4, -5);
    this.scene.add(this.slimeGlowLight);
  }

  _initCameraPaths() {
    // 精心编排的五幕电影级运镜曲线（左留白给 Hero 文案，随滚动环绕俯仰展示空岛演化）
    this.camPosCurve = new THREE.CatmullRomCurve3([
      new THREE.Vector3(10.5, 5.4, 13.8),   // 0.00 Hero: 3/4 视角展示原始空岛
      new THREE.Vector3(16.2, 7.8, 7.2),    // 0.25 Stage 1: 东侧刷石机与麦田
      new THREE.Vector3(-15.5, 8.6, 12.2),  // 0.50 Stage 2: 西侧粘液科技工坊与太阳能
      new THREE.Vector3(-17.8, 13.8, -19.5),// 0.75 Stage 3: 高空俯瞰能量桥与反应堆卫星岛
      new THREE.Vector3(18.5, 9.8, 22.8),   // 1.00 Stage 4: 宏伟仰拍圣殿与绿宝石信标光柱
    ]);

    this.camLookCurve = new THREE.CatmullRomCurve3([
      new THREE.Vector3(-2.4, 1.5, 0.2),    // 0.00 让空岛优雅位于屏幕右侧，不压 Hero 标题
      new THREE.Vector3(2.4, 1.2, 0.4),     // 0.25 聚焦东翼农耕与刷石区
      new THREE.Vector3(-4.2, 1.8, -0.5),   // 0.50 聚焦西翼粘液工坊
      new THREE.Vector3(-0.5, 1.6, -10.5),  // 0.75 聚焦货运桥与核反应堆岛
      new THREE.Vector3(0.0, 4.2, -1.0),    // 1.00 居中宏景展现整座云端帝国与光柱
    ]);

    this.camLookCurveMobile = new THREE.CatmullRomCurve3([
      new THREE.Vector3(0.0, 1.2, 0.0),
      new THREE.Vector3(2.0, 1.0, 0.2),
      new THREE.Vector3(-3.5, 1.5, -0.5),
      new THREE.Vector3(0.0, 1.5, -10.0),
      new THREE.Vector3(0.0, 3.8, -1.0),
    ]);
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

    // 1. 构建初始空岛（来自 PHP 解析的 normalisland1.schem）
    const starterBlocks = [];
    const palette = this.starterData?.palette || [];
    const rawBlocks = this.starterData?.blocks || [];

    for (const [x, y, z, pid] of rawBlocks) {
      const state = palette[pid] || 'minecraft:stone';
      starterBlocks.push({ x, y, z, state, stage: 0, revealAt: 0 });
    }

    // 计算初始岛屿实心邻居表，优化性能
    this.starterGroup = new THREE.Group();
    this.islandRoot.add(this.starterGroup);

    for (const b of starterBlocks) {
      const obj = this._createBlockObject(b.state, b.x, b.y, b.z, true);
      if (obj) {
        this.starterGroup.add(obj);
      }
    }

    // 2. 构建四阶段演化建筑方块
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
        revealAt: b.revealAt,
        state: 0, // 0 hidden, 1 animating, 2 settled
      });
    }

    // 3. 终极阶段绿宝石信标光柱 (位于 0, 3.5, 8)
    this.beaconGroup = new THREE.Group();
    this.beaconGroup.position.set(0, 3.5, 8);
    const innerBeamGeo = new THREE.CylinderGeometry(0.18, 0.24, 42, 12, 1, true);
    innerBeamGeo.translate(0, 21, 0);
    const outerBeamGeo = new THREE.CylinderGeometry(0.42, 0.56, 42, 12, 1, true);
    outerBeamGeo.translate(0, 21, 0);

    const innerBeamMat = new THREE.MeshBasicMaterial({
      color: '#d9f99d',
      transparent: true,
      opacity: 0.72,
      blending: THREE.AdditiveBlending,
      side: THREE.DoubleSide,
      depthWrite: false,
    });
    const outerBeamMat = new THREE.MeshBasicMaterial({
      color: '#10b981',
      transparent: true,
      opacity: 0.32,
      blending: THREE.AdditiveBlending,
      side: THREE.DoubleSide,
      depthWrite: false,
    });
    this.beaconInner = new THREE.Mesh(innerBeamGeo, innerBeamMat);
    this.beaconOuter = new THREE.Mesh(outerBeamGeo, outerBeamMat);
    this.beaconGroup.add(this.beaconInner, this.beaconOuter);
    this.beaconGroup.visible = false;
    this.islandRoot.add(this.beaconGroup);
  }

  _createBlockObject(rawState, x, y, z, isStarter) {
    const { name, props } = parseBlockState(rawState);
    const m = this.materials;
    const g = this.geometries;

    let obj = null;

    if (name === 'cobblestone_slab') {
      const mesh = new THREE.Mesh(g.slab, m.cobblestone);
      const offsetY = props.type === 'top' ? 0.25 : -0.25;
      mesh.position.set(x, y + offsetY, z);
      mesh.castShadow = true;
      mesh.receiveShadow = true;
      return mesh;
    }

    if (name === 'cobblestone_stairs') {
      const grp = new THREE.Group();
      const isTop = props.half === 'top';
      const base = new THREE.Mesh(g.slab, m.cobblestone);
      base.position.y = isTop ? 0.25 : -0.25;
      const step = new THREE.Mesh(g.halfDepth, m.cobblestone);
      step.position.set(0.25, isTop ? -0.25 : 0.25, 0);
      base.castShadow = step.castShadow = true;
      base.receiveShadow = step.receiveShadow = true;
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
      body.castShadow = true;
      body.receiveShadow = true;
      const latch = new THREE.Mesh(g.latch, new THREE.MeshStandardMaterial({ color: '#eab308', metalness: 0.5, roughness: 0.3 }));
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
      const r = Number(props.rotation || 0);
      grp.rotation.y = -(r * Math.PI) / 8;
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
      mesh.castShadow = true;
      mesh.receiveShadow = true;
      return mesh;
    }

    if (name === 'sf_cargo') {
      const grp = new THREE.Group();
      const core = new THREE.Mesh(g.cargoCore, m.sf_cargo);
      const bx = new THREE.Mesh(g.cargoBarX, m.lantern_iron);
      const bz = new THREE.Mesh(g.cargoBarZ, m.lantern_iron);
      grp.add(core, bx, bz);
      grp.position.set(x, y - 0.16, z);
      return grp;
    }

    if (name === 'water' || name === 'lava') {
      const mesh = new THREE.Mesh(g.water, name === 'water' ? m.water : m.lava);
      mesh.position.set(x, y - 0.07, z);
      return mesh;
    }

    const mat = m[name] || m.stone;
    obj = new THREE.Mesh(g.cube, mat);
    obj.position.set(x, y, z);
    const isTransparent = name === 'lime_glass' || name === 'beacon';
    obj.castShadow = !isTransparent;
    obj.receiveShadow = true;
    return obj;
  }

  _buildAtmosphere() {
    // 1. 远景 Minecraft 像素白云
    const cloudMat = new THREE.MeshBasicMaterial({
      color: '#d8eeff',
      transparent: true,
      opacity: 0.1,
      depthWrite: false,
    });
    const cloudSpecs = [
      [-34, 16, -32, 14, 1.3, 6],
      [28, 19, -38, 18, 1.5, 8],
      [-26, 14, 24, 12, 1.2, 5],
      [34, 15, 20, 15, 1.2, 7],
      [4, 23, -46, 20, 1.6, 8],
      [-42, 12, -4, 13, 1.2, 6],
    ];
    for (const [cx, cy, cz, w, h, d] of cloudSpecs) {
      const mesh = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), cloudMat);
      mesh.position.set(cx, cy, cz);
      mesh.userData = { speed: 0.18 + Math.random() * 0.14, baseZ: cz };
      this.scene.add(mesh);
      this.clouds.push(mesh);
    }

    // 2. 粘液科技翡翠能量微粒（随空岛发展逐渐明亮活跃）
    const count = 160;
    const positions = new Float32Array(count * 3);
    const phases = new Float32Array(count);
    for (let i = 0; i < count; i++) {
      const angle = Math.random() * Math.PI * 2;
      const radius = 3.5 + Math.random() * 17;
      positions[i * 3] = Math.cos(angle) * radius;
      positions[i * 3 + 1] = -5 + Math.random() * 20;
      positions[i * 3 + 2] = Math.sin(angle) * radius - 3;
      phases[i] = Math.random() * Math.PI * 2;
    }
    const moteGeo = new THREE.BufferGeometry();
    moteGeo.setAttribute('position', new THREE.BufferAttribute(positions, 3));
    moteGeo.setAttribute('aPhase', new THREE.BufferAttribute(phases, 1));
    this.moteMat = new THREE.PointsMaterial({
      color: '#4ade80',
      size: 0.19,
      transparent: true,
      opacity: 0.38,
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
      this.camera.fov = w < 900 ? 48 : 39;
      this.camera.updateProjectionMatrix();
      this.renderer.setSize(w, h, false);
    };

    this._onScroll = () => {
      const maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
      this.targetScroll = clamp(window.scrollY / maxScroll, 0, 1);
    };

    this._onPointerMove = (e) => {
      if (this.inspectMode && this.orbit.dragging) {
        const dx = e.clientX - this.orbit.lastX;
        const dy = e.clientY - this.orbit.lastY;
        this.orbit.lastX = e.clientX;
        this.orbit.lastY = e.clientY;
        this.orbit.yaw -= dx * 0.0065;
        this.orbit.pitch = clamp(this.orbit.pitch + dy * 0.0055, -0.35, 1.25);
        return;
      }
      this.mouseX = (e.clientX / window.innerWidth) * 2 - 1;
      this.mouseY = (e.clientY / window.innerHeight) * 2 - 1;
    };

    this._onPointerDown = (e) => {
      if (!this.inspectMode) return;
      this.orbit.dragging = true;
      this.orbit.lastX = e.clientX;
      this.orbit.lastY = e.clientY;
    };

    this._onPointerUp = () => {
      this.orbit.dragging = false;
    };

    this._onWheel = (e) => {
      if (!this.inspectMode) return;
      e.preventDefault();
      this.orbit.distance = clamp(this.orbit.distance + e.deltaY * 0.015, 9, 44);
    };

    window.addEventListener('resize', this._onResize);
    window.addEventListener('scroll', this._onScroll, { passive: true });
    window.addEventListener('pointermove', this._onPointerMove);
    window.addEventListener('pointerdown', this._onPointerDown);
    window.addEventListener('pointerup', this._onPointerUp);
    this.canvas.addEventListener('wheel', this._onWheel, { passive: false });

    this._onScroll();
  }

  setInspectMode(enabled) {
    this.inspectMode = Boolean(enabled);
    if (this.inspectMode) {
      // 从当前相机位置无缝衔接自由轨道视角
      const offset = this.camera.position.clone().sub(this.orbit.target);
      this.orbit.distance = clamp(offset.length(), 11, 36);
      this.orbit.yaw = Math.atan2(offset.x, offset.z);
      this.orbit.pitch = clamp(Math.asin(offset.y / offset.length()), -0.2, 1.15);
    }
  }

  _updateEvolution(progress) {
    const windowSpan = 0.065;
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
          b.state = 2;
        }
      } else {
        b.obj.visible = true;
        const eased = easeOutBack(rawT);
        const s = Math.max(0.001, eased);
        b.obj.scale.setScalar(s);
        b.obj.position.y = b.baseY - (1 - rawT) * 1.45;
        b.state = 1;
      }
    }

    // 信标光柱在终局阶段优雅升起
    const beamT = clamp((progress - 0.89) / 0.08, 0, 1);
    if (beamT > 0.01) {
      this.beaconGroup.visible = true;
      this.beaconGroup.scale.set(0.6 + beamT * 0.4, beamT, 0.6 + beamT * 0.4);
      this.beaconInner.material.opacity = 0.72 * beamT;
      this.beaconOuter.material.opacity = 0.32 * beamT;
    } else {
      this.beaconGroup.visible = false;
    }
  }

  _animate() {
    if (this.disposed) return;
    requestAnimationFrame(() => this._animate());

    const dt = Math.min(this.clock.getDelta(), 0.05);
    const elapsed = this.clock.elapsedTime;

    // 帧率无关的顺滑阻尼插值
    const damp = 1 - Math.exp(-5.2 * dt);
    this.smoothScroll += (this.targetScroll - this.smoothScroll) * damp;
    this.smoothMouseX += (this.mouseX - this.smoothMouseX) * (1 - Math.exp(-3.5 * dt));
    this.smoothMouseY += (this.mouseY - this.smoothMouseY) * (1 - Math.exp(-3.5 * dt));

    const p = this.smoothScroll;

    // 1. 更新空岛演化进度
    this._updateEvolution(p);

    // 2. 轻微悬浮呼吸律动（让空岛拥有“漂浮云端”的生命感）
    this.islandRoot.position.y = Math.sin(elapsed * 0.85) * 0.22;

    // 3. 动态天空色调与氛围雾过渡
    const scaled = p * (this.bgColors.length - 1);
    const idxA = Math.floor(scaled);
    const idxB = Math.min(this.bgColors.length - 1, idxA + 1);
    const frac = scaled - idxA;
    this.currentBg.lerpColors(this.bgColors[idxA], this.bgColors[idxB], frac);
    this.scene.background = this.currentBg;
    this.scene.fog.color.copy(this.currentBg);

    // 4. 粘液翡翠环境光 & 火把微弱摇曳
    this.slimeGlowLight.intensity = 0.25 + p * 1.45 + Math.sin(elapsed * 2.2) * 0.14;
    if (this.torchLight) {
      this.torchLight.intensity = 2.2 + Math.sin(elapsed * 11) * 0.18 + Math.cos(elapsed * 7.3) * 0.12;
    }
    if (this.beaconGroup.visible) {
      this.beaconOuter.rotation.y = elapsed * 0.55;
      this.beaconInner.rotation.y = -elapsed * 0.85;
    }

    // 5. 白云缓慢漂浮 + 粘液能量微粒上升
    for (const c of this.clouds) {
      c.position.x += c.userData.speed * dt;
      if (c.position.x > 52) c.position.x = -52;
    }
    if (this.motes) {
      const posAttr = this.motes.geometry.attributes.position;
      const arr = posAttr.array;
      for (let i = 1; i < arr.length; i += 3) {
        arr[i] += (0.28 + p * 0.45) * dt;
        if (arr[i] > 16) arr[i] = -5;
      }
      posAttr.needsUpdate = true;
      this.motes.rotation.y = elapsed * 0.035;
      this.moteMat.opacity = 0.24 + p * 0.52;
    }

    // 6. 相机运镜或自由轨道模式
    if (this.inspectMode) {
      const r = this.orbit.distance;
      const cp = Math.cos(this.orbit.pitch);
      const desiredPos = new THREE.Vector3(
        this.orbit.target.x + r * Math.sin(this.orbit.yaw) * cp,
        this.orbit.target.y + r * Math.sin(this.orbit.pitch),
        this.orbit.target.z + r * Math.cos(this.orbit.yaw) * cp
      );
      this.camera.position.lerp(desiredPos, 1 - Math.exp(-10 * dt));
      this.camera.lookAt(this.orbit.target);
    } else {
      const isMobile = window.innerWidth < 900;
      const desiredPos = this.camPosCurve.getPoint(p);
      const desiredLook = (isMobile ? this.camLookCurveMobile : this.camLookCurve).getPoint(p);

      // 细腻鼠标视差（克制不晕眩）
      if (!isMobile) {
        desiredPos.x += this.smoothMouseX * 0.95;
        desiredPos.y -= this.smoothMouseY * 0.55;
      }
      this.camera.position.lerp(desiredPos, 1 - Math.exp(-7 * dt));
      this.camera.lookAt(desiredLook);
    }

    // 7. 阶段变更通知给 UI
    const stageIdx = p < 0.16 ? 0 : p < 0.38 ? 1 : p < 0.61 ? 2 : p < 0.83 ? 3 : 4;
    if (stageIdx !== this.currentStage) {
      this.currentStage = stageIdx;
      this.onStageChange(stageIdx, p);
    } else {
      this.onStageChange(stageIdx, p, true);
    }

    this.renderer.render(this.scene, this.camera);
  }
}
