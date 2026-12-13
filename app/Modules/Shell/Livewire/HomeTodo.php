<?php

declare(strict_types=1);

namespace App\Modules\Shell\Livewire;

use App\Modules\Shell\Queries\HomeTodos;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * « À faire aujourd'hui » : ce que les modules signalent pour la succursale.
 */
final class HomeTodo extends Component
{
    public function render(HomeTodos $todos, BranchContext $context): View
    {
        $branchId = $context->id();

        return view('shell::livewire.home-todo', [
            'todos' => $branchId === null ? [] : $todos->for($branchId),
        ]);
    }
}
