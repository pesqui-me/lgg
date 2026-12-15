<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une succursale où une promotion s'applique.
 *
 * @property int $id
 * @property int $offer_promotion_id
 * @property int $branch_id
 */
final class OfferPromotionBranch extends Model
{
    public $timestamps = false;

    protected $table = 'offer_promotion_branches';

    protected $fillable = ['offer_promotion_id', 'branch_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['offer_promotion_id' => 'integer', 'branch_id' => 'integer'];
    }
}
