<?php

declare(strict_types=1);

return [
    'module' => 'Accès',
    'access' => [
        'offline_check' => [
            'label' => 'Passages hors ligne à vérifier',
            'title' => ':count passage(s) hors ligne à vérifier à :branch',
            'body' => 'Entrés pendant la coupure, refusés au retour du réseau : :clients.',
        ],
        'lent_card' => [
            'label' => 'Carte prêtée ?',
            'title' => 'Carte prêtée ? :client à :branch',
            'body' => 'Sa carte est passée à :other :minutes min avant. Regardez la photo au prochain passage.',
        ],
        'let_in' => [
            'label' => 'Client laissé entrer',
            'title' => ':client laissé entrer à :branch',
            'body' => ':why. Motif : :motive. Par :by.',
        ],
    ],
];
