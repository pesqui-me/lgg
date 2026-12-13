<?php

declare(strict_types=1);

return [
    'providers' => [
        'fedapay' => 'Mobile Money et carte bancaire',
        'kkiapay' => 'Mobile Money, carte bancaire et portefeuille KkiaPay',
    ],
    'status' => [
        'succeeded' => 'Payé',
        'pending' => 'En attente',
        'expired' => 'Non abouti',
    ],
    'checkout' => [
        'title' => 'Paiement',
        'choose' => 'Comment souhaitez-vous payer ?',
        'pay_with' => 'Payer avec',
        'redirecting' => 'Ouverture du paiement…',
        'paid' => 'Paiement reçu, merci !',
        'paid_hint' => 'Votre paiement via :provider est confirmé.',
        'continue' => 'Continuer',
        'back' => 'Retour',
        'expired' => 'Cette demande de paiement a expiré. Recommencez depuis le site.',
        'not_confirmed' => 'Votre paiement n\'est pas encore confirmé. Si vous avez payé, la confirmation arrive dans quelques instants ; sinon, vous pouvez réessayer.',
        'unavailable' => 'Le paiement en ligne n\'est pas disponible pour le moment.',
    ],
    'settings' => [
        'nav_description' => 'Moyens de paiement en ligne proposés aux clients.',
        'nav' => 'Paiement en ligne',
        'title' => 'Paiement en ligne',
        'intro' => 'Activez les moyens de paiement proposés à vos clients sur le site. Si plusieurs sont actifs, le client choisit.',
        'providers' => 'Fournisseurs',
        'keys_ok' => 'Clés en place',
        'keys_missing' => 'Clés manquantes sur le serveur',
        'sandbox' => 'Mode test',
        'live' => 'Mode réel',
        'currency_unsupported' => ':currency non acceptée',
        'webhook' => 'Adresse de notification à déclarer chez le fournisseur',
        'keys_hint' => 'Les clés de chaque fournisseur sont saisies sur le serveur (fichier .env), jamais dans l\'application.',
        'save' => 'Enregistrer',
        'saved' => 'Réglages enregistrés.',
        'test' => 'Faire un paiement d\'essai',
        'test_description' => 'Paiement d\'essai',
        'not_licensed' => 'Votre licence ne comprend pas encore le paiement en ligne. Contactez l\'éditeur pour l\'activer.',
        'recent' => 'Derniers paiements',
        'none' => 'Aucun paiement pour l\'instant.',
    ],
    'errors' => [
        'amount' => 'Le montant doit être positif.',
        'no_provider' => 'Aucun moyen de paiement en ligne n\'est actif.',
        'closed' => 'Cette demande de paiement n\'est plus payable.',
        'provider_unavailable' => ':provider n\'est pas disponible.',
        'gateway' => ':provider ne répond pas pour le moment. Réessayez dans un instant.',
    ],
];
