<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferAccess;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Ce que la formule d'un droit permet à la porte, lu sur l'offre telle qu'elle est réglée
 * aujourd'hui : ses heures d'accès, et ses visites par mois dans une autre salle que la sienne.
 * Une séance à l'unité ouvre toute la journée ; un droit repris sans formule connue aussi.
 */
final readonly class DoorRules
{
    public function __construct(
        private Offers $offers,
        private Branches $branches,
    ) {}

    /**
     * @param  Collection<int, Entitlement>  $rights
     * @return array<string, OfferAccess> par code de durée
     */
    public function for(Collection $rights): array
    {
        $codes = $rights->reject(fn (Entitlement $e): bool => $e->kind === OfferKind::Single)
            ->pluck('offer_code')->unique()->values()->all();

        return $this->offers->accessRules(array_values(array_filter($codes, 'is_string')));
    }

    /**
     * @param  array<string, OfferAccess>  $rules
     */
    public static function opens(Entitlement $right, array $rules, CarbonImmutable $local): bool
    {
        if ($right->kind === OfferKind::Single) {
            return true;
        }

        return ($rules[$right->offer_code] ?? null)?->opensAt($local) ?? true;
    }

    /**
     * Visites permises par mois ailleurs : 0 pour un droit « toutes les salles » (il entre partout).
     *
     * @param  array<string, OfferAccess>  $rules
     */
    public static function visits(Entitlement $right, array $rules): int
    {
        return $right->all_branches || $right->kind === OfferKind::Single ? 0 : (isset($rules[$right->offer_code]) ? $rules[$right->offer_code]->visitsElsewhere : 0);
    }

    /**
     * Invités inclus par mois dans la formule de ce droit.
     *
     * @param  array<string, OfferAccess>  $rules
     */
    public static function guests(Entitlement $right, array $rules): int
    {
        return $right->kind === OfferKind::Single || ! isset($rules[$right->offer_code]) ? 0 : $rules[$right->offer_code]->guestsPerMonth;
    }

    /** Heure locale de la salle. */
    public function local(int $branchId): CarbonImmutable
    {
        return CarbonImmutable::now($this->branches->timezone($branchId) ?? (string) config('app.timezone'));
    }

    /**
     * Visites déjà faites ce mois-ci (mois de la salle visitée) dans une autre salle que celle du
     * droit, par droit. Une entrée annulée ne compte pas.
     *
     * @param  list<int>  $rightIds
     * @return array<int, int>
     */
    public function visitsUsed(array $rightIds, int $branchId): array
    {
        if ($rightIds === []) {
            return [];
        }
        $from = $this->local($branchId)->startOfMonth()->utc();
        $homes = Entitlement::query()->withoutGlobalScope('branch')->whereIn('id', $rightIds)->pluck('branch_id', 'id');
        $used = [];
        $entries = EntitlementEntry::query()->withoutGlobalScope('branch')
            ->whereIn('entitlement_id', $rightIds)
            ->whereNull('undone_at')
            ->where('entered_at', '>=', $from)
            ->get(['entitlement_id', 'branch_id']);
        foreach ($entries as $entry) {
            if ((int) ($homes[$entry->entitlement_id] ?? 0) !== $entry->branch_id) {
                $used[$entry->entitlement_id] = ($used[$entry->entitlement_id] ?? 0) + 1;
            }
        }

        return $used;
    }
}
