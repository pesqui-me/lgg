<?php

declare(strict_types=1);

return [
    'module' => '门禁',
    'access' => [
        'lent_card' => [
            'label' => '借卡？',
            'title' => '借卡？:client 在 :branch',
            'body' => '此卡 :minutes 分钟前在 :other 使用过。下次请核对照片。',
        ],
        'let_in' => [
            'label' => '会员特殊放行',
            'title' => ':client 在 :branch 被特殊放行',
            'body' => ':why。原因：:motive。操作人：:by。',
        ],
    ],
];
