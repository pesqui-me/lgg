<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un comptage du coffre : ce qui a été compté et ce que NOGYM attendait à ce moment.
 *
 * @property int $id
 * @property int $account_id
 * @property int $counted_minor
 * @property int $expected_minor
 * @property string $currency
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
final class SafeCount extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'finance_counts';

    protected $fillable = ['account_id', 'counted_minor', 'expected_minor', 'currency', 'note', 'created_by'];

    protected function casts(): array
    {
        return [
            'account_id' => 'integer',
            'counted_minor' => 'integer',
            'expected_minor' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
