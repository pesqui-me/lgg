<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Branding;
use App\Modules\Sales\Data\InvoiceCustomer;
use App\Modules\Sales\Data\InvoicePaper;
use App\Modules\Sales\Data\QuoteContent;
use App\Modules\Sales\Enums\InvoiceKind;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleQuote;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * Les pro-formas de la salle : le papier à montrer (A4, en ligne, e-mail, aperçu), son lien signé,
 * s'il est vendu ou expiré, et la liste à reprendre (« Transformer en vente »).
 */
final readonly class Quotes
{
    public function __construct(
        private BranchCodes $codes,
        private BranchClock $clock,
        private Branding $branding,
        private QuoteRules $rules,
    ) {}

    public function reference(SaleQuote $quote): string
    {
        return $quote->reference($this->codes->code($quote->branch_id));
    }

    /** La vente tirée du pro-forma, s'il a été transformé. */
    public function sale(SaleQuote $quote): ?Sale
    {
        return $quote->relationLoaded('sale') ? $quote->sale : $quote->sale()->withoutGlobalScope('branch')->first();
    }

    public function expired(SaleQuote $quote): bool
    {
        return $quote->expiredOn($this->clock->today($quote->branch_id));
    }

    /** « jeudi 14 janvier » : le dernier jour où le pro-forma vaut, dans la langue donnée. */
    public function validUntil(SaleQuote $quote, string $locale): string
    {
        return $quote->valid_until->settings(['locale' => $locale])->isoFormat('dddd D MMMM');
    }

    /** Le papier d'un pro-forma fait : figé, avec « vendu » ou « expiré » s'il y a lieu. */
    public function paper(SaleQuote $quote): InvoicePaper
    {
        $l = $quote->locale;
        $tz = $this->clock->timezone($quote->branch_id);
        $sale = $this->sale($quote);
        $expired = $sale === null && $this->expired($quote);

        return new InvoicePaper(
            kind: InvoiceKind::Quote,
            reference: $this->reference($quote),
            date: $quote->created_at->setTimezone($tz)->settings(['locale' => $l])->isoFormat('L'),
            issuer: $quote->issuer,
            logoUrl: $this->branding->current()->logoUrl,
            customerName: $quote->customer_name,
            customerTaxId: $quote->customer_tax_id,
            customerAddress: $quote->customer_address,
            customerEmail: $quote->customer_email,
            beneficiary: $quote->beneficiary,
            lines: Invoices::written($quote->lines, $quote->currency, $l),
            total: Invoices::amount($quote->total_minor, $quote->currency, $l),
            words: $quote->words,
            paymentNote: null,
            cancels: null,
            reason: null,
            cancelledBy: null,
            link: $this->link($quote),
            locale: $l,
            validity: Translate::text('sales::sales.quote.'.($quote->prices_held ? 'validity_held' : 'validity'), ['date' => $quote->valid_until->settings(['locale' => $l])->isoFormat('L')], $l),
            soldAs: $sale !== null ? Translate::text('sales::sales.quote.sold_as', [
                'date' => $sale->created_at->setTimezone($tz)->settings(['locale' => $l])->isoFormat('L'),
                'reference' => $sale->reference($this->codes->code($sale->branch_id)),
            ], $l) : null,
            expired: $expired,
        );
    }

    /** L'aperçu, avant de le faire : le numéro à venir et la date de validité. */
    public function preview(QuoteContent $content, InvoiceCustomer $customer, int $branchId): InvoicePaper
    {
        $l = $content->locale;
        $now = CarbonImmutable::now($this->clock->timezone($branchId));

        return new InvoicePaper(
            kind: InvoiceKind::Quote,
            reference: mb_strtoupper($this->codes->code($branchId)).'-'.InvoiceKind::Quote->letter().'-'.$now->year.'-…',
            date: $now->settings(['locale' => $l])->isoFormat('L'),
            issuer: $content->issuer,
            logoUrl: $this->branding->current()->logoUrl,
            customerName: $customer->name,
            customerTaxId: $customer->taxId,
            customerAddress: $customer->address,
            customerEmail: $customer->email,
            beneficiary: $content->beneficiary,
            lines: Invoices::written($content->lines, $content->currency, $l),
            total: Invoices::amount($content->totalMinor, $content->currency, $l),
            words: $content->words,
            paymentNote: null,
            cancels: null,
            reason: null,
            cancelledBy: null,
            link: '',
            locale: $l,
            preview: true,
            validity: Translate::text('sales::sales.quote.'.($this->rules->holdsPrices($branchId) ? 'validity_held' : 'validity'), ['date' => $now->startOfDay()->addDays($this->rules->days($branchId))->settings(['locale' => $l])->isoFormat('L')], $l),
        );
    }

    /** Le lien du pro-forma en ligne : signé, il s'ouvre sans compte (comptabilité de l'entreprise). */
    public function link(SaleQuote $quote): string
    {
        return URL::signedRoute('sales.quote.public', ['quote' => $quote->public_id]);
    }

    /**
     * Les pro-formas de la salle, les plus récents d'abord : en cours, vendus, expirés.
     *
     * @return list<array{quote: SaleQuote, reference: string, state: string, sale: ?Sale, saleRef: string}>
     */
    public function recent(int $branchId, string $filter, int $limit = 50): array
    {
        $today = $this->clock->today($branchId);
        $query = SaleQuote::query()->where('branch_id', $branchId)->with('sale')->orderByDesc('id');
        match ($filter) {
            'open' => $query->whereDoesntHave('sale')->where('valid_until', '>=', $today),
            'sold' => $query->whereHas('sale'),
            'expired' => $query->whereDoesntHave('sale')->where('valid_until', '<', $today),
            default => null,
        };
        $code = $this->codes->code($branchId);

        return array_values($query->limit($limit)->get()->map(fn (SaleQuote $quote): array => [
            'quote' => $quote,
            'reference' => $quote->reference($code),
            'state' => match (true) {
                $quote->sale !== null => 'sold',
                $quote->expiredOn($today) => 'expired',
                default => 'open',
            },
            'sale' => $quote->sale,
            'saleRef' => $quote->sale !== null ? $quote->sale->reference($code) : '',
        ])->all());
    }

    /**
     * Combien de pro-formas en cours, vendus, expirés (onglets de la liste).
     *
     * @return array{open: int, sold: int, expired: int}
     */
    public function counts(int $branchId): array
    {
        $today = $this->clock->today($branchId);
        $base = fn () => SaleQuote::query()->where('branch_id', $branchId);

        return [
            'open' => $base()->whereDoesntHave('sale')->where('valid_until', '>=', $today)->count(),
            'sold' => $base()->whereHas('sale')->count(),
            'expired' => $base()->whereDoesntHave('sale')->where('valid_until', '<', $today)->count(),
        ];
    }
}
