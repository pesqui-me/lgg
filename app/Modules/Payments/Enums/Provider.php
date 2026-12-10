<?php

declare(strict_types=1);

namespace App\Modules\Payments\Enums;

/**
 * Fournisseurs de paiement en ligne. Ajouter un fournisseur = un cas + une passerelle.
 */
enum Provider: string
{
    case FedaPay = 'fedapay';
    case KkiaPay = 'kkiapay';

    public function label(): string
    {
        return match ($this) {
            self::FedaPay => 'FedaPay',
            self::KkiaPay => 'KkiaPay',
        };
    }

    public function enabledSetting(): string
    {
        return 'payments.'.$this->value.'.enabled';
    }
}
