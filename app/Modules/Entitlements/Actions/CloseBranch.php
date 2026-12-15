<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Enums\ClosureReason;
use App\Modules\Entitlements\Events\BranchClosed;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\BranchClosure;
use App\Modules\Entitlements\Models\BranchClosureRight;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Queries\ClosurePlan;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * « Fermeture exceptionnelle » (direction) : la salle ferme un ou plusieurs jours (jour férié,
 * travaux, panne). Chaque abonnement de la succursale qui couvrait ces jours recule d'autant, hors
 * pauses ; les carnets ne changent pas. Un abonnement vendu plus tard qui couvre une fermeture à
 * venir la reçoit aussi (ApplyClosuresToRight). L'équipe est prévenue.
 *
 * Une fermeture se note jusqu'à 30 jours après coup, un an à l'avance, 31 jours d'une traite, et
 * jamais par-dessus une autre.
 */
final readonly class CloseBranch
{
    public const int PAST_DAYS = 30;

    public const int AHEAD_DAYS = 365;

    public function __construct(
        private ExtendEntitlement $extend,
        private ClosurePlan $plan,
        private BranchToday $today,
        private StaffDirectory $staff,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(int $branchId, CarbonImmutable $from, CarbonImmutable $to, ClosureReason $reason, ?string $detail = null, ?int $by = null): BranchClosure
    {
        $detail = GiftDays::clean($detail);
        $refused = $this->refusal($branchId, $from, $to, $reason, $detail);
        if ($refused !== null) {
            throw $refused;
        }

        // Deux clics au même instant : une seule fermeture passe, l'autre voit qu'elle existe.
        $closure = Cache::lock('entitlements.closure.'.$branchId, 120)->block(15, function () use ($branchId, $from, $to, $reason, $detail, $by): BranchClosure {
            $overlap = $this->overlap($branchId, $from, $to);
            if ($overlap !== null) {
                throw $overlap;
            }

            return DB::transaction(function () use ($branchId, $from, $to, $reason, $detail, $by): BranchClosure {
                $closure = BranchClosure::query()->create([
                    'branch_id' => $branchId,
                    'starts_on' => $from->toDateString(),
                    'ends_on' => $to->toDateString(),
                    'reason' => $reason,
                    'detail' => $detail,
                    'created_by' => $by,
                ]);
                foreach ($this->plan->candidates($branchId, $from, $to) as $candidate) {
                    // Relu à chaque fois : un abonnement d'avant a pu le décaler « à la suite ».
                    $right = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')->findOrFail($candidate->id);
                    self::give($this->extend, $closure, $right, $by);
                }

                return $closure;
            });
        });

        $rights = $closure->rights()->get();
        BranchClosed::dispatch(
            $branchId,
            self::dates($closure),
            $closure->reason->label(),
            trans_choice('entitlements::entitlements.closures.effect', $rights->count(), [
                'count' => $rights->count(),
                'days' => self::daysText((int) $rights->min('days'), (int) $rights->max('days')),
            ]),
            $by === null ? '' : ($this->staff->names([$by])[$by] ?? ''),
        );

        return $closure;
    }

    /**
     * Pourquoi cette fermeture ne peut pas être notée, sans rien écrire ; null si elle le peut.
     */
    public function refusal(int $branchId, CarbonImmutable $from, CarbonImmutable $to, ClosureReason $reason, ?string $detail = null): ?EntitlementRefused
    {
        $today = $this->today->handle($branchId);
        if ($to->lt($from)) {
            return EntitlementRefused::because('closure_dates');
        }
        if ((int) $from->diffInDays($to) + 1 > BranchClosure::MAX_DAYS) {
            return EntitlementRefused::because('closure_too_long', ['max' => BranchClosure::MAX_DAYS]);
        }
        if ($from->lt($today->subDays(self::PAST_DAYS))) {
            return EntitlementRefused::because('closure_too_old', ['days' => self::PAST_DAYS]);
        }
        if ($to->gt($today->addDays(self::AHEAD_DAYS))) {
            return EntitlementRefused::because('closure_too_far');
        }
        if ($reason === ClosureReason::Other && mb_strlen((string) GiftDays::clean($detail)) < 3) {
            return EntitlementRefused::because('closure_detail');
        }

        return $this->overlap($branchId, $from, $to);
    }

    /**
     * Rend à cet abonnement les jours fermés qu'il couvre, une seule fois par fermeture.
     *
     * @return int les jours rendus
     */
    public static function give(ExtendEntitlement $extend, BranchClosure $closure, Entitlement $right, ?int $by): int
    {
        $days = ClosurePlan::daysFor($right, $closure->starts_on, $closure->ends_on);
        $given = BranchClosureRight::query()->withoutGlobalScope('branch')
            ->where('closure_id', $closure->id)->where('entitlement_id', $right->id)->exists();
        if ($days < 1 || $given) {
            return 0;
        }
        $extend->handle($right, $days, 'closure', [
            'closure' => $closure->public_id,
            'first' => $closure->starts_on->toDateString(),
            'last' => $closure->ends_on->toDateString(),
            'reason' => $closure->reason->value,
        ], $by);
        BranchClosureRight::query()->create([
            'closure_id' => $closure->id,
            'entitlement_id' => $right->id,
            'branch_id' => $right->branch_id,
            'days' => $days,
        ]);

        return $days;
    }

    /** « 3 jours », ou « 2 à 3 jours » quand tous les abonnements ne gagnent pas autant. */
    public static function daysText(int $min, int $max): string
    {
        return $min === $max
            ? trans_choice('entitlements::entitlements.closures.days', $max, ['count' => $max])
            : Translate::text('entitlements::entitlements.closures.days_range', ['min' => $min, 'max' => $max]);
    }

    /** « le ven. 25 déc. » ou « du 4 au 6 janv. », dans la langue courante. */
    public static function dates(BranchClosure $closure): string
    {
        return self::between($closure->starts_on, $closure->ends_on);
    }

    public static function between(CarbonImmutable $first, CarbonImmutable $last): string
    {
        $locale = app()->getLocale();
        $from = $first->settings(['locale' => $locale]);
        $to = $last->settings(['locale' => $locale]);
        if ($from->equalTo($to)) {
            return Translate::text('entitlements::entitlements.closures.on', ['date' => $from->isoFormat('ddd D MMM')]);
        }

        return Translate::text('entitlements::entitlements.closures.between', [
            'from' => $from->isoFormat($from->month === $to->month && $from->year === $to->year ? 'D' : 'D MMM'),
            'to' => $to->isoFormat('D MMM'),
        ]);
    }

    private function overlap(int $branchId, CarbonImmutable $from, CarbonImmutable $to): ?EntitlementRefused
    {
        $other = BranchClosure::query()->withoutGlobalScope('branch')->active()
            ->where('branch_id', $branchId)
            ->whereDate('starts_on', '<=', $to->toDateString())
            ->whereDate('ends_on', '>=', $from->toDateString())
            ->first();

        return $other === null ? null : EntitlementRefused::because('closure_overlap', ['dates' => self::dates($other)]);
    }
}
