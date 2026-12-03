<?php
declare(strict_types=1);

/**
 * FSGMC.NET 官网核心配置文件
 * 所有服务器文案、连接地址、粘液附属、指令、公约、公告与社区入口均可在此集中修改。
 */
return [
    'site' => [
        'name'        => 'FSGMC.NET',
        'short_name'  => 'FSGMC',
        'tagline'     => '粘液空岛 · Slimefun Skyblock',
        'title'       => 'FSGMC.NET — 粘液科技空岛 Minecraft 服务器官网',
        'description' => 'FSGMC.NET 是一款专注粘液科技（Slimefun）与空岛生存的 Minecraft Java 版服务器。从方寸初始空岛出发，构建你的全自动工业与能源文明。',
        'url'         => 'https://fsgmc.net',
        'repo_url'    => 'https://github.com/tttccc666-t/Web-FSGMC.NET',
        'year'        => '2026',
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
        'cache_ttl'      => 30, // 状态缓存时间（秒）
    ],

    'schematic' => [
        'path' => __DIR__ . '/../assets/schematics/normalisland1.schem',
    ],

    'features' => [
        [
            'index' => '01',
            'tag'   => 'SLIMEFUN ECOSYSTEM',
            'title' => '深度调优的粘液科技生态',
            'desc'  => '内置 Slimefun4 与精选高口碑附属扩展，涵盖能源电网、全自动货运、高级机器、魔法工艺与终极装备。拒绝无脑堆砌，每条科技树都经过平衡性校准。',
        ],
        [
            'index' => '02',
            'tag'   => 'PROGRESSIVE SKYBLOCK',
            'title' => '从一棵橡树开始的空岛演化',
            'desc'  => '保留 BSkyBlock 经典开荒仪式感：一份岩浆、两块寒冰与初始宝箱。支持多人组队共建、精细权限管理、岛屿等级排行与公开传送点。',
        ],
        [
            'index' => '03',
            'tag'   => 'HIGH-TPS ARCHITECTURE',
            'title' => '高频核心与机器性能优化',
            'desc'  => '针对粘液科技大型工厂与高频货运网络进行底层调度优化，独立高频 CPU 算力支撑，力求在百人同屏与复杂产线运转下依旧维持丝滑 TPS。',
        ],
        [
            'index' => '04',
            'tag'   => 'FAIR & LONG-TERM',
            'title' => '纯粹公平的长期不删档承诺',
            'desc'  => '坚持非数值碾压原则，核心科技与终极道具全凭游戏内制造与交易获取。稳定自由的全球市场与经济体系，专为长期养老与工业党打造。',
        ],
    ],

    'phases' => [
        [
            'id'       => 'origin',
            'step'     => '01',
            'progress' => 0.04,
            'name'     => '初始空岛',
            'en'       => 'THE ORIGIN',
            'desc'     => '一方泥土、一棵橡树、一盏火把与装满希望的初始木箱。所有宏伟的工业帝国，都从脚下这 7×7 的草方块开始。',
            'tags'     => ['BSkyBlock', '初始宝箱', '生存起步'],
        ],
        [
            'id'       => 'survival',
            'step'     => '02',
            'progress' => 0.28,
            'name'     => '开荒农耕',
            'en'       => 'EARLY SURVIVAL',
            'desc'     => '搭起第一座圆石刷石机，拓宽橡木平台，种下小麦与甘蔗，点亮岛屿灯火，完成从求生到稳定产出的跨越。',
            'tags'     => ['刷石机', '小麦农田', '平台扩张'],
        ],
        [
            'id'       => 'slimefun',
            'step'     => '03',
            'progress' => 0.52,
            'name'     => '粘液启蒙',
            'en'       => 'SLIMEFUN DAWN',
            'desc'     => '翻开 /sf guide，搭建增强型工作台、矿石粉碎机与冶炼炉，部署首批太阳能发电机与储能电容，正式迈入工业时代。',
            'tags'     => ['多方块结构', '基础电力', '筛矿冶炼'],
        ],
        [
            'id'       => 'automation',
            'step'     => '04',
            'progress' => 0.76,
            'name'     => '货运电网',
            'en'       => 'AUTOMATED GRID',
            'desc'     => '绿色能量节点贯穿悬浮连桥，全自动货运网络与反应堆核心无缝协同，刷矿、洗矿、合成与仓储彻底解放双手。',
            'tags'     => ['货运网络', '太阳能阵列', '自动产线'],
        ],
        [
            'id'       => 'citadel',
            'step'     => '05',
            'progress' => 0.96,
            'name'     => '粘液穹顶',
            'en'       => 'SLIMEFUN CITADEL',
            'desc'     => '石英与深板岩铸就云端圣殿，双子能量塔环绕信标直冲苍穹。你的空岛已成为服务器令人仰望的工业奇观。',
            'tags'     => ['终极能源', '云端地标', '全自动化'],
        ],
    ],

    'addons' => [
        ['name' => 'Slimefun 4',         'category' => '核心科技', 'desc' => '能源网络、基础机器、魔法与实用工具的基石'],
        ['name' => 'Networks 网络',       'category' => '物流仓储', 'desc' => '类似 AE2 的量子存储与网格合成，告别箱子海洋'],
        ['name' => 'InfinityExpansion',  'category' => '无尽终局', 'desc' => '奇点材料、无尽发电与高阶自动化产线'],
        ['name' => 'FluffyMachines',     'category' => '便捷机械', 'desc' => '桶装存储、自动合成与高效日常辅助机器'],
        ['name' => 'SlimeTinker',        'category' => '粘液匠魂', 'desc' => '自由锻造模块化工具与护甲，深度词条成长'],
        ['name' => 'Galactifun / 扩展',   'category' => '探索进阶', 'desc' => '丰富的进阶配方与空岛专属合成路线扩展'],
    ],

    'steps' => [
        [
            'num'   => '01',
            'title' => '准备客户端',
            'desc'  => '使用任意启动器打开 Minecraft Java 版 1.21+ 原版客户端，无需安装任何第三方 Mod 即可游玩全部粘液科技内容。',
        ],
        [
            'num'   => '02',
            'title' => '连接服务器',
            'desc'  => '进入「多人游戏 → 添加服务器」，输入地址 fsgmc.net 即可直连。建议开启服务器材质包以获得最佳物品图标显示。',
        ],
        [
            'num'   => '03',
            'title' => '创建你的空岛',
            'desc'  => '入服后输入 /is 生成专属初始空岛，输入 /sf guide 领取《粘液科技指南书》，开启你的云端工业旅程。',
        ],
    ],

    'commands' => [
        ['cmd' => '/is',          'desc' => '创建空岛 / 快速返回自己的空岛'],
        ['cmd' => '/sf guide',    'desc' => '获取《粘液科技指南》查看全部配方与机器'],
        ['cmd' => '/menu',        'desc' => '打开 FSGMC 快捷主菜单（传送/商店/任务）'],
        ['cmd' => '/is team',     'desc' => '邀请好友加入空岛并管理队员权限'],
        ['cmd' => '/is settings', 'desc' => '自定义访客权限、刷怪开关与岛屿保护'],
        ['cmd' => '/ah',          'desc' => '访问玩家全球拍卖行，自由交易科技产物'],
    ],

    'rules' => [
        [
            'title' => '严禁外挂与恶意利用漏洞',
            'desc'  => '禁止一切影响公平的作弊客户端、自动挖矿脚本与刷物品漏洞利用；发现 BUG 请第一时间反馈，核实后将发放社区奖励。',
        ],
        [
            'title' => '合理规划高频机器与货运',
            'desc'  => '请使用高阶发电机替代大量低阶设备，避免无意义的高频漏斗时钟与堆积实体，共同守护全服流畅的 TPS。',
        ],
        [
            'title' => '尊重他人岛屿与交易契约',
            'desc'  => '严禁偷盗、恶意破坏合作岛屿、诈骗交易或在公共区域恶意刷屏引战，违者将按封禁公示制度严肃处理。',
        ],
        [
            'title' => '文明交流与友善互助',
            'desc'  => '欢迎萌新提问，鼓励老玩家分享粘液布局思路。禁止发布广告、政治敏感及一切违反法律法规的内容。',
        ],
    ],

    'announcements' => [
        [
            'date'  => '2026-12',
            'tag'   => 'NEW',
            'title' => 'FSGMC.NET 全新官网上线并开源',
            'desc'  => '全新 3D 粘液空岛交互官网正式发布，基于服务器真实初始空岛结构渲染，前端与 PHP 后端代码已以 MIT 协议开源。',
        ],
        [
            'date'  => '2026-11',
            'tag'   => 'UPDATE',
            'title' => '粘液科技产线与货运网络性能优化',
            'desc'  => '优化了大型货运网络与能源节点的区块 Tick 调度策略，显著降低高峰期延迟，空岛上限面积同步拓展。',
        ],
        [
            'date'  => '2026-10',
            'tag'   => 'EVENT',
            'title' => '空岛工业美学建筑征集长期开放',
            'desc'  => '欢迎在社区分享你的粘液工厂布局与空岛截图，优秀作品将有机会收录为官网展示场景并获得专属称号。',
        ],
    ],

    'community' => [
        [
            'name'   => '官方玩家交流群',
            'label'  => 'QQ 群 923820685 · 进群领新人指引',
            'action' => 'copy',
            'value'  => '923820685',
            'icon'   => 'chat',
        ],
        [
            'name'   => '社区论坛',
            'label'  => '攻略分享 · 建筑展示 · 建议反馈',
            'action' => 'link',
            'value'  => 'https://bbs.fsgmc.cn',
            'icon'   => 'forum',
        ],
        [
            'name'   => '封禁公示',
            'label'  => '透明公开 · 守护公平游戏环境',
            'action' => 'link',
            'value'  => 'https://banlist.fsgmc.cn',
            'icon'   => 'shield',
        ],
        [
            'name'   => '开源仓库',
            'label'  => 'GitHub · Web-FSGMC.NET (MIT)',
            'action' => 'link',
            'value'  => 'https://github.com/tttccc666-t/Web-FSGMC.NET',
            'icon'   => 'code',
        ],
    ],
];
