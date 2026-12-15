<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Models\Offer;
use Illuminate\Support\Facades\DB;

/**
 * Retire une offre de la vente. Rien n'est effacé : ventes, prix et historique restent, les droits
 * en cours continuent, et l'offre peut revenir.
 */
final readonly class ArchiveOffer
{
    public function __construct(private RecordOfferEvent $history) {}

    public function handle(Offer $offer, ?int $by = null): void
    {
        if ($offer->trashed()) {
            return;
        }
        DB::transaction(function () use ($offer, $by): void {
            $offer->delete();
            $this->history->handle($offer->id, OfferEventKind::Archived, [], $by);
        });
    }
}
