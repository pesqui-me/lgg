<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Support;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\ComputeBaseEnd;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;

final readonly class EntitlementDesk implements Entitlements
{
    public function __construct(
        private GrantEntitlement $grant,
        private CancelEntitlement $cancel,
        private ComputeBaseEnd $baseEnd,
        private Settings $settings,
    ) {}

    public function presaleDays(int $branchId): int
    {
        return max(1, (int) $this->settings->get('entitlements.presale_max_days', $branchId));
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
}
