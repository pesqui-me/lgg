<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Une caisse ouverte avec un fond, sur un poste d'accueil ou, hors poste, au nom de la personne.
 * Elle est ouverte tant qu'elle n'a pas de fermeture (cash_closings) : rien n'est stocké.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int|null $station_id
 * @property int $staff_id
 * @property int $float_minor
 * @property int|null $proposed_minor
 * @property string $currency
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable $created_at
 * @property-read Collection<int, CashOut> $outs
 * @property-read Collection<int, SalePayment> $payments
 * @property-read CashClosing|null $closing
 */
final class CashSession extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'cash_sessions';

    protected $fillable = ['branch_id', 'station_id', 'staff_id', 'float_minor', 'proposed_minor', 'currency'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return HasMany<CashOut, $this>
     */
    public function outs(): HasMany
    {
        return $this->hasMany(CashOut::class)->orderBy('id');
    }

    /**
     * @return HasMany<SalePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class)->orderBy('id');
    }

    /**
     * @return HasOne<CashClosing, $this>
     */
    public function closing(): HasOne
    {
        return $this->hasOne(CashClosing::class);
    }

    public function float(): Money
    {
        return Money::of($this->float_minor, $this->currency);
    }

    public function proposed(): ?Money
    {
        return $this->proposed_minor === null ? null : Money::of($this->proposed_minor, $this->currency);
    }

    protected static function booted(): void
    {
        // Seul le rappel du soir se note sur la caisse ; le fond confirmé ne change plus.
        self::updating(function (self $session): void {
            if (array_diff(array_keys($session->getDirty()), ['reminded_at']) !== []) {
                throw new LogicException('Le fond d\'une caisse ouverte ne change plus.');
            }
        });
        self::deleting(fn (): never => throw new LogicException('Une caisse ne s\'efface pas.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'station_id' => 'integer',
            'float_minor' => 'integer',
            'proposed_minor' => 'integer',
            'reminded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
