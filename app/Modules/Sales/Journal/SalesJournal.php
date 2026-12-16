<?php

declare(strict_types=1);

namespace App\Modules\Sales\Journal;

use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\BranchCodes;
use App\Support\Branches\BranchContext;
use App\Support\Clients\JournalEntry;
use App\Support\Clients\JournalSource;
use App\Support\I18n\Translate;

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
                $sale->created_at, 'sales', 'shopping-bag',
                Translate::text('sales::sales.journal.sold', ['total' => $sale->total()->format($locale), 'reference' => $reference]),
                $sale->created_by, $url, $what !== '' ? $what : null,
            );
            // Chaque retour à sa date : annulation, remboursement (en partie ou du reste).
            $labels = $sale->lines->pluck('label', 'id');
            foreach ($sale->refunds as $refund) {
                $what = $refund->lines->map(fn ($l): string => ($l->quantity > 1 ? $l->quantity.' × ' : '').$labels->get($l->sale_line_id, ''))->implode(', ');
                $entries[] = new JournalEntry(
                    $refund->created_at, 'sales', $refund->isCancel() ? 'x' : 'undo-2',
                    Translate::text($refund->isCancel() ? 'sales::sales.journal.cancelled' : 'sales::sales.journal.refunded_amount', ['reference' => $reference, 'amount' => $refund->amount()->format($locale)]),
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

        return $entries;
    }
}
