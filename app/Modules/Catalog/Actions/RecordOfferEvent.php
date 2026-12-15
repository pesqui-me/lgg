<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Models\OfferEvent;

/**
 * Ajoute une ligne à l'historique d'une offre. On n'en modifie ni n'en retire jamais.
 */
final readonly class RecordOfferEvent
{
    /**
     * @param  array<string, mixed>  $data  détail figé (codes, montants en unités mineures)
     */
    public function handle(int $offerId, OfferEventKind $kind, array $data = [], ?int $by = null): OfferEvent
    {
        return OfferEvent::query()->create([
            'offer_id' => $offerId,
            'kind' => $kind,
            'data' => $data === [] ? null : $data,
            'staff_id' => $by,
        ]);
    }
}
