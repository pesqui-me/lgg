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
];
