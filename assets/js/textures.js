import * as THREE from '../vendor/three/three.module.min.js';

/**
 * 程序化 16x16 Minecraft 像素方块材质生成器
 * 参考 MinecraftSchematicEditor 的像素锐利渲染理念（NearestFilter + 确定性噪点 + 面朝向质感）
 * 零外部贴图依赖，确保国内外访问均瞬时加载且风格高度统一。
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

function makePixelTexture(seed, painter, opts = {}) {
  const size = opts.size || 16;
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

  // --- 基础地形方块 ---
  tex.grass_top = makePixelTexture(101, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#5ea83c', '#6ab845', '#529934', '#72c24c', '#5ca33b']);
  });

  tex.dirt = makePixelTexture(102, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#845b3c', '#7a5235', '#916645', '#6e492e', '#8b6040']);
    for (let i = 0; i < 14; i++) {
      ctx.fillStyle = rng() > 0.5 ? '#5b3c25' : '#a07554';
      ctx.fillRect(Math.floor(rng() * s), Math.floor(rng() * s), 1, 1);
    }
  });

  tex.grass_side = makePixelTexture(103, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#845b3c', '#7a5235', '#916645', '#6e492e']);
    const greens = ['#5ea83c', '#6ab845', '#529934', '#72c24c'];
    for (let x = 0; x < s; x++) {
      const drop = 2 + Math.floor(rng() * 3) + (x % 3 === 0 ? 1 : 0);
      for (let y = 0; y < drop; y++) {
        ctx.fillStyle = greens[Math.floor(rng() * greens.length)];
        ctx.fillRect(x, y, 1, 1);
      }
      ctx.fillStyle = '#477f2b';
      ctx.fillRect(x, drop, 1, 1);
    }
  });

  tex.stone = makePixelTexture(104, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#7d8287', '#868b90', '#73787d', '#8e9398', '#6c7176']);
    for (let i = 0; i < 10; i++) {
      ctx.fillStyle = '#60656a';
      ctx.fillRect(Math.floor(rng() * (s - 2)), Math.floor(rng() * s), 2, 1);
    }
  });

  tex.cobblestone = makePixelTexture(105, (ctx, s, rng) => {
    ctx.fillStyle = '#505459';
    ctx.fillRect(0, 0, s, s);
    const stones = [
      [1, 1, 6, 4], [8, 1, 7, 5], [1, 6, 5, 4], [7, 7, 4, 4],
      [12, 7, 3, 4], [1, 11, 7, 4], [9, 12, 6, 3]
    ];
    const shades = ['#82878c', '#74797e', '#91969b', '#696e73'];
    for (const [bx, by, bw, bh] of stones) {
      const base = shades[Math.floor(rng() * shades.length)];
      ctx.fillStyle = base;
      ctx.fillRect(bx, by, bw, bh);
      ctx.fillStyle = '#9ca1a6';
      ctx.fillRect(bx, by, bw, 1);
      ctx.fillStyle = '#5c6166';
      ctx.fillRect(bx, by + bh - 1, bw, 1);
    }
  });

  tex.sand = makePixelTexture(106, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#dfd29f', '#d7c891', '#e6daa8', '#cebe85', '#e2d6a3']);
  });

  tex.bedrock = makePixelTexture(107, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#2d3034', '#3f4349', '#1d1f22', '#52575e', '#26292d']);
  });

  // --- 木材与树叶 ---
  tex.oak_log_side = makePixelTexture(108, (ctx, s, rng) => {
    const cols = ['#6d5233', '#5c4327', '#785c3a', '#4f3920', '#674d30'];
    for (let x = 0; x < s; x++) {
      const base = cols[x % cols.length];
      for (let y = 0; y < s; y++) {
        ctx.fillStyle = rng() > 0.72 ? cols[Math.floor(rng() * cols.length)] : base;
        ctx.fillRect(x, y, 1, 1);
      }
    }
  });

  tex.oak_log_top = makePixelTexture(109, (ctx, s, rng) => {
    ctx.fillStyle = '#5e4428';
    ctx.fillRect(0, 0, s, s);
    const rings = ['#b5925d', '#9f7d4b', '#c19e68', '#8b6a3c', '#b79560', '#7e5f35'];
    for (let r = 1; r <= 6; r++) {
      ctx.fillStyle = rings[r - 1];
      ctx.fillRect(r, r, s - r * 2, s - r * 2);
    }
  });

  tex.oak_leaves = makePixelTexture(110, (ctx, s, rng) => {
    const greens = ['#3f7f29', '#4f9634', '#336b20', '#5ba43d', '#458a2d'];
    for (let y = 0; y < s; y++) {
      for (let x = 0; x < s; x++) {
        const edge = x === 0 || y === 0 || x === s - 1 || y === s - 1;
        if (rng() < (edge ? 0.24 : 0.14)) continue; // 透明镂空
        ctx.fillStyle = greens[Math.floor(rng() * greens.length)];
        ctx.fillRect(x, y, 1, 1);
      }
    }
  });

  tex.oak_planks = makePixelTexture(111, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#b18c54', '#a7824b', '#ba955d', '#9d7944']);
    ctx.fillStyle = '#7b5d33';
    for (let y = 0; y < s; y += 4) ctx.fillRect(0, y, s, 1);
    ctx.fillRect(5, 0, 1, 4);
    ctx.fillRect(11, 4, 1, 4);
    ctx.fillRect(3, 8, 1, 4);
    ctx.fillRect(12, 12, 1, 4);
  });

  // --- 初始岛屿细节方块 ---
  tex.chest_side = makePixelTexture(112, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#a67432', '#9b6b2c', '#b17e39']);
    ctx.fillStyle = '#4e3516';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    ctx.fillRect(0, 5, s, 1);
  });

  tex.chest_front = makePixelTexture(113, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#a67432', '#9b6b2c', '#b17e39']);
    ctx.fillStyle = '#4e3516';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    ctx.fillRect(0, 5, s, 1);
    // 锁扣
    ctx.fillStyle = '#e5c158';
    ctx.fillRect(7, 4, 2, 4);
    ctx.fillStyle = '#9a7b24';
    ctx.fillRect(7, 7, 2, 1);
  });

  tex.cobweb = makePixelTexture(114, (ctx, s) => {
    ctx.clearRect(0, 0, s, s);
    ctx.fillStyle = 'rgba(235, 244, 250, 0.85)';
    for (let i = 0; i < s; i++) {
      ctx.fillRect(i, i, 1, 1);
      ctx.fillRect(s - 1 - i, i, 1, 1);
      if (i % 3 === 0) {
        ctx.fillRect(i, Math.floor(s / 2), 1, 1);
        ctx.fillRect(Math.floor(s / 2), i, 1, 1);
      }
    }
    ctx.fillStyle = 'rgba(215, 228, 240, 0.55)';
    for (let r = 3; r <= 6; r += 3) {
      for (let i = r; i < s - r; i++) {
        ctx.fillRect(i, r, 1, 1);
        ctx.fillRect(i, s - 1 - r, 1, 1);
        ctx.fillRect(r, i, 1, 1);
        ctx.fillRect(s - 1 - r, i, 1, 1);
      }
    }
  });

  // --- 农耕与生存方块 ---
  tex.farmland_top = makePixelTexture(115, (ctx, s, rng) => {
    for (let y = 0; y < s; y++) {
      const dark = y % 3 === 0;
      for (let x = 0; x < s; x++) {
        ctx.fillStyle = dark
          ? (rng() > 0.5 ? '#3d2514' : '#4a2e1a')
          : (rng() > 0.5 ? '#644026' : '#583720');
        ctx.fillRect(x, y, 1, 1);
      }
    }
  });

  tex.wheat = makePixelTexture(116, (ctx, s, rng) => {
    ctx.clearRect(0, 0, s, s);
    const cols = [2, 5, 8, 11, 13];
    for (const cx of cols) {
      const h = 10 + Math.floor(rng() * 5);
      for (let y = s - 1; y >= s - h; y--) {
        const isHead = y < s - h + 4;
        ctx.fillStyle = isHead
          ? (rng() > 0.4 ? '#eab308' : '#facc15')
          : (rng() > 0.4 ? '#84a93c' : '#a3b948');
        ctx.fillRect(cx, y, 1, 1);
        if (isHead && rng() > 0.45 && cx + 1 < s) {
          ctx.fillStyle = '#fde047';
          ctx.fillRect(cx + 1, y, 1, 1);
        }
      }
    }
  });

  tex.water = makePixelTexture(117, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#1e6fd9', '#257de8', '#1a64c7', '#328df2']);
    ctx.fillStyle = 'rgba(186, 230, 253, 0.35)';
    for (let i = 0; i < 6; i++) {
      ctx.fillRect(Math.floor(rng() * (s - 3)), Math.floor(rng() * s), 3, 1);
    }
  });

  tex.lava = makePixelTexture(118, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#ea580c', '#f97316', '#dc2626', '#fb923c', '#facc15']);
    for (let i = 0; i < 8; i++) {
      ctx.fillStyle = '#fef08a';
      ctx.fillRect(Math.floor(rng() * (s - 2)), Math.floor(rng() * s), 2, 1);
    }
  });

  tex.crafting_top = makePixelTexture(119, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#b18c54', '#a7824b']);
    ctx.fillStyle = '#5b3f1e';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    ctx.fillRect(5, 1, 1, s - 2);
    ctx.fillRect(10, 1, 1, s - 2);
    ctx.fillRect(1, 5, s - 2, 1);
    ctx.fillRect(1, 10, s - 2, 1);
  });

  tex.crafting_side = makePixelTexture(120, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#9c7642', '#a8824c', '#8e6937']);
    ctx.fillStyle = '#4e3518';
    ctx.fillRect(0, 0, s, 2);
    ctx.fillStyle = '#cbd5e1';
    ctx.fillRect(3, 5, 3, 5);
    ctx.fillRect(10, 4, 2, 6);
  });

  tex.furnace_front = makePixelTexture(121, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#7b8085', '#70757a', '#868b90']);
    ctx.fillStyle = '#3f4347';
    ctx.fillRect(3, 2, 10, 4);
    ctx.fillRect(3, 9, 10, 5);
    // 炉膛火光
    ctx.fillStyle = '#f97316';
    ctx.fillRect(4, 11, 8, 3);
    ctx.fillStyle = '#fde047';
    ctx.fillRect(6, 12, 4, 2);
  });

  // --- 建筑与工业方块 ---
  tex.stone_bricks = makePixelTexture(122, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#81868c', '#797e84', '#8b9096', '#72777d']);
    ctx.fillStyle = '#53585e';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, 8, s, 1);
    ctx.fillRect(7, 0, 1, 8);
    ctx.fillRect(15, 0, 1, 8);
    ctx.fillRect(3, 8, 1, 8);
    ctx.fillRect(11, 8, 1, 8);
  });

  tex.deepslate_bricks = makePixelTexture(123, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#3b424c', '#333942', '#444c57', '#2c323a']);
    ctx.fillStyle = '#1e2329';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, 8, s, 1);
    ctx.fillRect(7, 0, 1, 8);
    ctx.fillRect(15, 0, 1, 8);
    ctx.fillRect(3, 8, 1, 8);
    ctx.fillRect(11, 8, 1, 8);
    ctx.fillStyle = '#4e5866';
    ctx.fillRect(1, 1, 6, 1);
    ctx.fillRect(4, 9, 7, 1);
  });

  tex.smooth_stone = makePixelTexture(124, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#9ba1a8', '#a3a9b0', '#92989f']);
    ctx.fillStyle = '#7a8087';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
  });

  tex.quartz_block = makePixelTexture(125, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#eae6de', '#e3dfd6', '#f2eee6', '#dcd7cd']);
    ctx.fillStyle = '#cfc9be';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
  });

  tex.iron_block = makePixelTexture(126, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#d5dbe1', '#cbd2d9', '#e0e6ec']);
    ctx.fillStyle = '#9aa3ad';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    ctx.fillStyle = '#eef2f6';
    ctx.fillRect(2, 2, s - 4, 1);
  });

  tex.emerald_block = makePixelTexture(127, (ctx, s) => {
    ctx.fillStyle = '#10b981';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#059669';
    ctx.fillRect(0, 0, s, 2);
    ctx.fillRect(0, s - 2, s, 2);
    ctx.fillRect(0, 0, 2, s);
    ctx.fillRect(s - 2, 0, 2, s);
    ctx.fillStyle = '#34d399';
    ctx.fillRect(2, 2, s - 4, s - 4);
    ctx.fillStyle = '#a7f3d0';
    ctx.fillRect(4, 4, 5, 2);
    ctx.fillRect(4, 4, 2, 5);
    ctx.fillStyle = '#047857';
    ctx.fillRect(6, 10, 6, 2);
    ctx.fillRect(10, 6, 2, 6);
  });

  tex.obsidian = makePixelTexture(128, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#14111e', '#1c172b', '#0f0c18', '#2a2142', '#171324']);
    for (let i = 0; i < 8; i++) {
      ctx.fillStyle = '#4c387a';
      ctx.fillRect(Math.floor(rng() * s), Math.floor(rng() * s), 1, 1);
    }
  });

  tex.lime_glass = makePixelTexture(129, (ctx, s) => {
    ctx.fillStyle = 'rgba(52, 211, 153, 0.24)';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = 'rgba(110, 231, 183, 0.72)';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    ctx.fillStyle = 'rgba(209, 250, 229, 0.65)';
    ctx.fillRect(2, 2, 3, 1);
    ctx.fillRect(2, 3, 1, 2);
  });

  // --- 粘液科技 (Slimefun) 专属机器与能源纹理 ---
  tex.sf_solar_top = makePixelTexture(130, (ctx, s) => {
    ctx.fillStyle = '#1e293b';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#0f2942';
    ctx.fillRect(1, 1, 14, 14);
    ctx.fillStyle = '#144468';
    for (let y = 2; y < 14; y += 3) {
      for (let x = 2; x < 14; x += 3) {
        ctx.fillRect(x, y, 2, 2);
      }
    }
    ctx.fillStyle = '#34d399';
    ctx.fillRect(1, 7, 14, 1);
    ctx.fillRect(7, 1, 1, 14);
  });

  tex.sf_machine_front = makePixelTexture(131, (ctx, s, rng) => {
    fillNoise(ctx, s, rng, ['#525b66', '#48505a', '#5d6673']);
    ctx.fillStyle = '#262c34';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    // 机器核心窗口与散热格栅
    ctx.fillStyle = '#161b22';
    ctx.fillRect(3, 3, 10, 6);
    ctx.fillStyle = '#34d399';
    ctx.fillRect(5, 5, 6, 2);
    ctx.fillStyle = '#a3e635';
    ctx.fillRect(4, 11, 2, 2);
    ctx.fillStyle = '#1f2937';
    ctx.fillRect(8, 11, 5, 2);
  });

  tex.sf_capacitor = makePixelTexture(132, (ctx, s) => {
    ctx.fillStyle = '#27303a';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#141a21';
    ctx.fillRect(2, 2, 12, 12);
    // 绿色粘液能量柱
    ctx.fillStyle = '#10b981';
    ctx.fillRect(4, 3, 8, 10);
    ctx.fillStyle = '#4ade80';
    ctx.fillRect(5, 4, 6, 8);
    ctx.fillStyle = '#bef264';
    ctx.fillRect(6, 5, 4, 4);
  });

  tex.sf_cargo = makePixelTexture(133, (ctx, s) => {
    ctx.fillStyle = '#1e2630';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#34d399';
    ctx.fillRect(3, 3, 10, 10);
    ctx.fillStyle = '#0f172a';
    ctx.fillRect(5, 5, 6, 6);
    ctx.fillStyle = '#a3e635';
    ctx.fillRect(6, 6, 4, 4);
  });

  tex.sf_reactor = makePixelTexture(134, (ctx, s) => {
    ctx.fillStyle = '#1c242d';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#0f172a';
    ctx.fillRect(2, 2, 12, 12);
    ctx.fillStyle = '#059669';
    ctx.fillRect(3, 3, 10, 10);
    ctx.fillStyle = '#34d399';
    ctx.fillRect(5, 5, 6, 6);
    ctx.fillStyle = '#d9f99d';
    ctx.fillRect(6, 6, 4, 4);
  });

  tex.beacon = makePixelTexture(135, (ctx, s) => {
    ctx.fillStyle = 'rgba(207, 250, 254, 0.55)';
    ctx.fillRect(0, 0, s, s);
    ctx.fillStyle = '#0e7490';
    ctx.fillRect(0, 0, s, 1);
    ctx.fillRect(0, s - 1, s, 1);
    ctx.fillRect(0, 0, 1, s);
    ctx.fillRect(s - 1, 0, 1, s);
    ctx.fillStyle = '#34d399';
    ctx.fillRect(3, 3, 10, 10);
    ctx.fillStyle = '#ecfeff';
    ctx.fillRect(5, 5, 6, 6);
  });

  const std = (map, extra = {}) =>
    new THREE.MeshStandardMaterial({
      map,
      roughness: 0.88,
      metalness: 0.04,
      ...extra,
    });

  // 6 面顺序：+X(east), -X(west), +Y(up), -Y(down), +Z(south), -Z(north)
  const grassSide = std(tex.grass_side);
  const oakSide = std(tex.oak_log_side);
  const oakTop = std(tex.oak_log_top);
  const chestSide = std(tex.chest_side);
  const chestFront = std(tex.chest_front);
  const craftSide = std(tex.crafting_side);
  const stoneMat = std(tex.stone);
  const furnaceFront = std(tex.furnace_front, { emissive: new THREE.Color('#ea580c'), emissiveIntensity: 0.35 });
  const machineSide = std(tex.deepslate_bricks, { roughness: 0.65, metalness: 0.25 });
  const machineFront = std(tex.sf_machine_front, {
    roughness: 0.55,
    metalness: 0.28,
    emissive: new THREE.Color('#10b981'),
    emissiveIntensity: 0.25,
  });

  return {
    grass_block: [grassSide, grassSide, std(tex.grass_top), std(tex.dirt), grassSide, grassSide],
    dirt: std(tex.dirt),
    stone: stoneMat,
    cobblestone: std(tex.cobblestone),
    sand: std(tex.sand, { roughness: 0.94 }),
    bedrock: std(tex.bedrock, { roughness: 0.95 }),
    oak_log: [oakSide, oakSide, oakTop, oakTop, oakSide, oakSide],
    oak_leaves: new THREE.MeshStandardMaterial({
      map: tex.oak_leaves,
      alphaTest: 0.45,
      side: THREE.DoubleSide,
      roughness: 0.86,
    }),
    oak_planks: std(tex.oak_planks),
    chest: [chestSide, chestSide, chestSide, chestSide, chestFront, chestSide],
    cobweb: new THREE.MeshStandardMaterial({
      map: tex.cobweb,
      transparent: true,
      alphaTest: 0.15,
      side: THREE.DoubleSide,
      depthWrite: false,
      roughness: 1,
    }),
    oak_sign: std(tex.oak_planks),
    torch_stick: new THREE.MeshStandardMaterial({ color: '#7c5329', roughness: 0.9 }),
    torch_flame: new THREE.MeshStandardMaterial({
      color: '#fde047',
      emissive: new THREE.Color('#f97316'),
      emissiveIntensity: 2.2,
      roughness: 0.2,
    }),
    farmland: [std(tex.dirt), std(tex.dirt), std(tex.farmland_top), std(tex.dirt), std(tex.dirt), std(tex.dirt)],
    wheat: new THREE.MeshStandardMaterial({
      map: tex.wheat,
      alphaTest: 0.35,
      side: THREE.DoubleSide,
      roughness: 0.85,
    }),
    water: new THREE.MeshStandardMaterial({
      map: tex.water,
      transparent: true,
      opacity: 0.78,
      roughness: 0.18,
      metalness: 0.1,
    }),
    lava: new THREE.MeshStandardMaterial({
      map: tex.lava,
      emissive: new THREE.Color('#f97316'),
      emissiveIntensity: 1.15,
      roughness: 0.4,
    }),
    crafting_table: [craftSide, craftSide, std(tex.crafting_top), std(tex.oak_planks), craftSide, craftSide],
    furnace: [stoneMat, stoneMat, stoneMat, stoneMat, furnaceFront, stoneMat],
    lantern_body: new THREE.MeshStandardMaterial({
      color: '#fef08a',
      emissive: new THREE.Color('#f59e0b'),
      emissiveIntensity: 1.85,
      roughness: 0.25,
    }),
    lantern_iron: new THREE.MeshStandardMaterial({ color: '#334155', roughness: 0.5, metalness: 0.6 }),
    stone_bricks: std(tex.stone_bricks),
    deepslate_bricks: std(tex.deepslate_bricks, { roughness: 0.78, metalness: 0.12 }),
    smooth_stone: std(tex.smooth_stone, { roughness: 0.72 }),
    quartz_block: std(tex.quartz_block, { roughness: 0.58, metalness: 0.06 }),
    iron_block: std(tex.iron_block, { roughness: 0.38, metalness: 0.52 }),
    emerald_block: std(tex.emerald_block, {
      roughness: 0.28,
      metalness: 0.2,
      emissive: new THREE.Color('#059669'),
      emissiveIntensity: 0.35,
    }),
    obsidian: std(tex.obsidian, { roughness: 0.5, metalness: 0.25 }),
    lime_glass: new THREE.MeshStandardMaterial({
      map: tex.lime_glass,
      transparent: true,
      opacity: 0.68,
      roughness: 0.12,
      metalness: 0.1,
      depthWrite: false,
    }),
    sf_solar: [
      machineSide, machineSide,
      std(tex.sf_solar_top, { roughness: 0.25, metalness: 0.45, emissive: new THREE.Color('#0d9488'), emissiveIntensity: 0.25 }),
      machineSide, machineSide, machineSide,
    ],
    sf_machine: [machineSide, machineSide, machineSide, machineSide, machineFront, machineSide],
    sf_capacitor: std(tex.sf_capacitor, {
      roughness: 0.4,
      metalness: 0.35,
      emissive: new THREE.Color('#10b981'),
      emissiveIntensity: 0.72,
    }),
    sf_cargo: std(tex.sf_cargo, {
      roughness: 0.35,
      metalness: 0.4,
      emissive: new THREE.Color('#34d399'),
      emissiveIntensity: 0.85,
    }),
    sf_reactor: std(tex.sf_reactor, {
      roughness: 0.32,
      metalness: 0.42,
      emissive: new THREE.Color('#22c55e'),
      emissiveIntensity: 1.05,
    }),
    beacon: std(tex.beacon, {
      roughness: 0.18,
      metalness: 0.2,
      emissive: new THREE.Color('#34d399'),
      emissiveIntensity: 1.5,
    }),
  };
}
