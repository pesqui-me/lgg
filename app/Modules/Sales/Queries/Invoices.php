<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Organization\Contracts\Branding;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Data\InvoiceContent;
use App\Modules\Sales\Data\InvoiceCustomer;
use App\Modules\Sales\Data\InvoicePaper;
use App\Modules\Sales\Enums\InvoiceKind;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Presenters\AmountInWords;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * Les factures tirées d'une vente et leurs avoirs : ce que la facture recopie de la vente, la
 * facture en cours, les entreprises déjà facturées pour ce client, le papier à montrer.
 */
final readonly class Invoices
{
    /** Au plus quatre entreprises proposées : celles du client, puis sa convention. */
    public const int SUGGESTIONS = 4;

    public function __construct(
        private ReceiptSettings $settings,
        private BranchCodes $codes,
        private BranchClock $clock,
        private Clients $clients,
        private Settings $organization,
        private Branding $branding,
    ) {}

    /** La langue de la facture : celle de la salle (comme le reçu envoyé au client). */
    public function locale(Sale $sale): string
    {
        return $this->localeOf($sale->branch_id);
    }

    /** La langue des pièces de la salle (facture, avoir, pro-forma). */
    public function localeOf(int $branchId): string
    {
        return (string) $this->organization->get('organization.locale', $branchId);
    }

    /** Ce qui reste à facturer : le total, moins ce qui a été rendu. */
    public function net(Sale $sale): int
    {
        return $sale->total_minor - $sale->returned()->amountMinor;
    }

    /** La facture en cours de la vente : la dernière émise, si aucun avoir ne l'a annulée. */
    public function active(Sale $sale): ?SaleInvoice
    {
        $invoices = $sale->relationLoaded('invoices') ? $sale->invoices : $sale->invoices()->get();
        $cancelled = $invoices->where('kind', InvoiceKind::Credit)->pluck('cancels_id')->filter()->all();

        return $invoices->where('kind', InvoiceKind::Invoice)->reject(fn (SaleInvoice $i): bool => in_array($i->id, $cancelled, true))->last();
    }

    /** La vente a changé depuis la facture (un retour) : il faut un avoir puis une nouvelle facture. */
    public function outdated(Sale $sale, SaleInvoice $invoice): bool
    {
        return $invoice->total_minor !== $this->net($sale);
    }

    /**
     * Les entreprises à proposer : celles déjà facturées pour ce client (la plus récente d'abord),
     * puis sa convention, reprise d'une facture faite à un autre membre s'il y en a une.
     *
     * @return list<array{customer: InvoiceCustomer, from: string}>
     */
    public function suggestions(Sale $sale): array
    {
        return $this->suggestionsFor($sale->person_id);
    }

    /**
     * Les entreprises à proposer pour ce client (facture ou pro-forma).
     *
     * @return list<array{customer: InvoiceCustomer, from: string}>
     */
    public function suggestionsFor(?int $personId): array
    {
        if ($personId === null) {
            return [];
        }
        $out = [];
        $past = SaleInvoice::query()
            ->where('kind', InvoiceKind::Invoice->value)
            ->whereIn('sale_id', Sale::query()->where('person_id', $personId)->select('id'))
            ->orderByDesc('id')->limit(20)->get();
        foreach ($past as $invoice) {
            $key = mb_strtolower($invoice->customer_name);
            if (! isset($out[$key])) {
                $out[$key] = ['customer' => self::customerOf($invoice), 'from' => 'past'];
            }
        }
        $convention = $this->clients->findById($personId)?->convention;
        if ($convention !== null && ! isset($out[mb_strtolower($convention->name)])) {
            $known = SaleInvoice::query()->where('kind', InvoiceKind::Invoice->value)
                ->where('customer_name', $convention->name)->orderByDesc('id')->first();
            $out[mb_strtolower($convention->name)] = [
                'customer' => $known !== null ? self::customerOf($known) : new InvoiceCustomer($convention->name),
                'from' => 'convention',
            ];
        }

        return array_slice(array_values($out), 0, self::SUGGESTIONS);
    }

    /** Ce que la facture recopie de la vente, dans la langue de la facture. */
    public function content(Sale $sale, string $locale): InvoiceContent
    {
        $sale->loadMissing(['lines', 'payments', 'planChange', 'refunds.lines']);
        $currency = $sale->currency;
        $t = fn (string $key, array $replace = []): string => Translate::text('sales::sales.'.$key, $replace, $locale);
        $money = fn (int $minor): string => Money::of($minor, $currency)->format($locale);

        $lines = [];
        $labels = [];
        foreach ($sale->lines as $line) {
            $labels[$line->id] = $line->label;
            // Les frais d'inscription offerts ou non comptés : rien à facturer.
            if ($line->isRegistrationFee() && $line->total_minor === 0) {
                continue;
            }
            $detail = [];
            if ($line->quantity > 1) {
                $detail[] = $t('show.qty_unit', ['qty' => $line->quantity, 'price' => $money($line->unit_price_minor)]);
            }
            if ($line->starts_on !== null) {
                $detail[] = $t('show.starts', ['date' => $line->starts_on->settings(['locale' => $locale])->isoFormat('L')]);
            }
            $lines[] = ['label' => $line->label, 'detail' => $detail, 'amount_minor' => $line->total_minor];
        }

        if ($sale->discount_minor > 0) {
            $base = (int) $sale->lines->reject(fn ($l): bool => $l->isRegistrationFee())->sum('total_minor');
            $pct = $base > 0 ? intdiv($sale->discount_minor * 200 + $base, $base * 2) : 0;
            $lines[] = [
                'label' => $pct > 0 ? $t('invoice.discount_pct', ['pct' => $pct]) : $t('receipt.discount'),
                'detail' => [],
                'amount_minor' => -$sale->discount_minor,
            ];
        }
        if ($sale->planChange !== null) {
            $change = $sale->planChange;
            $lines[] = [
                'label' => trans_choice('sales::sales.desk.change.ticket_line', $change->credit_days, ['count' => $change->credit_days, 'old' => $change->offer_name], $locale),
                'detail' => [],
                'amount_minor' => -$change->credit_minor,
            ];
        }

        // Ce que le client a rendu (remboursement, retrait de l'ardoise) n'est plus facturé.
        $returned = 0;
        $what = [];
        foreach ($sale->refunds as $refund) {
            $returned += $refund->value_minor;
            foreach ($refund->lines as $back) {
                $label = $labels[$back->sale_line_id] ?? '';
                $what[] = ($back->quantity > 1 ? $back->quantity.' × ' : '').$label;
            }
        }
        if ($returned > 0) {
            $lines[] = ['label' => $t('invoice.returned'), 'detail' => $what === [] ? [] : [implode(', ', $what)], 'amount_minor' => -$returned];
        }

        $total = $sale->total_minor - $returned;

        return new InvoiceContent(
            lines: $lines,
            totalMinor: $total,
            currency: $currency,
            words: AmountInWords::sentence(Money::of($total, $currency), $locale, 'sales::sales.invoice.words'),
            paymentNote: $this->paymentNote($sale, $total, $locale),
            issuer: $this->issuer($sale->branch_id, $locale),
            beneficiary: $this->beneficiary($sale),
            locale: $locale,
        );
    }

    /**
     * L'en-tête de la salle, tel qu'il s'imprime sur le reçu (réglages de la caisse).
     *
     * @return array{name: string, place: string, phone: string, tax_id: string, footer: string}
     */
    public function issuer(int $branchId, string $locale): array
    {
        $layout = $this->settings->for($branchId, $locale);

        return ['name' => $layout->name, 'place' => $layout->place, 'phone' => $layout->phone, 'tax_id' => $layout->taxId, 'footer' => $layout->footer];
    }

    /** Le papier d'une facture ou d'un avoir émis. */
    public function paper(SaleInvoice $invoice): InvoicePaper
    {
        $invoice->loadMissing(['cancels', 'credit']);
        $code = $this->codes->code($invoice->branch_id);
        $tz = $this->clock->timezone($invoice->branch_id);
        $l = $invoice->locale;
        $day = fn (CarbonImmutable $at): string => $at->setTimezone($tz)->settings(['locale' => $l])->isoFormat('L');

        return new InvoicePaper(
            kind: $invoice->kind,
            reference: $invoice->reference($code),
            date: $day($invoice->created_at),
            issuer: $invoice->issuer,
            logoUrl: $this->branding->current()->logoUrl,
            customerName: $invoice->customer_name,
            customerTaxId: $invoice->customer_tax_id,
            customerAddress: $invoice->customer_address,
            customerEmail: $invoice->customer_email,
            beneficiary: $invoice->beneficiary,
            lines: self::written($invoice->lines, $invoice->currency, $l),
            total: self::amount($invoice->total_minor, $invoice->currency, $l),
            words: $invoice->words,
            paymentNote: $invoice->payment_note,
            cancels: $invoice->cancels !== null ? Translate::text('sales::sales.invoice.cancels', ['reference' => $invoice->cancels->reference($code), 'date' => $day($invoice->cancels->created_at)], $l) : null,
            reason: $invoice->reason,
            cancelledBy: $invoice->credit !== null ? Translate::text('sales::sales.invoice.cancelled_by', ['reference' => $invoice->credit->reference($code), 'date' => $day($invoice->credit->created_at)], $l) : null,
            link: $this->link($invoice),
            locale: $l,
            emecef: $this->emecef($invoice),
        );
    }

    /**
     * Les éléments de sécurité d'une facture normalisée, à imprimer dessus.
     *
     * @return array{code: string, nim: string, counters: string, at: string, qr: string}|null
     */
    private function emecef(SaleInvoice $invoice): ?array
    {
        $done = app(Emecef::class)->confirmed($invoice);
        if ($done === null || $done->code === null) {
            return null;
        }

        return ['code' => $done->code, 'nim' => (string) $done->nim, 'counters' => (string) $done->counters, 'at' => (string) $done->certified_at, 'qr' => (string) $done->qr_code];
    }

    /** L'aperçu, avant d'émettre : ce que la facture sera, avec le numéro à venir. */
    public function preview(Sale $sale, InvoiceCustomer $customer): InvoicePaper
    {
        $locale = $this->locale($sale);
        $content = $this->content($sale, $locale);
        $now = CarbonImmutable::now($this->clock->timezone($sale->branch_id));

        return new InvoicePaper(
            kind: InvoiceKind::Invoice,
            reference: mb_strtoupper($this->codes->code($sale->branch_id)).'-'.InvoiceKind::Invoice->letter().'-'.$now->year.'-…',
            date: $now->settings(['locale' => $locale])->isoFormat('L'),
            issuer: $content->issuer,
            logoUrl: $this->branding->current()->logoUrl,
            customerName: $customer->name,
            customerTaxId: $customer->taxId,
            customerAddress: $customer->address,
            customerEmail: $customer->email,
            beneficiary: $content->beneficiary,
            lines: self::written($content->lines, $content->currency, $locale),
            total: self::amount($content->totalMinor, $content->currency, $locale),
            words: $content->words,
            paymentNote: $content->paymentNote,
            cancels: null,
            reason: null,
            cancelledBy: null,
            link: '',
            locale: $locale,
            preview: true,
        );
    }

    /** Le lien de la facture en ligne : signé, il s'ouvre sans compte (comptabilité de l'entreprise). */
    public function link(SaleInvoice $invoice): string
    {
        return URL::signedRoute('sales.invoice.public', ['invoice' => $invoice->public_id]);
    }

    public function reference(SaleInvoice $invoice): string
    {
        return $invoice->reference($this->codes->code($invoice->branch_id));
    }

    /** « Koffi Mensah (LG000231) » : le client de la salle pour qui l'entreprise paie. */
    private function beneficiary(Sale $sale): ?string
    {
        $client = $sale->person_id !== null ? $this->clients->findById($sale->person_id) : null;

        return $client !== null ? $client->name.' ('.$client->code.')' : null;
    }

    /** « Payée le 15/12/2026 en espèces · reçu CAL-000418. », ou ce qui reste à payer. */
    private function paymentNote(Sale $sale, int $total, string $locale): ?string
    {
        if ($total <= 0) {
            return null;
        }
        $receipt = $sale->reference($this->codes->code($sale->branch_id));
        $paid = $sale->paid()->amountMinor;
        $left = $sale->balance()->amountMinor;
        $in = $sale->payments->filter(fn (SalePayment $p): bool => $p->amount_minor > 0);
        $money = fn (int $minor): string => Money::of($minor, $sale->currency)->format($locale);
        $t = fn (string $key, array $replace): string => Translate::text('sales::sales.invoice.'.$key, $replace, $locale);

        $last = $in->sortBy('created_at')->last();
        if ($left <= 0 && $paid > 0 && $last !== null) {
            $methods = $in->map(fn (SalePayment $p): string => SaleHistory::by($p->method, $locale))->unique()->values()->all();

            return $t('paid_note', [
                'date' => $last->created_at->setTimezone($this->clock->timezone($sale->branch_id))->settings(['locale' => $locale])->isoFormat('L'),
                'methods' => implode(', ', $methods),
                'receipt' => $receipt,
            ]);
        }
        if ($paid > 0) {
            return $t('part_note', ['paid' => $money($paid), 'left' => $money($left), 'receipt' => $receipt]);
        }

        return $t('due_note', ['left' => $money($left), 'receipt' => $receipt]);
    }

    private static function customerOf(SaleInvoice $invoice): InvoiceCustomer
    {
        return new InvoiceCustomer($invoice->customer_name, $invoice->customer_tax_id, $invoice->customer_address, $invoice->customer_email);
    }

    /**
     * @param  list<array{label: string, detail: list<string>, amount_minor: int}>  $lines
     * @return list<array{label: string, detail: list<string>, amount: string}>
     */
    public static function written(array $lines, string $currency, string $locale): array
    {
        return array_map(fn (array $line): array => [
            'label' => $line['label'],
            'detail' => $line['detail'],
            'amount' => self::amount($line['amount_minor'], $currency, $locale),
        ], $lines);
    }

    /** « 16 235 F », « −2 865 F ». */
    public static function amount(int $minor, string $currency, string $locale): string
    {
        return ($minor < 0 ? '−' : '').Money::of(abs($minor), $currency)->format($locale);
    }
}
