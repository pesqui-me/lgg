<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ligne de vente, figée au moment de la vente : une offre et le droit d'accès créé, un produit
 * (quantité, prix à l'unité) ou les frais d'inscription.
 *
 * @property int $id
 * @property int $sale_id
 * @property int|null $offer_id
 * @property string $offer_code
 * @property string $label
 * @property int $quantity
 * @property int $unit_price_minor
 * @property int|null $list_price_minor
 * @property string|null $price_rule
 * @property string|null $price_label
 * @property int $total_minor
 * @property CarbonImmutable|null $starts_on
 * @property int|null $entitlement_id
 * @property string|null $product_ref
 * @property string|null $product_code
 * @property-read Sale $sale
 * @property-read Collection<int, SaleRefundLine> $refundLines
 */
final class SaleLine extends Model
{
    protected $table = 'sale_lines';

    /** Ligne des frais d'inscription (« fee », « fee:promo:<id> » s'ils sont offerts ; price_rule tient en 40 caractères). */
    public const string FEE = 'fee';

    /** Frais d'inscription non comptés par l'accueil : le client était déjà inscrit. */
    public const string FEE_SKIPPED = 'fee:skipped';

    protected $fillable = [
        'sale_id', 'offer_id', 'offer_code', 'label', 'quantity', 'unit_price_minor', 'list_price_minor', 'price_rule', 'price_label',
        'total_minor', 'starts_on', 'entitlement_id', 'product_ref', 'product_code',
    ];

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * Ce qui a été rendu de cette ligne (annulation, remboursements).
     *
     * @return HasMany<SaleRefundLine, $this>
     */
    public function refundLines(): HasMany
    {
        return $this->hasMany(SaleRefundLine::class);
    }

    public function unitPrice(string $currency): Money
    {
        return Money::of($this->unit_price_minor, $currency);
    }

    public function total(string $currency): Money
    {
        return Money::of($this->total_minor, $currency);
    }

    /** Un produit vendu au comptoir (boisson, complément, accessoire). */
    public function isProduct(): bool
    {
        return $this->product_ref !== null;
    }

    public function isRegistrationFee(): bool
    {
        return $this->price_rule === self::FEE || ($this->price_rule !== null && str_starts_with($this->price_rule, self::FEE.':'));
    }

    /** Le prix public du jour, quand un tarif réservé a donné un prix plus bas. */
    public function listPrice(string $currency): ?Money
    {
        return $this->list_price_minor !== null && $this->list_price_minor !== $this->unit_price_minor
            ? Money::of($this->list_price_minor, $currency)
            : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_minor' => 'integer',
            'list_price_minor' => 'integer',
            'total_minor' => 'integer',
            'starts_on' => 'immutable_date',
        ];
    }
}
