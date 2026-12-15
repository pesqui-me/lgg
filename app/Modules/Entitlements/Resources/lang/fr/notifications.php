<?php

declare(strict_types=1);

return [
    'module' => 'Abonnements',
    'entitlements' => [
        'pause_requested' => [
            'label' => 'Pause demandée depuis le téléphone',
            'title' => 'Pause demandée : :client',
            'body' => ':offer, :days jours à partir du :from : à accepter ou refuser sur sa fiche.',
        ],
        'reminder_ends_soon' => [
            'label' => 'Fin d\'abonnement dans 7 jours',
            'title' => 'Fin d\'abonnement dans 7 jours : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
        'reminder_ends_tomorrow' => [
            'label' => 'Fin d\'abonnement demain',
            'title' => 'Fin d\'abonnement demain : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
        'reminder_ended' => [
            'label' => 'Fini depuis 3 jours, pas renouvelé',
            'title' => 'Fini depuis 3 jours, pas renouvelé : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
        'reminder_pause_ends' => [
            'label' => 'Retour de pause dans 3 jours',
            'title' => 'Retour de pause dans 3 jours : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
        'reminder_pass_low' => [
            'label' => 'Carnet presque fini',
            'title' => 'Carnet presque fini : :count client(s)',
            'body' => ':clients. À voir dans Relances.',
        ],
        'days_gifted' => [
            'label' => 'Jours offerts par le gérant',
            'title' => 'Jours offerts : :client',
            'body' => ':days j sur :offer · :reason · par :by.',
        ],
        'gift_requested' => [
            'label' => 'Jours offerts demandés à la direction',
            'title' => 'Jours offerts à décider : :client',
            'body' => ':days j sur :offer · :reason · demandé par :by. À accorder ou refuser sur sa fiche.',
        ],
        'gift_accepted' => [
            'label' => 'Jours offerts accordés par la direction',
            'title' => 'Jours offerts accordés : :client',
            'body' => 'La direction offre :days j sur :offer. Vous pouvez prévenir le client.',
        ],
        'gift_refused' => [
            'label' => 'Jours offerts refusés par la direction',
            'title' => 'Jours offerts refusés : :client',
            'body' => 'La direction ne donne pas les :days j demandés sur :offer. Son mot est dans l\'historique du client.',
        ],
        'access_blocked' => [
            'label' => 'Accès bloqué par le gérant',
            'title' => 'Accès bloqué : :client',
            'body' => ':reason · par :by. Le scan refuse ses entrées jusqu\'au déblocage.',
        ],
        'blocked_at_desk' => [
            'label' => 'Client bloqué à l\'accueil',
            'title' => 'À l\'accueil : :client (accès bloqué)',
            'body' => ':reason. :by vous attend à l\'accueil. Débloquez depuis sa fiche si c\'est réglé.',
        ],
        'branch_closed' => [
            'label' => 'Fermeture exceptionnelle',
            'title' => 'Salle fermée :dates',
            'body' => ':reason · noté par :by. :effect',
        ],
        'weekly_report' => [
            'label' => 'Point du lundi',
            'title' => 'Point de la semaine · :branch',
            'body' => 'Semaine :week : :summary',
        ],
        'transferred' => [
            'label' => 'Abonnement transféré',
            'title' => 'Abonnement transféré : :client',
            'body' => ':offer · :what · :origin · :reason · par :by.',
        ],
    ],
];
