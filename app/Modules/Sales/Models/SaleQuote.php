<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\InvoiceKind;
use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Un pro-forma fait à la caisse : rien n'est encaissé, la caisse ne bouge pas. Le papier est recopié
 * au moment où il est fait (lignes, total, en-tête, entreprise) et ne change plus ; le panier est
 * gardé pour « Transformer en vente ». Expiré et vendu se lisent (date, vente liée), sans être stockés.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int $year
 * @property int $number
 * @property int|null $person_id
 * @property CarbonImmutable $valid_until
 * @property bool $prices_held
 * @property string $customer_name
 * @property string|null $customer_tax_id
 * @property string|null $customer_address
 * @property string|null $customer_email
 * @property string|null $beneficiary
 * @property list<array{label: string, detail: list<string>, amount_minor: int}> $lines
 * @property int $total_minor
 * @property string $currency
 * @property string|null $words
 * @property array{name: string, place: string, phone: string, tax_id: string, footer: string} $issuer
 * @property array{lines: list<array{offer: string, follow: bool, starts_on: string}>, products: array<string, int>, discount_percent: int, discount_reason: string|null, discount_approved_by: int|null, promo_code: string|null, skip_fee: bool, brought_by: int|null, note: string|null, held?: array{offers: array<string, array{price_minor: int, rule: string, label: string}>, products: array<string, int>, fee_minor: int|null}} $cart
 * @property string $locale
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Sale|null $sale
 */
final class SaleQuote extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'sale_quotes';

    protected $fillable = [
        'branch_id', 'year', 'number', 'person_id', 'valid_until', 'prices_held', 'customer_name', 'customer_tax_id', 'customer_address',
        'customer_email', 'beneficiary', 'lines', 'total_minor', 'currency', 'words', 'issuer', 'cart', 'locale', 'created_by',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * La vente tirée de ce pro-forma, s'il a été transformé.
     *
     * @return HasOne<Sale, $this>
     */
    public function sale(): HasOne
    {
        return $this->hasOne(Sale::class, 'quote_id');
    }

    public function total(): Money
    {
        return Money::of($this->total_minor, $this->currency);
    }

    /** Expiré : le jour de la salle (AAAA-MM-JJ) est passé la date de validité. */
    public function expiredOn(string $today): bool
    {
        return $today > $this->valid_until->toDateString();
    }

    /** « CAL-P-2026-0012 » : un compteur par salle et par année. */
    public function reference(string $branchCode): string
    {
        return SaleInvoice::format($branchCode, InvoiceKind::Quote, $this->year, $this->number);
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Un pro-forma fait ne change plus : on en fait un autre.'));
        self::deleting(fn (): never => throw new LogicException('Un pro-forma fait ne change plus : on en fait un autre.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'number' => 'integer',
            'person_id' => 'integer',
            'valid_until' => 'immutable_date',
            'prices_held' => 'boolean',
            'lines' => 'array',
            'issuer' => 'array',
            'cart' => 'array',
            'total_minor' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
