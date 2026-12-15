<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Actions\CreateStarterCatalog;
use App\Modules\Catalog\Actions\PublishOffer;
use App\Modules\Catalog\Actions\ReorderOffers;
use App\Modules\Catalog\Actions\RestoreOffer;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Queries\CatalogOverview;
use App\Modules\Catalog\Queries\PromotionBoard;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Les offres en cartes, par famille, avec leurs durées et leurs prix dans une succursale.
 * La direction crée et modifie ; le gérant consulte les prix de sa succursale.
 */
#[Layout('layouts::admin')]
final class OfferList extends Component
{
    #[Url(as: 'famille', except: 'all')]
    public string $filter = 'all';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** Succursale dont les prix sont affichés. */
    #[Url(as: 'prix')]
    public ?int $branch = null;

    /** @var array<string, bool> Catalogue de départ (installation neuve) : modèles cochés. */
    public array $starter = [];

    /** Le panneau « Ordre sur le site » est ouvert (direction). */
    public bool $ordering = false;

    public string $notice = '';

    public string $error = '';

    public function mount(BranchContext $context, Branches $branches): void
    {
        abort_unless(Gate::any(['catalog.manage_offers', 'catalog.view']), 403);
        if (! in_array($this->filter, CatalogOverview::FILTERS, true)) {
            $this->filter = 'all';
        }
        $allowed = $this->branchIds($context, $branches);
        if (! in_array($this->branch, $allowed, true)) {
            $this->branch = $context->id() ?? ($allowed[0] ?? null);
        }
        $this->notice = (string) session()->pull('catalog.notice', '');
        foreach (CreateStarterCatalog::TEMPLATES as $template) {
            $this->starter[$template] = in_array($template, CreateStarterCatalog::PICKED, true);
        }
    }

    public function pickStarter(string $template): void
    {
        if (array_key_exists($template, $this->starter)) {
            $this->starter[$template] = ! $this->starter[$template];
        }
    }

    public function createStarter(CreateStarterCatalog $starter): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->reset('notice', 'error');
        try {
            $created = $starter->handle(array_keys(array_filter($this->starter)), $this->actorId());
        } catch (InvalidOffer $e) {
            $this->error = $e->getMessage();

            return;
        }
        // Les brouillons à compléter, et rien d'autre.
        $this->filter = 'draft';
        $this->notice = trans_choice('catalog::catalog.starter.done', count($created), ['count' => count($created)]);
    }

    public function pick(string $filter): void
    {
        $this->filter = in_array($filter, CatalogOverview::FILTERS, true) ? $filter : 'all';
    }

    public function showBranch(int $branchId, BranchContext $context, Branches $branches): void
    {
        if (in_array($branchId, $this->branchIds($context, $branches), true)) {
            $this->branch = $branchId;
        }
    }

    public function publish(string $publicId, PublishOffer $publish): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->reset('notice', 'error');
        $offer = Offer::query()->where('public_id', $publicId)->first();
        if ($offer === null) {
            return;
        }
        try {
            $publish->handle($offer, $this->actorId());
            $this->notice = Translate::text('catalog::catalog.list.published', ['name' => $offer->name->in()]);
        } catch (InvalidOffer $e) {
            $this->error = $e->getMessage();
        }
    }

    public function restore(string $publicId, RestoreOffer $restore): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->reset('notice', 'error');
        $offer = Offer::onlyTrashed()->where('public_id', $publicId)->first();
        if ($offer !== null) {
            $restore->handle($offer, $this->actorId());
            $this->notice = Translate::text('catalog::catalog.list.restored', ['name' => $offer->name->in()]);
        }
    }

    public function toggleOrdering(): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->ordering = ! $this->ordering;
        $this->reset('notice', 'error');
    }

    /**
     * @param  array<mixed>  $publicIds  les offres dans l'ordre voulu (glisser-déposer ou flèche)
     */
    public function reorder(array $publicIds, ReorderOffers $reorder): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $reorder->handle(array_values(array_filter($publicIds, 'is_string')));
        $this->notice = Translate::text('catalog::catalog.list.order_saved');
    }

    public function render(CatalogOverview $overview, PromotionBoard $promotions, BranchContext $context, Branches $branches): View
    {
        $locale = app()->getLocale();
        $allowed = $this->branchIds($context, $branches);

        $canManage = Gate::allows('catalog.manage_offers');

        return view('catalog::livewire.offer-list', [
            ...$overview->handle($this->filter, $this->search, $this->branch, $locale, onSaleOnly: ! $canManage),
            'branches' => count($allowed) > 1 ? $branches->names($allowed) : [],
            'canManage' => $canManage,
            'order' => $canManage && $this->ordering ? $overview->order($locale) : [],
            // Les promotions à venir ou en cours, en tête : ce que l'accueil applique aujourd'hui.
            'promotions' => $promotions->live($locale),
        ])->title(Translate::text('catalog::catalog.list.title'));
    }

    /**
     * La direction voit les prix de toutes les succursales ; un gérant, ceux de la sienne.
     *
     * @return list<int>
     */
    private function branchIds(BranchContext $context, Branches $branches): array
    {
        if (Gate::allows('catalog.manage_offers')) {
            return $branches->activeIds();
        }

        return $context->id() !== null ? [$context->id()] : [];
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
