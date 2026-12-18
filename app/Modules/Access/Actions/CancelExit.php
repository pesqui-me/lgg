<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\Passage;
use Carbon\CarbonImmutable;

/**
 * Une sortie notée par erreur (carte repassée pour autre chose, mauvais client) est annulée : le
 * client est de nouveau en salle. La sortie reste au journal, barrée, avec qui l'a annulée.
 */
final readonly class CancelExit
{
    public function handle(Passage $exit, ?int $by = null): Passage
    {
        if ($exit->kind !== PassageKind::Out) {
            throw AccessRefused::because('not_an_exit');
        }
        if ($exit->isCancelled()) {
            throw AccessRefused::because('exit_already_cancelled');
        }

        $exit->forceFill(['cancelled_at' => CarbonImmutable::now(), 'cancelled_by' => $by])->save();

        return $exit;
    }
}
