<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Listeners;

use App\Modules\Clients\Events\ClientErased;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;

/**
 * Données d'un client effacées : les motifs de pause (« blessure au genou »…, la catégorie et
 * l'exception médicale), ceux de ses demandes de pause et des refus partent aussi. Les abonnements eux-mêmes restent, pour la comptabilité.
 */
final class ForgetPauseReasonsOnErase
{
    public function handle(ClientErased $event): void
    {
        $ids = Entitlement::query()->withoutGlobalScope('branch')->where('person_id', $event->personId)->pluck('id');
        if ($ids->isNotEmpty()) {
            EntitlementPause::query()->whereIn('entitlement_id', $ids)->update(['reason' => null, 'reason_code' => null, 'medical' => false]);
        }
        EntitlementPauseRequest::query()->withoutGlobalScope('branch')->where('person_id', $event->personId)->update(['reason_code' => null, 'refusal' => null]);
    }
}
