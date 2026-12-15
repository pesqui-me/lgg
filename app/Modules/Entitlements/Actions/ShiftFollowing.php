<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementPause;
use Carbon\CarbonImmutable;

/**
 * La fin d'un abonnement a bougé (pause, reprise anticipée, début avancé) : les abonnements déjà
 * payés qui l'attendaient « à la suite » bougent d'autant, en chaîne, pour qu'aucun jour ne se
 * perde ni ne se chevauche. Seuls ceux qui n'ont pas encore commencé bougent ; leurs pauses
 * restent à leur place dans l'abonnement (elles bougent avec lui).
 */
final readonly class ShiftFollowing
{
    public function __construct(private BranchToday $today) {}

    /**
     * @param  CarbonImmutable  $oldEnd  le dernier jour de l'abonnement avant le changement
     * @return int le nombre d'abonnements décalés
     */
    public function handle(Entitlement $right, CarbonImmutable $oldEnd, ?int $by = null): int
    {
        $right->unsetRelation('pauses');
        $newEnd = $right->endsOn();
        if ($newEnd === null || $newEnd->equalTo($oldEnd)) {
            return 0;
        }
        $delta = (int) $oldEnd->diffInDays($newEnd, false);

        $followers = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->where('person_id', $right->person_id)
            ->where('id', '!=', $right->id)
            ->where('kind', OfferKind::Membership->value)
            ->whereNull('cancelled_at')
            ->whereDate('starts_on', $oldEnd->addDay()->toDateString())
            ->get();

        $moved = 0;
        foreach ($followers as $follower) {
            if (! $follower->starts_on->gt($this->today->handle($follower->branch_id))) {
                continue;
            }
            $followerEnd = $follower->endsOn();
            $from = $follower->starts_on;
            $follower->starts_on = $from->addDays($delta);
            if ($follower->base_ends_on !== null) {
                $follower->base_ends_on = $follower->base_ends_on->addDays($delta);
            }
            $follower->save();
            foreach ($follower->pauses as $pause) {
                $this->move($pause, $delta);
            }
            EntitlementEvent::query()->create([
                'entitlement_id' => $follower->id,
                'type' => 'shifted',
                'data' => [
                    'from' => $from->toDateString(),
                    'to' => $follower->starts_on->toDateString(),
                    'days' => $delta,
                    'after' => $right->offer_name,
                ],
                'created_by' => $by,
            ]);
            $moved++;
            if ($followerEnd !== null) {
                $moved += $this->handle($follower, $followerEnd, $by);
            }
        }

        return $moved;
    }

    private function move(EntitlementPause $pause, int $delta): void
    {
        $pause->starts_on = $pause->starts_on->addDays($delta);
        $pause->ends_on = $pause->ends_on->addDays($delta);
        $pause->save();
    }
}
