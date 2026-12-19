<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Site\Actions\ActivateOrder;
use App\Modules\Site\Actions\CollectReservation;
use App\Modules\Site\Actions\MarkOrderHandled;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use App\Modules\Site\Queries\Reservations;
use App\Support\I18n\Translate;
use App\Support\Offers\HolderStanding;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Ventes en ligne de la succursale choisie (toutes en vue consolidée) : retrouver un client
 * par son code et confirmer qu'il a été reçu. Une réservation s'encaisse à la caisse, avec la
 * fiche du client et l'offre réservée déjà choisies.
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

    /** La commande ouverte est une réservation : on choisit la fiche, puis la caisse s'ouvre. */
    public bool $collecting = false;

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
        // Un renouvellement connaît sa fiche ; sinon la fiche au même téléphone ou au même e-mail.
        $match = ($order->person_id !== null ? $clients->findById($order->person_id) : null)
            ?? $clients->lookalikes($order->customer_phone, $order->customer_email)[0] ?? null;
        $this->clientChoice = $match !== null ? $match->publicId : 'new';
        $this->startsOn = $this->defaultStart($order, $branches);
    }

    public function closeActivation(): void
    {
        $this->activating = null;
        $this->collecting = false;
    }

    public function openCollect(string $publicId, Clients $clients, Branches $branches): void
    {
        $this->openActivation($publicId, $clients, $branches);
        $this->collecting = $this->activating !== null;
    }

    public function collect(CollectReservation $collect): void
    {
        abort_unless(Gate::allows('site.view_orders') && Gate::allows('sales.sell'), 403);
        $this->error = '';
        $order = SiteOrder::query()->where('public_id', (string) $this->activating)->first();
        if ($order === null) {
            return;
        }

        try {
            $id = auth()->id();
            $client = $collect->handle($order, $this->clientChoice === 'new' ? null : $this->clientChoice, is_int($id) ? $id : null);
        } catch (OrderRefused|ClientRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->redirectRoute('sales.create', ['client' => $client->code, 'offre' => $order->offer_code]);
    }

    public function updatedClientChoice(): void
    {
        $this->confirmAnyway = false;
        $this->error = '';
        $order = SiteOrder::query()->where('public_id', (string) $this->activating)->first();
        if ($order !== null) {
            $this->startsOn = $this->defaultStart($order, app(Branches::class));
        }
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

    /** Aujourd'hui, ou le lendemain de ce que le client a déjà payé si l'offre est un abonnement. */
    private function defaultStart(SiteOrder $order, Branches $branches): string
    {
        $today = $this->today($order, $branches);

        return $this->standing($order, $branches)?->nextStart($today) ?? $today;
    }

    private function today(SiteOrder $order, Branches $branches): string
    {
        return CarbonImmutable::now($branches->timezone($order->branch_id) ?? (string) config('app.timezone'))->toDateString();
    }

    /** Ce que la fiche choisie a déjà payé, pour une commande d'abonnement ; null sinon. */
    private function standing(SiteOrder $order, Branches $branches): ?HolderStanding
    {
        if ($this->clientChoice === 'new' || ! app()->bound(OfferHolders::class)) {
            return null;
        }
        $offer = app(Offers::class)->find($order->offer_public_id, $order->branch_id, app()->getLocale());
        $client = app(Clients::class)->find($this->clientChoice);
        if ($offer === null || $offer->kind !== OfferKind::Membership || $client === null) {
            return null;
        }

        return app(OfferHolders::class)->standing($client->id, $this->today($order, $branches));
    }

    /**
     * Les fiches proposées à l'activation : celle d'un renouvellement d'abord, puis celles au même
     * téléphone ou au même e-mail.
     *
     * @return list<ClientCard>
     */
    private function candidates(SiteOrder $order, Clients $clients): array
    {
        $own = $order->person_id !== null ? $clients->findById($order->person_id) : null;
        $others = array_values(array_filter(
            $clients->lookalikes($order->customer_phone, $order->customer_email),
            fn (ClientCard $c): bool => $c->id !== $own?->id,
        ));

        return $own !== null ? [$own, ...$others] : $others;
    }

    public function render(Branches $branches, Clients $clients, Reservations $reservations): View
    {
        $term = trim($this->search);
        $orders = SiteOrder::query()
            ->when($this->filter === 'paid', fn ($q) => $q->whereNotNull('paid_at')->whereNull('handled_at'))
            ->when($this->filter === 'handled', fn ($q) => $q->whereNotNull('handled_at'))
            ->when($this->filter === 'reserved', fn ($q) => $q->whereNotNull('reserved_at')->whereNull('paid_at')->whereNull('handled_at'))
            ->when($this->filter === 'pending', fn ($q) => $q->whereNull('paid_at')->whereNull('reserved_at'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('code', strtoupper($term))
                ->orWhere('customer_name', 'like', '%'.$term.'%')
                ->orWhere('customer_phone', 'like', '%'.$term.'%')
                ->orWhere('customer_email', 'like', '%'.mb_strtolower($term).'%')))
            ->latest('id')
            ->limit(50)
            ->get();

        $current = $this->activating !== null ? $orders->firstWhere('public_id', $this->activating) : null;
        $standing = $current !== null ? $this->standing($current, $branches) : null;
        $today = $current !== null ? $this->today($current, $branches) : '';

        return view('site::livewire.orders', [
            'orders' => $orders,
            'lookalikes' => $current !== null ? $this->candidates($current, $clients) : [],
            'linked' => $orders->pluck('person_id')->filter()->unique()
                ->mapWithKeys(fn ($id): array => [(int) $id => $clients->findById((int) $id)])->all(),
            'branchNames' => $branches->names(),
            'reservations' => $reservations,
            'timezones' => collect($branches->directory())->mapWithKeys(fn ($b): array => [$b->id => $b->timezone])->all(),
            'locale' => app()->getLocale(),
            // Un abonnement d'un client déjà couvert commence à la suite : rien ne se perd.
            'chain' => $standing?->nextStart($today),
            'chainOffer' => $standing?->lastOffer,
            'lost' => $standing !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->startsOn) === 1 ? $standing->overlapFrom($this->startsOn) : 0,
        ])->title(Translate::text('site::site.orders.title'));
    }
}
