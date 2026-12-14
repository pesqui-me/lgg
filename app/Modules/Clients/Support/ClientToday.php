<?php

declare(strict_types=1);

namespace App\Modules\Clients\Support;

use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;

/**
 * « Aujourd'hui » pour la fiche client : le jour dans le fuseau de la succursale regardée (un
 * rappel, une carte étudiant qui expire).
 */
final readonly class ClientToday
{
    public function __construct(
        private BranchContext $context,
        private Branches $branches,
    ) {}

    public function date(): CarbonImmutable
    {
        return CarbonImmutable::now($this->zone())->startOfDay();
    }

    /**
     * Le fuseau de la succursale regardée ; en vue « toutes les succursales » (propriétaire), celui
     * de la première succursale, comme l'accueil ; sinon celui de l'application.
     */
    public function zone(): string
    {
        $branchId = $this->context->id() ?? ($this->branches->activeIds()[0] ?? null);

        return ($branchId === null ? null : $this->branches->timezone($branchId)) ?? (string) config('app.timezone');
    }
}
