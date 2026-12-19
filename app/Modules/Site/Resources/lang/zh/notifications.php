<?php

declare(strict_types=1);

return [
    'module' => '网站',
    'site' => [
        'reserved' => [
            'label' => '在线预约',
            'title' => ':client 在 :branch 预约',
            'body' => ':offer，编号 :code，需在 :until 前到前台付款。',
        ],
        'reservation_lapsed' => [
            'label' => '预约未付款',
            'title' => ':client 在 :branch 的预约未付款',
            'body' => ':offer，编号 :code：期限已过（:until）。可回电客户，或放弃。',
        ],
    ],
];
