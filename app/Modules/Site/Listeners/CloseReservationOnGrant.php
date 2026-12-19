<?php

declare(strict_types=1);

namespace App\Modules\Site\Listeners;

use App\Modules\Entitlements\Events\EntitlementGranted;
use App\Modules\Site\Models\SiteOrder;
use Carbon\CarbonImmutable;

/**
 * Le client d'une réservation a payé à la caisse : son droit d'accès vient d'être ouvert pour
 * l'offre réservée. La réservation est reçue et reliée à ce droit.
 */
final readonly class CloseReservationOnGrant
{
    public function handle(EntitlementGranted $event): void
    {
        $order = SiteOrder::query()->withoutGlobalScope('branch')
            ->where('person_id', $event->personId)
            ->whereNotNull('reserved_at')->whereNull('paid_at')->whereNull('handled_at')
            ->where(fn ($q) => $q->where('offer_public_id', $event->offerPublicId)->orWhere('offer_code', $event->offerCode))
            ->oldest('id')
            ->first();
        if ($order === null) {
            return;
        }
        $order->fill(['handled_at' => CarbonImmutable::now(), 'entitlement_id' => $event->entitlementId])->save();
    }
}
