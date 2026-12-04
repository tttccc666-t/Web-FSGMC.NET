<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$config = ContentStore::load();
$baseUrl = rtrim((string) ($config['site']['url'] ?? 'https://fsgmc.net'), '/');

renderSiteHeader($config, 'docs', '服务端插件对接文档');
?>

<main class="subpage-main">
  <div class="container">
    <div class="page-hero">
      <div>
        <h1>Minecraft 服务端插件对接文档</h1>
        <p>用于开发 Paper / Spigot / Folia 服务端桥接插件，实现游戏内绑定登录官网、实时推送 TPS / MSPT / 日活遥测数据及同步封禁记录。</p>
      </div>
      <a class="btn btn-sm" href="/admin/">前往后台获取 API Key ›</a>
    </div>

    <!-- 1. 鉴权规范 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.3rem;">1. 接口鉴权方式</h2>
      <p style="margin:0 0 12px;color:var(--text-secondary);font-size:0.9rem;">
        所有 <code>/api/plugin/*</code> 接口均仅接受 <code>POST</code> JSON 请求（UTF-8）。请在<strong>管理后台 → 插件接口密钥</strong>复制 <code>API Key</code>，并在 HTTP 请求头中携带：
      </p>
      <pre class="doc-pre">Authorization: Bearer fsg_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
Content-Type: application/json; charset=utf-8</pre>
      <p style="margin:0;color:var(--text-tertiary);font-size:0.82rem;">
        可选高阶安全加固：若同时携带 <code>X-FSGMC-Timestamp: &lt;unix秒&gt;</code> 与 <code>X-FSGMC-Signature: sha256=&lt;HMAC_SHA256(timestamp + "." + rawBody, hmac_secret)&gt;</code>，服务端将自动启用防重放与报文完整性签名校验。
      </p>
    </section>

    <!-- 2. 遥测上报接口 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.3rem;">2. 服务器遥测数据上报（日活 / TPS / MSPT / 负载）</h2>
      <p style="margin:0 0 8px;color:var(--text-secondary);font-size:0.9rem;">
        <strong>端点：</strong><code>POST <?= e($baseUrl) ?>/api/plugin/telemetry.php</code>（建议插件每 <code>60 秒</code> 异步上报一次）
      </p>
      <pre class="doc-pre">{
  "tps": 19.98,
  "tps_5m": 19.99,
  "tps_15m": 20.0,
  "mspt": 14.32,
  "online": 12,
  "max": 50,
  "dau": 38,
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
}</pre>
      <p style="margin:0;color:var(--text-tertiary);font-size:0.82rem;">
        说明：即使插件未自己持久化统计 <code>dau</code>（传 <code>0</code> 或省略），官网也会自动根据 <code>players</code> 数组中的独立玩家 UUID 按自然日去重累加今日日活（取两者较大值），并自动生成 24 小时 TPS/MSPT 曲线与 14 日活跃柱状图。
      </p>
    </section>

    <!-- 3. 玩家游戏内绑定与登录接口 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.3rem;">3. 玩家游戏内登录与绑定官网账号（支持两种交互）</h2>

      <h3 style="margin:16px 0 8px;font-size:1.02rem;">3.1 网页验证码确认：玩家在服内执行 <code>/web login &lt;CODE&gt;</code></h3>
      <p style="margin:0 0 8px;color:var(--text-secondary);font-size:0.88rem;">
        <strong>端点：</strong><code>POST <?= e($baseUrl) ?>/api/plugin/verify-code.php</code>
      </p>
      <pre class="doc-pre">// Request
{
  "code": "A7K9M2",
  "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
  "username": "Fsun_God",
  "island_level": 1280,
  "role": "player" // 可选: "player" | "mod" | "admin"
}

// Response (200 OK)
{
  "ok": true,
  "message": "已成功验证并绑定官网账号！请切回浏览器继续操作。",
  "player": { "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead", "username": "Fsun_God", "role": "player" }
}</pre>

      <h3 style="margin:20px 0 8px;font-size:1.02rem;">3.2 游戏内一键生成免密链接：玩家在服内执行 <code>/web</code></h3>
      <p style="margin:0 0 8px;color:var(--text-secondary);font-size:0.88rem;">
        <strong>端点：</strong><code>POST <?= e($baseUrl) ?>/api/plugin/login-link.php</code> — 返回有效期 5 分钟的一次性直登 URL，插件可将其包装为可点击聊天组件发给该玩家。
      </p>
      <pre class="doc-pre">// Request
{
  "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
  "username": "Fsun_God"
}

// Response (200 OK)
{
  "ok": true,
  "login_url": "<?= e($baseUrl) ?>/account.php?magic=8f92e1a4c0...",
  "expires_in": 300
}</pre>
    </section>

    <!-- 4. 封禁同步接口 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.3rem;">4. 封禁与解封同步接口</h2>
      <p style="margin:0 0 8px;color:var(--text-secondary);font-size:0.88rem;">
        <strong>端点：</strong><code>POST <?= e($baseUrl) ?>/api/plugin/bans.php</code>
      </p>
      <pre class="doc-pre">// 新增封禁 (expires_at 传 null 表示永久封禁，传 Unix 秒级时间戳表示临时封禁)
{
  "action": "ban",
  "target_uuid": "00000000-0000-0000-0000-000000000000",
  "target_name": "Griefer123",
  "reason": "使用飞行作弊客户端",
  "staff_name": "Fsun_God",
  "expires_at": null
}

// 解除封禁
{
  "action": "unban",
  "target_name": "Griefer123",
  "unban_reason": "申诉通过"
}</pre>
    </section>

    <!-- 5. Paper Java 21 异步对接参考代码 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.3rem;">5. Paper 插件（Java 21）极简对接示例</h2>
      <pre class="doc-pre">import java.net.URI;
import java.net.http.*;
import java.time.Duration;
import org.bukkit.Bukkit;
import org.bukkit.entity.Player;

public final class FsgmcWebBridge {
    private final HttpClient http = HttpClient.newBuilder()
        .connectTimeout(Duration.ofSeconds(5))
        .build();
    private final String baseUrl = "<?= e($baseUrl) ?>";
    private final String apiKey  = "在官网后台复制你的 fsg_live_... 密钥";

    public void postAsync(String endpoint, String jsonBody, java.util.function.Consumer&lt;String&gt; callback) {
        HttpRequest req = HttpRequest.newBuilder()
            .uri(URI.create(baseUrl + endpoint))
            .timeout(Duration.ofSeconds(6))
            .header("Authorization", "Bearer " + apiKey)
            .header("Content-Type", "application/json; charset=utf-8")
            .POST(HttpRequest.BodyPublishers.ofString(jsonBody))
            .build();

        http.sendAsync(req, HttpResponse.BodyHandlers.ofString())
            .thenAccept(res -&gt; { if (callback != null) callback.accept(res.body()); });
    }

    // 每 1200 ticks (60秒) 异步调用一次上报 TPS / MSPT / 在线玩家
    public void pushTelemetry() {
        double[] tps = Bukkit.getTPS();
        double mspt = Bukkit.getAverageTickTime();
        long memUsed = (Runtime.getRuntime().totalMemory() - Runtime.getRuntime().freeMemory()) / (1024 * 1024);
        long memMax  = Runtime.getRuntime().maxMemory() / (1024 * 1024);

        StringBuilder playersJson = new StringBuilder("[");
        boolean first = true;
        for (Player p : Bukkit.getOnlinePlayers()) {
            if (!first) playersJson.append(",");
            first = false;
            playersJson.append(String.format("{\"uuid\":\"%s\",\"name\":\"%s\"}",
                p.getUniqueId(), p.getName()));
        }
        playersJson.append("]");

        String payload = String.format(java.util.Locale.US,
            "{\"tps\":%.2f,\"tps_5m\":%.2f,\"tps_15m\":%.2f,\"mspt\":%.2f,\"online\":%d,\"max\":%d," +
            "\"memory_used_mb\":%d,\"memory_max_mb\":%d,\"version\":\"%s\",\"players\":%s}",
            Math.min(20.0, tps[0]), Math.min(20.0, tps[1]), Math.min(20.0, tps[2]),
            mspt, Bukkit.getOnlinePlayers().size(), Bukkit.getMaxPlayers(),
            memUsed, memMax, Bukkit.getName() + " " + Bukkit.getMinecraftVersion(), playersJson
        );
        postAsync("/api/plugin/telemetry.php", payload, null);
    }
}</pre>
    </section>
  </div>
</main>

<?php renderSiteFooter($config, false); ?>
