<?php

declare(strict_types=1);

namespace App\Modules\Shell\Livewire;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Shell\Queries\HomeKindResolver;
use App\Support\Branches\BranchContext;
use App\Support\Home\HomeColumn;
use App\Support\Home\HomeKind;
use App\Support\Home\HomeRegistry;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * L'accueil de la gestion : une salutation, la recherche et les gestes du métier, puis les blocs
 * que les modules fournissent pour cet accueil (comptoir, gérant ou toutes les succursales).
 */
#[Layout('layouts::admin')]
final class Home extends Component
{
    public function render(HomeKindResolver $resolver, HomeRegistry $registry, StaffDirectory $staff, Branches $branches, BranchContext $context): View
    {
        $kind = $resolver->current();
        $allows = fn (array $abilities): bool => Gate::any($abilities);

        $id = Auth::id();
        $contact = is_int($id) ? $staff->contact($id) : null;
        $firstName = $contact === null ? '' : explode(' ', trim($contact->name))[0];

        $branchId = $context->id();
        $reference = $branchId ?? ($branches->activeIds()[0] ?? null);
        $timezone = ($reference === null ? null : $branches->timezone($reference)) ?? (string) config('app.timezone');
        $hour = CarbonImmutable::now($timezone)->hour;

        return view('shell::livewire.home', [
            'kind' => $kind,
            'backToAll' => $branchId !== null && $kind === HomeKind::Manager && $resolver->canSeeAllBranches() && Route::has('branch.switch'),
            'greeting' => Translate::text($hour < 5 || $hour >= 18 ? 'shell::shell.home.evening' : 'shell::shell.home.morning', ['name' => $firstName]),
            'main' => $registry->panels($kind, HomeColumn::Main, $allows),
            'side' => $registry->panels($kind, HomeColumn::Side, $allows),
            'canSearch' => $kind !== HomeKind::Owner && Gate::allows('clients.view') && Route::has('clients.index'),
            'actions' => $kind === HomeKind::Owner ? [] : self::actions(),
        ])->title(Translate::text('shell::shell.nav.home'));
    }

    /**
     * Les gestes du comptoir, selon les droits : vendre, créer un client.
     *
     * @return list<array{label: string, href: string, icon: string, variant: string}>
     */
    private static function actions(): array
    {
        $actions = [];
        if (Gate::allows('sales.sell') && Route::has('sales.create')) {
            $actions[] = ['label' => Translate::text('shell::shell.home.new_sale'), 'href' => route('sales.create'), 'icon' => 'shopping-bag', 'variant' => 'primary'];
        }
        if (Gate::allows('clients.manage') && Route::has('clients.create')) {
            $actions[] = ['label' => Translate::text('shell::shell.home.new_client'), 'href' => route('clients.create'), 'icon' => 'user-plus', 'variant' => 'secondary'];
        }

        return $actions;
    }
}
