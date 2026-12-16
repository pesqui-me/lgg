<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\PaymentMethod;
use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Un règlement de l'ardoise, en ajout seul : un moyen, un montant, réparti sur les ventes de
 * l'ardoise (un encaissement par vente, les plus anciennes d'abord).
 *
 * @property int $id
 * @property string $public_id
 * @property int $tab_id
 * @property int $branch_id
 * @property PaymentMethod $method
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $reference
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read SaleTab $tab
 * @property-read Collection<int, SalePayment> $parts
 */
final class SaleTabPayment extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'sale_tab_payments';

    protected $fillable = ['tab_id', 'branch_id', 'method', 'amount_minor', 'currency', 'reference', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<SaleTab, $this>
     */
    public function tab(): BelongsTo
    {
        return $this->belongsTo(SaleTab::class, 'tab_id');
    }

    /**
     * Les encaissements des ventes que ce règlement a soldées ou entamées.
     *
     * @return HasMany<SalePayment, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(SalePayment::class, 'tab_payment_id')->orderBy('id');
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Les règlements sont en ajout seul.'));
        self::deleting(fn (): never => throw new LogicException('Les règlements sont en ajout seul.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'amount_minor' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
