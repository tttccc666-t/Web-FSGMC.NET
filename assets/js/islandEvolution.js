/**
 * 空岛五阶段演化蓝图生成器
 * 阶段 0：100% 忠实还原后端解析的 normalisland1.schem（核心树、宝箱、告示牌、火把、悬浮岩体永久保留）
 * 阶段 1 (0.14~0.35)：开荒农耕 — 东侧橡木平台、圆石刷石机（水+岩浆）、灌溉小麦农田、工作台与熔炉
 * 阶段 2 (0.36~0.58)：粘液启蒙 — 西侧与北侧石砖工坊、多方块粘液机器、冶炼炉烟囱、基础太阳能排与储能电容
 * 阶段 3 (0.59~0.80)：货运电网 — 能量连桥、北侧悬浮反应堆卫星岛、高阶太阳能翼与货运能量节点
 * 阶段 4 (0.81~0.96)：粘液穹顶 — 南侧石英/深板岩圣殿、绿宝石信标光柱、四角悬浮能量尖塔与云端穹拱
 */

export function buildEvolutionBlocks(starterBlocks) {
  const occupied = new Set();
  for (const b of starterBlocks) {
    occupied.add(`${b.x},${b.y},${b.z}`);
  }

  const extra = [];
  const add = (x, y, z, state, stage, baseReveal, spread = 0.16) => {
    const key = `${x},${y},${z}`;
    if (occupied.has(key)) return;
    occupied.add(key);
    // 按空间距离核心岛屿的波纹顺序 + 高度阶梯计算显现进度，呈现真实建筑延时生长效果
    const dist = Math.hypot(x, z);
    const normDist = Math.min(1, dist / 18);
    const normY = Math.max(0, Math.min(1, (y + 4) / 14));
    const wave = normDist * 0.65 + normY * 0.35;
    const revealAt = Math.min(0.97, baseReveal + wave * spread);
    extra.push({ x, y, z, state, stage, revealAt });
  };

  // =========================================================================
  // STAGE 1: 开荒 · 刷石机与农耕平台 (东侧扩展 x: 4..8, z: -3..4)
  // =========================================================================
  for (let x = 4; x <= 8; x++) {
    for (let z = -3; z <= 4; z++) {
      const isBorder = x === 8 || z === -3 || z === 4;
      // 农田区域 x=5..7, z=1..3
      if (x >= 5 && x <= 7 && z >= 1 && z <= 3) {
        if (x === 6 && z === 2) {
          add(x, 0, z, 'minecraft:water', 1, 0.17, 0.14);
        } else {
          add(x, 0, z, 'minecraft:farmland', 1, 0.17, 0.14);
          add(x, 1, z, 'minecraft:wheat', 1, 0.22, 0.14);
        }
      } else {
        add(x, 0, z, isBorder ? 'minecraft:cobblestone' : 'minecraft:oak_planks', 1, 0.14, 0.14);
      }
      // 平台底部自然岩土支撑
      if (x <= 7 && z >= -2 && z <= 3) {
        add(x, -1, z, (x + z) % 2 === 0 ? 'minecraft:dirt' : 'minecraft:cobblestone', 1, 0.14, 0.12);
        if (x <= 6 && z >= -1 && z <= 2) {
          add(x, -2, z, 'minecraft:stone', 1, 0.13, 0.1);
        }
      }
    }
  }
  // 东侧圆石刷石机槽 (x=5..8, y=1, z=-2..0)
  add(5, 1, -2, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(6, 1, -2, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(7, 1, -2, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(8, 1, -2, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(5, 1, 0, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(6, 1, 0, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(7, 1, 0, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(8, 1, 0, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(4, 1, -1, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(8, 1, -1, 'minecraft:cobblestone', 1, 0.19, 0.12);
  add(5, 1, -1, 'minecraft:water', 1, 0.22, 0.11);
  add(6, 1, -1, 'minecraft:cobblestone', 1, 0.23, 0.11);
  add(7, 1, -1, 'minecraft:lava', 1, 0.22, 0.11);

  // 基础生存工位 & 灯笼立柱
  add(4, 1, -3, 'minecraft:crafting_table', 1, 0.20, 0.12);
  add(5, 1, -3, 'minecraft:furnace', 1, 0.21, 0.12);
  add(8, 1, 4, 'minecraft:oak_log', 1, 0.21, 0.12);
  add(8, 2, 4, 'minecraft:oak_log', 1, 0.22, 0.12);
  add(8, 3, 4, 'minecraft:lantern', 1, 0.24, 0.11);
  add(8, 1, -3, 'minecraft:oak_log', 1, 0.21, 0.12);
  add(8, 2, -3, 'minecraft:lantern', 1, 0.23, 0.11);

  // =========================================================================
  // STAGE 2: 启蒙 · 粘液科技工坊 (西侧 x: -9..-4, z: -5..4 与 北侧连廊)
  // =========================================================================
  for (let x = -9; x <= -4; x++) {
    for (let z = -5; z <= 4; z++) {
      const border = x === -9 || z === -5 || z === 4;
      const walkway = z === 0 || x === -4;
      const block = border
        ? 'minecraft:deepslate_bricks'
        : walkway
        ? 'minecraft:smooth_stone'
        : 'minecraft:stone_bricks';
      add(x, 0, z, block, 2, 0.36, 0.14);
      if (x >= -8 && z >= -4 && z <= 3) {
        add(x, -1, z, 'minecraft:stone', 2, 0.35, 0.12);
        if (x >= -7 && z >= -3 && z <= 2 && (x + z) % 2 === 0) {
          add(x, -2, z, 'minecraft:deepslate_bricks', 2, 0.35, 0.11);
        }
      }
    }
  }
  // 北侧过渡平台 (x: -3..4, z: -6..-4)
  for (let x = -3; x <= 4; x++) {
    for (let z = -6; z <= -4; z++) {
      const border = z === -6 || x === 4;
      add(x, 0, z, border ? 'minecraft:deepslate_bricks' : 'minecraft:stone_bricks', 2, 0.37, 0.13);
      if (z === -5) add(x, -1, z, 'minecraft:stone', 2, 0.36, 0.12);
    }
  }

  // 粘液多方块工坊：增强工作台 + 矿石粉碎机 + 冶炼炉带烟囱 (x: -8..-6, z: -4..-1)
  add(-8, 1, -4, 'minecraft:sf_machine', 2, 0.41, 0.14);
  add(-8, 2, -4, 'minecraft:crafting_table', 2, 0.43, 0.14);
  add(-7, 1, -4, 'minecraft:sf_machine', 2, 0.42, 0.14);
  add(-6, 1, -4, 'minecraft:iron_block', 2, 0.42, 0.14);
  // 冶炼炉烟囱结构
  add(-8, 1, -2, 'minecraft:furnace', 2, 0.42, 0.14);
  add(-8, 2, -2, 'minecraft:stone_bricks', 2, 0.44, 0.14);
  add(-8, 3, -2, 'minecraft:stone_bricks', 2, 0.46, 0.14);
  add(-8, 4, -2, 'minecraft:deepslate_bricks', 2, 0.48, 0.13);
  add(-8, 1, -1, 'minecraft:sf_machine', 2, 0.43, 0.14);
  add(-8, 2, -1, 'minecraft:sf_capacitor', 2, 0.45, 0.14);

  // 工业绿色玻璃顶棚柱架 (x=-9..-5, z=-5..1)
  for (const [px, pz] of [[-9, -5], [-5, -5], [-9, 1], [-5, 1]]) {
    for (let y = 1; y <= 3; y++) {
      add(px, y, pz, 'minecraft:deepslate_bricks', 2, 0.42, 0.14);
    }
  }
  for (let x = -9; x <= -5; x++) {
    for (let z = -5; z <= 1; z++) {
      const edge = x === -9 || x === -5 || z === -5 || z === 1;
      add(x, 4, z, edge ? 'minecraft:deepslate_bricks' : 'minecraft:lime_glass', 2, 0.46, 0.14);
    }
  }

  // 基础太阳能发电机排 + 储能电容 (x=-8..-5, z=3)
  for (let x = -8; x <= -5; x++) {
    add(x, 1, 3, 'minecraft:sf_solar', 2, 0.44, 0.14);
  }
  add(-5, 1, 2, 'minecraft:sf_cargo', 2, 0.46, 0.13);
  add(-6, 1, 2, 'minecraft:sf_capacitor', 2, 0.47, 0.13);
  add(-7, 1, 2, 'minecraft:sf_capacitor', 2, 0.48, 0.13);
  add(-9, 1, 4, 'minecraft:lantern', 2, 0.47, 0.12);

  // =========================================================================
  // STAGE 3: 工业 · 自动化货运电网与北侧反应堆卫星岛 (z: -7..-17)
  // =========================================================================
  // 能量连桥 (x: -1..1, z: -7..-11)
  for (let z = -7; z >= -11; z--) {
    add(0, 0, z, 'minecraft:smooth_stone', 3, 0.59, 0.13);
    add(-1, 0, z, 'minecraft:deepslate_bricks', 3, 0.59, 0.13);
    add(1, 0, z, 'minecraft:deepslate_bricks', 3, 0.59, 0.13);
    if (z % 2 === 0) {
      add(-1, 1, z, 'minecraft:sf_cargo', 3, 0.62, 0.13);
      add(1, 1, z, 'minecraft:sf_cargo', 3, 0.62, 0.13);
    }
  }

  // 北侧悬浮反应堆卫星岛 (x: -5..5, z: -17..-12)
  for (let x = -5; x <= 5; x++) {
    for (let z = -17; z <= -12; z++) {
      const dist = Math.hypot(x, z + 14.5);
      if (dist > 5.4) continue;
      const isEdge = dist > 4.2;
      add(x, 0, z, isEdge ? 'minecraft:deepslate_bricks' : 'minecraft:iron_block', 3, 0.61, 0.14);
      if (dist < 4.0) {
        add(x, -1, z, 'minecraft:deepslate_bricks', 3, 0.60, 0.12);
      }
      if (dist < 2.6) {
        add(x, -2, z, 'minecraft:obsidian', 3, 0.59, 0.12);
      }
      if (dist < 1.2) {
        add(x, -3, z, 'minecraft:sf_capacitor', 3, 0.60, 0.12);
      }
    }
  }

  // 粘液核反应堆核心塔 (中心 0, y=1..5, z=-15)
  add(0, 1, -15, 'minecraft:sf_reactor', 3, 0.65, 0.14);
  add(0, 2, -15, 'minecraft:sf_reactor', 3, 0.67, 0.14);
  add(0, 3, -15, 'minecraft:sf_reactor', 3, 0.69, 0.14);
  add(0, 4, -15, 'minecraft:emerald_block', 3, 0.71, 0.14);
  add(0, 5, -15, 'minecraft:sf_cargo', 3, 0.73, 0.13);

  // 反应堆绿色安全玻璃隔离罩
  for (let y = 1; y <= 3; y++) {
    for (const [dx, dz] of [[-1, 0], [1, 0], [0, -1], [0, 1]]) {
      add(dx, y, -15 + dz, 'minecraft:lime_glass', 3, 0.67, 0.14);
    }
    for (const [dx, dz] of [[-1, -1], [1, -1], [-1, 1], [1, 1]]) {
      add(dx, y, -15 + dz, y === 2 ? 'minecraft:sf_capacitor' : 'minecraft:deepslate_bricks', 3, 0.66, 0.14);
    }
  }
  for (let dx = -1; dx <= 1; dx++) {
    for (let dz = -1; dz <= 1; dz++) {
      if (dx === 0 && dz === 0) continue;
      add(dx, 4, -15 + dz, 'minecraft:deepslate_bricks', 3, 0.70, 0.13);
    }
  }

  // 卫星岛双翼高阶太阳能阵列 (左右伸出)
  for (const side of [-1, 1]) {
    for (let dx = 4; dx <= 8; dx++) {
      const x = side * dx;
      add(x, 0, -15, 'minecraft:deepslate_bricks', 3, 0.66, 0.14);
      add(x, 0, -14, 'minecraft:smooth_stone', 3, 0.66, 0.14);
      add(x, 0, -16, 'minecraft:smooth_stone', 3, 0.66, 0.14);
      add(x, 1, -14, 'minecraft:sf_solar', 3, 0.70, 0.14);
      add(x, 1, -16, 'minecraft:sf_solar', 3, 0.70, 0.14);
      if (dx === 5 || dx === 7) {
        add(x, 1, -15, 'minecraft:sf_cargo', 3, 0.71, 0.13);
      }
    }
  }

  // 自动化量子存储与货运管理节点
  for (const x of [-3, 3]) {
    add(x, 1, -13, 'minecraft:sf_machine', 3, 0.68, 0.13);
    add(x, 2, -13, 'minecraft:sf_capacitor', 3, 0.70, 0.13);
  }

  // =========================================================================
  // STAGE 4: 穹顶 · 粘液终极圣殿、绿宝石信标与四角悬浮能量塔
  // =========================================================================
  // 南侧宏伟圣殿广场 (x: -6..6, z: 5..11)
  for (let x = -6; x <= 6; x++) {
    for (let z = 5; z <= 11; z++) {
      const dist = Math.hypot(x * 0.85, z - 8);
      if (dist > 5.4) continue;
      const border = dist > 4.3;
      const isCross = x === 0 || z === 8;
      const block = border
        ? 'minecraft:deepslate_bricks'
        : isCross
        ? 'minecraft:quartz_block'
        : 'minecraft:smooth_stone';
      add(x, 0, z, block, 4, 0.81, 0.12);
      if (dist < 4.1) add(x, -1, z, 'minecraft:deepslate_bricks', 4, 0.80, 0.11);
      if (dist < 2.5) add(x, -2, z, 'minecraft:obsidian', 4, 0.80, 0.10);
    }
  }
  // 圣殿中心绿宝石信标金字塔 (0, 1..3, 8)
  for (let dx = -2; dx <= 2; dx++) {
    for (let dz = -2; dz <= 2; dz++) {
      const edge = Math.abs(dx) === 2 || Math.abs(dz) === 2;
      add(dx, 1, 8 + dz, edge ? 'minecraft:quartz_block' : 'minecraft:emerald_block', 4, 0.84, 0.11);
    }
  }
  for (let dx = -1; dx <= 1; dx++) {
    for (let dz = -1; dz <= 1; dz++) {
      add(dx, 2, 8 + dz, 'minecraft:emerald_block', 4, 0.86, 0.10);
    }
  }
  add(0, 3, 8, 'minecraft:beacon', 4, 0.89, 0.08);

  // 圣殿四隅石英光柱
  for (const [cx, cz] of [[-4, 6], [4, 6], [-4, 10], [4, 10]]) {
    add(cx, 1, cz, 'minecraft:deepslate_bricks', 4, 0.85, 0.10);
    add(cx, 2, cz, 'minecraft:quartz_block', 4, 0.86, 0.10);
    add(cx, 3, cz, 'minecraft:quartz_block', 4, 0.87, 0.10);
    add(cx, 4, cz, 'minecraft:sf_capacitor', 4, 0.88, 0.10);
    add(cx, 5, cz, 'minecraft:quartz_block', 4, 0.89, 0.09);
  }

  // 云端科技穹拱（横跨中心空岛与北侧工坊上方，赋予史诗级轮廓）
  const archZ = -4;
  for (let x = -7; x <= 7; x++) {
    const h = Math.round(9.5 - (x * x) / 8.5);
    if (h >= 2) {
      add(x, h, archZ, Math.abs(x) <= 2 ? 'minecraft:lime_glass' : 'minecraft:quartz_block', 4, 0.87, 0.10);
      if (Math.abs(x) === 7) {
        for (let y = 1; y < h; y++) {
          add(x, y, archZ, 'minecraft:deepslate_bricks', 4, 0.85, 0.10);
        }
      }
    }
  }
  add(0, 10, archZ, 'minecraft:emerald_block', 4, 0.91, 0.07);

  // 4 座悬浮晶体能量尖塔（环绕空岛四周漂浮）
  const pylons = [
    [-12, 4, -8],
    [12, 5, -7],
    [-11, 4, 9],
    [11, 5, 9],
  ];
  for (const [px, py, pz] of pylons) {
    add(px, py - 2, pz, 'minecraft:obsidian', 4, 0.85, 0.10);
    add(px, py - 1, pz, 'minecraft:deepslate_bricks', 4, 0.86, 0.10);
    add(px, py, pz, 'minecraft:sf_capacitor', 4, 0.88, 0.09);
    add(px, py + 1, pz, 'minecraft:emerald_block', 4, 0.89, 0.08);
    add(px, py + 2, pz, 'minecraft:sf_capacitor', 4, 0.90, 0.08);
    add(px, py + 3, pz, 'minecraft:quartz_block', 4, 0.91, 0.07);
    add(px, py + 4, pz, 'minecraft:lime_glass', 4, 0.92, 0.06);
    for (const [dx, dz] of [[-1, 0], [1, 0], [0, -1], [0, 1]]) {
      add(px + dx, py, pz + dz, 'minecraft:deepslate_bricks', 4, 0.87, 0.09);
    }
  }

  return extra;
}
