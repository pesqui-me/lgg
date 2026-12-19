<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Data\EndingRight;
use App\Modules\Entitlements\Data\FollowUp;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use App\Modules\Entitlements\Models\RenewalResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Les listes de Relances. « Finit bientôt » : les abonnements qui finissent dans les 7 jours ou
 * ont fini depuis 7 jours, pas encore renouvelés. « Carnets presque finis » : 2 séances ou moins,
 * ou une date de fin proche. Un client dont la réponse est notée sort de sa liste jusqu'au jour
 * prévu par la réponse (le rappel, ou le lundi après « cette semaine ») ; il revient alors, s'il
 * n'a toujours pas renouvelé. « Ne renouvelle pas » ne revient pas.
 */
final readonly class FollowUps
{
    /** Jours avant et après la fin d'un abonnement. */
    public const int WINDOW = 7;

    /** Un carnet « presque fini ». */
    public const int FEW_SESSIONS = 2;

    /** Un carnet vide depuis plus longtemps n'est plus à relancer. */
    public const int PASS_IDLE_DAYS = 30;

    /** « Ne vient plus » : abonnement en cours, aucune venue depuis ce nombre de jours. */
    public const int ABSENT_DAYS = 10;

    /** Réponses notées montrées, et rappels oubliés encore repris. */
    public const int ANSWERED_DAYS = 30;

    public function __construct(private EndingRights $ending) {}

    public function today(int $branchId): CarbonImmutable
    {
        return $this->ending->today($branchId);
    }

    /**
     * Rappels du jour d'abord, puis du plus proche de la fin au plus lointain, puis ceux déjà
     * finis, les plus récents d'abord.
     *
     * @return list<FollowUp>
     */
    public function ending(int $branchId): array
    {
        $today = $this->today($branchId);
        $window = array_values(array_filter(
            $this->ending->between($branchId, $today->subDays(self::WINDOW), $today->addDays(self::WINDOW)),
            fn (EndingRight $r): bool => $r->kind === OfferKind::Membership,
        ));
        $ids = array_map(fn (EndingRight $r): int => $r->entitlementId, $window);
        $answers = $this->answersFor($ids);

        // Un rappel promis tombe aujourd'hui pour un abonnement fini il y a plus longtemps.
        $late = RenewalResponse::query()->withoutGlobalScope('branch')->active()
            ->where('branch_id', $branchId)
            ->whereNotIn('entitlement_id', $ids)
            ->whereNotNull('follow_up_on')
            ->whereDate('follow_up_on', '<=', $today->toDateString())
            ->whereDate('follow_up_on', '>=', $today->subDays(self::ANSWERED_DAYS)->toDateString())
            ->get()
            ->keyBy('entitlement_id');
        $extra = array_values(array_filter(
            $this->ending->only($branchId, array_values(array_map(intval(...), $late->keys()->all()))),
            fn (EndingRight $r): bool => $r->kind === OfferKind::Membership,
        ));

        $rows = [];
        foreach ([...$window, ...$extra] as $right) {
            $answer = $answers->get($right->entitlementId) ?? $late->get($right->entitlementId);
            if ($answer !== null && ! $this->isDue($answer, $today)) {
                continue;
            }
            $rows[] = new FollowUp($right->entitlementId, $right->publicId, $right->personId, $right->offerName, $right->offerCode, $right->kind, $right->endsOn, $right->daysLeft, due: $answer);
        }

        usort($rows, fn (FollowUp $a, FollowUp $b): int => $this->rank($a) <=> $this->rank($b));

        return $rows;
    }

    /**
     * « Ne viennent plus » : un abonnement en cours ici (ni en pause, ni fini, commencé depuis
     * 10 jours au moins), et aucune venue nulle part depuis 10 jours. Les fins les plus proches
     * d'abord : ce sont eux qu'on risque de perdre.
     *
     * @return list<FollowUp>
     */
    public function absent(int $branchId): array
    {
        $today = $this->today($branchId);
        $since = $today->subDays(self::ABSENT_DAYS);
        $rights = Entitlement::query()->withoutGlobalScope('branch')
            ->with('pauses')
            ->where('branch_id', $branchId)
            ->where('kind', OfferKind::Membership->value)
            ->whereNull('cancelled_at')
            ->whereDate('starts_on', '<=', $since->toDateString())
            ->whereDoesntHave('entries', fn (Builder $q) => $q->whereNull('undone_at')->where('entered_at', '>=', $since))
            ->get()
            ->filter(fn (Entitlement $e): bool => $e->statusOn($today) === EntitlementStatus::Active);
        if ($rights->isEmpty()) {
            return [];
        }
        // Venu avec un autre droit (carnet, autre abonnement) : il vient encore.
        $came = EntitlementEntry::query()->withoutGlobalScope('branch')
            ->whereIn('person_id', $rights->pluck('person_id')->all())
            ->whereNull('undone_at')
            ->where('entered_at', '>=', $since)
            ->distinct()->pluck('person_id')->map(fn (mixed $id): int => (int) $id)->all();
        $answers = $this->answersFor(array_values(array_map(intval(...), $rights->pluck('id')->all())));

        $rows = [];
        foreach ($rights as $right) {
            $answer = $answers->get($right->id);
            if (in_array($right->person_id, $came, true) || ($answer !== null && ! $this->isDue($answer, $today)) || isset($rows[$right->person_id])) {
                continue;
            }
            $ends = $right->endsOn();
            $rows[$right->person_id] = new FollowUp(
                $right->id, $right->public_id, $right->person_id, $right->offer_name, $right->offer_code, $right->kind,
                $ends, $ends === null ? null : (int) $today->diffInDays($ends, false), due: $answer,
            );
        }
        $rows = array_values($rows);
        usort($rows, fn (FollowUp $a, FollowUp $b): int => [$a->daysLeft ?? PHP_INT_MAX, $a->entitlementId] <=> [$b->daysLeft ?? PHP_INT_MAX, $b->entitlementId]);

        return $rows;
    }

    /**
     * Carnets à relancer : 2 séances ou moins (vides compris, s'ils ont servi ce dernier mois), ou
     * une fin dans les 7 jours, quand le client n'a pas déjà repris un carnet ou un abonnement.
     * Les moins de séances d'abord.
     *
     * @return list<FollowUp>
     */
    public function passes(int $branchId): array
    {
        $today = $this->today($branchId);
        $passes = Entitlement::withSessionsUsed(Entitlement::query()->withoutGlobalScope('branch'))
            ->withMax(['entries as last_session_at' => fn (Builder $q) => $q->where('counted', true)->whereNull('undone_at')], 'entered_at')
            ->with('pauses')
            ->where('branch_id', $branchId)
            ->where('kind', OfferKind::Pass->value)
            ->whereNull('cancelled_at')
            ->whereDate('starts_on', '<=', $today->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('base_ends_on')->orWhereDate('base_ends_on', '>=', $today->subDays(self::WINDOW)->toDateString()))
            ->get()
            ->filter(function (Entitlement $pass) use ($today): bool {
                $left = (int) $pass->sessionsLeft();
                $ends = $pass->endsOn();
                if ($left > self::FEW_SESSIONS && ($ends === null || $ends->gt($today->addDays(self::WINDOW)))) {
                    return false;
                }
                $last = $pass->getAttributes()['last_session_at'] ?? null;

                return $left > 0 || ($last !== null && CarbonImmutable::parse((string) $last)->gte($today->subDays(self::PASS_IDLE_DAYS)));
            });
        if ($passes->isEmpty()) {
            return [];
        }

        $renewed = $this->renewed($passes, $today);
        $answers = $this->answersFor(array_values(array_map(intval(...), $passes->pluck('id')->all())));
        $rows = [];
        foreach ($passes as $pass) {
            $answer = $answers->get($pass->id);
            if (($renewed[$pass->id] ?? false) || ($answer !== null && ! $this->isDue($answer, $today))) {
                continue;
            }
            $ends = $pass->endsOn();
            $rows[] = new FollowUp(
                $pass->id, $pass->public_id, $pass->person_id, $pass->offer_name, $pass->offer_code, $pass->kind,
                $ends, $ends === null ? null : (int) $today->diffInDays($ends, false), (int) $pass->sessionsLeft(), $answer,
            );
        }

        $key = fn (FollowUp $f): array => [$f->due === null ? 1 : 0, $f->sessionsLeft, $f->endsOn === null ? PHP_INT_MAX : $f->endsOn->getTimestamp(), $f->entitlementId];
        usort($rows, fn (FollowUp $a, FollowUp $b): int => $key($a) <=> $key($b));

        return $rows;
    }

    /**
     * Les réponses encore valables notées ces 30 derniers jours, les plus récentes d'abord.
     *
     * @return Collection<int, RenewalResponse>
     */
    public function answered(int $branchId): Collection
    {
        return RenewalResponse::query()->withoutGlobalScope('branch')->active()
            ->with('entitlement.pauses')
            ->where('branch_id', $branchId)
            ->where('created_at', '>=', now()->subDays(self::ANSWERED_DAYS))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();
    }

    /**
     * Pour chaque droit, s'il a déjà été renouvelé : un autre droit du client va plus loin (ou,
     * pour un carnet sans date de fin, un droit pris après lui court encore). Un carnet vide ne
     * compte pas comme un renouvellement.
     *
     * @param  Collection<int, Entitlement>  $rights
     * @return array<int, bool>
     */
    public function renewed(Collection $rights, CarbonImmutable $today): array
    {
        if ($rights->isEmpty()) {
            return [];
        }
        $others = Entitlement::withSessionsUsed(Entitlement::query()->withoutGlobalScope('branch'))
            ->with('pauses')
            ->whereIn('person_id', $rights->pluck('person_id')->unique()->all())
            ->where('kind', '!=', OfferKind::Single->value)
            ->whereNull('cancelled_at')
            ->get()
            ->reject(fn (Entitlement $e): bool => $e->kind === OfferKind::Pass && $e->isExhausted())
            ->groupBy('person_id');

        $renewed = [];
        foreach ($rights as $right) {
            $ends = $right->endsOn();
            $renewed[$right->id] = ($others->get($right->person_id) ?? collect())->contains(function (Entitlement $other) use ($right, $ends, $today): bool {
                if ($other->id === $right->id) {
                    return false;
                }
                $otherEnds = $other->endsOn();

                return $ends !== null
                    ? $otherEnds === null || $otherEnds->gt($ends)
                    : $other->id > $right->id && ($otherEnds === null || $otherEnds->gte($today));
            });
        }

        return $renewed;
    }

    /**
     * Le mois en cours jusqu'à hier (le mois d'avant, le 1er) : combien d'abonnements et de
     * carnets datés sont arrivés à leur fin, combien ont été renouvelés, et les motifs notés de
     * ceux qui ne renouvellent pas.
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable, due: int, renewed: int, reasons: array<string, int>}
     */
    public function month(int $branchId): array
    {
        $to = $this->today($branchId)->subDay();
        $from = $to->startOfMonth();
        $rights = $this->ending->between($branchId, $from, $to, withRenewed: true);

        $reasons = [];
        foreach (RenewalResponse::query()->withoutGlobalScope('branch')->active()
            ->where('branch_id', $branchId)
            ->where('answer', RenewalAnswer::NotRenewing->value)
            ->whereNotNull('detail')
            ->where('created_at', '>=', $from->startOfDay())
            ->groupBy('detail')
            ->selectRaw('detail, count(*) as total')
            ->pluck('total', 'detail') as $detail => $total) {
            $reasons[(string) $detail] = (int) $total;
        }
        arsort($reasons);

        return [
            'from' => $from,
            'to' => $to,
            'due' => count($rights),
            'renewed' => count(array_filter($rights, fn (EndingRight $r): bool => $r->renewed)),
            'reasons' => $reasons,
        ];
    }

    /**
     * Les demandes de pause en attente, par client, les plus anciennes d'abord.
     *
     * @return list<int>
     */
    public function pauseRequesters(int $branchId): array
    {
        return array_values(array_unique(array_map(intval(...), EntitlementPauseRequest::query()->withoutGlobalScope('branch')->pending()
            ->where('branch_id', $branchId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('person_id')
            ->all())));
    }

    /**
     * Les droits en pause aujourd'hui ou bientôt, avec la pause en cours ou la prochaine, du
     * retour le plus proche au plus lointain.
     *
     * @return list<array{right: Entitlement, pause: EntitlementPause}>
     */
    public function paused(int $branchId): array
    {
        $today = $this->today($branchId);
        $rows = [];
        Entitlement::query()->withoutGlobalScope('branch')
            ->with('pauses')
            ->where('branch_id', $branchId)
            ->whereNull('cancelled_at')
            ->whereHas('pauses', fn (Builder $q) => $q->whereDate('ends_on', '>=', $today->toDateString()))
            ->get()
            ->each(function (Entitlement $right) use (&$rows, $today): void {
                $pause = $right->pauses->sortBy('starts_on')->first(fn (EntitlementPause $p): bool => $p->ends_on->gte($today));
                if ($pause !== null) {
                    $rows[] = ['right' => $right, 'pause' => $pause];
                }
            });
        usort($rows, fn (array $a, array $b): int => [$a['pause']->ends_on, $a['right']->id] <=> [$b['pause']->ends_on, $b['right']->id]);

        return $rows;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, RenewalResponse> par droit
     */
    private function answersFor(array $ids): Collection
    {
        return $ids === [] ? new Collection : RenewalResponse::query()->withoutGlobalScope('branch')->active()
            ->whereIn('entitlement_id', $ids)
            ->get()
            ->keyBy('entitlement_id');
    }

    /** Le jour prévu par la réponse est venu ; « ne renouvelle pas » ne revient jamais. */
    private function isDue(RenewalResponse $answer, CarbonImmutable $today): bool
    {
        return $answer->follow_up_on !== null && $answer->follow_up_on->lte($today);
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function rank(FollowUp $row): array
    {
        $days = (int) $row->daysLeft;

        return [$row->due === null ? 1 : 0, $days >= 0 ? 0 : 1, abs($days), $row->entitlementId];
    }
}
