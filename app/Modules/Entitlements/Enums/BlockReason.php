<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Enums;

use App\Support\I18n\Translate;

/**
 * Pourquoi l'accès d'un client est bloqué : le motif s'affiche au scan, avec le conseil à
 * l'accueil.
 */
enum BlockReason: string
{
    /** Sa carte a servi à quelqu'un d'autre. */
    case LentCard = 'lent_card';
    case Behaviour = 'behaviour';
    case Unpaid = 'unpaid';

    public function label(): string
    {
        return Translate::text('entitlements::entitlements.block.reasons.'.$this->value);
    }

    /** Ce que l'accueil fait quand le client se présente. */
    public function advice(): string
    {
        return Translate::text('entitlements::entitlements.block.advice.'.$this->value);
    }
}
