<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Data\DueReminder;
use App\Modules\Entitlements\Data\EndingRight;
use App\Modules\Entitlements\Enums\ReminderKind;
use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementReminder;
use App\Modules\Entitlements\Models\RenewalResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les rappels automatiques à traiter aujourd'hui dans une succursale. Chaque moment a une petite
 * fenêtre de rattrapage (un jour sans envoi ne fait pas perdre le rappel) et ne revient jamais deux
 * fois pour le même droit et la même date. Rien pour un droit déjà renouvelé, annulé, ni pour un
 * client qui a dit qu'il ne renouvelait pas.
 */
final readonly class DueReminders
{
    /** « 7 jours avant » : de J-7 à J-5, si l'abonnement dure au moins 14 jours. */
    public const array SOON = [5, 7];

    public const int SOON_MIN_LENGTH = 14;

    /** « 3 jours après » : de J+3 à J+5. */
    public const array ENDED = [3, 5];

    /** Reprise de pause : dans 1 à 3 jours. */
    public const array RESUME = [1, 3];

    public function __construct(
        private EndingRights $ending,
        private FollowUps $followUps,
    ) {}

    /**
     * Les plus pressants d'abord (un seul message par jour et par client).
     *
     * @return list<DueReminder>
     */
    public function for(int $branchId): array
    {
        $today = $this->ending->today($branchId);
        $due = [...$this->memberships($branchId, $today), ...$this->pauses($branchId, $today), ...$this->passes($branchId, $today)];
        if ($due === []) {
            return [];
        }

        $refused = $this->refused(array_values(array_unique(array_map(fn (DueReminder $d): int => $d->entitlementId, $due))));
        $done = $this->done($due);
        $due = array_values(array_filter($due, fn (DueReminder $d): bool => ! isset($refused[$d->entitlementId]) && ! isset($done[$d->key()])));

        usort($due, fn (DueReminder $a, DueReminder $b): int => [$a->kind->priority(), $a->dueOn, $a->entitlementId] <=> [$b->kind->priority(), $b->dueOn, $b->entitlementId]);

        return $due;
    }

    /**
     * @return list<DueReminder>
     */
    private function memberships(int $branchId, CarbonImmutable $today): array
    {
        $rights = array_values(array_filter(
            $this->ending->between($branchId, $today->subDays(self::ENDED[1]), $today->addDays(self::SOON[1])),
            fn (EndingRight $r): bool => $r->kind === OfferKind::Membership,
        ));
        if ($rights === []) {
            return [];
        }
        $models = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')
            ->whereIn('id', array_map(fn (EndingRight $r): int => $r->entitlementId, $rights))
            ->get()
            ->keyBy('id');

        $due = [];
        foreach ($rights as $right) {
            $model = $models->get($right->entitlementId);
            // En pause aujourd'hui : sa fin bouge encore ; le rappel de reprise prendra le relais.
            if (! $model instanceof Entitlement || $model->pauseOn($today) !== null) {
                continue;
            }
            $days = $right->daysLeft;
            $kind = match (true) {
                $days === 1 => ReminderKind::EndsTomorrow,
                $days >= self::SOON[0] && $days <= self::SOON[1]
                    && $model->starts_on->diffInDays($right->endsOn) >= self::SOON_MIN_LENGTH => ReminderKind::EndsSoon,
                -$days >= self::ENDED[0] && -$days <= self::ENDED[1] => ReminderKind::Ended,
                default => null,
            };
            if ($kind !== null) {
                $due[] = new DueReminder($kind, $right->entitlementId, $right->personId, $right->endsOn);
            }
        }

        return $due;
    }

    /**
     * @return list<DueReminder>
     */
    private function pauses(int $branchId, CarbonImmutable $today): array
    {
        $due = [];
        foreach ($this->followUps->paused($branchId) as ['right' => $right, 'pause' => $pause]) {
            $resume = $pause->ends_on->addDay();
            $days = (int) $today->diffInDays($resume, false);
            if ($pause->starts_on->lte($today) && $days >= self::RESUME[0] && $days <= self::RESUME[1]) {
                $due[] = new DueReminder(ReminderKind::PauseEnds, $right->id, $right->person_id, $resume);
            }
        }

        return $due;
    }

    /**
     * Carnets en cours à 1 ou 2 séances, pas encore repris.
     *
     * @return list<DueReminder>
     */
    private function passes(int $branchId, CarbonImmutable $today): array
    {
        $passes = Entitlement::withSessionsUsed(Entitlement::query()->withoutGlobalScope('branch'))
            ->with('pauses')
            ->where('branch_id', $branchId)
            ->where('kind', OfferKind::Pass->value)
            ->whereNull('cancelled_at')
            ->whereNotNull('sessions_total')
            ->whereDate('starts_on', '<=', $today->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('base_ends_on')->orWhereDate('base_ends_on', '>=', $today->toDateString()))
            ->get()
            ->filter(function (Entitlement $pass) use ($today): bool {
                $left = (int) $pass->sessionsLeft();
                $ends = $pass->endsOn();

                return $left >= 1 && $left <= FollowUps::FEW_SESSIONS && ($ends === null || $ends->gte($today));
            });
        if ($passes->isEmpty()) {
            return [];
        }

        $renewed = $this->followUps->renewed($passes, $today);
        $due = [];
        foreach ($passes as $pass) {
            if (! ($renewed[$pass->id] ?? false)) {
                $due[] = new DueReminder(ReminderKind::PassLow, $pass->id, $pass->person_id, $pass->starts_on);
            }
        }

        return $due;
    }

    /**
     * Droits dont le client a dit qu'il ne renouvelait pas : on ne lui écrit plus.
     *
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    private function refused(array $ids): array
    {
        $refused = [];
        RenewalResponse::query()->withoutGlobalScope('branch')->active()
            ->whereIn('entitlement_id', $ids)
            ->where('answer', RenewalAnswer::NotRenewing->value)
            ->pluck('entitlement_id')
            ->each(function (mixed $id) use (&$refused): void {
                $refused[(int) $id] = true;
            });

        return $refused;
    }

    /**
     * @param  list<DueReminder>  $due
     * @return array<string, true> par DueReminder::key()
     */
    private function done(array $due): array
    {
        $done = [];
        EntitlementReminder::query()->withoutGlobalScope('branch')
            ->whereIn('entitlement_id', array_values(array_unique(array_map(fn (DueReminder $d): int => $d->entitlementId, $due))))
            ->get(['entitlement_id', 'kind', 'due_on'])
            ->each(function (EntitlementReminder $r) use (&$done): void {
                $done[$r->entitlement_id.'|'.$r->kind->value.'|'.$r->due_on->toDateString()] = true;
            });

        return $done;
    }
}
