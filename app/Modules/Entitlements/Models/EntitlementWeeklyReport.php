<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Le point du lundi d'une succursale pour une semaine : posé une fois, au premier passage après
 * lundi 8 h ; notified dit si l'équipe a été prévenue (pas pour une semaine sans rien à dire).
 *
 * @property int $id
 * @property int $branch_id
 * @property CarbonImmutable $week_starts_on
 * @property bool $notified
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class EntitlementWeeklyReport extends Model
{
    use BelongsToBranch;

    protected $fillable = ['branch_id', 'week_starts_on', 'notified'];

    protected function casts(): array
    {
        return [
            'week_starts_on' => 'immutable_date',
            'notified' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
