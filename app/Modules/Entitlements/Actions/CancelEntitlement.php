<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Annule un droit, avec un motif obligatoire. Le remboursement éventuel relève des ventes.
 */
final readonly class CancelEntitlement
{
    public function handle(Entitlement $entitlement, string $reason, ?int $by = null): void
    {
        $reason = trim($reason);
        if ($entitlement->cancelled_at !== null) {
            throw EntitlementRefused::because('already_cancelled');
        }
        if (mb_strlen($reason) < 5) {
            throw EntitlementRefused::because('reason_required');
        }

        DB::transaction(function () use ($entitlement, $reason, $by): void {
            $entitlement->forceFill([
                'cancelled_at' => CarbonImmutable::now(),
                'cancel_reason' => $reason,
                'cancelled_by' => $by,
            ])->save();
            EntitlementEvent::query()->create([
                'entitlement_id' => $entitlement->id,
                'type' => 'cancelled',
                'data' => ['reason' => $reason],
                'created_by' => $by,
            ]);
        });
    }
}
