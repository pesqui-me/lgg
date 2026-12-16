<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Data\InvoiceCustomer;
use App\Modules\Sales\Enums\InvoiceKind;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\Invoices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Fait la facture d'une vente pour une entreprise : numéro suivant de la salle pour l'année
 * (CAL-F-2026-0007), lignes, total net des retours et montant en lettres recopiés, puis envoi à la
 * comptabilité. Une seule facture en cours par vente ; une fois émise, elle ne change plus.
 */
final readonly class IssueInvoice
{
    public const int NAME_MIN = 2;

    public const int NAME_MAX = 120;

    public const int TAX_ID_MAX = 40;

    public const int ADDRESS_MAX = 200;

    public const int EMAIL_MAX = 190;

    public function __construct(
        private Invoices $invoices,
        private BranchClock $clock,
        private DeliverInvoice $deliver,
    ) {}

    public function handle(Sale $sale, InvoiceCustomer $customer, ?int $by): SaleInvoice
    {
        self::check($customer);

        $invoice = DB::transaction(function () use ($sale, $customer, $by): SaleInvoice {
            // Deux émissions en même temps pour la même vente : la seconde attend et voit la première.
            $locked = Sale::query()->withoutGlobalScope('branch')->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $locked->load(['lines', 'payments', 'planChange', 'refunds.lines', 'invoices']);
            $active = $this->invoices->active($locked);
            if ($active !== null) {
                throw SaleRefused::because('invoice_exists', ['reference' => $this->invoices->reference($active)]);
            }
            $content = $this->invoices->content($locked, $this->invoices->locale($locked));
            if ($content->totalMinor <= 0) {
                throw SaleRefused::because('invoice_nothing');
            }
            $year = CarbonImmutable::now($this->clock->timezone($locked->branch_id))->year;

            return SaleInvoice::query()->create([
                'branch_id' => $locked->branch_id,
                'sale_id' => $locked->id,
                'kind' => InvoiceKind::Invoice,
                'year' => $year,
                'number' => self::next($locked->branch_id, InvoiceKind::Invoice, $year),
                'customer_name' => $customer->name,
                'customer_tax_id' => $customer->taxId,
                'customer_address' => $customer->address,
                'customer_email' => $customer->email,
                'beneficiary' => $content->beneficiary,
                'lines' => $content->lines,
                'total_minor' => $content->totalMinor,
                'currency' => $content->currency,
                'words' => $content->words,
                'payment_note' => $content->paymentNote,
                'issuer' => $content->issuer,
                'locale' => $content->locale,
                'created_by' => $by,
            ]);
        });
        $this->deliver->handle($invoice);

        return $invoice;
    }

    /** Le numéro suivant de la salle, pour cette sorte de pièce et cette année (à appeler dans une transaction). */
    public static function next(int $branchId, InvoiceKind $kind, int $year): int
    {
        return (int) SaleInvoice::query()->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)->where('kind', $kind->value)->where('year', $year)
            ->lockForUpdate()->max('number') + 1;
    }

    /** Le nom (2 à 120 signes), l'IFU, l'adresse et l'e-mail de l'entreprise : facture et pro-forma. */
    public static function check(InvoiceCustomer $customer): void
    {
        $name = mb_strlen($customer->name);
        if ($name < self::NAME_MIN || $name > self::NAME_MAX) {
            throw SaleRefused::because('invoice_name', ['min' => self::NAME_MIN, 'max' => self::NAME_MAX]);
        }
        if ($customer->taxId !== null && mb_strlen($customer->taxId) > self::TAX_ID_MAX) {
            throw SaleRefused::because('invoice_tax_id', ['max' => self::TAX_ID_MAX]);
        }
        if ($customer->address !== null && mb_strlen($customer->address) > self::ADDRESS_MAX) {
            throw SaleRefused::because('invoice_address', ['max' => self::ADDRESS_MAX]);
        }
        if ($customer->email !== null && (mb_strlen($customer->email) > self::EMAIL_MAX || filter_var($customer->email, FILTER_VALIDATE_EMAIL) === false)) {
            throw SaleRefused::because('invoice_email');
        }
    }
}
