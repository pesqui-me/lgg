<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Modules\Clients\Enums\CardMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Une carte de membre imprimée ou envoyée. Ajout seul : on ne corrige pas l'historique.
 *
 * @property int $id
 * @property int $person_id
 * @property int|null $branch_id
 * @property CardMethod $method
 * @property int|null $slot
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
final class CardDelivery extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'client_card_deliveries';

    protected $fillable = ['person_id', 'branch_id', 'method', 'slot', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => CardMethod::class,
            'slot' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
