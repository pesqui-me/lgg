<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Les horaires d'ouverture d'une salle pour un jour de la semaine.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $weekday
 * @property bool $is_open
 * @property string $opens
 * @property string $closes
 * @property int|null $updated_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class OpeningHour extends Model
{
    use BelongsToBranch;

    protected $table = 'access_hours';

    protected $fillable = ['branch_id', 'weekday', 'is_open', 'opens', 'closes', 'updated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'is_open' => 'boolean',
            'updated_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
