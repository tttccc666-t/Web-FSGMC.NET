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

function easeOutCubic(t) {
  const x = clamp(t, 0, 1);
  return 1 - Math.pow(1 - x, 3);
}

/**
 * 参考 Faraway24/MinecraftSchematicEditor 的体素明暗烘焙：
 * 为每个标准方块实例计算 6 面原版方向光强 + 24 顶点邻接角落环境光遮蔽（AO）！
 * 彻底消除平涂立方体的廉价塑料感。
 */
const FACE_SHADE = [
  0.72, // +X east
  0.72, // -X west
  1.00, // +Y up
  0.52, // -Y down
  0.84, // +Z south
  0.84, // -Z north
];

const AO_CURVE = [1.0, 0.82, 0.64, 0.46];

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

    // 预览模式自由旋转轨道
    this.orbit = {
      yaw: 0.72,
      pitch: 0.36,
      distance: 26,
      target: new THREE.Vector3(0, 1.2, -1.0),
      dragging: false,
      lastX: 0,
      lastY: 0,
    };

    this.evolBlocks = [];
    this.torchLight = null;
    this.beaconGroup = null;
    this.clock = new THREE.Clock();
    this.disposed = false;

    this._initRenderer();
    this._initScene();
    this._buildWorld();
    this._bindEvents();
    this._animate();
  }

  _initRenderer() {
    this.renderer = new THREE.WebGLRenderer({
      canvas: this.canvas,
      antialias: true,
      alpha: true,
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

    this.camera = new THREE.PerspectiveCamera(
      window.innerWidth < 900 ? 44 : 34,
      window.innerWidth / window.innerHeight,
      0.1,
      240
    );

    // 克制柔和的自然天光 + 暖阳投影（配合 Lambert + 烘焙 AO，呈现扎实建筑体块感）
    const ambient = new THREE.AmbientLight('#dce8f5', 0.62);
    this.scene.add(ambient);

    const sun = new THREE.DirectionalLight('#fff5e0', 1.15);
    sun.position.set(22, 36, 20);
    sun.castShadow = true;
    sun.shadow.mapSize.set(2048, 2048);
    sun.shadow.camera.near = 4;
    sun.shadow.camera.far = 96;
    const d = 25;
    sun.shadow.camera.left = -d;
    sun.shadow.camera.right = d;
    sun.shadow.camera.top = d;
    sun.shadow.camera.bottom = -d;
    sun.shadow.bias = -0.0006;
    this.scene.add(sun);

    const skyFill = new THREE.DirectionalLight('#93c5fd', 0.22);
    skyFill.position.set(-18, 12, -20);
    this.scene.add(skyFill);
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

    // 建立实心体素占用表，供 4 角顶点 AO 烘焙精确计算拐角阴影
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

    // 克制柔和的终局信标光束
    this.beaconGroup = new THREE.Group();
    this.beaconGroup.position.set(0, 3.5, 8);
    const beamGeo = new THREE.CylinderGeometry(0.2, 0.24, 38, 8, 1, true);
    beamGeo.translate(0, 19, 0);
    this.beaconBeam = new THREE.Mesh(
      beamGeo,
      new THREE.MeshBasicMaterial({
        color: '#a7f3d0',
        transparent: true,
        opacity: 0.36,
        side: THREE.DoubleSide,
        depthWrite: false,
      })
    );
    this.beaconGroup.add(this.beaconBeam);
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

    // 标准实心体素：烘焙 4 角环境光遮蔽（AO）与原版 6 面明暗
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
      this.camera.aspect = w / h;
      this.camera.fov = w < 900 ? 44 : 34;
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
      this.orbit.yaw = 0.65 + this.previewProgress * 0.55;
      this.orbit.pitch = 0.38;
      this.orbit.distance = 27;
      this.orbit.target.set(0, 1.5, -1.5);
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
        b.obj.position.y = b.baseY + (1 - ease) * (b.fromBelow ? -0.65 : 0.55);
        b.state = 1;
      }
    }

    const beamT = clamp((progress - 0.88) / 0.1, 0, 1);
    if (beamT > 0.01) {
      this.beaconGroup.visible = true;
      this.beaconGroup.scale.set(1, beamT, 1);
      this.beaconBeam.material.opacity = 0.36 * beamT;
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
    // 紧致跟手的阻尼响应（不拖泥带水、不橡皮筋晃动）
    this.smoothProgress += (desired - this.smoothProgress) * (1 - Math.exp(-10 * dt));

    const p = this.smoothProgress;
    this._updateEvolution(p);
    this.onProgressChange(p);

    if (this.torchLight) {
      this.torchLight.intensity = 1.55 + Math.sin(elapsed * 8.5) * 0.1;
    }

    if (this.previewMode) {
      const r = this.orbit.distance;
      const cp = Math.cos(this.orbit.pitch);
      this.camera.position.set(
        this.orbit.target.x + r * Math.sin(this.orbit.yaw) * cp,
        this.orbit.target.y + r * Math.sin(this.orbit.pitch),
        this.orbit.target.z + r * Math.cos(this.orbit.yaw) * cp
      );
      this.camera.lookAt(this.orbit.target);
    } else {
      /**
       * 沉稳克制的定轴运镜（零左右摇摆！）：
       * 空岛始终稳坐画面中下方，上方留出开阔纯净留白展示随滚动切换的文字。
       * 随着空岛规模扩大，镜头仅沿等轴测方向缓慢后拉升高、微幅偏转 42°。
       */
      const isMobile = window.innerWidth < 900;
      const yaw = 0.64 + p * 0.72; // 仅从 36° 沉稳滑移至 78°，绝不大幅乱晃
      const pitch = 0.32 + p * 0.12;
      const dist = (isMobile ? 20.5 : 16.8) + p * 15.5;
      const cp = Math.cos(pitch);

      // 视线焦点略高于空岛本身（y = 3.8 -> 5.0），自然将空岛构图在屏幕中下方，把上半屏干净留白让给文字
      const lookY = (isMobile ? 3.4 : 3.9) + p * 1.1;
      const lookZ = -p * 2.2;

      this.camera.position.set(
        Math.sin(yaw) * cp * dist,
        lookY + Math.sin(pitch) * dist,
        lookZ + Math.cos(yaw) * cp * dist
      );
      this.camera.lookAt(0, lookY, lookZ);
    }

    this.renderer.render(this.scene, this.camera);
  }
}
