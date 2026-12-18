<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\Room;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;

/**
 * La carte d'un client déjà en salle repasse : c'est sa sortie, si la salle le veut et si
 * l'entrée date d'au moins 15 minutes (avant, c'est la même entrée relue). Sinon rien : le scan
 * continue comme d'habitude.
 */
final readonly class ExitOnRescan
{
    public function __construct(private AccessRules $rules, private Room $room, private RecordExit $exit) {}

    public function handle(int $personId, int $branchId, EntrySource $source, ?int $by = null): ?Passage
    {
        if (! $this->rules->exitOnRescan($branchId)) {
            return null;
        }
        $entrance = $this->room->entranceOf($personId, $branchId);
        if ($entrance === null || $entrance->happened_at->gt(CarbonImmutable::now()->subMinutes(AccessRules::REPEAT_MINUTES))) {
            return null;
        }

        return $this->exit->handle($personId, $branchId, $source, $by);
    }
}
