<?php

declare(strict_types=1);

namespace App\Modules\Site\Http;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Site\Models\SiteOrder;
use App\Modules\Site\Queries\OfferCards;
use App\Modules\Site\Queries\SiteButtons;
use App\Modules\Site\Queries\SiteTexts;
use Illuminate\Contracts\View\View;

/**
 * Pages publiques : accueil, page d'un club, suivi d'une commande.
 */
final class SiteController
{
    public function home(Branches $branches, SiteTexts $texts, Offers $offers, OfferCards $cards, SiteButtons $buttons): View
    {
        $clubs = $branches->directory();
        $locale = app()->getLocale();

        // Offres mises en avant : celles du premier club, l'accueil renvoie vers chaque club.
        $featured = $clubs === [] ? [] : array_slice($cards->cards($offers->publicQuotes($clubs[0]->id, $locale)), 0, 3);

        return view('site::pages.home', [
            'texts' => $texts,
            'clubs' => $clubs,
            'featured' => $featured,
            'featuredClub' => $clubs[0] ?? null,
            'mainButton' => $buttons->main($clubs, '#offres', $locale),
            'locale' => $locale,
        ]);
    }

    public function club(string $code, Branches $branches, Offers $offers, Payments $payments, Settings $settings, OfferCards $cards, SiteButtons $buttons): View
    {
        $club = $branches->findByCode($code);
        abort_if($club === null, 404);
        $locale = app()->getLocale();

        return view('site::pages.club', [
            'club' => $club,
            'siteClub' => $club,
            'offers' => $cards->cards($offers->publicQuotes($club->id, $locale)),
            'canBuy' => $payments->isAvailable((string) $settings->get('organization.currency', $club->id)),
            'mainButton' => $buttons->main([$club], '#offres', $locale),
            'locale' => $locale,
        ]);
    }

    public function order(SiteOrder $order, Branches $branches, Payments $payments): View
    {
        $club = collect($branches->directory())->firstWhere('id', $order->branch_id);

        return view('site::pages.order', [
            'order' => $order,
            'payUrl' => ! $order->isPaid() && $order->payment_public_id !== null ? $payments->checkoutUrl($order->payment_public_id) : null,
            'club' => $club,
            'next' => $order->nextStep($club->name ?? '', app()->getLocale(), $branches->timezone($order->branch_id)),
            'locale' => app()->getLocale(),
        ]);
    }
}
