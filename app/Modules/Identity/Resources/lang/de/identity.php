<?php

declare(strict_types=1);

return [
    'roles' => [
        'owner' => 'Inhaber',
        'director' => 'Geschäftsleitung',
        'manager' => 'Filialleitung',
        'cashier' => 'Kasse',
        'reception' => 'Empfang',
        'coach' => 'Trainer',
    ],
    'errors' => [
        'email_taken' => 'Die Adresse „:email“ wird bereits von einem anderen Konto verwendet.',
        'branch_required' => 'Wählen Sie die Filiale für diese Rolle.',
        'organization_role_has_no_branch' => 'Diese Rolle gilt für die ganze Organisation: Wählen Sie keine Filiale.',
        'unknown_branch' => 'Diese Filiale existiert nicht oder wurde archiviert.',
        'not_allowed' => 'Sie dürfen diese Änderung nicht vornehmen.',
        'last_owner' => 'Mindestens ein aktiver Inhaber muss bleiben.',
        'self' => 'Sie können Ihr eigenes Konto nicht sperren.',
    ],
    'command' => [
        'account' => 'Mein Konto',
        'account_keywords' => 'Profil, Stationscode, Code, Passwort, Konto',
    ],
];
