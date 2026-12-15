<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Models\Entitlement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Ce que change une pause avant qu'on la confirme : le jour de la reprise, la nouvelle fin de
 * l'abonnement, et les abonnements déjà payés « à la suite » qui reculent d'autant (même règle
 * que ShiftFollowing : seulement ceux qui n'ont pas commencé).
 */
final readonly class PausePreview
{
    /**
     * @param  Collection<int, Entitlement>  $rights  les droits du client, pauses chargées
     * @param  callable(int): CarbonImmutable  $todayFor
     * @return array{back: CarbonImmutable, oldEnd: CarbonImmutable|null, newEnd: CarbonImmutable|null, shifted: list<array{name: string, from: CarbonImmutable, to: CarbonImmutable|null}>}
     */
    public function for(Collection $rights, Entitlement $right, CarbonImmutable $start, int $days, callable $todayFor): array
    {
        $oldEnd = $right->endsOn();
        $shifted = [];
        $end = $oldEnd;
        $seen = [$right->id];
        while ($end !== null) {
            $next = $rights->first(fn (Entitlement $e): bool => ! in_array($e->id, $seen, true)
                && $e->kind === OfferKind::Membership && $e->cancelled_at === null
                && $e->starts_on->equalTo($end->addDay()) && $e->starts_on->gt($todayFor($e->branch_id)));
            if ($next === null) {
                break;
            }
            $seen[] = $next->id;
            $end = $next->endsOn();
            $shifted[] = ['name' => $next->offer_name, 'from' => $next->starts_on->addDays($days), 'to' => $end?->addDays($days)];
        }

        return [
            'back' => $start->addDays($days),
            'oldEnd' => $oldEnd,
            'newEnd' => $oldEnd?->addDays($days),
            'shifted' => $shifted,
        ];
    }
}
