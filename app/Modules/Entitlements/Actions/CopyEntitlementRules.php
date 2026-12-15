<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Queries\BranchRules;

/**
 * Recopie les règles des abonnements d'une succursale vers d'autres (un clic pour que tous les
 * clubs fassent pareil).
 */
final readonly class CopyEntitlementRules
{
    public function __construct(
        private BranchRules $rules,
        private UpdateEntitlementRules $update,
    ) {}

    /**
     * @param  list<int>  $toBranchIds
     */
    public function handle(int $fromBranchId, array $toBranchIds, ?int $by = null): void
    {
        $pause = $this->rules->pause($fromBranchId);
        $presale = $this->rules->presaleDays($fromBranchId);
        $renewOnline = $this->rules->renewOnline($fromBranchId);
        foreach (array_unique($toBranchIds) as $branchId) {
            if ($branchId !== $fromBranchId) {
                $this->update->handle($branchId, $pause, $presale, $by, $renewOnline);
            }
        }
    }
}
