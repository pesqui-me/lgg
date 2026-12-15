<?php

declare(strict_types=1);

return [
    'module' => 'Ventes',
    'sales' => [
        'sale_refunded' => [
            'label' => 'Vente remboursée',
            'title' => 'Vente :reference remboursée',
            'body' => ':amount rendus. Motif : :reason',
        ],
        'sale_cancelled' => [
            'label' => 'Vente annulée dans les 15 minutes',
            'title' => 'Vente :reference annulée',
            'body' => ':amount rendus. Motif : :reason',
        ],
        'tab_limit_reached' => [
            'label' => 'Ardoise : plafond atteint',
            'title' => 'Plafond de l\'ardoise de :client',
            'body' => 'L\'accueil n\'a pas pu ajouter :amount : l\'ardoise est à :due sur :limit.',
        ],
    ],
];
