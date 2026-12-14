<?php

declare(strict_types=1);

return [
    'nav' => [
        'home' => '首页',
        'settings' => '设置',
    ],
    'menu' => [
        'open' => '打开菜单',
        'close' => '关闭菜单',
    ],
    'header' => [
        'all_branches' => '所有门店',
        'datetime' => 'M月D日dddd · HH:mm',
    ],
    'user' => [
        'logout' => '退出登录',
    ],
    'settings' => [
        'title' => '设置',
        'intro' => '企业设置。每个人只能看到自己有权修改的内容，团队其他成员无法访问。',
    ],
    'home' => [
        'all_branches' => '所有门店',
        'morning' => ':name，您好',
        'evening' => ':name，晚上好',
        'new_sale' => '新销售',
        'new_client' => '新客户',
        'search_label' => '查找客户',
        'search_placeholder' => '查找客户：姓名、电话或编号',
        'search_submit' => '搜索',
        'todo' => [
            'title' => '今日待办',
            'none' => '没有待办事项，一切就绪。',
        ],
        'day' => [
            'title' => ':branch 今日概况',
            'subtitle' => '与平常的:weekday同一时间相比',
            'no_history' => '今天。积累几周数据后即可比较。',
            'usual' => '平常 :value',
            'now' => '今天',
        ],
        'point' => [
            'title' => '今日简报',
            'subtitle' => '可直接粘贴到 WhatsApp。',
            'heading' => '今日简报 · :branch',
            'when' => ':date :time',
            'todo' => '待办：',
            'usual' => '平常：:value',
            'line' => ':label：:value',
            'copy' => '复制',
            'copied' => '已复制',
            'share' => 'WhatsApp',
        ],
        'branches' => [
            'title' => '您的门店',
            'period' => '时段',
            'all' => '所有门店',
            'periods' => ['jour' => '今天', 'semaine' => '本周', 'mois' => '本月'],
            'versus' => ['jour' => '与平常同一天的同一时间相比。', 'semaine' => '与上周同一时间相比。', 'mois' => '与上月同一时间相比。'],
            'todos' => ':count 项待办',
            'open' => '查看 :branch',
        ],
    ],
    'command' => [
        'label' => '命令栏',
        'open' => '打开命令栏',
        'placeholder' => '搜索客户、销售或操作…',
        'input_label' => '搜索',
        'actions' => '操作',
        'go_to' => '前往',
        'empty' => '未找到“:term”的结果。',
        'count' => '{0} 没有结果|[1,*] :count 个结果',
        'close' => '关闭',
        'enter_to_open' => '回车打开',
        'hint_choose' => '选择',
        'hint_open' => '打开',
        'hint_close' => '关闭',
        'keys' => [
            'shift' => 'Shift',
            'enter' => '回车',
            'esc' => 'Esc',
        ],
        'help' => [
            'title' => '键盘快捷键',
            'button' => '快捷键',
            'open_bar' => '打开命令栏',
            'show_help' => '显示快捷键',
            'choose' => '选择一行',
            'open_line' => '打开所选行',
            'close' => '关闭命令栏或帮助',
        ],
    ],
];
