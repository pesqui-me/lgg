<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Offers\HolderStanding;
use App\Support\Offers\OfferHolders;
use App\Support\Offers\OfferUsage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Les clients qui tiennent chaque offre, pour la fiche d'une offre et la liste du catalogue.
 * Tout se calcule à partir des dates, chaque droit vu depuis le jour de sa succursale.
 */
final readonly class EntitlementOfferHolders implements OfferHolders
{
    /** Sous ce nombre de droits finis, la part de renouvellement ne dit encore rien. */
    public const int MIN_ENDED_FOR_RATE = 5;

    /** Un droit repris jusqu'à 30 jours avant la fin (renouvellement anticipé) ou 7 jours après compte. */
    private const int RENEW_BEFORE_DAYS = 30;

    private const int RENEW_AFTER_DAYS = 7;

    public function __construct(private Branches $branches) {}

    public function usage(array $groups, array $branchIds = []): array
    {
        $result = array_map(fn (): OfferUsage => new OfferUsage, $groups);
        $codes = $this->codes($groups);
        if ($codes === []) {
            return $result;
        }

        $days = $this->days();
        $earliest = min($days ?: [$this->day(null)])->subDays(OfferHolders::RENEW_WINDOW_DAYS);
        $rights = $this->rights($codes, $branchIds)
            ->where(fn (Builder $q) => $q->whereNull('base_ends_on')
                ->orWhereDate('base_ends_on', '>=', $earliest->toDateString())
                ->orWhereHas('pauses'))
            ->get();
        $followUps = $this->followUps($rights, $days);

        foreach ($groups as $key => $groupCodes) {
            $mine = $rights->whereIn('offer_code', $groupCodes);
            $active = [];
            $new = 0;
            $ended = 0;
            $renewed = 0;
            foreach ($mine as $right) {
                $today = $days[$right->branch_id] ?? $this->day(null);
                if (in_array($right->statusOn($today), [EntitlementStatus::Active, EntitlementStatus::Paused], true)) {
                    $active[$right->person_id] = true;
                }
                if ($right->starts_on->betweenIncluded($today->startOfMonth(), $today)) {
                    $new++;
                }
                $ends = $right->endsOn();
                if ($right->kind !== OfferKind::Single && $ends !== null
                    && $ends->lt($today) && $ends->gte($today->subDays(OfferHolders::RENEW_WINDOW_DAYS))) {
                    $ended++;
                    if ($this->wasFollowed($right, $ends, $followUps)) {
                        $renewed++;
                    }
                }
            }
            $result[$key] = new OfferUsage(
                count($active),
                $new,
                $ended >= self::MIN_ENDED_FOR_RATE ? (int) round($renewed * 100 / $ended) : null,
            );
        }

        return $result;
    }

    public function isNewClient(int $personId): bool
    {
        return ! Entitlement::query()
            ->withoutGlobalScope('branch')
            ->where('person_id', $personId)
            ->whereNull('cancelled_at')
            ->whereIn('kind', [OfferKind::Membership->value, OfferKind::Pass->value])
            ->exists();
    }

    public function standing(int $personId, string $today): HolderStanding
    {
        $rights = Entitlement::query()
            ->withoutGlobalScope('branch')
            ->where('person_id', $personId)
            ->whereNull('cancelled_at')
            ->whereIn('kind', [OfferKind::Trial->value, OfferKind::Membership->value, OfferKind::Pass->value])
            ->with('pauses')
            ->orderBy('starts_on')
            ->get();
        $trial = $rights->firstWhere('kind', OfferKind::Trial);
        $coverage = [];
        $lastOffer = null;
        $lastEnd = '';
        foreach ($rights->where('kind', OfferKind::Membership) as $right) {
            $ends = $right->endsOn()?->toDateString();
            if ($ends === null || $ends < $today) {
                continue;
            }
            if ($ends >= $lastEnd) {
                [$lastEnd, $lastOffer] = [$ends, $right->offer_name];
            }
            $from = $right->starts_on->toDateString();
            $last = array_key_last($coverage);
            // Les abonnements qui se touchent ou se chevauchent forment une seule période.
            if ($last !== null && $from <= CarbonImmutable::parse($coverage[$last][1])->addDay()->toDateString()) {
                $coverage[$last][1] = max($coverage[$last][1], $ends);
            } else {
                $coverage[] = [$from, $ends];
            }
        }

        return new HolderStanding(
            isNew: $rights->whereIn('kind', [OfferKind::Membership, OfferKind::Pass])->isEmpty(),
            trialOn: $trial?->starts_on->toDateString(),
            coveredUntil: $coverage === [] ? null : $coverage[array_key_last($coverage)][1],
            coverage: $coverage,
            lastOffer: $lastOffer,
        );
    }

    public function endingBetween(array $codes, string $from, string $to, array $branchIds = []): int
    {
        if ($codes === []) {
            return 0;
        }
        $start = $this->date($from);
        $end = $this->date($to);

        return $this->rights($codes, $branchIds)
            ->where(fn (Builder $q) => $q->whereDate('base_ends_on', '>=', $start->subDays(60)->toDateString())->orWhereHas('pauses'))
            ->whereNotNull('base_ends_on')
            ->get()
            ->filter(fn (Entitlement $e): bool => ($ends = $e->endsOn()) !== null && $ends->betweenIncluded($start, $end))
            ->pluck('person_id')
            ->unique()
            ->count();
    }

    /**
     * @param  list<string>  $codes
     * @param  list<int>  $branchIds
     * @return Builder<Entitlement>
     */
    private function rights(array $codes, array $branchIds): Builder
    {
        return Entitlement::query()->withoutGlobalScope('branch')
            ->with('pauses')
            ->whereIn('offer_code', $codes)
            ->when($branchIds !== [], fn (Builder $q) => $q->whereIn('branch_id', $branchIds))
            ->whereNull('cancelled_at');
    }

    /**
     * Les droits pris par les mêmes clients autour de la fin des droits regardés, toutes offres confondues.
     *
     * @param  Collection<int, Entitlement>  $rights
     * @param  array<int, CarbonImmutable>  $days
     * @return array<int, list<Entitlement>> par personne
     */
    private function followUps(Collection $rights, array $days): array
    {
        $people = $rights->pluck('person_id')->unique()->values()->all();
        if ($people === []) {
            return [];
        }
        $earliest = min($days ?: [$this->day(null)])->subDays(OfferHolders::RENEW_WINDOW_DAYS + self::RENEW_BEFORE_DAYS);

        $byPerson = [];
        $rows = Entitlement::query()->withoutGlobalScope('branch')
            ->whereIn('person_id', $people)
            ->whereNull('cancelled_at')
            ->whereDate('starts_on', '>=', $earliest->toDateString())
            ->get();
        foreach ($rows as $row) {
            $byPerson[$row->person_id][] = $row;
        }

        return $byPerson;
    }

    /**
     * @param  array<int, list<Entitlement>>  $followUps
     */
    private function wasFollowed(Entitlement $right, CarbonImmutable $ends, array $followUps): bool
    {
        foreach ($followUps[$right->person_id] ?? [] as $other) {
            if ($other->id !== $right->id
                && $other->starts_on->betweenIncluded($ends->subDays(self::RENEW_BEFORE_DAYS), $ends->addDays(self::RENEW_AFTER_DAYS))
                && $other->starts_on->gt($right->starts_on)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, list<string>>  $groups
     * @return list<string>
     */
    private function codes(array $groups): array
    {
        $codes = [];
        foreach ($groups as $group) {
            array_push($codes, ...$group);
        }

        return array_values(array_unique($codes));
    }

    /**
     * Aujourd'hui dans chaque succursale, au format des colonnes date.
     *
     * @return array<int, CarbonImmutable>
     */
    private function days(): array
    {
        $days = [];
        foreach ($this->branches->directory() as $branch) {
            $days[$branch->id] = $this->date(CarbonImmutable::now($branch->timezone)->toDateString());
        }

        return $days;
    }

    private function day(?string $timezone): CarbonImmutable
    {
        return $this->date(CarbonImmutable::now($timezone ?? (string) config('app.timezone'))->toDateString());
    }

    /** Même représentation que les colonnes date : minuit, fuseau de l'application. */
    private function date(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, (string) config('app.timezone'));
    }
}
