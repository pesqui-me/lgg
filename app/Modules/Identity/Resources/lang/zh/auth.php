<?php

declare(strict_types=1);

return [
    'login' => [
        'title' => '登录',
        'email' => '电子邮件地址',
        'password' => '密码',
        'remember' => '保持登录',
        'submit' => '登录',
        'failed' => '电子邮件或密码错误。',
        'suspended' => '此账户已停用，请联系您的负责人。',
        'throttled' => '尝试次数过多，请在 :seconds 秒后重试。',
    ],
    'invitation' => [
        'title' => '设置您的密码',
        'intro' => '欢迎 :name。请设置密码以激活您的账户。',
        'password' => '新密码',
        'password_confirmation' => '确认密码',
        'submit' => '激活我的账户',
        'invalid' => '此链接已失效，请重新申请邀请。',
        'mail_subject' => '您在 :app 的访问权限',
        'mail_body' => ':name 您好，已在 :app 为您创建账户。请通过此链接设置密码（7 天内有效）：',
        'mail_button' => '设置我的密码',
    ],
    'branch' => [
        'label' => '分店',
        'all' => '所有分店',
    ],
    'forgot' => [
        'link' => '忘记密码？',
        'title' => '忘记密码',
        'intro' => '请输入您的电子邮箱：您将收到一个用于设置新密码的链接。',
        'submit' => '发送链接',
        'sent' => '如果该邮箱对应的账户存在，链接已发送。也请检查垃圾邮件。',
        'back' => '返回登录',
    ],
    'reset' => [
        'title' => '新密码',
        'intro' => ':name 您好，请设置新密码。',
        'submit' => '保存密码',
        'mail_subject' => ':app 新密码',
        'mail_body' => ':name 您好，您申请修改 :app 的密码。请通过此链接设置，7 天内有效。如果不是您本人申请，请忽略此邮件。',
        'mail_button' => '设置新密码',
    ],
];
