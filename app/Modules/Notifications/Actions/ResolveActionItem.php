<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Models\StaffNotification;
use Carbon\CarbonImmutable;

/**
 * Un élément « à traiter » a été traité : il disparaît pour tous ceux qui l'avaient reçu.
 */
final readonly class ResolveActionItem
{
    public function handle(string $actionKey): int
    {
        return StaffNotification::query()
            ->where('action_key', $actionKey)
            ->whereNull('resolved_at')
            ->update(['resolved_at' => CarbonImmutable::now()]);
    }
}
