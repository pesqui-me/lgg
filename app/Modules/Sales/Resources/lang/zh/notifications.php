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
        'cash_out_large' => [
            'label' => '收银：大额取款（店长代码）',
            'title' => '从 :staff 的收银取出 :amount',
            'body' => ':category · :reason。由 :approver 批准。',
        ],
        'discount_granted' => [
            'label' => '店长代码折扣',
            'title' => ':reference 折扣 :percent%',
            'body' => ':discount，由 :approver 批准。原因：:reason',
        ],
        'credit_note_issued' => [
            'label' => '发票红字冲销',
            'title' => '红字发票 :reference 冲销发票 :invoice',
            'body' => ':customer · :amount。原因：:reason',
        ],
        'tab_reminded' => [
            'label' => '挂账：已提醒客户',
            'title' => '已向 :client 发送挂账提醒',
            'body' => '挂账金额 :due，已开 :days 天。',
        ],
    ],
];
