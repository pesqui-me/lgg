<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Offer;
use Illuminate\Support\Facades\DB;

/**
 * L'ordre des offres sur le site et à la caisse : celles données d'abord, dans cet ordre, puis
 * les autres dans leur ordre d'avant. Le site et la caisse suivent cet ordre.
 */
final readonly class ReorderOffers
{
    /**
     * @param  list<string>  $publicIds  identifiants publics, dans l'ordre voulu
     */
    public function handle(array $publicIds): void
    {
        DB::transaction(function () use ($publicIds): void {
            $offers = Offer::withTrashed()->orderBy('sort_order')->orderBy('code')->lockForUpdate()->get();
            $byId = $offers->keyBy('public_id');
            $ordered = [];
            foreach (array_values(array_unique($publicIds)) as $publicId) {
                $offer = $byId->get($publicId);
                if ($offer !== null && ! $offer->trashed()) {
                    $ordered[$offer->id] = $offer;
                }
            }
            foreach ($offers as $offer) {
                $ordered[$offer->id] ??= $offer;
            }
            $position = 1;
            foreach ($ordered as $offer) {
                if ($offer->sort_order !== $position) {
                    $offer->sort_order = $position;
                    $offer->save();
                }
                $position++;
            }
        });
    }
}
