<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\PromotionState;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Models\OfferPromotionUse;
use App\Modules\Catalog\Queries\BranchToday;
use Illuminate\Support\Facades\DB;

/**
 * Une vente prend une place sur une promotion. La promotion est verrouillée le temps de compter :
 * deux caisses qui vendent la 50ᵉ place en même temps ne la prennent pas toutes les deux. Une
 * commande en ligne déjà payée garde sa place même au-delà (force).
 */
final readonly class ClaimPromotion
{
    public function __construct(private BranchToday $today) {}

    /**
     * @throws InvalidOffer
     */
    public function handle(string $promotionPublicId, int $branchId, ?int $personId, string $source, string $reference, bool $force = false): void
    {
        DB::transaction(function () use ($promotionPublicId, $branchId, $personId, $source, $reference, $force): void {
            $promotion = OfferPromotion::query()->where('public_id', $promotionPublicId)->lockForUpdate()->first();
            if ($promotion === null) {
                if ($force) {
                    return;
                }
                throw InvalidOffer::because('promo_unknown', 'promotion');
            }
            $state = $promotion->stateOn($this->today->day($branchId), $promotion->uses()->count());
            if (! $force && $state !== PromotionState::Running) {
                throw InvalidOffer::because($state === PromotionState::Exhausted ? 'promo_full' : 'promo_over', 'promotion', ['name' => $promotion->name->in()]);
            }

            OfferPromotionUse::query()->create([
                'offer_promotion_id' => $promotion->id,
                'branch_id' => $branchId,
                'person_id' => $personId,
                'source' => $source,
                'reference' => $reference,
            ]);
        });
    }
}
