<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * Événement qui clôt un élément « à traiter » (ex. dépense validée) : il disparaît pour
 * tous ceux qui l'avaient reçu.
 */
interface ResolvesActionItem
{
    public function resolvedActionKey(): string;
}
