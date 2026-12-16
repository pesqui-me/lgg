<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/**
 * Les moyens de paiement que la trésorerie range sur un compte. Les espèces restent dans le tiroir de
 * la caisse jusqu'à sa fermeture : elles n'ont pas de compte ici.
 */
enum RoutedMethod: string
{
    case MobileMoney = 'mobile_money';
    case Card = 'card';
    case Transfer = 'transfer';
    case Online = 'online';

    /** Le type de compte où ce moyen arrive quand rien n'est réglé. */
    public function accountKind(): AccountKind
    {
        return match ($this) {
            self::MobileMoney => AccountKind::MobileMoney,
            self::Card, self::Transfer => AccountKind::Bank,
            self::Online => AccountKind::Online,
        };
    }

    public function label(): string
    {
        return __('finance::finance.methods.'.$this->value);
    }
}
