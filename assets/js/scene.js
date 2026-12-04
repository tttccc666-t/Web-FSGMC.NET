import * as THREE from '../vendor/three/three.module.min.js';
import { createBlockMaterials } from './textures.js?v=20261204v8';
import { buildEvolutionBlocks } from './islandEvolution.js?v=20261204v8';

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

/**
 * 柔和起止缓冲曲线：首尾 12% 轻微缓入缓出，中段保持均匀线性推进，兼顾跟手度与电影起幅/落幅感
 */
function cinematicProgressCurve(p) {
  const x = clamp(p, 0, 1);
  return x * x * (3 - 2 * x) * 0.28 + x * 0.72;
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
    this.progressVel = 0;

    this.previewMode = false;
    this.previewProgress = 1.0;

    this.pointerX = 0;
    this.pointerY = 0;
    this.smoothPointerX = 0;
    this.smoothPointerY = 0;
    this.smoothOffsetY = -0.10;

    // 自由预览模式：带阻尼惯性的轨道控制器
    this.orbit = {
      targetYaw: 0.68,
      targetPitch: 0.36,
      targetDist: 26,
      yaw: 0.68,
      pitch: 0.36,
      dist: 26,
      target: new THREE.Vector3(0, 1.8, -1.0),
      dragging: false,
      lastX: 0,
      lastY: 0,
    };

    this.evolBlocks = [];
    this.torchLight = null;
    this.reactorLight = null;
    this.beaconGroup = null;
    this.skyUniforms = null;
    this.camInitialized = false;
    this.clock = new THREE.Clock();
    this.disposed = false;

    this._initRenderer();
    this._initScene();
    this._initCinemaCraneRig();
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
    this.scene.fog = new THREE.FogExp2(0x040507, 0.0115);

    this.baseFov = window.innerWidth < 900 ? 46 : 36;
    this.camera = new THREE.PerspectiveCamera(
      this.baseFov,
      window.innerWidth / window.innerHeight,
      0.1,
      300
    );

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

          vec3 zenith  = vec3(0.010, 0.013, 0.020);
          vec3 horizon = mix(
            vec3(0.028, 0.038, 0.056),
            vec3(0.022, 0.046, 0.044),
            uProgress
          );
          vec3 abyss   = vec3(0.012, 0.015, 0.022);

          vec3 col = dir.y >= 0.0
            ? mix(horizon, zenith, pow(clamp(dir.y, 0.0, 1.0), 0.48))
            : mix(horizon, abyss, pow(clamp(-dir.y, 0.0, 1.0), 0.55));

          gl_FragColor = vec4(col, 1.0);
        }
      `,
    });
    this.scene.add(new THREE.Mesh(skyGeo, skyMat));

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

  _initCinemaCraneRig() {
    /**
     * 一镜到底（One-Take）等弧长电影摇臂丝带轨迹：
     * - 采用向心样条（centripetal Catmull-Rom）彻底杜绝拐角过冲与回头甩镜
     * - 通过 getUtoTmapping(u) 严格保证全程空间移动速度均匀，且机位与注视焦点 100% 同步
     * - 沿逆时针连续丝滑巡礼：初始空岛特写 → 东翼刷石麦田低掠 → 东北能量桥纵深 → 北翼反应堆卫星岛 → 西翼水晶塔与粘液工坊前景视差 → 南殿信标升空 → 东南史诗落幅全景
     */
    const camWaypoints = [
      new THREE.Vector3(9.4,  4.5, 10.8),   // 00: 首屏饱满近景（橡树、火把、宝箱与告示牌）
      new THREE.Vector3(11.6, 3.6, 1.8),    // 01: 东翼低掠（贴近沸腾岩浆刷石机与金色小麦）
      new THREE.Vector3(8.2,  4.1, -9.8),   // 02: 东北穿廊（沿能量连桥侧翼推进）
      new THREE.Vector3(-4.2, 4.9, -19.5),  // 03: 北翼巡航（环绕悬浮核反应堆与双翼太阳能阵列）
      new THREE.Vector3(-13.8, 4.9, -4.2),  // 04: 西翼视差（从悬浮水晶塔内侧滑过，近观粘液多方块工坊）
      new THREE.Vector3(-8.8, 5.6, 12.6),   // 05: 南殿揭幕（掠过西南水晶塔，直击绿宝石信标光柱点燃）
      new THREE.Vector3(14.5, 8.4, 19.8),   // 06: 史诗落幅（升格拉出黄金等轴测全景，收纳整座云端帝国）
    ];

    const lookWaypoints = [
      new THREE.Vector3(0.0,  2.0, 0.3),
      new THREE.Vector3(2.4,  1.4, -0.5),
      new THREE.Vector3(-0.4, 1.8, -6.5),
      new THREE.Vector3(-0.4, 2.2, -12.5),
      new THREE.Vector3(-3.0, 2.0, -2.0),
      new THREE.Vector3(-0.2, 2.8, 2.8),
      new THREE.Vector3(0.0,  2.8, -1.2),
    ];

    this.camPosCurve = new THREE.CatmullRomCurve3(camWaypoints, false, 'centripetal', 0.5);
    this.camLookCurve = new THREE.CatmullRomCurve3(lookWaypoints, false, 'centripetal', 0.5);
    this.camPosCurve.arcLengthDivisions = 400;

    // 极克制的摇臂弯道微倾角（最大仅 ~2.3°，起止归零，自然赋予航空滑行呼吸感而不歪斜）
    this.rollProfile = [0.0, -0.032, -0.025, 0.035, 0.038, 0.022, 0.0];
    // 中段巡航微幅广角舒展，首尾收束凝聚主体
    this.fovProfile = [0.0, 2.2, 3.0, 3.5, 3.0, 2.0, 0.0];

    this._desiredPos = new THREE.Vector3();
    this._desiredLook = new THREE.Vector3();
    this._forward = new THREE.Vector3();
    this._upVec = new THREE.Vector3(0, 1, 0);
    this._lookMatrix = new THREE.Matrix4();
    this._targetQuat = new THREE.Quaternion();
  }

  _sampleProfile(arr, u) {
    const scaled = clamp(u, 0, 1) * (arr.length - 1);
    const i = Math.floor(scaled);
    const j = Math.min(arr.length - 1, i + 1);
    const f = scaled - i;
    const s = f * f * (3 - 2 * f);
    return arr[i] + (arr[j] - arr[i]) * s;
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
      this.baseFov = w < 900 ? 46 : 36;
      this.camera.aspect = w / h;
      this.camera.updateProjectionMatrix();
      this.renderer.setSize(w, h, false);
    };

    this._onPointerMove = (e) => {
      if (this.previewMode && this.orbit.dragging) {
        const dx = e.clientX - this.orbit.lastX;
        const dy = e.clientY - this.orbit.lastY;
        this.orbit.lastX = e.clientX;
        this.orbit.lastY = e.clientY;
        this.orbit.targetYaw -= dx * 0.0058;
        this.orbit.targetPitch = clamp(this.orbit.targetPitch + dy * 0.0048, -0.22, 1.18);
        return;
      }
      this.pointerX = (e.clientX / Math.max(1, window.innerWidth)) * 2 - 1;
      this.pointerY = (e.clientY / Math.max(1, window.innerHeight)) * 2 - 1;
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
      this.orbit.targetDist = clamp(this.orbit.targetDist + e.deltaY * 0.016, 10, 46);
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
      const offset = this.camera.position.clone().sub(this.orbit.target);
      const len = clamp(offset.length(), 13, 34);
      const yaw = Math.atan2(offset.x, offset.z);
      const pitch = clamp(Math.asin(clamp(offset.y / Math.max(0.1, offset.length()), -0.95, 0.95)), -0.15, 1.1);

      this.orbit.yaw = this.orbit.targetYaw = yaw;
      this.orbit.pitch = this.orbit.targetPitch = pitch;
      this.orbit.dist = this.orbit.targetDist = len;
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

    const beamT = clamp((progress - 0.82) / 0.1, 0, 1);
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

    // 二阶临界阻尼平滑弹簧：消除鼠标滚轮刻度跳变，同时保持零回弹、高跟手度
    const desired = this.previewMode ? this.previewProgress : this.targetProgress;
    const omega = 8.2;
    const accel = omega * omega * (desired - this.smoothProgress) - 2 * omega * this.progressVel;
    this.progressVel += accel * dt;
    this.smoothProgress = clamp(this.smoothProgress + this.progressVel * dt, 0, 1);

    this.smoothPointerX += (this.pointerX - this.smoothPointerX) * (1 - Math.exp(-3.2 * dt));
    this.smoothPointerY += (this.pointerY - this.smoothPointerY) * (1 - Math.exp(-3.2 * dt));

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
      this.reactorLight.intensity = clamp((p - 0.55) * 4.0, 0, 1.5);
    }

    // 静置时极细微的航拍悬停呼吸感（仅 0.08 格，温润自然）
    this.islandRoot.position.y = Math.sin(elapsed * 0.65) * 0.08;

    const w = window.innerWidth;
    const h = window.innerHeight;
    const isMobile = w < 900;

    if (this.previewMode) {
      // 自由预览模式：归零垂直移轴，启用丝滑阻尼轨道旋转与缩放
      this.smoothOffsetY += (0 - this.smoothOffsetY) * (1 - Math.exp(-8 * dt));
      const orbitDamp = 1 - Math.exp(-10 * dt);
      this.orbit.yaw += (this.orbit.targetYaw - this.orbit.yaw) * orbitDamp;
      this.orbit.pitch += (this.orbit.targetPitch - this.orbit.pitch) * orbitDamp;
      this.orbit.dist += (this.orbit.targetDist - this.orbit.dist) * orbitDamp;

      const cp = Math.cos(this.orbit.pitch);
      this._desiredPos.set(
        this.orbit.target.x + this.orbit.dist * Math.sin(this.orbit.yaw) * cp,
        this.orbit.target.y + this.orbit.dist * Math.sin(this.orbit.pitch),
        this.orbit.target.z + this.orbit.dist * Math.cos(this.orbit.yaw) * cp
      );

      this.camera.position.lerp(this._desiredPos, orbitDamp);
      this._lookMatrix.lookAt(this.camera.position, this.orbit.target, new THREE.Vector3(0, 1, 0));
      this._targetQuat.setFromRotationMatrix(this._lookMatrix);
      this.camera.quaternion.slerp(this._targetQuat, orbitDamp);
    } else {
      // 垂直移轴构图：仅垂直偏移 -9.5%（水平偏移恒为 0！），确保空岛稳坐中下方、上半屏标题永不被遮挡且竖直建筑线条不畸变
      const targetOffsetY = isMobile ? -0.07 : -0.095;
      this.smoothOffsetY += (targetOffsetY - this.smoothOffsetY) * (1 - Math.exp(-8 * dt));

      const u = cinematicProgressCurve(p);
      // 核心：使用等弧长参数映射 getUtoTmapping(u)，保证全程镜头速度均匀且机位与视线关键帧 100% 同步！
      const t = this.camPosCurve.getUtoTmapping(u);
      this.camPosCurve.getPoint(t, this._desiredPos);
      this.camLookCurve.getPoint(t, this._desiredLook);

      if (isMobile) {
        this._desiredPos.multiplyScalar(1.14);
      } else {
        // 极克制的光标微视差（不滚轮时轻微晃动鼠标也能感受立体景深）
        this._desiredPos.x += this.smoothPointerX * 0.35;
        this._desiredPos.y -= this.smoothPointerY * 0.22;
      }

      const roll = this._sampleProfile(this.rollProfile, u);
      const nextFov = this.baseFov + this._sampleProfile(this.fovProfile, u);
      if (Math.abs(this.camera.fov - nextFov) > 0.04) {
        this.camera.fov += (nextFov - this.camera.fov) * (1 - Math.exp(-8 * dt));
        this.camera.updateProjectionMatrix();
      }

      this._forward.subVectors(this._desiredLook, this._desiredPos).normalize();
      this._upVec.set(0, 1, 0).applyAxisAngle(this._forward, roll);
      this._lookMatrix.lookAt(this._desiredPos, this._desiredLook, this._upVec);
      this._targetQuat.setFromRotationMatrix(this._lookMatrix);

      if (!this.camInitialized) {
        this.camera.position.copy(this._desiredPos);
        this.camera.quaternion.copy(this._targetQuat);
        this.camInitialized = true;
      } else {
        // 三轴云台级四元数球面插值稳定（Quaternion Slerp），彻底根除一切甩头顿挫
        const gimbalSmooth = 1 - Math.exp(-12 * dt);
        this.camera.position.lerp(this._desiredPos, gimbalSmooth);
        this.camera.quaternion.slerp(this._targetQuat, gimbalSmooth);
      }
    }

    if (Math.abs(this.smoothOffsetY) > 0.001) {
      this.camera.setViewOffset(w, h, 0, this.smoothOffsetY * h, w, h);
    } else {
      this.camera.clearViewOffset();
    }

    this.renderer.render(this.scene, this.camera);
  }
}
