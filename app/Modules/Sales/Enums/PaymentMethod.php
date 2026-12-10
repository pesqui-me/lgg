<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/**
 * Moyens d'encaissement au comptoir. « online » = paiement en ligne rattaché à la vente.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case MobileMoney = 'mobile_money';
    case Card = 'card';
    case Transfer = 'transfer';
    case Online = 'online';

    public function label(): string
    {
        return __('sales::sales.methods.'.$this->value);
    }

    /**
     * Moyens proposés à la caisse.
     *
     * @return list<self>
     */
    public static function desk(): array
    {
        return [self::Cash, self::MobileMoney, self::Card, self::Transfer];
    }
}
