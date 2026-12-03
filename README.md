# FSGMC.NET — 粘液空岛 Minecraft 服务器官网

> **FSGMC.NET (FSGMC)** 官方开源网站 —— 采用 Apple 极简大留白排版，将真实 `.schem` 初始空岛与随滚动不断演化的 3D 场景作为静默背景，并内置纯 PHP 实时状态后端与可视化管理后台。

- 在线访问：https://fsgmc.net
- 游戏地址：`fsgmc.net`（Java Edition）
- 管理后台：`/admin/`（首次访问自动进入管理员初始化向导）
- 开源协议：[MIT License](./LICENSE)

---

## 核心特性

- **Apple 极简大留白 UI**
  - 放弃冗杂圆角毛玻璃气泡，改用通栏极细顶栏、开放式留白视窗、平直哑光分区与 1px 极细分割线排版。
  - 二号标题（`<h2>`）中的 **「粘液科技」** 自动呈现粗体流动呼吸感绿色渐变动画。
- **静默演进的 3D 粘液空岛背景（支持底部开启自由预览）**
  - 纯 PHP Sponge Schematic v2 / v3 解析器 [`src/SchematicParser.php`](./src/SchematicParser.php) 直接读取 `assets/schematics/normalisland1.schem`，替换 `.schem` 文件即可自动生效。
  - 参考 [Faraway24/MinecraftSchematicEditor](https://github.com/Faraway24/MinecraftSchematicEditor) 的像素方块质感，基于本地托管 Three.js + 程序化 16×16 材质构建随滚动自动运镜、逐步发展的空岛背景。
  - 滚动浏览全程无遮挡 HUD，页面底部提供 **「预览空岛 3D 全景」** 入口，可隐藏页面自由拖拽旋转、缩放并拖动进度条欣赏空岛演化。
- **内置轻量安全管理后台（`/admin/`）**
  - 支持直接在线增删改与排序：**公告动态**、**首屏与留白标语**、**服务器连接与查询设置**、**核心特色**、**粘液附属生态**、**新手步骤**、**常用指令**、**社区公约**、**社区入口**。
  - 支持一键清理状态/空岛缓存、修改管理员密码与恢复默认配置。
  - 后台账号凭据与自定义内容以 PHP 文件形式存于 `storage/data/`（已加入 `.gitignore`），确保开源仓库零密码泄露且外部 HTTP 无法读取。
- **纯 PHP Minecraft 实时状态后端（支持 SRV 记录）**
  - [`src/MinecraftPing.php`](./src/MinecraftPing.php) 实现 SLP 1.7+ 协议，自动解析 `_minecraft._tcp.<host>` SRV 记录，内置本地文件缓存。

---

## 目录结构

```text
Web-FSGMC.NET/
├── index.php                          # 官网主入口
├── 404.html                           # 统一风格 404 页面
├── admin/
│   ├── index.php                      # 管理后台（首次访问初始化管理员 + 可视化编辑器）
│   └── api.php                        # 后台 JSON API（Session + CSRF 保护）
├── config/
│   └── server.php                     # 默认站点配置（可被后台修改覆盖）
├── src/
│   ├── ContentStore.php               # 默认配置与后台动态数据合并/持久化层
│   ├── AdminAuth.php                  # 管理员认证、CSRF、初始化与防爆破限流
│   ├── SchematicParser.php            # 纯 PHP Sponge Schematic (.schem v2/v3) 解析器
│   └── MinecraftPing.php              # 纯 PHP Minecraft SLP 实时状态查询
├── api/
│   ├── status.php                     # JSON 接口：服务器实时在线状态
│   └── island.php                     # JSON 接口：初始空岛方块结构数据
├── assets/
│   ├── css/style.css                  # Apple 极简排版样式与呼吸渐变动画
│   ├── js/                            # Three.js 场景、材质、演进蓝图与交互逻辑
│   ├── schematics/normalisland1.schem # 初始空岛 Schematic 文件
│   └── vendor/three/                  # 本地托管 Three.js ES 模块
├── storage/                           # 运行时缓存与后台数据（已在 .gitignore 忽略）
├── LICENSE                            # MIT 开源协议
└── README.md
```

---

## 快速部署

1. **环境要求**：PHP `>= 8.1`（启用 `zlib`、`json`、`mbstring`），Nginx 或 Apache。
2. **设置存储目录权限**（以宝塔面板 `www` 用户为例）：
   ```bash
   mkdir -p storage/cache storage/data
   chown -R www:www storage
   ```
3. **初始化管理后台**：部署完成后访问 `https://你的域名/admin/`，按提示设置初始管理员用户名与密码（至少 8 位），即可随时在后台编辑公告、文案与服务器配置。
4. **替换初始空岛**：将新的 `.schem` 放入 `assets/schematics/` 并在 `config/server.php` 更新路径即可。

---

## 致谢与协议

- 3D 方块渲染思路参考：[Faraway24/MinecraftSchematicEditor](https://github.com/Faraway24/MinecraftSchematicEditor)
- 3D 引擎：[Three.js](https://threejs.org/)（MIT License）
- 开源协议：**[MIT License](./LICENSE)**

> *Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft.*
