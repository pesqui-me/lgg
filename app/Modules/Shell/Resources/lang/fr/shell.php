<?php

declare(strict_types=1);

return [
    'nav' => [
        'home' => 'Accueil',
        'settings' => 'Réglages',
    ],
    'menu' => [
        'open' => 'Ouvrir le menu',
        'close' => 'Fermer le menu',
    ],
    'header' => [
        'all_branches' => 'Toutes les succursales',
        'datetime' => 'dddd D MMMM · H [h] mm',
    ],
    'user' => [
        'logout' => 'Se déconnecter',
    ],
    'settings' => [
        'title' => 'Réglages',
        'intro' => 'Les réglages de l\'entreprise. Chacun ne voit ici que ce qu\'il a le droit de régler ; le reste de l\'équipe n\'y a pas accès.',
    ],
    'home' => [
        'all_branches' => 'Toutes les succursales',
        'morning' => 'Bonjour :name',
        'evening' => 'Bonsoir :name',
        'new_sale' => 'Nouvelle vente',
        'new_client' => 'Nouveau client',
        'search_label' => 'Rechercher un client',
        'search_placeholder' => 'Rechercher un client : nom, téléphone ou code',
        'search_submit' => 'Rechercher',
        'todo' => [
            'title' => 'À faire aujourd\'hui',
            'none' => 'Rien en attente : tout est à jour.',
        ],
        'day' => [
            'title' => 'La journée à :branch',
            'subtitle' => 'Comparée à un :weekday habituel, à la même heure',
            'no_history' => 'Aujourd\'hui. La comparaison viendra après quelques semaines d\'activité.',
            'usual' => 'habituel :value',
            'now' => 'aujourd\'hui',
        ],
        'point' => [
            'title' => 'Point du jour',
            'subtitle' => 'Prêt à coller dans WhatsApp.',
            'heading' => 'Point du jour · :branch',
            'when' => ':date, :time',
            'todo' => 'À faire :',
            'usual' => 'habituel : :value',
            'line' => ':label : :value',
            'copy' => 'Copier',
            'copied' => 'Copié',
            'share' => 'WhatsApp',
        ],
        'branches' => [
            'title' => 'Vos clubs',
            'period' => 'Période',
            'all' => 'Toutes les succursales',
            'periods' => ['jour' => 'Aujourd\'hui', 'semaine' => 'Semaine', 'mois' => 'Mois'],
            'versus' => ['jour' => 'Comparé à un même jour habituel, à la même heure.', 'semaine' => 'Comparé à la semaine dernière, au même moment.', 'mois' => 'Comparé au mois dernier, au même moment.'],
            'todos' => '{1} :count à faire|[2,*] :count à faire',
            'open' => 'Voir :branch',
        ],
    ],
    'command' => [
        'label' => 'Barre de commande',
        'open' => 'Ouvrir la barre de commande',
        'placeholder' => 'Rechercher un client, une vente, une action…',
        'input_label' => 'Rechercher',
        'actions' => 'Actions',
        'go_to' => 'Aller à',
        'empty' => 'Rien trouvé pour « :term ».',
        'count' => '{0} Aucun résultat|{1} :count résultat|[2,*] :count résultats',
        'close' => 'Fermer',
        'enter_to_open' => 'Entrée pour ouvrir',
        'hint_choose' => 'choisir',
        'hint_open' => 'ouvrir',
        'hint_close' => 'fermer',
        'keys' => [
            'shift' => 'Maj',
            'enter' => 'Entrée',
            'esc' => 'Échap',
        ],
        'help' => [
            'title' => 'Raccourcis clavier',
            'button' => 'Raccourcis',
            'open_bar' => 'Ouvrir la barre de commande',
            'show_help' => 'Afficher les raccourcis',
            'choose' => 'Choisir une ligne',
            'open_line' => 'Ouvrir la ligne choisie',
            'close' => 'Fermer la barre ou l\'aide',
        ],
    ],
];
