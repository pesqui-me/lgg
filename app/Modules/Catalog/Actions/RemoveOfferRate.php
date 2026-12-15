<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Models\OfferRate;
use App\Modules\Catalog\Queries\BestPrice;
use Illuminate\Support\Facades\DB;

/**
 * Retire un tarif réservé : il ne s'applique plus aux prochaines ventes. Les ventes passées gardent
 * leur prix et le nom du tarif ; rien n'est effacé.
 */
final readonly class RemoveOfferRate
{
    public function __construct(
        private RecordOfferEvent $history,
        private BestPrice $best,
    ) {}

    public function handle(OfferRate $rate, ?int $by = null): void
    {
        if ($rate->trashed()) {
            return;
        }
        DB::transaction(function () use ($rate, $by): void {
            $rate->delete();
            $this->history->handle($rate->offer_id, OfferEventKind::RateRemoved, [
                'rate' => $rate->public_id,
                'name' => $this->best->name($rate, $this->best->conventionNames(), (string) config('app.locale')),
            ], $by);
        });
    }
}
