<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Une échéance sautée (« pas ce mois-ci »). Elle se reprend en la supprimant : rien n'a été payé.
 *
 * @property int $id
 * @property int $recurring_id
 * @property CarbonImmutable $month
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
final class RecurringSkip extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'finance_recurring_skips';

    protected $fillable = ['recurring_id', 'month', 'note', 'created_by'];

    protected function casts(): array
    {
        return [
            'recurring_id' => 'integer',
            'month' => 'immutable_date',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
