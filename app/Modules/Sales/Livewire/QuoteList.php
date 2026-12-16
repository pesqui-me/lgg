<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\Quotes;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Les pro-formas de la salle : en cours (à transformer en vente quand l'entreprise paie), vendus,
 * expirés. Chacun s'ouvre en A4 : imprimer, renvoyer, « Transformer en vente ».
 */
#[Layout('layouts::admin')]
final class QuoteList extends Component
{
    private const array FILTERS = ['open', 'sold', 'expired', 'all'];

    #[Url(as: 'voir')]
    public string $filter = 'open';

    public function mount(): void
    {
        abort_unless(Gate::allows('sales.view'), 403);
        if (! in_array($this->filter, self::FILTERS, true)) {
            $this->filter = 'open';
        }
    }

    public function pick(string $filter): void
    {
        abort_unless(in_array($filter, self::FILTERS, true), 404);
        $this->filter = $filter;
    }

    public function render(BranchContext $context, Quotes $quotes, Clients $clients, BranchClock $clock): View
    {
        $branchId = $context->id();
        $rows = $branchId !== null ? $quotes->recent($branchId, $this->filter) : [];
        $locale = app()->getLocale();
        $names = [];
        foreach (array_unique(array_filter(array_map(fn (array $r): ?int => $r['quote']->person_id, $rows))) as $id) {
            $names[$id] = $clients->findById($id)->name ?? '';
        }

        return view('sales::livewire.quotes', [
            'branchId' => $branchId,
            'rows' => array_map(fn (array $r): array => $r + [
                'client' => $r['quote']->person_id !== null ? ($names[$r['quote']->person_id] ?? '') : '',
                'until' => $quotes->validUntil($r['quote'], $locale),
                'date' => $r['quote']->created_at->setTimezone($clock->timezone($branchId))->settings(['locale' => $locale])->isoFormat('D MMM'),
            ], $rows),
            'counts' => $branchId !== null ? $quotes->counts($branchId) : ['open' => 0, 'sold' => 0, 'expired' => 0],
            'canSell' => Gate::allows('sales.sell'),
            'locale' => $locale,
        ]);
    }
}
