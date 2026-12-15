<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\OfferEventKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Une ligne de l'historique d'une offre, en ajout seul.
 *
 * @property int $id
 * @property int $offer_id
 * @property OfferEventKind $kind
 * @property array<string, mixed>|null $data
 * @property int|null $staff_id
 * @property CarbonImmutable $created_at
 */
final class OfferEvent extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'offer_events';

    protected $fillable = ['offer_id', 'kind', 'data', 'staff_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offer_id' => 'integer',
            'kind' => OfferEventKind::class,
            'data' => 'array',
            'staff_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
