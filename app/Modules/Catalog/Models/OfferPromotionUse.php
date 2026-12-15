<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Une place prise par une vente (comptoir) ou une commande (site) sur une promotion. Rendue si la
 * vente est remboursée.
 *
 * @property int $id
 * @property int $offer_promotion_id
 * @property int $branch_id
 * @property int|null $person_id
 * @property string $source
 * @property string $reference
 * @property CarbonImmutable|null $released_at
 * @property CarbonImmutable $created_at
 */
final class OfferPromotionUse extends Model
{
    public const string SALE = 'sale';

    public const string ORDER = 'order';

    protected $table = 'offer_promotion_uses';

    protected $fillable = ['offer_promotion_id', 'branch_id', 'person_id', 'source', 'reference', 'released_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offer_promotion_id' => 'integer',
            'branch_id' => 'integer',
            'person_id' => 'integer',
            'released_at' => 'immutable_datetime',
        ];
    }
}
