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
];
