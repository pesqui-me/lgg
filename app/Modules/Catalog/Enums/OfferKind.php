<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

enum OfferKind: string
{
    /** Accès illimité pendant une durée (mois, trimestre, année…). */
    case Membership = 'membership';
    /** Carnet de N séances, à utiliser dans une durée de validité. */
    case Pass = 'pass';
    /** Une séance, valable le jour même. */
    case Single = 'single';

    public function needsDuration(): bool
    {
        return $this !== self::Single;
    }

    public function needsSessions(): bool
    {
        return $this === self::Pass;
    }
}
