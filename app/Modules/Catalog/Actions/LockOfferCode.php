<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use Carbon\CarbonImmutable;

/**
 * Fige le code d'une offre à sa première vente : il peut être imprimé, scanné, partagé.
 */
final readonly class LockOfferCode
{
    public function __construct(private RecordOfferEvent $history) {}

    public function handle(string $durationPublicId): void
    {
        $duration = OfferDuration::withTrashed()->where('public_id', $durationPublicId)->first();
        if ($duration === null) {
            return;
        }

        $locked = Offer::withTrashed()
            ->whereKey($duration->offer_id)
            ->whereNull('code_locked_at')
            ->update(['code_locked_at' => CarbonImmutable::now()]);
        if ($locked > 0) {
            $this->history->handle($duration->offer_id, OfferEventKind::CodeLocked, ['code' => $duration->code]);
        }
    }
}
