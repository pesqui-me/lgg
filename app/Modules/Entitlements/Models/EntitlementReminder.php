<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use App\Modules\Entitlements\Enums\ReminderKind;
use App\Modules\Entitlements\Enums\ReminderStatus;
use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un moment de relance atteint par un droit, et ce qu'il en est sorti (e-mail parti, client sans
 * e-mail…). Une seule ligne par droit, moment et jour de référence.
 *
 * @property int $id
 * @property int $entitlement_id
 * @property int $person_id
 * @property int $branch_id
 * @property ReminderKind $kind
 * @property CarbonImmutable $due_on
 * @property ReminderStatus $status
 * @property string|null $error
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Entitlement $entitlement
 */
final class EntitlementReminder extends Model
{
    use BelongsToBranch;

    protected $fillable = ['entitlement_id', 'person_id', 'branch_id', 'kind', 'due_on', 'status', 'error', 'sent_at'];

    /**
     * @return BelongsTo<Entitlement, $this>
     */
    public function entitlement(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class)->withoutGlobalScope('branch');
    }

    protected function casts(): array
    {
        return [
            'kind' => ReminderKind::class,
            'status' => ReminderStatus::class,
            'due_on' => 'immutable_date',
            'sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
