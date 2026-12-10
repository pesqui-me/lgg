<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;

/**
 * La date du jour dans le fuseau de la succursale (un droit se compte en jours locaux).
 */
final readonly class BranchToday
{
    public function __construct(private Branches $branches) {}

    public function handle(int $branchId): CarbonImmutable
    {
        $tz = $this->branches->timezone($branchId) ?? (string) config('app.timezone');

        // Même représentation que les colonnes date : minuit, fuseau de l'application.
        return CarbonImmutable::parse(CarbonImmutable::now($tz)->toDateString(), (string) config('app.timezone'));
    }
}
