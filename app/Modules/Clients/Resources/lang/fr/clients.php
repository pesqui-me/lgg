<?php

declare(strict_types=1);

return [
    'nav' => 'Clients',
    'list' => [
        'title' => 'Clients',
        'intro' => 'Une seule fiche par client, valable dans toutes les succursales.',
        'new' => 'Nouveau client',
        'search' => 'Rechercher',
        'search_hint' => 'Code, nom, téléphone ou e-mail',
        'show_archived' => 'Voir les fiches archivées',
        'empty' => 'Aucun client pour le moment.',
        'no_match' => 'Aucun client ne correspond à cette recherche.',
    ],
    'form' => [
        'new' => 'Nouveau client',
        'identity' => 'Identité et contact',
        'create' => 'Créer la fiche',
        'save' => 'Enregistrer',
        'created' => 'Fiche créée. Code client : :code',
        'saved' => 'Fiche enregistrée.',
        'since' => 'Client depuis le :date',
        'contact_hint' => 'Un téléphone ou un e-mail est obligatoire, pour retrouver le client et le prévenir.',
        'archive' => 'Archiver la fiche',
        'archive_confirm' => 'Archiver cette fiche ? Elle restera consultable et pourra être restaurée.',
        'archived' => 'Fiche archivée.',
        'archived_badge' => 'Archivée',
        'restore' => 'Restaurer la fiche',
    ],
    'fields' => [
        'first_name' => 'Prénom',
        'last_name' => 'Nom',
        'phone' => 'Téléphone',
        'email' => 'E-mail',
        'birth_date' => 'Date de naissance',
        'gender' => 'Genre',
        'not_said' => 'Non précisé',
        'home_branch' => 'Succursale d\'inscription',
        'notes' => 'Notes internes',
    ],
    'genders' => [
        'f' => 'Femme',
        'm' => 'Homme',
        'x' => 'Autre',
    ],
    'duplicates' => [
        'title' => 'Ce client existe peut-être déjà. Vérifiez ces fiches avant d\'en créer une nouvelle :',
        'create_anyway' => 'Ce n\'est pas la même personne, créer quand même',
    ],
    'merge' => [
        'title' => 'Fusionner un doublon',
        'intro' => 'Si ce client a une deuxième fiche, saisissez son code : ses informations manquantes seront reprises ici, puis elle sera archivée. Le code :code est conservé.',
        'code' => 'Code de la fiche en double',
        'action' => 'Fusionner',
        'confirm' => 'Fusionner ce doublon dans cette fiche ? Cette opération ne se défait pas.',
        'done' => 'Fiche :code fusionnée dans celle-ci.',
    ],
    'errors' => [
        'name_required' => 'Le prénom et le nom sont obligatoires.',
        'email_invalid' => 'Cette adresse e-mail n\'est pas valide.',
        'contact_required' => 'Indiquez au moins un téléphone ou un e-mail.',
        'unknown_branch' => 'Cette succursale n\'existe pas.',
        'merged' => 'Cette fiche a été fusionnée dans une autre.',
        'merge_same' => 'On ne peut pas fusionner une fiche avec elle-même.',
        'merge_archived' => 'Les deux fiches doivent être actives pour être fusionnées.',
        'not_found' => 'Aucune fiche active avec ce code.',
    ],
    'home' => [
        'figure_new' => 'Nouveaux clients',
    ],
    'command' => [
        'group' => 'Clients',
        'new' => 'Nouveau client',
        'new_named' => 'Nouveau client « :term »',
        'keywords' => 'client, fiche, inscrire, inscription, ajouter, créer, membre',
    ],
];
