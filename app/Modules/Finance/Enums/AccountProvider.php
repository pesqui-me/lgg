<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/** L'opérateur d'un compte Mobile Money ou d'un service de paiement en ligne. */
enum AccountProvider: string
{
    case Mtn = 'mtn';
    case Moov = 'moov';
    case Celtiis = 'celtiis';
    case KkiaPay = 'kkiapay';
    case FedaPay = 'fedapay';

    public function kind(): AccountKind
    {
        return match ($this) {
            self::Mtn, self::Moov, self::Celtiis => AccountKind::MobileMoney,
            self::KkiaPay, self::FedaPay => AccountKind::Online,
        };
    }

    /** Noms de marque : les mêmes dans toutes les langues. */
    public function label(): string
    {
        return match ($this) {
            self::Mtn => 'MTN MoMo',
            self::Moov => 'Moov Money',
            self::Celtiis => 'Celtiis Cash',
            self::KkiaPay => 'KkiaPay',
            self::FedaPay => 'FedaPay',
        };
    }
}
