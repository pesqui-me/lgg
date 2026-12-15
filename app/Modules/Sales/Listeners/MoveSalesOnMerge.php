<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleQuote;
use App\Modules\Sales\Models\SaleTab;
use Illuminate\Support\Facades\DB;

/**
 * Les ventes, les ardoises et les pro-formas d'un doublon fusionné passent sur la fiche gardée : ce qu'il doit le
 * suit, et son ardoise reste à régler.
 */
final class MoveSalesOnMerge
{
    public function handle(ClientsMerged $event): void
    {
        DB::transaction(function () use ($event): void {
            Sale::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
                ->update(['person_id' => $event->keptId]);
            SaleTab::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
                ->update(['person_id' => $event->keptId]);
            // Le pro-forma reste à transformer pour la fiche gardée (mise à jour en masse : le papier ne change pas).
            SaleQuote::query()->withoutGlobalScope('branch')->where('person_id', $event->removedId)
                ->update(['person_id' => $event->keptId]);
        });
    }
}
