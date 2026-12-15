<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\BranchClosure;
use App\Modules\Entitlements\Models\BranchClosureRight;
use App\Modules\Entitlements\Models\Entitlement;
use Illuminate\Support\Facades\DB;

/**
 * Annuler une fermeture notée à l'avance (la salle ouvrira finalement) : chaque abonnement
 * reprend les jours qu'elle lui avait rendus, et ceux « à la suite » reviennent d'autant. Une
 * fois le premier jour fermé arrivé, elle ne s'annule plus.
 */
final readonly class CancelBranchClosure
{
    public function __construct(private ExtendEntitlement $extend, private BranchToday $today) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(BranchClosure $closure, ?int $by = null): void
    {
        DB::transaction(function () use ($closure, $by): void {
            /** @var BranchClosure $locked */
            $locked = BranchClosure::query()->withoutGlobalScope('branch')->lockForUpdate()->findOrFail($closure->id);
            $refused = $this->refusal($locked);
            if ($refused !== null) {
                throw $refused;
            }
            foreach ($locked->rights()->orderByDesc('id')->get() as $given) {
                /** @var BranchClosureRight $given */
                $right = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')->findOrFail($given->entitlement_id);
                // Annulé, ou arrêté avant aujourd'hui (changement de formule, transfert) : il ne couvre
                // plus la fermeture, ses jours sont déjà partis avec lui.
                if ($right->cancelled_at !== null || $right->endsOn()?->lt($this->today->handle($right->branch_id))) {
                    continue;
                }
                $this->extend->handle($right, -$given->days, 'closure_cancelled', [
                    'closure' => $locked->public_id,
                    'first' => $locked->starts_on->toDateString(),
                    'last' => $locked->ends_on->toDateString(),
                ], $by);
            }
            $locked->cancelled_at = now()->toImmutable();
            $locked->cancelled_by = $by;
            $locked->save();
        });
        $closure->refresh();
    }

    public function refusal(BranchClosure $closure): ?EntitlementRefused
    {
        if ($closure->cancelled_at !== null) {
            return EntitlementRefused::because('closure_cancelled');
        }
        if (! $closure->starts_on->gt($this->today->handle($closure->branch_id))) {
            return EntitlementRefused::because('closure_started');
        }

        return null;
    }
}
