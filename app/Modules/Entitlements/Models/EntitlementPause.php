<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Une pause d'un droit, dates incluses.
 *
 * @property int $id
 * @property int $entitlement_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string|null $reason
 * @property int|null $created_by
 */
final class EntitlementPause extends Model
{
    protected $table = 'entitlement_pauses';

    protected $fillable = ['entitlement_id', 'starts_on', 'ends_on', 'reason', 'created_by'];

    /** Nombre de jours de la pause, bornes incluses. */
    public function days(): int
    {
        return (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }
}
