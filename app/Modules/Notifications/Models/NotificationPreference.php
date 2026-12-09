<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $staff_id
 * @property string $rule_code
 * @property list<string>|null $channels
 * @property bool $is_muted
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class NotificationPreference extends Model
{
    protected $table = 'notification_preferences';

    protected $fillable = ['staff_id', 'rule_code', 'channels', 'is_muted'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['channels' => 'array', 'is_muted' => 'boolean', 'staff_id' => 'integer'];
    }
}
