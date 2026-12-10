<?php

declare(strict_types=1);

return [
    'channels' => [
        'in_app' => 'Dans l\'application',
        'mail' => 'E-mail',
        'push' => 'Notification push',
        'whatsapp' => 'WhatsApp',
        'sms' => 'SMS',
    ],
    'importance' => [
        'info' => 'Information',
        'action' => 'À traiter',
        'urgent' => 'Urgent',
    ],
    'timing' => [
        'immediate' => 'Immédiat',
        'grouped' => 'Regroupé',
        'daily_digest' => 'Résumé du soir',
    ],
    'digest' => [
        'subject' => 'Résumé : :count notification(s)',
        'heading' => 'Votre résumé',
    ],
    'errors' => [
        'unknown_rule' => 'La règle « :code » n\'existe pas.',
        'mandatory' => 'La règle « :code » est obligatoire : elle ne peut pas être coupée.',
        'fields' => 'La règle « :code » ne peut pas être modifiée ainsi : :fields.',
    ],
    'bell' => [
        'label' => '{0} Notifications|{1} Notifications : 1 non lue|[2,*] Notifications : :count non lues',
    ],
    'inbox' => [
        'title' => 'Notifications',
        'mark_all' => 'Tout marquer comme lu',
        'mark_read' => 'Marquer comme lu',
        'see_all' => 'Voir toutes les notifications',
        'tab_all' => 'Toutes',
        'tab_todo' => 'À traiter (:count)',
        'open_action' => 'À traiter',
        'empty' => 'Aucune notification pour le moment.',
        'empty_todo' => 'Rien à traiter. Tout est à jour.',
    ],
    'preferences' => [
        'title' => 'Mes notifications',
        'intro' => 'Choisissez ce que vous recevez et par quel canal.',
        'rules_title' => 'Ce que je reçois',
        'mandatory' => 'Obligatoire : toujours envoyée.',
        'muted' => 'Coupée : vous ne la recevez plus.',
        'mute' => 'Couper',
        'unmute' => 'Réactiver',
        'empty' => 'Aucune notification ne vous concerne pour le moment.',
        'quiet_title' => 'Heures calmes',
        'quiet_intro' => 'Pendant ce créneau, seules les notifications urgentes vous dérangent. Les autres arrivent à la fin.',
        'quiet_enabled' => 'Activer les heures calmes',
        'quiet_start' => 'Début',
        'quiet_end' => 'Fin',
        'save' => 'Enregistrer',
        'saved' => 'Enregistré.',
        'link' => 'Réglages',
    ],
];
