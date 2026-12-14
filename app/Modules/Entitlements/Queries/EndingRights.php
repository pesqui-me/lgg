<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Data\EndingRight;
use App\Modules\Entitlements\Models\Entitlement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les droits à relancer : ceux qui finissent dans une période (jours locaux de la succursale),
 * quand le client n'a pas déjà un autre droit qui va plus loin (renouvelé d'avance). Les séances à
 * l'unité, valables le jour même, ne sont ni à relancer ni un renouvellement.
 *
 * La fin d'un droit n'est pas stockée : base + jours de pause. Comme les pauses ne font que
 * reculer la fin, seuls les droits dont la base tombe avant la fin de la période comptent.
 */
final readonly class EndingRights
{
    public function __construct(private BranchToday $today) {}

    public function today(int $branchId): CarbonImmutable
    {
        return $this->today->handle($branchId);
    }

    /**
     * Droits de la succursale qui finissent entre $from et $to (inclus), du plus proche au plus lointain.
     *
     * @return list<EndingRight>
     */
    public function between(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $today = $this->today($branchId);

        $ending = Entitlement::query()->withoutGlobalScope('branch')
            ->with('pauses')
            ->where('branch_id', $branchId)
            ->where('kind', '!=', OfferKind::Single->value)
            ->whereNull('cancelled_at')
            ->whereNotNull('base_ends_on')
            ->whereDate('base_ends_on', '<=', $to->toDateString())
            ->where(fn (Builder $q) => $q->whereDate('base_ends_on', '>=', $from->toDateString())->orWhereHas('pauses'))
            ->get()
            ->filter(function (Entitlement $e) use ($from, $to): bool {
                $ends = $e->endsOn();

                return $ends !== null && $ends->betweenIncluded($from, $to);
            });

        if ($ending->isEmpty()) {
            return [];
        }

        // Un autre droit du même client qui va plus loin (ou sans fin) : déjà renouvelé.
        $others = Entitlement::query()->withoutGlobalScope('branch')
            ->with('pauses')
            ->whereIn('person_id', $ending->pluck('person_id')->unique()->all())
            ->where('kind', '!=', OfferKind::Single->value)
            ->whereNull('cancelled_at')
            ->get()
            ->groupBy('person_id');

        $rights = [];
        foreach ($ending as $entitlement) {
            /** @var CarbonImmutable $ends */
            $ends = $entitlement->endsOn();
            $renewed = ($others->get($entitlement->person_id) ?? collect())->contains(
                fn (Entitlement $other): bool => $other->id !== $entitlement->id
                    && ($other->endsOn() === null || $other->endsOn()->gt($ends)),
            );

            if (! $renewed) {
                $rights[] = new EndingRight($entitlement->id, $entitlement->person_id, $entitlement->offer_name, $ends, (int) $today->diffInDays($ends, false), $entitlement->offer_code);
            }
        }

        usort($rights, fn (EndingRight $a, EndingRight $b): int => [$a->endsOn, $a->entitlementId] <=> [$b->endsOn, $b->entitlementId]);

        return $rights;
    }
}
