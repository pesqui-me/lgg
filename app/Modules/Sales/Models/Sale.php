<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Enums\SaleStatus;
use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Vente au comptoir. Montants en unités mineures ; statut calculé à partir des paiements.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property int $number
 * @property int|null $person_id
 * @property int|null $tab_id
 * @property string $currency
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property int $total_minor
 * @property int $change_minor
 * @property string|null $discount_reason
 * @property int|null $discount_approved_by
 * @property string|null $note
 * @property CarbonImmutable|null $refunded_at
 * @property string|null $refund_reason
 * @property int|null $refunded_by
 * @property CarbonImmutable|null $receipt_emailed_at
 * @property int|null $created_by
 * @property int|null $brought_by
 * @property int|null $quote_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, SaleLine> $lines
 * @property-read Collection<int, SalePayment> $payments
 * @property-read SalePlanChange|null $planChange
 * @property-read Collection<int, SaleReceiptPrint> $prints
 * @property-read Collection<int, SaleRefund> $refunds
 * @property-read SaleTab|null $tab
 * @property-read Collection<int, SaleInvoice> $invoices
 * @property-read SaleQuote|null $quote
 */
final class Sale extends Model
{
    use BelongsToBranch;
    use HasUlids;

    protected $table = 'sales';

    protected $fillable = [
        'branch_id', 'number', 'person_id', 'tab_id', 'currency', 'subtotal_minor', 'discount_minor', 'total_minor',
        'change_minor', 'discount_reason', 'discount_approved_by', 'note', 'created_by', 'brought_by', 'quote_id',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return HasMany<SaleLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class)->orderBy('id');
    }

    /**
     * L'ardoise que ce passage porte (produits pris sans payer).
     *
     * @return BelongsTo<SaleTab, $this>
     */
    public function tab(): BelongsTo
    {
        return $this->belongsTo(SaleTab::class, 'tab_id');
    }

    /**
     * Changement de formule : l'avoir pris sur l'abonnement remplacé.
     *
     * @return HasOne<SalePlanChange, $this>
     */
    public function planChange(): HasOne
    {
        return $this->hasOne(SalePlanChange::class);
    }

    /**
     * @return HasMany<SalePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class)->orderBy('id');
    }

    /**
     * Les impressions du reçu : la première est l'original, les suivantes des duplicatas.
     *
     * @return HasMany<SaleReceiptPrint, $this>
     */
    public function prints(): HasMany
    {
        return $this->hasMany(SaleReceiptPrint::class)->orderBy('id');
    }

    /**
     * Les retours sur la vente : annulation, remboursements (tout ou partie).
     *
     * @return HasMany<SaleRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(SaleRefund::class)->orderBy('id');
    }

    /**
     * Les factures tirées de la vente et les avoirs qui les annulent, dans l'ordre d'émission.
     *
     * @return HasMany<SaleInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(SaleInvoice::class)->orderBy('id');
    }

    /**
     * Le pro-forma dont la vente est tirée (« Transformer en vente »).
     *
     * @return BelongsTo<SaleQuote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(SaleQuote::class, 'quote_id');
    }

    /**
     * Les retours, déjà chargés ou lus à la demande.
     *
     * @return Collection<int, SaleRefund>
     */
    public function returns(): Collection
    {
        return $this->relationLoaded('refunds') ? $this->refunds : $this->refunds()->get();
    }

    /** Ce que valent les articles déjà rendus (le client ne les doit plus). */
    public function returned(): Money
    {
        return Money::of((int) $this->returns()->sum('value_minor'), $this->currency);
    }

    /** L'argent déjà rendu au client (encaissements négatifs). */
    public function refunded(): Money
    {
        return Money::of(-(int) $this->payments->where('amount_minor', '<', 0)->sum('amount_minor'), $this->currency);
    }

    /** La monnaie rendue en espèces au moment de la vente. */
    public function change(): Money
    {
        return Money::of($this->change_minor, $this->currency);
    }

    public function subtotal(): Money
    {
        return Money::of($this->subtotal_minor, $this->currency);
    }

    public function discount(): Money
    {
        return Money::of($this->discount_minor, $this->currency);
    }

    /** L'avoir d'un changement de formule (déjà déduit du total). */
    public function credit(): Money
    {
        return Money::of($this->planChange->credit_minor ?? 0, $this->currency);
    }

    public function total(): Money
    {
        return Money::of($this->total_minor, $this->currency);
    }

    /** Somme nette encaissée (remboursements déduits). */
    public function paid(): Money
    {
        return Money::of((int) $this->payments->sum('amount_minor'), $this->currency);
    }

    /** Reste à payer, jamais négatif : les articles rendus ne sont plus dus. */
    public function balance(): Money
    {
        $left = $this->total_minor - $this->returned()->amountMinor - $this->paid()->amountMinor;

        return Money::of(max(0, $left), $this->currency);
    }

    public function status(): SaleStatus
    {
        $returns = $this->returns();
        // Ardoise abandonnée par le gérant : ce qui restait dû ne sera pas payé.
        if ($returns->contains(fn (SaleRefund $r): bool => $r->isTabRemoval() && $r->reason_key === RefundReason::WrittenOff)) {
            return SaleStatus::WrittenOff;
        }
        if ($this->refunded_at !== null) {
            // Annulée par le vendeur, ou retirée en entier de l'ardoise : rien n'a été vendu.
            return $returns->contains(fn (SaleRefund $r): bool => $r->isCancel() || $r->isTabRemoval()) ? SaleStatus::Cancelled : SaleStatus::Refunded;
        }
        if ($returns->isNotEmpty()) {
            return SaleStatus::PartlyRefunded;
        }
        $paid = $this->paid()->amountMinor;

        return match (true) {
            $paid >= $this->total_minor => SaleStatus::Paid,
            $paid > 0 => SaleStatus::Partial,
            default => SaleStatus::Unpaid,
        };
    }

    public function reference(string $branchCode): string
    {
        return mb_strtoupper($branchCode).'-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'total_minor' => 'integer',
            'change_minor' => 'integer',
            'refunded_at' => 'immutable_datetime',
            'receipt_emailed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
