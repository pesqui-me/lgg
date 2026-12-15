<?php

declare(strict_types=1);

return [
    'module' => '销售',
    'sales' => [
        'sale_refunded' => [
            'label' => '销售已退款',
            'title' => '销售 :reference 已退款',
            'body' => '已退还 :amount。原因：:reason',
        ],
        'sale_cancelled' => [
            'label' => '15 分钟内取消的销售',
            'title' => '销售 :reference 已取消',
            'body' => '已退还 :amount。原因：:reason',
        ],
        'tab_limit_reached' => [
            'label' => '赊账：已达上限',
            'title' => ':client 的赊账上限',
            'body' => '前台无法再添加 :amount：赊账已达 :due / :limit。',
        ],
    ],
];
