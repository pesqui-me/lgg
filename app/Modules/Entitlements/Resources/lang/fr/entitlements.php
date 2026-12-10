<?php

declare(strict_types=1);

return [
    'panel' => [
        'title' => 'Droits d\'accès',
        'none' => 'Aucun droit d\'accès pour ce client.',
        'all_branches' => 'Toutes succursales',
        'period' => 'du :from au :to',
        'from' => 'à partir du :from',
        'sessions' => '{1} :count séance|[2,*] :count séances',
        'paused_days' => '{1} :count jour de pause|[2,*] :count jours de pause',
        'pause_period' => 'En pause du :from au :to',
        'cancelled' => 'Annulé : :reason',
    ],
    'status' => [
        'scheduled' => 'À venir',
        'active' => 'Actif',
        'paused' => 'En pause',
        'expired' => 'Expiré',
        'cancelled' => 'Annulé',
    ],
    'actions' => [
        'pause' => 'Mettre en pause',
        'resume' => 'Reprendre maintenant',
        'cancel' => 'Annuler le droit',
        'confirm_pause' => 'Confirmer la pause',
        'confirm_cancel' => 'Confirmer l\'annulation',
        'close' => 'Fermer',
    ],
    'pause' => [
        'start' => 'Début de la pause',
        'days' => 'Nombre de jours',
        'left' => '{0} Plus de jours de pause disponibles|{1} :count jour disponible|[2,*] :count jours disponibles',
        'reason' => 'Motif (facultatif)',
    ],
    'cancel' => [
        'reason' => 'Motif de l\'annulation',
        'hint' => 'Obligatoire. Il reste dans l\'historique du client.',
    ],
    'grant' => [
        'branch' => 'Succursale',
        'offer' => 'Offre',
        'starts_on' => 'Début',
        'action' => 'Ajouter le droit',
        'hint' => 'Une date de début future crée une prévente : le droit deviendra actif ce jour-là. L\'encaissement se fera avec le module Ventes.',
    ],
    'errors' => [
        'unknown_client' => 'Ce client n\'existe pas.',
        'offer_not_sold' => 'Cette offre n\'est pas vendue dans cette succursale.',
        'pause_not_allowed' => 'Ce droit ne peut pas être mis en pause.',
        'pause_in_past' => 'Une pause ne peut pas commencer dans le passé.',
        'pause_too_short' => 'Une pause dure au moins :min jours.',
        'pause_quota' => 'Il reste :left jours de pause pour ce droit.',
        'pause_overlap' => 'Cette pause chevauche une autre pause.',
        'no_pause' => 'Aucune pause en cours ou à venir.',
        'already_cancelled' => 'Ce droit est déjà annulé.',
        'reason_required' => 'Indiquez un motif d\'au moins 5 caractères.',
    ],
];
