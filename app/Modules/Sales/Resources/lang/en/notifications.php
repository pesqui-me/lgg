<?php

declare(strict_types=1);

return [
    'module' => 'Sales',
    'sales' => [
        'sale_refunded' => [
            'label' => 'Sale refunded',
            'title' => 'Sale :reference refunded',
            'body' => ':amount returned. Reason: :reason',
        ],
        'sale_cancelled' => [
            'label' => 'Sale cancelled within 15 minutes',
            'title' => 'Sale :reference cancelled',
            'body' => ':amount given back. Reason: :reason',
        ],
        'tab_limit_reached' => [
            'label' => 'Tab: limit reached',
            'title' => ':client\'s tab limit',
            'body' => 'The front desk could not add :amount: the tab is at :due of :limit.',
        ],
        'cash_float_differs' => [
            'label' => 'Till: different float at opening',
            'title' => ':staff opened with :float',
            'body' => 'The previous closing had left :proposed in the drawer.',
        ],
        'cash_gap' => [
            'label' => 'Till: difference at closing',
            'title' => ':gap difference in :staff\'s till',
            'body' => 'Explanation: :reason.',
        ],
        'cash_gap_large' => [
            'label' => 'Till: large difference (management)',
            'title' => 'Large till difference: :gap',
            'body' => ':staff\'s till. Explanation: :reason.',
        ],
        'cash_left_open' => [
            'label' => 'Till still open in the evening',
            'title' => ':staff\'s till is not closed',
            'body' => 'Opened :since. Nothing closes by itself: it closes by counting the drawer.',
        ],
        'cash_out_large' => [
            'label' => 'Till: large withdrawal (manager\'s code)',
            'title' => ':amount taken from :staff\'s till',
            'body' => ':category · :reason. Approved by :approver.',
        ],
        'discount_granted' => [
            'label' => 'Discount with the manager\'s code',
            'title' => ':percent% discount on :reference',
            'body' => ':discount, approved by :approver. Reason: :reason',
        ],
        'credit_note_issued' => [
            'label' => 'Credit note on an invoice',
            'title' => 'Credit note :reference on invoice :invoice',
            'body' => ':customer · :amount. Reason: :reason',
        ],
        'tab_reminded' => [
            'label' => 'Tab: reminder sent to the client',
            'title' => 'Tab reminder sent to :client',
            'body' => 'Their tab stands at :due, open for :days days.',
        ],
    ],
];
