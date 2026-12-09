<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => 'organisation',
        'branch' => 'succursale',
        'person' => 'personne',
    ],
    'settings' => [
        'inherited_from' => 'Hérité de : :scope',
        'default' => 'Valeur par défaut',
        'reset' => 'Revenir à la valeur héritée',
    ],
    'errors' => [
        'setting_unknown' => 'Le réglage « :key » n\'existe pas.',
        'setting_value' => 'La valeur saisie pour « :key » n\'est pas valide.',
        'setting_scope' => 'Le réglage « :key » ne peut pas être changé au niveau :scope.',
        'setting_scope_id' => 'Précisez la :scope concernée.',
        'branch_code_taken' => 'Le code « :code » est déjà utilisé par une autre succursale.',
        'branch_timezone' => 'Le fuseau horaire « :timezone » est inconnu.',
        'branch_licence_limit' => 'Votre licence permet :max succursale(s). Contactez l\'éditeur pour en ajouter.',
    ],
];
