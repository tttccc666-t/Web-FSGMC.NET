# FSGMC.NET 服务端插件全生态对接文档 (Plugin Bridge API v2)

本文档提供 **FSGMC.NET** 官网全部 **10 个服务端插件接口** 的完整规范与 Paper Java 21 参考实现。

---

## 接口总览

| 方法 | 接口路径 | 说明 |
| :--- | :--- | :--- |
| `POST` | `/api/plugin/telemetry.php` | 上报实时 TPS (1m/5m/15m)、MSPT、日活 DAU、内存、区块、实体、粘液活跃机器数 |
| `POST` | `/api/plugin/verify-code.php` | 核销网页端生成的 6 位绑定验证码（对应游戏内 `/web login <CODE>`） |
| `POST` | `/api/plugin/login-link.php` | 生成 5 分钟有效的一次性免密登录链接（对应游戏内 `/web`） |
| `GET` | `/api/plugin/player-check.php` | 查询玩家官网绑定状态、论坛发帖数，并支持幂等核销发放「首次绑定官网礼包」 |
| `POST` | `/api/plugin/player-sync.php` | 单人或批量同步玩家粘液科技解锁数、空岛等级、金币、点券、在线时长、称号 |
| `POST` | `/api/plugin/island-showcase.php` | 同步全服空岛排行榜（岛名、岛主、队员、空岛等级、粘液机器数、开放传送状态） |
| `POST` | `/api/plugin/bans.php` | 同步全类型执纪记录（`ban` / `unban` / `mute` / `unmute` / `kick` / `warn`） |
| `GET` / `POST` | `/api/plugin/announce.php` | `GET` 拉取官网最新公告在服内定时轮播；`POST` 从服内直接向官网发布新公告 |
| `POST` | `/api/plugin/events.php` | 上报服内高光里程碑事件（解锁无尽奇点、空岛满级等，展示于官网动态榜单） |
| `GET` / `POST` | `/api/plugin/pending-tasks.php`<br>`/api/plugin/ack-task.php` | 拉取官网下发的远程指令/发奖任务队列，服内执行后回调 `ack-task.php` 幂等确认 |

---

## 1. 鉴权请求头

在官网 **`/admin/` → 插件接口密钥** 复制 `API Key`（形如 `fsg_live_...`）：

```http
Authorization: Bearer fsg_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
Content-Type: application/json; charset=utf-8
```

可选防重放签名加固：
- `X-FSGMC-Timestamp`: 当前 Unix 秒级时间戳（允许 ±300s 误差）
- `X-FSGMC-Signature`: `sha256=` + `HMAC_SHA256(timestamp + "." + rawBody, hmac_secret)`（`GET` 请求 `rawBody` 为空字符串 `""`）

---

## 2. 各接口请求与响应格式

### 2.1 遥测上报 `POST /api/plugin/telemetry.php`

```json
{
  "tps": 19.98,
  "tps_5m": 19.99,
  "tps_15m": 20.0,
  "mspt": 13.85,
  "online": 14,
  "max": 50,
  "dau": 42,
  "memory_used_mb": 6144,
  "memory_max_mb": 12288,
  "chunks": 1420,
  "entities": 890,
  "slimefun_tickers": 310,
  "version": "Paper 1.21.4",
  "players": [
    { "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead", "name": "Fsun_God", "island_level": 1280 }
  ]
}
```

### 2.2 验证码绑定核销 `POST /api/plugin/verify-code.php`

```json
{
  "code": "A7K9M2",
  "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
  "username": "Fsun_God",
  "role": "player"
}
```

### 2.3 免密登录直链 `POST /api/plugin/login-link.php`

```json
{
  "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
  "username": "Fsun_God"
}
```

### 2.4 玩家绑定查询与首次绑定礼包核销 `GET /api/plugin/player-check.php`

```http
GET /api/plugin/player-check.php?uuid=932fb9ee-7736-3313-8ca8-17267d09bead&claim_bind_reward=1
```

响应中当 `grant_bind_reward === true` 时（原子更新，永不重复触发），插件向玩家发放绑定奖励。

### 2.5 玩家粘液/经济进度同步 `POST /api/plugin/player-sync.php`

```json
{
  "players": [
    {
      "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
      "username": "Fsun_God",
      "island_level": 25600,
      "sf_researches": 382,
      "sf_total": 410,
      "balance": 1580000.5,
      "points": 1200,
      "playtime_minutes": 8640,
      "prefix": "终局工匠"
    }
  ]
}
```

### 2.6 空岛排行榜同步 `POST /api/plugin/island-showcase.php`

```json
{
  "islands": [
    {
      "island_id": "bskyblock_001",
      "island_name": "翡翠量子矩阵号",
      "owner_uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
      "owner_name": "Fsun_God",
      "members": ["ToolPlayer"],
      "island_level": 25600,
      "sf_machines": 480,
      "warp_enabled": true,
      "biome": "PLAINS",
      "description": "全自动无尽奇点产线开放参观"
    }
  ]
}
```

### 2.7 全类型处罚同步 `POST /api/plugin/bans.php`

- `action` 支持：`"ban"` | `"unban"` | `"mute"` | `"unmute"` | `"kick"` | `"warn"`

```json
{
  "action": "ban",
  "target_uuid": "00000000-0000-0000-0000-000000000000",
  "target_name": "Griefer123",
  "reason": "使用作弊客户端",
  "staff_name": "Console",
  "expires_at": null
}
```

### 2.8 双向公告同步 `GET | POST /api/plugin/announce.php`

- 拉取官网公告：`GET /api/plugin/announce.php?limit=5`
- 推送新公告：`POST /api/plugin/announce.php` Body: `{"tag":"EVENT","title":"活动标题","desc":"活动详情"}`

### 2.9 服内高光事件流 `POST /api/plugin/events.php`

```json
{
  "event_type": "slimefun_endgame",
  "player_uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
  "player_name": "Fsun_God",
  "message": "Fsun_God 成功合成了全服第一枚【无尽奇点】！"
}
```

### 2.10 远程指令与发奖队列 `GET /api/plugin/pending-tasks.php` & `POST /api/plugin/ack-task.php`

1. 轮询待执行任务：`GET /api/plugin/pending-tasks.php?online_uuids=<逗号分隔当前在线UUID>`
2. 主线程执行 `command` 后回执：`POST /api/plugin/ack-task.php` Body: `{"task_id": 12, "success": true, "message": "OK"}`

---

## 3. Paper (Java 21) 异步桥接参考实现

```java
package net.fsgmc.webbridge;

import java.net.URI;
import java.net.http.*;
import java.time.Duration;
import java.util.function.BiConsumer;

public final class FsgmcApiClient {
    private final HttpClient http = HttpClient.newBuilder()
        .connectTimeout(Duration.ofSeconds(5))
        .build();
    private final String baseUrl;
    private final String apiKey;

    public FsgmcApiClient(String baseUrl, String apiKey) {
        this.baseUrl = baseUrl.replaceAll("/+$", "");
        this.apiKey = apiKey;
    }

    public void postAsync(String endpoint, String jsonBody, BiConsumer<Integer, String> callback) {
        HttpRequest req = HttpRequest.newBuilder()
            .uri(URI.create(baseUrl + endpoint))
            .timeout(Duration.ofSeconds(6))
            .header("Authorization", "Bearer " + apiKey)
            .header("Content-Type", "application/json; charset=utf-8")
            .POST(HttpRequest.BodyPublishers.ofString(jsonBody))
            .build();

        http.sendAsync(req, HttpResponse.BodyHandlers.ofString())
            .thenAccept(res -> { if (callback != null) callback.accept(res.statusCode(), res.body()); });
    }

    public void getAsync(String endpointWithQuery, BiConsumer<Integer, String> callback) {
        HttpRequest req = HttpRequest.newBuilder()
            .uri(URI.create(baseUrl + endpointWithQuery))
            .timeout(Duration.ofSeconds(6))
            .header("Authorization", "Bearer " + apiKey)
            .GET()
            .build();

        http.sendAsync(req, HttpResponse.BodyHandlers.ofString())
            .thenAccept(res -> { if (callback != null) callback.accept(res.statusCode(), res.body()); });
    }
}
```
