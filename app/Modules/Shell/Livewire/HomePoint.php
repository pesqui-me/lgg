<?php

declare(strict_types=1);

namespace App\Modules\Shell\Livewire;

use App\Modules\Shell\Queries\DayPoint;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Accueil du gérant : le point du jour, à copier ou à partager sur WhatsApp.
 */
final class HomePoint extends Component
{
    public function render(DayPoint $point, BranchContext $context): View
    {
        $branchId = $context->id();

        return view('shell::livewire.home-point', [
            'text' => $branchId === null ? '' : $point->text($branchId),
        ]);
    }
}
