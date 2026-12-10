<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Journal d'un droit. En ajout seul : jamais modifié ni supprimé.
 *
 * @property int $id
 * @property int $entitlement_id
 * @property string $type
 * @property array<string, mixed>|null $data
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
final class EntitlementEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'entitlement_events';

    protected $fillable = ['entitlement_id', 'type', 'data', 'created_by'];

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Le journal des droits est en ajout seul.'));
        self::deleting(fn (): never => throw new LogicException('Le journal des droits est en ajout seul.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'immutable_datetime'];
    }
}
