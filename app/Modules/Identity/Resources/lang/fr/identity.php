<?php

declare(strict_types=1);

return [
    'roles' => [
        'owner' => 'Propriétaire',
        'director' => 'Direction',
        'manager' => 'Gérant',
        'cashier' => 'Caisse',
        'reception' => 'Accueil',
        'coach' => 'Coach',
    ],
    'errors' => [
        'email_taken' => 'L\'adresse « :email » est déjà utilisée par un autre compte.',
        'branch_required' => 'Choisissez la succursale pour ce rôle.',
        'organization_role_has_no_branch' => 'Ce rôle couvre toute l\'organisation : ne choisissez pas de succursale.',
        'unknown_branch' => 'Cette succursale n\'existe pas ou a été archivée.',
        'not_allowed' => 'Vous n\'avez pas le droit de faire cette modification.',
        'last_owner' => 'Il faut garder au moins un propriétaire actif.',
        'self' => 'Vous ne pouvez pas suspendre votre propre compte.',
    ],
    'command' => [
        'account' => 'Mon compte',
        'account_keywords' => 'profil, code de poste, code, mot de passe, compte',
    ],
];
