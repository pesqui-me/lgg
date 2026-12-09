<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Support\Notifications\Importance;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une notification reçue par un membre du personnel (cloche + journal).
 *
 * @property int $id
 * @property string $public_id
 * @property int $staff_id
 * @property string $rule_code
 * @property string $event_key
 * @property int|null $branch_id
 * @property Importance $importance
 * @property array<string, string|int> $data
 * @property bool $is_in_app
 * @property string|null $action_key
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $escalated_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class StaffNotification extends Model
{
    use HasUlids;

    protected $table = 'staff_notifications';

    protected $fillable = ['staff_id', 'rule_code', 'event_key', 'branch_id', 'importance', 'data', 'is_in_app', 'action_key'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return HasMany<NotificationDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }

    public function isActionItem(): bool
    {
        return $this->action_key !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'staff_id' => 'integer',
            'branch_id' => 'integer',
            'importance' => Importance::class,
            'data' => 'array',
            'is_in_app' => 'boolean',
            'read_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'escalated_at' => 'immutable_datetime',
        ];
    }
}
