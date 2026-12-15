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
        'days_gifted' => [
            'label' => '店长赠送的天数',
            'title' => '赠送天数：:client',
            'body' => ':offer 赠送 :days 天 · :reason · 由 :by 操作。',
        ],
        'gift_requested' => [
            'label' => '向管理层申请赠送天数',
            'title' => '待决定的赠送天数：:client',
            'body' => ':offer 赠送 :days 天 · :reason · 申请人 :by。请在客户页面批准或拒绝。',
        ],
        'gift_accepted' => [
            'label' => '管理层批准的赠送天数',
            'title' => '赠送天数已批准：:client',
            'body' => '管理层为 :offer 赠送 :days 天。您可以通知客户。',
        ],
        'gift_refused' => [
            'label' => '管理层拒绝的赠送天数',
            'title' => '赠送天数被拒绝：:client',
            'body' => '管理层未批准为 :offer 申请的 :days 天。留言见客户记录。',
        ],
        'access_blocked' => [
            'label' => '店长禁止入场',
            'title' => '禁止入场：:client',
            'body' => ':reason · 由 :by 操作。解除前扫码将拒绝入场。',
        ],
        'blocked_at_desk' => [
            'label' => '被禁止的客户在前台',
            'title' => '前台：:client（已禁止入场）',
            'body' => ':reason。:by 在前台等您。如已解决，请在客户页面解除限制。',
        ],
        'branch_closed' => [
            'label' => '临时闭馆',
            'title' => '闭馆 :dates',
            'body' => ':reason · 由 :by 记录。:effect',
        ],
        'weekly_report' => [
            'label' => '周一小结',
            'title' => '每周小结 · :branch',
            'body' => '周 :week：:summary',
        ],
        'transferred' => [
            'label' => '会员资格已转让',
            'title' => '会员资格已转让：:client',
            'body' => ':offer · :what · :origin · :reason · 操作人 :by。',
        ],
    ],
];
