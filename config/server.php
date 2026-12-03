<?php
declare(strict_types=1);

/**
 * FSGMC.NET 官网默认配置文件（Apple 极简精炼文案版）
 * 所有字段均可在 /admin/ 管理后台可视化编辑。
 */
return [
    'site' => [
        'name'        => 'FSGMC.NET',
        'short_name'  => 'FSGMC',
        'tagline'     => '粘液空岛 · Slimefun Skyblock',
        'title'       => 'FSGMC.NET — 粘液空岛 Minecraft 服务器',
        'description' => 'FSGMC.NET 专注粘液科技（Slimefun）与纯粹空岛生存。Java 版原版客户端免 Mod 直连。',
        'url'         => 'https://fsgmc.net',
        'repo_url'    => 'https://github.com/tttccc666-t/Web-FSGMC.NET',
        'year'        => '2026',
    ],

    'hero' => [
        'eyebrow'  => 'FSGMC.NET · JAVA EDITION',
        'headline' => '纯粹的 粘液空岛。',
        'subtitle' => '免 Mod 原版直连。从一棵橡树起步，构筑属于你的云端自动化工业文明。',
    ],

    'statements' => [
        [
            'eyebrow' => 'CORE',
            'title'   => '当经典空岛，遇见 粘液科技。',
            'desc'    => '摒弃繁杂插件堆砌，回归最纯粹的开荒节奏与精密产线美学。',
        ],
        [
            'eyebrow' => 'FINALE',
            'title'   => '云端之上，见真章。',
            'desc'    => '复制地址即刻入服，开启长期不删档的粘液空岛旅程。',
        ],
    ],

    'server' => [
        'address'        => 'fsgmc.net',
        'query_host'     => 'fsgmc.net',
        'query_port'     => 25565,
        'use_srv'        => true,
        'edition'        => 'Java Edition',
        'version_label'  => '原版免 Mod 直连',
        'auth_mode'      => '正版 / 外置登录',
        'ping_timeout'   => 2.5,
        'cache_ttl'      => 30,
    ],

    'schematic' => [
        'path' => __DIR__ . '/../assets/schematics/normalisland1.schem',
    ],

    'features' => [
        [
            'index' => '01',
            'tag'   => 'SLIMEFUN',
            'title' => '深度调优的粘液生态',
            'desc'  => '完整涵盖能源电网、全自动货运、高阶机器与终局奇点，每条科技树均经平衡校准。',
        ],
        [
            'index' => '02',
            'tag'   => 'SKYBLOCK',
            'title' => '纯粹独立的空岛空间',
            'desc'  => '保留经典开荒仪式感，支持好友组队共建、精细访客权限与岛屿等级成长。',
        ],
        [
            'index' => '03',
            'tag'   => 'PERFORMANCE',
            'title' => '丝滑高帧的底层调度',
            'desc'  => '独立高频算力配合货运与机器异步优化，复杂产线全速运转依然保持稳定 TPS。',
        ],
        [
            'index' => '04',
            'tag'   => 'LONG-TERM',
            'title' => '公平经济与长期守护',
            'desc'  => '拒绝数值碾压，核心道具全凭制造与玩家自由市场流通，安心养老不删档。',
        ],
    ],

    'addons' => [
        ['name' => 'Slimefun 4',        'category' => '核心', 'desc' => '能源、机器、魔法与自动化基石'],
        ['name' => 'Networks 网络',      'category' => '仓储', 'desc' => '量子存储与网格合成，告别箱海'],
        ['name' => 'InfinityExpansion', 'category' => '终局', 'desc' => '奇点材料与无尽级高阶自动产线'],
        ['name' => 'FluffyMachines',    'category' => '机械', 'desc' => '桶装大容量存储与高效辅助设备'],
        ['name' => 'SlimeTinker',       'category' => '匠魂', 'desc' => '模块化工具护甲锻造与词条养成'],
        ['name' => '精选进阶扩展',        'category' => '生态', 'desc' => '持续调优的空岛专属合成路线'],
    ],

    'steps' => [
        [
            'num'   => '01',
            'title' => '启动原版 Java 客户端',
            'desc'  => '无需安装任何第三方 Mod 或专用整合包。',
        ],
        [
            'num'   => '02',
            'title' => '多人游戏连接 fsgmc.net',
            'desc'  => '建议开启服务器资源包以获得完整图标体验。',
        ],
        [
            'num'   => '03',
            'title' => '输入 /is 创建空岛',
            'desc'  => '配合 /sf guide 领取粘液指南，即刻启程。',
        ],
    ],

    'commands' => [
        ['cmd' => '/is',          'desc' => '创建或返回个人空岛'],
        ['cmd' => '/sf guide',    'desc' => '领取《粘液科技指南》'],
        ['cmd' => '/menu',        'desc' => '打开服务器快捷主菜单'],
        ['cmd' => '/is team',     'desc' => '管理空岛队友与权限'],
        ['cmd' => '/ah',          'desc' => '访问全球玩家拍卖行'],
    ],

    'rules' => [
        [
            'title' => '严禁作弊与利用漏洞',
            'desc'  => '禁止外挂客户端、自动脚本与刷物品行为；主动上报漏洞核实后发放奖励。',
        ],
        [
            'title' => '合理规划高频产线',
            'desc'  => '请用高阶机器替代海量低阶设备，避免无意义高频时钟与实体堆积。',
        ],
        [
            'title' => '尊重岛屿与交易契约',
            'desc'  => '严禁恶意破坏合作岛屿或交易欺诈，违规者按封禁公示制度严肃处理。',
        ],
        [
            'title' => '友善交流共建社区',
            'desc'  => '欢迎分享粘液布局与互助答疑，禁止刷屏、引战、广告及违规言论。',
        ],
    ],

    'announcements' => [
        [
            'date'  => '2026-12',
            'tag'   => 'NEW',
            'title' => 'FSGMC.NET 极简官网上线并开源',
            'desc'  => '全新 3D 演进官网与后台管理系统上线，前后端代码已以 MIT 协议开源。',
        ],
        [
            'date'  => '2026-11',
            'tag'   => 'UPDATE',
            'title' => '粘液产线与货运网络调度优化',
            'desc'  => '优化大型货运节点与机器 Tick 策略，显著降低高峰期延迟。',
        ],
        [
            'date'  => '2026-10',
            'tag'   => 'EVENT',
            'title' => '空岛工业美学建筑长期征集',
            'desc'  => '在社区晒出你的粘液工厂布局，优秀作品可获专属称号展示。',
        ],
    ],

    'community' => [
        [
            'name'   => '玩家交流群',
            'label'  => 'QQ 群 923820685',
            'action' => 'copy',
            'value'  => '923820685',
        ],
        [
            'name'   => '社区论坛',
            'label'  => '攻略 · 晒图 · 反馈',
            'action' => 'link',
            'value'  => 'https://bbs.fsgmc.cn',
        ],
        [
            'name'   => '封禁公示',
            'label'  => '公开透明守护公平',
            'action' => 'link',
            'value'  => 'https://banlist.fsgmc.cn',
        ],
        [
            'name'   => '开源仓库',
            'label'  => 'GitHub · MIT License',
            'action' => 'link',
            'value'  => 'https://github.com/tttccc666-t/Web-FSGMC.NET',
        ],
    ],
];
