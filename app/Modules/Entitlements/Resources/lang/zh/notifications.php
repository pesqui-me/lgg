<?php

declare(strict_types=1);

return [
    'module' => '会籍',
    'entitlements' => [
        'pause_requested' => [
            'label' => '客户手机申请暂停',
            'title' => '暂停申请：:client',
            'body' => ':offer，自 :from 起 :days 天：请在客户资料中批准或拒绝。',
        ],
    ],
];
