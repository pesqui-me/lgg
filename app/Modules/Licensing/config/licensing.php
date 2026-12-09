<?php

declare(strict_types=1);

return [
    // Clé publique Ed25519 de l'éditeur (base64). Publique : peut vivre dans le dépôt.
    'public_key' => env('LICENCE_PUBLIC_KEY', ''),

    // Clé de licence de cette installation, fournie par l'éditeur.
    'key' => env('LICENCE_KEY'),

    // Identifiant de cette installation ; la clé n'est valable que pour lui.
    'installation_id' => env('LICENCE_INSTALLATION_ID', ''),

    // Jours de fonctionnement normal après la date de fin, avant la lecture seule.
    'grace_days' => 15,
];
