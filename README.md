# FSGMC.NET — 粘液空岛 Minecraft 服务器官网

> **FSGMC.NET (FSGMC)** 官方开源网站 —— 以真实 `.schem` 初始空岛结构为起点，结合 **Three.js 滚动演化运镜** 与 **PHP 实时状态后端** 打造的高级简约风粘液科技（Slimefun）空岛服务器官网。

- 在线访问：https://fsgmc.net
- 游戏地址：`fsgmc.net`（Java Edition）
- 开源协议：[MIT License](./LICENSE)

---

## 核心特性

- **真实 `.schem` 初始空岛解析（PHP 后端）**
  - 内置纯 PHP Sponge Schematic v2 / v3（GZip + NBT + VarInt）解析器 [`src/SchematicParser.php`](./src/SchematicParser.php)，直接读取 `assets/schematics/normalisland1.schem` 并生成带 `mtime` 校验的本地 JSON 缓存。
  - 替换 `.schem` 文件即可自动更新首屏初始空岛结构，无需前端重新构建。
- **随滚动不断运镜与演化的 3D 粘液空岛**
  - 基于 Three.js + 程序化 16×16 像素风 Minecraft 材质（`NearestFilter`，参考 [Faraway24/MinecraftSchematicEditor](https://github.com/Faraway24/MinecraftSchematicEditor) 渲染思路），零外部贴图依赖，国内访问瞬时加载。
  - 5 幕电影级 `CatmullRomCurve3` 运镜与可逆建造演化：
    1. **Phase 01 · 初始空岛**：忠实呈现原始 `normalisland1.schem`（橡树、宝箱、告示牌、火把、蛛网、倒置石梯与半砖）
    2. **Phase 02 · 开荒农耕**：东翼橡木平台、圆石刷石机（水 + 岩浆）、灌溉小麦农田、工作台与熔炉
    3. **Phase 03 · 粘液启蒙**：西翼石砖工坊、粘液多方块机器、冶炼炉烟囱、基础太阳能排与储能电容
    4. **Phase 04 · 货运电网**：能量连桥、北侧悬浮反应堆卫星岛、双翼高阶太阳能阵列与货运节点
    5. **Phase 05 · 粘液穹顶**：南侧石英深板岩圣殿、绿宝石信标光柱、云端穹拱与四角悬浮能量尖塔
  - 支持右下角一键切换 **「纯净 3D 观赏模式」**，隐藏界面并自由鼠标拖拽旋转、滚轮缩放欣赏空岛。
- **纯 PHP Minecraft 实时状态查询（支持 SRV 记录）**
  - [`src/MinecraftPing.php`](./src/MinecraftPing.php) 实现标准 SLP 1.7+ 协议，自动解析 `_minecraft._tcp.<host>` SRV 记录，获取实时在线人数、玩家列表、服务端版本、MOTD 与延迟，并带本地缓存防止高频穿透。
- **高级简约暗色玻璃拟态 UI**
  - 针对二号标题（`<h2>`）中的 **「粘液科技」** 专属设计了粗体流动呼吸感绿色渐变动画。
  - 集成 Minecraft 官网完整功能模块：一键复制 IP、实时状态栏、快速加入弹窗、粘液附属介绍、指令一键复制、社区公约、服务器公告与社区传送门。
- **零构建部署**
  - 后端纯 PHP 8.1+，前端原生 ES Modules + 本地托管 `Three.js`，丢进 Nginx/Apache + PHP 环境即可直接上线运行。

---

## 目录结构

```text
Web-FSGMC.NET/
├── index.php                          # 官网主入口（服务端预载配置与初始空岛数据）
├── 404.html                           # 统一风格 404 页面
├── config/
│   └── server.php                     # 服务器核心配置（IP、文案、附属、指令、公告、社区链接）
├── src/
│   ├── SchematicParser.php            # 纯 PHP Sponge Schematic (.schem v2/v3) NBT 解析器
│   └── MinecraftPing.php              # 纯 PHP Minecraft SLP 实时状态查询（支持 SRV 与缓存）
├── api/
│   ├── status.php                     # JSON 接口：服务器实时在线状态
│   └── island.php                     # JSON 接口：初始空岛方块结构数据
├── assets/
│   ├── css/style.css                  # 高级简约玻璃拟态样式与粘液科技呼吸渐变动画
│   ├── js/
│   │   ├── app.js                     # 前端交互、状态轮询、复制与观赏模式控制
│   │   ├── scene.js                   # Three.js 场景、灯光、运镜曲线与交互渲染器
│   │   ├── textures.js                # 16×16 像素风程序化 Minecraft 方块材质库
│   │   └── islandEvolution.js         # 5 阶段粘液空岛演化建筑蓝图生成器
│   ├── schematics/
│   │   └── normalisland1.schem        # 初始空岛 WorldEdit / Sponge Schematic 文件
│   └── vendor/three/                  # 本地托管的 Three.js ES 模块（免 CDN 延迟）
├── storage/
│   └── cache/                         # 运行时缓存目录（已在 .gitignore 忽略）
├── LICENSE                            # MIT 开源协议
└── README.md
```

---

## 快速配置与部署

### 环境要求

- PHP `>= 8.1`（需启用 `zlib`、`json` 扩展；已兼容 PHP 8.4）
- Nginx 或 Apache（推荐配置规则禁止外部访问 `.git`、`storage/` 等内部目录）

### 1. 克隆项目

```bash
git clone git@github.com:tttccc666-t/Web-FSGMC.NET.git
cd Web-FSGMC.NET
```

### 2. 配置目录权限

确保 Web 运行用户（例如宝塔面板默认 `www`）对缓存目录有写入权限：

```bash
mkdir -p storage/cache
chown -R www:www storage
```

### 3. 自定义服务器信息

编辑 [`config/server.php`](./config/server.php) 即可修改：

- 服务器名称、连接地址 `server.address`、SRV 查询开关与缓存时长
- 服务器特色、5 阶段介绍文案、粘液附属列表
- 新手步骤、常用快捷指令、服务器公约、公告与 QQ 群/论坛链接

### 4. 替换初始空岛 `.schem`

将你的 Sponge Schematic（`.schem` v2/v3）文件放入 `assets/schematics/`，并在 `config/server.php` 中更新 `schematic.path` 即可，缓存会在文件修改时间变更后自动刷新。

---

## 致谢

- 3D 方块渲染思路参考：[Faraway24/MinecraftSchematicEditor](https://github.com/Faraway24/MinecraftSchematicEditor)
- 3D 图形引擎：[Three.js](https://threejs.org/)（MIT License）
- 玩法生态：Minecraft、BSkyBlock 与 Slimefun 开源社区

---

## 开源协议

本项目采用 **[MIT License](./LICENSE)** 开源，你可以自由使用、修改、二次开发或用于自己的 Minecraft 服务器官网，只需保留原始版权与许可声明即可。

> *Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft.*
