import * as THREE from '../vendor/three/three.module.min.js';

/**
 * 纯哑光（Matte Lambertian）16x16 原版风像素纹理生成器
 * 彻底移除金属高光反射（告别塑料积木感），配合 scene.js 的 4 角顶点环境光遮蔽（AO）与朝向明暗烘焙，
 * 还原纯正厚重的 Minecraft 方块体积感。
 */

function mulberry32(seed) {
  let a = seed >>> 0;
  return function () {
    a |= 0;
    a = (a + 0x6d2b79f5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

function makePixelTexture(seed, painter, size = 16) {
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext('2d');
  const rng = mulberry32(seed);
  painter(ctx, size, rng);

  const tex = new THREE.CanvasTexture(canvas);
  tex.magFilter = THREE.NearestFilter;
  tex.minFilter = THREE.NearestFilter;
  tex.generateMipmaps = false;
  tex.colorSpace = THREE.SRGBColorSpace;
  tex.needsUpdate = true;
  return tex;
}

function fillNoise(ctx, size, rng, palette) {
  for (let y = 0; y < size; y++) {
    for (let x = 0; x < size; x++) {
      ctx.fillStyle = palette[Math.floor(rng() * palette.length)];
      ctx.fillRect(x, y, 1, 1);
    }
  }
}

export function createBlockMaterials() {
  const tex = {};

  // 温润原版色调（沉稳低饱和自然色系）
  tex.grass_top = makePixelTexture(201, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#5d9b42', '#65a649', '#548e3b', '#6cb04f', '#59953f']);
  });

  tex.dirt = makePixelTexture(202, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#79553a', '#704d34', '#835d41', '#67462e', '#7d583d']);
    for (let i = 0; i < 12; i++) {
      ctx.fillStyle = rng() > 0.5 ? '#573a25' : '#946c4d';
      ctx.fillRect(Math.floor(rng() * s), Math.floor(rng() * s), 1, 1);
    }
  });

  tex.grass_side = makePixelTexture(203, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#79553a', '#704d34', '#835d41', '#67462e']);
    const greens = ['#5d9b42', '#65a649', '#548e3b', '#6cb04f'];
    for (let x = 0; x < s; x++) {
      const drop = 2 + Math.floor(rng() * 3) + (x % 4 === 0 ? 1 : 0);
      for (let y = 0; y < drop; y++) {
        ctx.fillStyle = greens[Math.floor(rng() * greens.length)];
        ctx.fillRect(x, y, 1, 1);
      }
      ctx.fillStyle = '#43732c';
      ctx.fillRect(x, drop, 1, 1);
    }
  });

  tex.stone = makePixelTexture(204, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#7a7d80', '#828588', '#717477', '#898c8f', '#6b6e71']);
    for (let i = 0; i < 12; i++) {
      ctx.fillStyle = '#5e6164';
      ctx.fillRect(Math.floor(rng() * (s - 2)), Math.floor(rng() * s), 2, 1);
    }
  });

  tex.cobblestone = makePixelTexture(205, (ctx, s, rng) => {
    ctx.fillStyle = '#4c4f52';
    ctx.fillRect(0, 0, s, s);
    const stones = [
      [1, 1, 6, 4], [8, 1, 7, 5], [1, 6, 5, 4], [7, 7, 4, 4],
      [12, 7, 3, 4], [1, 11, 7, 4], [9, 12, 6, 3],
    ];
    const shades = ['#7d8084', '#707377', '#8a8d91', '#66696d'];
    for (const [bx, by, bw, bh] of stones) {
      ctx.fillStyle = shades[Math.floor(rng() * shades.length)];
      ctx.fillRect(bx, by, bw, bh);
      ctx.fillStyle = '#96999d';
      ctx.fillRect(bx, by, bw, 1);
      ctx.fillStyle = '#585b5f';
      ctx.fillRect(bx, by + bh - 1, bw, 1);
    }
  });

  tex.sand = makePixelTexture(206, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#dbd0a1', '#d3c796', '#e2d7a9', '#cabd8c']);
  });

  tex.bedrock = makePixelTexture(207, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#323437', '#43464a', '#232528', '#54585d']);
  });

  tex.oak_log_side = makePixelTexture(208, (ctx, s, rng) => {
    const cols = ['#675032', '#584227', '#725939', '#4c3820'];
    for (let x = 0; x < s; x++) {
      const base = cols[x % cols.length];
      for (let y = 0; y < s; y++) {
        ctx.fillStyle = rng() > 0.72 ? cols[Math.floor(rng() * cols.length)] : base;
        ctx.fillRect(x, y, 1, 1);
      }
    }
  });

  tex.oak_log_top = makePixelTexture(209, (ctx, s) => {
    ctx.fillStyle = '#584227';
    ctx.fillRect(0, 0, s, s);
    const rings = ['#af8e5b', '#9a7a4a', '#ba9965', '#87683c', '#b2915e', '#7a5d35'];
    for (let r = 1; r <= 6; r++) {
      ctx.fillStyle = rings[r - 1];
      ctx.fillRect(r, r, s - r * 2, s - r * 2);
    }
  });

  tex.oak_leaves = makePixelTexture(210, (ctx, s, rng) => {
    const greens = ['#3f782b', '#4b8c34', '#346622', '#55993c', '#44812f'];
    for (let y = 0; y < s; y++) {
      for (let x = 0; x < s; x++) {
        const edge = x === 0 || y === 0 || x === s - 1 || y === s - 1;
        if (rng() < (edge ? 0.22 : 0.12)) continue;
        ctx.fillStyle = greens[Math.floor(rng() * greens.length)];
        ctx.fillRect(x, y, 1, 1);
      }
    }
  });

  tex.oak_planks = makePixelTexture(211, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#ab8752', '#a17e4a', '#b4905a', '#977543']);
    ctx.fillStyle = '#785b33';
    for (let y = 0; y < s; y += 4) ctx.fillRect(0, y, s, 1);
    ctx.fillRect(5, 0, 1, 4);
    ctx.fillRect(11, 4, 1, 4);
    ctx.fillRect(3, 8, 1, 4);
    ctx.fillRect(12, 12, 1, 4);
  });

  tex.chest_side = makePixelTexture(212, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#9e6f31', '#93662b', '#a87838']);
    ctx.fillStyle = '#4a3215';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    ctx.fillRect(0, 5, s, 1);
  });

  tex.chest_front = makePixelTexture(213, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#9e6f31', '#93662b', '#a87838']);
    ctx.fillStyle = '#4a3215';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    ctx.fillRect(0, 5, s, 1);
    ctx.fillStyle = '#dfb954';
    ctx.fillRect(7, 4, 2, 4);
  });

  tex.cobweb = makePixelTexture(214, (ctx, s) => {
    ctx.clearRect(0, 0, s, s);
    ctx.fillStyle = 'rgba(232, 238, 244, 0.85)';
    for (let i = 0; i < s; i++) {
      ctx.fillRect(i, i, 1, 1);
      ctx.fillRect(s - 1 - i, i, 1, 1);
    }
  });

  tex.farmland_top = makePixelTexture(215, (ctx, s, rng) => {
    for (let y = 0; y < s; y++) {
      const dark = y % 3 === 0;
      for (let x = 0; x < s; x++) {
        ctx.fillStyle = dark ? '#3e2615' : (rng() > 0.5 ? '#5e3c24' : '#53351f');
        ctx.fillRect(x, y, 1, 1);
      }
    }
  });

  tex.wheat = makePixelTexture(216, (ctx, s, rng) => {
    ctx.clearRect(0, 0, s, s);
    for (const cx of [2, 5, 8, 11, 13]) {
      const h = 10 + Math.floor(rng() * 5);
      for (let y = s - 1; y >= s - h; y--) {
        const isHead = y < s - h + 4;
        ctx.fillStyle = isHead ? '#e0ab26' : '#859e3c';
        ctx.fillRect(cx, y, 1, 1);
      }
    }
  });

  tex.water = makePixelTexture(217, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#2b6cb0', '#3176be', '#26619e']);
  });

  tex.lava = makePixelTexture(218, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#dd5b16', '#ea6b1f', '#c94912', '#f3922b']);
  });

  tex.crafting_top = makePixelTexture(219, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#ab8752', '#a17e4a']);
    ctx.fillStyle = '#573d1e';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    ctx.fillRect(5, 1, 1, s - 2);
    ctx.fillRect(10, 1, 1, s - 2);
    ctx.fillRect(1, 5, s - 2, 1);
    ctx.fillRect(1, 10, s - 2, 1);
  });

  tex.crafting_side = makePixelTexture(220, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#967240', '#a27d49']);
    ctx.fillStyle = '#4a3217';
    ctx.fillRect(0, 0, s, 2);
    ctx.fillStyle = '#b8c2cc';
    ctx.fillRect(3, 5, 3, 5);
    ctx.fillRect(10, 4, 2, 6);
  });

  tex.furnace_front = makePixelTexture(221, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#787b7f', '#6e7175']);
    ctx.fillStyle = '#3c3f42';
    ctx.fillRect(3, 2, 10, 4);
    ctx.fillRect(3, 9, 10, 5);
    ctx.fillStyle = '#eb6b22';
    ctx.fillRect(4, 11, 8, 3);
  });

  tex.stone_bricks = makePixelTexture(222, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#7d8084', '#75787c', '#86898d']);
    ctx.fillStyle = '#515458';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, 8, s, 1);
    ctx.fillRect(7, 0, 1, 8);
    ctx.fillRect(15, 0, 1, 8);
    ctx.fillRect(3, 8, 1, 8);
    ctx.fillRect(11, 8, 1, 8);
  });

  tex.deepslate_bricks = makePixelTexture(223, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#3a3e44', '#33373d', '#43484f']);
    ctx.fillStyle = '#202327';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, 8, s, 1);
    ctx.fillRect(7, 0, 1, 8);
    ctx.fillRect(15, 0, 1, 8);
    ctx.fillRect(3, 8, 1, 8);
    ctx.fillRect(11, 8, 1, 8);
  });

  tex.smooth_stone = makePixelTexture(224, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#999ca0', '#a1a4a8', '#909397']);
    ctx.fillStyle = '#75787c';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
  });

  tex.quartz_block = makePixelTexture(225, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#e6e2da', '#dfdbd2', '#ede9e2']);
    ctx.fillStyle = '#cbc6bc';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
  });

  tex.iron_block = makePixelTexture(226, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#d0d4d8', '#c7cbcf', '#d9dde1']);
    ctx.fillStyle = '#9aa0a6';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
  });

  tex.emerald_block = makePixelTexture(227, (ctx, s) => {
    ctx.fillStyle = '#1f9d6b';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#157a52';
    ctx.fillRect(0, 0, s, 2);
    ctx.fillRect(0, s - 2, s, 2);
    ctx.fillRect(0, 0, 2, s);
    ctx.fillRect(s - 2, 0, 2, s);
    ctx.fillStyle = '#34b882';
    ctx.fillRect(2, 2, s - 4, s - 4);
    ctx.fillStyle = '#8ce0b9';
    ctx.fillRect(4, 4, 4, 2);
    ctx.fillRect(4, 4, 2, 4);
  });

  tex.obsidian = makePixelTexture(228, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#1b1824', '#221e2e', '#15121c', '#2d263d']);
  });

  tex.lime_glass = makePixelTexture(229, (ctx, s) => {
    ctx.fillStyle = 'rgba(74, 185, 138, 0.22)';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = 'rgba(134, 224, 184, 0.58)';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
  });

  tex.sf_solar_top = makePixelTexture(230, (ctx, s) => {
    ctx.fillStyle = '#242b35';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#19354f';
    ctx.fillRect(1, 1, 14, 14);
    ctx.fillStyle = '#234b6e';
    for (let y = 2; y < 14; y += 3) {
      for (let x = 2; x < 14; x += 3) ctx.fillRect(x, y, 2, 2);
    }
    ctx.fillStyle = '#52b788';
    ctx.fillRect(1, 7, 14, 1);
    ctx.fillRect(7, 1, 1, 14);
  });

  tex.sf_machine_front = makePixelTexture(231, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#555b62', '#4c5259']);
    ctx.fillStyle = '#2d3238';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(3, 3, 10, 6);
    ctx.fillStyle = '#40b883';
    ctx.fillRect(5, 5, 6, 2);
  });

  tex.sf_capacitor = makePixelTexture(232, (ctx, s) => {
    ctx.fillStyle = '#2f353d';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#1d2228';
    ctx.fillRect(2, 2, 12, 12);
    ctx.fillStyle = '#2ea874';
    ctx.fillRect(5, 3, 6, 10);
    ctx.fillStyle = '#74d8a8';
    ctx.fillRect(6, 4, 4, 6);
  });

  tex.sf_cargo = makePixelTexture(233, (ctx, s) => {
    ctx.fillStyle = '#292f36';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#3ab882';
    ctx.fillRect(4, 4, 8, 8);
  });

  tex.sf_reactor = makePixelTexture(234, (ctx, s) => {
    ctx.fillStyle = '#262c33';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#181d22';
    ctx.fillRect(2, 2, 12, 12);
    ctx.fillStyle = '#2ca673';
    ctx.fillRect(4, 4, 8, 8);
    ctx.fillStyle = '#a7f3d0';
    ctx.fillRect(6, 6, 4, 4);
  });

  tex.beacon = makePixelTexture(235, (ctx, s) => {
    ctx.fillStyle = 'rgba(200, 245, 232, 0.6)';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#48c796';
    ctx.fillRect(3, 3, 10, 10);
    ctx.fillStyle = '#ecfdf5';
    ctx.fillRect(5, 5, 6, 6);
  });

  /**
   * 关键：全部使用纯哑光 MeshLambertMaterial + vertexColors: true
   * 零高光反射，彻底根除塑料玩具感，让烘焙在顶点上的 4 角 AO 与面朝向明暗自然显现！
   */
  const lambert = (map, extra = {}) =>
    new THREE.MeshLambertMaterial({
      map,
      vertexColors: true,
      ...extra,
    });

  const plainLambert = (map, extra = {}) =>
    new THREE.MeshLambertMaterial({
      map,
      ...extra,
    });

  const grassSide = lambert(tex.grass_side);
  const oakSide = lambert(tex.oak_log_side);
  const oakTop = lambert(tex.oak_log_top);
  const chestSide = plainLambert(tex.chest_side);
  const chestFront = plainLambert(tex.chest_front);
  const craftSide = lambert(tex.crafting_side);
  const stoneMat = lambert(tex.stone);
  const furnaceFront = lambert(tex.furnace_front, { emissive: new THREE.Color('#c2410c'), emissiveIntensity: 0.35 });
  const machineSide = lambert(tex.deepslate_bricks);
  const machineFront = lambert(tex.sf_machine_front, { emissive: new THREE.Color('#10b981'), emissiveIntensity: 0.18 });

  return {
    grass_block: [grassSide, grassSide, lambert(tex.grass_top), lambert(tex.dirt), grassSide, grassSide],
    dirt: lambert(tex.dirt),
    stone: stoneMat,
    cobblestone: lambert(tex.cobblestone),
    sand: lambert(tex.sand),
    bedrock: lambert(tex.bedrock),
    oak_log: [oakSide, oakSide, oakTop, oakTop, oakSide, oakSide],
    oak_leaves: new THREE.MeshLambertMaterial({
      map: tex.oak_leaves,
      vertexColors: true,
      alphaTest: 0.45,
      side: THREE.DoubleSide,
    }),
    oak_planks: lambert(tex.oak_planks),
    chest: [chestSide, chestSide, chestSide, chestSide, chestFront, chestSide],
    cobweb: new THREE.MeshLambertMaterial({
      map: tex.cobweb,
      transparent: true,
      alphaTest: 0.15,
      side: THREE.DoubleSide,
      depthWrite: false,
    }),
    oak_sign: plainLambert(tex.oak_planks),
    torch_stick: new THREE.MeshLambertMaterial({ color: '#78512a' }),
    torch_flame: new THREE.MeshBasicMaterial({ color: '#fde047' }),
    farmland: [lambert(tex.dirt), lambert(tex.dirt), lambert(tex.farmland_top), lambert(tex.dirt), lambert(tex.dirt), lambert(tex.dirt)],
    wheat: new THREE.MeshLambertMaterial({
      map: tex.wheat,
      alphaTest: 0.35,
      side: THREE.DoubleSide,
    }),
    water: new THREE.MeshLambertMaterial({
      map: tex.water,
      transparent: true,
      opacity: 0.76,
    }),
    lava: new THREE.MeshBasicMaterial({ map: tex.lava }),
    crafting_table: [craftSide, craftSide, lambert(tex.crafting_top), lambert(tex.oak_planks), craftSide, craftSide],
    furnace: [stoneMat, stoneMat, stoneMat, stoneMat, furnaceFront, stoneMat],
    lantern_body: new THREE.MeshBasicMaterial({ color: '#fde68a' }),
    lantern_iron: new THREE.MeshLambertMaterial({ color: '#374151' }),
    stone_bricks: lambert(tex.stone_bricks),
    deepslate_bricks: lambert(tex.deepslate_bricks),
    smooth_stone: lambert(tex.smooth_stone),
    quartz_block: lambert(tex.quartz_block),
    iron_block: lambert(tex.iron_block),
    emerald_block: lambert(tex.emerald_block),
    obsidian: lambert(tex.obsidian),
    lime_glass: new THREE.MeshLambertMaterial({
      map: tex.lime_glass,
      transparent: true,
      opacity: 0.62,
      depthWrite: false,
    }),
    sf_solar: [
      plainLambert(tex.deepslate_bricks),
      plainLambert(tex.deepslate_bricks),
      plainLambert(tex.sf_solar_top),
      plainLambert(tex.deepslate_bricks),
      plainLambert(tex.deepslate_bricks),
      plainLambert(tex.deepslate_bricks),
    ],
    sf_machine: [machineSide, machineSide, machineSide, machineSide, machineFront, machineSide],
    sf_capacitor: lambert(tex.sf_capacitor, { emissive: new THREE.Color('#059669'), emissiveIntensity: 0.25 }),
    sf_cargo: plainLambert(tex.sf_cargo, { emissive: new THREE.Color('#10b981'), emissiveIntensity: 0.28 }),
    sf_reactor: lambert(tex.sf_reactor, { emissive: new THREE.Color('#10b981'), emissiveIntensity: 0.32 }),
    beacon: plainLambert(tex.beacon, { emissive: new THREE.Color('#34d399'), emissiveIntensity: 0.45 }),
  };
}
