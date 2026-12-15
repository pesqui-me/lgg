<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Enums\PromotionState;
use App\Modules\Catalog\Queries\PromotionBoard;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Toutes les promotions, en cours, à venir et finies : rien ne s'efface. La direction les ouvre ;
 * le gérant les lit.
 */
#[Layout('layouts::admin')]
final class PromotionList extends Component
{
    public function mount(): void
    {
        abort_unless(Gate::any(['catalog.manage_offers', 'catalog.view']), 403);
    }

    public function render(PromotionBoard $board): View
    {
        $rows = $board->all(app()->getLocale());
        // En cours et à venir d'abord ; les finies et arrêtées restent lisibles en dessous.
        $live = array_values(array_filter($rows, fn (array $r): bool => in_array($r['state'], [PromotionState::Running->value, PromotionState::Exhausted->value, PromotionState::Scheduled->value], true)));

        return view('catalog::livewire.promotion-list', [
            'rows' => $rows,
            'live' => $live,
            'closed' => array_values(array_filter($rows, fn (array $r): bool => ! in_array($r, $live, true))),
            'canManage' => Gate::allows('catalog.manage_offers'),
        ])->title(Translate::text('catalog::catalog.promotions.all'));
    }
}
