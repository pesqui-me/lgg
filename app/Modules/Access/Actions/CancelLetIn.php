<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Passage;
use Carbon\CarbonImmutable;

/**
 * Un client laissé entrer par erreur (mauvaise fiche, il est finalement reparti) : le passage est
 * annulé, il n'est plus en salle ni « à régulariser ». Rien n'est effacé.
 */
final readonly class CancelLetIn
{
    public function handle(Passage $passage, ?int $by = null): Passage
    {
        if (! $passage->isLetIn()) {
            throw AccessRefused::because('not_a_let_in');
        }
        if ($passage->isCancelled()) {
            throw AccessRefused::because('let_in_already_cancelled');
        }

        $passage->forceFill(['cancelled_at' => CarbonImmutable::now(), 'cancelled_by' => $by])->save();

        return $passage;
    }
}
