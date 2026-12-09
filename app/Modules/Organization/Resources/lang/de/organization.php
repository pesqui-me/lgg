<?php

declare(strict_types=1);

return [
    'scopes' => [
        'organization' => 'Organisation',
        'branch' => 'Filiale',
        'person' => 'Person',
    ],
    'settings' => [
        'inherited_from' => 'Übernommen von: :scope',
        'default' => 'Standardwert',
        'reset' => 'Auf übernommenen Wert zurücksetzen',
    ],
    'errors' => [
        'setting_unknown' => 'Die Einstellung „:key“ existiert nicht.',
        'setting_value' => 'Der für „:key“ eingegebene Wert ist ungültig.',
        'setting_scope' => 'Die Einstellung „:key“ kann auf Ebene :scope nicht geändert werden.',
        'setting_scope_id' => 'Bitte geben Sie die :scope an.',
        'branch_code_taken' => 'Der Code „:code“ wird bereits von einer anderen Filiale verwendet.',
        'branch_timezone' => 'Die Zeitzone „:timezone“ ist unbekannt.',
        'branch_licence_limit' => 'Ihre Lizenz erlaubt :max Filiale(n). Wenden Sie sich an den Anbieter, um weitere hinzuzufügen.',
    ],
];
