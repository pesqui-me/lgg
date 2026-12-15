<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Data\ChangeableRight;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use Carbon\CarbonImmutable;

/**
 * L'abonnement qu'un changement de formule remplacerait : celui qui couvre le client aujourd'hui
 * dans cette succursale. Un changement n'est possible que sur un abonnement commencé avant
 * aujourd'hui, sans pause en cours ou prévue, sans demande en attente, et sans rien de payé
 * après lui (sinon la nouvelle formule chevaucherait ce qui suit).
 */
final readonly class ChangeableRights
{
    public function __construct(private BranchToday $today) {}

    public function for(int $personId, int $branchId): ?ChangeableRight
    {
        $today = $this->today->handle($branchId);
        $right = Entitlement::query()->withoutGlobalScope('branch')
            ->with(['pauses', 'gifts', 'closureRights'])
            ->where('person_id', $personId)
            ->where('branch_id', $branchId)
            ->where('kind', OfferKind::Membership->value)
            ->whereNull('cancelled_at')
            ->whereNotNull('base_ends_on')
            ->whereDate('starts_on', '<=', $today->toDateString())
            ->orderByDesc('starts_on')
            ->get()
            ->first(fn (Entitlement $e): bool => $e->endsOn() !== null && $e->endsOn()->gte($today));

        return $right !== null ? $this->of($right, $today) : null;
    }

    /** Ce droit (chargé avec ses pauses, jours offerts et jours de fermeture), à cette date. */
    public function of(Entitlement $right, CarbonImmutable $today): ChangeableRight
    {
        /** @var CarbonImmutable $ends */
        $ends = $right->endsOn();
        /** @var CarbonImmutable $base */
        $base = $right->base_ends_on;
        $bonus = $right->giftedDays() + $right->closureDays();
        $paid = max(1, (int) $right->starts_on->diffInDays($base) + 1 - $bonus);
        $left = max(0, (int) $today->diffInDays($ends, false) + 1);

        return new ChangeableRight(
            $right->id,
            $right->public_id,
            $right->offer_name,
            $right->offer_code,
            $right->starts_on,
            $ends,
            $paid,
            $left,
            $bonus,
            max(0, min($paid, $left - $bonus)),
            $this->blocker($right, $today),
        );
    }

    private function blocker(Entitlement $right, CarbonImmutable $today): ?string
    {
        if ($right->starts_on->gte($today)) {
            return ChangeableRight::STARTED_TODAY;
        }
        if ($right->pauses->contains(fn ($p): bool => $p->ends_on->gte($today))) {
            return ChangeableRight::PAUSED;
        }
        $pending = EntitlementPauseRequest::query()->withoutGlobalScope('branch')->pending()->where('entitlement_id', $right->id)->exists()
            || EntitlementGift::query()->withoutGlobalScope('branch')->pending()->where('entitlement_id', $right->id)->exists();
        if ($pending) {
            return ChangeableRight::PENDING;
        }
        $later = Entitlement::query()->withoutGlobalScope('branch')
            ->where('person_id', $right->person_id)
            ->where('id', '!=', $right->id)
            ->where('kind', OfferKind::Membership->value)
            ->whereNull('cancelled_at')
            ->whereDate('starts_on', '>', $today->toDateString())
            ->exists();

        return $later ? ChangeableRight::SCHEDULED : null;
    }
}
