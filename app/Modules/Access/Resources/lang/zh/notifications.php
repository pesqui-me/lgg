<?php

declare(strict_types=1);

return [
    'module' => '门禁',
    'access' => [
        'let_in' => [
            'label' => '会员特殊放行',
            'title' => ':client 在 :branch 被特殊放行',
            'body' => ':why。原因：:motive。操作人：:by。',
        ],
    ],
];
