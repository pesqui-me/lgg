<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Queries\OfferPoster;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Affiche A4 d'une offre dans un club, prête à imprimer : le code QR mène à la page d'achat.
 * La direction l'imprime pour tous les clubs, le gérant pour le sien.
 */
final class OfferPosterController
{
    public function __invoke(string $offer, string $club, Branches $branches, BranchContext $context, OfferPoster $posters): View
    {
        abort_unless(Gate::any(['catalog.manage_offers', 'catalog.view']), 403);
        $branch = $branches->findByCode(mb_strtoupper($club));
        abort_if($branch === null || ($context->isSet() && $context->id() !== $branch->id), 404);
        $poster = $posters->for($offer, $branch->id);
        abort_if($poster === null, 404);
        $url = route('site.purchase', ['club' => mb_strtolower($branch->code), 'offer' => $offer]);

        return view('catalog::poster', [
            'poster' => $poster,
            'branch' => $branch,
            'url' => $url,
            'shortUrl' => preg_replace('#^https?://#', '', $url),
            'back' => route('catalog.offers.show', ['offer' => $offer, 'onglet' => 'vitrine']),
        ]);
    }
}
