<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Data\EndingRight;
use App\Modules\Entitlements\Models\Entitlement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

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
     * Droits de la succursale qui finissent entre $from et $to (inclus), du plus proche au plus
     * lointain ; sans ceux déjà renouvelés, sauf avec $withRenewed (chiffres du mois).
     *
     * @return list<EndingRight>
     */
    public function between(int $branchId, CarbonImmutable $from, CarbonImmutable $to, bool $withRenewed = false): array
    {
        $ending = $this->query($branchId)
            ->whereDate('base_ends_on', '<=', $to->toDateString())
            ->where(fn (Builder $q) => $q->whereDate('base_ends_on', '>=', $from->toDateString())->orWhereHas('pauses'))
            ->get()
            ->filter(function (Entitlement $e) use ($from, $to): bool {
                $ends = $e->endsOn();

                return $ends !== null && $ends->betweenIncluded($from, $to);
            });

        return $this->rights($branchId, $ending, $withRenewed);
    }

    /**
     * Ces droits-là, où que tombe leur fin (un client à rappeler ce jour) ; sans ceux déjà
     * renouvelés ni annulés.
     *
     * @param  list<int>  $ids
     * @return list<EndingRight>
     */
    public function only(int $branchId, array $ids): array
    {
        return $ids === [] ? [] : $this->rights($branchId, $this->query($branchId)->whereIn('id', $ids)->get(), false);
    }

    /**
     * @return Builder<Entitlement>
     */
    private function query(int $branchId): Builder
    {
        return Entitlement::query()->withoutGlobalScope('branch')
            ->with('pauses')
            ->where('branch_id', $branchId)
            ->where('kind', '!=', OfferKind::Single->value)
            ->whereNull('cancelled_at')
            ->whereNotNull('base_ends_on')
            // Un abonnement transféré n'est pas « arrivé à sa fin » : rien à relancer.
            ->whereDoesntHave('transferOut');
    }

    /**
     * @param  Collection<int, Entitlement>  $ending
     * @return list<EndingRight>
     */
    private function rights(int $branchId, Collection $ending, bool $withRenewed): array
    {
        if ($ending->isEmpty()) {
            return [];
        }
        $today = $this->today($branchId);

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

            if (! $renewed || $withRenewed) {
                $rights[] = new EndingRight(
                    $entitlement->id, $entitlement->person_id, $entitlement->offer_name, $ends, (int) $today->diffInDays($ends, false),
                    $entitlement->offer_code, $entitlement->kind, $renewed, $entitlement->public_id,
                );
            }
        }

        usort($rights, fn (EndingRight $a, EndingRight $b): int => [$a->endsOn, $a->entitlementId] <=> [$b->endsOn, $b->entitlementId]);

        return $rights;
    }
}
