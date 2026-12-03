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
  const c1 = 1.25;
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
    this.onProgressChange = options.onProgressChange || (() => {});

    this.targetScroll = 0;
    this.smoothScroll = 0;
    this.previewMode = false;
    this.previewProgress = 1.0;

    this.mouseX = 0;
    this.mouseY = 0;
    this.smoothMouseX = 0;
    this.smoothMouseY = 0;

    // 预览模式自由轨道视角
    this.orbit = {
      yaw: 0.68,
      pitch: 0.36,
      distance: 26,
      target: new THREE.Vector3(0, 1.8, -1.5),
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
    this.renderer.toneMappingExposure = 1.12;
    this.renderer.shadowMap.enabled = true;
    this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  }

  _initScene() {
    this.scene = new THREE.Scene();
    // 苹果摄影棚级克制深灰黑渐变背景，突出色彩鲜活的空岛本身
    this.bgColors = [
      new THREE.Color('#070a0f'),
      new THREE.Color('#090d14'),
      new THREE.Color('#070f13'),
      new THREE.Color('#060c11'),
      new THREE.Color('#05080c'),
    ];
    this.currentBg = this.bgColors[0].clone();
    this.scene.background = this.currentBg;
    this.scene.fog = new THREE.FogExp2(this.currentBg.getHex(), 0.0105);

    this.camera = new THREE.PerspectiveCamera(
      window.innerWidth < 900 ? 48 : 37,
      window.innerWidth / window.innerHeight,
      0.1,
      240
    );

    const hemi = new THREE.HemisphereLight('#cfe4ff', '#162320', 0.92);
    this.scene.add(hemi);

    const sun = new THREE.DirectionalLight('#fff7e8', 1.9);
    sun.position.set(22, 36, 18);
    sun.castShadow = true;
    sun.shadow.mapSize.set(2048, 2048);
    sun.shadow.camera.near = 4;
    sun.shadow.camera.far = 96;
    const d = 25;
    sun.shadow.camera.left = -d;
    sun.shadow.camera.right = d;
    sun.shadow.camera.top = d;
    sun.shadow.camera.bottom = -d;
    sun.shadow.bias = -0.0005;
    this.scene.add(sun);

    const rim = new THREE.DirectionalLight('#4ade80', 0.42);
    rim.position.set(-22, 12, -22);
    this.scene.add(rim);

    this.slimeGlowLight = new THREE.PointLight('#34d399', 0.2, 36, 1.4);
    this.slimeGlowLight.position.set(0, 4.5, -5);
    this.scene.add(this.slimeGlowLight);
  }

  _initCameraPaths() {
    // 配合苹果风交替留白的运镜路线：
    // 0.00 Hero（左文右岛）→ 0.25 留白幕 1（右文左岛）→ 0.52 留白幕 2（左文右岛）→ 0.78 俯瞰工业群 → 1.00 终极圣殿全景
    this.camPosCurve = new THREE.CatmullRomCurve3([
      new THREE.Vector3(10.8, 5.2, 14.0),
      new THREE.Vector3(16.8, 7.6, 5.8),
      new THREE.Vector3(-16.2, 8.8, 12.6),
      new THREE.Vector3(-18.5, 14.2, -19.8),
      new THREE.Vector3(19.2, 9.6, 23.2),
    ]);

    this.camLookCurve = new THREE.CatmullRomCurve3([
      new THREE.Vector3(-2.6, 1.4, 0.2),
      new THREE.Vector3(4.2, 1.1, 0.4),
      new THREE.Vector3(-5.0, 1.8, -0.5),
      new THREE.Vector3(-0.5, 1.6, -10.5),
      new THREE.Vector3(0.0, 4.0, -0.8),
    ]);

    this.camLookCurveMobile = new THREE.CatmullRomCurve3([
      new THREE.Vector3(0.0, 1.0, 0.0),
      new THREE.Vector3(2.2, 1.0, 0.2),
      new THREE.Vector3(-3.5, 1.5, -0.5),
      new THREE.Vector3(0.0, 1.5, -10.0),
      new THREE.Vector3(0.0, 3.6, -1.0),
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
        revealAt: b.revealAt,
        state: 0,
      });
    }

    // 终局绿宝石信标光柱
    this.beaconGroup = new THREE.Group();
    this.beaconGroup.position.set(0, 3.5, 8);
    const innerBeamGeo = new THREE.CylinderGeometry(0.18, 0.24, 44, 12, 1, true);
    innerBeamGeo.translate(0, 22, 0);
    const outerBeamGeo = new THREE.CylinderGeometry(0.42, 0.56, 44, 12, 1, true);
    outerBeamGeo.translate(0, 22, 0);

    this.beaconInner = new THREE.Mesh(
      innerBeamGeo,
      new THREE.MeshBasicMaterial({
        color: '#d9f99d',
        transparent: true,
        opacity: 0.72,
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
        opacity: 0.3,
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
      color: '#e2eeff',
      transparent: true,
      opacity: 0.08,
      depthWrite: false,
    });
    const cloudSpecs = [
      [-34, 16, -32, 14, 1.3, 6],
      [28, 19, -38, 18, 1.5, 8],
      [-26, 14, 24, 12, 1.2, 5],
      [34, 15, 20, 15, 1.2, 7],
      [4, 23, -46, 20, 1.6, 8],
    ];
    for (const [cx, cy, cz, w, h, d] of cloudSpecs) {
      const mesh = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), cloudMat);
      mesh.position.set(cx, cy, cz);
      mesh.userData = { speed: 0.16 + Math.random() * 0.12 };
      this.scene.add(mesh);
      this.clouds.push(mesh);
    }

    const count = 130;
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
      color: '#4ade80',
      size: 0.17,
      transparent: true,
      opacity: 0.3,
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
      this.camera.fov = w < 900 ? 48 : 37;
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
        this.orbit.yaw -= dx * 0.0065;
        this.orbit.pitch = clamp(this.orbit.pitch + dy * 0.0055, -0.35, 1.25);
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
      this.orbit.distance = clamp(this.orbit.distance + e.deltaY * 0.016, 10, 46);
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
      this.previewProgress = this.smoothScroll;
      const offset = this.camera.position.clone().sub(this.orbit.target);
      this.orbit.distance = clamp(offset.length(), 12, 36);
      this.orbit.yaw = Math.atan2(offset.x, offset.z);
      this.orbit.pitch = clamp(Math.asin(offset.y / offset.length()), -0.18, 1.15);
    } else {
      this._onScroll();
    }
  }

  setPreviewProgress(p) {
    this.previewProgress = clamp(Number(p), 0, 1);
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
        b.obj.scale.setScalar(Math.max(0.001, easeOutBack(rawT)));
        b.obj.position.y = b.baseY - (1 - rawT) * 1.45;
        b.state = 1;
      }
    }

    const beamT = clamp((progress - 0.89) / 0.08, 0, 1);
    if (beamT > 0.01) {
      this.beaconGroup.visible = true;
      this.beaconGroup.scale.set(0.6 + beamT * 0.4, beamT, 0.6 + beamT * 0.4);
      this.beaconInner.material.opacity = 0.72 * beamT;
      this.beaconOuter.material.opacity = 0.3 * beamT;
    } else {
      this.beaconGroup.visible = false;
    }
  }

  _animate() {
    if (this.disposed) return;
    requestAnimationFrame(() => this._animate());

    const dt = Math.min(this.clock.getDelta(), 0.05);
    const elapsed = this.clock.elapsedTime;

    const desiredProgress = this.previewMode ? this.previewProgress : this.targetScroll;
    this.smoothScroll += (desiredProgress - this.smoothScroll) * (1 - Math.exp(-5.4 * dt));
    this.smoothMouseX += (this.mouseX - this.smoothMouseX) * (1 - Math.exp(-3.5 * dt));
    this.smoothMouseY += (this.mouseY - this.smoothMouseY) * (1 - Math.exp(-3.5 * dt));

    const p = this.smoothScroll;
    this._updateEvolution(p);
    this.onProgressChange(p);

    this.islandRoot.position.y = Math.sin(elapsed * 0.82) * 0.2;

    const scaled = p * (this.bgColors.length - 1);
    const idxA = Math.floor(scaled);
    const idxB = Math.min(this.bgColors.length - 1, idxA + 1);
    this.currentBg.lerpColors(this.bgColors[idxA], this.bgColors[idxB], scaled - idxA);
    this.scene.background = this.currentBg;
    this.scene.fog.color.copy(this.currentBg);

    this.slimeGlowLight.intensity = 0.25 + p * 1.4 + Math.sin(elapsed * 2.1) * 0.12;
    if (this.torchLight) {
      this.torchLight.intensity = 2.2 + Math.sin(elapsed * 11) * 0.16 + Math.cos(elapsed * 7.3) * 0.1;
    }
    if (this.beaconGroup.visible) {
      this.beaconOuter.rotation.y = elapsed * 0.55;
      this.beaconInner.rotation.y = -elapsed * 0.85;
    }

    for (const c of this.clouds) {
      c.position.x += c.userData.speed * dt;
      if (c.position.x > 52) c.position.x = -52;
    }
    if (this.motes) {
      const posAttr = this.motes.geometry.attributes.position;
      const arr = posAttr.array;
      for (let i = 1; i < arr.length; i += 3) {
        arr[i] += (0.26 + p * 0.42) * dt;
        if (arr[i] > 16) arr[i] = -5;
      }
      posAttr.needsUpdate = true;
      this.motes.rotation.y = elapsed * 0.03;
      this.moteMat.opacity = 0.2 + p * 0.45;
    }

    if (this.previewMode) {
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
      if (!isMobile) {
        desiredPos.x += this.smoothMouseX * 0.85;
        desiredPos.y -= this.smoothMouseY * 0.48;
      }
      this.camera.position.lerp(desiredPos, 1 - Math.exp(-6.8 * dt));
      this.camera.lookAt(desiredLook);
    }

    this.renderer.render(this.scene, this.camera);
  }
}
