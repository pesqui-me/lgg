<?php

declare(strict_types=1);

return [
    'module' => '门禁',
    'access' => [
        'almost_full' => [
            'label' => '场馆接近满员',
            'title' => ':branch 接近满员',
            'body' => '在场 :inside 人，共 :capacity 个名额。',
        ],
        'offline_check' => [
            'label' => '待核查的离线通行',
            'title' => ':branch 有 :count 条离线通行待核查',
            'body' => '断网期间入场，网络恢复后被拒：:clients。',
        ],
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
