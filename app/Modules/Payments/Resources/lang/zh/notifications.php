<?php

declare(strict_types=1);

return [
    'module' => '在线支付',
    'payments' => [
        'payment_succeeded' => [
            'label' => '收到在线付款',
            'title' => '收到付款：:amount',
            'body' => ':customer 已通过 :provider 支付“:description”。',
        ],
    ],
];
