<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Listeners;

use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Entitlements\Models\AccessBlock;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use App\Modules\Entitlements\Models\EntitlementReminder;
use App\Modules\Entitlements\Models\EntitlementTransfer;
use App\Modules\Entitlements\Models\RenewalResponse;
use Illuminate\Support\Facades\DB;

/**
 * Les droits d'un doublon fusionné passent sur la fiche gardée, avec ses venues, ses demandes
 * de pause, ses réponses aux relances, ses rappels, ses jours offerts, ses blocages d'accès et
 * ses transferts.
 */
final class MoveEntitlementsOnMerge
{
    public function handle(ClientsMerged $event): void
    {
        DB::transaction(function () use ($event): void {
            Entitlement::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)->get()
                ->each(function (Entitlement $e) use ($event): void {
                    $e->person_id = $event->keptId;
                    $e->save();
                    EntitlementEvent::query()->create([
                        'entitlement_id' => $e->id,
                        'type' => 'moved',
                        'data' => ['from_person' => $event->removedId, 'to_person' => $event->keptId],
                        'created_by' => $event->by,
                    ]);
                });
            EntitlementEntry::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
                ->update(['person_id' => $event->keptId]);
            EntitlementPauseRequest::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
                ->update(['person_id' => $event->keptId]);
            RenewalResponse::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
                ->update(['person_id' => $event->keptId]);
            EntitlementReminder::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
                ->update(['person_id' => $event->keptId]);
            EntitlementGift::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
                ->update(['person_id' => $event->keptId]);
            AccessBlock::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
                ->update(['person_id' => $event->keptId]);
            EntitlementTransfer::query()->withoutGlobalScope('branch')->where('from_person_id', $event->removedId)
                ->update(['from_person_id' => $event->keptId]);
            EntitlementTransfer::query()->withoutGlobalScope('branch')->where('to_person_id', $event->removedId)
                ->update(['to_person_id' => $event->keptId]);
        });
    }
}
