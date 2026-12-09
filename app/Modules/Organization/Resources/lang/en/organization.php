<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => 'organisation',
        'branch' => 'branch',
        'person' => 'person',
    ],
    'settings' => [
        'inherited_from' => 'Inherited from: :scope',
        'default' => 'Default value',
        'reset' => 'Reset to inherited value',
    ],
    'errors' => [
        'setting_unknown' => 'The setting ":key" does not exist.',
        'setting_value' => 'The value entered for ":key" is not valid.',
        'setting_scope' => 'The setting ":key" cannot be changed at :scope level.',
        'setting_scope_id' => 'Please specify the :scope.',
        'branch_code_taken' => 'The code ":code" is already used by another branch.',
        'branch_timezone' => 'The time zone ":timezone" is unknown.',
        'branch_licence_limit' => 'Your licence allows :max branch(es). Contact the publisher to add more.',
    ],
];
