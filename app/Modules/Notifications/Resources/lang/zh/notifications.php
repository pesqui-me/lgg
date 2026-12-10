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
    'preferences' => [
        'title' => '我的通知',
        'intro' => '选择您接收哪些通知以及通过哪个渠道。',
        'rules_title' => '我接收的通知',
        'mandatory' => '必需：始终发送。',
        'muted' => '已静音：您不再接收。',
        'mute' => '静音',
        'unmute' => '重新启用',
        'empty' => '目前没有与您相关的通知。',
        'quiet_title' => '免打扰时段',
        'quiet_intro' => '在此时段内，只有紧急通知会打扰您，其他通知将在结束后送达。',
        'quiet_enabled' => '启用免打扰时段',
        'quiet_start' => '开始',
        'quiet_end' => '结束',
        'save' => '保存',
        'saved' => '已保存。',
        'link' => '设置',
    ],
];
