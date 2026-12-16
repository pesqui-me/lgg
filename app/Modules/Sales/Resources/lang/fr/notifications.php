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
        'cash_out_large' => [
            'label' => 'Caisse : grosse sortie (code du gérant)',
            'title' => ':amount sortis de la caisse de :staff',
            'body' => ':category · :reason. Accordé par :approver.',
        ],
        'discount_granted' => [
            'label' => 'Remise avec le code du gérant',
            'title' => 'Remise de :percent % sur :reference',
            'body' => ':discount, accordée par :approver. Motif : :reason',
        ],
        'credit_note_issued' => [
            'label' => 'Avoir sur une facture',
            'title' => 'Avoir :reference sur la facture :invoice',
            'body' => ':customer · :amount. Motif : :reason',
        ],
        'tab_reminded' => [
            'label' => 'Ardoise : rappel envoyé au client',
            'title' => 'Rappel d\'ardoise envoyé à :client',
            'body' => 'Son ardoise est à :due, ouverte depuis :days jours.',
        ],
    ],
];
