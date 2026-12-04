# FSGMC.NET 服务端插件对接文档 (Plugin Bridge API)

本文档用于开发 **Paper / Spigot / Folia** 服务端配套插件，将 Minecraft 游戏服务器与 FSGMC.NET 官网深度打通：

1. **游戏内免密绑定与登录官网账号**（支持 `/web login <CODE>` 验证码确认 与 `/web` 一次性免密直登链接）
2. **服务器实时遥测数据上报**（TPS、MSPT、日活跃玩家 DAU、在线列表、内存、区块、实体、粘液科技活跃机器数）
3. **封禁处罚实时同步**（与官网 `/banlist.php` 自动同步封禁与解封）

---

## 1. 鉴权规范

进入官网管理后台 **`https://fsgmc.net/admin/` → 插件接口密钥**，获取自动生成的 `API Key`（形如 `fsg_live_...`）。

所有插件接口均为 `POST` JSON 请求，需携带请求头：

```http
Authorization: Bearer fsg_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
Content-Type: application/json; charset=utf-8
```

### 可选进阶：HMAC-SHA256 报文签名与防重放

若插件额外附带以下两个请求头，官网会自动校验时间戳（±300 秒内有效）与 HMAC 签名：

```http
X-FSGMC-Timestamp: 1796350000
X-FSGMC-Signature: sha256=<hex(HMAC_SHA256(timestamp + "." + rawJsonBody, hmac_secret))>
```

---

## 2. 接口明细

### 2.1 遥测数据上报（日活 / TPS / MSPT / 世界负载）

- **Endpoint**: `POST /api/plugin/telemetry.php`
- **推荐频率**: 每 `60 秒`（`1200 ticks`）异步上报一次

#### 请求 JSON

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
    {
      "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
      "name": "Fsun_God",
      "island_level": 1280,
      "playtime_minutes": 4320
    }
  ]
}
```

> **日活（DAU）自动去重机制**：即使插件不自行存储每日独立玩家数（`dau` 传 `0` 或省略），官网也会根据 `players` 列表中的玩家 UUID 按自然日自动去重统计今日 DAU，并保留 24 小时趋势曲线与近 14 天日活历史。

#### 成功响应 (`200 OK`)

```json
{
  "ok": true,
  "data": {
    "recorded_at": 1796350000,
    "dau": 42,
    "tps": 19.98,
    "mspt": 13.85,
    "online": 14
  }
}
```

---

### 2.2 玩家绑定验证（网页发起验证码 → 服内输入 `/web login <CODE>`）

当玩家在官网 `/account.php` 点击「获取游戏内绑定验证码」后，网页会展示 6 位大写验证码并轮询状态。玩家在服务器内输入 `/web login <CODE>` 时，插件调用此接口：

- **Endpoint**: `POST /api/plugin/verify-code.php`

#### 请求 JSON

```json
{
  "code": "A7K9M2",
  "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
  "username": "Fsun_God",
  "island_level": 1280,
  "playtime_minutes": 4320,
  "role": "player"
}
```

- `role`（可选）：`"player"`（默认）| `"mod"` | `"admin"`（若玩家拥有 OP 权限可传 `"admin"`，即可获得社区管理权限）。

#### 成功响应 (`200 OK`)

```json
{
  "ok": true,
  "message": "已成功验证并绑定官网账号！请切回浏览器继续操作。",
  "player": {
    "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
    "username": "Fsun_God",
    "role": "player"
  }
}
```

插件只需将 `message` 发送给该玩家，玩家切回浏览器即已自动完成登录。

---

### 2.3 游戏内一键生成免密登录链接（服内直接输入 `/web`）

当玩家直接在服内输入 `/web`（不带参数）时，插件调用此接口获取有效期 5 分钟的一次性免密直登链接，并以可点击聊天消息发给玩家：

- **Endpoint**: `POST /api/plugin/login-link.php`

#### 请求 JSON

```json
{
  "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
  "username": "Fsun_God"
}
```

#### 成功响应 (`200 OK`)

```json
{
  "ok": true,
  "login_url": "https://fsgmc.net/account.php?magic=8f92e1a4c0...",
  "token": "8f92e1a4c0...",
  "expires_in": 300
}
```

---

### 2.4 封禁与解封实时同步

当服内触发封禁或解封事件时，插件调用此接口即可同步至官网 `/banlist.php`：

- **Endpoint**: `POST /api/plugin/bans.php`

#### 新增封禁

```json
{
  "action": "ban",
  "target_uuid": "00000000-0000-0000-0000-000000000000",
  "target_name": "Griefer123",
  "reason": "使用作弊客户端",
  "staff_name": "Fsun_God",
  "expires_at": null
}
```

- `expires_at`：传 `null` 为永久封禁；临时封禁则传到期时刻的 **Unix 秒级时间戳**。

#### 解除封禁

```json
{
  "action": "unban",
  "target_name": "Griefer123",
  "unban_reason": "申诉通过"
}
```

---

## 3. Paper 插件（Java 21）完整参考代码

```java
package net.fsgmc.webbridge;

import net.kyori.adventure.text.Component;
import net.kyori.adventure.text.event.ClickEvent;
import net.kyori.adventure.text.format.NamedTextColor;
import org.bukkit.Bukkit;
import org.bukkit.command.Command;
import org.bukkit.command.CommandSender;
import org.bukkit.entity.Player;
import org.bukkit.plugin.java.JavaPlugin;

import java.net.URI;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.time.Duration;
import java.util.Locale;

public final class FsgmcWebBridgePlugin extends JavaPlugin {

    private final HttpClient http = HttpClient.newBuilder()
        .connectTimeout(Duration.ofSeconds(5))
        .build();

    private String baseUrl;
    private String apiKey;

    @Override
    public void onEnable() {
        saveDefaultConfig();
        this.baseUrl = getConfig().getString("web.url", "https://fsgmc.net").replaceAll("/+$", "");
        this.apiKey  = getConfig().getString("web.api-key", "");

        // 每 60 秒异步推送一次服务器遥测数据
        Bukkit.getScheduler().runTaskTimer(this, this::collectAndSendTelemetry, 100L, 1200L);
    }

    private void postJsonAsync(String path, String json, java.util.function.BiConsumer<Integer, String> cb) {
        HttpRequest req = HttpRequest.newBuilder()
            .uri(URI.create(baseUrl + path))
            .timeout(Duration.ofSeconds(6))
            .header("Authorization", "Bearer " + apiKey)
            .header("Content-Type", "application/json; charset=utf-8")
            .POST(HttpRequest.BodyPublishers.ofString(json))
            .build();

        http.sendAsync(req, HttpResponse.BodyHandlers.ofString())
            .thenAccept(res -> {
                if (cb != null) cb.accept(res.statusCode(), res.body());
            });
    }

    private void collectAndSendTelemetry() {
        // 在主线程快照轻量指标，随后异步发送 HTTP
        double[] tps = Bukkit.getTPS();
        double mspt = Bukkit.getAverageTickTime();
        int chunks = Bukkit.getWorlds().stream().mapToInt(w -> w.getLoadedChunks().length).sum();
        int entities = Bukkit.getWorlds().stream().mapToInt(w -> w.getEntityCount()).sum();
        long memUsed = (Runtime.getRuntime().totalMemory() - Runtime.getRuntime().freeMemory()) / (1024 * 1024);
        long memMax  = Runtime.getRuntime().maxMemory() / (1024 * 1024);

        StringBuilder players = new StringBuilder("[");
        boolean first = true;
        for (Player p : Bukkit.getOnlinePlayers()) {
            if (!first) players.append(",");
            first = false;
            players.append(String.format("{\"uuid\":\"%s\",\"name\":\"%s\"}", p.getUniqueId(), p.getName()));
        }
        players.append("]");

        String body = String.format(Locale.US,
            "{\"tps\":%.2f,\"tps_5m\":%.2f,\"tps_15m\":%.2f,\"mspt\":%.2f," +
            "\"online\":%d,\"max\":%d,\"memory_used_mb\":%d,\"memory_max_mb\":%d," +
            "\"chunks\":%d,\"entities\":%d,\"version\":\"%s\",\"players\":%s}",
            Math.min(20.0, tps[0]), Math.min(20.0, tps[1]), Math.min(20.0, tps[2]), mspt,
            Bukkit.getOnlinePlayers().size(), Bukkit.getMaxPlayers(),
            memUsed, memMax, chunks, entities,
            Bukkit.getName() + " " + Bukkit.getMinecraftVersion(), players
        );

        postJsonAsync("/api/plugin/telemetry.php", body, null);
    }

    @Override
    public boolean onCommand(CommandSender sender, Command cmd, String label, String[] args) {
        if (!(sender instanceof Player player)) {
            sender.sendMessage("仅限玩家执行该指令。");
            return true;
        }

        String role = player.isOp() ? "admin" : "player";

        // /web login <CODE>
        if (args.length >= 2 && args[0].equalsIgnoreCase("login")) {
            String code = args[1].replaceAll("[^A-Za-z0-9]", "");
            String json = String.format(
                "{\"code\":\"%s\",\"uuid\":\"%s\",\"username\":\"%s\",\"role\":\"%s\"}",
                code, player.getUniqueId(), player.getName(), role
            );
            postJsonAsync("/api/plugin/verify-code.php", json, (status, resp) -> {
                if (status == 200) {
                    player.sendMessage(Component.text("✓ 已成功验证并绑定 FSGMC.NET 官网账号！请切回浏览器。", NamedTextColor.GREEN));
                } else {
                    player.sendMessage(Component.text("✗ 验证失败：验证码无效或已过期。", NamedTextColor.RED));
                }
            });
            return true;
        }

        // /web -> 生成一次性免密链接
        String json = String.format(
            "{\"uuid\":\"%s\",\"username\":\"%s\",\"role\":\"%s\"}",
            player.getUniqueId(), player.getName(), role
        );
        postJsonAsync("/api/plugin/login-link.php", json, (status, resp) -> {
            if (status == 200 && resp.contains("\"login_url\"")) {
                String url = resp.replaceAll(".*\"login_url\"\\s*:\\s*\"([^\"]+)\".*", "$1").replace("\\/", "/");
                player.sendMessage(
                    Component.text("[点击此处免密进入 FSGMC.NET 官网个人中心（5分钟内有效）]", NamedTextColor.AQUA)
                        .clickEvent(ClickEvent.openUrl(url))
                );
            } else {
                player.sendMessage(Component.text("生成登录链接失败，请稍后重试。", NamedTextColor.RED));
            }
        });
        return true;
    }
}
```
