<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Models\SaleRefund;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * L'historique d'une vente, dans l'ordre : remise accordée, encaissement, paiements suivants,
 * reçu imprimé ou envoyé, annulation, remboursements, factures et avoirs. Tout se lit dans des tables en ajout seul.
 */
final readonly class SaleHistory
{
    /** Les encaissements faits avec la vente (même requête) ; au-delà, ce sont des paiements suivants. */
    private const int SAME_SALE_SECONDS = 60;

    public function __construct(private StaffDirectory $staff, private BranchCodes $codes) {}

    /**
     * @return list<array{time: string, text: string, icon: string, tone: string}>
     */
    public function for(Sale $sale, string $timezone, string $locale, ?string $email = null): array
    {
        $sale->loadMissing(['lines', 'payments', 'planChange', 'prints', 'refunds.lines', 'invoices']);
        $ids = [$sale->created_by, $sale->discount_approved_by, $sale->planChange?->approved_by, $sale->refunded_by];
        foreach ($sale->payments as $payment) {
            $ids[] = $payment->created_by;
        }
        foreach ($sale->prints as $print) {
            $ids[] = $print->printed_by;
        }
        foreach ($sale->refunds as $refund) {
            $ids[] = $refund->created_by;
            $ids[] = $refund->approved_by;
        }
        foreach ($sale->invoices as $invoice) {
            $ids[] = $invoice->created_by;
        }
        $names = $this->staff->names(array_values(array_unique(array_filter($ids, fn (?int $id): bool => $id !== null))));
        $someone = __('sales::sales.history.someone', [], $locale);
        $name = fn (?int $id): string => $id !== null && ($names[$id] ?? '') !== '' ? $names[$id] : $someone;
        $money = fn (int $minor): string => Money::of($minor, $sale->currency)->format($locale);
        $t = fn (string $key, array $replace = []): string => __('sales::sales.history.'.$key, $replace, $locale);

        $events = [];
        $add = function (CarbonImmutable $at, string $text, string $icon, string $tone = 'neutral') use (&$events): void {
            $events[] = ['at' => $at, 'text' => $text, 'icon' => $icon, 'tone' => $tone];
        };

        if ($sale->discount_minor > 0 && $sale->discount_approved_by !== null && $sale->discount_approved_by !== $sale->created_by) {
            $base = (int) $sale->lines->reject(fn ($l): bool => $l->isRegistrationFee())->sum('total_minor');
            $pct = $base > 0 ? intdiv($sale->discount_minor * 200 + $base, $base * 2) : 0;
            $add($sale->created_at, $t('discount_granted', ['pct' => $pct, 'name' => $name($sale->discount_approved_by)]), 'key-round');
        }
        if ($sale->planChange?->approved_by !== null) {
            $add($sale->created_at, $t('change_confirmed', ['name' => $name($sale->planChange->approved_by)]), 'key-round');
        }

        // L'encaissement : ce qui est entré avec la vente, moyen par moyen, et la monnaie rendue.
        $first = $sale->payments->filter(fn (SalePayment $p): bool => $p->amount_minor > 0 && $p->sale_refund_id === null
            && abs($p->created_at->diffInSeconds($sale->created_at)) <= self::SAME_SALE_SECONDS);
        $parts = [];
        $lastCash = $first->filter(fn (SalePayment $p): bool => $p->method === PaymentMethod::Cash)->keys()->last();
        foreach ($first as $i => $p) {
            $parts[] = $t('paid_by', ['amount' => $money($p->amount_minor + ($i === $lastCash ? $sale->change_minor : 0)), 'method' => self::by($p->method, $locale)]);
        }
        $seller = $name($sale->created_by);
        $sold = match (true) {
            $sale->tab_id !== null => $t('on_tab', ['name' => $seller]),
            $parts === [] && $sale->total_minor === 0 => $t('given', ['name' => $seller]),
            $parts === [] => $t('recorded', ['name' => $seller]),
            $sale->change_minor > 0 => $t('collected_change', ['name' => $seller, 'parts' => implode(', ', $parts), 'change' => $money($sale->change_minor)]),
            default => $t('collected', ['name' => $seller, 'parts' => implode(', ', $parts)]),
        };
        $add($sale->created_at, $sale->created_by === null ? $t('online', ['parts' => implode(', ', $parts)]) : $sold, $sale->tab_id !== null ? 'notebook-pen' : 'shopping-bag', 'success');

        foreach ($sale->payments as $i => $p) {
            if ($p->amount_minor > 0 && ($sale->tab_id !== null || ! $first->has($i))) {
                $add($p->created_at, $t($p->tab_payment_id !== null ? 'tab_payment' : 'payment', ['amount' => $money($p->amount_minor), 'method' => self::by($p->method, $locale), 'name' => $name($p->created_by)]), 'wallet');
            }
        }

        foreach ($sale->prints as $print) {
            $add($print->created_at, $t($print->duplicate ? 'printed_copy' : 'printed', ['name' => $name($print->printed_by)]), 'printer');
        }
        if ($sale->receipt_emailed_at !== null) {
            $add($sale->receipt_emailed_at, $email !== null ? $t('mailed_to', ['email' => $email]) : $t('mailed'), 'mail');
        }

        $labels = [];
        foreach ($sale->lines as $line) {
            $labels[$line->id] = ['label' => $line->label, 'product' => $line->isProduct()];
        }
        foreach ($sale->refunds as $refund) {
            $add($refund->created_at, $this->refundText($refund, $labels, $name, $money, $t, $locale), $refund->isCancel() || $refund->isTabRemoval() ? 'x' : 'undo-2', 'danger');
        }
        if ($sale->refunded_at !== null && $sale->refunds->isEmpty()) {
            $add($sale->refunded_at, $t('refunded_whole', ['name' => $name($sale->refunded_by), 'reason' => (string) $sale->refund_reason]), 'undo-2', 'danger');
        }

        // Factures et avoirs : émis, envoyés à la comptabilité, annulés.
        $code = $this->codes->code($sale->branch_id);
        foreach ($sale->invoices as $invoice) {
            if ($invoice->isCredit()) {
                $cancelled = $sale->invoices->firstWhere('id', $invoice->cancels_id);
                $add($invoice->created_at, $t('invoice_cancelled', [
                    'credit' => $invoice->reference($code),
                    'invoice' => $cancelled !== null ? $cancelled->reference($code) : '',
                    'name' => $name($invoice->created_by),
                    'reason' => (string) $invoice->reason,
                ]), 'file-x', 'danger');

                continue;
            }
            $add($invoice->created_at, $t($invoice->customer_email !== null ? 'invoice_sent' : 'invoice_issued', [
                'reference' => $invoice->reference($code),
                'customer' => $invoice->customer_name,
                'name' => $name($invoice->created_by),
                'email' => (string) $invoice->customer_email,
            ]), 'file-text');
        }

        usort($events, fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        $day = $sale->created_at->setTimezone($timezone)->toDateString();

        return array_map(function (array $e) use ($timezone, $locale, $day): array {
            $at = $e['at']->setTimezone($timezone)->settings(['locale' => $locale]);

            return [
                'time' => $at->toDateString() === $day ? $at->isoFormat('LT') : $at->isoFormat('D MMM LT'),
                'text' => $e['text'],
                'icon' => $e['icon'],
                'tone' => $e['tone'],
            ];
        }, $events);
    }

    /** « en espèces », « par mobile money »… */
    public static function by(PaymentMethod $method, ?string $locale = null): string
    {
        return __('sales::sales.methods_by.'.$method->value, [], $locale);
    }

    /**
     * « Remboursé 1 360 F en espèces par Rachid Tossou : 2 × Eau minérale (remis en stock). Motif : … »
     *
     * @param  array<int, array{label: string, product: bool}>  $labels
     * @param  callable(?int): string  $name
     * @param  callable(int): string  $money
     * @param  callable(string, array<string, int|string>=): string  $t
     */
    private function refundText(SaleRefund $refund, array $labels, callable $name, callable $money, callable $t, string $locale): string
    {
        $what = [];
        foreach ($refund->lines as $line) {
            $sold = $labels[$line->sale_line_id] ?? ['label' => '', 'product' => false];
            $label = ($line->quantity > 1 ? $line->quantity.' × ' : '').$sold['label'];
            $what[] = $refund->isCancel() || ! $sold['product'] ? $label
                : $t($line->restocked ? 'restocked' : 'damaged', ['label' => $label]);
        }
        $by = $name($refund->created_by);
        $how = $refund->method !== null ? self::by($refund->method, $locale) : $t('as_paid');
        $text = match (true) {
            $refund->isTabRemoval() && $refund->lines->isEmpty() => $t('tab_written_off', ['name' => $by, 'amount' => $money($refund->value_minor)]),
            $refund->isTabRemoval() => $t('tab_removed', ['name' => $by, 'what' => implode(', ', $what)]),
            $refund->isCancel() && $refund->amount_minor > 0 => $t('cancelled', ['name' => $by, 'amount' => $money($refund->amount_minor), 'method' => $how]),
            $refund->isCancel() => $t('cancelled_free', ['name' => $by]),
            $refund->amount_minor > 0 => $t('refunded', ['name' => $by, 'amount' => $money($refund->amount_minor), 'method' => $how, 'what' => implode(', ', $what)]),
            default => $t('returned', ['name' => $by, 'what' => implode(', ', $what)]),
        };
        $text .= ' '.$t('reason', ['reason' => $refund->reasonText($locale)]);
        if ($refund->approved_by !== null) {
            $text .= ' '.$t('approved', ['name' => $name($refund->approved_by)]);
        }
        if ($refund->reference !== null) {
            $text .= ' '.$t('reference', ['reference' => $refund->reference]);
        }

        return $text;
    }
}
