<?php

declare(strict_types=1);

namespace App\Modules\Sales\Enums;

/**
 * Pourquoi une vente est annulée ou remboursée. « Autre » demande quelques mots.
 */
enum RefundReason: string
{
    case SaleError = 'sale_error';
    case Defective = 'defective';
    case Unhappy = 'unhappy';
    case Mistake = 'mistake';
    case ChangedMind = 'changed_mind';
    case Other = 'other';

    public function label(?string $locale = null): string
    {
        return __('sales::sales.refund_reasons.'.$this->value, [], $locale);
    }

    /**
     * Les motifs proposés pour un remboursement.
     *
     * @return list<self>
     */
    public static function forRefund(): array
    {
        return [self::SaleError, self::Defective, self::Unhappy, self::Other];
    }

    /**
     * Les motifs proposés pour annuler une vente qu'on vient d'encaisser.
     *
     * @return list<self>
     */
    public static function forCancel(): array
    {
        return [self::Mistake, self::ChangedMind, self::Other];
    }
}
