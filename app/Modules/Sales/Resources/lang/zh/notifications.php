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
        'cash_float_differs' => [
            'label' => '收银台：开启时备用金不符',
            'title' => ':staff 以 :float 开启',
            'body' => '上次关账在钱箱中留下了 :proposed。',
        ],
        'cash_gap' => [
            'label' => '收银台：关账差额',
            'title' => ':staff 的收银台差额 :gap',
            'body' => '说明：:reason。',
        ],
        'cash_gap_large' => [
            'label' => '收银台：大额差额（管理层）',
            'title' => '大额收银差额：:gap',
            'body' => ':staff 的收银台。说明：:reason。',
        ],
        'cash_left_open' => [
            'label' => '晚间收银台仍未关闭',
            'title' => ':staff 的收银台尚未关闭',
            'body' => '于 :since 开启。不会自动关闭：清点钱箱后才能关账。',
        ],
    ],
];
