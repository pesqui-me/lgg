<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementGift;
use Carbon\CarbonImmutable;

/**
 * Ce qu'un gérant peut encore offrir seul à un client ce mois-ci : la limite de la succursale de
 * l'abonnement, moins les jours déjà offerts au client depuis le 1er (tous abonnements et toutes
 * succursales, qu'ils viennent du gérant ou de la direction).
 */
final readonly class GiftAllowance
{
    public function __construct(
        private BranchRules $rules,
        private BranchToday $today,
    ) {}

    /**
     * @return array{max: int, given: int, left: int, month: CarbonImmutable}
     */
    public function for(Entitlement $right): array
    {
        $today = $this->today->handle($right->branch_id);
        $max = $this->rules->giftMax($right->branch_id);
        $given = $this->given($right->person_id, $today);

        return ['max' => $max, 'given' => $given, 'left' => max(0, $max - $given), 'month' => $today->startOfMonth()];
    }

    /** Jours déjà offerts au client dans le mois civil de ce jour. */
    public function given(int $personId, CarbonImmutable $day): int
    {
        return (int) EntitlementGift::query()->withoutGlobalScope('branch')
            ->where('person_id', $personId)
            ->granted()
            ->whereBetween('granted_on', [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()])
            ->sum('days');
    }
}
