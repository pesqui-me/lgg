<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Events\SalePaymentTaken;
use App\Modules\Sales\Queries\BranchCodes;
use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Encaissement au comptoir. En ajout seul : un remboursement est une nouvelle ligne négative.
 *
 * @property int $id
 * @property int $sale_id
 * @property int $branch_id
 * @property PaymentMethod $method
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $reference
 * @property int|null $sale_refund_id
 * @property int|null $tab_payment_id
 * @property int|null $cash_session_id
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Sale $sale
 */
final class SalePayment extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    protected $table = 'sale_payments';

    protected $fillable = ['sale_id', 'branch_id', 'method', 'amount_minor', 'currency', 'reference', 'sale_refund_id', 'tab_payment_id', 'cash_session_id', 'created_by'];

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Les encaissements sont en ajout seul.'));
        self::deleting(fn (): never => throw new LogicException('Les encaissements sont en ajout seul.'));
        // Tous les chemins (vente, ajout de paiement, ardoise, remboursement) passent par ici.
        self::created(function (self $payment): void {
            $sale = Sale::query()->withoutGlobalScopes()->find($payment->sale_id);
            SalePaymentTaken::dispatch(
                $payment->id,
                $payment->sale_id,
                $payment->branch_id,
                $payment->method,
                $payment->amount_minor,
                $payment->currency,
                $sale?->reference(app(BranchCodes::class)->code($payment->branch_id)) ?? '',
                $payment->sale_refund_id !== null || $payment->amount_minor < 0,
                $payment->tab_payment_id !== null,
                $payment->created_at,
                $payment->created_by,
            );
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'amount_minor' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
