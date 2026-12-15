<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

/**
 * Les quatre familles d'offres. Abonnements et carnets se vendent en plusieurs durées ou
 * tailles ; une séance et une découverte n'ont qu'un seul prix.
 */
enum OfferKind: string
{
    /** Accès illimité pendant une durée (1, 3, 6, 12 mois…). */
    case Membership = 'membership';
    /** Carnet de N séances, à utiliser avant une date limite. */
    case Pass = 'pass';
    /** Une séance, valable le jour même. */
    case Single = 'single';
    /** Découverte : accès illimité court, une seule fois par personne, nouveaux clients seulement. */
    case Trial = 'trial';

    public function needsDuration(): bool
    {
        return $this !== self::Single;
    }

    public function needsSessions(): bool
    {
        return $this === self::Pass;
    }

    /** Plusieurs durées (abonnement) ou tailles (carnet) pour une même offre. */
    public function hasSeveralDurations(): bool
    {
        return $this === self::Membership || $this === self::Pass;
    }

    /** Seul un abonnement peut être mis en pause ; l'offre dit si elle le permet. */
    public function canPause(): bool
    {
        return $this === self::Membership;
    }

    public function icon(): string
    {
        return match ($this) {
            self::Membership => 'repeat',
            self::Pass => 'ticket',
            self::Single => 'dumbbell',
            self::Trial => 'sparkles',
        };
    }
}
