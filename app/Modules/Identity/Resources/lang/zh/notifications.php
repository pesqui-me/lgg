<?php

declare(strict_types=1);

return [
    'module' => '员工',
    'identity' => [
        'staff_invited' => [
            'label' => '账户创建时的欢迎消息',
            'title' => '欢迎加入团队',
            'body' => ':name 您好，已为您创建账户。您的通知将显示在这里。',
        ],
        'staff_role_assigned' => [
            'label' => '我的角色变更',
            'title' => '您的角色已变更',
            'body' => ':name 您好，您的角色已更新。请重新登录以查看新的权限。',
        ],
        'staff_suspended' => [
            'label' => '员工账户被停用',
            'title' => '员工账户已停用',
            'body' => '一个员工账户刚刚被停用。',
        ],
    ],
];
