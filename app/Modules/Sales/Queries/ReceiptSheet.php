<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Data\Receipt;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Presenters\AmountInWords;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Support\Facades\URL;

/**
 * Le reçu d'une vente : en-tête de la salle, lignes, paiements (espèces reçues et monnaie rendue),
 * total en lettres et lien en ligne. Le même pour l'imprimante, la page en ligne et l'e-mail.
 */
final readonly class ReceiptSheet
{
    public function __construct(
        private ReceiptSettings $settings,
        private BranchCodes $codes,
        private BranchClock $clock,
        private Clients $clients,
        private StaffDirectory $staff,
        private Settings $organization,
    ) {}

    /** La langue du reçu envoyé au client : celle de la salle. */
    public function clientLocale(Sale $sale): string
    {
        return (string) $this->organization->get('organization.locale', $sale->branch_id);
    }

    /** Le lien du reçu en ligne : signé, il s'ouvre sans compte et ne se devine pas. */
    public function link(Sale $sale): string
    {
        return URL::signedRoute('sales.receipt.public', ['sale' => $sale->public_id]);
    }

    /** Le message WhatsApp déjà écrit, vers le numéro du client s'il en a un (sinon WhatsApp demande à qui). */
    public function whatsApp(Sale $sale, string $locale): string
    {
        $client = $sale->person_id !== null ? $this->clients->findById($sale->person_id) : null;
        $first = $client !== null ? ($client->firstName !== '' ? $client->firstName : $client->name) : '';
        $message = Translate::text($first !== '' ? 'sales::sales.receipt.whatsapp' : 'sales::sales.receipt.whatsapp_anonymous', [
            'name' => $first,
            'reference' => $sale->reference($this->codes->code($sale->branch_id)),
            'total' => $sale->total()->format($locale),
            'link' => $this->link($sale),
            'brand' => $this->settings->for($sale->branch_id, $locale)->name,
        ], $locale);

        return ($sale->person_id !== null ? $this->clients->whatsApp($sale->person_id, $message) : null)
            ?? 'https://wa.me/?text='.rawurlencode($message);
    }

    public function for(Sale $sale, string $locale): Receipt
    {
        $sale->loadMissing(['lines', 'payments', 'planChange', 'prints', 'refunds.lines']);
        $currency = $sale->currency;
        $tz = $this->clock->timezone($sale->branch_id);
        $client = $sale->person_id !== null ? $this->clients->findById($sale->person_id) : null;
        $names = $this->staff->names(array_values(array_filter([$sale->created_by, $sale->planChange?->approved_by])));

        $back = [];
        foreach ($sale->refunds as $refund) {
            foreach ($refund->lines as $returned) {
                $back[$returned->sale_line_id] = ($back[$returned->sale_line_id] ?? 0) + $returned->quantity;
            }
        }
        $cancelled = $sale->refunds->contains(fn ($r): bool => $r->isCancel());

        $lines = [];
        foreach ($sale->lines as $line) {
            $sub = [];
            if ($line->quantity > 1) {
                $sub[] = Translate::text('sales::sales.show.qty_unit', ['qty' => $line->quantity, 'price' => $line->unitPrice($currency)->format($locale)], $locale);
            }
            if ($line->starts_on !== null) {
                $sub[] = Translate::text('sales::sales.show.starts', ['date' => $line->starts_on->settings(['locale' => $locale])->isoFormat('L')], $locale);
            }
            $list = $line->listPrice($currency);
            if ($line->price_label !== null && $list !== null) {
                $sub[] = Translate::text($line->isRegistrationFee() ? 'sales::sales.show.fee_rate' : 'sales::sales.show.rate', ['label' => $line->price_label, 'price' => $list->format($locale)], $locale);
            }
            $given = $back[$line->id] ?? 0;
            if ($given > 0 && ! $cancelled) {
                $sub[] = $given >= $line->quantity
                    ? Translate::text('sales::sales.show.line_refunded', [], $locale)
                    : Translate::text('sales::sales.show.line_refunded_part', ['count' => $given, 'qty' => $line->quantity], $locale);
            }
            $lines[] = [
                'label' => $line->label,
                'amount' => $line->total($currency)->format($locale),
                'sub' => $sub,
            ];
        }

        $adjustments = [];
        if ($sale->discount_minor > 0) {
            $gift = $sale->planChange === null && $sale->total_minor === 0;
            $adjustments[] = [
                'label' => Translate::text($gift ? 'sales::sales.desk.gift_line' : 'sales::sales.receipt.discount', [], $locale),
                'amount' => '−'.$sale->discount()->format($locale),
                'sub' => $gift ? '' : (string) $sale->discount_reason,
            ];
        }
        if ($sale->planChange !== null) {
            $change = $sale->planChange;
            $adjustments[] = [
                'label' => trans_choice('sales::sales.desk.change.ticket_line', $change->credit_days, ['count' => $change->credit_days, 'old' => $change->offer_name], $locale),
                'amount' => '−'.$sale->credit()->format($locale),
                'sub' => '',
            ];
        }

        // Espèces avec monnaie rendue : « Espèces reçues 20 000 F », puis « Rendu −3 765 F ».
        $payments = [];
        $changeLeft = $sale->change_minor;
        $lastCash = $sale->payments->filter(fn ($p): bool => $p->amount_minor > 0 && $p->method === PaymentMethod::Cash)->keys()->last();
        foreach ($sale->payments as $i => $payment) {
            if ($payment->amount_minor < 0) {
                $payments[] = ['label' => Translate::text($cancelled ? 'sales::sales.show.cancel_line' : 'sales::sales.show.refund_line', [], $locale), 'amount' => '−'.Money::of(-$payment->amount_minor, $currency)->format($locale)];

                continue;
            }
            $label = $payment->method->label().($payment->reference !== null && $payment->reference !== '' ? ' ('.$payment->reference.')' : '');
            if ($i === $lastCash && $changeLeft > 0) {
                $payments[] = ['label' => Translate::text('sales::sales.receipt.cash_received', [], $locale), 'amount' => Money::of($payment->amount_minor + $changeLeft, $currency)->format($locale)];
                $payments[] = ['label' => Translate::text('sales::sales.receipt.change_given', [], $locale), 'amount' => '−'.Money::of($changeLeft, $currency)->format($locale)];
                $changeLeft = 0;

                continue;
            }
            $payments[] = ['label' => $label, 'amount' => $payment->amount()->format($locale)];
        }

        return new Receipt(
            layout: $this->settings->for($sale->branch_id, $locale),
            saleId: $sale->public_id,
            reference: $sale->reference($this->codes->code($sale->branch_id)),
            when: $sale->created_at->setTimezone($tz)->settings(['locale' => $locale])->isoFormat('L HH:mm'),
            cashier: $sale->created_by !== null ? self::short($names[$sale->created_by] ?? '') : '',
            client: $client !== null ? $client->name.' · '.$client->code : Translate::text('sales::sales.walk_in.name', [], $locale),
            clientEmail: $client?->email,
            lines: $lines,
            adjustments: $adjustments,
            total: $sale->total()->format($locale),
            payments: $payments,
            rest: $sale->refunded_at !== null ? '' : ($sale->balance()->isPositive() ? $sale->balance()->format($locale) : ''),
            words: AmountInWords::sentence($sale->total(), $locale),
            refunded: $sale->refunded_at !== null,
            cancelled: $cancelled,
            prints: $sale->prints->count(),
            link: $this->link($sale),
            approver: $sale->planChange?->approved_by !== null ? ($names[$sale->planChange->approved_by] ?? '') : '',
            locale: $locale,
        );
    }

    /** « Aïcha Idrissou » → « Aïcha I. » : assez pour savoir qui a encaissé. */
    public static function short(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        if (count($parts) < 2) {
            return trim($name);
        }

        return $parts[0].' '.mb_strtoupper(mb_substr((string) end($parts), 0, 1)).'.';
    }
}
