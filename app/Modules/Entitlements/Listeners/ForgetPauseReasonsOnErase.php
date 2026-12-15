<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Listeners;

use App\Modules\Clients\Events\ClientErased;
use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use App\Modules\Entitlements\Models\EntitlementTransfer;
use App\Modules\Entitlements\Models\RenewalResponse;

/**
 * Données d'un client effacées : les motifs de pause (« blessure au genou »…, la catégorie et
 * l'exception médicale), ceux de ses demandes de pause et des refus, et les motifs notés aux
 * relances et les précisions des jours offerts partent aussi. Les abonnements eux-mêmes restent, pour la comptabilité.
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
        // Pourquoi il ne renouvelait pas (« santé »…) : la réponse reste comptée, sans son motif.
        RenewalResponse::query()->withoutGlobalScope('branch')->where('person_id', $event->personId)
            ->where('answer', RenewalAnswer::NotRenewing->value)
            ->update(['detail' => null]);
        // Les précisions écrites sur des jours offerts (et le mot d'un refus) : le motif reste.
        EntitlementGift::query()->withoutGlobalScope('branch')->where('person_id', $event->personId)
            ->update(['detail' => null, 'refusal' => null]);
        // La précision d'un transfert, qu'il l'ait donné ou reçu : le motif reste.
        EntitlementTransfer::query()->withoutGlobalScope('branch')
            ->where(fn ($q) => $q->where('from_person_id', $event->personId)->orWhere('to_person_id', $event->personId))
            ->update(['detail' => null]);
    }
}
