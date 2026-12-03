<?php
declare(strict_types=1);

/**
 * FSGMC.NET 官网默认配置文件
 * 所有字段均可在 /admin/ 管理后台可视化编辑（保存于 storage/data/content.php，不污染 Git 仓库）。
 */
return [
    'site' => [
        'name'        => 'FSGMC.NET',
        'short_name'  => 'FSGMC',
        'tagline'     => '粘液空岛 · Slimefun Skyblock',
        'title'       => 'FSGMC.NET — 粘液科技空岛 Minecraft 服务器官网',
        'description' => 'FSGMC.NET 是一款专注粘液科技（Slimefun）与空岛生存的 Minecraft Java 版服务器。从方寸起步，构筑云端工业文明。',
        'url'         => 'https://fsgmc.net',
        'repo_url'    => 'https://github.com/tttccc666-t/Web-FSGMC.NET',
        'year'        => '2026',
    ],

    'hero' => [
        'eyebrow'  => 'MINECRAFT JAVA · SLIMEFUN SKYBLOCK',
        'headline' => 'FSGMC.NET',
        'subtitle' => '纯粹空岛生存与深度粘液科技。在云端方寸之间，亲手建立你的自动化工业文明。',
    ],

    'statements' => [
        [
            'eyebrow' => 'PURE SKYBLOCK',
            'title'   => '从零开始，构筑无限。',
            'desc'    => '保留最经典的空岛开荒节奏，没有繁杂干扰，让每一次扩建都充满成就感。',
        ],
        [
            'eyebrow' => 'INDUSTRIAL SCALE',
            'title'   => '自动化工业，由 粘液科技 定义。',
            'desc'    => '能源、货运、机器、魔法与终局奇点。原版客户端免 Mod 直连，即可体验完整工业生态。',
        ],
    ],

    'server' => [
        'address'        => 'fsgmc.net',
        'query_host'     => 'fsgmc.net',
        'query_port'     => 25565,
        'use_srv'        => true,
        'edition'        => 'Java Edition',
        'version_label'  => '原版客户端免 Mod 直连',
        'auth_mode'      => '支持正版 / 外置登录',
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
            'title' => '深度调优的粘液科技生态',
            'desc'  => '内置 Slimefun4 与精选高口碑附属，涵盖能源电网、全自动货运、高级机器与终极装备。每条科技树均经过平衡性校准。',
        ],
        [
            'index' => '02',
            'tag'   => 'SKYBLOCK',
            'title' => '高自由度独立空岛空间',
            'desc'  => '从一棵橡树与初始宝箱起步，支持多人组队共建、精细权限控制、岛屿等级排行与公开传送点。',
        ],
        [
            'index' => '03',
            'tag'   => 'PERFORMANCE',
            'title' => '高频核心与机器调度优化',
            'desc'  => '针对大型粘液产线与货运网络进行底层优化，独立高频算力支撑，多人同屏与复杂工厂运转依然流畅稳定。',
        ],
        [
            'index' => '04',
            'tag'   => 'FAIR PLAY',
            'title' => '公平经济与长期不删档',
            'desc'  => '拒绝数值碾压，核心科技与终极装备全凭制造与市场交易获取，为工业党与长期养老玩家提供安心归宿。',
        ],
    ],

    'addons' => [
        ['name' => 'Slimefun 4',        'category' => '核心科技', 'desc' => '能源网络、基础机器、魔法与实用工具的基石'],
        ['name' => 'Networks 网络',      'category' => '物流仓储', 'desc' => '类 AE2 量子存储与网格合成，告别海量箱子'],
        ['name' => 'InfinityExpansion', 'category' => '无尽终局', 'desc' => '奇点材料、无尽发电与高阶自动化产线'],
        ['name' => 'FluffyMachines',    'category' => '便捷机械', 'desc' => '桶装存储、自动合成与高效日常辅助机器'],
        ['name' => 'SlimeTinker',       'category' => '粘液匠魂', 'desc' => '模块化工具与护甲自由锻造，深度词条成长'],
        ['name' => '更多精选扩展',        'category' => '持续更新', 'desc' => '兼顾趣味性与服务器流畅度的进阶玩法扩展'],
    ],

    'steps' => [
        [
            'num'   => '01',
            'title' => '打开原版客户端',
            'desc'  => '启动 Minecraft Java 版客户端，无需下载任何第三方 Mod 整合包。',
        ],
        [
            'num'   => '02',
            'title' => '直连 fsgmc.net',
            'desc'  => '在多人游戏中添加服务器地址 fsgmc.net，建议开启服务器材质包以显示专属图标。',
        ],
        [
            'num'   => '03',
            'title' => '踏上专属空岛',
            'desc'  => '入服输入 /is 创建空岛，输入 /sf guide 领取《粘液科技指南》即可启程。',
        ],
    ],

    'commands' => [
        ['cmd' => '/is',          'desc' => '创建空岛 / 随时返回自己的空岛'],
        ['cmd' => '/sf guide',    'desc' => '领取《粘液科技指南》查看全部机器配方'],
        ['cmd' => '/menu',        'desc' => '打开 FSGMC 主菜单（传送 / 商店 / 辅助）'],
        ['cmd' => '/is team',     'desc' => '邀请好友加入空岛并管理成员权限'],
        ['cmd' => '/is settings', 'desc' => '自定义访客权限、刷怪开关与岛屿保护'],
        ['cmd' => '/ah',          'desc' => '打开全球拍卖行，自由交易科技产物'],
    ],

    'rules' => [
        [
            'title' => '严禁外挂与恶意利用漏洞',
            'desc'  => '禁止作弊客户端、自动挂机脚本与刷物品行为；主动反馈漏洞经核实后将获得社区奖励。',
        ],
        [
            'title' => '合理规划高频机器与货运',
            'desc'  => '建议使用高阶发电机替代大量低阶设备，避免无意义的高频漏斗时钟与实体堆积。',
        ],
        [
            'title' => '尊重他人岛屿与交易契约',
            'desc'  => '严禁偷盗、恶意破坏合作岛屿或交易诈骗，违者将按封禁公示制度处理。',
        ],
        [
            'title' => '友善交流与共同维护社区',
            'desc'  => '欢迎萌新提问与老玩家分享布局经验，禁止刷屏、引战、广告及违规言论。',
        ],
    ],

    'announcements' => [
        [
            'date'  => '2026-12',
            'tag'   => 'NEW',
            'title' => 'FSGMC.NET 全新官网上线并开源',
            'desc'  => '全新极简官网与后台管理系统正式发布，前后端代码已以 MIT 协议开源。',
        ],
        [
            'date'  => '2026-11',
            'tag'   => 'UPDATE',
            'title' => '粘液科技产线与货运网络性能优化',
            'desc'  => '优化了大型货运网络与能源节点的区块 Tick 调度策略，显著降低高峰期延迟。',
        ],
        [
            'date'  => '2026-10',
            'tag'   => 'EVENT',
            'title' => '空岛工业美学建筑征集长期开放',
            'desc'  => '欢迎在社区分享你的粘液工厂布局与空岛作品，优秀建筑将获得专属社区称号。',
        ],
    ],

    'community' => [
        [
            'name'   => '官方玩家交流群',
            'label'  => 'QQ 群 923820685 · 进群获取新人指引',
            'action' => 'copy',
            'value'  => '923820685',
        ],
        [
            'name'   => '社区论坛',
            'label'  => '攻略分享 · 建筑展示 · 建议反馈',
            'action' => 'link',
            'value'  => 'https://bbs.fsgmc.cn',
        ],
        [
            'name'   => '封禁公示',
            'label'  => '透明公开 · 守护公平游戏环境',
            'action' => 'link',
            'value'  => 'https://banlist.fsgmc.cn',
        ],
        [
            'name'   => '开源仓库',
            'label'  => 'GitHub · Web-FSGMC.NET (MIT)',
            'action' => 'link',
            'value'  => 'https://github.com/tttccc666-t/Web-FSGMC.NET',
        ],
    ],
];
