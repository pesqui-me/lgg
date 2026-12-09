<?php

declare(strict_types=1);

return [
    'identity' => [
        'staff_invited' => [
            'title' => '欢迎加入团队',
            'body' => ':name 您好，已为您创建账户。您将收到一个用于设置密码的链接。',
        ],
        'staff_role_assigned' => [
            'title' => '您的角色已变更',
            'body' => ':name 您好，您的角色已更新。请重新登录以查看新的权限。',
        ],
        'staff_suspended' => [
            'title' => '员工账户已停用',
            'body' => '一个员工账户刚刚被停用。',
        ],
    ],
];
