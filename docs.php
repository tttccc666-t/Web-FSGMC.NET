<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$config = ContentStore::load();
$baseUrl = rtrim((string) ($config['site']['url'] ?? 'https://fsgmc.net'), '/');

renderSiteHeader($config, 'docs', '服务端插件开发对接文档');
?>

<main class="subpage-main">
  <div class="container">
    <div class="page-hero">
      <div>
        <h1>服务端插件全生态对接文档</h1>
        <p>用于开发 Paper / Spigot / Folia 桥接插件。共提供 10 个双向接口，涵盖性能遥测、账号绑定、空岛排行、粘液进度、双向公告、全类型执纪、高光广播与远程发奖队列。</p>
      </div>
      <a class="btn btn-sm" href="/admin/">前往后台获取 API Key ›</a>
    </div>

    <!-- 接口总览目录 -->
    <section class="panel">
      <h2 style="margin:0 0 14px;font-size:1.2rem;">接口一览表</h2>
      <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>方法</th>
            <th>路径</th>
            <th>功能定位</th>
            <th>建议调用时机</th>
          </tr>
        </thead>
        <tbody>
          <tr><td><code>POST</code></td><td><code>/api/plugin/telemetry.php</code></td><td>上报 TPS / MSPT / 日活 DAU / 内存 / 区块 / 粘液负载</td><td>每 60s 异步定时任务</td></tr>
          <tr><td><code>POST</code></td><td><code>/api/plugin/verify-code.php</code></td><td>核销网页 6 位绑定验证码（<code>/web login &lt;CODE&gt;</code>）</td><td>玩家执行绑定指令时</td></tr>
          <tr><td><code>POST</code></td><td><code>/api/plugin/login-link.php</code></td><td>生成 5 分钟一次性免密直登链接（<code>/web</code>）</td><td>玩家执行免密登录指令时</td></tr>
          <tr><td><code>GET</code></td><td><code>/api/plugin/player-check.php</code></td><td>查询玩家是否绑定官网 + 幂等发放首次绑定礼包</td><td>玩家进服 / 领取绑定奖励时</td></tr>
          <tr><td><code>POST</code></td><td><code>/api/plugin/player-sync.php</code></td><td>单人或批量同步粘液研究解锁数、经济余额、点券、时长、称号</td><td>退服保存 / 每 5 分钟批量同步</td></tr>
          <tr><td><code>POST</code></td><td><code>/api/plugin/island-showcase.php</code></td><td>同步空岛排行榜（等级、岛主、成员、粘液机器数、Warp 状态）</td><td>空岛等级重算后 / 每 10 分钟</td></tr>
          <tr><td><code>POST</code></td><td><code>/api/plugin/bans.php</code></td><td>全类型处罚同步（<code>ban</code> / <code>unban</code> / <code>mute</code> / <code>unmute</code> / <code>kick</code> / <code>warn</code>）</td><td>监听处罚事件实时触发</td></tr>
          <tr><td><code>GET/POST</code></td><td><code>/api/plugin/announce.php</code></td><td><code>GET</code> 拉取官网公告轮播；<code>POST</code> 从服内直接发官网公告</td><td>服内定时轮播 / OP 指令发公告</td></tr>
          <tr><td><code>POST</code></td><td><code>/api/plugin/events.php</code></td><td>推送服内高光事件（解锁终局粘液奇点、空岛满级、全服里程碑）</td><td>达成特定成就事件时</td></tr>
          <tr><td><code>GET/POST</code></td><td><code>/api/plugin/pending-tasks.php</code><br><code>/api/plugin/ack-task.php</code></td><td>拉取官网下发的待执行指令/签到发奖队列，执行后幂等回执确认</td><td>每 10~15s 异步轮询拉取</td></tr>
        </tbody>
      </table>
      </div>
    </section>

    <!-- 1. 鉴权规范 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.25rem;">1. 统一鉴权与可选 HMAC 签名</h2>
      <p style="margin:0 0 12px;color:var(--text-secondary);font-size:0.9rem;">
        在 <strong>管理后台 → 插件接口密钥</strong> 获取 <code>API Key</code>，所有插件接口请求头携带：
      </p>
      <pre class="doc-pre">Authorization: Bearer fsg_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
Content-Type: application/json; charset=utf-8</pre>
      <p style="margin:0;color:var(--text-tertiary);font-size:0.82rem;">
        可选防重放签名：附加 <code>X-FSGMC-Timestamp: &lt;unix秒&gt;</code> 与 <code>X-FSGMC-Signature: sha256=&lt;HMAC_SHA256(ts + "." + rawBody, hmac_secret)&gt;</code>（<code>GET</code> 请求 <code>rawBody</code> 为空字符串 <code>""</code>）。
      </p>
    </section>

    <!-- 2. 性能遥测与日活 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.25rem;">2. 性能遥测与日活上报 · <code>POST /api/plugin/telemetry.php</code></h2>
      <pre class="doc-pre">{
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
}</pre>
    </section>

    <!-- 3. 账号绑定、登录与绑定礼包查询 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.25rem;">3. 玩家游戏内绑定、免密登录与绑定状态查询</h2>

      <h3 style="margin:14px 0 6px;font-size:1rem;">3.1 核销网页验证码 · <code>POST /api/plugin/verify-code.php</code></h3>
      <pre class="doc-pre">{ "code": "A7K9M2", "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead", "username": "Fsun_God", "role": "player" }</pre>

      <h3 style="margin:16px 0 6px;font-size:1rem;">3.2 生成免密直登链接 · <code>POST /api/plugin/login-link.php</code></h3>
      <pre class="doc-pre">{ "uuid": "932fb9ee-7736-3313-8ca8-17267d09bead", "username": "Fsun_God" }
// 返回: { "ok": true, "login_url": "<?= e($baseUrl) ?>/account.php?magic=...", "expires_in": 300 }</pre>

      <h3 style="margin:16px 0 6px;font-size:1rem;">3.3 查询官网绑定状态 &amp; 幂等发放首次绑定礼包 · <code>GET /api/plugin/player-check.php</code></h3>
      <p style="margin:0 0 8px;color:var(--text-secondary);font-size:0.86rem;">
        传入 <code>?uuid=&lt;UUID&gt;&amp;claim_bind_reward=1</code>：当玩家已完成官网绑定且从未领过奖励时，<code>grant_bind_reward</code> 将<strong>有且仅有一次</strong>返回 <code>true</code>，插件据此安全发放绑定奖励，绝不刷物品！
      </p>
      <pre class="doc-pre">GET <?= e($baseUrl) ?>/api/plugin/player-check.php?uuid=932fb9ee-7736-3313-8ca8-17267d09bead&amp;claim_bind_reward=1

// Response
{
  "ok": true,
  "exists": true,
  "web_bound": true,
  "bound_rewarded": true,
  "grant_bind_reward": true, // true 表示本次刚刚核销首次领奖资格，插件此时给玩家发礼包！
  "forum_posts_count": 3
}</pre>
    </section>

    <!-- 4. 玩家档案 & 空岛排行榜同步 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.25rem;">4. 粘液进度档案与空岛排行榜同步</h2>

      <h3 style="margin:14px 0 6px;font-size:1rem;">4.1 玩家粘液研究/经济/时长批量同步 · <code>POST /api/plugin/player-sync.php</code></h3>
      <pre class="doc-pre">{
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
}</pre>

      <h3 style="margin:16px 0 6px;font-size:1rem;">4.2 空岛排行榜与传送点同步 · <code>POST /api/plugin/island-showcase.php</code></h3>
      <pre class="doc-pre">{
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
}</pre>
    </section>

    <!-- 5. 处罚、公告、高光事件与指令派发队列 -->
    <section class="panel">
      <h2 style="margin:0 0 12px;font-size:1.25rem;">5. 处罚同步 · 双向公告 · 高光事件 · 远程指令队列</h2>

      <h3 style="margin:14px 0 6px;font-size:1rem;">5.1 全类型处罚同步 · <code>POST /api/plugin/bans.php</code></h3>
      <pre class="doc-pre">// action 支持: "ban" | "unban" | "mute" | "unmute" | "kick" | "warn"
{
  "action": "mute",
  "target_uuid": "00000000-0000-0000-0000-000000000000",
  "target_name": "Spammer",
  "reason": "公共频道刷屏",
  "staff_name": "Console",
  "expires_at": 1796400000
}</pre>

      <h3 style="margin:16px 0 6px;font-size:1rem;">5.2 双向公告拉取与发布 · <code>GET|POST /api/plugin/announce.php</code></h3>
      <pre class="doc-pre">// 服内拉取最新 3 条官网公告用于定时聊天栏轮播:
GET <?= e($baseUrl) ?>/api/plugin/announce.php?limit=3

// 服内管理员指令向官网直接推送新公告:
POST <?= e($baseUrl) ?>/api/plugin/announce.php
{ "tag": "EVENT", "title": "周末双倍粘液经验开启", "desc": "今晚 20:00 至周日晚全服研究经验翻倍！" }</pre>

      <h3 style="margin:16px 0 6px;font-size:1rem;">5.3 服内高光事件流上报 · <code>POST /api/plugin/events.php</code></h3>
      <pre class="doc-pre">{
  "event_type": "slimefun_endgame",
  "player_uuid": "932fb9ee-7736-3313-8ca8-17267d09bead",
  "player_name": "Fsun_God",
  "message": "Fsun_God 成功合成了第一枚【无尽奇点】！"
}</pre>

      <h3 style="margin:16px 0 6px;font-size:1rem;">5.4 官网 → 服务端远程指令/发奖队列 · <code>GET /api/plugin/pending-tasks.php</code> &amp; <code>POST /api/plugin/ack-task.php</code></h3>
      <pre class="doc-pre">// 1. 插件轮询待执行队列（可传当前在线玩家 UUID 过滤需在线执行的发奖任务）:
GET <?= e($baseUrl) ?>/api/plugin/pending-tasks.php?online_uuids=932fb9ee-7736-3313-8ca8-17267d09bead

// 返回示例:
{
  "ok": true,
  "tasks": [
    { "id": 12, "target_name": "Fsun_God", "task_type": "reward", "command": "sf give Fsun_God REINFORCED_ALLOY_INGOT 8", "require_online": true }
  ]
}

// 2. 插件在主线程调度执行完毕后回调确认（幂等防重发）:
POST <?= e($baseUrl) ?>/api/plugin/ack-task.php
{ "task_id": 12, "success": true, "message": "Executed OK" }</pre>
    </section>

    <div style="text-align:center;color:var(--text-tertiary);font-size:0.84rem;padding-top:12px;">
      仓库根目录同时附带完整 Markdown 版文档与 Java 21 Paper 插件源码骨架（<code>PLUGIN_API.md</code>）。
    </div>
  </div>
</main>

<?php renderSiteFooter($config, false); ?>
