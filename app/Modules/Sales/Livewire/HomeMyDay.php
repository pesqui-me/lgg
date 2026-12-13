<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Sales\Queries\SalesToday;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Accueil et caisse : « Ma journée », ce que la personne a vendu et encaissé aujourd'hui.
 */
final class HomeMyDay extends Component
{
    public function render(SalesToday $today, BranchContext $context): View
    {
        $branchId = $context->id();
        $staffId = auth()->id();

        return view('sales::livewire.home-my-day', [
            'mine' => $branchId === null || ! is_int($staffId) ? null : $today->mine($staffId, $branchId),
        ]);
    }
}
