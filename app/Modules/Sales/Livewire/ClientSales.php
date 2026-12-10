<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\BranchCodes;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Panneau « Achats » de la fiche client : dernières ventes, toutes succursales, et accès à la caisse.
 */
final class ClientSales extends Component
{
    #[Locked]
    public int $personId;

    public function mount(int $personId): void
    {
        abort_unless(Gate::allows('sales.view'), 403);
        $this->personId = $personId;
    }

    public function render(Clients $clients, BranchCodes $codes, BranchContext $context): View
    {
        return view('sales::livewire.client', [
            'sales' => Sale::query()->withoutGlobalScope('branch')->with('payments')
                ->where('person_id', $this->personId)->orderByDesc('created_at')->limit(10)->get(),
            'codes' => $codes,
            'current' => $context->id(),
            'client' => $clients->findById($this->personId),
            'canSell' => Gate::allows('sales.sell') && $context->id() !== null,
            'locale' => app()->getLocale(),
        ]);
    }
}
