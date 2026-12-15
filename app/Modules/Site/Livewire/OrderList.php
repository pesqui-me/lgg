<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Site\Actions\ActivateOrder;
use App\Modules\Site\Actions\MarkOrderHandled;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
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

    /** Commande dont on active l'accès. */
    public ?string $activating = null;

    /** Fiche choisie : code ou identifiant public, « new » pour créer la fiche. */
    public string $clientChoice = 'new';

    public string $startsOn = '';

    /** La promotion « nouveaux clients » ne colle pas à cette fiche : l'accueil peut l'accorder quand même. */
    public bool $confirmAnyway = false;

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

    public function openActivation(string $publicId, Clients $clients, Branches $branches): void
    {
        abort_unless(Gate::allows('site.view_orders'), 403);
        $this->error = '';
        $order = SiteOrder::query()->where('public_id', $publicId)->first();
        if ($order === null) {
            return;
        }
        $this->activating = $order->public_id;
        $this->confirmAnyway = false;
        $match = $clients->lookalikes($order->customer_phone, $order->customer_email)[0] ?? null;
        $this->clientChoice = $match !== null ? $match->publicId : 'new';
        $tz = $branches->timezone($order->branch_id) ?? (string) config('app.timezone');
        $this->startsOn = CarbonImmutable::now($tz)->toDateString();
    }

    public function closeActivation(): void
    {
        $this->activating = null;
    }

    public function updatedClientChoice(): void
    {
        $this->confirmAnyway = false;
        $this->error = '';
    }

    public function activate(ActivateOrder $activate, bool $anyway = false): void
    {
        abort_unless(Gate::allows('site.view_orders'), 403);
        $this->error = '';
        $this->validate(['startsOn' => ['required', 'date']]);
        $order = SiteOrder::query()->where('public_id', (string) $this->activating)->first();
        if ($order === null) {
            return;
        }

        try {
            $id = auth()->id();
            $activate->handle($order, $this->clientChoice === 'new' ? null : $this->clientChoice, CarbonImmutable::parse($this->startsOn), is_int($id) ? $id : null, $anyway && $this->confirmAnyway);
            $this->activating = null;
            $this->confirmAnyway = false;
        } catch (OrderRefused $e) {
            $this->error = $e->getMessage();
            $this->confirmAnyway = $e->reason === 'promo_former_client';
        } catch (EntitlementRefused|ClientRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render(Branches $branches, Clients $clients): View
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

        $current = $this->activating !== null ? $orders->firstWhere('public_id', $this->activating) : null;

        return view('site::livewire.orders', [
            'orders' => $orders,
            'lookalikes' => $current !== null ? $clients->lookalikes($current->customer_phone, $current->customer_email) : [],
            'linked' => $orders->pluck('person_id')->filter()->unique()
                ->mapWithKeys(fn ($id): array => [(int) $id => $clients->findById((int) $id)])->all(),
            'branchNames' => $branches->names(),
            'timezones' => collect($branches->directory())->mapWithKeys(fn ($b): array => [$b->id => $b->timezone])->all(),
            'locale' => app()->getLocale(),
        ])->title(Translate::text('site::site.orders.title'));
    }
}
