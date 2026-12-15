<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Queries;

use App\Modules\Entitlements\Data\EndingRight;
use App\Modules\Entitlements\Data\WeekFigures;
use App\Modules\Entitlements\Data\WeekGesture;
use App\Modules\Entitlements\Models\AccessBlock;
use App\Modules\Entitlements\Models\BranchClosure;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Models\EntitlementTransfer;
use App\Modules\Entitlements\Models\RenewalResponse;
use App\Modules\Organization\Contracts\Branches;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Le point de la semaine d'une succursale : ce qui est arrivé à sa fin du lundi au dimanche et ce
 * que c'est devenu, les pauses, les gestes de l'équipe. La semaine par défaut est la dernière
 * semaine finie (lundi : celle qui vient de se terminer).
 */
final readonly class WeeklyFigures
{
    /** Semaines qu'on peut remonter. */
    public const int WEEKS_BACK = 52;

    public function __construct(
        private EndingRights $ending,
        private Branches $branches,
    ) {}

    /** Le lundi de la dernière semaine finie, jours locaux de la succursale. */
    public function lastWeek(int $branchId): CarbonImmutable
    {
        return $this->ending->today($branchId)->startOfWeek(CarbonInterface::MONDAY)->subWeek();
    }

    /** Le lundi de la semaine demandée (Y-m-d), ramené dans les semaines qu'on peut voir. */
    public function week(int $branchId, string $asked): CarbonImmutable
    {
        $last = $this->lastWeek($branchId);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $asked) !== 1) {
            return $last;
        }
        $monday = CarbonImmutable::parse($asked, (string) config('app.timezone'))->startOfWeek(CarbonInterface::MONDAY);

        return match (true) {
            $monday->gt($last) => $last,
            $monday->lt($last->subWeeks(self::WEEKS_BACK)) => $last->subWeeks(self::WEEKS_BACK),
            default => $monday,
        };
    }

    public function for(int $branchId, CarbonImmutable $monday): WeekFigures
    {
        $from = $monday->startOfDay();
        $to = $from->addDays(6);
        $ending = $this->ending->between($branchId, $from, $to, withRenewed: true);
        $lost = array_values(array_map(fn (EndingRight $r): int => $r->entitlementId, array_filter($ending, fn (EndingRight $r): bool => ! $r->renewed)));

        return new WeekFigures(
            $branchId,
            $from,
            $to,
            $ending,
            $lost === [] ? [] : RenewalResponse::query()->withoutGlobalScope('branch')->active()
                ->whereIn('entitlement_id', $lost)
                ->get()
                ->keyBy('entitlement_id')
                ->all(),
            $this->pauses($branchId, $from, $to),
            $this->gestures($branchId, $from, $to),
        );
    }

    /**
     * Les pauses qui touchent la semaine, de la plus ancienne à la plus récente.
     *
     * @return list<array{right: Entitlement, pause: EntitlementPause}>
     */
    private function pauses(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = [];
        Entitlement::query()->withoutGlobalScope('branch')
            ->with(['pauses' => fn ($q) => $q->whereDate('starts_on', '<=', $to->toDateString())->whereDate('ends_on', '>=', $from->toDateString())])
            ->where('branch_id', $branchId)
            ->whereNull('cancelled_at')
            ->whereHas('pauses', fn (Builder $q) => $q->whereDate('starts_on', '<=', $to->toDateString())->whereDate('ends_on', '>=', $from->toDateString()))
            ->get()
            ->each(function (Entitlement $right) use (&$rows): void {
                foreach ($right->pauses as $pause) {
                    $rows[] = ['right' => $right, 'pause' => $pause];
                }
            });
        usort($rows, fn (array $a, array $b): int => [$a['pause']->starts_on, $a['pause']->id] <=> [$b['pause']->starts_on, $b['pause']->id]);

        return $rows;
    }

    /**
     * Les gestes de l'équipe dans la semaine, les plus récents d'abord.
     *
     * @return list<WeekGesture>
     */
    private function gestures(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        // Les instants de la semaine : du lundi 0 h au lundi suivant 0 h, heure de la succursale.
        $tz = $this->branches->timezone($branchId) ?? (string) config('app.timezone');
        $start = CarbonImmutable::parse($from->toDateString(), $tz)->utc();
        $end = CarbonImmutable::parse($to->addDay()->toDateString(), $tz)->utc();
        $gestures = [];

        $gifts = EntitlementGift::query()->withoutGlobalScope('branch')->granted()
            ->with('entitlement')
            ->where('branch_id', $branchId)
            ->whereDate('granted_on', '>=', $from->toDateString())
            ->whereDate('granted_on', '<=', $to->toDateString())
            ->get();
        foreach ($gifts as $gift) {
            $gestures[] = new WeekGesture(
                WeekGesture::GIFT, $branchId, $gift->decided_at ?? $gift->created_at, $gift->decided_by ?? $gift->requested_by, $gift->person_id,
                requestedBy: $gift->requested_by !== null && $gift->requested_by !== $gift->decided_by ? $gift->requested_by : null,
                days: $gift->days,
                reason: $gift->detail === null ? $gift->reason->label() : $gift->reason->label().' · '.$gift->detail,
                offer: $gift->entitlement->offer_name,
            );
        }

        foreach (AccessBlock::query()->withoutGlobalScope('branch')->where('branch_id', $branchId)->where('created_at', '>=', $start)->where('created_at', '<', $end)->get() as $block) {
            $gestures[] = new WeekGesture(WeekGesture::BLOCK, $branchId, $block->created_at, $block->blocked_by, $block->person_id, reason: $block->reason->label());
        }

        // Un abonnement pas encore commencé qui part par transfert s'annule : c'est un transfert, pas une annulation.
        foreach (Entitlement::query()->withoutGlobalScope('branch')->where('branch_id', $branchId)->where('cancelled_at', '>=', $start)->where('cancelled_at', '<', $end)->whereDoesntHave('transferOut')->get() as $right) {
            /** @var CarbonImmutable $at */
            $at = $right->cancelled_at;
            $gestures[] = new WeekGesture(WeekGesture::CANCEL, $branchId, $at, $right->cancelled_by, $right->person_id, reason: (string) $right->cancel_reason, offer: $right->offer_name);
        }

        // Séances de carnet rendues après les 15 minutes : elles demandent un motif.
        foreach (EntitlementEntry::query()->withoutGlobalScope('branch')->with('entitlement')->where('branch_id', $branchId)->where('counted', true)->whereNotNull('undo_reason')->where('undone_at', '>=', $start)->where('undone_at', '<', $end)->get() as $entry) {
            /** @var CarbonImmutable $at */
            $at = $entry->undone_at;
            $gestures[] = new WeekGesture(WeekGesture::SESSION, $branchId, $at, $entry->undone_by, $entry->person_id, reason: (string) $entry->undo_reason, offer: $entry->entitlement->offer_name);
        }

        foreach (BranchClosure::query()->withoutGlobalScope('branch')->active()->withCount('rights')->where('branch_id', $branchId)->where('created_at', '>=', $start)->where('created_at', '<', $end)->get() as $closure) {
            $gestures[] = new WeekGesture(
                WeekGesture::CLOSURE, $branchId, $closure->created_at, $closure->created_by,
                days: $closure->days(),
                reason: $closure->detail === null ? $closure->reason->label() : $closure->reason->label().' · '.$closure->detail,
                from: $closure->starts_on,
                to: $closure->ends_on,
                rights: (int) $closure->getAttribute('rights_count'),
            );
        }

        // Transferts décidés par la direction, comptés dans la salle de départ.
        foreach (EntitlementTransfer::query()->withoutGlobalScope('branch')->with('from')->where('branch_id', $branchId)->where('created_at', '>=', $start)->where('created_at', '<', $end)->get() as $transfer) {
            $gestures[] = new WeekGesture(
                WeekGesture::TRANSFER, $branchId, $transfer->created_at, $transfer->created_by, $transfer->from_person_id,
                days: $transfer->sessions ?? $transfer->days ?? 0,
                reason: $transfer->reasonText(),
                offer: $transfer->from->offer_name,
                toPersonId: $transfer->to_person_id,
                toBranchId: $transfer->to_branch_id,
            );
        }

        usort($gestures, fn (WeekGesture $a, WeekGesture $b): int => $b->at->getTimestamp() <=> $a->at->getTimestamp());

        return $gestures;
    }
}
