<?php

declare(strict_types=1);

return [
    'providers' => [
        'fedapay' => '移动支付和银行卡',
        'kkiapay' => '移动支付、银行卡和 KkiaPay 钱包',
    ],
    'status' => [
        'succeeded' => '已支付',
        'pending' => '待支付',
        'expired' => '未完成',
    ],
    'checkout' => [
        'title' => '支付',
        'choose' => '请选择支付方式',
        'pay_with' => '支付方式',
        'redirecting' => '正在打开支付…',
        'paid' => '已收到付款，谢谢！',
        'paid_hint' => '您通过 :provider 的付款已确认。',
        'continue' => '继续',
        'back' => '返回',
        'expired' => '此支付请求已过期，请从网站重新开始。',
        'not_confirmed' => '您的付款尚未确认。如果您已付款，确认将很快到达；否则可以重试。',
        'unavailable' => '在线支付暂不可用。',
    ],
    'settings' => [
        'nav_description' => '向客户提供的在线支付方式。',
        'nav' => '在线支付',
        'title' => '在线支付',
        'intro' => '启用网站上向客户提供的支付方式。如启用多个，由客户选择。',
        'providers' => '支付服务商',
        'keys_ok' => '密钥已配置',
        'keys_missing' => '服务器上缺少密钥',
        'sandbox' => '测试模式',
        'live' => '正式模式',
        'currency_unsupported' => '不支持 :currency',
        'webhook' => '需在服务商处登记的通知地址',
        'keys_hint' => '各服务商的密钥在服务器（.env 文件）中填写，绝不在应用中填写。',
        'save' => '保存',
        'saved' => '设置已保存。',
        'test' => '进行测试支付',
        'test_description' => '测试支付',
        'not_licensed' => '您的许可证尚不包含在线支付。请联系发行方开通。',
        'recent' => '最近的付款',
        'none' => '暂无付款。',
    ],
    'errors' => [
        'amount' => '金额必须为正数。',
        'no_provider' => '没有启用任何在线支付方式。',
        'closed' => '此支付请求已无法支付。',
        'provider_unavailable' => ':provider 不可用。',
        'gateway' => ':provider 暂时没有响应，请稍后重试。',
    ],
];
