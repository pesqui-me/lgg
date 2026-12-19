<?php

declare(strict_types=1);

namespace App\Modules\Site\Http;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Branding;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Site\Actions\ReserveOrder;
use App\Modules\Site\Enums\ImageSlot;
use App\Modules\Site\Models\SiteOrder;
use App\Modules\Site\Queries\ClubPages;
use App\Modules\Site\Queries\OfferCards;
use App\Modules\Site\Queries\Reservations;
use App\Modules\Site\Queries\SiteButtons;
use App\Modules\Site\Queries\SiteImages;
use App\Modules\Site\Queries\SiteTexts;
use App\Support\Access\PublicRooms;
use Illuminate\Contracts\View\View;

/**
 * Pages publiques : accueil, page d'un club, suivi d'une commande.
 */
final class SiteController
{
    public function home(Branches $branches, SiteTexts $texts, Offers $offers, OfferCards $cards, SiteButtons $buttons, PublicRooms $rooms, ClubPages $pages): View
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
            // Sur chaque carte de club : son repère et s'il est ouvert maintenant.
            'pages' => collect($clubs)->mapWithKeys(fn ($club): array => [$club->id => $pages->get($club, $locale)])->all(),
            'statuses' => collect($clubs)->mapWithKeys(fn ($club): array => [$club->id => $rooms->status($club->id)])->all(),
            'locale' => $locale,
        ]);
    }

    public function club(string $code, Branches $branches, Offers $offers, Payments $payments, Settings $settings, OfferCards $cards, SiteButtons $buttons, PublicRooms $rooms, ClubPages $pages, SiteImages $images, Branding $branding): View
    {
        $club = $branches->findByCode($code);
        abort_if($club === null, 404);
        $locale = app()->getLocale();
        $page = $pages->get($club, $locale);
        $brand = $branding->current();

        return view('site::pages.club', [
            'club' => $club,
            'siteClub' => $club,
            'page' => $page,
            'photos' => array_values(array_filter(array_map(fn (ImageSlot $slot) => $images->get($slot, $club->id), ImageSlot::gallery()))),
            'status' => $rooms->status($club->id),
            'week' => $rooms->week($club->id),
            'today' => (int) now($club->timezone)->isoWeekday(),
            'crowd' => $page->showCrowd ? $rooms->crowd($club->id) : null,
            // Le téléphone du club, sinon celui de l'entreprise.
            'phone' => $club->phone ?: ($brand->contactPhone !== '' ? $brand->contactPhone : null),
            'whatsapp' => $buttons->whatsapp([$club], $locale)[0] ?? null,
            'offers' => $cards->cards($offers->publicQuotes($club->id, $locale)),
            'canBuy' => $payments->isAvailable((string) $settings->get('organization.currency', $club->id)),
            'mainButton' => $buttons->main([$club], '#offres', $locale),
            'locale' => $locale,
        ]);
    }

    public function order(SiteOrder $order, Branches $branches, Payments $payments): View
    {
        $club = collect($branches->directory())->firstWhere('id', $order->branch_id);
        $until = $order->isReservation() ? app(Reservations::class)->until($order) : null;

        return view('site::pages.order', [
            'until' => $order->isReservation() ? app(ReserveOrder::class)->until($order, app()->getLocale()) : '',
            'lapsed' => $until !== null && $until->isPast(),
            'order' => $order,
            'payUrl' => ! $order->isPaid() && $order->payment_public_id !== null ? $payments->checkoutUrl($order->payment_public_id) : null,
            'club' => $club,
            'next' => $order->nextStep($club->name ?? '', app()->getLocale(), $branches->timezone($order->branch_id)),
            'locale' => app()->getLocale(),
        ]);
    }
}
