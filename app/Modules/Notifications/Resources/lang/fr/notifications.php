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
];
