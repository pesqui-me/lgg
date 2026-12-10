<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Site\Actions\MarkOrderHandled;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Ventes en ligne de la succursale choisie (toutes en vue consolidée) : retrouver un client
 * par son code et confirmer qu'il a été reçu.
 */
#[Layout('layouts::admin')]
final class OrderList extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'filtre')]
    public string $filter = 'paid';

    public string $error = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('site.view_orders'), 403);
    }

    public function markHandled(string $publicId, MarkOrderHandled $mark): void
    {
        abort_unless(Gate::allows('site.view_orders'), 403);
        $this->error = '';
        // Le cloisonnement par succursale s'applique : une autre succursale n'est pas trouvée.
        $order = SiteOrder::query()->where('public_id', $publicId)->first();
        if ($order === null) {
            return;
        }

        try {
            $id = auth()->id();
            $mark->handle($order, is_int($id) ? $id : null);
        } catch (OrderRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render(Branches $branches): View
    {
        $term = trim($this->search);
        $orders = SiteOrder::query()
            ->when($this->filter === 'paid', fn ($q) => $q->whereNotNull('paid_at')->whereNull('handled_at'))
            ->when($this->filter === 'handled', fn ($q) => $q->whereNotNull('handled_at'))
            ->when($this->filter === 'pending', fn ($q) => $q->whereNull('paid_at'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('code', strtoupper($term))
                ->orWhere('customer_name', 'like', '%'.$term.'%')
                ->orWhere('customer_phone', 'like', '%'.$term.'%')
                ->orWhere('customer_email', 'like', '%'.mb_strtolower($term).'%')))
            ->latest('id')
            ->limit(50)
            ->get();

        return view('site::livewire.orders', [
            'orders' => $orders,
            'branchNames' => $branches->names(),
            'timezones' => collect($branches->directory())->mapWithKeys(fn ($b): array => [$b->id => $b->timezone])->all(),
            'locale' => app()->getLocale(),
        ])->title(Translate::text('site::site.orders.title'));
    }
}
