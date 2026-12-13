<?php

declare(strict_types=1);

namespace App\Modules\Shell\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Shell\Enums\Period;
use App\Modules\Shell\Queries\HomeFigures;
use App\Modules\Shell\Queries\HomeTodos;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Accueil des admins : toutes les succursales d'un coup d'œil, puis une carte par club.
 */
final class HomeBranches extends Component
{
    #[Url(as: 'periode', except: 'jour')]
    public string $period = 'jour';

    public function render(HomeFigures $figures, HomeTodos $todos, Branches $branches): View
    {
        $period = Period::tryFrom($this->period) ?? Period::Day;
        $ids = $branches->activeIds();
        $names = $branches->names($ids);

        $cards = [];
        foreach ($ids as $id) {
            $cards[] = [
                'id' => $id,
                'name' => $names[$id] ?? '',
                'figures' => $figures->for([$id], $period),
                'todos' => array_sum(array_map(fn ($t): int => $t->count, $todos->for($id))),
            ];
        }

        return view('shell::livewire.home-branches', [
            'periods' => Period::cases(),
            'current' => $period,
            'totals' => count($ids) > 1 ? $figures->for($ids, $period) : [],
            'cards' => $cards,
        ]);
    }
}
