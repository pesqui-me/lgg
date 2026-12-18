<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Data\OfferAccess;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Events\ClientEntered;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\AccessBlock;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Entitlements\Queries\DoorRules;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Le client entre : au scan de sa carte ou avec « Entrée » sur sa fiche.
 *
 * - Un abonnement en cours suffit : l'entrée est notée, rien n'est décompté.
 * - Sinon le carnet (ou la séance) qui finit le plus tôt perd une séance ; un carnet vide ne
 *   descend jamais sous zéro, le suivant prend le relais.
 * - Une deuxième lecture de la carte dans les 15 minutes ne compte rien de plus : on rend
 *   l'entrée déjà notée (wasRecentlyCreated = false).
 * - Un accès bloqué par le gérant n'entre pas, quels que soient ses droits.
 * - Hors des heures d'accès de sa formule, un droit n'ouvre pas (« off_hours »).
 * - Abonné dans une autre salle : il entre sur une visite du mois si sa formule en donne et qu'il
 *   lui en reste ; l'entrée est rangée dans la salle visitée, sur son droit.
 *
 * Le module Accès branchera les tourniquets sur cette même action ; il tient le journal des
 * passages à partir de l'événement ClientEntered.
 */
final readonly class RecordEntry
{
    public function __construct(
        private BranchToday $today,
        private DoorRules $door,
    ) {}

    public function handle(int $personId, int $branchId, EntrySource $source, ?int $by = null): EntitlementEntry
    {
        if (AccessBlock::activeFor($personId) !== null) {
            throw EntitlementRefused::because('blocked');
        }

        return DB::transaction(function () use ($personId, $branchId, $source, $by): EntitlementEntry {
            $now = CarbonImmutable::now();
            $recent = EntitlementEntry::query()->withoutGlobalScope('branch')
                ->where('person_id', $personId)
                ->where('branch_id', $branchId)
                ->whereNull('undone_at')
                ->where('entered_at', '>=', $now->subMinutes(EntitlementEntry::UNDO_MINUTES))
                ->orderByDesc('entered_at')
                ->first();
            if ($recent !== null) {
                return $recent;
            }

            $today = $this->today->handle($branchId);
            $live = Entitlement::query()->withoutGlobalScope('branch')
                ->with('pauses')
                ->where('person_id', $personId)
                ->whereNull('cancelled_at')
                ->get()
                ->filter(fn (Entitlement $e): bool => $e->statusOn($today) === EntitlementStatus::Active);
            $rules = $this->door->for($live);
            $local = $this->door->local($branchId);
            $valid = $live->filter(fn (Entitlement $e): bool => $e->branch_id === $branchId || $e->all_branches);
            $usable = $valid->filter(fn (Entitlement $e): bool => DoorRules::opens($e, $rules, $local));

            $membership = $usable->first(fn (Entitlement $e): bool => $e->kind === OfferKind::Membership);
            if ($membership !== null) {
                return $this->create($membership, $personId, $branchId, $source, $by, $now, false);
            }

            foreach (self::byEnd($usable->filter(fn (Entitlement $e): bool => $e->countsSessions())) as $pass) {
                // Verrou : deux scans au même moment ne prennent pas la même dernière séance.
                Entitlement::query()->withoutGlobalScope('branch')->whereKey($pass->id)->lockForUpdate()->first();
                if (($pass->sessionsLeft() ?? 0) > 0) {
                    return $this->create($pass, $personId, $branchId, $source, $by, $now, true);
                }
            }

            if ($valid->isEmpty()) {
                $visit = $this->visit($live, $rules, $local, $branchId);
                if ($visit !== null) {
                    return $this->create($visit, $personId, $branchId, $source, $by, $now, $visit->countsSessions());
                }
            }
            if ($usable->isEmpty() && $valid->contains(fn (Entitlement $e): bool => ! $e->isExhausted())) {
                throw EntitlementRefused::because('off_hours');
            }

            throw EntitlementRefused::because(match (true) {
                $valid->isEmpty() && $live->contains(fn (Entitlement $e): bool => DoorRules::visits($e, $rules) > 0) => 'visits_used',
                $usable->contains(fn (Entitlement $e): bool => $e->kind === OfferKind::Pass) => 'pass_empty',
                $usable->contains(fn (Entitlement $e): bool => $e->kind === OfferKind::Single) => 'single_used',
                default => 'no_entry',
            });
        });
    }

    /**
     * Un droit d'une autre salle qui donne encore une visite ce mois-ci, à cette heure ; verrouillé
     * pour que deux scans simultanés ne prennent pas la même dernière visite.
     *
     * @param  Collection<int, Entitlement>  $live
     * @param  array<string, OfferAccess>  $rules
     */
    private function visit(Collection $live, array $rules, CarbonImmutable $local, int $branchId): ?Entitlement
    {
        $away = $live->filter(fn (Entitlement $e): bool => DoorRules::visits($e, $rules) > 0
            && DoorRules::opens($e, $rules, $local)
            && ($e->kind === OfferKind::Membership || ($e->sessionsLeft() ?? 0) > 0));
        if ($away->isEmpty()) {
            return null;
        }
        Entitlement::query()->withoutGlobalScope('branch')->whereIn('id', $away->pluck('id')->all())->lockForUpdate()->get();
        $used = $this->door->visitsUsed(array_values($away->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()), $branchId);

        return $away->sortBy(fn (Entitlement $e): int => $e->kind === OfferKind::Membership ? 0 : 1)
            ->first(fn (Entitlement $e): bool => ($used[$e->id] ?? 0) < DoorRules::visits($e, $rules));
    }

    /**
     * Le carnet qui finit le plus tôt d'abord ; sans date de fin, en dernier.
     *
     * @param  Collection<int, Entitlement>  $passes
     * @return Collection<int, Entitlement>
     */
    public static function byEnd(Collection $passes): Collection
    {
        return $passes->sortBy([
            fn (Entitlement $a, Entitlement $b): int => ($a->endsOn()?->getTimestamp() ?? PHP_INT_MAX) <=> ($b->endsOn()?->getTimestamp() ?? PHP_INT_MAX),
            fn (Entitlement $a, Entitlement $b): int => [$a->starts_on->getTimestamp(), $a->id] <=> [$b->starts_on->getTimestamp(), $b->id],
        ])->values();
    }

    private function create(Entitlement $right, int $personId, int $branchId, EntrySource $source, ?int $by, CarbonImmutable $now, bool $counted): EntitlementEntry
    {
        $entry = EntitlementEntry::query()->create([
            'person_id' => $personId,
            'branch_id' => $branchId,
            'entitlement_id' => $right->id,
            'counted' => $counted,
            'source' => $source,
            'entered_at' => $now,
            'created_by' => $by,
        ]);
        // Le journal des passages (module Accès) note l'entrée une fois la transaction validée.
        event(new ClientEntered($entry->public_id, $personId, $branchId, $source->value, $now, $by));

        return $entry;
    }
}
