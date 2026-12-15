<?php

declare(strict_types=1);

namespace App\Modules\Sales\Journal;

use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Models\SaleTabPayment;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\SaleHistory;
use App\Support\Branches\BranchContext;
use App\Support\Clients\JournalEntry;
use App\Support\Clients\JournalSource;
use App\Support\I18n\Translate;
use App\Support\Money\Money;

/**
 * Les ventes du client dans le journal de la fiche : chaque vente, et chaque annulation ou
 * remboursement à sa date.
 */
final readonly class SalesJournal implements JournalSource
{
    public function __construct(
        private BranchCodes $codes,
        private BranchContext $context,
    ) {}

    public function entries(int $personId, int $limit): array
    {
        $locale = app()->getLocale();
        $current = $this->context->id();
        $entries = [];

        $sales = Sale::query()->withoutGlobalScope('branch')->with(['lines', 'refunds' => fn ($q) => $q->withoutGlobalScope('branch')->with('lines')])
            ->where('person_id', $personId)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limit)
            ->get();
        foreach ($sales as $sale) {
            $reference = $sale->reference($this->codes->code($sale->branch_id));
            $url = $current === null || $current === $sale->branch_id ? route('sales.show', $sale->public_id) : null;
            $what = $sale->lines->pluck('label')->filter()->implode(', ');
            $entries[] = new JournalEntry(
                $sale->created_at, 'sales', $sale->tab_id !== null ? 'notebook-pen' : 'shopping-bag',
                Translate::text($sale->tab_id !== null ? 'sales::sales.journal.on_tab' : 'sales::sales.journal.sold', ['total' => $sale->total()->format($locale), 'reference' => $reference]),
                $sale->created_by, $url, $what !== '' ? $what : null,
            );
            // Chaque retour à sa date : annulation, remboursement (en partie ou du reste).
            $labels = $sale->lines->pluck('label', 'id');
            foreach ($sale->refunds as $refund) {
                $what = $refund->lines->map(fn ($l): string => ($l->quantity > 1 ? $l->quantity.' × ' : '').$labels->get($l->sale_line_id, ''))->implode(', ');
                $key = match (true) {
                    $refund->isTabRemoval() && $refund->lines->isEmpty() => 'tab_written_off',
                    $refund->isTabRemoval() => 'tab_removed',
                    $refund->isCancel() => 'cancelled',
                    default => 'refunded_amount',
                };
                $entries[] = new JournalEntry(
                    $refund->created_at, 'sales', $refund->isCancel() || $refund->isTabRemoval() ? 'x' : 'undo-2',
                    Translate::text('sales::sales.journal.'.$key, ['reference' => $reference, 'amount' => $key === 'tab_written_off' ? Money::of($refund->value_minor, $refund->currency)->format($locale) : $refund->amount()->format($locale)]),
                    $refund->created_by, $url, trim($what.' · '.$refund->reasonText(), ' ·'),
                );
            }
            // Remboursement d'avant le détail par ligne : seule la date est connue.
            if ($sale->refunded_at !== null && $sale->refunds->isEmpty()) {
                $entries[] = new JournalEntry(
                    $sale->refunded_at, 'sales', 'receipt',
                    Translate::text('sales::sales.journal.refunded', ['reference' => $reference]),
                    $sale->refunded_by, $url, $sale->refund_reason,
                );
            }
        }

        // Chaque règlement d'ardoise, une fois (il peut couvrir plusieurs ventes).
        $tabPayments = SaleTabPayment::query()->withoutGlobalScope('branch')
            ->with(['tab' => fn ($q) => $q->withoutGlobalScope('branch')])
            ->whereIn('tab_id', SaleTab::query()->withoutGlobalScope('branch')->where('person_id', $personId)->select('id'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limit)
            ->get();
        foreach ($tabPayments as $payment) {
            $tab = $payment->tab;
            $url = $current === null || $current === $tab->branch_id ? route('tabs.index', ['ardoise' => $tab->public_id]) : null;
            $entries[] = new JournalEntry(
                $payment->created_at, 'sales', 'wallet',
                Translate::text('sales::sales.journal.tab_paid', ['amount' => $payment->amount()->format($locale), 'method' => SaleHistory::by($payment->method)]),
                $payment->created_by, $url, $payment->reference,
            );
        }

        return $entries;
    }
}
