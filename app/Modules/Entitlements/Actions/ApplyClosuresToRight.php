<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Models\BranchClosure;
use App\Modules\Entitlements\Models\Entitlement;

/**
 * Un abonnement vendu après qu'une fermeture a été notée, et qui la couvre (Noël noté le 15 déc.,
 * mensuel vendu le 20) : il reçoit les mêmes jours que les autres abonnés.
 */
final readonly class ApplyClosuresToRight
{
    public function __construct(private ExtendEntitlement $extend) {}

    /**
     * @return int les jours rendus
     */
    public function handle(Entitlement $right, ?int $by = null): int
    {
        if ($right->kind !== OfferKind::Membership || $right->base_ends_on === null) {
            return 0;
        }
        $closures = BranchClosure::query()->withoutGlobalScope('branch')->active()
            ->where('branch_id', $right->branch_id)
            ->whereDate('ends_on', '>=', $right->starts_on->toDateString())
            ->orderBy('starts_on')
            ->get();
        $days = 0;
        foreach ($closures as $closure) {
            $fresh = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')->findOrFail($right->id);
            $days += CloseBranch::give($this->extend, $closure, $fresh, $by);
        }
        if ($days > 0) {
            $right->refresh();
        }

        return $days;
    }
}
