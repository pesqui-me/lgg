<?php

declare(strict_types=1);

return [
    'module' => '商品与库存',
    'inventory' => [
        'stock_low' => [
            'label' => '库存偏低',
            'title' => ':product：只剩 :stock',
            'body' => ':branch 已低于预警线（:threshold）。该补货了。',
        ],
        'stock_negative' => [
            'label' => '库存为负',
            'title' => ':product：库存为 :stock',
            'body' => ':branch 在库存为零时仍有售出。可能漏记了一次入库。',
        ],
    ],
];
