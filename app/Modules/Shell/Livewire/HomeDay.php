<?php

declare(strict_types=1);

namespace App\Modules\Shell\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Shell\Enums\Period;
use App\Modules\Shell\Queries\HomeFigures;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Accueil du gérant : la journée du club, comparée à un même jour habituel à la même heure.
 */
final class HomeDay extends Component
{
    public function render(HomeFigures $figures, BranchContext $context, Branches $branches): View
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return view('shell::livewire.home-day', ['figures' => [], 'branch' => '', 'weekday' => '', 'hasUsual' => false]);
        }

        $views = $figures->for([$branchId], Period::Day);
        $timezone = $branches->timezone($branchId) ?? (string) config('app.timezone');

        return view('shell::livewire.home-day', [
            'figures' => $views,
            'branch' => $branches->names([$branchId])[$branchId] ?? '',
            'weekday' => CarbonImmutable::now($timezone)->settings(['locale' => app()->getLocale()])->isoFormat('dddd'),
            'hasUsual' => array_filter($views, fn ($v): bool => $v->usual !== null) !== [],
        ]);
    }
}
