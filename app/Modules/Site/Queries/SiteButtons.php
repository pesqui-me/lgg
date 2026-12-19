<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Organization\Contracts\Branding;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\BranchCard;
use App\Modules\Site\Data\MainButton;
use App\Modules\Site\Data\WhatsappContact;
use App\Modules\Site\Support\WhatsappNumber;
use App\Support\I18n\Translate;
use App\Support\Money\Money;

/**
 * Les boutons qui font agir le visiteur : le bouton principal, réglé dans le Studio, et le
 * WhatsApp de chaque club.
 */
final readonly class SiteButtons
{
    /** Ce que propose le bouton principal : « trial » (essayer une séance) ou « offers ». */
    public const string MAIN_ACTION = 'site.main_action';

    /** Numéro WhatsApp du club (vide : pas de bouton pour ce club). */
    public const string WHATSAPP = 'site.whatsapp';

    /** @var list<string> */
    public const array ACTIONS = ['trial', 'offers'];

    public function __construct(
        private Settings $settings,
        private Offers $offers,
        private OfferCards $cards,
        private Branding $branding,
    ) {}

    public function mainAction(): string
    {
        $action = (string) $this->settings->get(self::MAIN_ACTION);

        return in_array($action, self::ACTIONS, true) ? $action : 'trial';
    }

    /**
     * Le bouton principal pour ces clubs (tous sur l'accueil, un seul sur sa page). « Essayer »
     * mène à la découverte ou à la séance la moins chère ; s'il n'y en a nulle part, le bouton
     * montre les abonnements.
     *
     * @param  list<BranchCard>  $clubs
     */
    public function main(array $clubs, string $offersUrl, ?string $locale = null): MainButton
    {
        if ($this->mainAction() === 'trial') {
            $best = null;
            $where = [];
            foreach ($clubs as $club) {
                foreach ($this->cards->cards($this->offers->publicQuotes($club->id, $locale)) as $card) {
                    if (! in_array($card['kind'], [OfferKind::Trial, OfferKind::Single], true)) {
                        continue;
                    }
                    $where[$club->id] = true;
                    if ($best === null || $this->better($card['kind'], $card['from'], $best['kind'], $best['from'])) {
                        $best = ['kind' => $card['kind'], 'from' => $card['from'], 'club' => $club, 'offer' => $card['offer']];
                    }
                }
            }
            if ($best !== null) {
                $price = $best['from']->format($locale ?? app()->getLocale());
                if (count($where) > 1) {
                    // Plusieurs clubs : on choisit d'abord son club, puis l'essai sur sa page.
                    return new MainButton(Translate::text('site::site.main.trial_from', ['price' => $price], $locale), $offersUrl === '#offres' ? '#clubs' : $offersUrl);
                }

                return new MainButton(
                    Translate::text('site::site.main.trial', ['price' => $price], $locale),
                    route('site.purchase', ['club' => strtolower($best['club']->code), 'offer' => $best['offer']]),
                );
            }
        }

        return new MainButton(Translate::text('site::site.main.offers', [], $locale), $offersUrl);
    }

    /**
     * Les clubs joignables sur WhatsApp, avec un message déjà écrit.
     *
     * @param  list<BranchCard>  $clubs
     * @return list<WhatsappContact>
     */
    public function whatsapp(array $clubs, ?string $locale = null): array
    {
        $brand = $this->branding->current()->name;
        $contacts = [];
        foreach ($clubs as $club) {
            $typed = (string) $this->settings->get(self::WHATSAPP, $club->id);
            $number = WhatsappNumber::normalize($typed);
            if ($number === null) {
                continue;
            }
            $message = Translate::text('site::site.whatsapp.message', ['brand' => $brand, 'club' => $club->name], $locale);
            $contacts[] = new WhatsappContact($club->id, $club->name, $typed, WhatsappNumber::link($number, $message));
        }

        return $contacts;
    }

    /** Une découverte passe avant une séance ; à type égal, la moins chère. */
    private function better(OfferKind $kind, Money $price, OfferKind $bestKind, Money $bestPrice): bool
    {
        if ($kind !== $bestKind) {
            return $kind === OfferKind::Trial;
        }

        return $price->lessThan($bestPrice);
    }
}
