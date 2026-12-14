<?php

declare(strict_types=1);

return [
    'roles' => [
        'owner' => '所有者',
        'director' => '管理层',
        'manager' => '店长',
        'cashier' => '收银',
        'reception' => '前台',
        'coach' => '教练',
    ],
    'errors' => [
        'email_taken' => '地址“:email”已被其他账户使用。',
        'branch_required' => '请为此角色选择分店。',
        'organization_role_has_no_branch' => '此角色涵盖整个机构：请勿选择分店。',
        'unknown_branch' => '该分店不存在或已归档。',
        'not_allowed' => '您无权进行此更改。',
        'last_owner' => '必须至少保留一名有效的所有者。',
        'self' => '您不能停用自己的账户。',
    ],
    'command' => [
        'account' => '我的账户',
        'account_keywords' => '个人资料, 工位代码, 密码, 账户',
    ],
];
