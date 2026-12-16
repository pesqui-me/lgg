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
        'cash_float_differs' => [
            'label' => 'Caisse : fond différent à l\'ouverture',
            'title' => ':staff a ouvert avec :float',
            'body' => 'La fermeture précédente avait laissé :proposed dans le tiroir.',
        ],
        'cash_gap' => [
            'label' => 'Caisse : écart à la fermeture',
            'title' => 'Écart de :gap dans la caisse de :staff',
            'body' => 'Explication : :reason.',
        ],
        'cash_gap_large' => [
            'label' => 'Caisse : gros écart (direction)',
            'title' => 'Gros écart de caisse : :gap',
            'body' => 'Caisse de :staff. Explication : :reason.',
        ],
        'cash_left_open' => [
            'label' => 'Caisse encore ouverte le soir',
            'title' => 'La caisse de :staff n\'est pas fermée',
            'body' => 'Ouverte :since. Rien ne se ferme tout seul : elle se ferme en comptant le tiroir.',
        ],
    ],
];
