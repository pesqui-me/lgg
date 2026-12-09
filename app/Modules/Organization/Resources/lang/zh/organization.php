<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => '机构',
        'branch' => '分店',
        'person' => '个人',
    ],
    'settings' => [
        'inherited_from' => '继承自：:scope',
        'default' => '默认值',
        'reset' => '恢复为继承值',
    ],
    'errors' => [
        'setting_unknown' => '设置“:key”不存在。',
        'setting_value' => '为“:key”输入的值无效。',
        'setting_scope' => '无法在:scope层级更改设置“:key”。',
        'setting_scope_id' => '请指定相关的:scope。',
        'branch_code_taken' => '代码“:code”已被其他分店使用。',
        'branch_timezone' => '时区“:timezone”未知。',
        'branch_licence_limit' => '您的许可证允许 :max 家分店。如需增加，请联系发行方。',
    ],
];
