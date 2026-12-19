<?php

declare(strict_types=1);

namespace App\Modules\Site\Enums;

/**
 * Emplacements d'image du site public. Chacun a son cadrage et ses largeurs servies.
 */
enum ImageSlot: string
{
    case Hero = 'hero';
    case HeroMobile = 'hero_mobile';
    case About = 'about';
    case Club = 'club';
    /** Photos 2 à 4 de la galerie d'un club (la photo « club » est la première). */
    case ClubPhoto2 = 'club_2';
    case ClubPhoto3 = 'club_3';
    case ClubPhoto4 = 'club_4';
    case OfferMembership = 'offer_membership';
    case OfferPass = 'offer_pass';
    case OfferSingle = 'offer_single';
    case Share = 'share';
    case Login = 'login';

    /**
     * Proportions largeur:hauteur du recadrage.
     *
     * @return array{int, int}
     */
    public function ratio(): array
    {
        return match ($this) {
            self::Hero => [16, 9],
            self::HeroMobile => [4, 5],
            self::About => [4, 3],
            self::Club, self::ClubPhoto2, self::ClubPhoto3, self::ClubPhoto4 => [3, 2],
            self::OfferMembership, self::OfferPass, self::OfferSingle => [5, 2],
            self::Share => [40, 21],
            self::Login => [4, 5],
        };
    }

    /**
     * Largeurs produites, de la plus grande à la plus petite (jamais agrandies).
     *
     * @return list<int>
     */
    public function widths(): array
    {
        return match ($this) {
            self::Hero => [1920, 1600, 1280, 768],
            self::HeroMobile => [1080, 720],
            self::About, self::Club, self::ClubPhoto2, self::ClubPhoto3, self::ClubPhoto4 => [1600, 800],
            self::OfferMembership, self::OfferPass, self::OfferSingle => [1000, 640],
            self::Share => [1200],
            self::Login => [1200, 800],
        };
    }

    /** Une image par succursale. */
    public function perBranch(): bool
    {
        return in_array($this, self::gallery(), true);
    }

    /**
     * Les photos de la galerie d'un club, dans l'ordre.
     *
     * @return list<self>
     */
    public static function gallery(): array
    {
        return [self::Club, self::ClubPhoto2, self::ClubPhoto3, self::ClubPhoto4];
    }

    public function key(?int $branchId = null): string
    {
        return $this->perBranch() ? $this->value.':'.(int) $branchId : $this->value;
    }

    /** Image d'illustration des offres d'un type donné (valeur de OfferKind). */
    public static function forOfferKind(string $kind): ?self
    {
        return self::tryFrom('offer_'.$kind);
    }
}
