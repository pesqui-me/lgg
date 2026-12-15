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
        'reminder_ends_soon' => [
            'label' => '会籍 7 天后到期',
            'title' => '会籍 7 天后到期：:count 位客户',
            'body' => ':clients。请在“跟进”中查看。',
        ],
        'reminder_ends_tomorrow' => [
            'label' => '会籍明天到期',
            'title' => '会籍明天到期：:count 位客户',
            'body' => ':clients。请在“跟进”中查看。',
        ],
        'reminder_ended' => [
            'label' => '到期 3 天未续费',
            'title' => '到期 3 天未续费：:count 位客户',
            'body' => ':clients。请在“跟进”中查看。',
        ],
        'reminder_pause_ends' => [
            'label' => '3 天后暂停结束',
            'title' => '3 天后暂停结束：:count 位客户',
            'body' => ':clients。请在“跟进”中查看。',
        ],
        'reminder_pass_low' => [
            'label' => '次卡即将用完',
            'title' => '次卡即将用完：:count 位客户',
            'body' => ':clients。请在“跟进”中查看。',
        ],
    ],
];
