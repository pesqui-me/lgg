<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Data\ChangeableRight;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Queries\ChangeableRights;
use Illuminate\Support\Facades\DB;

/**
 * Changement de formule : l'abonnement en cours s'arrête hier, la nouvelle formule couvre le
 * client dès aujourd'hui. Les jours restants (aujourd'hui compris) sont retirés de la fin ;
 * l'historique garde la vente et les jours rendus en avoir. Vérifié de nouveau sous verrou :
 * entre l'écran et l'encaissement, une pause ou une autre vente a pu passer.
 */
final readonly class EndForPlanChange
{
    public function __construct(
        private ChangeableRights $rights,
        private ExtendEntitlement $extend,
        private BranchToday $today,
    ) {}

    /**
     * @throws EntitlementRefused
     */
    public function handle(int $entitlementId, string $saleRef, ?int $by = null): ChangeableRight
    {
        return DB::transaction(function () use ($entitlementId, $saleRef, $by): ChangeableRight {
            $right = Entitlement::query()->withoutGlobalScope('branch')
                ->with(['pauses', 'gifts', 'closureRights'])
                ->lockForUpdate()
                ->find($entitlementId);
            if ($right === null || $right->cancelled_at !== null || $right->base_ends_on === null) {
                throw EntitlementRefused::because('change_unavailable');
            }
            $today = $this->today->handle($right->branch_id);
            $ends = $right->endsOn();
            if ($ends === null || $ends->lt($today) || $right->starts_on->gt($today)) {
                throw EntitlementRefused::because('change_unavailable');
            }
            $change = $this->rights->of($right, $today);
            if ($change->blocker !== null) {
                throw EntitlementRefused::because('change_'.$change->blocker, ['offer' => $change->offerName]);
            }

            $this->extend->handle($right, -$change->leftDays, 'plan_changed', [
                'sale' => $saleRef,
                'credit_days' => $change->creditDays,
            ], $by);

            return $change;
        });
    }
}
