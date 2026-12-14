<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;

/**
 * « Aujourd'hui » pour la fiche client : le jour dans le fuseau de la succursale regardée (un
 * rappel, une carte étudiant qui expire), sinon celui de l'application.
 */
final readonly class ClientToday
{
    public function __construct(
        private BranchContext $context,
        private Branches $branches,
    ) {}

    public function date(): CarbonImmutable
    {
        $branchId = $this->context->id();
        $tz = ($branchId === null ? null : $this->branches->timezone($branchId)) ?? (string) config('app.timezone');

        return CarbonImmutable::now($tz)->startOfDay();
    }
}
