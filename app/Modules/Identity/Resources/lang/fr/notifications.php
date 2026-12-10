<?php

declare(strict_types=1);

return [
    'module' => 'Personnel',
    'identity' => [
        'staff_invited' => [
            'label' => 'Mot d\'accueil à la création de mon compte',
            'title' => 'Bienvenue dans l\'équipe',
            'body' => 'Bonjour :name, un compte a été créé pour vous. Vos notifications arrivent ici.',
        ],
        'staff_role_assigned' => [
            'label' => 'Changement de mon rôle',
            'title' => 'Votre rôle a changé',
            'body' => 'Bonjour :name, votre rôle a été mis à jour. Reconnectez-vous pour voir vos nouveaux accès.',
        ],
        'staff_suspended' => [
            'label' => 'Compte du personnel suspendu',
            'title' => 'Compte du personnel suspendu',
            'body' => 'Un compte du personnel vient d\'être suspendu.',
        ],
    ],
];
