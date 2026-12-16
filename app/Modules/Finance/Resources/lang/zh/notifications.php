<?php

declare(strict_types=1);

return [
    'module' => '资金',
    'finance' => [
        'cash_held' => [
            'label' => '手头现金保管过久',
            'title' => ':holder 保管着 :amount',
            'body' => '部分现金已保管 :days 天。请记得存入保险柜、银行或 Mobile Money。',
        ],
        'approval_asked' => [
            'label' => '待审批支出（管理层）',
            'title' => ':by：:what，:amount',
            'body' => '请在 资金 › 支出 中答复。',
        ],
        'approval_asked_manager' => [
            'label' => '待确认支出（门店经理）',
            'title' => ':by：:what，:amount',
            'body' => '请在 资金 › 支出 中答复。',
        ],
        'approval_granted' => [
            'label' => '支出已批准',
            'title' => ':what：已批准',
            'body' => ':by 批准了 :amount。已批准的申请可在 资金 › 支出 中付款。',
        ],
        'approval_refused' => [
            'label' => '支出被拒绝',
            'title' => ':what：被拒绝',
            'body' => ':by 拒绝了 :amount。原因见 资金 › 支出。',
        ],
        'bill_due' => [
            'label' => '周期性支出待付款',
            'title' => ':due 到期：:what',
            'body' => ':amount。请在 资金 › 待付款 中支付。',
        ],
        'budget_reached' => [
            'label' => '预算即将用完',
            'title' => ':what：已用预算的 :pct %',
            'body' => '已支出 :spent，预算 :budget。不会阻止任何操作：见 资金 › 预算。',
        ],
        'budget_over' => [
            'label' => '预算已超出',
            'title' => ':what：预算已超出',
            'body' => '已支出 :spent，预算 :budget。不会阻止任何操作：见 资金 › 预算。',
        ],
    ],
];
