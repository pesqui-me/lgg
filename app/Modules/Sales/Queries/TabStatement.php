<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Data\Receipt;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Models\SaleRefund;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Models\SaleTabPayment;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * Ce que montre une ardoise : ses lignes (ce que le client a pris, ce qui a été retiré et
 * pourquoi), ses règlements, et le relevé à imprimer, à ouvrir en ligne ou à envoyer.
 */
final readonly class TabStatement
{
    public function __construct(
        private SaleReturns $returns,
        private BranchClock $clock,
        private BranchCodes $codes,
        private ReceiptSettings $receipts,
        private Clients $clients,
        private StaffDirectory $staff,
        private Settings $settings,
    ) {}

    /** La langue du relevé envoyé au client : celle de la salle. */
    public function clientLocale(SaleTab $tab): string
    {
        return (string) $this->settings->get('organization.locale', $tab->branch_id);
    }

    /** Le lien du relevé en ligne : signé, il s'ouvre sans compte et ne se devine pas. */
    public function link(SaleTab $tab): string
    {
        return URL::signedRoute('tabs.public', ['tab' => $tab->public_id]);
    }

    /**
     * Les lignes de l'ardoise, des plus anciennes aux plus récentes : ce qui reste dû par ligne, ce
     * qui a été retiré (avec le motif), et si l'accueil peut encore la retirer (rien n'est réglé dessus).
     *
     * @return list<array{id: int, sale: string, reference: string, at: CarbonImmutable, when: string, label: string, amount: Money, removed: bool, why: string, removable: bool}>
     */
    public function rows(SaleTab $tab, string $locale): array
    {
        $tz = $this->clock->timezone($tab->branch_id);
        $code = $this->codes->code($tab->branch_id);
        $rows = [];
        foreach ($tab->sales as $sale) {
            $lines = $this->returns->lines($sale);
            $why = $this->removals($sale, $locale);
            $balance = $sale->balance()->amountMinor;
            foreach ($sale->lines as $line) {
                $r = $lines[$line->id] ?? null;
                if ($r === null) {
                    continue;
                }
                $left = $r->left();
                $value = max(0, $r->netMinor - $r->returnedMinor);
                $label = ($left > 1 ? $left.' × ' : '').$line->label;
                if ($left === 0) {
                    $label = ($r->quantity > 1 ? $r->quantity.' × ' : '').$line->label;
                }
                $rows[] = [
                    'id' => $line->id,
                    'sale' => $sale->public_id,
                    'reference' => $sale->reference($code),
                    'at' => $sale->created_at,
                    'when' => $this->when($sale->created_at, $tz, $locale),
                    'label' => $label,
                    'amount' => Money::of($left === 0 ? $r->netMinor : $value, $sale->currency),
                    'removed' => $left === 0,
                    'why' => $why[$line->id] ?? '',
                    'removable' => $left > 0 && $value <= $balance,
                ];
            }
        }

        return $rows;
    }

    /**
     * Les règlements, du plus récent au plus ancien : quand, comment, combien, par qui.
     *
     * @return list<array{when: string, method: string, amount: Money, by: string}>
     */
    public function payments(SaleTab $tab, string $locale): array
    {
        $tz = $this->clock->timezone($tab->branch_id);
        $payments = $tab->relationLoaded('payments') ? $tab->payments : $tab->payments()->get();
        $names = $this->staff->names(array_values(array_unique(array_filter($payments->pluck('created_by')->all(), 'is_int'))));
        $out = [];
        foreach ($payments->sortByDesc('id') as $payment) {
            /** @var SaleTabPayment $payment */
            $out[] = [
                'when' => $this->when($payment->created_at, $tz, $locale),
                'method' => $payment->method->label().($payment->reference !== null ? ' ('.$payment->reference.')' : ''),
                'amount' => $payment->amount(),
                'by' => $payment->created_by !== null ? ReceiptSheet::short($names[$payment->created_by] ?? '') : '',
            ];
        }

        return $out;
    }

    /** Le premier jour de l'ardoise, dans la langue et le fuseau de la salle (« lun. 7 déc. »). */
    public function opened(SaleTab $tab, string $locale): string
    {
        return $tab->created_at->setTimezone($this->clock->timezone($tab->branch_id))->settings(['locale' => $locale])->isoFormat('ddd D MMM');
    }

    /** Jours pleins depuis l'ouverture, au calendrier de la salle. */
    public function age(SaleTab $tab, ?CarbonImmutable $now = null): int
    {
        $tz = $this->clock->timezone($tab->branch_id);
        $today = ($now ?? CarbonImmutable::now())->setTimezone($tz)->startOfDay();

        return (int) $tab->created_at->setTimezone($tz)->startOfDay()->diffInDays($today);
    }

    /** Le relevé de l'ardoise, au format du reçu de la salle. */
    public function receipt(SaleTab $tab, string $locale): Receipt
    {
        $tz = $this->clock->timezone($tab->branch_id);
        $client = $this->clients->findById($tab->person_id);
        $currency = $tab->currency;
        $lines = [];
        $taken = 0;
        $adjustments = [];
        $payments = [];
        $tabPayments = $tab->relationLoaded('payments') ? $tab->payments : $tab->payments()->get();
        foreach ($tab->sales as $sale) {
            $returnable = $this->returns->lines($sale);
            foreach ($sale->lines as $line) {
                $r = $returnable[$line->id] ?? null;
                if ($r === null || $r->left() === 0) {
                    continue;
                }
                $value = max(0, $r->netMinor - $r->returnedMinor);
                $taken += $value;
                $sub = [$sale->created_at->setTimezone($tz)->settings(['locale' => $locale])->isoFormat('L')];
                if ($r->left() > 1) {
                    $sub[] = Translate::text('sales::sales.show.qty_unit', ['qty' => $r->left(), 'price' => $line->unitPrice($currency)->format($locale)], $locale);
                }
                if ($r->returned > 0) {
                    $sub[] = Translate::text('sales::sales.tab.paper_removed', ['count' => $r->returned, 'qty' => $r->quantity], $locale);
                }
                $lines[] = ['label' => $line->label, 'amount' => Money::of($value, $currency)->format($locale), 'sub' => $sub];
            }
            foreach ($sale->refunds as $refund) {
                /** @var SaleRefund $refund */
                if ($refund->lines->isEmpty() && $refund->value_minor > 0) {
                    $adjustments[] = ['label' => Translate::text('sales::sales.tab.paper_written_off', [], $locale), 'amount' => '−'.$refund->value()->format($locale), 'sub' => ''];
                }
            }
            // Ce qui n'est pas passé par un règlement d'ardoise : un remboursement fait depuis la vente.
            foreach ($sale->payments as $payment) {
                /** @var SalePayment $payment */
                if ($payment->tab_payment_id !== null) {
                    continue;
                }
                $payments[] = $payment->amount_minor < 0
                    ? ['label' => Translate::text('sales::sales.show.refund_line', [], $locale), 'amount' => '−'.Money::of(-$payment->amount_minor, $currency)->format($locale)]
                    : ['label' => $payment->method->label(), 'amount' => $payment->amount()->format($locale)];
            }
        }
        foreach ($tabPayments as $payment) {
            /** @var SaleTabPayment $payment */
            $payments[] = [
                'label' => $payment->created_at->setTimezone($tz)->settings(['locale' => $locale])->isoFormat('L').' · '.$payment->method->label().($payment->reference !== null ? ' ('.$payment->reference.')' : ''),
                'amount' => $payment->amount()->format($locale),
            ];
        }
        $due = $tab->due();
        $layout = $this->receipts->for($tab->branch_id, $locale);

        return new Receipt(
            layout: $layout,
            saleId: '',
            reference: $client->code ?? '',
            when: CarbonImmutable::now()->setTimezone($tz)->settings(['locale' => $locale])->isoFormat('L HH:mm'),
            cashier: '',
            client: $client !== null ? $client->name : '',
            clientEmail: $client?->email,
            lines: $lines,
            adjustments: $adjustments,
            total: Money::of($taken, $currency)->format($locale),
            payments: $payments,
            rest: $due->isPositive() ? $due->format($locale) : '',
            words: null,
            refunded: false,
            cancelled: false,
            prints: 0,
            link: $this->link($tab),
            approver: '',
            locale: $locale,
            title: Translate::text('sales::sales.tab.paper_title', [], $locale),
            totalLabel: Translate::text('sales::sales.tab.paper_taken', [], $locale),
            stamp: $due->isPositive() ? null : Translate::text('sales::sales.tab.paper_settled', [], $locale),
            intro: Translate::text('sales::sales.tab.online_intro', ['brand' => $layout->name], $locale),
            scan: Translate::text('sales::sales.tab.paper_scan', [], $locale),
        );
    }

    /** Le message WhatsApp déjà écrit, vers le numéro du client s'il en a un. */
    public function whatsApp(SaleTab $tab, string $locale): string
    {
        $client = $this->clients->findById($tab->person_id);
        $message = Translate::text('sales::sales.tab.whatsapp_text', [
            'name' => $client !== null ? ($client->firstName !== '' ? $client->firstName : $client->name) : '',
            'amount' => $tab->due()->format($locale),
            'brand' => $this->receipts->for($tab->branch_id, $locale)->name,
            'link' => $this->link($tab),
        ], $locale);

        return $this->clients->whatsApp($tab->person_id, $message) ?? 'https://wa.me/?text='.rawurlencode($message);
    }

    /** « auj. 9 h 20 » aujourd'hui, sinon « lun. 7 déc. ». */
    private function when(CarbonImmutable $at, string $tz, string $locale): string
    {
        $local = $at->setTimezone($tz)->settings(['locale' => $locale]);
        if ($local->isSameDay(CarbonImmutable::now($tz))) {
            return Translate::text('sales::sales.tab.today_at', ['time' => $local->isoFormat('LT')], $locale);
        }

        return $local->isoFormat('ddd D MMM');
    }

    /**
     * Pourquoi chaque ligne a été retirée de l'ardoise.
     *
     * @return array<int, string>
     */
    private function removals(Sale $sale, string $locale): array
    {
        $why = [];
        foreach ($sale->refunds as $refund) {
            foreach ($refund->lines as $back) {
                $why[$back->sale_line_id] = mb_strtolower($refund->reasonText($locale));
            }
        }

        return $why;
    }
}
