<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Models\Offer;
use Illuminate\Support\Facades\DB;

/**
 * Remet en vente une offre archivée, avec ses durées et ses prix d'avant.
 */
final readonly class RestoreOffer
{
    public function __construct(private RecordOfferEvent $history) {}

    public function handle(Offer $offer, ?int $by = null): void
    {
        if (! $offer->trashed()) {
            return;
        }
        DB::transaction(function () use ($offer, $by): void {
            $offer->restore();
            $this->history->handle($offer->id, OfferEventKind::Restored, [], $by);
        });
    }
}
