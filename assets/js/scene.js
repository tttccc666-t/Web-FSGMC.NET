import * as THREE from '../vendor/three/three.module.min.js';
import { createBlockMaterials } from './textures.js?v=20261204v7';
import { buildEvolutionBlocks } from './islandEvolution.js?v=20261204v7';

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

function easeOutCubic(t) {
  const x = clamp(t, 0, 1);
  return 1 - Math.pow(1 - x, 3);
}

const FACE_SHADE = [
  0.70, // +X east
  0.70, // -X west
  1.00, // +Y up
  0.46, // -Y down
  0.84, // +Z south
  0.84, // -Z north
];

const AO_CURVE = [1.0, 0.80, 0.61, 0.42];

const NON_OCCLUDING = new Set([
  'cobweb', 'wheat', 'wall_torch', 'oak_sign', 'lantern',
  'sf_cargo', 'sf_solar', 'water', 'lava', 'lime_glass', 'beacon',
  'chest', 'cobblestone_slab', 'cobblestone_stairs',
]);

function makeAOBakedBoxGeometry(x, y, z, maxStage, solidMap) {
  const geo = new THREE.BoxGeometry(1, 1, 1);
  const pos = geo.attributes.position;
  const norm = geo.attributes.normal;
  const colors = new Float32Array(pos.count * 3);

  const isSolid = (nx, ny, nz) => {
    const st = solidMap.get(`${nx},${ny},${nz}`);
    return st !== undefined && st <= maxStage;
  };

  for (let i = 0; i < pos.count; i++) {
    const vx = pos.getX(i) > 0 ? 1 : -1;
    const vy = pos.getY(i) > 0 ? 1 : -1;
    const vz = pos.getZ(i) > 0 ? 1 : -1;

    const nx = Math.round(norm.getX(i));
    const ny = Math.round(norm.getY(i));
    const nz = Math.round(norm.getZ(i));

    let faceIdx = 2;
    let s1 = false, s2 = false, corner = false;

    if (nx !== 0) {
      faceIdx = nx > 0 ? 0 : 1;
      s1 = isSolid(x + nx, y + vy, z);
      s2 = isSolid(x + nx, y, z + vz);
      corner = isSolid(x + nx, y + vy, z + vz);
    } else if (ny !== 0) {
      faceIdx = ny > 0 ? 2 : 3;
      s1 = isSolid(x + vx, y + ny, z);
      s2 = isSolid(x, y + ny, z + vz);
      corner = isSolid(x + vx, y + ny, z + vz);
    } else {
      faceIdx = nz > 0 ? 4 : 5;
      s1 = isSolid(x + vx, y, z + nz);
      s2 = isSolid(x, y + vy, z + nz);
      corner = isSolid(x + vx, y + vy, z + nz);
    }

    const occ = (s1 && s2) ? 3 : ((s1 ? 1 : 0) + (s2 ? 1 : 0) + (corner ? 1 : 0));
    const shade = FACE_SHADE[faceIdx] * AO_CURVE[occ];

    colors[i * 3] = shade;
    colors[i * 3 + 1] = shade;
    colors[i * 3 + 2] = shade;
  }

  geo.setAttribute('color', new THREE.BufferAttribute(colors, 3));
  return geo;
}

export class SkyblockScene {
  constructor(canvas, starterData, options = {}) {
    this.canvas = canvas;
    this.starterData = starterData;
    this.onProgressChange = options.onProgressChange || (() => {});

    this.targetProgress = 0;
    this.smoothProgress = 0;
    this.previewMode = false;
    this.previewProgress = 1.0;

    this.orbit = {
      yaw: 0.72,
      pitch: 0.36,
      distance: 27,
      target: new THREE.Vector3(0, 1.5, -1.0),
      dragging: false,
      lastX: 0,
      lastY: 0,
    };

    this.evolBlocks = [];
    this.torchLight = null;
    this.reactorLight = null;
    this.beaconGroup = null;
    this.skyUniforms = null;
    this.clock = new THREE.Clock();
    this.disposed = false;

    this._initRenderer();
    this._initScene();
    this._initFlyThroughRig();
    this._buildWorld();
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
    this.renderer.toneMapping = THREE.NoToneMapping;
    this.renderer.shadowMap.enabled = true;
    this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  }

  _initScene() {
    this.scene = new THREE.Scene();
    // 深邃纯净黑曜石雾效，与页面 #040507 背景浑然一体
    this.scene.fog = new THREE.FogExp2(0x040507, 0.0115);

    this.baseFov = window.innerWidth < 900 ? 48 : 38;
    this.camera = new THREE.PerspectiveCamera(
      this.baseFov,
      window.innerWidth / window.innerHeight,
      0.1,
      300
    );

    /**
     * Apple 级纯粹暗房天幕 Shader：
     * 去除杂乱星点与浮尘粒子，使用极深邃的 OLED 黑曜石底色（#020305 ~ #070b10），
     * 仅在地平线后方保留一丝极克制的微弱轮廓背光，衬托前景空岛立体质感与纯白排版。
     */
    this.skyUniforms = {
      uProgress: { value: 0 },
    };

    const skyGeo = new THREE.SphereGeometry(180, 32, 20);
    const skyMat = new THREE.ShaderMaterial({
      side: THREE.BackSide,
      depthWrite: false,
      uniforms: this.skyUniforms,
      vertexShader: `
        varying vec3 vWorldPos;
        void main() {
          vWorldPos = position;
          gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
        }
      `,
      fragmentShader: `
        varying vec3 vWorldPos;
        uniform float uProgress;

        void main() {
          vec3 dir = normalize(vWorldPos);

          vec3 zenith  = vec3(0.010, 0.013, 0.020); // #030405 极深墨黑
          vec3 horizon = mix(
            vec3(0.028, 0.038, 0.056),              // 初始克制冷岩深灰黑
            vec3(0.022, 0.046, 0.044),              // 终局极微弱深翡翠暗调
            uProgress
          );
          vec3 abyss   = vec3(0.012, 0.015, 0.022); // #030406 与正文背景无缝衔接

          vec3 col = dir.y >= 0.0
            ? mix(horizon, zenith, pow(clamp(dir.y, 0.0, 1.0), 0.48))
            : mix(horizon, abyss, pow(clamp(-dir.y, 0.0, 1.0), 0.55));

          gl_FragColor = vec4(col, 1.0);
        }
      `,
    });
    this.scene.add(new THREE.Mesh(skyGeo, skyMat));

    // 摄影棚高反差布光：压低漫反射底光使暗部深邃干净，强化主光投影层次
    const ambient = new THREE.AmbientLight('#cfd9e6', 0.48);
    this.scene.add(ambient);

    const sun = new THREE.DirectionalLight('#fff5e4', 1.32);
    sun.position.set(22, 36, -24);
    sun.castShadow = true;
    sun.shadow.mapSize.set(2048, 2048);
    sun.shadow.camera.near = 4;
    sun.shadow.camera.far = 105;
    const d = 26;
    sun.shadow.camera.left = -d;
    sun.shadow.camera.right = d;
    sun.shadow.camera.top = d;
    sun.shadow.camera.bottom = -d;
    sun.shadow.bias = -0.0006;
    this.scene.add(sun);

    const rim = new THREE.DirectionalLight('#5eead4', 0.22);
    rim.position.set(-20, 8, 20);
    this.scene.add(rim);

    this.reactorLight = new THREE.PointLight('#10b981', 0.0, 18, 1.8);
    this.reactorLight.position.set(0, 3.0, -15);
    this.scene.add(this.reactorLight);
  }

  _initFlyThroughRig() {
    // 经 400 点碰撞检测零穿模的 FPV 电影穿梭运镜曲线
    this.camPosCurve = new THREE.CatmullRomCurve3(
      [
        new THREE.Vector3(11.5, 5.2, 13.0),   // 0.00 首屏凝视初始空岛
        new THREE.Vector3(10.8, 3.8, 5.5),    // 0.17 俯冲贴近东翼麦田与刷石机
        new THREE.Vector3(2.2,  2.4, 6.4),    // 0.32 低空贴草坪掠过初始木箱与告示牌
        new THREE.Vector3(-3.1, 2.2, 4.2),    // 0.46 切入西翼太阳能排前庭
        new THREE.Vector3(-3.1, 2.4, -8.6),   // 0.62 穿过橡树与粘液工坊峡谷，贴能量连桥疾驰
        new THREE.Vector3(6.4,  4.9, -17.2),  // 0.76 环绕悬浮核反应堆卫星岛拉升
        new THREE.Vector3(2.0,  6.4, -4.0),   // 0.88 正面穿越云端石英科技穹拱
        new THREE.Vector3(16.8, 8.6, 20.5),   // 1.00 掠过信标侧翼拉升至东南史诗全景
      ],
      false,
      'catmullrom',
      0.45
    );

    this.camLookCurve = new THREE.CatmullRomCurve3(
      [
        new THREE.Vector3(0.0,  2.9, 0.5),    // 0.00 初始空岛置于中下方，上方留白纯净展示文字
        new THREE.Vector3(5.5,  1.2, -1.2),   // 0.17 聚焦沸腾岩浆刷石机与农田
        new THREE.Vector3(-6.8, 2.2, -2.2),   // 0.32 望向组装中的粘液多方块工坊
        new THREE.Vector3(-7.2, 2.0, -1.5),   // 0.46 凝视发光电容与工坊顶棚
        new THREE.Vector3(0.0,  2.6, -15.2),  // 0.62 沿能量桥直指前方核反应堆塔
        new THREE.Vector3(-0.5, 2.5, -14.5),  // 0.76 俯视反应堆核心与双翼太阳能阵列
        new THREE.Vector3(0.0,  4.2, 8.0),    // 0.88 穿出穹拱瞬间锁定前方绿宝石信标台
        new THREE.Vector3(0.0,  3.8, -1.2),   // 1.00 全景居中仰望整座云端圣殿
      ],
      false,
      'catmullrom',
      0.45
    );

    this.rollKeyframes = [0.0, -0.06, 0.06, -0.05, 0.04, 0.07, -0.05, 0.0];
    this.fovBoostKeyframes = [0, 4, 5, 4, 7, 5, 7, 0];

    this._upVec = new THREE.Vector3(0, 1, 0);
    this._forward = new THREE.Vector3();
  }

  _sampleScalarCurve(arr, p) {
    const scaled = clamp(p, 0, 1) * (arr.length - 1);
    const i = Math.floor(scaled);
    const j = Math.min(arr.length - 1, i + 1);
    const f = scaled - i;
    const smooth = f * f * (3 - 2 * f);
    return arr[i] + (arr[j] - arr[i]) * smooth;
  }

  _buildWorld() {
    this.materials = createBlockMaterials();
    this.geometries = {
      slab: new THREE.BoxGeometry(1, 0.5, 1),
      halfDepth: new THREE.BoxGeometry(0.5, 0.5, 1),
      chest: new THREE.BoxGeometry(0.875, 0.875, 0.875),
      latch: new THREE.BoxGeometry(0.125, 0.22, 0.08),
      signPost: new THREE.BoxGeometry(0.12, 0.65, 0.12),
      signBoard: new THREE.BoxGeometry(0.92, 0.46, 0.08),
      torchStick: new THREE.BoxGeometry(0.13, 0.56, 0.13),
      torchFlame: new THREE.BoxGeometry(0.15, 0.15, 0.15),
      plane: new THREE.PlaneGeometry(1.12, 1.0),
      lanternBody: new THREE.BoxGeometry(0.36, 0.42, 0.36),
      lanternCap: new THREE.BoxGeometry(0.26, 0.1, 0.26),
      solar: new THREE.BoxGeometry(0.96, 0.32, 0.96),
      cargoCore: new THREE.BoxGeometry(0.44, 0.44, 0.44),
      cargoBarX: new THREE.BoxGeometry(0.82, 0.12, 0.12),
      cargoBarZ: new THREE.BoxGeometry(0.12, 0.12, 0.82),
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

    const evolutionBlocks = buildEvolutionBlocks(starterBlocks);
    const allBlocks = [...starterBlocks, ...evolutionBlocks];

    const solidMap = new Map();
    for (const b of allBlocks) {
      const { name } = parseBlockState(b.state);
      if (!NON_OCCLUDING.has(name)) {
        solidMap.set(`${b.x},${b.y},${b.z}`, b.stage);
      }
    }

    this.starterGroup = new THREE.Group();
    this.islandRoot.add(this.starterGroup);

    for (const b of starterBlocks) {
      const obj = this._createBlockObject(b.state, b.x, b.y, b.z, 0, solidMap, true);
      if (obj) this.starterGroup.add(obj);
    }

    this.evolGroup = new THREE.Group();
    this.islandRoot.add(this.evolGroup);

    for (const b of evolutionBlocks) {
      const obj = this._createBlockObject(b.state, b.x, b.y, b.z, b.stage, solidMap, false);
      if (!obj) continue;
      obj.visible = false;
      obj.scale.setScalar(0.001);
      this.evolGroup.add(obj);
      this.evolBlocks.push({
        obj,
        baseY: obj.position.y,
        fromBelow: b.y <= 0,
        revealAt: b.revealAt,
        state: 0,
      });
    }

    // 极简纯净的终局信标光束（去除繁杂光环，保持画面克制高级）
    this.beaconGroup = new THREE.Group();
    this.beaconGroup.position.set(0, 3.5, 8);

    const coreGeo = new THREE.CylinderGeometry(0.14, 0.18, 52, 10, 1, true);
    coreGeo.translate(0, 26, 0);
    const haloGeo = new THREE.CylinderGeometry(0.32, 0.42, 52, 12, 1, true);
    haloGeo.translate(0, 26, 0);

    this.beaconCore = new THREE.Mesh(
      coreGeo,
      new THREE.MeshBasicMaterial({
        color: '#d1fae5',
        transparent: true,
        opacity: 0.65,
        blending: THREE.AdditiveBlending,
        side: THREE.DoubleSide,
        depthWrite: false,
      })
    );
    this.beaconHalo = new THREE.Mesh(
      haloGeo,
      new THREE.MeshBasicMaterial({
        color: '#10b981',
        transparent: true,
        opacity: 0.2,
        blending: THREE.AdditiveBlending,
        side: THREE.DoubleSide,
        depthWrite: false,
      })
    );
    this.beaconGroup.add(this.beaconCore, this.beaconHalo);
    this.beaconGroup.visible = false;
    this.islandRoot.add(this.beaconGroup);
  }

  _createBlockObject(rawState, x, y, z, stage, solidMap, isStarter) {
    const { name, props } = parseBlockState(rawState);
    const m = this.materials;
    const g = this.geometries;

    if (name === 'cobblestone_slab') {
      const mesh = new THREE.Mesh(g.slab, new THREE.MeshLambertMaterial({ map: m.cobblestone.map }));
      mesh.position.set(x, y + (props.type === 'top' ? 0.25 : -0.25), z);
      mesh.castShadow = mesh.receiveShadow = true;
      return mesh;
    }

    if (name === 'cobblestone_stairs') {
      const grp = new THREE.Group();
      const isTop = props.half === 'top';
      const plainCobble = new THREE.MeshLambertMaterial({ map: m.cobblestone.map });
      const base = new THREE.Mesh(g.slab, plainCobble);
      base.position.y = isTop ? 0.25 : -0.25;
      const step = new THREE.Mesh(g.halfDepth, plainCobble);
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
      const latch = new THREE.Mesh(g.latch, new THREE.MeshLambertMaterial({ color: '#d4af37' }));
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
        this.torchLight = new THREE.PointLight('#ffb35c', 1.6, 8, 1.8);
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

    if (name === 'lime_glass' || name === 'beacon') {
      const mesh = new THREE.Mesh(new THREE.BoxGeometry(1, 1, 1), m[name]);
      mesh.position.set(x, y, z);
      return mesh;
    }

    const mat = m[name] || m.stone;
    const bakedGeo = makeAOBakedBoxGeometry(x, y, z, stage, solidMap);
    const obj = new THREE.Mesh(bakedGeo, mat);
    obj.position.set(x, y, z);
    obj.castShadow = true;
    obj.receiveShadow = true;
    return obj;
  }

  _bindEvents() {
    this._onResize = () => {
      const w = window.innerWidth;
      const h = window.innerHeight;
      this.baseFov = w < 900 ? 48 : 38;
      this.camera.aspect = w / h;
      this.camera.updateProjectionMatrix();
      this.renderer.setSize(w, h, false);
    };

    this._onPointerMove = (e) => {
      if (!this.previewMode || !this.orbit.dragging) return;
      const dx = e.clientX - this.orbit.lastX;
      const dy = e.clientY - this.orbit.lastY;
      this.orbit.lastX = e.clientX;
      this.orbit.lastY = e.clientY;
      this.orbit.yaw -= dx * 0.0062;
      this.orbit.pitch = clamp(this.orbit.pitch + dy * 0.0052, -0.25, 1.2);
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
      this.orbit.distance = clamp(this.orbit.distance + e.deltaY * 0.018, 10, 48);
    };

    window.addEventListener('resize', this._onResize);
    window.addEventListener('pointermove', this._onPointerMove);
    window.addEventListener('pointerdown', this._onPointerDown);
    window.addEventListener('pointerup', this._onPointerUp);
    this.canvas.addEventListener('wheel', this._onWheel, { passive: false });
  }

  setScrollProgress(p) {
    this.targetProgress = clamp(p, 0, 1);
  }

  setPreviewMode(enabled) {
    this.previewMode = Boolean(enabled);
    if (this.previewMode) {
      this.previewProgress = this.smoothProgress > 0.1 ? this.smoothProgress : 1.0;
      this.orbit.yaw = 0.72;
      this.orbit.pitch = 0.36;
      this.orbit.distance = 27;
      this.orbit.target.set(0, 1.5, -1.2);
      this.camera.up.set(0, 1, 0);
      this.camera.fov = this.baseFov;
      this.camera.updateProjectionMatrix();
    }
  }

  setPreviewProgress(p) {
    this.previewProgress = clamp(Number(p), 0, 1);
  }

  _updateEvolution(progress) {
    const windowSpan = 0.075;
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
        const ease = easeOutCubic(rawT);
        b.obj.scale.setScalar(Math.max(0.001, ease));
        b.obj.position.y = b.baseY + (1 - ease) * (b.fromBelow ? -0.8 : 0.65);
        b.state = 1;
      }
    }

    const beamT = clamp((progress - 0.85) / 0.1, 0, 1);
    if (beamT > 0.01) {
      this.beaconGroup.visible = true;
      this.beaconGroup.scale.set(0.8 + beamT * 0.2, beamT, 0.8 + beamT * 0.2);
      this.beaconCore.material.opacity = 0.65 * beamT;
      this.beaconHalo.material.opacity = 0.2 * beamT;
    } else {
      this.beaconGroup.visible = false;
    }
  }

  _animate() {
    if (this.disposed) return;
    requestAnimationFrame(() => this._animate());

    const dt = Math.min(this.clock.getDelta(), 0.05);
    const elapsed = this.clock.elapsedTime;

    const desired = this.previewMode ? this.previewProgress : this.targetProgress;
    const prevP = this.smoothProgress;
    this.smoothProgress += (desired - this.smoothProgress) * (1 - Math.exp(-7.5 * dt));
    const speed = Math.abs(this.smoothProgress - prevP) / Math.max(dt, 0.001);

    const p = this.smoothProgress;
    this._updateEvolution(p);
    this.onProgressChange(p);

    if (this.skyUniforms) {
      this.skyUniforms.uProgress.value = p;
    }

    if (this.torchLight) {
      this.torchLight.intensity = 1.55 + Math.sin(elapsed * 8.0) * 0.1;
    }
    if (this.reactorLight) {
      this.reactorLight.intensity = clamp((p - 0.6) * 4.0, 0, 1.5);
    }

    if (this.previewMode) {
      const r = this.orbit.distance;
      const cp = Math.cos(this.orbit.pitch);
      this.camera.up.set(0, 1, 0);
      this.camera.position.set(
        this.orbit.target.x + r * Math.sin(this.orbit.yaw) * cp,
        this.orbit.target.y + r * Math.sin(this.orbit.pitch),
        this.orbit.target.z + r * Math.cos(this.orbit.yaw) * cp
      );
      this.camera.lookAt(this.orbit.target);
    } else {
      const pos = this.camPosCurve.getPoint(p);
      const look = this.camLookCurve.getPoint(p);

      if (window.innerWidth < 900) {
        pos.multiplyScalar(1.12);
      }

      const roll = this._sampleScalarCurve(this.rollKeyframes, p);
      const fovBoost = this._sampleScalarCurve(this.fovBoostKeyframes, p) + clamp(speed * 8, 0, 4);
      const nextFov = this.baseFov + fovBoost;
      if (Math.abs(this.camera.fov - nextFov) > 0.05) {
        this.camera.fov += (nextFov - this.camera.fov) * (1 - Math.exp(-8 * dt));
        this.camera.updateProjectionMatrix();
      }

      this.camera.position.copy(pos);
      this._forward.subVectors(look, pos).normalize();
      this._upVec.set(0, 1, 0).applyAxisAngle(this._forward, roll);
      this.camera.up.copy(this._upVec);
      this.camera.lookAt(look);
    }

    this.renderer.render(this.scene, this.camera);
  }
}
