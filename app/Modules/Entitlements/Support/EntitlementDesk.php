<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Support;

use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Models\Entitlement;

final readonly class EntitlementDesk implements Entitlements
{
    public function __construct(
        private GrantEntitlement $grant,
        private CancelEntitlement $cancel,
    ) {}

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
