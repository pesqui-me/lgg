<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\InvoiceKind;
use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Une facture tirée d'une vente, ou l'avoir qui l'annule (ajout seul). Tout est recopié au moment
 * de l'émission : lignes, montants, en-tête de la salle, client ; rien ne change ensuite.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int $sale_id
 * @property InvoiceKind $kind
 * @property int $year
 * @property int $number
 * @property int|null $cancels_id
 * @property string $customer_name
 * @property string|null $customer_tax_id
 * @property string|null $customer_address
 * @property string|null $customer_email
 * @property string|null $beneficiary
 * @property list<array{label: string, detail: list<string>, amount_minor: int}> $lines
 * @property int $total_minor
 * @property string $currency
 * @property string|null $words
 * @property string|null $payment_note
 * @property array{name: string, place: string, phone: string, tax_id: string, footer: string} $issuer
 * @property string|null $reason
 * @property string $locale
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Sale $sale
 * @property-read SaleInvoice|null $cancels
 * @property-read SaleInvoice|null $credit
 */
final class SaleInvoice extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'sale_invoices';

    protected $fillable = [
        'branch_id', 'sale_id', 'kind', 'year', 'number', 'cancels_id', 'customer_name', 'customer_tax_id', 'customer_address',
        'customer_email', 'beneficiary', 'lines', 'total_minor', 'currency', 'words', 'payment_note', 'issuer', 'reason', 'locale',
        'created_by',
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
     * La facture qu'annule cet avoir.
     *
     * @return BelongsTo<SaleInvoice, $this>
     */
    public function cancels(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cancels_id');
    }

    /**
     * L'avoir qui annule cette facture, s'il y en a un.
     *
     * @return HasOne<SaleInvoice, $this>
     */
    public function credit(): HasOne
    {
        return $this->hasOne(self::class, 'cancels_id');
    }

    public function isCredit(): bool
    {
        return $this->kind === InvoiceKind::Credit;
    }

    public function total(): Money
    {
        return Money::of($this->total_minor, $this->currency);
    }

    /** « CAL-F-2026-0007 », « CAL-A-2026-0001 » : un compteur par salle, par sorte et par année. */
    public function reference(string $branchCode): string
    {
        return self::format($branchCode, $this->kind, $this->year, $this->number);
    }

    public static function format(string $branchCode, InvoiceKind $kind, int $year, int $number): string
    {
        return mb_strtoupper($branchCode).'-'.$kind->letter().'-'.$year.'-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Une facture émise est figée : on l\'annule par un avoir.'));
        self::deleting(fn (): never => throw new LogicException('Une facture émise est figée : on l\'annule par un avoir.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => InvoiceKind::class,
            'year' => 'integer',
            'number' => 'integer',
            'lines' => 'array',
            'issuer' => 'array',
            'total_minor' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
