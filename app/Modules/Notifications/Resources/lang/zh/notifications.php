<?php

declare(strict_types=1);

return [
    'channels' => [
        'in_app' => '应用内',
        'mail' => '电子邮件',
        'push' => '推送通知',
        'whatsapp' => 'WhatsApp',
        'sms' => '短信',
    ],
    'importance' => [
        'info' => '信息',
        'action' => '待处理',
        'urgent' => '紧急',
    ],
    'timing' => [
        'immediate' => '立即',
        'grouped' => '合并',
        'daily_digest' => '晚间汇总',
    ],
    'digest' => [
        'subject' => '汇总：:count 条通知',
        'heading' => '您的汇总',
    ],
    'errors' => [
        'unknown_rule' => '规则“:code”不存在。',
        'mandatory' => '规则“:code”为必需规则，无法关闭。',
        'fields' => '规则“:code”不能这样修改：:fields。',
    ],
    'bell' => [
        'label' => '{0} 通知|{1} 通知：1 条未读|[2,*] 通知：:count 条未读',
    ],
    'inbox' => [
        'title' => '通知',
        'mark_all' => '全部标为已读',
        'mark_read' => '标为已读',
        'see_all' => '查看全部通知',
        'tab_all' => '全部',
        'tab_todo' => '待处理（:count）',
        'open_action' => '待处理',
        'empty' => '暂无通知。',
        'empty_todo' => '没有待处理事项，一切已完成。',
    ],
];
