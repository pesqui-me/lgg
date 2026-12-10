<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use App\Modules\Payments\Enums\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Trace d'un échange avec un fournisseur. En ajout seul : jamais modifiée ni supprimée.
 *
 * @property int $id
 * @property int|null $payment_id
 * @property Provider $provider
 * @property string $source
 * @property string|null $provider_status
 * @property array<string, mixed>|null $payload
 * @property CarbonImmutable $created_at
 */
final class PaymentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'payment_events';

    protected $fillable = ['payment_id', 'provider', 'source', 'provider_status', 'payload'];

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Le journal des paiements est en ajout seul.'));
        self::deleting(fn (): never => throw new LogicException('Le journal des paiements est en ajout seul.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'provider' => Provider::class,
            'payload' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
