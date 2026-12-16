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
    /** L'argent remis à une personne à la fermeture de caisse, créé par NOGYM. */
    case Hand = 'hand';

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
            self::Hand => 'hand-coins',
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

    /**
     * Les types qu'on choisit en créant un compte (« en main » est tenu par NOGYM).
     *
     * @return list<self>
     */
    public static function choosable(): array
    {
        return [self::Safe, self::MobileMoney, self::Bank, self::Online, self::Other];
    }
}
