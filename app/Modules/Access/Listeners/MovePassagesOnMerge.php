<?php

declare(strict_types=1);

namespace App\Modules\Access\Listeners;

use App\Modules\Access\Models\Passage;
use App\Modules\Clients\Events\ClientsMerged;

/**
 * Les passages d'un doublon fusionné passent sur la fiche gardée.
 */
final class MovePassagesOnMerge
{
    public function handle(ClientsMerged $event): void
    {
        Passage::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
            ->update(['person_id' => $event->keptId]);
    }
}
