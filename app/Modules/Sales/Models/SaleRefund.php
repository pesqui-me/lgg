<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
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
 * Un retour sur une vente, en ajout seul : annulation par le vendeur dans les 15 minutes,
 * remboursement de tout ou partie des lignes, ou retrait d'une ardoise. L'argent rendu est un
 * encaissement négatif. Un abandon de ce qui reste dû (ardoise que le client ne paiera pas) n'a
 * pas de ligne : il ne porte que la valeur.
 *
 * @property int $id
 * @property string $public_id
 * @property int $sale_id
 * @property int $branch_id
 * @property string $kind
 * @property int $value_minor
 * @property int $amount_minor
 * @property string $currency
 * @property PaymentMethod|null $method
 * @property string|null $reference
 * @property RefundReason $reason_key
 * @property string|null $reason
 * @property int|null $approved_by
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Sale $sale
 * @property-read Collection<int, SaleRefundLine> $lines
 */
final class SaleRefund extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const string CANCEL = 'cancel';

    public const string REFUND = 'refund';

    /** Retiré de l'ardoise (le client ne l'a pas pris, l'a rendu, ou ne paiera pas). */
    public const string TAB = 'tab';

    public const UPDATED_AT = null;

    protected $table = 'sale_refunds';

    protected $fillable = [
        'sale_id', 'branch_id', 'kind', 'value_minor', 'amount_minor', 'currency', 'method', 'reference',
        'reason_key', 'reason', 'approved_by', 'created_by',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return HasMany<SaleRefundLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleRefundLine::class)->orderBy('id');
    }

    public function isCancel(): bool
    {
        return $this->kind === self::CANCEL;
    }

    /** Retiré d'une ardoise : rien n'avait été payé pour ce qui est retiré. */
    public function isTabRemoval(): bool
    {
        return $this->kind === self::TAB;
    }

    /** L'argent rendu au client. */
    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    /** Ce que valent les articles rendus. */
    public function value(): Money
    {
        return Money::of($this->value_minor, $this->currency);
    }

    /** Le motif lisible : le texte saisi pour « Autre », sinon le motif choisi. */
    public function reasonText(?string $locale = null): string
    {
        return $this->reason_key === RefundReason::Other && $this->reason !== null ? $this->reason : $this->reason_key->label($locale);
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Les retours sont en ajout seul.'));
        self::deleting(fn (): never => throw new LogicException('Les retours sont en ajout seul.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value_minor' => 'integer',
            'amount_minor' => 'integer',
            'method' => PaymentMethod::class,
            'reason_key' => RefundReason::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
