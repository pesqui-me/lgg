<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Liste des clients de l'organisation, avec recherche par code, nom, téléphone ou e-mail.
 */
#[Layout('layouts::admin')]
final class ClientList extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'archives', except: false)]
    public bool $showArchived = false;

    public function mount(): void
    {
        abort_unless(Gate::allows('clients.view'), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedShowArchived(): void
    {
        $this->resetPage();
    }

    public function render(Branches $branches): View
    {
        $query = $this->showArchived ? Person::onlyTrashed()->whereNull('merged_into_id') : Person::query();
        $clients = ClientDirectory::filter($query->with('convention'), $this->search)
            ->orderByDesc('id')
            ->paginate(25);

        return view('clients::livewire.list', [
            'clients' => $clients,
            'branchNames' => $branches->names(),
            'canManage' => Gate::allows('clients.manage'),
        ])->title(Translate::text('clients::clients.list.title'));
    }
}
