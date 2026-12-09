<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Surcharge d'une règle par défaut, pour l'organisation (branch_id null) ou une succursale.
 *
 * @property int $id
 * @property string $code
 * @property int|null $branch_id
 * @property array<string, mixed> $data
 * @property int|null $updated_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class NotificationRule extends Model
{
    protected $table = 'notification_rules';

    protected $fillable = ['code', 'branch_id', 'data', 'updated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'array', 'branch_id' => 'integer', 'updated_by' => 'integer'];
    }
}
