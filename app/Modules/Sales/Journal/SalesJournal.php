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
 * Les ventes du client dans le journal de la fiche : chaque vente, et son remboursement à sa date.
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

        $sales = Sale::query()->withoutGlobalScope('branch')->with('lines')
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
            if ($sale->refunded_at !== null) {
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
