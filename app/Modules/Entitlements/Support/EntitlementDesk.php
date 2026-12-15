<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Support;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\ComputeBaseEnd;
use App\Modules\Entitlements\Actions\EndForPlanChange;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\UndoPlanChange;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Entitlements\Data\ChangeableRight;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementTransfer;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\ChangeableRights;
use Carbon\CarbonImmutable;

final readonly class EntitlementDesk implements Entitlements
{
    public function __construct(
        private GrantEntitlement $grant,
        private CancelEntitlement $cancel,
        private ComputeBaseEnd $baseEnd,
        private BranchRules $rules,
        private ChangeableRights $changeable,
        private EndForPlanChange $endForChange,
        private UndoPlanChange $undoChange,
    ) {}

    public function presaleDays(int $branchId): int
    {
        return $this->rules->presaleDays($branchId);
    }

    public function lastDay(CarbonImmutable $startsOn, OfferKind $kind, ?int $value, ?DurationUnit $unit): ?CarbonImmutable
    {
        return $this->baseEnd->handle($startsOn, $kind, $value, $unit);
    }

    public function grant(GrantInput $input, ?int $by = null): int
    {
        return $this->grant->handle($input, $by)->id;
    }

    public function cancel(int $entitlementId, string $reason, ?int $by = null): void
    {
        $entitlement = Entitlement::query()->withoutGlobalScope('branch')->find($entitlementId);
        if ($entitlement === null || $entitlement->cancelled_at !== null) {
            return;
        }
        $this->cancel->handle($entitlement, $reason, $by);
    }

    public function changeable(int $personId, int $branchId): ?ChangeableRight
    {
        return $this->changeable->for($personId, $branchId);
    }

    public function endForChange(int $entitlementId, string $saleRef, ?int $by = null): ChangeableRight
    {
        return $this->endForChange->handle($entitlementId, $saleRef, $by);
    }

    public function undoChange(int $entitlementId, string $saleRef, ?int $by = null): void
    {
        $this->undoChange->handle($entitlementId, $saleRef, $by);
    }

    public function transferred(array $entitlementIds): bool
    {
        return $entitlementIds !== [] && EntitlementTransfer::query()->withoutGlobalScope('branch')->whereIn('from_entitlement_id', $entitlementIds)->exists();
    }
}
