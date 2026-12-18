<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\Passage;
use Carbon\CarbonImmutable;

/**
 * L'entrée a été annulée côté droits (mauvais client, carte lue par erreur) : le client n'est
 * plus compté en salle. La ligne reste au journal, barrée.
 */
final readonly class CancelEntrance
{
    public function handle(string $entryId, ?int $by = null): ?Passage
    {
        $passage = Passage::query()->withoutGlobalScope('branch')->where('entry_id', $entryId)->first();
        if ($passage === null || $passage->isCancelled()) {
            return $passage;
        }

        $passage->forceFill(['cancelled_at' => CarbonImmutable::now(), 'cancelled_by' => $by])->save();

        return $passage;
    }
}
