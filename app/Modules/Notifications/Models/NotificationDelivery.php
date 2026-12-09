<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Enums\DeliveryStatus;
use App\Support\Notifications\Channel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal d'envoi : un canal pour une notification.
 *
 * @property int $id
 * @property int $staff_notification_id
 * @property Channel $channel
 * @property DeliveryStatus $status
 * @property int $attempts
 * @property CarbonImmutable|null $available_at
 * @property string|null $error
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read StaffNotification $notification
 */
final class NotificationDelivery extends Model
{
    protected $table = 'notification_deliveries';

    protected $fillable = ['staff_notification_id', 'channel', 'status', 'available_at', 'attempts', 'error', 'sent_at'];

    /**
     * @return BelongsTo<StaffNotification, $this>
     */
    public function notification(): BelongsTo
    {
        return $this->belongsTo(StaffNotification::class, 'staff_notification_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'status' => DeliveryStatus::class,
            'attempts' => 'integer',
            'available_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
