<?php

declare(strict_types=1);

/*
 * Clés des fournisseurs de paiement en ligne. Elles restent dans le .env du serveur, saisies par
 * l'exploitant ; jamais en base ni dans le dépôt. L'activation de chaque fournisseur se fait
 * dans l'application (écran Paiements en ligne).
 */
return [
    'fedapay' => [
        'sandbox' => (bool) env('FEDAPAY_SANDBOX', true),
        'secret_key' => env('FEDAPAY_SECRET_KEY', ''),
        'webhook_secret' => env('FEDAPAY_WEBHOOK_SECRET', ''),
    ],

    'kkiapay' => [
        'sandbox' => (bool) env('KKIAPAY_SANDBOX', true),
        'public_key' => env('KKIAPAY_PUBLIC_KEY', ''),
        'private_key' => env('KKIAPAY_PRIVATE_KEY', ''),
        'secret' => env('KKIAPAY_SECRET', ''),
        'webhook_secret' => env('KKIAPAY_WEBHOOK_SECRET', ''),
    ],

    // Délai accordé à un client pour payer avant que la demande ne soit plus proposée.
    'expires_after_minutes' => 60,
];
