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
];
