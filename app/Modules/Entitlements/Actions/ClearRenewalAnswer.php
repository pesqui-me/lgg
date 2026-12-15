<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\RenewalResponse;

/**
 * « Modifier » : la réponse notée est retirée (gardée dans l'historique) et le client revient
 * dans sa liste, à relancer. Renvoie false s'il n'y avait pas de réponse en cours.
 */
final readonly class ClearRenewalAnswer
{
    public function handle(Entitlement $entitlement, ?int $by = null): bool
    {
        return RenewalResponse::query()->withoutGlobalScope('branch')->active()
            ->where('entitlement_id', $entitlement->id)
            ->update(['cleared_at' => now(), 'cleared_by' => $by]) > 0;
    }
}
