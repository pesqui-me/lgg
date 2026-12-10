<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Actions\ArchiveOffer;
use App\Modules\Catalog\Actions\RestoreOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Catalogue : les offres de l'organisation et leur prix dans la succursale choisie
 * (ou le nombre de succursales qui la vendent, en vue consolidée).
 */
#[Layout('layouts::admin')]
final class OfferList extends Component
{
    public bool $showArchived = false;

    public function mount(): void
    {
        abort_unless(Gate::any(['catalog.manage_offers', 'catalog.manage_branch_prices']), 403);
    }

    public function archive(string $publicId, ArchiveOffer $archive): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $offer = Offer::query()->where('public_id', $publicId)->first();
        if ($offer !== null) {
            $archive->handle($offer);
        }
    }

    public function restore(string $publicId, RestoreOffer $restore): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $offer = Offer::onlyTrashed()->where('public_id', $publicId)->first();
        if ($offer !== null) {
            $restore->handle($offer);
        }
    }

    public function render(BranchContext $context, Branches $branches): View
    {
        $query = $this->showArchived ? Offer::onlyTrashed() : Offer::query();
        $offers = $query->with('prices')->orderBy('sort_order')->orderBy('code')->get();

        return view('catalog::livewire.offer-list', [
            'offers' => $offers,
            'branchId' => $context->id(),
            'branchCount' => count($branches->activeIds()),
            'canManage' => Gate::allows('catalog.manage_offers'),
            'locale' => app()->getLocale(),
        ])->title(Translate::text('catalog::catalog.list.title'));
    }
}
