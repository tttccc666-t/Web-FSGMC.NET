# FSGMC.NET — 粘液空岛 Minecraft 服务器全栈官网

> **FSGMC.NET (FSGMC)** 官方开源网站 —— 集 **烘焙 AO 体素 3D 滚动画幕**、**原生玩家社区（论坛）**、**封禁公示**、**TPS/MSPT/日活实时监控大屏**、**游戏内免密绑定登录** 与 **PHP 管理后台** 于一体的轻量全栈 Minecraft 官网系统。

- 在线访问：https://fsgmc.net
- 游戏地址：`fsgmc.net`（Java Edition）
- 服务端插件对接文档：[`PLUGIN_API.md`](./PLUGIN_API.md)（线上版：`/docs.php`）
- 开源协议：[MIT License](./LICENSE)

---

## 页面与核心模块

| 路由 | 模块说明 |
| :--- | :--- |
| `/` ([`index.php`](./index.php)) | **官网首页**：顶部 400vh Sticky 演进剧场（随滚动平滑切换多幕文案 + 定轴稳拍 3D 空岛发展）、实时脉搏条、粘液生态、公告与社区预览、底部 3D 全景自由预览 |
| `/community.php` | **内置玩家社区**：支持分类筛选、主题发布、楼层回复、置顶管理与 Minecraft 像素头像展示（无需外接第三方论坛） |
| `/status.php` | **运行监控大屏**：实时与 24 小时 **TPS / MSPT** 趋势折线图、近 14 日 **DAU（日活跃玩家）** 柱状图、JVM 内存/区块/粘液机器负载 |
| `/banlist.php` | **内置封禁公示**：支持关键词搜索与状态筛选，可由管理后台手动登记或由服务端插件实时同步 |
| `/account.php` | **玩家中心与游戏内绑定**：支持 `/web login <验证码>` 自动轮询登录、`/web` 一次性免密链接直登及网页独立密码设置 |
| `/docs.php` | **服务端插件接口文档**：完整 REST 接口说明与 Paper Java 21 异步对接参考代码 |
| `/admin/` | **全站管理后台**：可视化管理公告、社区帖子、封禁公示、服务端插件 API Key 及全站文案 |

---

## 技术亮点

- **零塑料感原版体素 3D 渲染**：
  - 纯 PHP Sponge Schematic (`.schem` v2/v3) 解析器读取真实初始空岛 [`normalisland1.schem`](./assets/schematics/normalisland1.schem)。
  - 参考 [Faraway24/MinecraftSchematicEditor](https://github.com/Faraway24/MinecraftSchematicEditor)，采用纯哑光 `MeshLambertMaterial` + **24 顶点 4 角邻接环境光遮蔽（AO）与原版 6 面方向光烘焙**，彻底消除廉价高光塑料感。
- **开箱即用 SQLite WAL 存储**：
  - 首次访问自动建表迁移（`storage/data/fsgmc.sqlite`），无需额外部署 MySQL/Redis。
  - 所有账号密码哈希、插件 API Key 与动态数据均存于 `storage/data/`（已在 `.gitignore` 排除，并通过服务器规则禁止外部访问）。

---

## 部署指南

1. **环境要求**：PHP `>= 8.1`（启用 `pdo_sqlite`、`sqlite3`、`zlib`、`mbstring`、`json`），Nginx 或 Apache。
2. **目录权限**：
   ```bash
   mkdir -p storage/cache storage/data
   chown -R www:www storage
   ```
3. **安全配置（Nginx）**：确保禁止外部直接访问 `/storage/`、`/src/`、`/config/` 目录（宝塔面板可放入站点扩展配置）：
   ```nginx
   location ~* ^/(storage|src|config|includes)/ {
       return 404;
   }
   ```
4. **初始化后台与获取插件密钥**：
   访问 `/admin/` 初始化管理员账号，在「插件接口密钥」页复制 `API Key`，参照 [`PLUGIN_API.md`](./PLUGIN_API.md) 接入 Minecraft 服务端插件即可。

---

## 开源协议

本项目采用 **[MIT License](./LICENSE)** 开源。

> *Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft.*
