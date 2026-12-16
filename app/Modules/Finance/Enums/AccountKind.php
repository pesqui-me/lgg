<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/** La nature d'un compte : où l'argent se trouve physiquement. */
enum AccountKind: string
{
    case Safe = 'safe';
    case MobileMoney = 'mobile_money';
    case Bank = 'bank';
    case Online = 'online';
    case Other = 'other';

    public function label(): string
    {
        return __('finance::finance.kinds.'.$this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Safe => 'vault',
            self::MobileMoney => 'smartphone',
            self::Bank => 'landmark',
            self::Online => 'globe',
            self::Other => 'wallet',
        };
    }

    /**
     * Les opérateurs proposés pour ce type de compte.
     *
     * @return list<AccountProvider>
     */
    public function providers(): array
    {
        return array_values(array_filter(AccountProvider::cases(), fn (AccountProvider $p): bool => $p->kind() === $this));
    }
}
